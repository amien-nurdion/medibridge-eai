<?php
declare(strict_types=1);
mw_require_login();

require_once __DIR__ . '/../services/HttpClient.php';

$pdo = get_integration_db();
$pageTitle = 'API Monitoring & Konektivitas Layanan';
$activePage = 'api_monitoring';

$pharmacyHealth = HttpClient::request('GET', rtrim((string) mw_config('pharmacy_base_url'), '/') . '/api/v1/health', null, [], 3);
$clinicHealth = HttpClient::request('GET', rtrim((string) mw_config('clinic_base_url'), '/') . '/index.php?page=login', null, [], 3);

$endpointStats = $pdo->query("
    SELECT endpoint, http_method, COUNT(*) AS hits,
           SUM(CASE WHEN http_status_code BETWEEN 200 AND 299 THEN 1 ELSE 0 END) AS ok_hits,
           SUM(CASE WHEN http_status_code >= 400 OR http_status_code IS NULL THEN 1 ELSE 0 END) AS err_hits,
           ROUND(AVG(duration_ms), 1) AS avg_ms
    FROM integration_logs
    GROUP BY endpoint, http_method
    ORDER BY hits DESC
")->fetchAll();

require __DIR__ . '/layout_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted">Sistem A — Klinik (PHP 8 + MySQL)</div>
                    <div class="fw-semibold"><?= mw_e((string) mw_config('clinic_base_url')) ?></div>
                    <small class="text-muted">Latency: <?= (int) $clinicHealth['duration_ms'] ?> ms</small>
                </div>
                <?= $clinicHealth['ok'] ? '<span class="badge bg-success fs-6">ONLINE</span>' : '<span class="badge bg-danger fs-6">OFFLINE</span>' ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted">Sistem B — Farmasi (Python Flask + PostgreSQL)</div>
                    <div class="fw-semibold"><?= mw_e((string) mw_config('pharmacy_base_url')) ?></div>
                    <small class="text-muted">Latency: <?= (int) $pharmacyHealth['duration_ms'] ?> ms</small>
                </div>
                <?= $pharmacyHealth['ok'] ? '<span class="badge bg-success fs-6">ONLINE</span>' : '<span class="badge bg-danger fs-6">OFFLINE</span>' ?>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">Ringkasan Performa &amp; Trafik Endpoint REST API</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead><tr><th>Method</th><th>Endpoint</th><th class="text-end">Total Hit</th><th class="text-end">Sukses (2xx)</th><th class="text-end">Error (4xx/5xx)</th><th class="text-end">Rata-rata Latency</th></tr></thead>
            <tbody>
            <?php if (empty($endpointStats)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada statistik endpoint.</td></tr>
            <?php else: ?>
                <?php foreach ($endpointStats as $es): ?>
                <tr>
                    <td><span class="badge bg-purple-soft"><?= mw_e($es['http_method']) ?></span></td>
                    <td><code><?= mw_e($es['endpoint']) ?></code></td>
                    <td class="text-end fw-semibold"><?= (int) $es['hits'] ?></td>
                    <td class="text-end text-success"><?= (int) $es['ok_hits'] ?></td>
                    <td class="text-end text-danger"><?= (int) $es['err_hits'] ?></td>
                    <td class="text-end"><?= $es['avg_ms'] !== null ? ($es['avg_ms'] . ' ms') : '-' ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/layout_footer.php'; ?>
