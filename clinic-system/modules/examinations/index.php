<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK', 'DOKTER']);

$pdo = get_clinic_db();
$pageTitle = 'Pemeriksaan Pasien';
$activePage = 'examinations';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save_exam') {
        $regId = (int) $_POST['registration_id'];
        try {
            $pdo->beginTransaction();
            $stmtReg = $pdo->prepare("SELECT * FROM registrations WHERE id = ? FOR UPDATE");
            $stmtReg->execute([$regId]);
            $reg = $stmtReg->fetch();
            if (!$reg) {
                throw new RuntimeException('Data pendaftaran tidak ditemukan.');
            }

            $stmtInsert = $pdo->prepare("
                INSERT INTO examinations (registration_id, patient_id, doctor_id, chief_complaint, physical_exam, diagnosis, clinical_notes, examined_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmtInsert->execute([
                $regId,
                $reg['patient_id'],
                $reg['doctor_id'],
                trim((string) $_POST['chief_complaint']),
                trim((string) $_POST['physical_exam']),
                trim((string) $_POST['diagnosis']),
                trim((string) ($_POST['clinical_notes'] ?? '')),
            ]);
            $examId = (int) $pdo->lastInsertId();

            $pdo->prepare("UPDATE registrations SET status = 'COMPLETED' WHERE id = ?")->execute([$regId]);
            $pdo->commit();

            set_flash('success', 'Hasil pemeriksaan berhasil disimpan. Silakan buat resep elektronik jika diperlukan.');
            redirect('index.php?page=prescriptions&create_for_exam=' . $examId);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal menyimpan pemeriksaan: ' . $ex->getMessage());
            redirect('index.php?page=examinations&reg_id=' . $regId);
        }
    }
}

