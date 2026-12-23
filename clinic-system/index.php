<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';

$page = (string) ($_GET['page'] ?? (is_logged_in() ? 'dashboard' : 'login'));

$routes = [
    'login' => __DIR__ . '/modules/auth/login.php',
    'logout' => __DIR__ . '/modules/auth/logout.php',
    'dashboard' => __DIR__ . '/modules/dashboard/index.php',
    'patients' => __DIR__ . '/modules/patients/index.php',
    'doctors' => __DIR__ . '/modules/doctors/index.php',
    'polyclinics' => __DIR__ . '/modules/polyclinics/index.php',
    'schedules' => __DIR__ . '/modules/schedules/index.php',
    'registrations' => __DIR__ . '/modules/registrations/index.php',
    'examinations' => __DIR__ . '/modules/examinations/index.php',
    'prescriptions' => __DIR__ . '/modules/prescriptions/index.php',
    'prescription_detail' => __DIR__ . '/modules/prescriptions/detail.php',
    'integration_status' => __DIR__ . '/modules/integration/index.php',
    'prescription_history' => __DIR__ . '/modules/prescriptions/history.php',
    'reports' => __DIR__ . '/modules/reports/index.php',
    'users' => __DIR__ . '/modules/users/index.php',
    'settings' => __DIR__ . '/modules/settings/index.php',
];

if (!isset($routes[$page])) {
    http_response_code(404);
    set_flash('warning', 'Halaman tidak ditemukan.');
    redirect(is_logged_in() ? 'index.php?page=dashboard' : 'index.php?page=login');
}

require $routes[$page];
