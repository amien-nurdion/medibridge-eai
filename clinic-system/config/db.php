<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

/**
 * Koneksi PDO tunggal ke database MySQL clinic_db.
 * Sistem Klinik HANYA mengakses clinic_db (loosely coupled EAI).
 */
function get_clinic_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        app_config('db_host'),
        app_config('db_port'),
        app_config('db_name')
    );

    $pdo = new PDO(
        $dsn,
        (string) app_config('db_user'),
        (string) app_config('db_pass'),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    return $pdo;
}
