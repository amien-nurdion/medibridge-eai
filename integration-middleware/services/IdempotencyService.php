<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

class IdempotencyService
{
    public static function find(string $idempotencyKey): ?array
    {
        $pdo = get_integration_db();
        $stmt = $pdo->prepare("SELECT * FROM idempotency_requests WHERE idempotency_key = ? LIMIT 1");
        $stmt->execute([$idempotencyKey]);
        return $stmt->fetch() ?: null;
    }

    public static function recordDuplicateHit(int $id): void
    {
        $pdo = get_integration_db();
        $pdo->prepare("UPDATE idempotency_requests SET duplicate_hits = duplicate_hits + 1 WHERE id = ?")->execute([$id]);
    }

    public static function save(
        string $idempotencyKey,
        string $requestId,
        string $transactionId,
        string $endpoint,
        string $requestHash,
        int $statusCode,
        array $responseBody
    ): void {
        $pdo = get_integration_db();
        $stmt = $pdo->prepare("
            INSERT INTO idempotency_requests (idempotency_key, request_id, transaction_id, endpoint, request_hash, response_status_code, response_body)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $idempotencyKey,
            $requestId,
            $transactionId,
            $endpoint,
            $requestHash,
            $statusCode,
            json_encode($responseBody, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }
}
