<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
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
    'app_name' => 'MediBridge — Sistem Klinik',
    'app_version' => '1.0.0',
    'db_host' => getenv('CLINIC_DB_HOST') ?: '127.0.0.1',
    'db_port' => getenv('CLINIC_DB_PORT') ?: '3306',
    'db_name' => getenv('CLINIC_DB_NAME') ?: 'clinic_db',
    'db_user' => getenv('CLINIC_DB_USER') ?: 'root',
    'db_pass' => getenv('CLINIC_DB_PASS') ?: '',
    'base_url' => getenv('CLINIC_BASE_URL') ?: '/medibridge-eai/clinic-system',
    'middleware_base_url' => getenv('MIDDLEWARE_BASE_URL') ?: 'http://127.0.0.1/medibridge-eai/integration-middleware',
    'middleware_api_key' => getenv('MIDDLEWARE_API_KEY') ?: '',
    'clinic_api_key' => getenv('CLINIC_API_KEY') ?: '',
    'http_timeout' => 15,
];

$localConfigFile = __DIR__ . '/local.php';
$local = file_exists($localConfigFile) ? (array) require $localConfigFile : [];
$CONFIG = array_merge($defaults, $local);

function app_config(string $key, mixed $default = null): mixed
{
    global $CONFIG;
    return $CONFIG[$key] ?? $default;
}

function base_url(string $path = ''): string
{
    $base = rtrim((string) app_config('base_url', ''), '/');
    $path = ltrim($path, '/');
    return $path === '' ? $base : $base . '/' . $path;
}
