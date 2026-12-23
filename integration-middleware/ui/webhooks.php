<?php
declare(strict_types=1);
mw_require_login();

require_once __DIR__ . '/../services/WebhookService.php';

$pdo = get_integration_db();
$pageTitle = 'Webhook Monitoring (Farmasi → Middleware → Klinik)';
$activePage = 'webhooks';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mw_require_csrf();
    if (mw_is_admin() && ($_POST['action'] ?? '') === 'reforward') {
        $wid = (int) $_POST['id'];
        $res = WebhookService::forwardToClinic($wid);
        mw_flash($res['forwarded'] ? 'success' : 'danger', $res['forwarded'] ? "Webhook #{$wid} berhasil diteruskan ke Klinik." : ($res['error'] ?? 'Gagal meneruskan webhook.'));
    }
    mw_redirect('index.php?page=webhooks');
}

$events = $pdo->query("SELECT * FROM webhook_events ORDER BY id DESC LIMIT 100")->fetchAll();
require __DIR__ . '/layout_header.php';
?>
<div class="card">
    <div class="card-header">Daftar Webhook Status Masuk dari Sistem Farmasi (<?= count($events) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead><tr><th>Diterima</th><th>Event ID</th><th>External Rx ID</th><th>Status Farmasi</th><th>Forward ke Klinik</th><th>Percobaan</th><th>Error</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            <?php if (empty($events)): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">Belum ada webhook status masuk dari Farmasi.</td></tr>
            <?php else: ?>
                <?php foreach ($events as $ev): ?>
                <tr>
                    <td class="text-muted text-nowrap"><?= mw_e($ev['received_at']) ?></td>
                    <td><code><?= mw_e($ev['event_id']) ?></code></td>
                    <td><code><?= mw_e($ev['external_prescription_id']) ?></code></td>
                    <td><span class="badge bg-success-subtle text-success border"><?= mw_e($ev['event_status']) ?></span></td>
                    <td><?= mw_status_badge($ev['forward_status']) ?></td>
                    <td><?= (int) $ev['forward_attempts'] ?></td>
                    <td class="text-danger"><?= mw_e($ev['last_error'] ?: '-') ?></td>
                    <td class="text-end">
                        <?php if (mw_is_admin() && $ev['forward_status'] !== 'FORWARDED'): ?>
                        <form method="post" class="d-inline">
                            <?= mw_csrf_field() ?>
                            <input type="hidden" name="action" value="reforward">
                            <input type="hidden" name="id" value="<?= (int) $ev['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-primary">Kirim Ulang ke Klinik</button>
                        </form>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/layout_footer.php'; ?>
