<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK']);

$pdo = get_clinic_db();
$pageTitle = 'Manajemen Pengguna Klinik';
$activePage = 'users';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $password = (string) $_POST['password'];
            if (strlen($password) < 6) {
                throw new RuntimeException('Password minimal 6 karakter.');
            }
            $stmt = $pdo->prepare("
                INSERT INTO users (username, full_name, email, password_hash, role, is_active)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                trim((string) $_POST['username']),
                trim((string) $_POST['full_name']),
                trim((string) $_POST['email']),
                password_hash($password, PASSWORD_BCRYPT),
                $_POST['role'],
                isset($_POST['is_active']) ? 1 : 0,
            ]);
            set_flash('success', 'Pengguna klinik baru berhasil dibuat.');
        } elseif ($action === 'toggle_status') {
            $uid = (int) $_POST['id'];
            if ($uid === current_user()['id']) {
                throw new RuntimeException('Tidak dapat menonaktifkan akun Anda sendiri.');
            }
            $pdo->prepare("UPDATE users SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?")->execute([$uid]);
            set_flash('success', 'Status aktif pengguna berhasil diubah.');
        } elseif ($action === 'reset_password') {
            $newPass = (string) $_POST['new_password'];
            if (strlen($newPass) < 6) {
                throw new RuntimeException('Password baru minimal 6 karakter.');
            }
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([
                password_hash($newPass, PASSWORD_BCRYPT),
                (int) $_POST['id'],
            ]);
            set_flash('success', 'Password pengguna berhasil direset.');
        }
    } catch (Throwable $ex) {
        set_flash('danger', 'Gagal memproses pengguna: ' . $ex->getMessage());
    }
    redirect('index.php?page=users');
}

$users = $pdo->query("SELECT id, username, full_name, email, role, is_active, created_at FROM users ORDER BY id ASC")->fetchAll();
require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><i class="bi bi-person-plus text-primary me-1"></i>Tambah Pengguna Klinik</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create">
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Username</label>
                        <input type="text" name="username" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Nama Lengkap</label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Email</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Role</label>
                        <select name="role" class="form-select" required>
                            <option value="ADMIN_KLINIK">Admin Klinik</option>
                            <option value="PETUGAS_PENDAFTARAN">Petugas Pendaftaran</option>
                            <option value="DOKTER">Dokter</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Password Awal</label>
                        <input type="password" name="password" class="form-control" minlength="6" required>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" id="usrActive" checked>
                        <label class="form-check-label small" for="usrActive">Akun Aktif</label>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Simpan Pengguna</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">Daftar Pengguna Sistem Klinik</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr><th>Username</th><th>Nama &amp; Email</th><th>Role</th><th>Status</th><th class="text-end">Aksi</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($u['username']) ?></td>
                            <td>
                                <div><?= e($u['full_name']) ?></div>
                                <small class="text-muted"><?= e($u['email']) ?></small>
                            </td>
                            <td><span class="badge bg-primary-subtle text-primary"><?= e(role_label($u['role'])) ?></span></td>
                            <td><?= $u['is_active'] ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">Nonaktif</span>' ?></td>
                            <td class="text-end text-nowrap">
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" <?= (int)$u['id'] === current_user()['id'] ? 'disabled' : '' ?>>
                                        <?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/layout_footer.php'; ?>
