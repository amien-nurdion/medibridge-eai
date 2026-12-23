<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$route = (string) ($_GET['route'] ?? '');
if ($route === '') {
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = rtrim((string) app_config('base_url', ''), '/');
    if ($base !== '' && str_starts_with($uri, $base)) {
        $route = substr($uri, strlen($base));
    } else {
        $route = $uri;
    }
}
$route = '/' . ltrim($route, '/');

function get_api_key_header(): string
{
    if (!empty($_SERVER['HTTP_X_API_KEY'])) {
        return trim((string) $_SERVER['HTTP_X_API_KEY']);
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp($k, 'X-API-KEY') === 0) {
                return trim((string) $v);
            }
        }
    }
    return '';
}

function validate_clinic_api_key(): bool
{
    $expected = (string) app_config('clinic_api_key', '');
    $provided = get_api_key_header();
    return $expected !== '' && $provided !== '' && hash_equals($expected, $provided);
}

function require_session_or_api_key(): void
{
    if (is_logged_in() || validate_clinic_api_key()) {
        return;
    }
    json_response([
        'success' => false,
        'error_code' => 'UNAUTHORIZED',
        'message' => 'Autentikasi gagal: login atau sertakan header X-API-KEY yang valid.',
    ], 401);
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_response([
            'success' => false,
            'error_code' => 'INVALID_JSON',
            'message' => 'Format payload JSON tidak valid.',
        ], 400);
    }
    return $data;
}

$pdo = get_clinic_db();

// =========================================================================
// 1. POST /clinic/api/v1/prescriptions (Buat resep baru via API)
// =========================================================================
if ($method === 'POST' && preg_match('#^/(?:clinic/)?api/v1/prescriptions/?$#', $route)) {
    require_session_or_api_key();
    $body = read_json_body();

    $examId = (int) ($body['examination_id'] ?? 0);
    $items = $body['items'] ?? [];
    if ($examId <= 0 || !is_array($items) || count($items) === 0) {
        json_response([
            'success' => false,
            'error_code' => 'VALIDATION_ERROR',
            'message' => 'examination_id dan minimal 1 item obat wajib diisi.',
        ], 422);
    }

    $stmtEx = $pdo->prepare("SELECT * FROM examinations WHERE id = ?");
    $stmtEx->execute([$examId]);
    $exam = $stmtEx->fetch();
    if (!$exam) {
        json_response(['success' => false, 'message' => 'Pemeriksaan tidak ditemukan.'], 404);
    }

    try {
        $pdo->beginTransaction();
        $rxNum = generate_prescription_number($pdo);
        $idemp = 'IDEMP-' . $rxNum . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $status = !empty($body['auto_validate']) ? 'VALIDATED' : 'DRAFT';

        $stmt = $pdo->prepare("
            INSERT INTO prescriptions (prescription_number, examination_id, patient_id, doctor_id, prescription_date, diagnosis, doctor_notes, status, idempotency_key, validated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $rxNum,
            $examId,
            $exam['patient_id'],
            $exam['doctor_id'],
            $body['prescription_date'] ?? date('Y-m-d'),
            $body['diagnosis'] ?? $exam['diagnosis'],
            $body['doctor_notes'] ?? '',
            $status,
            $idemp,
            $status === 'VALIDATED' ? date('Y-m-d H:i:s') : null,
        ]);
        $rxId = (int) $pdo->lastInsertId();

        $stmtItem = $pdo->prepare("
            INSERT INTO prescription_items (prescription_id, clinic_drug_code, drug_name, dosage, quantity, unit, frequency, usage_rules, duration)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($items as $it) {
            if (empty($it['clinic_drug_code']) || (int) ($it['quantity'] ?? 0) <= 0) {
                throw new RuntimeException('Setiap item wajib memiliki clinic_drug_code dan quantity > 0.');
            }
            $stmtItem->execute([
                $rxId,
                trim((string) $it['clinic_drug_code']),
                trim((string) ($it['drug_name'] ?? $it['clinic_drug_code'])),
                trim((string) ($it['dosage'] ?? '-')),
                (int) $it['quantity'],
                trim((string) ($it['unit'] ?? 'Tablet')),
                trim((string) ($it['frequency'] ?? '3x1 sehari')),
                trim((string) ($it['usage_rules'] ?? 'Sesudah makan')),
                trim((string) ($it['duration'] ?? '3 hari')),
            ]);
        }

        add_prescription_history($pdo, $rxId, $status, 'CLINIC', 'Resep dibuat melalui Clinic REST API.', null, current_user()['id'] ?? null);
        $pdo->commit();

        json_response([
            'success' => true,
            'message' => 'Resep elektronik berhasil dibuat.',
            'data' => build_prescription_payload($pdo, $rxId),
        ], 201);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['success' => false, 'message' => $ex->getMessage()], 422);
    }
}

