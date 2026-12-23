<?php
declare(strict_types=1);

if (is_logged_in()) {
    redirect('index.php?page=dashboard');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Token keamanan (CSRF) tidak valid. Muat ulang halaman.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($username === '' || $password === '') {
            $error = 'Username dan password wajib diisi.';
        } elseif (login_user($username, $password)) {
            set_flash('success', 'Selamat datang di Sistem Klinik MediBridge.');
            redirect('index.php?page=dashboard');
        } else {
            $error = 'Username atau password salah, atau akun tidak aktif.';
        }
    }
}
$flashes = get_flashes();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | MediBridge — Sistem Klinik</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background: #f1f5f9; min-height: 100vh; display: flex; align-items: center; }
        .login-card { max-width: 430px; width: 100%; border: 1px solid #e2e8f0; border-radius: 14px; }
    </style>
</head>
<body>
<div class="container py-5">
    <div class="card login-card mx-auto shadow-sm">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white mb-3" style="width:52px;height:52px;">
                    <i class="bi bi-hospital fs-3"></i>
                </div>
                <h4 class="fw-bold mb-1 text-primary">MediBridge Klinik</h4>
                <p class="text-muted small mb-0">Sistem Pendaftaran &amp; E-Prescription (Source System)</p>
            </div>

            <?php foreach ($flashes as $fl): ?>
                <div class="alert alert-<?= e($fl['type']) ?> py-2 small"><?= e($fl['message']) ?></div>
            <?php endforeach; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label fw-medium small">Username</label>
                    <input type="text" name="username" class="form-control" value="<?= e($_POST['username'] ?? '') ?>" required autofocus>
                </div>
                <div class="mb-4">
                    <label class="form-label fw-medium small">Password</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Masuk ke Sistem Klinik
                </button>
            </form>

            <div class="mt-4 pt-3 border-top small text-muted">
                <div class="fw-semibold mb-1">Akun Demo (Data Dummy):</div>
                <div><code>admin</code> / <code>Admin123!</code> (Admin Klinik)</div>
                <div><code>petugas1</code> / <code>Petugas123!</code> (Petugas Pendaftaran)</div>
                <div><code>dokter1</code> / <code>Dokter123!</code> (Dokter)</div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
