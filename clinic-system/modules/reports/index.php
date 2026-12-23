<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']);

$pdo = get_clinic_db();
$pageTitle = 'Laporan Pelayanan & Integrasi Klinik';
$activePage = 'reports';

$dateFrom = $_GET['from'] ?? date('Y-m-01');
$dateTo = $_GET['to'] ?? date('Y-m-d');

$stmtReg = $pdo->prepare("
    SELECT pl.name AS polyclinic_name, COUNT(r.id) AS total_reg,
           SUM(CASE WHEN r.status = 'COMPLETED' THEN 1 ELSE 0 END) AS completed_reg
    FROM polyclinics pl
    LEFT JOIN registrations r ON r.polyclinic_id = pl.id AND r.visit_date BETWEEN ? AND ?
    GROUP BY pl.id, pl.name
    ORDER BY pl.name
");
$stmtReg->execute([$dateFrom, $dateTo]);
$poliSummary = $stmtReg->fetchAll();

$stmtRx = $pdo->prepare("
    SELECT status, COUNT(*) AS total
    FROM prescriptions
    WHERE prescription_date BETWEEN ? AND ?
    GROUP BY status
    ORDER BY total DESC
");
$stmtRx->execute([$dateFrom, $dateTo]);
$rxSummary = $stmtRx->fetchAll();

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="card mb-3 no-print">
    <div class="card-body">
        <form class="row g-2 align-items-end" method="get">
            <input type="hidden" name="page" value="reports">
            <div class="col-md-3">
                <label class="form-label small fw-medium">Dari Tanggal</label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= e($dateFrom) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-medium">Sampai Tanggal</label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= e($dateTo) ?>">
            </div>
            <div class="col-md-6 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Tampilkan</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak Laporan</button>
            </div>
        </form>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Rekap Pendaftaran per Poliklinik (<?= e($dateFrom) ?> s/d <?= e($dateTo) ?>)</div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr><th>Poliklinik</th><th class="text-end">Total Kunjungan</th><th class="text-end">Selesai Diperiksa</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($poliSummary as $row): ?>
                        <tr>
                            <td class="fw-medium"><?= e($row['polyclinic_name']) ?></td>
                            <td class="text-end"><?= (int) $row['total_reg'] ?></td>
                            <td class="text-end"><?= (int) $row['completed_reg'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Rekap Resep Elektronik per Status (<?= e($dateFrom) ?> s/d <?= e($dateTo) ?>)</div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr><th>Status Resep</th><th class="text-end">Jumlah</th></tr>
                    </thead>
                    <tbody>
                    <?php if (empty($rxSummary)): ?>
                        <tr><td colspan="2" class="text-center text-muted py-4">Tidak ada resep pada rentang tanggal ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rxSummary as $r): ?>
                        <tr>
                            <td><?= prescription_status_badge($r['status']) ?></td>
                            <td class="text-end fw-semibold"><?= (int) $r['total'] ?></td>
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
