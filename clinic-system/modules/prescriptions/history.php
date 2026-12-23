<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK', 'DOKTER', 'PETUGAS_PENDAFTARAN']);

$pdo = get_clinic_db();
$pageTitle = 'Riwayat Resep & Timeline Integrasi';
$activePage = 'prescription_history';

$q = trim((string) ($_GET['q'] ?? ''));
$sql = "
    SELECT h.*, pr.prescription_number, pr.integration_transaction_id, p.full_name AS patient_name, p.medical_record_number
    FROM prescription_status_histories h
    JOIN prescriptions pr ON pr.id = h.prescription_id
    JOIN patients p ON p.id = pr.patient_id
";
$params = [];
if ($q !== '') {
    $sql .= " WHERE pr.prescription_number LIKE ? OR p.full_name LIKE ? OR h.status LIKE ?";
    $like = '%' . $q . '%';
    $params = [$like, $like, $like];
}
$sql .= " ORDER BY h.id DESC LIMIT 100";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-clock-history text-primary me-1"></i>Riwayat Perubahan Status Resep</span>
        <form class="d-flex gap-2" method="get">
            <input type="hidden" name="page" value="prescription_history">
            <input type="text" name="q" class="form-control form-control-sm" placeholder="Cari No. Resep / Pasien..." value="<?= e($q) ?>">
            <button class="btn btn-sm btn-outline-primary" type="submit">Cari</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>No. Resep</th>
                    <th>Pasien</th>
                    <th>Sumber</th>
                    <th>Status</th>
                    <th>Event ID</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($logs)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada riwayat status.</td></tr>
            <?php else: ?>
                <?php foreach ($logs as $l): ?>
                <tr>
                    <td class="small text-muted text-nowrap"><?= e($l['created_at']) ?></td>
                    <td>
                        <a href="<?= e(base_url('index.php?page=prescription_detail&id=' . $l['prescription_id'])) ?>" class="fw-semibold text-decoration-none">
                            <?= e($l['prescription_number']) ?>
                        </a>
                    </td>
                    <td>
                        <div><?= e($l['patient_name']) ?></div>
                        <small class="text-muted"><?= e($l['medical_record_number']) ?></small>
                    </td>
                    <td><span class="badge bg-light text-dark border"><?= e($l['source']) ?></span></td>
                    <td><?= prescription_status_badge($l['status']) ?></td>
                    <td><code class="small"><?= e($l['external_event_id'] ?: '-') ?></code></td>
                    <td class="small"><?= e($l['note']) ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../../includes/layout_footer.php'; ?>
