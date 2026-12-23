<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK', 'DOKTER', 'PETUGAS_PENDAFTARAN']);

$pdo = get_clinic_db();
$rxId = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT pr.*, p.medical_record_number, p.full_name AS patient_name, p.gender, p.birth_date,
           d.internal_id_number AS doctor_code, d.full_name AS doctor_name, pl.name AS polyclinic_name
    FROM prescriptions pr
    JOIN patients p ON p.id = pr.patient_id
    JOIN doctors d ON d.id = pr.doctor_id
    JOIN polyclinics pl ON pl.id = d.polyclinic_id
    WHERE pr.id = ?
");
$stmt->execute([$rxId]);
$rx = $stmt->fetch();

if (!$rx) {
    set_flash('danger', 'Resep tidak ditemukan.');
    redirect('index.php?page=prescriptions');
}

$isEditable = in_array($rx['status'], ['DRAFT', 'VALIDATED', 'FAILED'], true) && has_role(['ADMIN_KLINIK', 'DOKTER']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_item' && $isEditable) {
            $drugId = (int) $_POST['clinic_drug_id'];
            $stmtDrug = $pdo->prepare("SELECT * FROM clinic_drugs WHERE id = ?");
            $stmtDrug->execute([$drugId]);
            $drug = $stmtDrug->fetch();
            if (!$drug) {
                throw new RuntimeException('Obat Klinik tidak ditemukan.');
            }
            $qty = max(1, (int) $_POST['quantity']);

            $stmtAdd = $pdo->prepare("
                INSERT INTO prescription_items (prescription_id, clinic_drug_id, clinic_drug_code, drug_name, dosage, quantity, unit, frequency, usage_rules, duration)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtAdd->execute([
                $rxId,
                $drug['id'],
                $drug['clinic_drug_code'],
                $drug['drug_name'],
                trim((string) ($_POST['dosage'] ?: $drug['default_dosage'])),
                $qty,
                trim((string) ($_POST['unit'] ?: $drug['unit'])),
                trim((string) $_POST['frequency']),
                trim((string) $_POST['usage_rules']),
                trim((string) $_POST['duration']),
            ]);

            if ($rx['status'] === 'VALIDATED') {
                $pdo->prepare("UPDATE prescriptions SET status = 'DRAFT', validated_at = NULL WHERE id = ?")->execute([$rxId]);
                add_prescription_history($pdo, $rxId, 'DRAFT', 'CLINIC', 'Item obat ditambahkan; status kembali ke DRAFT untuk validasi ulang.', null, current_user()['id']);
            }
            set_flash('success', 'Item obat berhasil ditambahkan ke resep.');
        } elseif ($action === 'update_item' && $isEditable) {
            $stmtUp = $pdo->prepare("
                UPDATE prescription_items
                SET dosage = ?, quantity = ?, frequency = ?, usage_rules = ?, duration = ?
                WHERE id = ? AND prescription_id = ?
            ");
            $stmtUp->execute([
                trim((string) $_POST['dosage']),
                max(1, (int) $_POST['quantity']),
                trim((string) $_POST['frequency']),
                trim((string) $_POST['usage_rules']),
                trim((string) $_POST['duration']),
                (int) $_POST['item_id'],
                $rxId,
            ]);
            set_flash('success', 'Item obat berhasil diperbarui.');
        } elseif ($action === 'delete_item' && $isEditable) {
            $stmtDel = $pdo->prepare("DELETE FROM prescription_items WHERE id = ? AND prescription_id = ?");
            $stmtDel->execute([(int) $_POST['item_id'], $rxId]);
            set_flash('success', 'Item obat dihapus dari resep.');
        } elseif ($action === 'validate_rx' && has_role(['ADMIN_KLINIK', 'DOKTER'])) {
            $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM prescription_items WHERE prescription_id = ?");
            $stmtCnt->execute([$rxId]);
            $countItems = (int) $stmtCnt->fetchColumn();

            if ($countItems < 1) {
                throw new RuntimeException('Resep harus memiliki minimal 1 item obat sebelum divalidasi.');
            }
            $pdo->prepare("UPDATE prescriptions SET status = 'VALIDATED', validated_at = NOW(), last_integration_error = NULL WHERE id = ?")->execute([$rxId]);
            add_prescription_history($pdo, $rxId, 'VALIDATED', 'CLINIC', 'Resep telah divalidasi dokter dan siap dikirim ke Farmasi.', null, current_user()['id']);
            set_flash('success', 'Resep berhasil divalidasi! Sekarang Anda dapat cek stok atau mengirim resep ke Farmasi.');
        }
    } catch (Throwable $ex) {
        set_flash('danger', $ex->getMessage());
    }
    redirect('index.php?page=prescription_detail&id=' . $rxId);
}

