<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

class HttpClient
{
    /**
     * Eksekusi HTTP request via cURL PHP dengan pengukuran durasi dan penanganan timeout.
     */
    public static function request(string $method, string $url, ?array $payload = null, array $headers = [], ?int $timeout = null): array
    {
        $start = microtime(true);
        $timeoutSec = $timeout ?? (int) mw_config('http_timeout', 10);

        $headerLines = [
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        foreach ($headers as $k => $v) {
            $headerLines[] = $k . ': ' . $v;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeoutSec),
        ]);

        if ($payload !== null && in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $rawBody = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $durationMs = (int) round((microtime(true) - $start) * 1000);

        if ($rawBody === false || $curlErr !== '') {
            return [
                'ok' => false,
                'http_code' => 503,
                'duration_ms' => $durationMs,
                'error' => $curlErr ?: 'Connection failed',
                'body' => null,
                'raw_body' => null,
            ];
        }

        $decoded = json_decode($rawBody, true);
        return [
            'ok' => $httpCode >= 200 && $httpCode < 300,
            'http_code' => $httpCode,
            'duration_ms' => $durationMs,
            'error' => $httpCode >= 400 ? ($decoded['message'] ?? ('HTTP ' . $httpCode)) : null,
            'body' => is_array($decoded) ? $decoded : null,
            'raw_body' => $rawBody,
        ];
    }
}
