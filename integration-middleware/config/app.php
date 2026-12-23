<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

$defaults = [
    'app_name' => 'MediBridge — Integration Middleware',
    'db_host' => getenv('MW_DB_HOST') ?: '127.0.0.1',
    'db_port' => getenv('MW_DB_PORT') ?: '3306',
    'db_name' => getenv('MW_DB_NAME') ?: 'integration_db',
    'db_user' => getenv('MW_DB_USER') ?: 'root',
    'db_pass' => getenv('MW_DB_PASS') ?: '',
    'base_url' => getenv('MW_BASE_URL') ?: '/medibridge-eai/integration-middleware',
    'clinic_base_url' => getenv('CLINIC_BASE_URL') ?: 'http://127.0.0.1/medibridge-eai/clinic-system',
    'pharmacy_base_url' => getenv('PHARMACY_BASE_URL') ?: 'http://127.0.0.1:5000',
    'clinic_inbound_api_key' => getenv('CLINIC_INBOUND_API_KEY') ?: '',
    'clinic_outbound_api_key' => getenv('CLINIC_OUTBOUND_API_KEY') ?: '',
    'pharmacy_outbound_api_key' => getenv('PHARMACY_OUTBOUND_API_KEY') ?: '',
    'pharmacy_webhook_api_key' => getenv('PHARMACY_WEBHOOK_API_KEY') ?: '',
    'http_timeout' => 10,
    'queue_max_attempts' => 5,
    'queue_base_backoff_sec' => 10,
];

$localFile = __DIR__ . '/local.php';
$local = file_exists($localFile) ? (array) require $localFile : [];
$MW_CONFIG = array_merge($defaults, $local);

function mw_config(string $key, mixed $default = null): mixed
{
    global $MW_CONFIG;
    return $MW_CONFIG[$key] ?? $default;
}

function mw_base_url(string $path = ''): string
{
    $base = rtrim((string) mw_config('base_url', ''), '/');
    $path = ltrim($path, '/');
    return $path === '' ? $base : $base . '/' . $path;
}