// =========================================================================
// 2. GET /clinic/api/v1/prescriptions/{id}
// =========================================================================
if ($method === 'GET' && preg_match('#^/(?:clinic/)?api/v1/prescriptions/(\d+)/?$#', $route, $m)) {
    require_session_or_api_key();
    $payload = build_prescription_payload($pdo, (int) $m[1]);
    if (!$payload) {
        json_response(['success' => false, 'message' => 'Resep tidak ditemukan.'], 404);
    }
    json_response(['success' => true, 'data' => $payload], 200);
}

// =========================================================================
// 3. GET /clinic/api/v1/prescriptions/{id}/status
// =========================================================================
if ($method === 'GET' && preg_match('#^/(?:clinic/)?api/v1/prescriptions/(\d+)/status/?$#', $route, $m)) {
    require_session_or_api_key();
    $rxId = (int) $m[1];
    $stmt = $pdo->prepare("SELECT id, prescription_number, status, idempotency_key, integration_transaction_id, pharmacy_prescription_id, last_integration_error, sent_at, updated_at FROM prescriptions WHERE id = ?");
    $stmt->execute([$rxId]);
    $rx = $stmt->fetch();
    if (!$rx) {
        json_response(['success' => false, 'message' => 'Resep tidak ditemukan.'], 404);
    }
    $stmtH = $pdo->prepare("SELECT status, source, note, external_event_id, created_at FROM prescription_status_histories WHERE prescription_id = ? ORDER BY id DESC");
    $stmtH->execute([$rxId]);
    json_response([
        'success' => true,
        'data' => $rx,
        'histories' => $stmtH->fetchAll(),
    ], 200);
}

// =========================================================================
// 4. POST /clinic/api/v1/prescriptions/{id}/check-stock (Proxy Sinkron ke Middleware)
// =========================================================================
if ($method === 'POST' && preg_match('#^/(?:clinic/)?api/v1/prescriptions/(\d+)/check-stock/?$#', $route, $m)) {
    if (!is_logged_in() || !verify_csrf()) {
        json_response(['success' => false, 'message' => 'Sesi atau CSRF token tidak valid.'], 401);
    }
    $payload = build_prescription_payload($pdo, (int) $m[1]);
    if (!$payload || empty($payload['items'])) {
        json_response(['success' => false, 'message' => 'Resep atau item obat tidak ditemukan.'], 404);
    }

    $stockItems = array_map(fn($it) => [
        'clinic_drug_code' => $it['clinic_drug_code'],
        'quantity' => (int) $it['quantity'],
    ], $payload['items']);

    $resp = call_middleware_api('POST', 'api/router.php?route=/integration/api/v1/stock/check', [
        'request_id' => 'req-stock-' . generate_uuid_v4(),
        'prescription_number' => $payload['prescription_number'],
        'items' => $stockItems,
    ]);

    if (!$resp['ok']) {
        $body = is_array($resp['body']) ? $resp['body'] : [];
        json_response([
            'success' => false,
            'message' => $body['message'] ?? $resp['error'] ?? 'Gagal mengecek stok via Middleware.',
            'errors' => $body['errors'] ?? [],
        ], $resp['http_code'] >= 400 ? $resp['http_code'] : 503);
    }

    json_response($resp['body'], 200);
}

