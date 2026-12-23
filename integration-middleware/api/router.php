<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../adapters/PrescriptionAdapter.php';
require_once __DIR__ . '/../services/HttpClient.php';
require_once __DIR__ . '/../services/LogService.php';
require_once __DIR__ . '/../services/IdempotencyService.php';
require_once __DIR__ . '/../services/QueueService.php';
require_once __DIR__ . '/../services/WebhookService.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$route = (string) ($_GET['route'] ?? '');
if ($route === '') {
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = rtrim((string) mw_config('base_url', ''), '/');
    $route = ($base !== '' && str_starts_with($uri, $base)) ? substr($uri, strlen($base)) : $uri;
}
$route = '/' . ltrim($route, '/');

function mw_json(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function mw_header(string $name): string
{
    $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
    if (!empty($_SERVER[$serverKey])) {
        return trim((string) $_SERVER[$serverKey]);
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp($k, $name) === 0) {
                return trim((string) $v);
            }
        }
    }
    return '';
}

function mw_read_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        mw_json([
            'success' => false,
            'error_code' => 'INVALID_JSON',
            'message' => 'Format JSON tidak valid.',
        ], 400);
    }
    return $decoded;
}

function mw_require_api_key(string $expectedConfigKey, string $sourceLabel, string $endpoint, string $requestId): void
{
    $expected = (string) mw_config($expectedConfigKey, '');
    $provided = mw_header('X-API-KEY');
    if ($expected !== '' && $provided !== '' && hash_equals($expected, $provided)) {
        return;
    }

    LogService::record([
        'request_id' => $requestId,
        'source_system' => $sourceLabel,
        'target_system' => 'MIDDLEWARE',
        'endpoint' => $endpoint,
        'http_method' => $_SERVER['REQUEST_METHOD'] ?? 'POST',
        'http_status_code' => 401,
        'status' => 'UNAUTHORIZED',
        'error_message' => 'Header X-API-KEY kosong atau tidak valid.',
    ]);

    mw_json([
        'success' => false,
        'error_code' => 'UNAUTHORIZED',
        'message' => 'API Key tidak valid atau tidak disertakan pada header X-API-KEY.',
    ], 401);
}

$requestId = mw_header('X-Request-ID') ?: ('req-mw-' . bin2hex(random_bytes(6)));

