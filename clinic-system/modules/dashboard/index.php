<?php
declare(strict_types=1);
require_login();

$pdo = get_clinic_db();
$pageTitle = 'Dashboard Klinik';
$activePage = 'dashboard';

$stats = [
    'patients' => (int) $pdo->query("SELECT COUNT(*) FROM patients")->fetchColumn(),
    'reg_today' => (int) $pdo->query("SELECT COUNT(*) FROM registrations WHERE visit_date = CURDATE()")->fetchColumn(),
    'examinations' => (int) $pdo->query("SELECT COUNT(*) FROM examinations")->fetchColumn(),
    'prescriptions' => (int) $pdo->query("SELECT COUNT(*) FROM prescriptions")->fetchColumn(),
    'rx_sent' => (int) $pdo->query("SELECT COUNT(*) FROM prescriptions WHERE status IN ('SENT','RECEIVED','VALIDATED_PHARMACY','PROCESSING','READY','DISPENSED')")->fetchColumn(),
    'rx_pending' => (int) $pdo->query("SELECT COUNT(*) FROM prescriptions WHERE status IN ('DRAFT','VALIDATED','QUEUED')")->fetchColumn(),
    'rx_failed' => (int) $pdo->query("SELECT COUNT(*) FROM prescriptions WHERE status IN ('FAILED','REJECTED')")->fetchColumn(),
];

$statusRows = $pdo->query("SELECT status, COUNT(*) AS total FROM prescriptions GROUP BY status")->fetchAll();
$chartLabels = array_map(fn($r) => $r['status'], $statusRows);
$chartCounts = array_map(fn($r) => (int) $r['total'], $statusRows);

$reg7Days = $pdo->query("
    SELECT visit_date, COUNT(*) AS total
    FROM registrations
    WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY visit_date
    ORDER BY visit_date ASC
")->fetchAll();

$recentActivities = $pdo->query("
    SELECT h.created_at, h.status, h.source, h.note, p.prescription_number, pt.full_name AS patient_name
    FROM prescription_status_histories h
    JOIN prescriptions p ON p.id = h.prescription_id
    JOIN patients pt ON pt.id = p.patient_id
    ORDER BY h.id DESC
    LIMIT 10
")->fetchAll();

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-label"><i class="bi bi-people text-primary me-1"></i>Total Pasien</div>
            <div class="stat-value mt-1"><?= $stats['patients'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-label"><i class="bi bi-calendar-check text-primary me-1"></i>Pendaftaran Hari Ini</div>
            <div class="stat-value mt-1"><?= $stats['reg_today'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-label"><i class="bi bi-heart-pulse text-primary me-1"></i>Total Pemeriksaan</div>
            <div class="stat-value mt-1"><?= $stats['examinations'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-label"><i class="bi bi-file-earmark-medical text-primary me-1"></i>Total Resep Elektronik</div>
            <div class="stat-value mt-1"><?= $stats['prescriptions'] ?></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card border-start border-4 border-success">
            <div class="stat-label">Resep Berhasil Dikirim / Diproses Farmasi</div>
            <div class="stat-value text-success mt-1"><?= $stats['rx_sent'] ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card border-start border-4 border-warning">
            <div class="stat-label">Resep Menunggu Pengiriman (Draft/Validated/Queued)</div>
            <div class="stat-value text-warning mt-1"><?= $stats['rx_pending'] ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card border-start border-4 border-danger">
            <div class="stat-label">Resep Gagal Dikirim / Ditolak</div>
            <div class="stat-value text-danger mt-1"><?= $stats['rx_failed'] ?></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-pie-chart me-1 text-primary"></i>Distribusi Status Resep Elektronik</span>
                <a href="<?= e(base_url('index.php?page=prescriptions')) ?>" class="btn btn-sm btn-outline-primary">Lihat Resep</a>
            </div>
            <div class="card-body">
                <canvas id="rxStatusChart" height="200"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-graph-up me-1 text-primary"></i>Pendaftaran 7 Hari Terakhir</span>
                <a href="<?= e(base_url('index.php?page=registrations')) ?>" class="btn btn-sm btn-outline-primary">Pendaftaran</a>
            </div>
            <div class="card-body">
                <canvas id="regTrendChart" height="200"></canvas>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-activity me-1 text-primary"></i>Aktivitas Resep &amp; Integrasi Terbaru</span>
        <a href="<?= e(base_url('index.php?page=integration_status')) ?>" class="btn btn-sm btn-primary">Pantau Status Integrasi</a>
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
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($recentActivities)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada aktivitas.</td></tr>
            <?php else: ?>
                <?php foreach ($recentActivities as $act): ?>
                <tr>
                    <td class="small text-muted"><?= e($act['created_at']) ?></td>
                    <td class="fw-semibold"><?= e($act['prescription_number']) ?></td>
                    <td><?= e($act['patient_name']) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= e($act['source']) ?></span></td>
                    <td><?= prescription_status_badge($act['status']) ?></td>
                    <td class="small"><?= e($act['note']) ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$extraScripts = '<script>
document.addEventListener("DOMContentLoaded", () => {
    const rxLabels = ' . json_encode($chartLabels) . ';
    const rxCounts = ' . json_encode($chartCounts) . ';
    const ctx1 = document.getElementById("rxStatusChart");
    if (ctx1) {
        new Chart(ctx1, {
            type: "doughnut",
            data: {
                labels: rxLabels.length ? rxLabels : ["Belum Ada Data"],
                datasets: [{ data: rxCounts.length ? rxCounts : [1], backgroundColor: ["#0d6efd","#0dcaf0","#ffc107","#198754","#dc3545","#6c757d","#6610f2"] }]
            },
            options: { responsive: true, plugins: { legend: { position: "bottom" } } }
        });
    }
    const regLabels = ' . json_encode(array_column($reg7Days, 'visit_date')) . ';
    const regCounts = ' . json_encode(array_map('intval', array_column($reg7Days, 'total'))) . ';
    const ctx2 = document.getElementById("regTrendChart");
    if (ctx2) {
        new Chart(ctx2, {
            type: "bar",
            data: {
                labels: regLabels.length ? regLabels : ["Hari Ini"],
                datasets: [{ label: "Pendaftaran", data: regCounts.length ? regCounts : [0], backgroundColor: "#0b5ed7", borderRadius: 6 }]
            },
            options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
        });
    }
});
</script>';
require __DIR__ . '/../../includes/layout_footer.php';
