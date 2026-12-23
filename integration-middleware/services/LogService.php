<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

class LogService
{
    private const SENSITIVE_KEYS = ['password', 'password_hash', 'api_key', 'x-api-key', 'secret', 'token', 'authorization'];

    /**
     * Menghapus/menyensor field sensitif sebelum dicatat ke integration_logs atau file log.
     */
    public static function sanitize(mixed $data): mixed
    {
        if (is_array($data)) {
            $clean = [];
            foreach ($data as $k => $v) {
                $lk = strtolower((string) $k);
                $isSecret = false;
                foreach (self::SENSITIVE_KEYS as $sk) {
                    if (str_contains($lk, $sk)) {
                        $isSecret = true;
                        break;
                    }
                }
                $clean[$k] = $isSecret ? '***REDACTED***' : self::sanitize($v);
            }
            return $clean;
        }
        return $data;
    }

    public static function record(array $entry): void
    {
        try {
            $pdo = get_integration_db();
            $reqPayload = isset($entry['request_payload'])
                ? (is_string($entry['request_payload']) ? $entry['request_payload'] : json_encode(self::sanitize($entry['request_payload']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                : null;
            $resPayload = isset($entry['response_payload'])
                ? (is_string($entry['response_payload']) ? $entry['response_payload'] : json_encode(self::sanitize($entry['response_payload']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                : null;

            $stmt = $pdo->prepare("
                INSERT INTO integration_logs
                (request_id, transaction_id, source_system, target_system, endpoint, http_method, request_payload, response_payload, http_status_code, status, error_message, duration_ms)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $entry['request_id'] ?? null,
                $entry['transaction_id'] ?? null,
                $entry['source_system'] ?? 'CLINIC',
                $entry['target_system'] ?? 'MIDDLEWARE',
                $entry['endpoint'] ?? '/',
                strtoupper((string) ($entry['http_method'] ?? 'POST')),
                $reqPayload,
                $resPayload,
                $entry['http_status_code'] ?? null,
                $entry['status'] ?? 'SUCCESS',
                $entry['error_message'] ?? null,
                $entry['duration_ms'] ?? null,
            ]);
        } catch (Throwable $e) {
            self::writeFileLog('LOG_DB_ERROR: ' . $e->getMessage());
        }

        self::writeFileLog(sprintf(
            '[%s] %s->%s %s %s status=%s http=%s req=%s tx=%s err=%s',
            date('Y-m-d H:i:s'),
            $entry['source_system'] ?? '-',
            $entry['target_system'] ?? '-',
            $entry['http_method'] ?? '-',
            $entry['endpoint'] ?? '-',
            $entry['status'] ?? '-',
            (string) ($entry['http_status_code'] ?? '-'),
            (string) ($entry['request_id'] ?? '-'),
            (string) ($entry['transaction_id'] ?? '-'),
            (string) ($entry['error_message'] ?? '-')
        ));
    }

    public static function writeFileLog(string $line): void
    {
        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        @file_put_contents($logDir . '/middleware.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
