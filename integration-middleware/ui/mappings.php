<?php
declare(strict_types=1);
mw_require_login();

$pdo = get_integration_db();
$pageTitle = 'Mapping Kode Obat (Klinik → Farmasi)';
$activePage = 'mappings';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mw_require_csrf();
    if (!mw_is_admin()) {
        mw_flash('danger', 'Hanya Integration Admin yang dapat mengubah mapping kode obat.');
        mw_redirect('index.php?page=mappings');
    }
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $stmt = $pdo->prepare("
                INSERT INTO drug_code_mappings (source_drug_code, source_drug_name, target_drug_code, target_drug_name, is_active)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                strtoupper(trim((string) $_POST['source_drug_code'])),
                trim((string) $_POST['source_drug_name']),
                strtoupper(trim((string) $_POST['target_drug_code'])),
                trim((string) $_POST['target_drug_name']),
                isset($_POST['is_active']) ? 1 : 0,
            ]);
            mw_flash('success', 'Mapping kode obat berhasil ditambahkan.');
        } elseif ($action === 'update') {
            $stmt = $pdo->prepare("
                UPDATE drug_code_mappings
                SET source_drug_code = ?, source_drug_name = ?, target_drug_code = ?, target_drug_name = ?, is_active = ?
                WHERE id = ?
            ");
            $stmt->execute([
                strtoupper(trim((string) $_POST['source_drug_code'])),
                trim((string) $_POST['source_drug_name']),
                strtoupper(trim((string) $_POST['target_drug_code'])),
                trim((string) $_POST['target_drug_name']),
                isset($_POST['is_active']) ? 1 : 0,
                (int) $_POST['id'],
            ]);
            mw_flash('success', 'Mapping kode obat berhasil diperbarui.');
        } elseif ($action === 'toggle') {
            $pdo->prepare("UPDATE drug_code_mappings SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?")->execute([(int) $_POST['id']]);
            mw_flash('success', 'Status aktif mapping diperbarui.');
        }
    } catch (PDOException $ex) {
        mw_flash('danger', 'Gagal memproses mapping: ' . $ex->getMessage());
    }
    mw_redirect('index.php?page=mappings');
}

$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    $stmt = $pdo->prepare("SELECT * FROM drug_code_mappings WHERE source_drug_code LIKE ? OR source_drug_name LIKE ? OR target_drug_code LIKE ? OR target_drug_name LIKE ? ORDER BY source_drug_code ASC");
    $like = '%' . $q . '%';
    $stmt->execute([$like, $like, $like, $like]);
    $mappings = $stmt->fetchAll();
} else {
    $mappings = $pdo->query("SELECT * FROM drug_code_mappings ORDER BY source_drug_code ASC")->fetchAll();
}

$editItem = null;
if (!empty($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM drug_code_mappings WHERE id = ?");
    $stmt->execute([(int) $_GET['edit']]);
    $editItem = $stmt->fetch() ?: null;
}

// Deteksi kode obat yang belum dipetakan dari log error UNMAPPED
$unmappedLogs = $pdo->query("
    SELECT DISTINCT error_message, created_at
    FROM integration_logs
    WHERE status = 'UNMAPPED'
    ORDER BY id DESC
    LIMIT 15
")->fetchAll();

require __DIR__ . '/layout_header.php';
?>

<div class="row g-3">
    <?php if (mw_is_admin()): ?>
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header"><?= $editItem ? 'Edit Mapping Kode Obat' : 'Tambah Mapping Kode Obat' ?></div>
            <div class="card-body">
                <form method="post">
                    <?= mw_csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
                    <?php if ($editItem): ?><input type="hidden" name="id" value="<?= (int) $editItem['id'] ?>"><?php endif; ?>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Kode Obat Klinik (Source)</label>
                        <input type="text" name="source_drug_code" class="form-control" placeholder="KLIN-001" value="<?= mw_e($editItem['source_drug_code'] ?? '') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Nama Obat Klinik</label>
                        <input type="text" name="source_drug_name" class="form-control" value="<?= mw_e($editItem['source_drug_name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Kode Obat Farmasi (Target)</label>
                        <input type="text" name="target_drug_code" class="form-control" placeholder="FARM-101" value="<?= mw_e($editItem['target_drug_code'] ?? '') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Nama Obat Farmasi</label>
                        <input type="text" name="target_drug_name" class="form-control" value="<?= mw_e($editItem['target_drug_name'] ?? '') ?>" required>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" id="mapAct" <?= ($editItem['is_active'] ?? 1) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="mapAct">Mapping Aktif (Digunakan Adapter)</label>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-purple flex-fill">Simpan Mapping</button>
                        <?php if ($editItem): ?><a href="<?= mw_e(mw_base_url('index.php?page=mappings')) ?>" class="btn btn-light">Batal</a><?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header text-danger"><i class="bi bi-exclamation-octagon me-1"></i>Deteksi Kode Belum Dipetakan</div>
            <div class="list-group list-group-flush small">
                <?php if (empty($unmappedLogs)): ?>
                    <div class="p-3 text-muted text-center">Tidak ada deteksi kode obat yang belum dipetakan.</div>
                <?php else: ?>
                    <?php foreach ($unmappedLogs as $ul): ?>
                        <div class="list-group-item">
                            <div class="text-danger fw-medium"><?= mw_e($ul['error_message']) ?></div>
                            <div class="text-muted" style="font-size:0.74rem;"><?= mw_e($ul['created_at']) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="<?= mw_is_admin() ? 'col-lg-8' : 'col-12' ?>">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>Master Mapping Kode Obat (<?= count($mappings) ?>)</span>
                <form method="get" class="d-flex gap-2">
                    <input type="hidden" name="page" value="mappings">
                    <input type="text" name="q" class="form-control form-control-sm" placeholder="Cari KLIN / FARM / Nama..." value="<?= mw_e($q) ?>">
                    <button class="btn btn-sm btn-outline-secondary" type="submit">Cari</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Kode Klinik</th>
                            <th>Nama Obat Klinik</th>
                            <th></th>
                            <th>Kode Farmasi</th>
                            <th>Nama Obat Farmasi</th>
                            <th>Status</th>
                            <?php if (mw_is_admin()): ?><th class="text-end">Aksi</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($mappings as $m): ?>
                        <tr>
                            <td><span class="badge bg-primary-subtle text-primary border"><?= mw_e($m['source_drug_code']) ?></span></td>
                            <td class="small"><?= mw_e($m['source_drug_name']) ?></td>
                            <td class="text-purple"><i class="bi bi-arrow-right"></i></td>
                            <td><span class="badge bg-success-subtle text-success border"><?= mw_e($m['target_drug_code']) ?></span></td>
                            <td class="small"><?= mw_e($m['target_drug_name']) ?></td>
                            <td><?= $m['is_active'] ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">Nonaktif</span>' ?></td>
                            <?php if (mw_is_admin()): ?>
                            <td class="text-end text-nowrap">
                                <a href="<?= mw_e(mw_base_url('index.php?page=mappings&edit=' . $m['id'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                                <form method="post" class="d-inline">
                                    <?= mw_csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $m['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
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
<?php require __DIR__ . '/layout_footer.php'; ?>
