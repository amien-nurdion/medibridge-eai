<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK', 'DOKTER', 'PETUGAS_PENDAFTARAN']);

$pdo = get_clinic_db();
$pageTitle = 'Resep Elektronik (E-Prescription)';
$activePage = 'prescriptions';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_role(['ADMIN_KLINIK', 'DOKTER']);
    $action = $_POST['action'] ?? '';
    if ($action === 'create_rx') {
        $examId = (int) $_POST['examination_id'];
        try {
            $stmtEx = $pdo->prepare("SELECT * FROM examinations WHERE id = ?");
            $stmtEx->execute([$examId]);
            $exam = $stmtEx->fetch();
            if (!$exam) {
                throw new RuntimeException('Data pemeriksaan tidak ditemukan.');
            }

            $rxNumber = generate_prescription_number($pdo);
            $idempKey = 'IDEMP-' . $rxNumber . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO prescriptions (prescription_number, examination_id, patient_id, doctor_id, prescription_date, diagnosis, doctor_notes, status, idempotency_key)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'DRAFT', ?)
            ");
            $stmt->execute([
                $rxNumber,
                $examId,
                $exam['patient_id'],
                $exam['doctor_id'],
                trim((string) ($_POST['prescription_date'] ?: date('Y-m-d'))),
                trim((string) ($_POST['diagnosis'] ?: $exam['diagnosis'])),
                trim((string) ($_POST['doctor_notes'] ?? '')),
                $idempKey,
            ]);
            $rxId = (int) $pdo->lastInsertId();
            add_prescription_history($pdo, $rxId, 'DRAFT', 'CLINIC', 'Resep elektronik dibuat (Draft).', null, current_user()['id']);
            $pdo->commit();

            set_flash('success', "Resep {$rxNumber} berhasil dibuat. Silakan tambahkan item obat dan validasi resep.");
            redirect('index.php?page=prescription_detail&id=' . $rxId);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', 'Gagal membuat resep: ' . $ex->getMessage());
            redirect('index.php?page=prescriptions');
        }
    }
}

$selectedExam = null;
if (!empty($_GET['create_for_exam'])) {
    $stmt = $pdo->prepare("
        SELECT e.*, p.medical_record_number, p.full_name AS patient_name, d.full_name AS doctor_name
        FROM examinations e
        JOIN patients p ON p.id = e.patient_id
        JOIN doctors d ON d.id = e.doctor_id
        WHERE e.id = ?
    ");
    $stmt->execute([(int) $_GET['create_for_exam']]);
    $selectedExam = $stmt->fetch() ?: null;
}

$examsWithoutRx = $pdo->query("
    SELECT e.id, e.examined_at, e.diagnosis, p.medical_record_number, p.full_name AS patient_name, d.full_name AS doctor_name
    FROM examinations e
    JOIN patients p ON p.id = e.patient_id
    JOIN doctors d ON d.id = e.doctor_id
    ORDER BY e.id DESC
    LIMIT 30
")->fetchAll();

$prescriptions = $pdo->query("
    SELECT pr.*, p.medical_record_number, p.full_name AS patient_name, d.full_name AS doctor_name,
           (SELECT COUNT(*) FROM prescription_items pi WHERE pi.prescription_id = pr.id) AS item_count
    FROM prescriptions pr
    JOIN patients p ON p.id = pr.patient_id
    JOIN doctors d ON d.id = pr.doctor_id
    ORDER BY pr.id DESC
")->fetchAll();

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="row g-3">
    <?php if (has_role(['ADMIN_KLINIK', 'DOKTER'])): ?>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><i class="bi bi-file-earmark-plus text-primary me-1"></i>Buat Resep Elektronik Baru</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_rx">
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Pilih Hasil Pemeriksaan</label>
                        <select name="examination_id" class="form-select" required>
                            <option value="">-- Pilih Pemeriksaan Pasien --</option>
                            <?php foreach ($examsWithoutRx as $ex): ?>
                                <option value="<?= (int) $ex['id'] ?>" <?= ($selectedExam && (int)$selectedExam['id'] === (int)$ex['id']) ? 'selected' : '' ?>>
                                    #<?= (int) $ex['id'] ?> — <?= e($ex['patient_name'] . ' (' . $ex['diagnosis'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Tanggal Resep</label>
                        <input type="date" name="prescription_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Diagnosis Resep</label>
                        <input type="text" name="diagnosis" class="form-control" value="<?= e($selectedExam['diagnosis'] ?? '') ?>" placeholder="Otomatis dari pemeriksaan jika kosong">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Catatan Dokter untuk Farmasi</label>
                        <textarea name="doctor_notes" class="form-control" rows="2" placeholder="Instruksi tambahan..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-plus-circle me-1"></i>Buat Draft Resep
                    </button>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="<?= has_role(['ADMIN_KLINIK', 'DOKTER']) ? 'col-lg-8' : 'col-12' ?>">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-file-earmark-medical text-primary me-1"></i>Daftar Resep Elektronik (<?= count($prescriptions) ?>)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>No. Resep</th>
                            <th>Pasien</th>
                            <th>Dokter</th>
                            <th>Item</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($prescriptions)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada resep elektronik.</td></tr>
                    <?php else: ?>
                        <?php foreach ($prescriptions as $rx): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($rx['prescription_number']) ?></div>
                                <small class="text-muted"><?= e($rx['prescription_date']) ?></small>
                            </td>
                            <td>
                                <div><?= e($rx['patient_name']) ?></div>
                                <small class="text-muted"><?= e($rx['medical_record_number']) ?></small>
                            </td>
                            <td class="small"><?= e($rx['doctor_name']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= (int) $rx['item_count'] ?> obat</span></td>
                            <td><?= prescription_status_badge($rx['status']) ?></td>
                            <td class="text-end">
                                <a href="<?= e(base_url('index.php?page=prescription_detail&id=' . $rx['id'])) ?>" class="btn btn-sm btn-primary">
                                    <i class="bi bi-eye me-1"></i>Kelola &amp; Kirim
                                </a>
                            </td>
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
