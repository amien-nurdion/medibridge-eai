<?php
declare(strict_types=1);
mw_require_login();

$pdo = get_integration_db();
$pageTitle = 'Dashboard Integrasi EAI';
$activePage = 'dashboard';

$stats = [
    'total_logs' => (int) $pdo->query("SELECT COUNT(*) FROM integration_logs")->fetchColumn(),
    'success_logs' => (int) $pdo->query("SELECT COUNT(*) FROM integration_logs WHERE status IN ('SUCCESS','TRANSFORM_SUCCESS','WEBHOOK_SUCCESS','QUEUED')")->fetchColumn(),
    'failed_logs' => (int) $pdo->query("SELECT COUNT(*) FROM integration_logs WHERE status IN ('FAILED','UNMAPPED','TRANSFORM_FAILED','UNAUTHORIZED','WEBHOOK_FORWARD_FAILED')")->fetchColumn(),
    'queue_pending' => (int) $pdo->query("SELECT COUNT(*) FROM integration_queue WHERE status = 'PENDING'")->fetchColumn(),
    'queue_retries' => (int) $pdo->query("SELECT COALESCE(SUM(GREATEST(attempts - 1, 0)), 0) FROM integration_queue")->fetchColumn(),
    'active_mappings' => (int) $pdo->query("SELECT COUNT(*) FROM drug_code_mappings WHERE is_active = 1")->fetchColumn(),
    'duplicate_hits' => (int) $pdo->query("SELECT COALESCE(SUM(duplicate_hits), 0) FROM idempotency_requests")->fetchColumn(),
    'webhooks_total' => (int) $pdo->query("SELECT COUNT(*) FROM webhook_events")->fetchColumn(),
];

$byStatus = $pdo->query("SELECT status, COUNT(*) AS total FROM integration_logs GROUP BY status ORDER BY total DESC")->fetchAll();
$recentLogs = $pdo->query("SELECT * FROM integration_logs ORDER BY id DESC LIMIT 10")->fetchAll();

require __DIR__ . '/layout_header.php';
?>

