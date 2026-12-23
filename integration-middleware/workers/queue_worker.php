#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * MediBridge EAI — PHP CLI Queue Worker
 *
 * Cara menjalankan di Windows / XAMPP:
 *   Mode daemon (terus berjalan):
 *     & "C:\xampp 8.2 new\php\php.exe" "C:\xampp 8.2 new\htdocs\medibridge-eai\integration-middleware\workers\queue_worker.php"
 *
 *   Mode single-pass (proses semua antrean PENDING siap jalan lalu berhenti):
 *     & "C:\xampp 8.2 new\php\php.exe" "C:\xampp 8.2 new\htdocs\medibridge-eai\integration-middleware\workers\queue_worker.php" --once
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Worker hanya boleh dijalankan melalui PHP CLI.');
}

require_once __DIR__ . '/../services/QueueService.php';

$runOnce = in_array('--once', $argv ?? [], true);
$sleepSec = 2;
$workerId = 'worker-' . gethostname() . '-' . getmypid();

echo "[" . date('Y-m-d H:i:s') . "] MediBridge Queue Worker dimulai ({$workerId}) mode=" . ($runOnce ? 'ONCE' : 'DAEMON') . PHP_EOL;

$processedTotal = 0;

do {
    $processedInBatch = 0;
    try {
        while (true) {
            $job = QueueService::claimNextJob($workerId);
            if (!$job) {
                break;
            }
            $processedInBatch++;
            $processedTotal++;
            echo sprintf(
                "[%s] Memproses job #%d (TX=%s, Rx=%s, Attempt=%d/%d)... ",
                date('Y-m-d H:i:s'),
                $job['id'],
                $job['transaction_id'],
                $job['prescription_number'],
                $job['attempts'],
                $job['max_attempts']
            );
            $result = QueueService::processJob($job);
            echo $result['status'] . ' — ' . $result['message'] . PHP_EOL;
        }
    } catch (Throwable $ex) {
        fwrite(STDERR, "[" . date('Y-m-d H:i:s') . "] WORKER ERROR: " . $ex->getMessage() . PHP_EOL);
    }

    if ($runOnce) {
        break;
    }

    if ($processedInBatch === 0) {
        sleep($sleepSec);
    }
} while (true);

echo "[" . date('Y-m-d H:i:s') . "] Worker selesai. Total diproses: {$processedTotal}" . PHP_EOL;
