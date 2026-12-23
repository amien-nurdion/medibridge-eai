<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): never
{
    $target = str_starts_with($path, 'http') ? $path : base_url($path);
    header('Location: ' . $target);
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function json_response(array $data, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function generate_uuid_v4(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function generate_mrn(PDO $pdo): string
{
    $prefix = 'RM-' . date('Ym') . '-';
    $stmt = $pdo->prepare("SELECT medical_record_number FROM patients WHERE medical_record_number LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();
    $seq = 1;
    if ($last && preg_match('/(\d+)$/', (string) $last, $m)) {
        $seq = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
}

function generate_registration_numbers(PDO $pdo, int $polyclinicId, string $visitDate): array
{
    $dateCode = date('Ymd', strtotime($visitDate));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE visit_date = ?");
    $stmt->execute([$visitDate]);
    $regSeq = ((int) $stmt->fetchColumn()) + 1;

    $stmt2 = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE visit_date = ? AND polyclinic_id = ?");
    $stmt2->execute([$visitDate, $polyclinicId]);
    $queueSeq = ((int) $stmt2->fetchColumn()) + 1;

    $letter = chr(64 + (($polyclinicId - 1) % 26) + 1);
    return [
        'registration_number' => 'REG-' . $dateCode . '-' . str_pad((string) $regSeq, 4, '0', STR_PAD_LEFT) . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 3)),
        'queue_number' => $letter . '-' . str_pad((string) $queueSeq, 3, '0', STR_PAD_LEFT),
    ];
}

function generate_prescription_number(PDO $pdo): string
{
    $prefix = 'RX-KLIN-' . date('Ymd') . '-';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM prescriptions WHERE prescription_number LIKE ?");
    $stmt->execute([$prefix . '%']);
    $seq = ((int) $stmt->fetchColumn()) + 1;
    return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
}

function prescription_status_badge(string $status): string
{
    $map = [
        'DRAFT' => ['secondary', 'Draft'],
        'VALIDATED' => ['info', 'Tervalidasi'],
        'QUEUED' => ['warning text-dark', 'Antrean Integrasi'],
        'SENT' => ['primary', 'Terkirim'],
        'RECEIVED' => ['primary', 'Diterima Farmasi'],
        'VALIDATED_PHARMACY' => ['info', 'Divalidasi Farmasi'],
        'PROCESSING' => ['warning text-dark', 'Disiapkan Farmasi'],
        'READY' => ['success', 'Siap Diserahkan'],
        'DISPENSED' => ['success', 'Sudah Diserahkan'],
        'REJECTED' => ['danger', 'Ditolak Farmasi'],
        'FAILED' => ['danger', 'Gagal Integrasi'],
    ];
    [$cls, $label] = $map[$status] ?? ['secondary', $status];
    return '<span class="badge bg-' . $cls . '">' . e($label) . '</span>';
}

function registration_status_badge(string $status): string
{
    $map = [
        'WAITING' => ['warning text-dark', 'Menunggu'],
        'IN_PROGRESS' => ['primary', 'Diperiksa'],
        'COMPLETED' => ['success', 'Selesai'],
        'CANCELLED' => ['danger', 'Dibatalkan'],
    ];
    [$cls, $label] = $map[$status] ?? ['secondary', $status];
    return '<span class="badge bg-' . $cls . '">' . e($label) . '</span>';
}

function role_label(string $role): string
{
    return match ($role) {
        'ADMIN_KLINIK' => 'Admin Klinik',
        'PETUGAS_PENDAFTARAN' => 'Petugas Pendaftaran',
        'DOKTER' => 'Dokter',
        default => $role,
    };
}

/**
 * HTTP Client cURL PHP untuk komunikasi server-to-server ke Integration Middleware.
 * API Key hanya disisipkan di sisi server.
 */
function call_middleware_api(string $method, string $endpoint, ?array $payload = null, array $extraHeaders = []): array
{
    $url = rtrim((string) app_config('middleware_base_url'), '/') . '/' . ltrim($endpoint, '/');
    $requestId = $extraHeaders['X-Request-ID'] ?? ('req-klinik-' . generate_uuid_v4());

    $headers = [
        'Content-Type: application/json',
        'Accept: application/json',
        'X-API-KEY: ' . (string) app_config('middleware_api_key'),
        'X-Request-ID: ' . $requestId,
    ];

    foreach ($extraHeaders as $k => $v) {
        if (strcasecmp($k, 'X-Request-ID') !== 0) {
            $headers[] = $k . ': ' . $v;
        }
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => (int) app_config('http_timeout', 15),
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);

    if ($payload !== null && in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    $rawBody = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($rawBody === false || $curlErr !== '') {
        return [
            'ok' => false,
            'http_code' => 503,
            'request_id' => $requestId,
            'error' => 'Gagal menghubungi Integration Middleware: ' . $curlErr,
            'body' => null,
        ];
    }

    $decoded = json_decode($rawBody, true);
    return [
        'ok' => $httpCode >= 200 && $httpCode < 300,
        'http_code' => $httpCode,
        'request_id' => $requestId,
        'error' => $httpCode >= 400 ? ($decoded['message'] ?? ('HTTP ' . $httpCode)) : null,
        'body' => is_array($decoded) ? $decoded : ['raw' => $rawBody],
    ];
}

/**
 * Mengambil payload resep terstruktur untuk dikirim ke Integration Middleware.
 */
function build_prescription_payload(PDO $pdo, int $prescriptionId): ?array
{
    $stmt = $pdo->prepare("
        SELECT p.*, pt.medical_record_number, pt.full_name AS patient_name,
               d.internal_id_number AS doctor_code, d.full_name AS doctor_name
        FROM prescriptions p
        JOIN patients pt ON pt.id = p.patient_id
        JOIN doctors d ON d.id = p.doctor_id
        WHERE p.id = ?
    ");
    $stmt->execute([$prescriptionId]);
    $rx = $stmt->fetch();
    if (!$rx) {
        return null;
    }

    $stmtItems = $pdo->prepare("SELECT * FROM prescription_items WHERE prescription_id = ? ORDER BY id ASC");
    $stmtItems->execute([$prescriptionId]);
    $items = $stmtItems->fetchAll();

    $formattedItems = [];
    foreach ($items as $it) {
        $formattedItems[] = [
            'clinic_drug_code' => $it['clinic_drug_code'],
            'drug_name' => $it['drug_name'],
            'dosage' => $it['dosage'],
            'quantity' => (int) $it['quantity'],
            'unit' => $it['unit'],
            'frequency' => $it['frequency'],
            'usage_rules' => $it['usage_rules'],
            'duration' => $it['duration'],
        ];
    }

    return [
        'prescription_id' => (int) $rx['id'],
        'prescription_number' => $rx['prescription_number'],
        'idempotency_key' => $rx['idempotency_key'],
        'prescription_date' => $rx['prescription_date'],
        'diagnosis' => $rx['diagnosis'],
        'doctor_notes' => $rx['doctor_notes'] ?? '',
        'patient' => [
            'medical_record_number' => $rx['medical_record_number'],
            'full_name' => $rx['patient_name'],
        ],
        'doctor' => [
            'internal_id_number' => $rx['doctor_code'],
            'full_name' => $rx['doctor_name'],
        ],
        'items' => $formattedItems,
    ];
}

function add_prescription_history(PDO $pdo, int $prescriptionId, string $status, string $source, string $note, ?string $eventId = null, ?int $changedBy = null): void
{
    $stmt = $pdo->prepare("
        INSERT INTO prescription_status_histories (prescription_id, status, source, note, external_event_id, changed_by)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$prescriptionId, $status, $source, $note, $eventId, $changedBy]);
}