// =========================================================================
// 1. POST /integration/api/v1/prescriptions (Asinkron: Terima & Antrekan)
// =========================================================================
if ($method === 'POST' && preg_match('#^/(?:integration/)?api/v1/prescriptions/?$#', $route)) {
    $start = microtime(true);
    mw_require_api_key('clinic_inbound_api_key', 'CLINIC', '/integration/api/v1/prescriptions', $requestId);

    $body = mw_read_json();
    if (!empty($body['request_id'])) {
        $requestId = trim((string) $body['request_id']);
    }

    $idempotencyKey = mw_header('X-Idempotency-Key') ?: trim((string) ($body['idempotency_key'] ?? ''));
    if ($idempotencyKey === '') {
        LogService::record([
            'request_id' => $requestId,
            'source_system' => 'CLINIC',
            'target_system' => 'MIDDLEWARE',
            'endpoint' => '/integration/api/v1/prescriptions',
            'http_method' => 'POST',
            'request_payload' => $body,
            'http_status_code' => 400,
            'status' => 'FAILED',
            'error_message' => 'X-Idempotency-Key atau idempotency_key wajib disertakan.',
        ]);
        mw_json([
            'success' => false,
            'error_code' => 'MISSING_IDEMPOTENCY_KEY',
            'message' => 'Header X-Idempotency-Key atau field idempotency_key wajib diisi.',
        ], 400);
    }

    // Validasi dasar struktur payload Klinik
    if (empty($body['prescription_id']) || empty($body['prescription_number']) || empty($body['items']) || !is_array($body['items'])) {
        LogService::record([
            'request_id' => $requestId,
            'source_system' => 'CLINIC',
            'target_system' => 'MIDDLEWARE',
            'endpoint' => '/integration/api/v1/prescriptions',
            'http_method' => 'POST',
            'request_payload' => $body,
            'http_status_code' => 422,
            'status' => 'FAILED',
            'error_message' => 'prescription_id, prescription_number, dan items wajib diisi.',
        ]);
        mw_json([
            'success' => false,
            'error_code' => 'VALIDATION_ERROR',
            'message' => 'Field prescription_id, prescription_number, dan items (minimal 1 obat) wajib diisi.',
        ], 422);
    }

    // Cek Idempotency
    $existing = IdempotencyService::find($idempotencyKey);
    if ($existing) {
        IdempotencyService::recordDuplicateHit((int) $existing['id']);
        $cachedResp = json_decode((string) $existing['response_body'], true) ?: [];
        $cachedResp['duplicate'] = true;
        $cachedResp['message'] = 'Request duplikat terdeteksi oleh idempotency; mengembalikan hasil transaksi sebelumnya.';

        LogService::record([
            'request_id' => $requestId,
            'transaction_id' => $existing['transaction_id'],
            'source_system' => 'CLINIC',
            'target_system' => 'MIDDLEWARE',
            'endpoint' => '/integration/api/v1/prescriptions',
            'http_method' => 'POST',
            'request_payload' => $body,
            'response_payload' => $cachedResp,
            'http_status_code' => 200,
            'status' => 'DUPLICATE',
            'error_message' => 'Idempotency key sudah pernah diproses: ' . $idempotencyKey,
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
        ]);
        mw_json($cachedResp, 200);
    }

    // Request Baru -> simpan ke integration_queue (PENDING) dan idempotency_requests
    $txId = 'TRX-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
    $reqHash = hash('sha256', json_encode($body));

    try {
        $pdo = get_integration_db();
        $pdo->beginTransaction();
        $queueId = QueueService::enqueue($requestId, $txId, $idempotencyKey, $body);

        $responseBody = [
            'success' => true,
            'message' => 'Resep diterima Integration Middleware dan masuk antrean asinkron.',
            'request_id' => $requestId,
            'transaction_id' => $txId,
            'idempotency_key' => $idempotencyKey,
            'queue_id' => $queueId,
            'queue_status' => 'PENDING',
            'duplicate' => false,
        ];

        IdempotencyService::save(
            $idempotencyKey,
            $requestId,
            $txId,
            '/integration/api/v1/prescriptions',
            $reqHash,
            202,
            $responseBody
        );
        $pdo->commit();

        LogService::record([
            'request_id' => $requestId,
            'transaction_id' => $txId,
            'source_system' => 'CLINIC',
            'target_system' => 'MIDDLEWARE_QUEUE',
            'endpoint' => '/integration/api/v1/prescriptions',
            'http_method' => 'POST',
            'request_payload' => $body,
            'response_payload' => $responseBody,
            'http_status_code' => 202,
            'status' => 'QUEUED',
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
        ]);

        mw_json($responseBody, 202);
    } catch (Throwable $ex) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        LogService::record([
            'request_id' => $requestId,
            'transaction_id' => $txId,
            'source_system' => 'CLINIC',
            'target_system' => 'MIDDLEWARE',
            'endpoint' => '/integration/api/v1/prescriptions',
            'http_method' => 'POST',
            'request_payload' => $body,
            'http_status_code' => 500,
            'status' => 'FAILED',
            'error_message' => $ex->getMessage(),
        ]);
        mw_json(['success' => false, 'message' => 'Gagal menyimpan antrean integrasi: ' . $ex->getMessage()], 500);
    }
}

