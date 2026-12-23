<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

/**
 * FITUR UTAMA EAI: ADAPTER / DATA TRANSFORMATION
 *
 * Fungsi wajib transformPrescriptionData($prescription):
 * 1. Menerima data resep elektronik dari Sistem Klinik.
 * 2. Membaca setiap kode obat Klinik (KLIN-xxx).
 * 3. Mencari mapping aktif pada drug_code_mappings di integration_db.
 * 4. Mengubah kode obat Klinik menjadi kode obat Farmasi (FARM-xxx).
 * 5. Mengubah struktur atribut JSON sesuai kontrak API Sistem Farmasi.
 * 6. Memvalidasi kelengkapan data resep dan item obat.
 * 7. Menghasilkan payload JSON target baru.
 * 8. Mengembalikan daftar kesalahan jika transformasi gagal (tanpa auto-match nama).
 *
 * @param array<string, mixed> $prescription
 * @param PDO|null $pdo
 * @return array{success: bool, data: ?array, errors: array<int, array<string, mixed>>, unmapped_codes: array<int, string>}
 */
function transformPrescriptionData(array $prescription, ?PDO $pdo = null): array
{
    $db = $pdo ?? get_integration_db();
    $errors = [];
    $unmappedCodes = [];

    // 1. Validasi kelengkapan field header resep
    $prescriptionId = $prescription['prescription_id'] ?? null;
    $prescriptionNumber = trim((string) ($prescription['prescription_number'] ?? ''));
    $prescriptionDate = trim((string) ($prescription['prescription_date'] ?? ''));
    $diagnosis = trim((string) ($prescription['diagnosis'] ?? ''));
    $patientName = trim((string) ($prescription['patient']['full_name'] ?? $prescription['patient_name'] ?? ''));
    $mrn = trim((string) ($prescription['patient']['medical_record_number'] ?? $prescription['medical_record_number'] ?? ''));
    $doctorName = trim((string) ($prescription['doctor']['full_name'] ?? $prescription['doctor_name'] ?? ''));

    if (empty($prescriptionId)) {
        $errors[] = ['field' => 'prescription_id', 'reason' => 'prescription_id wajib diisi.'];
    }
    if ($prescriptionNumber === '') {
        $errors[] = ['field' => 'prescription_number', 'reason' => 'prescription_number wajib diisi.'];
    }
    if ($patientName === '') {
        $errors[] = ['field' => 'patient.full_name', 'reason' => 'Nama pasien wajib diisi.'];
    }
    if ($mrn === '') {
        $errors[] = ['field' => 'patient.medical_record_number', 'reason' => 'Nomor rekam medis wajib diisi.'];
    }
    if ($doctorName === '') {
        $errors[] = ['field' => 'doctor.full_name', 'reason' => 'Nama dokter wajib diisi.'];
    }
    if ($prescriptionDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}/', $prescriptionDate)) {
        $errors[] = ['field' => 'prescription_date', 'reason' => 'prescription_date wajib berformat YYYY-MM-DD.'];
    }
    if ($diagnosis === '') {
        $errors[] = ['field' => 'diagnosis', 'reason' => 'Diagnosis wajib diisi.'];
    }

    $items = $prescription['items'] ?? null;
    if (!is_array($items) || count($items) === 0) {
        $errors[] = ['field' => 'items', 'reason' => 'Resep wajib memiliki minimal 1 item obat.'];
        return [
            'success' => false,
            'data' => null,
            'errors' => $errors,
            'unmapped_codes' => [],
        ];
    }

    // 2. Transformasi setiap item obat berdasarkan tabel drug_code_mappings (eksak & aktif)
    $stmtMap = $db->prepare("
        SELECT source_drug_code, source_drug_name, target_drug_code, target_drug_name
        FROM drug_code_mappings
        WHERE source_drug_code = ? AND is_active = 1
        LIMIT 1
    ");

    $transformedItems = [];
    foreach ($items as $idx => $item) {
        $clinicCode = strtoupper(trim((string) ($item['clinic_drug_code'] ?? '')));
        $qty = (int) ($item['quantity'] ?? 0);

        if ($clinicCode === '') {
            $errors[] = ['item_index' => $idx, 'reason' => 'clinic_drug_code kosong.'];
            continue;
        }
        if ($qty <= 0) {
            $errors[] = [
                'item_index' => $idx,
                'clinic_drug_code' => $clinicCode,
                'reason' => 'Jumlah obat (quantity) harus lebih besar dari 0.',
            ];
            continue;
        }

        $stmtMap->execute([$clinicCode]);
        $mapping = $stmtMap->fetch();

        // DILARANG melakukan fuzzy matching nama — wajib ada mapping aktif tervalidasi admin
        if (!$mapping) {
            $unmappedCodes[] = $clinicCode;
            $errors[] = [
                'item_index' => $idx,
                'clinic_drug_code' => $clinicCode,
                'source_drug_name' => (string) ($item['drug_name'] ?? ''),
                'reason' => "Mapping aktif untuk kode obat Klinik '{$clinicCode}' tidak ditemukan di drug_code_mappings.",
            ];
            continue;
        }

        $freq = trim((string) ($item['frequency'] ?? ''));
        $rules = trim((string) ($item['usage_rules'] ?? ''));
        $dur = trim((string) ($item['duration'] ?? ''));
        $combinedRules = trim(implode(' - ', array_filter([$freq, $rules])));
        if ($dur !== '') {
            $combinedRules .= ($combinedRules !== '' ? ' ' : '') . "({$dur})";
        }

        $transformedItems[] = [
            'pharmacy_drug_code' => $mapping['target_drug_code'],
            'source_clinic_drug_code' => $clinicCode,
            'drug_name' => $mapping['target_drug_name'],
            'dosage' => trim((string) ($item['dosage'] ?? '')),
            'quantity' => $qty,
            'usage_rules' => $combinedRules !== '' ? $combinedRules : 'Sesuai anjuran dokter',
        ];
    }

    if (!empty($errors)) {
        return [
            'success' => false,
            'data' => null,
            'errors' => $errors,
            'unmapped_codes' => array_values(array_unique($unmappedCodes)),
        ];
    }

    // 3. Susun JSON target sesuai kontrak API Sistem Farmasi
    $externalId = 'KLIN-RX-' . $prescriptionId;
    $transformed = [
        'external_prescription_id' => $externalId,
        'clinic_prescription_number' => $prescriptionNumber,
        'transaction_id' => (string) ($prescription['transaction_id'] ?? ''),
        'patient_name' => $patientName,
        'medical_record_number' => $mrn,
        'doctor_name' => $doctorName,
        'prescription_date' => substr($prescriptionDate, 0, 10),
        'diagnosis' => $diagnosis,
        'doctor_notes' => trim((string) ($prescription['doctor_notes'] ?? '')),
        'items' => $transformedItems,
    ];

    return [
        'success' => true,
        'data' => $transformed,
        'errors' => [],
        'unmapped_codes' => [],
    ];
}

