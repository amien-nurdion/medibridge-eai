<?php
declare(strict_types=1);
require_role(['ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER']);

$pdo = get_clinic_db();
$pageTitle = 'Jadwal Praktik Dokter';
$activePage = 'schedules';
$days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_role(['ADMIN_KLINIK']);
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $stmt = $pdo->prepare("
                INSERT INTO doctor_schedules (doctor_id, polyclinic_id, day_of_week, start_time, end_time, quota, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                (int) $_POST['doctor_id'],
                (int) $_POST['polyclinic_id'],
                $_POST['day_of_week'],
                $_POST['start_time'],
                $_POST['end_time'],
                max(1, (int) $_POST['quota']),
                isset($_POST['is_active']) ? 1 : 0,
            ]);
            set_flash('success', 'Jadwal praktik berhasil ditambahkan.');
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare("DELETE FROM doctor_schedules WHERE id = ?");
            $stmt->execute([(int) $_POST['id']]);
            set_flash('success', 'Jadwal praktik berhasil dihapus.');
        }
    } catch (PDOException $ex) {
        set_flash('danger', 'Gagal memproses jadwal: ' . $ex->getMessage());
    }
    redirect('index.php?page=schedules');
}

$schedules = $pdo->query("
    SELECT s.*, d.full_name AS doctor_name, d.specialization, pl.name AS polyclinic_name
    FROM doctor_schedules s
    JOIN doctors d ON d.id = s.doctor_id
    JOIN polyclinics pl ON pl.id = s.polyclinic_id
    ORDER BY FIELD(s.day_of_week,'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'), s.start_time
")->fetchAll();
$doctors = $pdo->query("SELECT * FROM doctors WHERE is_active = 1 ORDER BY full_name")->fetchAll();
$polyclinics = $pdo->query("SELECT * FROM polyclinics WHERE is_active = 1 ORDER BY name")->fetchAll();

require __DIR__ . '/../../includes/layout_header.php';
?>

<div class="row g-3">
    <?php if (has_role('ADMIN_KLINIK')): ?>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">Tambah Jadwal Praktik</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create">
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Dokter</label>
                        <select name="doctor_id" class="form-select" required>
                            <?php foreach ($doctors as $d): ?>
                                <option value="<?= (int) $d['id'] ?>"><?= e($d['full_name']) ?></option>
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
                        <label class="form-label small fw-medium">Hari</label>
                        <select name="day_of_week" class="form-select" required>
                            <?php foreach ($days as $day): ?><option value="<?= e($day) ?>"><?= e($day) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-medium">Jam Mulai</label>
                            <input type="time" name="start_time" class="form-control" value="08:00" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-medium">Jam Selesai</label>
                            <input type="time" name="end_time" class="form-control" value="14:00" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Kuota Pasien</label>
                        <input type="number" name="quota" class="form-control" value="25" min="1" required>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" id="schActive" checked>
                        <label class="form-check-label small" for="schActive">Jadwal Aktif</label>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Simpan Jadwal</button>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="<?= has_role('ADMIN_KLINIK') ? 'col-lg-8' : 'col-12' ?>">
        <div class="card">
            <div class="card-header">Daftar Jadwal Praktik</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Hari</th>
                            <th>Jam Praktik</th>
                            <th>Dokter</th>
                            <th>Poli</th>
                            <th>Kuota</th>
                            <th>Status</th>
                            <?php if (has_role('ADMIN_KLINIK')): ?><th class="text-end">Aksi</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($schedules as $s): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($s['day_of_week']) ?></td>
                            <td><?= e(substr($s['start_time'], 0, 5) . ' - ' . substr($s['end_time'], 0, 5)) ?></td>
                            <td>
                                <div><?= e($s['doctor_name']) ?></div>
                                <small class="text-muted"><?= e($s['specialization']) ?></small>
                            </td>
                            <td><?= e($s['polyclinic_name']) ?></td>
                            <td><?= (int) $s['quota'] ?> pasien</td>
                            <td><?= $s['is_active'] ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">Nonaktif</span>' ?></td>
                            <?php if (has_role('ADMIN_KLINIK')): ?>
                            <td class="text-end">
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Hapus jadwal ini?"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/layout_footer.php'; ?>
