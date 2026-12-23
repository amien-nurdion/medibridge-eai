<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

function mw_e(?string $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

function mw_csrf_token(): string
{
    if (empty($_SESSION['mw_csrf_token'])) {
        $_SESSION['mw_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['mw_csrf_token'];
}

function mw_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . mw_e(mw_csrf_token()) . '">';
}

function mw_require_csrf(): void
{
    $tok = (string) ($_POST['csrf_token'] ?? '');
    if ($tok === '' || !hash_equals(mw_csrf_token(), $tok)) {
        mw_flash('danger', 'Token CSRF tidak valid.');
        mw_redirect('index.php');
    }
}

function mw_flash(string $type, string $msg): void
{
    $_SESSION['mw_flashes'][] = ['type' => $type, 'message' => $msg];
}

function mw_get_flashes(): array
{
    $f = $_SESSION['mw_flashes'] ?? [];
    unset($_SESSION['mw_flashes']);
    return $f;
}

function mw_redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : mw_base_url($path)));
    exit;
}

function mw_user(): ?array
{
    return $_SESSION['mw_user'] ?? null;
}

function mw_require_login(): void
{
    if (!mw_user()) {
        mw_redirect('index.php?page=login');
    }
}

function mw_is_admin(): bool
{
    return (mw_user()['role'] ?? '') === 'INTEGRATION_ADMIN';
}

function mw_status_badge(string $status): string
{
    $s = strtoupper($status);
    $cls = match ($s) {
        'SUCCESS', 'TRANSFORM_SUCCESS', 'WEBHOOK_SUCCESS', 'FORWARDED' => 'success',
        'PENDING', 'QUEUED', 'PROCESSING', 'RETRYING' => 'warning text-dark',
        'DUPLICATE' => 'info text-dark',
        'FAILED', 'UNMAPPED', 'TRANSFORM_FAILED', 'UNAUTHORIZED', 'WEBHOOK_FORWARD_FAILED' => 'danger',
        default => 'secondary',
    };
    return '<span class="badge bg-' . $cls . '">' . mw_e($s) . '</span>';
}
