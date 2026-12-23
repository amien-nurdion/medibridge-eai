<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']);

$pdo = get_clinic_db();
$pageTitle = 'Pendaftaran Pasien';
$activePage = 'registrations';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            require_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN']);
            $poliId = (int) $_POST['polyclinic_id'];
            $visitDate = trim((string) $_POST['visit_date']) ?: date('Y-m-d');
            $nums = generate_registration_numbers($pdo, $poliId, $visitDate);

            $stmt = $pdo->prepare("
                INSERT INTO registrations (registration_number, queue_number, patient_id, polyclinic_id, doctor_id, visit_date, status, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, 'WAITING', ?, ?)
            ");
            $stmt->execute([
                $nums['registration_number'],
                $nums['queue_number'],
                (int) $_POST['patient_id'],
                $poliId,
                (int) $_POST['doctor_id'],
                $visitDate,
                trim((string) ($_POST['notes'] ?? '')),
                current_user()['id'],
            ]);
            set_flash('success', "Pendaftaran berhasil! Nomor Antrean: {$nums['queue_number']}");
        } elseif ($action === 'update_status') {
            $allowedStatuses = ['WAITING', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'];
            $newStatus = (string) ($_POST['status'] ?? '');
            if (in_array($newStatus, $allowedStatuses, true)) {
                $stmt = $pdo->prepare("UPDATE registrations SET status = ? WHERE id = ?");
                $stmt->execute([$newStatus, (int) $_POST['id']]);
                set_flash('success', 'Status pendaftaran diperbarui menjadi ' . $newStatus . '.');
            }
        }
    } catch (PDOException $ex) {
        set_flash('danger', 'Gagal memproses pendaftaran: ' . $ex->getMessage());
    }
    redirect('index.php?page=registrations');
}

$filterDate = $_GET['date'] ?? date('Y-m-d');
$stmt = $pdo->prepare("
    SELECT r.*, p.medical_record_number, p.full_name AS patient_name,
           pl.name AS polyclinic_name, d.full_name AS doctor_name,
           e.id AS examination_id
    FROM registrations r
    JOIN patients p ON p.id = r.patient_id
    JOIN polyclinics pl ON pl.id = r.polyclinic_id
    JOIN doctors d ON d.id = r.doctor_id
    LEFT JOIN examinations e ON e.registration_id = r.id
    WHERE (? = '' OR r.visit_date = ?)
    ORDER BY r.id DESC
");
$stmt->execute([$filterDate, $filterDate]);
$registrations = $stmt->fetchAll();

$patients = $pdo->query("SELECT id, medical_record_number, full_name FROM patients ORDER BY full_name")->fetchAll();
$polyclinics = $pdo->query("SELECT id, name FROM polyclinics WHERE is_active = 1 ORDER BY name")->fetchAll();
$doctors = $pdo->query("SELECT id, full_name, polyclinic_id FROM doctors WHERE is_active = 1 ORDER BY full_name")->fetchAll();

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="row g-3">
    <?php if (has_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN'])): ?>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><i class="bi bi-clipboard2-plus text-primary me-1"></i>Registrasi Kunjungan Baru</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create">
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Pilih Pasien</label>
                        <select name="patient_id" class="form-select" required>
                            <option value="">-- Pilih Pasien --</option>
                            <?php foreach ($patients as $p): ?>
                                <option value="<?= (int) $p['id'] ?>"><?= e($p['medical_record_number'] . ' — ' . $p['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Poliklinik</label>
                        <select name="polyclinic_id" class="form-select" required>
                            <?php foreach ($polyclinics as $pl): ?>
                                <option value="<?= (int) $pl['id'] ?>"><?= e($pl['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Dokter Pemeriksa</label>
                        <select name="doctor_id" class="form-select" required>
                            <?php foreach ($doctors as $d): ?>
                                <option value="<?= (int) $d['id'] ?>"><?= e($d['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Tanggal Pemeriksaan</label>
                        <input type="date" name="visit_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Catatan Awal / Keluhan Singkat</label>
                        <textarea name="notes" class="form-control" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-check-circle me-1"></i>Daftarkan &amp; Buat Antrean
                    </button>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="<?= has_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN']) ? 'col-lg-8' : 'col-12' ?>">
        <div class="card">
            <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <span><i class="bi bi-list-ol text-primary me-1"></i>Daftar Pendaftaran</span>
                <form class="d-flex gap-2" method="get">
                    <input type="hidden" name="page" value="registrations">
                    <input type="date" name="date" class="form-control form-control-sm" value="<?= e($filterDate) ?>">
                    <button class="btn btn-sm btn-outline-primary" type="submit">Filter</button>
                    <a href="<?= e(base_url('index.php?page=registrations&date=')) ?>" class="btn btn-sm btn-outline-secondary">Semua</a>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Antrean</th>
                            <th>Pasien</th>
                            <th>Poli / Dokter</th>
                            <th>Tanggal</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($registrations)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada pendaftaran pada tanggal ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($registrations as $r): ?>
                        <tr>
                            <td>
                                <span class="badge bg-primary fs-6"><?= e($r['queue_number']) ?></span>
                                <div class="small text-muted mt-1"><?= e($r['registration_number']) ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e($r['patient_name']) ?></div>
                                <small class="text-muted"><?= e($r['medical_record_number']) ?></small>
                            </td>
                            <td>
                                <div><?= e($r['polyclinic_name']) ?></div>
                                <small class="text-muted"><?= e($r['doctor_name']) ?></small>
                            </td>
                            <td class="small"><?= e($r['visit_date']) ?></td>
                            <td><?= registration_status_badge($r['status']) ?></td>
                            <td class="text-end text-nowrap">
                                <?php if (has_role(['ADMIN_KLINIK', 'DOKTER']) && !$r['examination_id'] && $r['status'] !== 'CANCELLED'): ?>
                                    <a href="<?= e(base_url('index.php?page=examinations&reg_id=' . $r['id'])) ?>" class="btn btn-sm btn-primary">
                                        <i class="bi bi-heart-pulse me-1"></i>Periksa
                                    </a>
                                <?php endif; ?>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <select name="status" class="form-select form-select-sm d-inline-block w-auto" onchange="this.form.submit()">
                                        <?php foreach (['WAITING', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'] as $st): ?>
                                            <option value="<?= $st ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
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
