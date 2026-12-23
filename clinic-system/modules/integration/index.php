<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK', 'DOKTER', 'PETUGAS_PENDAFTARAN']);

$pdo = get_clinic_db();
$pageTitle = 'Status Integrasi Resep';
$activePage = 'integration_status';

$filterStatus = trim((string) ($_GET['status'] ?? ''));
$sql = "
    SELECT pr.*, p.medical_record_number, p.full_name AS patient_name, d.full_name AS doctor_name
    FROM prescriptions pr
    JOIN patients p ON p.id = pr.patient_id
    JOIN doctors d ON d.id = pr.doctor_id
";
$params = [];
if ($filterStatus !== '') {
    $sql .= " WHERE pr.status = ?";
    $params[] = $filterStatus;
}
$sql .= " ORDER BY pr.updated_at DESC, pr.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-diagram-3 text-primary me-1"></i>Pemantauan Status Integrasi Klinik → Middleware → Farmasi</span>
        <form class="d-flex gap-2" method="get">
            <input type="hidden" name="page" value="integration_status">
            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <?php foreach (['DRAFT','VALIDATED','QUEUED','SENT','RECEIVED','VALIDATED_PHARMACY','PROCESSING','READY','DISPENSED','REJECTED','FAILED'] as $st): ?>
                    <option value="<?= $st ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>No. Resep</th>
                    <th>Pasien</th>
                    <th>Transaction ID</th>
                    <th>ID Farmasi</th>
                    <th>Status Terkini</th>
                    <th>Dikirim Pada</th>
                    <th>Error Terakhir</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada data resep untuk status ini.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="fw-semibold"><?= e($r['prescription_number']) ?></td>
                    <td>
                        <div><?= e($r['patient_name']) ?></div>
                        <small class="text-muted"><?= e($r['medical_record_number']) ?></small>
                    </td>
                    <td><code class="small"><?= e($r['integration_transaction_id'] ?: '-') ?></code></td>
                    <td><?= $r['pharmacy_prescription_id'] ? '<span class="badge bg-success-subtle text-success">#' . e($r['pharmacy_prescription_id']) . '</span>' : '-' ?></td>
                    <td><?= prescription_status_badge($r['status']) ?></td>
                    <td class="small text-muted"><?= e($r['sent_at'] ?: '-') ?></td>
                    <td class="small text-danger"><?= e($r['last_integration_error'] ?: '-') ?></td>
                    <td class="text-end">
                        <a href="<?= e(base_url('index.php?page=prescription_detail&id=' . $r['id'])) ?>" class="btn btn-sm btn-outline-primary">Detail</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../../includes/layout_footer.php'; ?>
