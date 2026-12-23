<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/helpers.php';

function current_user(): ?array
{
    return $_SESSION['clinic_user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses Sistem Klinik.');
        redirect('index.php?page=login');
    }
}

function has_role(array|string $roles): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $allowed = is_array($roles) ? $roles : [$roles];
    return in_array($user['role'], $allowed, true);
}

function require_role(array|string $roles): void
{
    require_login();
    if (!has_role($roles)) {
        set_flash('danger', 'Akses ditolak: peran Anda tidak memiliki izin untuk halaman ini.');
        redirect('index.php?page=dashboard');
    }
}

function login_user(string $username, string $password): bool
{
    $pdo = get_clinic_db();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([trim($username)]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);

    $doctorId = null;
    if ($user['role'] === 'DOKTER') {
        $stmtDoc = $pdo->prepare("SELECT id FROM doctors WHERE user_id = ? LIMIT 1");
        $stmtDoc->execute([$user['id']]);
        $doctorId = $stmtDoc->fetchColumn() ?: null;
    }

    $_SESSION['clinic_user'] = [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'doctor_id' => $doctorId ? (int) $doctorId : null,
    ];
    return true;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
