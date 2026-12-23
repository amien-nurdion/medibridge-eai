<?php
declare(strict_types=1);

if (mw_user()) {
    mw_redirect('index.php?page=dashboard');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tok = (string) ($_POST['csrf_token'] ?? '');
    if ($tok === '' || !hash_equals(mw_csrf_token(), $tok)) {
        $error = 'Token CSRF tidak valid.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $pdo = get_integration_db();
        $stmt = $pdo->prepare("SELECT * FROM middleware_users WHERE username = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$username]);
        $u = $stmt->fetch();
        if ($u && password_verify($password, (string) $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['mw_user'] = [
                'id' => (int) $u['id'],
                'username' => $u['username'],
                'full_name' => $u['full_name'],
                'role' => $u['role'],
            ];
            mw_flash('success', 'Selamat datang di Dashboard Integration Middleware.');
            mw_redirect('index.php?page=dashboard');
        }
        $error = 'Username atau password salah.';
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | MediBridge — Integration Middleware</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background: #0f172a; min-height: 100vh; display: flex; align-items: center; }
        .login-card { max-width: 430px; width: 100%; border-radius: 14px; border: 1px solid #334155; }
        .btn-purple { background: #6d28d9; border-color: #6d28d9; color: #fff; }
        .btn-purple:hover { background: #5b21b6; color: #fff; }
    </style>
</head>
<body>
<div class="container py-5">
    <div class="card login-card mx-auto shadow">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <div class="d-inline-flex align-items-center justify-content-center rounded-3 text-white mb-3" style="width:52px;height:52px;background:#6d28d9;">
                    <i class="bi bi-diagram-3 fs-3"></i>
                </div>
                <h4 class="fw-bold mb-1" style="color:#0f172a;">MediBridge Middleware</h4>
                <p class="text-muted small mb-0">Enterprise Application Integration Hub &amp; Monitoring</p>
            </div>
            <?php if ($error): ?>
                <div class="alert alert-danger py-2 small"><?= mw_e($error) ?></div>
            <?php endif; ?>
            <form method="post">
                <?= mw_csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label small fw-medium">Username</label>
                    <input type="text" name="username" class="form-control" required autofocus>
                </div>
                <div class="mb-4">
                    <label class="form-label small fw-medium">Password</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-purple w-100 py-2 fw-semibold">
                    <i class="bi bi-shield-lock me-1"></i>Masuk ke Middleware Hub
                </button>
            </form>
            <div class="mt-4 pt-3 border-top small text-muted">
                <div class="fw-semibold mb-1">Akun Demo:</div>
                <div><code>admin_eai</code> / <code>AdminEai123!</code> (Integration Admin)</div>
                <div><code>monitor1</code> / <code>Monitor123!</code> (Monitor Viewer)</div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
