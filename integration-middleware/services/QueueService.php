<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../adapters/PrescriptionAdapter.php';
require_once __DIR__ . '/HttpClient.php';
require_once __DIR__ . '/LogService.php';

class QueueService
{
    public static function getSettingInt(string $key, int $default): int
    {
        try {
            $pdo = get_integration_db();
            $stmt = $pdo->prepare("SELECT setting_value FROM integration_settings WHERE setting_key = ? LIMIT 1");
            $stmt->execute([$key]);
            $val = $stmt->fetchColumn();
            return $val !== false ? max(1, (int) $val) : $default;
        } catch (Throwable) {
            return $default;
        }
    }

    public static function enqueue(string $requestId, string $transactionId, string $idempotencyKey, array $payload): int
    {
        $pdo = get_integration_db();
        $maxAttempts = self::getSettingInt('queue_max_attempts', (int) mw_config('queue_max_attempts', 5));
        $stmt = $pdo->prepare("
            INSERT INTO integration_queue
            (request_id, transaction_id, idempotency_key, source_prescription_id, prescription_number, payload, status, attempts, max_attempts)
            VALUES (?, ?, ?, ?, ?, ?, 'PENDING', 0, ?)
        ");
        $stmt->execute([
            $requestId,
            $transactionId,
            $idempotencyKey,
            isset($payload['prescription_id']) ? (int) $payload['prescription_id'] : null,
            (string) ($payload['prescription_number'] ?? ''),
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $maxAttempts,
        ]);
        return (int) $pdo->lastInsertId();
    }

    /**
     * Mengunci 1 pekerjaan antrean PENDING yang siap diproses secara aman agar tidak diambil 2 worker bersamaan.
     */
    public static function claimNextJob(string $workerId): ?array
    {
        $pdo = get_integration_db();
        $pdo->beginTransaction();
        try {
            $sql = "
                SELECT * FROM integration_queue
                WHERE status = 'PENDING'
                  AND (next_retry_at IS NULL OR next_retry_at <= NOW())
                ORDER BY id ASC
                LIMIT 1
                FOR UPDATE SKIP LOCKED
            ";
            try {
                $stmt = $pdo->query($sql);
                $job = $stmt->fetch();
            } catch (PDOException) {
                // Fallback untuk versi MariaDB/MySQL yang belum mendukung SKIP LOCKED
                $stmt = $pdo->query("
                    SELECT * FROM integration_queue
                    WHERE status = 'PENDING'
                      AND (next_retry_at IS NULL OR next_retry_at <= NOW())
                    ORDER BY id ASC
                    LIMIT 1
                    FOR UPDATE
                ");
                $job = $stmt->fetch();
            }

            if (!$job) {
                $pdo->commit();
                return null;
            }

            $upd = $pdo->prepare("
                UPDATE integration_queue
                SET status = 'PROCESSING',
                    attempts = attempts + 1,
                    locked_at = NOW(),
                    locked_by = ?
                WHERE id = ?
            ");
            $upd->execute([$workerId, $job['id']]);
            $pdo->commit();

            $job['attempts'] = (int) $job['attempts'] + 1;
            $job['status'] = 'PROCESSING';
            return $job;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Memproses 1 item antrean: transformasi kode obat -> kirim ke API Farmasi -> update status & callback Klinik.
     */
    public static function processJob(array $job): array
    {
        $pdo = get_integration_db();
        $jobId = (int) $job['id'];
        $reqId = (string) $job['request_id'];
        $txId = (string) $job['transaction_id'];
        $payload = json_decode((string) $job['payload'], true);

        if (!is_array($payload)) {
            self::markFailed($jobId, 'Payload antrean tidak valid (rusak).');
            return ['job_id' => $jobId, 'status' => 'FAILED', 'message' => 'Invalid JSON payload'];
        }

        $payload['transaction_id'] = $txId;

        // 1. Transformasi Data (KLIN-xxx -> FARM-xxx)
        $transform = transformPrescriptionData($payload, $pdo);
        if (!$transform['success']) {
            $errMsg = 'Transformasi gagal: ' . implode('; ', array_map(fn($e) => $e['reason'] ?? 'Error', $transform['errors']));
            if (!empty($transform['unmapped_codes'])) {
                $errMsg = 'Kode obat belum dipetakan: ' . implode(', ', $transform['unmapped_codes']);
            }

            self::markFailed($jobId, $errMsg);
            LogService::record([
                'request_id' => $reqId,
                'transaction_id' => $txId,
                'source_system' => 'MIDDLEWARE_WORKER',
                'target_system' => 'ADAPTER',
                'endpoint' => 'transformPrescriptionData()',
                'http_method' => 'INTERNAL',
                'request_payload' => $payload,
                'response_payload' => $transform,
                'http_status_code' => 422,
                'status' => !empty($transform['unmapped_codes']) ? 'UNMAPPED' : 'TRANSFORM_FAILED',
                'error_message' => $errMsg,
            ]);

            if (!empty($job['source_prescription_id'])) {
                self::notifyClinicStatus((int) $job['source_prescription_id'], 'FAILED', $errMsg, 'MIDDLEWARE', 'EVT-MW-FAIL-' . $jobId . '-' . $job['attempts']);
            }
            return ['job_id' => $jobId, 'status' => 'FAILED', 'message' => $errMsg];
        }

        $transformedPayload = $transform['data'];
        $pdo->prepare("UPDATE integration_queue SET transformed_payload = ? WHERE id = ?")
            ->execute([json_encode($transformedPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $jobId]);

        LogService::record([
            'request_id' => $reqId,
            'transaction_id' => $txId,
            'source_system' => 'MIDDLEWARE_WORKER',
            'target_system' => 'ADAPTER',
            'endpoint' => 'transformPrescriptionData()',
            'http_method' => 'INTERNAL',
            'request_payload' => $payload,
            'response_payload' => $transformedPayload,
            'http_status_code' => 200,
            'status' => 'TRANSFORM_SUCCESS',
        ]);

        // 2. Kirim ke Sistem Farmasi via cURL PHP
        $pharmacyUrl = rtrim((string) mw_config('pharmacy_base_url'), '/') . '/api/v1/prescriptions';
        $timeout = self::getSettingInt('http_timeout_seconds', (int) mw_config('http_timeout', 10));
        $resp = HttpClient::request('POST', $pharmacyUrl, $transformedPayload, [
            'X-API-KEY' => (string) mw_config('pharmacy_outbound_api_key'),
            'X-Request-ID' => $reqId,
            'X-Idempotency-Key' => (string) $job['idempotency_key'],
        ], $timeout);

        if ($resp['ok']) {
            $pdo->prepare("
                UPDATE integration_queue
                SET status = 'SUCCESS', error_message = NULL, next_retry_at = NULL, processed_at = NOW()
                WHERE id = ?
            ")->execute([$jobId]);

            LogService::record([
                'request_id' => $reqId,
                'transaction_id' => $txId,
                'source_system' => 'MIDDLEWARE_WORKER',
                'target_system' => 'PHARMACY',
                'endpoint' => '/api/v1/prescriptions',
                'http_method' => 'POST',
                'request_payload' => $transformedPayload,
                'response_payload' => $resp['body'] ?? $resp['raw_body'],
                'http_status_code' => $resp['http_code'],
                'status' => 'SUCCESS',
                'duration_ms' => $resp['duration_ms'],
            ]);

            if (!empty($job['source_prescription_id'])) {
                $pharmRxId = $resp['body']['data']['pharmacy_prescription_id'] ?? null;
                self::notifyClinicStatus(
                    (int) $job['source_prescription_id'],
                    'RECEIVED',
                    'Resep berhasil ditransformasi & diterima Sistem Farmasi.',
                    'MIDDLEWARE',
                    'EVT-MW-DELIV-' . $jobId,
                    $pharmRxId ? (string) $pharmRxId : null
                );
            }
            return ['job_id' => $jobId, 'status' => 'SUCCESS', 'message' => 'Terkirim ke Farmasi (HTTP ' . $resp['http_code'] . ')'];
        }

        // 3. Penanganan error & retry bertahap (exponential backoff)
        $attempts = (int) $job['attempts'];
        $maxAttempts = (int) $job['max_attempts'];
        $errMsg = 'Gagal kirim ke Farmasi (HTTP ' . $resp['http_code'] . '): ' . ($resp['error'] ?? 'Unknown error');
        $isRetryable = $resp['http_code'] >= 500 || $resp['http_code'] === 0 || $resp['http_code'] === 429;

        if ($isRetryable && $attempts < $maxAttempts) {
            $baseBackoff = self::getSettingInt('queue_base_backoff_sec', (int) mw_config('queue_base_backoff_sec', 10));
            $delaySec = $baseBackoff * (2 ** max(0, $attempts - 1));
            $pdo->prepare("
                UPDATE integration_queue
                SET status = 'PENDING',
                    next_retry_at = DATE_ADD(NOW(), INTERVAL ? SECOND),
                    error_message = ?,
                    locked_at = NULL,
                    locked_by = NULL
                WHERE id = ?
            ")->execute([$delaySec, $errMsg, $jobId]);

            LogService::record([
                'request_id' => $reqId,
                'transaction_id' => $txId,
                'source_system' => 'MIDDLEWARE_WORKER',
                'target_system' => 'PHARMACY',
                'endpoint' => '/api/v1/prescriptions',
                'http_method' => 'POST',
                'request_payload' => $transformedPayload,
                'response_payload' => $resp['body'] ?? $resp['raw_body'],
                'http_status_code' => $resp['http_code'],
                'status' => 'RETRYING',
                'error_message' => $errMsg . " (Retry #{$attempts} dalam {$delaySec}s)",
                'duration_ms' => $resp['duration_ms'],
            ]);
            return ['job_id' => $jobId, 'status' => 'RETRYING', 'message' => $errMsg, 'retry_in_sec' => $delaySec];
        }

        self::markFailed($jobId, $errMsg);
        LogService::record([
            'request_id' => $reqId,
            'transaction_id' => $txId,
            'source_system' => 'MIDDLEWARE_WORKER',
            'target_system' => 'PHARMACY',
            'endpoint' => '/api/v1/prescriptions',
            'http_method' => 'POST',
            'request_payload' => $transformedPayload,
            'response_payload' => $resp['body'] ?? $resp['raw_body'],
            'http_status_code' => $resp['http_code'],
            'status' => 'FAILED',
            'error_message' => $errMsg,
            'duration_ms' => $resp['duration_ms'],
        ]);

        if (!empty($job['source_prescription_id'])) {
            self::notifyClinicStatus((int) $job['source_prescription_id'], 'FAILED', $errMsg, 'MIDDLEWARE', 'EVT-MW-ERR-' . $jobId . '-' . $attempts);
        }
        return ['job_id' => $jobId, 'status' => 'FAILED', 'message' => $errMsg];
    }

    public static function markFailed(int $jobId, string $errorMessage): void
    {
        $pdo = get_integration_db();
        $pdo->prepare("
            UPDATE integration_queue
            SET status = 'FAILED', error_message = ?, next_retry_at = NULL, processed_at = NOW(), locked_at = NULL, locked_by = NULL
            WHERE id = ?
        ")->execute([$errorMessage, $jobId]);
    }

    public static function resetForManualRetry(int $jobId): bool
    {
        $pdo = get_integration_db();
        $stmt = $pdo->prepare("
            UPDATE integration_queue
            SET status = 'PENDING',
                attempts = 0,
                next_retry_at = NULL,
                error_message = NULL,
                locked_at = NULL,
                locked_by = NULL,
                processed_at = NULL
            WHERE id = ? AND status IN ('FAILED', 'PENDING')
        ");
        $stmt->execute([$jobId]);
        return $stmt->rowCount() > 0;
    }

    public static function notifyClinicStatus(
        int $clinicPrescriptionId,
        string $status,
        string $note,
        string $source = 'MIDDLEWARE',
        ?string $eventId = null,
        ?string $pharmacyPrescriptionId = null
    ): array {
        $url = rtrim((string) mw_config('clinic_base_url'), '/')
            . '/api/v1/router.php?route=/clinic/api/v1/prescriptions/' . $clinicPrescriptionId . '/status-callback';

        $body = [
            'status' => $status,
            'source' => $source,
            'note' => $note,
            'event_id' => $eventId,
            'pharmacy_prescription_id' => $pharmacyPrescriptionId,
        ];
        return HttpClient::request('POST', $url, $body, [
            'X-API-KEY' => (string) mw_config('clinic_outbound_api_key'),
            'X-Request-ID' => $eventId ?: ('cb-' . uniqid()),
        ]);
    }
}