$stmtItems = $pdo->prepare("SELECT * FROM prescription_items WHERE prescription_id = ? ORDER BY id ASC");
$stmtItems->execute([$rxId]);
$items = $stmtItems->fetchAll();

$stmtHist = $pdo->prepare("SELECT * FROM prescription_status_histories WHERE prescription_id = ? ORDER BY id DESC");
$stmtHist->execute([$rxId]);
$histories = $stmtHist->fetchAll();

$clinicDrugs = $pdo->query("SELECT * FROM clinic_drugs WHERE is_active = 1 ORDER BY clinic_drug_code ASC")->fetchAll();

$canSend = in_array($rx['status'], ['VALIDATED', 'FAILED'], true) && count($items) > 0;

$pageTitle = 'Detail Resep ' . $rx['prescription_number'];
$activePage = 'prescriptions';
require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="<?= e(base_url('index.php?page=prescriptions')) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar Resep
    </a>
    <div class="d-flex flex-wrap gap-2">
        <?php if (in_array($rx['status'], ['DRAFT', 'FAILED'], true) && has_role(['ADMIN_KLINIK', 'DOKTER'])): ?>
            <form method="post" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="validate_rx">
                <button type="submit" class="btn btn-info text-white btn-sm" <?= empty($items) ? 'disabled' : '' ?>>
                    <i class="bi bi-patch-check me-1"></i>Validasi Resep
                </button>
            </form>
        <?php endif; ?>

        <button type="button" class="btn btn-outline-primary btn-sm" id="btnCheckStock" <?= empty($items) ? 'disabled' : '' ?>>
            <i class="bi bi-box-seam me-1"></i>Cek Stok Real-Time (Sinkron)
        </button>

        <button type="button" class="btn btn-primary btn-sm" id="btnSendPharmacy" <?= $canSend ? '' : 'disabled' ?>
                title="<?= $canSend ? 'Kirim resep ke Farmasi via Integration Middleware' : 'Resep harus disimpan dan divalidasi terlebih dahulu' ?>">
            <i class="bi bi-send-check me-1"></i>Kirim Resep ke Farmasi
        </button>
    </div>
</div>

<?php if ($rx['status'] === 'DRAFT'): ?>
<div class="alert alert-warning py-2 small">
    <i class="bi bi-shield-exclamation me-1"></i>Resep masih berstatus <strong>DRAFT</strong>. Klik <strong>Validasi Resep</strong> terlebih dahulu sebelum tombol <em>Kirim Resep ke Farmasi</em> dapat digunakan.
</div>
<?php endif; ?>

<?php if (!empty($rx['last_integration_error'])): ?>
<div class="alert alert-danger py-2 small">
    <i class="bi bi-x-octagon me-1"></i><strong>Kesalahan Integrasi Terakhir:</strong> <?= e($rx['last_integration_error']) ?>
