<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/QueueService.php';
require_once __DIR__ . '/LogService.php';

class WebhookService
{
    public static function handlePharmacyWebhook(array $payload, string $requestId): array
    {
        $pdo = get_integration_db();
        $eventId = trim((string) ($payload['event_id'] ?? ('EVT-' . uniqid())));
        $extId = trim((string) ($payload['external_prescription_id'] ?? ''));
        $txId = trim((string) ($payload['transaction_id'] ?? ''));
        $status = strtoupper(trim((string) ($payload['status'] ?? '')));

        if ($extId === '' || $status === '') {
            return ['ok' => false, 'http_code' => 422, 'message' => 'external_prescription_id dan status wajib diisi.'];
        }

        // Idempotent event check
        $stmtDup = $pdo->prepare("SELECT * FROM webhook_events WHERE event_id = ? LIMIT 1");
        $stmtDup->execute([$eventId]);
        $existing = $stmtDup->fetch();
        if ($existing) {
            return [
                'ok' => true,
                'http_code' => 200,
                'event_id' => $eventId,
                'duplicate' => true,
                'clinic_notified' => $existing['forward_status'] === 'FORWARDED',
            ];
        }

        $stmtIns = $pdo->prepare("
            INSERT INTO webhook_events (event_id, source_system, external_prescription_id, transaction_id, event_status, payload, forward_status)
            VALUES (?, 'PHARMACY', ?, ?, ?, ?, 'PENDING')
        ");
        $stmtIns->execute([
            $eventId,
            $extId,
            $txId !== '' ? $txId : null,
            $status,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $webhookId = (int) $pdo->lastInsertId();

        $forwardResult = self::forwardToClinic($webhookId);

        LogService::record([
            'request_id' => $requestId,
            'transaction_id' => $txId ?: null,
            'source_system' => 'PHARMACY',
            'target_system' => 'CLINIC',
            'endpoint' => '/integration/api/v1/webhooks/pharmacy-status',
            'http_method' => 'POST',
            'request_payload' => $payload,
            'response_payload' => $forwardResult,
            'http_status_code' => $forwardResult['forwarded'] ? 200 : 502,
            'status' => $forwardResult['forwarded'] ? 'WEBHOOK_SUCCESS' : 'WEBHOOK_FORWARD_FAILED',
            'error_message' => $forwardResult['error'] ?? null,
        ]);

        return [
            'ok' => true,
            'http_code' => 200,
            'event_id' => $eventId,
            'duplicate' => false,
            'clinic_notified' => $forwardResult['forwarded'],
        ];
    }

    public static function forwardToClinic(int $webhookId): array
    {
        $pdo = get_integration_db();
        $stmt = $pdo->prepare("SELECT * FROM webhook_events WHERE id = ? LIMIT 1");
        $stmt->execute([$webhookId]);
        $ev = $stmt->fetch();
        if (!$ev) {
            return ['forwarded' => false, 'error' => 'Webhook event tidak ditemukan.'];
        }

        $payload = json_decode((string) $ev['payload'], true) ?: [];
        $extId = (string) $ev['external_prescription_id'];
        $clinicRxId = 0;
        if (preg_match('/(\d+)$/', $extId, $m)) {
            $clinicRxId = (int) $m[1];
        }

        if ($clinicRxId <= 0) {
            $err = "Tidak dapat mengekstrak ID resep Klinik dari external_prescription_id: {$extId}";
            $pdo->prepare("UPDATE webhook_events SET forward_status = 'FAILED', forward_attempts = forward_attempts + 1, last_error = ? WHERE id = ?")
                ->execute([$err, $webhookId]);
            return ['forwarded' => false, 'error' => $err];
        }

        $resp = QueueService::notifyClinicStatus(
            $clinicRxId,
            (string) $ev['event_status'],
            (string) ($payload['note'] ?? ('Status Farmasi: ' . $ev['event_status'])),
            'PHARMACY',
            (string) $ev['event_id'],
            isset($payload['pharmacy_prescription_id']) ? (string) $payload['pharmacy_prescription_id'] : null
        );

        if ($resp['ok']) {
            $pdo->prepare("
                UPDATE webhook_events
                SET forward_status = 'FORWARDED', forward_attempts = forward_attempts + 1, last_error = NULL, forwarded_at = NOW()
                WHERE id = ?
            ")->execute([$webhookId]);
            return ['forwarded' => true, 'http_code' => $resp['http_code'], 'error' => null];
        }

        $err = 'Gagal meneruskan status ke Klinik (HTTP ' . $resp['http_code'] . '): ' . ($resp['error'] ?? '');
        $pdo->prepare("
            UPDATE webhook_events
            SET forward_status = 'FAILED', forward_attempts = forward_attempts + 1, last_error = ?
            WHERE id = ?
        ")->execute([$err, $webhookId]);
        return ['forwarded' => false, 'http_code' => $resp['http_code'], 'error' => $err];
    }
}
