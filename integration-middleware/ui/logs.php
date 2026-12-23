<?php
declare(strict_types=1);
mw_require_login();

$pdo = get_integration_db();
$pageTitle = 'Integration Logs (Audit Trail)';
$activePage = 'logs';

$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$endpoint = trim((string) ($_GET['endpoint'] ?? ''));

$where = ['1=1'];
$params = [];
if ($dateFrom !== '') { $where[] = 'DATE(created_at) >= ?'; $params[] = $dateFrom; }
if ($dateTo !== '') { $where[] = 'DATE(created_at) <= ?'; $params[] = $dateTo; }
if ($status !== '') { $where[] = 'status = ?'; $params[] = $status; }
if ($endpoint !== '') { $where[] = 'endpoint LIKE ?'; $params[] = '%' . $endpoint . '%'; }

$stmt = $pdo->prepare("SELECT * FROM integration_logs WHERE " . implode(' AND ', $where) . " ORDER BY id DESC LIMIT 150");
$stmt->execute($params);
$logs = $stmt->fetchAll();

require __DIR__ . '/layout_header.php';
?>

<div class="card mb-3">
    <div class="card-body">
        <form class="row g-2 align-items-end" method="get">
            <input type="hidden" name="page" value="logs">
            <div class="col-md-2">
                <label class="form-label small">Dari Tanggal</label>
                <input type="date" name="date_from" class="form-control form-control-sm" value="<?= mw_e($dateFrom) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Sampai Tanggal</label>
                <input type="date" name="date_to" class="form-control form-control-sm" value="<?= mw_e($dateTo) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <?php foreach (['SUCCESS','QUEUED','TRANSFORM_SUCCESS','WEBHOOK_SUCCESS','DUPLICATE','RETRYING','UNMAPPED','TRANSFORM_FAILED','UNAUTHORIZED','FAILED','WEBHOOK_FORWARD_FAILED'] as $st): ?>
                        <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= $st ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Endpoint</label>
                <input type="text" name="endpoint" class="form-control form-control-sm" placeholder="/prescriptions atau /stock/check" value="<?= mw_e($endpoint) ?>">
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-purple flex-fill">Filter</button>
                <a href="<?= mw_e(mw_base_url('index.php?page=logs')) ?>" class="btn btn-sm btn-light">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">Riwayat Integration Logs (<?= count($logs) ?> baris terbaru — secret/API Key disanitasi)</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Sistem</th>
                    <th>Endpoint</th>
                    <th>HTTP</th>
                    <th>Status</th>
                    <th>Durasi</th>
                    <th>TX / Req ID</th>
                    <th class="text-end">Payload</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($logs)): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada log yang cocok dengan filter.</td></tr>
            <?php else: ?>
                <?php foreach ($logs as $l): ?>
                <tr>
                    <td class="text-muted text-nowrap"><?= mw_e($l['created_at']) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= mw_e($l['source_system'] . ' → ' . $l['target_system']) ?></span></td>
                    <td><code><?= mw_e($l['http_method'] . ' ' . $l['endpoint']) ?></code></td>
                    <td><?= mw_e((string) ($l['http_status_code'] ?? '-')) ?></td>
                    <td><?= mw_status_badge($l['status']) ?></td>
                    <td><?= $l['duration_ms'] !== null ? ((int)$l['duration_ms'] . ' ms') : '-' ?></td>
                    <td>
                        <div><code><?= mw_e($l['transaction_id'] ?: '-') ?></code></div>
                        <small class="text-muted"><?= mw_e($l['request_id'] ?: '') ?></small>
                    </td>
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-outline-secondary btn-view-log"
                                data-req="<?= mw_e($l['request_payload'] ?? '') ?>"
                                data-res="<?= mw_e($l['response_payload'] ?? '') ?>"
                                data-err="<?= mw_e($l['error_message'] ?? '') ?>"
                                data-title="<?= mw_e($l['http_method'] . ' ' . $l['endpoint'] . ' (' . $l['status'] . ')') ?>">
                            <i class="bi bi-code-slash me-1"></i>Inspeksi
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Inspeksi Payload JSON -->
<div class="modal fade" id="logDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold" id="logModalTitle">Detail Payload Integrasi</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="logModalErrWrap" class="alert alert-danger py-2 small d-none"></div>
                <div class="fw-semibold small mb-1">Request Payload:</div>
                <pre class="json-view" id="logModalReq"></pre>
                <div class="fw-semibold small mb-1 mt-3">Response Payload:</div>
                <pre class="json-view" id="logModalRes"></pre>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script>
document.addEventListener("DOMContentLoaded", () => {
    const modalEl = document.getElementById("logDetailModal");
    const modal = new bootstrap.Modal(modalEl);
    const fmt = (raw) => {
        if (!raw) return "(kosong)";
        try { return JSON.stringify(JSON.parse(raw), null, 2); } catch { return raw; }
    };
    document.querySelectorAll(".btn-view-log").forEach(btn => {
        btn.addEventListener("click", () => {
            document.getElementById("logModalTitle").textContent = btn.dataset.title;
            document.getElementById("logModalReq").textContent = fmt(btn.dataset.req);
            document.getElementById("logModalRes").textContent = fmt(btn.dataset.res);
            const errWrap = document.getElementById("logModalErrWrap");
            if (btn.dataset.err) {
                errWrap.textContent = "Error: " + btn.dataset.err;
                errWrap.classList.remove("d-none");
            } else {
                errWrap.classList.add("d-none");
            }
            modal.show();
        });
    });
});
</script>';
require __DIR__ . '/layout_footer.php';
