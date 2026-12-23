<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

/**
 * Koneksi PDO tunggal ke database MySQL integration_db.
 * Middleware HANYA mengakses integration_db (loosely coupled EAI).
 */
function get_integration_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        mw_config('db_host'),
        mw_config('db_port'),
        mw_config('db_name')
    );

    $pdo = new PDO(
        $dsn,
        (string) mw_config('db_user'),
        (string) mw_config('db_pass'),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    return $pdo;
}