// =========================================================================
// 5. POST /clinic/api/v1/prescriptions/{id}/send (Kirim Resep ke Middleware — Asinkron)
// =========================================================================
if ($method === 'POST' && preg_match('#^/(?:clinic/)?api/v1/prescriptions/(\d+)/send/?$#', $route, $m)) {
    if (!is_logged_in() || !verify_csrf()) {
        json_response(['success' => false, 'message' => 'Sesi atau CSRF token tidak valid.'], 401);
    }
    $rxId = (int) $m[1];
    $stmt = $pdo->prepare("SELECT * FROM prescriptions WHERE id = ?");
    $stmt->execute([$rxId]);
    $rx = $stmt->fetch();
    if (!$rx) {
        json_response(['success' => false, 'message' => 'Resep tidak ditemukan.'], 404);
    }

    if (!in_array($rx['status'], ['VALIDATED', 'FAILED'], true)) {
        json_response([
            'success' => false,
            'message' => 'Resep hanya dapat dikirim jika sudah disimpan & tervalidasi (Status saat ini: ' . $rx['status'] . ').',
        ], 422);
    }

    $payload = build_prescription_payload($pdo, $rxId);
    if (empty($payload['items'])) {
        json_response(['success' => false, 'message' => 'Resep tidak memiliki item obat.'], 422);
    }

    $requestId = 'req-rx-' . generate_uuid_v4();
    $payload['request_id'] = $requestId;

    $resp = call_middleware_api('POST', 'api/router.php?route=/integration/api/v1/prescriptions', $payload, [
        'X-Request-ID' => $requestId,
        'X-Idempotency-Key' => $rx['idempotency_key'],
    ]);

    if (!$resp['ok']) {
        $errMsg = $resp['body']['message'] ?? $resp['error'] ?? 'Middleware tidak dapat diakses.';
        $pdo->prepare("UPDATE prescriptions SET status = 'FAILED', last_integration_error = ? WHERE id = ?")->execute([$errMsg, $rxId]);
        add_prescription_history($pdo, $rxId, 'FAILED', 'CLINIC', 'Gagal mengirim resep ke Middleware: ' . $errMsg, $requestId, current_user()['id']);
        json_response([
            'success' => false,
            'message' => $errMsg,
            'http_code' => $resp['http_code'],
        ], $resp['http_code'] >= 400 ? $resp['http_code'] : 503);
    }

    $txId = $resp['body']['transaction_id'] ?? $rx['integration_transaction_id'];
    $pdo->prepare("
        UPDATE prescriptions
        SET status = 'QUEUED', integration_transaction_id = ?, last_integration_error = NULL, sent_at = NOW()
        WHERE id = ?
    ")->execute([$txId, $rxId]);

    $note = !empty($resp['body']['duplicate'])
        ? "Resep sudah pernah dikirim (Idempotent replay, TX: {$txId})."
        : "Resep diterima Middleware dan masuk antrean asinkron (TX: {$txId}).";
    add_prescription_history($pdo, $rxId, 'QUEUED', 'MIDDLEWARE', $note, $requestId, current_user()['id']);

    json_response([
        'success' => true,
        'message' => $note,
        'transaction_id' => $txId,
        'middleware_response' => $resp['body'],
    ], 202);
}

// =========================================================================
// 6. POST /clinic/api/v1/prescriptions/{id}/status-callback (Dari Middleware)
// =========================================================================
if ($method === 'POST' && preg_match('#^/(?:clinic/)?api/v1/prescriptions/(\d+)/status-callback/?$#', $route, $m)) {
    if (!validate_clinic_api_key()) {
        json_response([
            'success' => false,
            'error_code' => 'UNAUTHORIZED',
            'message' => 'X-API-KEY tidak valid untuk callback Sistem Klinik.',
        ], 401);
    }

    $rxId = (int) $m[1];
    $body = read_json_body();
    $incomingStatus = strtoupper(trim((string) ($body['status'] ?? '')));
    $source = strtoupper(trim((string) ($body['source'] ?? 'PHARMACY')));
    if (!in_array($source, ['CLINIC', 'MIDDLEWARE', 'PHARMACY'], true)) {
        $source = 'MIDDLEWARE';
    }

    $statusMap = [
        'RECEIVED' => 'RECEIVED',
        'VALIDATED' => 'VALIDATED_PHARMACY',
        'VALIDATED_PHARMACY' => 'VALIDATED_PHARMACY',
        'PROCESSING' => 'PROCESSING',
        'READY' => 'READY',
        'DISPENSED' => 'DISPENSED',
        'REJECTED' => 'REJECTED',
        'FAILED' => 'FAILED',
        'SENT' => 'SENT',
    ];
    $mappedStatus = $statusMap[$incomingStatus] ?? null;
    if ($mappedStatus === null) {
        json_response(['success' => false, 'message' => 'Status tidak dikenali: ' . $incomingStatus], 422);
    }

    $stmt = $pdo->prepare("SELECT id, prescription_number FROM prescriptions WHERE id = ?");
    $stmt->execute([$rxId]);
    if (!$stmt->fetch()) {
        json_response(['success' => false, 'message' => 'Resep Klinik tidak ditemukan.'], 404);
    }

    $eventId = isset($body['event_id']) ? (string) $body['event_id'] : null;
    if ($eventId !== null) {
        $stmtDup = $pdo->prepare("SELECT id FROM prescription_status_histories WHERE external_event_id = ? LIMIT 1");
        $stmtDup->execute([$eventId]);
        if ($stmtDup->fetch()) {
            json_response(['success' => true, 'acknowledged' => true, 'duplicate_event' => true], 200);
        }
    }

    $pharmacyRxId = isset($body['pharmacy_prescription_id']) ? (string) $body['pharmacy_prescription_id'] : null;
    $errorMsg = ($mappedStatus === 'FAILED' || $mappedStatus === 'REJECTED') ? (string) ($body['note'] ?? $body['error_message'] ?? '') : null;

    $pdo->prepare("
        UPDATE prescriptions
        SET status = ?,
            pharmacy_prescription_id = COALESCE(?, pharmacy_prescription_id),
            last_integration_error = ?
        WHERE id = ?
    ")->execute([$mappedStatus, $pharmacyRxId, $errorMsg, $rxId]);

    $note = trim((string) ($body['note'] ?? ('Status diperbarui menjadi ' . $mappedStatus)));
    add_prescription_history($pdo, $rxId, $mappedStatus, $source, $note, $eventId, null);

    json_response([
        'success' => true,
        'acknowledged' => true,
        'prescription_id' => $rxId,
        'status' => $mappedStatus,
    ], 200);
}

json_response([
    'success' => false,
    'error_code' => 'NOT_FOUND',
    'message' => 'Endpoint API Klinik tidak ditemukan: ' . $method . ' ' . $route,
], 404);
