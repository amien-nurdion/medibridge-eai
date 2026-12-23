<?php
declare(strict_types=1);
mw_require_login();

require_once __DIR__ . '/../services/QueueService.php';

$pdo = get_integration_db();
$pageTitle = 'Antrean Integrasi (Database-Backed Queue)';
$activePage = 'queue';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mw_require_csrf();
    if (!mw_is_admin()) {
        mw_flash('danger', 'Hanya Integration Admin yang dapat mengelola antrean.');
        mw_redirect('index.php?page=queue');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'retry') {
        $jobId = (int) $_POST['id'];
        if (QueueService::resetForManualRetry($jobId)) {
            mw_flash('success', "Antrean #{$jobId} dijadwalkan ulang untuk diproses ulang oleh Worker.");
        } else {
            mw_flash('warning', "Antrean #{$jobId} tidak dapat di-retry.");
        }
    } elseif ($action === 'run_once') {
        $processed = 0;
        $summaries = [];
        while (true) {
            $job = QueueService::claimNextJob('web-manual-trigger');
            if (!$job) break;
            $processed++;
            $res = QueueService::processJob($job);
            $summaries[] = "#{$job['id']}: {$res['status']}";
        }
        mw_flash('info', $processed > 0 ? "Worker memproses {$processed} antrean (" . implode(', ', $summaries) . ")." : 'Tidak ada antrean PENDING yang siap diproses.');
    }
    mw_redirect('index.php?page=queue');
}

$filterStatus = trim((string) ($_GET['status'] ?? ''));
$sql = "SELECT * FROM integration_queue";
$params = [];
if ($filterStatus !== '') {
    $sql .= " WHERE status = ?";
    $params[] = $filterStatus;
}
$sql .= " ORDER BY id DESC LIMIT 100";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$jobs = $stmt->fetchAll();

require __DIR__ . '/layout_header.php';
?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-layers text-purple me-1"></i>Daftar Antrean `integration_queue` (<?= count($jobs) ?>)</span>
        <div class="d-flex gap-2 align-items-center">
            <form method="get" class="d-flex gap-2">
                <input type="hidden" name="page" value="queue">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    <?php foreach (['PENDING','PROCESSING','SUCCESS','FAILED'] as $st): ?>
                        <option value="<?= $st ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= $st ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php if (mw_is_admin()): ?>
            <form method="post" class="d-inline">
                <?= mw_csrf_field() ?>
                <input type="hidden" name="action" value="run_once">
                <button type="submit" class="btn btn-sm btn-purple">
                    <i class="bi bi-play-fill me-1"></i>Proses Antrean Sekarang (1 Siklus)
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>No. Resep &amp; TX ID</th>
                    <th>Status</th>
                    <th>Percobaan</th>
                    <th>Next Retry</th>
                    <th>Diproses Pada</th>
                    <th>Error</th>
                    <?php if (mw_is_admin()): ?><th class="text-end">Aksi</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($jobs)): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">Belum ada antrean integrasi.</td></tr>
            <?php else: ?>
                <?php foreach ($jobs as $j): ?>
                <tr>
                    <td>#<?= (int) $j['id'] ?></td>
                    <td>
                        <div class="fw-semibold"><?= mw_e($j['prescription_number'] ?: '-') ?></div>
                        <code><?= mw_e($j['transaction_id']) ?></code>
                    </td>
                    <td><?= mw_status_badge($j['status']) ?></td>
                    <td><?= (int) $j['attempts'] ?> / <?= (int) $j['max_attempts'] ?></td>
                    <td class="text-muted"><?= mw_e($j['next_retry_at'] ?: '-') ?></td>
                    <td class="text-muted"><?= mw_e($j['processed_at'] ?: '-') ?></td>
                    <td class="text-danger"><?= mw_e($j['error_message'] ?: '-') ?></td>
                    <?php if (mw_is_admin()): ?>
                    <td class="text-end">
                        <?php if (in_array($j['status'], ['FAILED', 'PENDING'], true)): ?>
                        <form method="post" class="d-inline">
                            <?= mw_csrf_field() ?>
                            <input type="hidden" name="action" value="retry">
                            <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-repeat me-1"></i>Retry Manual</button>
                        </form>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/layout_footer.php'; ?>