$selectedReg = null;
$patientHistory = [];
if (!empty($_GET['reg_id'])) {
    $stmt = $pdo->prepare("
        SELECT r.*, p.medical_record_number, p.full_name AS patient_name, p.gender, p.birth_date,
               pl.name AS polyclinic_name, d.full_name AS doctor_name
        FROM registrations r
        JOIN patients p ON p.id = r.patient_id
        JOIN polyclinics pl ON pl.id = r.polyclinic_id
        JOIN doctors d ON d.id = r.doctor_id
        WHERE r.id = ?
    ");
    $stmt->execute([(int) $_GET['reg_id']]);
    $selectedReg = $stmt->fetch() ?: null;

    if ($selectedReg) {
        $stmtH = $pdo->prepare("
            SELECT e.*, d.full_name AS doctor_name
            FROM examinations e
            JOIN doctors d ON d.id = e.doctor_id
            WHERE e.patient_id = ?
            ORDER BY e.examined_at DESC
            LIMIT 5
        ");
        $stmtH->execute([$selectedReg['patient_id']]);
        $patientHistory = $stmtH->fetchAll();
    }
}

$pendingRegs = $pdo->query("
    SELECT r.*, p.medical_record_number, p.full_name AS patient_name, pl.name AS polyclinic_name, d.full_name AS doctor_name
    FROM registrations r
    JOIN patients p ON p.id = r.patient_id
    JOIN polyclinics pl ON pl.id = r.polyclinic_id
    JOIN doctors d ON d.id = r.doctor_id
    LEFT JOIN examinations e ON e.registration_id = r.id
    WHERE e.id IS NULL AND r.status IN ('WAITING', 'IN_PROGRESS')
    ORDER BY r.visit_date DESC, r.id ASC
")->fetchAll();

$recentExams = $pdo->query("
    SELECT e.*, p.medical_record_number, p.full_name AS patient_name, d.full_name AS doctor_name,
           (SELECT id FROM prescriptions pr WHERE pr.examination_id = e.id LIMIT 1) AS prescription_id
    FROM examinations e
    JOIN patients p ON p.id = e.patient_id
    JOIN doctors d ON d.id = e.doctor_id
    ORDER BY e.id DESC
    LIMIT 20
")->fetchAll();

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-people text-primary me-1"></i>Pasien Menunggu Pemeriksaan (<?= count($pendingRegs) ?>)</div>
            <div class="list-group list-group-flush">
                <?php if (empty($pendingRegs)): ?>
                    <div class="p-4 text-center text-muted small">Semua pasien terdaftar sudah diperiksa.</div>
                <?php else: ?>
                    <?php foreach ($pendingRegs as $pr): ?>
                        <a href="<?= e(base_url('index.php?page=examinations&reg_id=' . $pr['id'])) ?>"
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?= ($selectedReg && (int)$selectedReg['id'] === (int)$pr['id']) ? 'active' : '' ?>">
                            <div>
                                <div class="fw-semibold"><?= e($pr['queue_number'] . ' — ' . $pr['patient_name']) ?></div>
                                <small class="<?= ($selectedReg && (int)$selectedReg['id'] === (int)$pr['id']) ? 'text-white-50' : 'text-muted' ?>">
                                    <?= e($pr['medical_record_number'] . ' • ' . $pr['polyclinic_name'] . ' • ' . $pr['doctor_name']) ?>
                                </small>
                            </div>
                            <span class="badge bg-light text-primary"><?= e($pr['visit_date']) ?></span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><i class="bi bi-heart-pulse text-primary me-1"></i>Form Pemeriksaan Medis</div>
            <div class="card-body">
                <?php if (!$selectedReg): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-clipboard2-pulse fs-1 d-block mb-2 text-primary opacity-50"></i>
                        Pilih pasien dari daftar antrean di sebelah kiri untuk memulai pemeriksaan.
                    </div>
                <?php else: ?>
                    <div class="alert alert-primary py-2 mb-3">
                        <div class="fw-semibold"><?= e($selectedReg['patient_name']) ?> <span class="badge bg-white text-primary ms-1"><?= e($selectedReg['medical_record_number']) ?></span></div>
                        <div class="small">Poli: <?= e($selectedReg['polyclinic_name']) ?> | Dokter: <?= e($selectedReg['doctor_name']) ?> | Antrean: <?= e($selectedReg['queue_number']) ?></div>
                    </div>

                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_exam">
                        <input type="hidden" name="registration_id" value="<?= (int) $selectedReg['id'] ?>">

                        <div class="mb-2">
                            <label class="form-label small fw-medium">Keluhan Utama</label>
                            <textarea name="chief_complaint" class="form-control" rows="2" required><?= e($selectedReg['notes'] ?? '') ?></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-medium">Hasil Pemeriksaan Fisik / Tanda Vital</label>
                            <textarea name="physical_exam" class="form-control" rows="2" placeholder="TD, Suhu, Nadi, Pemeriksaan klinis..." required></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-medium">Diagnosis</label>
                            <input type="text" name="diagnosis" class="form-control" placeholder="Contoh: ISPA Akut, Gastritis, dll." required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Catatan Dokter / Rencana Terapi</label>
                            <textarea name="clinical_notes" class="form-control" rows="2"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-1"></i>Simpan Pemeriksaan &amp; Lanjut Buat Resep Elektronik
                        </button>
                    </form>

                    <?php if (!empty($patientHistory)): ?>
                        <hr>
                        <div class="fw-semibold small mb-2">Riwayat Pemeriksaan Pasien Sebelumnya:</div>
                        <ul class="list-group list-group-flush small">
                            <?php foreach ($patientHistory as $h): ?>
                                <li class="list-group-item px-0">
                                    <span class="text-muted"><?= e($h['examined_at']) ?></span> — <strong><?= e($h['diagnosis']) ?></strong> (<?= e($h['doctor_name']) ?>)
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">Riwayat Pemeriksaan Terbaru</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Pasien</th>
                    <th>Dokter</th>
                    <th>Diagnosis</th>
                    <th class="text-end">Resep Elektronik</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recentExams as $ex): ?>
                <tr>
                    <td class="small text-muted"><?= e($ex['examined_at']) ?></td>
                    <td>
                        <div class="fw-semibold"><?= e($ex['patient_name']) ?></div>
                        <small class="text-muted"><?= e($ex['medical_record_number']) ?></small>
                    </td>
                    <td class="small"><?= e($ex['doctor_name']) ?></td>
                    <td><?= e($ex['diagnosis']) ?></td>
                    <td class="text-end">
                        <?php if ($ex['prescription_id']): ?>
                            <a href="<?= e(base_url('index.php?page=prescription_detail&id=' . $ex['prescription_id'])) ?>" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-file-earmark-medical me-1"></i>Lihat Resep
                            </a>
                        <?php else: ?>
                            <a href="<?= e(base_url('index.php?page=prescriptions&create_for_exam=' . $ex['id'])) ?>" class="btn btn-sm btn-primary">
                                <i class="bi bi-plus-circle me-1"></i>Buat Resep
                            </a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../../includes/layout_footer.php'; ?>
