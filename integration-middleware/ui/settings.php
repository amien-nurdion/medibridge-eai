<?php
declare(strict_types=1);
mw_require_login();

$pdo = get_integration_db();
$pageTitle = 'Pengaturan Integrasi Middleware';
$activePage = 'settings';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mw_require_csrf();
    if (!mw_is_admin()) {
        mw_flash('danger', 'Hanya Integration Admin yang dapat mengubah pengaturan.');
        mw_redirect('index.php?page=settings');
    }
    $stmt = $pdo->prepare("UPDATE integration_settings SET setting_value = ? WHERE setting_key = ? AND is_sensitive = 0");
    foreach ($_POST['settings'] ?? [] as $k => $v) {
        $stmt->execute([trim((string) $v), (string) $k]);
    }
    mw_flash('success', 'Pengaturan integrasi berhasil disimpan.');
    mw_redirect('index.php?page=settings');
}

$settings = $pdo->query("SELECT * FROM integration_settings WHERE is_sensitive = 0 ORDER BY id ASC")->fetchAll();
require __DIR__ . '/layout_header.php';
?>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">Parameter Antrean, Retry &amp; Timeout</div>
            <div class="card-body">
                <form method="post">
                    <?= mw_csrf_field() ?>
                    <?php foreach ($settings as $s): ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold"><?= mw_e($s['setting_key']) ?></label>
                        <input type="text" name="settings[<?= mw_e($s['setting_key']) ?>]" class="form-control" value="<?= mw_e($s['setting_value']) ?>" <?= mw_is_admin() ? '' : 'readonly' ?>>
                        <div class="form-text"><?= mw_e($s['description']) ?></div>
                    </div>
                    <?php endforeach; ?>
                    <?php if (mw_is_admin()): ?>
                        <button type="submit" class="btn btn-purple">Simpan Pengaturan</button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">Keamanan API Key &amp; Endpoint Terkonfigurasi</div>
            <div class="card-body small">
                <div class="alert alert-secondary py-2">
                    Seluruh secret <code>X-API-KEY</code> hanya disimpan pada file <code>config/local.php</code> di sisi server dan <strong>tidak pernah ditampilkan di halaman web maupun dicatat di log</strong>.
                </div>
                <table class="table table-sm mb-0">
                    <tr><td class="text-muted">Database Middleware</td><td><code>integration_db</code> (MySQL PDO)</td></tr>
                    <tr><td class="text-muted">Target URL Klinik</td><td><code><?= mw_e((string) mw_config('clinic_base_url')) ?></code></td></tr>
                    <tr><td class="text-muted">Target URL Farmasi</td><td><code><?= mw_e((string) mw_config('pharmacy_base_url')) ?></code></td></tr>
                    <tr><td class="text-muted">Key Klinik → Middleware</td><td><?= mw_config('clinic_inbound_api_key') ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-danger">Kosong</span>' ?></td></tr>
                    <tr><td class="text-muted">Key Middleware → Farmasi</td><td><?= mw_config('pharmacy_outbound_api_key') ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-danger">Kosong</span>' ?></td></tr>
                    <tr><td class="text-muted">Key Webhook Farmasi → Middleware</td><td><?= mw_config('pharmacy_webhook_api_key') ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-danger">Kosong</span>' ?></td></tr>
                    <tr><td class="text-muted">Key Callback Middleware → Klinik</td><td><?= mw_config('clinic_outbound_api_key') ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-danger">Kosong</span>' ?></td></tr>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/layout_footer.php'; ?>
