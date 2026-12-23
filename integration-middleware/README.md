# MediBridge — Integration Middleware

Lapisan integrasi Enterprise Application Integration (EAI) berbasis **PHP 8 Native + MySQL (`integration_db`) + PDO + cURL PHP + PHP CLI Worker**.

## Komponen Utama
- **Adapter / Translator (`adapters/PrescriptionAdapter.php`):** Fungsi `transformPrescriptionData($prescription)` untuk mengubah kode obat Klinik (`KLIN-xxx`) menjadi kode Farmasi (`FARM-xxx`) berdasarkan `drug_code_mappings` secara eksplisit tanpa fuzzy name matching.
- **Database-Backed Queue & Worker (`services/QueueService.php`, `workers/queue_worker.php`):** Pemrosesan asinkron dengan row-level locking (`FOR UPDATE SKIP LOCKED`), exponential backoff retry, batas percobaan, dan retry manual oleh admin.
- **Idempotency (`services/IdempotencyService.php`):** Pencegahan duplikasi transaksi menggunakan `X-Idempotency-Key` & `request_id`.
- **Webhook Receiver (`services/WebhookService.php`):** Menerima status resep dari Sistem Farmasi dan meneruskannya ke Sistem Klinik.
- **Integration Logging (`services/LogService.php`):** Audit trail tersanitasi tanpa secret/API Key/password.

## Menjalankan PHP CLI Worker di Windows / XAMPP
```powershell
& "C:\xampp 8.2 new\php\php.exe" "C:\xampp 8.2 new\htdocs\medibridge-eai\integration-middleware\workers\queue_worker.php"
```
Mode sekali jalan (`--once`):
```powershell
& "C:\xampp 8.2 new\php\php.exe" "C:\xampp 8.2 new\htdocs\medibridge-eai\integration-middleware\workers\queue_worker.php" --once
```

## Akses Dashboard Monitoring
URL: `http://localhost/medibridge-eai/integration-middleware/`
- Admin EAI: `admin_eai` / `AdminEai123!`
- Monitor Viewer: `monitor1` / `Monitor123!`