// =========================================================================
// 2. POST /integration/api/v1/stock/check (Integrasi Sinkron Real-Time)
// =========================================================================
if ($method === 'POST' && preg_match('#^/(?:integration/)?api/v1/stock/check/?$#', $route)) {
    $start = microtime(true);
    mw_require_api_key('clinic_inbound_api_key', 'CLINIC', '/integration/api/v1/stock/check', $requestId);

    $body = mw_read_json();
    if (!empty($body['request_id'])) {
        $requestId = trim((string) $body['request_id']);
    }
    $items = $body['items'] ?? [];
    if (!is_array($items) || count($items) === 0) {
        mw_json(['success' => false, 'error_code' => 'VALIDATION_ERROR', 'message' => 'Array items wajib diisi.'], 422);
    }

    // 1. Transformasi kode Klinik -> Farmasi
    $mappedRes = transformStockCheckItems($items);
    if (!$mappedRes['success']) {
        $errResp = [
            'success' => false,
            'error_code' => 'UNMAPPED_DRUG_CODE',
            'message' => 'Pengecekan stok gagal: terdapat kode obat Klinik yang belum dipetakan.',
            'unmapped_codes' => $mappedRes['unmapped_codes'],
            'errors' => $mappedRes['errors'],
        ];
        LogService::record([
            'request_id' => $requestId,
            'source_system' => 'CLINIC',
            'target_system' => 'ADAPTER',
            'endpoint' => '/integration/api/v1/stock/check',
            'http_method' => 'POST',
            'request_payload' => $body,
            'response_payload' => $errResp,
            'http_status_code' => 422,
            'status' => 'UNMAPPED',
            'error_message' => 'Unmapped codes: ' . implode(', ', $mappedRes['unmapped_codes']),
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
        ]);
        mw_json($errResp, 422);
    }

    // 2. Kirim permintaan sinkron ke API Farmasi (PostgreSQL)
    $codePairs = array_map(fn($m) => $m['pharmacy_drug_code'] . ':' . $m['quantity'], $mappedRes['mapped']);
    $pharmacyUrl = rtrim((string) mw_config('pharmacy_base_url'), '/')
        . '/api/v1/inventory/check?codes=' . urlencode(implode(',', $codePairs));

    $pharmResp = HttpClient::request('GET', $pharmacyUrl, null, [
        'X-API-KEY' => (string) mw_config('pharmacy_outbound_api_key'),
        'X-Request-ID' => $requestId,
    ]);

    if (!$pharmResp['ok'] || !is_array($pharmResp['body'])) {
        $errMsg = 'Sistem Farmasi tidak dapat diakses saat cek stok: ' . ($pharmResp['error'] ?? ('HTTP ' . $pharmResp['http_code']));
        LogService::record([
            'request_id' => $requestId,
            'source_system' => 'MIDDLEWARE',
            'target_system' => 'PHARMACY',
            'endpoint' => '/api/v1/inventory/check',
            'http_method' => 'GET',
            'request_payload' => ['codes' => $codePairs],
            'response_payload' => $pharmResp['body'] ?? $pharmResp['raw_body'],
            'http_status_code' => $pharmResp['http_code'] ?: 503,
            'status' => 'FAILED',
            'error_message' => $errMsg,
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
        ]);
        mw_json([
            'success' => false,
            'error_code' => 'PHARMACY_UNAVAILABLE',
            'message' => $errMsg,
        ], 503);
    }

    // 3. Gabungkan kode Klinik + hasil stok Farmasi
    $pharmByCode = [];
    foreach ($pharmResp['body']['items'] ?? [] as $pit) {
        $pharmByCode[$pit['pharmacy_drug_code']] = $pit;
    }

    $mergedItems = [];
    $availableAll = true;
    foreach ($mappedRes['mapped'] as $m) {
        $pInfo = $pharmByCode[$m['pharmacy_drug_code']] ?? null;
        $sufficient = (bool) ($pInfo['sufficient'] ?? false);
        if (!$sufficient) {
            $availableAll = false;
        }
        $mergedItems[] = [
            'clinic_drug_code' => $m['clinic_drug_code'],
            'pharmacy_drug_code' => $m['pharmacy_drug_code'],
            'drug_name' => $pInfo['drug_name'] ?? $m['drug_name'],
            'requested_quantity' => $m['quantity'],
            'available_stock' => (int) ($pInfo['available_stock'] ?? 0),
            'sufficient' => $sufficient,
            'reason' => $pInfo['reason'] ?? '',
        ];
    }

    $out = [
        'success' => true,
        'request_id' => $requestId,
        'available_all' => $availableAll,
        'items' => $mergedItems,
    ];

    LogService::record([
        'request_id' => $requestId,
        'source_system' => 'CLINIC',
        'target_system' => 'PHARMACY',
        'endpoint' => '/integration/api/v1/stock/check',
        'http_method' => 'POST',
        'request_payload' => $body,
        'response_payload' => $out,
        'http_status_code' => 200,
        'status' => 'SUCCESS',
        'duration_ms' => (int) round((microtime(true) - $start) * 1000),
    ]);
    mw_json($out, 200);
}

// =========================================================================
// 3. POST /integration/api/v1/prescriptions/transform (Uji Adapter langsung)
// =========================================================================
if ($method === 'POST' && preg_match('#^/(?:integration/)?api/v1/prescriptions/transform/?$#', $route)) {
    $start = microtime(true);
    mw_require_api_key('clinic_inbound_api_key', 'CLINIC', '/integration/api/v1/prescriptions/transform', $requestId);

    $body = mw_read_json();
    $res = transformPrescriptionData($body);
    $httpCode = $res['success'] ? 200 : 422;

    LogService::record([
        'request_id' => $requestId,
        'source_system' => 'CLINIC',
        'target_system' => 'ADAPTER',
        'endpoint' => '/integration/api/v1/prescriptions/transform',
        'http_method' => 'POST',
        'request_payload' => $body,
        'response_payload' => $res,
        'http_status_code' => $httpCode,
        'status' => $res['success'] ? 'TRANSFORM_SUCCESS' : (!empty($res['unmapped_codes']) ? 'UNMAPPED' : 'TRANSFORM_FAILED'),
        'error_message' => $res['success'] ? null : 'Transformasi gagal (' . count($res['errors']) . ' error)',
        'duration_ms' => (int) round((microtime(true) - $start) * 1000),
    ]);

    mw_json([
        'success' => $res['success'],
        'error_code' => $res['success'] ? null : (!empty($res['unmapped_codes']) ? 'UNMAPPED_DRUG_CODE' : 'TRANSFORM_ERROR'),
        'message' => $res['success'] ? 'Transformasi data resep berhasil.' : 'Transformasi gagal: periksa daftar kesalahan.',
        'transformed_data' => $res['data'],
        'unmapped_codes' => $res['unmapped_codes'],
        'errors' => $res['errors'],
    ], $httpCode);
}

