<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']);

$pdo = get_clinic_db();
$pageTitle = 'Data Pasien';
$activePage = 'patients';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN']);
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create') {
            $mrn = generate_mrn($pdo);
            $stmt = $pdo->prepare("
                INSERT INTO patients (medical_record_number, full_name, gender, birth_date, address, phone)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $mrn,
                trim((string) $_POST['full_name']),
                $_POST['gender'] === 'P' ? 'P' : 'L',
                trim((string) $_POST['birth_date']),
                trim((string) $_POST['address']),
                trim((string) $_POST['phone']),
            ]);
            set_flash('success', "Pasien berhasil ditambahkan dengan No. RM: {$mrn}");
        } elseif ($action === 'update') {
            $stmt = $pdo->prepare("
                UPDATE patients
                SET full_name = ?, gender = ?, birth_date = ?, address = ?, phone = ?
                WHERE id = ?
            ");
            $stmt->execute([
                trim((string) $_POST['full_name']),
                $_POST['gender'] === 'P' ? 'P' : 'L',
                trim((string) $_POST['birth_date']),
                trim((string) $_POST['address']),
                trim((string) $_POST['phone']),
                (int) $_POST['id'],
            ]);
            set_flash('success', 'Data pasien berhasil diperbarui.');
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare("DELETE FROM patients WHERE id = ?");
            $stmt->execute([(int) $_POST['id']]);
            set_flash('success', 'Data pasien berhasil dihapus.');
        }
    } catch (PDOException $ex) {
        set_flash('danger', 'Gagal memproses data pasien: ' . $ex->getMessage());
    }
    redirect('index.php?page=patients');
}

$search = trim((string) ($_GET['q'] ?? ''));
if ($search !== '') {
    $stmt = $pdo->prepare("SELECT * FROM patients WHERE medical_record_number LIKE ? OR full_name LIKE ? OR phone LIKE ? ORDER BY id DESC");
    $like = '%' . $search . '%';
    $stmt->execute([$like, $like, $like]);
    $patients = $stmt->fetchAll();
} else {
    $patients = $pdo->query("SELECT * FROM patients ORDER BY id DESC")->fetchAll();
}

$editItem = null;
if (!empty($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM patients WHERE id = ?");
    $stmt->execute([(int) $_GET['edit']]);
    $editItem = $stmt->fetch() ?: null;
}

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="row g-3">
    <?php if (has_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN'])): ?>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <i class="bi bi-person-plus text-primary me-1"></i>
                <?= $editItem ? 'Edit Data Pasien' : 'Tambah Pasien Baru' ?>
            </div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
                    <?php if ($editItem): ?>
                        <input type="hidden" name="id" value="<?= (int) $editItem['id'] ?>">
                        <div class="mb-2">
                            <label class="form-label small fw-medium">Nomor Rekam Medis</label>
                            <input type="text" class="form-control bg-light" value="<?= e($editItem['medical_record_number']) ?>" readonly>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info py-2 small">
                            <i class="bi bi-info-circle me-1"></i>Nomor Rekam Medis dibuat otomatis dan unik.
                        </div>
                    <?php endif; ?>

                    <div class="mb-2">
                        <label class="form-label small fw-medium">Nama Lengkap Pasien</label>
                        <input type="text" name="full_name" class="form-control" value="<?= e($editItem['full_name'] ?? '') ?>" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-medium">Jenis Kelamin</label>
                            <select name="gender" class="form-select" required>
                                <option value="L" <?= ($editItem['gender'] ?? 'L') === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                                <option value="P" <?= ($editItem['gender'] ?? '') === 'P' ? 'selected' : '' ?>>Perempuan</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-medium">Tanggal Lahir</label>
                            <input type="date" name="birth_date" class="form-control" value="<?= e($editItem['birth_date'] ?? '') ?>" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Nomor Telepon</label>
                        <input type="text" name="phone" class="form-control" value="<?= e($editItem['phone'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Alamat</label>
                        <textarea name="address" class="form-control" rows="2" required><?= e($editItem['address'] ?? '') ?></textarea>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">
                            <i class="bi bi-save me-1"></i><?= $editItem ? 'Simpan Perubahan' : 'Simpan Pasien' ?>
                        </button>
                        <?php if ($editItem): ?>
                            <a href="<?= e(base_url('index.php?page=patients')) ?>" class="btn btn-light">Batal</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="<?= has_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN']) ? 'col-lg-8' : 'col-12' ?>">
        <div class="card">
            <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <span><i class="bi bi-people text-primary me-1"></i>Daftar Pasien (<?= count($patients) ?>)</span>
                <form class="d-flex gap-2" method="get">
                    <input type="hidden" name="page" value="patients">
                    <input type="text" name="q" class="form-control form-control-sm" placeholder="Cari No. RM / Nama..." value="<?= e($search) ?>">
                    <button class="btn btn-sm btn-outline-primary" type="submit">Cari</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>No. RM</th>
                            <th>Nama Pasien</th>
                            <th>L/P</th>
                            <th>Tgl Lahir</th>
                            <th>Telepon</th>
                            <?php if (has_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN'])): ?>
                            <th class="text-end">Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($patients)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada data pasien.</td></tr>
                    <?php else: ?>
                        <?php foreach ($patients as $p): ?>
                        <tr>
                            <td><span class="code-pill"><?= e($p['medical_record_number']) ?></span></td>
                            <td>
                                <div class="fw-semibold"><?= e($p['full_name']) ?></div>
                                <div class="small text-muted"><?= e($p['address']) ?></div>
                            </td>
                            <td><?= e($p['gender']) ?></td>
                            <td class="small"><?= e($p['birth_date']) ?></td>
                            <td class="small"><?= e($p['phone']) ?></td>
                            <?php if (has_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN'])): ?>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(base_url('index.php?page=patients&edit=' . $p['id'])) ?>" class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Hapus data pasien <?= e($p['full_name']) ?>?">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/layout_footer.php'; ?>
