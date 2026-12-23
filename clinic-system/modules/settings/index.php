<?php
declare(strict_types=1);
require_login();

$pdo = get_clinic_db();
$user = current_user();
$pageTitle = 'Pengaturan Profil & Integrasi';
$activePage = 'settings';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'update_profile') {
            $fullName = trim((string) $_POST['full_name']);
            $email = trim((string) $_POST['email']);
            $pdo->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ?")->execute([$fullName, $email, $user['id']]);
            $_SESSION['clinic_user']['full_name'] = $fullName;
            $_SESSION['clinic_user']['email'] = $email;
            set_flash('success', 'Profil berhasil diperbarui.');
        } elseif ($action === 'change_password') {
            $oldPass = (string) $_POST['old_password'];
            $newPass = (string) $_POST['new_password'];
            $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
            $stmt->execute([$user['id']]);
            $hash = (string) $stmt->fetchColumn();
            if (!password_verify($oldPass, $hash)) {
                throw new RuntimeException('Password lama tidak sesuai.');
            }
            if (strlen($newPass) < 6) {
                throw new RuntimeException('Password baru minimal 6 karakter.');
            }
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($newPass, PASSWORD_BCRYPT), $user['id']]);
            set_flash('success', 'Password berhasil diubah.');
        }
    } catch (Throwable $ex) {
        set_flash('danger', $ex->getMessage());
    }
    redirect('index.php?page=settings');
}

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-person-gear text-primary me-1"></i>Pengaturan Profil</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_profile">
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Username</label>
                        <input type="text" class="form-control bg-light" value="<?= e($user['username']) ?>" readonly>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Nama Lengkap</label>
                        <input type="text" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Email</label>
                        <input type="email" name="email" class="form-control" value="<?= e($user['email']) ?>" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Simpan Profil</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-key text-primary me-1"></i>Ubah Password</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Password Lama</label>
                        <input type="password" name="old_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Password Baru</label>
                        <input type="password" name="new_password" class="form-control" minlength="6" required>
                    </div>
                    <button type="submit" class="btn btn-outline-primary">Perbarui Password</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><i class="bi bi-shield-check text-primary me-1"></i>Status Konfigurasi Integrasi EAI</div>
            <div class="card-body small">
                <div class="alert alert-info py-2">
                    Sesuai kebijakan keamanan, <strong>API Key tidak pernah ditampilkan di halaman web</strong> dan hanya disimpan di <code>config/local.php</code> pada sisi server.
                </div>
                <table class="table table-sm mb-0">
                    <tr>
                        <td class="text-muted" style="width:45%;">Database Lokal</td>
                        <td><code><?= e((string) app_config('db_name')) ?></code> (MySQL PDO)</td>
                    </tr>
                    <tr>
                        <td class="text-muted">URL Integration Middleware</td>
                        <td><code><?= e((string) app_config('middleware_base_url')) ?></code></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Middleware Outbound API Key</td>
                        <td><?= app_config('middleware_api_key') ? '<span class="badge bg-success">Terkonfigurasi (Tersimpan Aman)</span>' : '<span class="badge bg-danger">Belum Dikonfigurasi</span>' ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Clinic Inbound Callback Key</td>
                        <td><?= app_config('clinic_api_key') ? '<span class="badge bg-success">Terkonfigurasi (Tersimpan Aman)</span>' : '<span class="badge bg-danger">Belum Dikonfigurasi</span>' ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Prinsip EAI</td>
                        <td><span class="badge bg-primary-subtle text-primary">Loosely Coupled — Zero Cross-DB Access</span></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/layout_footer.php'; ?>