// =========================================================================
// 4. GET /integration/api/v1/logs (Query Integration Logs)
// =========================================================================
if ($method === 'GET' && preg_match('#^/(?:integration/)?api/v1/logs/?$#', $route)) {
    $isSessionAdmin = !empty($_SESSION['mw_user']);
    if (!$isSessionAdmin) {
        mw_require_api_key('clinic_inbound_api_key', 'CLIENT', '/integration/api/v1/logs', $requestId);
    }

    $pdo = get_integration_db();
    $where = ['1=1'];
    $params = [];
    if (!empty($_GET['status'])) {
        $where[] = 'status = ?';
        $params[] = trim((string) $_GET['status']);
    }
    if (!empty($_GET['endpoint'])) {
        $where[] = 'endpoint LIKE ?';
        $params[] = '%' . trim((string) $_GET['endpoint']) . '%';
    }
    if (!empty($_GET['request_id'])) {
        $where[] = 'request_id = ?';
        $params[] = trim((string) $_GET['request_id']);
    }
    if (!empty($_GET['date_from'])) {
        $where[] = 'DATE(created_at) >= ?';
        $params[] = trim((string) $_GET['date_from']);
    }
    if (!empty($_GET['date_to'])) {
        $where[] = 'DATE(created_at) <= ?';
        $params[] = trim((string) $_GET['date_to']);
    }

    $limit = min(200, max(1, (int) ($_GET['limit'] ?? 50)));
    $sql = 'SELECT * FROM integration_logs WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT ' . $limit;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    mw_json([
        'success' => true,
        'count' => $stmt->rowCount(),
        'data' => $stmt->fetchAll(),
    ], 200);
}

// =========================================================================
// 5. POST /integration/api/v1/webhooks/pharmacy-status (Dari Sistem Farmasi)
// =========================================================================
if ($method === 'POST' && preg_match('#^/(?:integration/)?api/v1/webhooks/pharmacy-status/?$#', $route)) {
    mw_require_api_key('pharmacy_webhook_api_key', 'PHARMACY', '/integration/api/v1/webhooks/pharmacy-status', $requestId);
    $body = mw_read_json();
    $res = WebhookService::handlePharmacyWebhook($body, $requestId);
    mw_json([
        'success' => $res['ok'],
        'acknowledged' => $res['ok'],
        'event_id' => $res['event_id'] ?? null,
        'duplicate' => $res['duplicate'] ?? false,
        'clinic_notified' => $res['clinic_notified'] ?? false,
        'message' => $res['message'] ?? 'Webhook status resep diproses.',
    ], $res['http_code']);
}

// =========================================================================
// 6. POST /integration/api/v1/queue/{id}/retry (Retry Manual Antrean)
// =========================================================================
if ($method === 'POST' && preg_match('#^/(?:integration/)?api/v1/queue/(\d+)/retry/?$#', $route, $m)) {
    $isSessionAdmin = !empty($_SESSION['mw_user']) && ($_SESSION['mw_user']['role'] ?? '') === 'INTEGRATION_ADMIN';
    if (!$isSessionAdmin) {
        mw_require_api_key('clinic_inbound_api_key', 'ADMIN_API', '/integration/api/v1/queue/retry', $requestId);
    }

    $jobId = (int) $m[1];
    $ok = QueueService::resetForManualRetry($jobId);
    if (!$ok) {
        mw_json(['success' => false, 'message' => 'Antrean tidak ditemukan atau sudah SUCCESS.'], 404);
    }
    mw_json(['success' => true, 'message' => "Antrean #{$jobId} dijadwalkan ulang untuk diproses worker."], 200);
}

mw_json([
    'success' => false,
    'error_code' => 'NOT_FOUND',
    'message' => 'Endpoint Integration Middleware tidak ditemukan: ' . $method . ' ' . $route,
], 404);
