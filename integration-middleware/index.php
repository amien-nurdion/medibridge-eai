<?php
declare(strict_types=1);

require_once __DIR__ . '/ui/auth.php';

$page = (string) ($_GET['page'] ?? (mw_user() ? 'dashboard' : 'login'));

if ($page === 'logout') {
    $_SESSION = [];
    session_destroy();
    session_start();
    mw_flash('info', 'Anda telah keluar dari Integration Middleware.');
    mw_redirect('index.php?page=login');
}

$routes = [
    'login' => __DIR__ . '/ui/login.php',
    'dashboard' => __DIR__ . '/ui/dashboard.php',
    'transactions' => __DIR__ . '/ui/transactions.php',
    'mappings' => __DIR__ . '/ui/mappings.php',
    'queue' => __DIR__ . '/ui/queue.php',
    'logs' => __DIR__ . '/ui/logs.php',
    'api_monitoring' => __DIR__ . '/ui/api_monitoring.php',
    'webhooks' => __DIR__ . '/ui/webhooks.php',
    'settings' => __DIR__ . '/ui/settings.php',
];

if (!isset($routes[$page])) {
    http_response_code(404);
    mw_redirect('index.php?page=dashboard');
}

require $routes[$page];
