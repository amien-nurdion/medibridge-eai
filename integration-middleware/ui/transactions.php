<?php
declare(strict_types=1);
mw_require_login();

$pdo = get_integration_db();
$pageTitle = 'Monitoring Transaksi & Idempotency';
$activePage = 'transactions';

$idempRows = $pdo->query("
    SELECT ir.*, q.status AS queue_status, q.attempts, q.prescription_number, q.error_message
    FROM idempotency_requests ir
    LEFT JOIN integration_queue q ON q.idempotency_key = ir.idempotency_key
    ORDER BY ir.id DESC
    LIMIT 100
")->fetchAll();

require __DIR__ . '/layout_header.php';
?>
<div class="card">
    <div class="card-header">Daftar Transaksi Resep &amp; Proteksi Idempotency (<?= count($idempRows) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Transaction ID</th>
                    <th>Idempotency Key</th>
                    <th>No. Resep</th>
                    <th>Status Antrean</th>
                    <th>Duplikat Dicegah</th>
                    <th>Error</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($idempRows)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada transaksi tercatat.</td></tr>
            <?php else: ?>
                <?php foreach ($idempRows as $r): ?>
                <tr>
                    <td class="text-muted text-nowrap"><?= mw_e($r['created_at']) ?></td>
                    <td><code><?= mw_e($r['transaction_id']) ?></code></td>
                    <td><code><?= mw_e($r['idempotency_key']) ?></code></td>
                    <td class="fw-semibold"><?= mw_e($r['prescription_number'] ?: '-') ?></td>
                    <td><?= mw_status_badge((string) ($r['queue_status'] ?: 'UNKNOWN')) ?></td>
                    <td>
                        <?php if ((int) $r['duplicate_hits'] > 0): ?>
                            <span class="badge bg-info text-dark"><?= (int) $r['duplicate_hits'] ?>x dicegah</span>
                        <?php else: ?>
                            <span class="text-muted">0</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-danger"><?= mw_e($r['error_message'] ?: '-') ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/layout_footer.php'; ?>
