<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']);

$pdo = get_clinic_db();
$pageTitle = 'Data Dokter';
$activePage = 'doctors';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_role(['ADMIN_KLINIK']);
    $action = $_POST['action'] ?? '';
    $userId = !empty($_POST['user_id']) ? (int) $_POST['user_id'] : null;

    try {
        if ($action === 'create') {
            $stmt = $pdo->prepare("
                INSERT INTO doctors (user_id, polyclinic_id, internal_id_number, full_name, specialization, phone, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $userId,
                (int) $_POST['polyclinic_id'],
                strtoupper(trim((string) $_POST['internal_id_number'])),
                trim((string) $_POST['full_name']),
                trim((string) $_POST['specialization']),
                trim((string) $_POST['phone']),
                isset($_POST['is_active']) ? 1 : 0,
            ]);
            set_flash('success', 'Data dokter berhasil ditambahkan.');
        } elseif ($action === 'update') {
            $stmt = $pdo->prepare("
                UPDATE doctors
                SET user_id = ?, polyclinic_id = ?, internal_id_number = ?, full_name = ?, specialization = ?, phone = ?, is_active = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $userId,
                (int) $_POST['polyclinic_id'],
                strtoupper(trim((string) $_POST['internal_id_number'])),
                trim((string) $_POST['full_name']),
                trim((string) $_POST['specialization']),
                trim((string) $_POST['phone']),
                isset($_POST['is_active']) ? 1 : 0,
                (int) $_POST['id'],
            ]);
            set_flash('success', 'Data dokter berhasil diperbarui.');
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare("DELETE FROM doctors WHERE id = ?");
            $stmt->execute([(int) $_POST['id']]);
            set_flash('success', 'Data dokter berhasil dihapus.');
        }
    } catch (PDOException $ex) {
        set_flash('danger', 'Gagal memproses data dokter: ' . $ex->getMessage());
    }
    redirect('index.php?page=doctors');
}

$doctors = $pdo->query("
    SELECT d.*, pl.name AS polyclinic_name, u.username
    FROM doctors d
    JOIN polyclinics pl ON pl.id = d.polyclinic_id
    LEFT JOIN users u ON u.id = d.user_id
    ORDER BY d.id ASC
")->fetchAll();
$polyclinics = $pdo->query("SELECT * FROM polyclinics WHERE is_active = 1 ORDER BY name")->fetchAll();
$doctorUsers = $pdo->query("SELECT id, username, full_name FROM users WHERE role = 'DOKTER' ORDER BY full_name")->fetchAll();

$editItem = null;
if (!empty($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM doctors WHERE id = ?");
    $stmt->execute([(int) $_GET['edit']]);
    $editItem = $stmt->fetch() ?: null;
}

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="row g-3">
    <?php if (has_role('ADMIN_KLINIK')): ?>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><?= $editItem ? 'Edit Dokter' : 'Tambah Dokter' ?></div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
                    <?php if ($editItem): ?><input type="hidden" name="id" value="<?= (int) $editItem['id'] ?>"><?php endif; ?>

                    <div class="mb-2">
                        <label class="form-label small fw-medium">Nomor Identitas Internal</label>
                        <input type="text" name="internal_id_number" class="form-control" placeholder="DOK-KLIN-004" value="<?= e($editItem['internal_id_number'] ?? '') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Nama Lengkap Dokter</label>
                        <input type="text" name="full_name" class="form-control" value="<?= e($editItem['full_name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Poliklinik</label>
                        <select name="polyclinic_id" class="form-select" required>
                            <?php foreach ($polyclinics as $pl): ?>
                                <option value="<?= (int) $pl['id'] ?>" <?= ((int) ($editItem['polyclinic_id'] ?? 0) === (int) $pl['id']) ? 'selected' : '' ?>>
                                    <?= e($pl['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Spesialisasi</label>
                        <input type="text" name="specialization" class="form-control" value="<?= e($editItem['specialization'] ?? '') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Nomor Telepon</label>
                        <input type="text" name="phone" class="form-control" value="<?= e($editItem['phone'] ?? '') ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Tautan Akun Login Dokter (Opsional)</label>
                        <select name="user_id" class="form-select">
                            <option value="">-- Tidak Ditautkan --</option>
                            <?php foreach ($doctorUsers as $du): ?>
                                <option value="<?= (int) $du['id'] ?>" <?= ((int) ($editItem['user_id'] ?? 0) === (int) $du['id']) ? 'selected' : '' ?>>
                                    <?= e($du['username'] . ' - ' . $du['full_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" id="docActive" <?= ($editItem['is_active'] ?? 1) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="docActive">Dokter Aktif</label>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">Simpan</button>
                        <?php if ($editItem): ?><a href="<?= e(base_url('index.php?page=doctors')) ?>" class="btn btn-light">Batal</a><?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="<?= has_role('ADMIN_KLINIK') ? 'col-lg-8' : 'col-12' ?>">
        <div class="card">
            <div class="card-header">Daftar Dokter</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>ID Internal</th>
                            <th>Nama Dokter</th>
                            <th>Poli</th>
                            <th>Spesialisasi</th>
                            <th>Status</th>
                            <?php if (has_role('ADMIN_KLINIK')): ?><th class="text-end">Aksi</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($doctors as $d): ?>
                        <tr>
                            <td><span class="code-pill"><?= e($d['internal_id_number']) ?></span></td>
                            <td>
                                <div class="fw-semibold"><?= e($d['full_name']) ?></div>
                                <div class="small text-muted"><?= e($d['phone']) ?><?= $d['username'] ? ' • Akun: ' . e($d['username']) : '' ?></div>
                            </td>
                            <td><?= e($d['polyclinic_name']) ?></td>
                            <td><?= e($d['specialization']) ?></td>
                            <td><?= $d['is_active'] ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">Nonaktif</span>' ?></td>
                            <?php if (has_role('ADMIN_KLINIK')): ?>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(base_url('index.php?page=doctors&edit=' . $d['id'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Hapus dokter <?= e($d['full_name']) ?>?"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/layout_footer.php'; ?>