/**
 * Transformasi daftar kode obat Klinik -> Farmasi untuk kebutuhan Cek Stok Sinkron.
 */
function transformStockCheckItems(array $items, ?PDO $pdo = null): array
{
    $db = $pdo ?? get_integration_db();
    $stmtMap = $db->prepare("
        SELECT source_drug_code, source_drug_name, target_drug_code, target_drug_name
        FROM drug_code_mappings
        WHERE source_drug_code = ? AND is_active = 1
        LIMIT 1
    ");

    $mapped = [];
    $errors = [];
    $unmappedCodes = [];

    foreach ($items as $idx => $it) {
        $clinicCode = strtoupper(trim((string) ($it['clinic_drug_code'] ?? '')));
        $qty = max(1, (int) ($it['quantity'] ?? 1));
        if ($clinicCode === '') {
            $errors[] = ['item_index' => $idx, 'reason' => 'clinic_drug_code wajib diisi.'];
            continue;
        }
        $stmtMap->execute([$clinicCode]);
        $row = $stmtMap->fetch();
        if (!$row) {
            $unmappedCodes[] = $clinicCode;
            $errors[] = [
                'clinic_drug_code' => $clinicCode,
                'reason' => "Kode obat Klinik '{$clinicCode}' belum dipetakan pada drug_code_mappings.",
            ];
            continue;
        }
        $mapped[] = [
            'clinic_drug_code' => $clinicCode,
            'pharmacy_drug_code' => $row['target_drug_code'],
            'drug_name' => $row['target_drug_name'],
            'quantity' => $qty,
        ];
    }

    return [
        'success' => empty($errors),
        'mapped' => $mapped,
        'errors' => $errors,
        'unmapped_codes' => array_values(array_unique($unmappedCodes)),
    ];
}