<!-- Visualisasi Aliran Data 3 Komponen -->
<div class="flow-box mb-4">
    <div class="flow-node">
        <div class="small text-primary fw-bold"><i class="bi bi-hospital me-1"></i>Sistem Klinik</div>
        <div class="small text-muted">PHP 8 + MySQL (clinic_db)</div>
        <span class="badge bg-primary-subtle text-primary mt-1">Kode: KLIN-xxx</span>
    </div>
    <div class="text-purple fw-bold"><i class="bi bi-arrow-left-right fs-4"></i><div style="font-size:0.7rem;">REST + X-API-KEY</div></div>
    <div class="flow-node mw-node">
        <div class="small text-purple fw-bold"><i class="bi bi-diagram-3 me-1"></i>Integration Middleware</div>
        <div class="small text-muted">Adapter • Queue • Idempotency</div>
        <span class="badge bg-purple-soft mt-1"><?= $stats['active_mappings'] ?> Mapping Aktif</span>
    </div>
    <div class="text-purple fw-bold"><i class="bi bi-arrow-left-right fs-4"></i><div style="font-size:0.7rem;">Worker + Webhook</div></div>
    <div class="flow-node">
        <div class="small text-success fw-bold"><i class="bi bi-capsule me-1"></i>Sistem Farmasi</div>
        <div class="small text-muted">Flask + PostgreSQL (pharmacy_db)</div>
        <span class="badge bg-success-subtle text-success mt-1">Kode: FARM-xxx</span>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-label">Total Transaksi Log</div>
            <div class="stat-value mt-1"><?= $stats['total_logs'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card border-start border-4 border-success">
            <div class="stat-label">Transaksi Berhasil</div>
            <div class="stat-value text-success mt-1"><?= $stats['success_logs'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card border-start border-4 border-danger">
            <div class="stat-label">Transaksi Gagal / Error</div>
            <div class="stat-value text-danger mt-1"><?= $stats['failed_logs'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card border-start border-4 border-warning">
            <div class="stat-label">Antrean Pending / Total Retry</div>
            <div class="stat-value text-warning mt-1"><?= $stats['queue_pending'] ?> <small class="fs-6 text-muted">/ <?= $stats['queue_retries'] ?> retry</small></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">Grafik Distribusi Status Integrasi</div>
            <div class="card-body">
                <canvas id="mwStatusChart" height="210"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Ringkasan Keandalan EAI</span>
                <a href="<?= mw_e(mw_base_url('index.php?page=queue')) ?>" class="btn btn-sm btn-purple">Kelola Antrean</a>
            </div>
            <div class="card-body">
                <div class="row g-3 text-center mb-3">
                    <div class="col-4">
                        <div class="p-3 bg-light rounded">
                            <div class="small text-muted">Mapping Obat Aktif</div>
                            <div class="fs-4 fw-bold text-purple"><?= $stats['active_mappings'] ?></div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-3 bg-light rounded">
                            <div class="small text-muted">Duplikat Dicegah</div>
                            <div class="fs-4 fw-bold text-primary"><?= $stats['duplicate_hits'] ?></div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-3 bg-light rounded">
                            <div class="small text-muted">Webhook Diterima</div>
                            <div class="fs-4 fw-bold text-success"><?= $stats['webhooks_total'] ?></div>
                        </div>
                    </div>
                </div>
                <div class="alert alert-light border small mb-0">
                    <div class="fw-semibold mb-1"><i class="bi bi-terminal me-1 text-purple"></i>Perintah Menjalankan PHP CLI Worker (Windows / XAMPP):</div>
                    <code>&amp; "C:\xampp 8.2 new\php\php.exe" "C:\xampp 8.2 new\htdocs\medibridge-eai\integration-middleware\workers\queue_worker.php"</code>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Log Integrasi Terbaru</span>
        <a href="<?= mw_e(mw_base_url('index.php?page=logs')) ?>" class="btn btn-sm btn-outline-secondary">Lihat Semua Log</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead><tr><th>Waktu</th><th>Arah</th><th>Endpoint</th><th>HTTP</th><th>Status</th><th>Request / TX ID</th><th>Error</th></tr></thead>
            <tbody>
            <?php if (empty($recentLogs)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada log transaksi integrasi.</td></tr>
            <?php else: ?>
                <?php foreach ($recentLogs as $l): ?>
                <tr>
                    <td class="text-muted text-nowrap"><?= mw_e($l['created_at']) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= mw_e($l['source_system'] . ' → ' . $l['target_system']) ?></span></td>
                    <td><code><?= mw_e($l['http_method'] . ' ' . $l['endpoint']) ?></code></td>
                    <td><?= mw_e((string) ($l['http_status_code'] ?? '-')) ?></td>
                    <td><?= mw_status_badge($l['status']) ?></td>
                    <td><code><?= mw_e($l['transaction_id'] ?: $l['request_id'] ?: '-') ?></code></td>
                    <td class="text-danger"><?= mw_e($l['error_message'] ?: '-') ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$labels = array_column($byStatus, 'status');
$counts = array_map('intval', array_column($byStatus, 'total'));
$extraScripts = '<script>
document.addEventListener("DOMContentLoaded", () => {
    const ctx = document.getElementById("mwStatusChart");
    if (ctx) {
        new Chart(ctx, {
            type: "doughnut",
            data: {
                labels: ' . json_encode($labels ?: ['Belum Ada Log']) . ',
                datasets: [{ data: ' . json_encode($counts ?: [1]) . ', backgroundColor: ["#16a34a","#6d28d9","#f59e0b","#dc2626","#0284c7","#64748b"] }]
            },
            options: { responsive: true, plugins: { legend: { position: "bottom" } } }
        });
    }
});
</script>';
require __DIR__ . '/layout_footer.php';
