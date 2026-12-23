<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN']);

$pdo = get_clinic_db();
$pageTitle = 'Data Poli';
$activePage = 'polyclinics';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_role(['ADMIN_KLINIK']);
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create') {
            $stmt = $pdo->prepare("INSERT INTO polyclinics (code, name, description, is_active) VALUES (?, ?, ?, ?)");
            $stmt->execute([
                strtoupper(trim((string) $_POST['code'])),
                trim((string) $_POST['name']),
                trim((string) $_POST['description']),
                isset($_POST['is_active']) ? 1 : 0,
            ]);
            set_flash('success', 'Data poli berhasil ditambahkan.');
        } elseif ($action === 'update') {
            $stmt = $pdo->prepare("UPDATE polyclinics SET code = ?, name = ?, description = ?, is_active = ? WHERE id = ?");
            $stmt->execute([
                strtoupper(trim((string) $_POST['code'])),
                trim((string) $_POST['name']),
                trim((string) $_POST['description']),
                isset($_POST['is_active']) ? 1 : 0,
                (int) $_POST['id'],
            ]);
            set_flash('success', 'Data poli berhasil diperbarui.');
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare("DELETE FROM polyclinics WHERE id = ?");
            $stmt->execute([(int) $_POST['id']]);
            set_flash('success', 'Data poli berhasil dihapus.');
        }
    } catch (PDOException $ex) {
        set_flash('danger', 'Gagal memproses data poli: ' . $ex->getMessage());
    }
    redirect('index.php?page=polyclinics');
}

$polyclinics = $pdo->query("SELECT * FROM polyclinics ORDER BY id ASC")->fetchAll();
$editItem = null;
if (!empty($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM polyclinics WHERE id = ?");
    $stmt->execute([(int) $_GET['edit']]);
    $editItem = $stmt->fetch() ?: null;
}

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="row g-3">
    <?php if (has_role('ADMIN_KLINIK')): ?>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><?= $editItem ? 'Edit Poliklinik' : 'Tambah Poliklinik' ?></div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
                    <?php if ($editItem): ?>
                        <input type="hidden" name="id" value="<?= (int) $editItem['id'] ?>">
                    <?php endif; ?>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Kode Poli</label>
                        <input type="text" name="code" class="form-control" placeholder="POLI-UMUM" value="<?= e($editItem['code'] ?? '') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Nama Poli</label>
                        <input type="text" name="name" class="form-control" value="<?= e($editItem['name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Keterangan</label>
                        <textarea name="description" class="form-control" rows="3"><?= e($editItem['description'] ?? '') ?></textarea>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" id="poliActive" <?= ($editItem['is_active'] ?? 1) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="poliActive">Poli Aktif</label>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">Simpan</button>
                        <?php if ($editItem): ?>
                            <a href="<?= e(base_url('index.php?page=polyclinics')) ?>" class="btn btn-light">Batal</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="<?= has_role('ADMIN_KLINIK') ? 'col-lg-8' : 'col-12' ?>">
        <div class="card">
            <div class="card-header">Daftar Poliklinik</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Poli</th>
                            <th>Keterangan</th>
                            <th>Status</th>
                            <?php if (has_role('ADMIN_KLINIK')): ?><th class="text-end">Aksi</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($polyclinics as $pl): ?>
                        <tr>
                            <td><span class="code-pill"><?= e($pl['code']) ?></span></td>
                            <td class="fw-semibold"><?= e($pl['name']) ?></td>
                            <td class="small text-muted"><?= e($pl['description']) ?></td>
                            <td><?= $pl['is_active'] ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">Nonaktif</span>' ?></td>
                            <?php if (has_role('ADMIN_KLINIK')): ?>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(base_url('index.php?page=polyclinics&edit=' . $pl['id'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $pl['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Hapus poli <?= e($pl['name']) ?>?"><i class="bi bi-trash"></i></button>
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