</div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-file-earmark-medical text-primary me-1"></i>Informasi Resep Elektronik</span>
                <span id="rxStatusBadge"><?= prescription_status_badge($rx['status']) ?></span>
            </div>
            <div class="card-body">
                <div class="row g-3 small">
                    <div class="col-md-4">
                        <div class="text-muted">Nomor Resep</div>
                        <div class="fw-semibold"><?= e($rx['prescription_number']) ?></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted">Tanggal Resep</div>
                        <div class="fw-semibold"><?= e($rx['prescription_date']) ?></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted">Idempotency Key</div>
                        <div><code class="small"><?= e($rx['idempotency_key']) ?></code></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted">Pasien</div>
                        <div class="fw-semibold"><?= e($rx['patient_name']) ?></div>
                        <div class="text-muted"><?= e($rx['medical_record_number']) ?></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted">Dokter &amp; Poli</div>
                        <div class="fw-semibold"><?= e($rx['doctor_name']) ?></div>
                        <div class="text-muted"><?= e($rx['polyclinic_name']) ?></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted">Transaction ID / Pharmacy ID</div>
                        <div id="rxTxInfo">
                            <code><?= e($rx['integration_transaction_id'] ?: '-') ?></code>
                            <?php if ($rx['pharmacy_prescription_id']): ?>
                                <span class="badge bg-success-subtle text-success ms-1">Farmasi #<?= e($rx['pharmacy_prescription_id']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted">Diagnosis</div>
                        <div class="fw-medium"><?= e($rx['diagnosis']) ?></div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted">Catatan Dokter</div>
                        <div><?= e($rx['doctor_notes'] ?: '-') ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Hasil Cek Stok Sinkron -->
        <div class="card mb-3 d-none" id="stockCheckCard">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-arrow-left-right text-primary me-1"></i>Hasil Pengecekan Stok Sinkron (Klinik → Middleware → Farmasi)</span>
                <span id="stockCheckSummary"></span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Kode Klinik</th>
                                <th>Kode Farmasi (Hasil Mapping)</th>
                                <th>Nama Obat</th>
                                <th>Diminta</th>
                                <th>Stok Farmasi</th>
                                <th>Ketersediaan</th>
                            </tr>
                        </thead>
                        <tbody id="stockCheckBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Daftar Item Obat -->
        <div class="card">
            <div class="card-header">Daftar Item Obat (Kode Internal Klinik)</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Kode Klinik</th>
                            <th>Nama Obat &amp; Dosis</th>
                            <th>Jumlah</th>
                            <th>Aturan Pakai</th>
                            <?php if ($isEditable): ?><th class="text-end">Aksi</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($items)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada item obat pada resep ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($items as $it): ?>
                        <tr>
                            <td><span class="code-pill"><?= e($it['clinic_drug_code']) ?></span></td>
                            <td>
                                <div class="fw-semibold"><?= e($it['drug_name']) ?></div>
                                <small class="text-muted">Dosis: <?= e($it['dosage']) ?></small>
                            </td>
                            <td><strong><?= (int) $it['quantity'] ?></strong> <?= e($it['unit']) ?></td>
                            <td class="small">
                                <div><?= e($it['frequency']) ?> — <?= e($it['usage_rules']) ?></div>
                                <small class="text-muted">Durasi: <?= e($it['duration']) ?></small>
                            </td>
                            <?php if ($isEditable): ?>
                            <td class="text-end text-nowrap">
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_item">
                                    <input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Hapus item obat <?= e($it['drug_name']) ?>?">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <?php if ($isEditable): ?>
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-plus-circle text-primary me-1"></i>Tambah Item Obat</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_item">
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Pilih Obat Klinik</label>
                        <select name="clinic_drug_id" class="form-select" id="selectClinicDrug" required>
                            <?php foreach ($clinicDrugs as $cd): ?>
                                <option value="<?= (int) $cd['id'] ?>"
                                        data-dosage="<?= e($cd['default_dosage']) ?>"
                                        data-unit="<?= e($cd['unit']) ?>">
                                    <?= e($cd['clinic_drug_code'] . ' — ' . $cd['drug_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-medium">Dosis</label>
                            <input type="text" name="dosage" id="inputDosage" class="form-control" value="<?= e($clinicDrugs[0]['default_dosage'] ?? '500 mg') ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-medium">Jumlah</label>
                            <input type="number" name="quantity" class="form-control" value="10" min="1" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-medium">Satuan</label>
                            <input type="text" name="unit" id="inputUnit" class="form-control" value="<?= e($clinicDrugs[0]['unit'] ?? 'Tablet') ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-medium">Frekuensi</label>
                            <input type="text" name="frequency" class="form-control" value="3x1 sehari" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Aturan Penggunaan</label>
                        <input type="text" name="usage_rules" class="form-control" value="Sesudah makan" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Durasi Penggunaan</label>
                        <input type="text" name="duration" class="form-control" value="5 hari" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-plus-lg me-1"></i>Tambahkan Obat
                    </button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header"><i class="bi bi-clock-history text-primary me-1"></i>Riwayat Status &amp; Integrasi</div>
            <div class="list-group list-group-flush small">
                <?php foreach ($histories as $h): ?>
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <?= prescription_status_badge($h['status']) ?>
                            <span class="badge bg-light text-dark border"><?= e($h['source']) ?></span>
                        </div>
                        <div><?= e($h['note']) ?></div>
                        <div class="text-muted mt-1" style="font-size:0.75rem;"><?= e($h['created_at']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php
$apiBase = base_url('api/v1/router.php');
$extraScripts = '<script>
document.addEventListener("DOMContentLoaded", () => {
    const drugSel = document.getElementById("selectClinicDrug");
    if (drugSel) {
        drugSel.addEventListener("change", () => {
            const opt = drugSel.options[drugSel.selectedIndex];
            document.getElementById("inputDosage").value = opt.dataset.dosage || "";
            document.getElementById("inputUnit").value = opt.dataset.unit || "";
        });
    }

    const csrfToken = document.querySelector("meta[name=csrf-token]")?.content || "";
    const rxId = ' . (int) $rxId . ';

    const btnCheck = document.getElementById("btnCheckStock");
    if (btnCheck) {
        btnCheck.addEventListener("click", async () => {
            setButtonLoading(btnCheck, true, "Mengecek Stok...");
            try {
                const res = await fetch("' . e($apiBase) . '?route=/clinic/api/v1/prescriptions/" + rxId + "/check-stock", {
                    method: "POST",
                    headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": csrfToken }
                });
                const data = await res.json();
                const card = document.getElementById("stockCheckCard");
                const tbody = document.getElementById("stockCheckBody");
                const summary = document.getElementById("stockCheckSummary");
                card.classList.remove("d-none");
                tbody.innerHTML = "";

                if (!res.ok || !data.success) {
                    summary.innerHTML = `<span class="badge bg-danger">${data.message || "Gagal cek stok"}</span>`;
                    const errList = data.errors || [];
                    if (errList.length) {
                        errList.forEach(er => {
                            tbody.innerHTML += `<tr class="table-danger"><td><code>${er.clinic_drug_code || "-"}</code></td><td colspan="5">${er.reason || er.message || "Belum dipetakan"}</td></tr>`;
                        });
                    } else {
                        tbody.innerHTML = `<tr class="table-danger"><td colspan="6">${data.message || "Middleware / Farmasi tidak merespons."}</td></tr>`;
                    }
                    showClinicToast("danger", data.message || "Cek stok gagal.");
                    return;
                }

                summary.innerHTML = data.available_all
                    ? `<span class="badge bg-success">Semua Item Tersedia</span>`
                    : `<span class="badge bg-warning text-dark">Sebagian Stok Tidak Cukup</span>`;

                (data.items || []).forEach(it => {
                    tbody.innerHTML += `<tr>
                        <td><span class="code-pill">${it.clinic_drug_code}</span></td>
                        <td><span class="badge bg-success-subtle text-success border">${it.pharmacy_drug_code}</span></td>
                        <td>${it.drug_name}</td>
                        <td>${it.requested_quantity}</td>
                        <td class="fw-semibold">${it.available_stock}</td>
                        <td>${it.sufficient ? `<span class="badge bg-success">Tersedia</span>` : `<span class="badge bg-danger">Tidak Cukup</span>`}</td>
                    </tr>`;
                });
                showClinicToast("success", "Pengecekan stok sinkron selesai.");
            } catch (err) {
                showClinicToast("danger", "Error jaringan saat cek stok: " + err.message);
            } finally {
                setButtonLoading(btnCheck, false);
            }
        });
    }

    const btnSend = document.getElementById("btnSendPharmacy");
    if (btnSend) {
        btnSend.addEventListener("click", async () => {
            if (!confirm("Kirim resep elektronik ini ke Sistem Farmasi melalui Integration Middleware?")) return;
            setButtonLoading(btnSend, true, "Mengirim ke Middleware...");
            try {
                const res = await fetch("' . e($apiBase) . '?route=/clinic/api/v1/prescriptions/" + rxId + "/send", {
                    method: "POST",
                    headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": csrfToken }
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    showClinicToast("success", data.message || "Resep berhasil masuk antrean Middleware.");
                    setTimeout(() => window.location.reload(), 900);
                } else {
                    showClinicToast("danger", data.message || "Gagal mengirim resep ke Middleware.");
                    setButtonLoading(btnSend, false);
                }
            } catch (err) {
                showClinicToast("danger", "Gagal menghubungi server: " + err.message);
                setButtonLoading(btnSend, false);
            }
        });
    }
});
</script>';
require __DIR__ . '/../../includes/layout_footer.php';
