# Arsitektur Integrasi — MediBridge EAI

**Proyek:** MediBridge – Integrated Clinic & Pharmacy System  
**Studi Kasus 3:** Integrasi Sistem Pendaftaran Klinik & Sistem Farmasi (Pertukaran Resep Elektronik & Transformasi Kode Obat)  
**Institusi:** Program Studi Sistem Informasi, STIMIK Tunas Bangsa Banjarnegara (TA 2026/2027)

---

## 1. Analisis Kebutuhan

### 1.1 Kebutuhan Fungsional

#### A. Sistem Klinik (`clinic-system` — PHP 8 Native + MySQL `clinic_db`)
1. **Autentikasi & RBAC:** Login/logout dengan `password_hash()` / `password_verify()`, manajemen pengguna, pengaturan profil, dan pembatasan akses untuk role `ADMIN_KLINIK`, `PETUGAS_PENDAFTARAN`, dan `DOKTER`.
2. **Dashboard Klinik:** Ringkasan total pasien, pendaftaran hari ini, pemeriksaan, total resep, status pengiriman resep (berhasil, menunggu, gagal), grafik statistik, dan aktivitas terbaru.
3. **Master Data Pasien, Dokter, Poli & Jadwal:** CRUD pasien dengan nomor rekam medis otomatis unik (`RM-YYYYMM-XXXX`), CRUD dokter, CRUD poli, dan manajemen jadwal praktik dokter.
4. **Pendaftaran & Antrean:** Registrasi kunjungan pasien ke poli/dokter dengan nomor antrean otomatis harian (`A-001`, dst.) dan status `WAITING`, `IN_PROGRESS`, `COMPLETED`, `CANCELLED`.
5. **Pemeriksaan Medis:** Pencatatan keluhan, diagnosis, hasil pemeriksaan fisik/tindakan, serta riwayat pemeriksaan pasien.
6. **Resep Elektronik (E-Prescription):** Tambah/edit/hapus item obat menggunakan kode obat internal Klinik (`KLIN-xxx`), simpan, validasi resep, cek stok real-time via Middleware (sinkron), kirim resep ke Farmasi via Middleware (asinkron), serta pemantauan status & riwayat pengiriman.
7. **Penerimaan Status Balik:** Endpoint internal Klinik untuk menerima pembaruan status resep dari Middleware dan menyimpannya ke `prescription_status_histories`.

#### B. Integration Middleware (`integration-middleware` — PHP 8 Native + MySQL `integration_db` + PHP CLI Worker)
1. **API Gateway & Validasi:** Menerima permintaan REST JSON, validasi header `X-API-KEY`, validasi schema payload, dan pencatatan `X-Request-ID`.
2. **Adapter / Data Transformation:** Fungsi `transformPrescriptionData($prescription)` untuk memetakan kode obat Klinik (`KLIN-xxx`) menjadi kode obat Farmasi (`FARM-xxx`) berdasarkan tabel `drug_code_mappings` dan menyusun ulang struktur JSON sesuai kontrak API Farmasi. Menolak transaksi jika ada kode obat yang belum dipetakan.
3. **Manajemen Mapping Kode Obat:** UI admin untuk melihat, menambah, mengubah, mengaktifkan/menonaktifkan mapping, pencarian kode obat, dan deteksi kode yang belum dipetakan.
4. **Integrasi Sinkron:** Endpoint `POST /integration/api/v1/stock/check` untuk meneruskan pengecekan ketersediaan stok obat ke API Farmasi setelah transformasi kode obat.
5. **Integrasi Asinkron (Database-Backed Queue & Worker):** Menyimpan resep ke `integration_queue` dan mengembalikan `202 Accepted`; PHP CLI Worker mengambil antrean dengan row-level locking (`SELECT ... FOR UPDATE SKIP LOCKED`), melakukan transformasi, mengirim ke API Farmasi via cURL, menangani retry bertahap (exponential backoff), timeout, batas percobaan, dan retry manual oleh admin.
6. **Idempotency:** Mencegah duplikasi menggunakan `request_id`, `transaction_id`, dan `idempotency_key` pada tabel `idempotency_requests`.
7. **Webhook Receiver & Forwarder:** Menerima webhook perubahan status resep dari Farmasi, memvalidasi `X-API-KEY`, menyimpan ke `webhook_events`, dan meneruskan update status ke Sistem Klinik.
8. **Monitoring & Logging:** Mencatat semua transaksi integrasi, transformasi, error, dan retry pada `integration_logs` (tanpa menyimpan secret/password/API Key) serta menyajikannya pada dashboard monitoring.

#### C. Sistem Farmasi (`pharmacy-system` — Python Flask + PostgreSQL `pharmacy_db`)
1. **Autentikasi & RBAC:** Login/logout dengan password hashing aman (`werkzeug.security` / `scrypt`/`pbkdf2`), manajemen pengguna, dan hak akses role `ADMIN_FARMASI` dan `PETUGAS_FARMASI`.
2. **Dashboard Farmasi:** Total jenis obat, total persediaan, peringatan obat hampir habis, obat mendekati/sudah kedaluwarsa, serta ringkasan resep masuk berdasarkan status.
3. **Master Data Obat & Inventaris:** CRUD kategori obat, satuan obat, master obat berkode `FARM-xxx`, batch/kedaluwarsa, stok masuk, stok keluar, penyesuaian stok, dan riwayat transaksi stok.
4. **Transaksi Stok Aman:** Pengurangan stok menggunakan transaksi database PostgreSQL dan row-level locking (`SELECT ... FOR UPDATE`) guna mencegah race condition dan stok negatif.
5. **REST API Penerimaan Resep & Cek Stok:** Endpoint `POST /api/v1/prescriptions` (dengan idempotency pada `external_prescription_id`), `GET /api/v1/prescriptions/{id}`, dan `GET /api/v1/inventory/check`.
6. **Pemrosesan Resep:** Alur status `RECEIVED` -> `VALIDATED` -> `PROCESSING` -> `READY` -> `DISPENSED` (atau `REJECTED` dengan alasan). Pengurangan stok hanya terjadi secara atomik saat konfirmasi `DISPENSED` dan seluruh item mencukupi.
7. **Webhook Outbox:** Setiap perubahan status dicatat pada `webhook_outbox` dan dikirim ke Middleware dengan `X-API-KEY`; jika gagal, dijadwalkan untuk pengiriman ulang (retry).

### 1.2 Kebutuhan Nonfungsional
- **Heterogenitas & Loosely Coupled:** PHP 8 Native + MySQL untuk Klinik dan Middleware; Python Flask + PostgreSQL untuk Farmasi. Masing-masing database terisolasi penuh (zero cross-DB access).
- **Keamanan:** API Key di header `X-API-KEY` (disimpan di konfigurasi server/env luar webroot), prepared statements/ORM untuk mencegah SQL Injection, CSRF token pada seluruh form web, RBAC ketat, dan masking secret pada log.
- **Keandalan & Toleransi Kegagalan:** Queue asinkron berbasis MySQL, retry bertahap, timeout terkendali, row-level locking worker dan stok, serta webhook outbox retry.
- **Idempotency & Konsistensi:** Unique constraint di Middleware (`idempotency_key`, `request_id`) dan Farmasi (`external_prescription_id`).
- **Observability:** Correlation ID (`request_id`, `transaction_id`) yang dapat ditelusuri lintas Klinik, Middleware, dan Farmasi.
- **Usability:** UI responsif Bootstrap 5 dengan identitas visual berbeda per sistem (Biru Medis untuk Klinik, Navy/Ungu untuk Middleware, Hijau Medis untuk Farmasi).

---

## 2. Diagram Arsitektur Tiga Komponen

```mermaid
flowchart LR
    subgraph SYS_A["Sistem A: Klinik (Source System)"]
        direction TB
        C_UI["Web UI Klinik<br/>HTML5 / Bootstrap 5 / Fetch API"]
        C_APP["Backend PHP 8 Native<br/>(Apache XAMPP :80)"]
        C_DB[("MySQL 8<br/>clinic_db")]
        C_UI --> C_APP
        C_APP <-->|"PDO"| C_DB
    end

    subgraph SYS_MW["Lapisan Integrasi: Integration Middleware"]
        direction TB
        MW_UI["Dashboard Monitoring & Mapping<br/>HTML5 / Bootstrap 5"]
        MW_API["REST API & Webhook Receiver<br/>PHP 8 Native (Apache XAMPP :80)"]
        MW_ADAPTER["Adapter / Translator<br/>transformPrescriptionData()"]
        MW_WORKER["PHP CLI Queue Worker<br/>(Background Retry & Dispatch)"]
        MW_DB[("MySQL 8<br/>integration_db")]

        MW_UI --> MW_API
        MW_API <-->|"PDO"| MW_DB
        MW_API --> MW_ADAPTER
        MW_WORKER <-->|"Lock & Poll Queue"| MW_DB
        MW_WORKER --> MW_ADAPTER
    end

    subgraph SYS_B["Sistem B: Farmasi (Target System)"]
        direction TB
        P_UI["Web UI Farmasi<br/>HTML5 / Bootstrap 5 / Jinja2"]
        P_APP["Backend Python Flask<br/>(Flask Server :5000)"]
        P_OUTBOX["Webhook Outbox Dispatcher"]
        P_DB[("PostgreSQL<br/>pharmacy_db")]

        P_UI --> P_APP
        P_APP <-->|"SQLAlchemy + psycopg"| P_DB
        P_OUTBOX <--> P_DB
    end

    C_APP -->|"1. Sync Stock Check / Async Send Rx<br/>REST JSON + X-API-KEY (cURL)"| MW_API
    MW_API -->|"2. Sync Stock Query<br/>REST JSON + X-API-KEY"| P_APP
    MW_WORKER -->|"3. Async Transformed Rx<br/>REST JSON + X-API-KEY (cURL)"| P_APP
    P_OUTBOX -->|"4. Status Webhook<br/>POST JSON + X-API-KEY"| MW_API
    MW_API -->|"5. Status Callback<br/>POST JSON + X-API-KEY"| C_APP
```

---

## 3. Diagram Alur Integrasi Resep (End-to-End)

```mermaid
flowchart TD
    A["Pasien Mendaftar di Klinik"] --> B["Dokter Melakukan Pemeriksaan"]
    B --> C["Dokter Membuat Resep Elektronik<br/>(Kode Obat: KLIN-xxx)"]
    C --> D["Simpan & Validasi Resep di clinic_db"]
    D --> E{"Cek Stok Real-Time?<br/>(Opsional - Sinkron)"}
    E -- "Ya" --> F["Klinik -> Middleware: POST /stock/check"]
    F --> G["Middleware Transform KLIN -> FARM<br/>& Query API Farmasi"]
    G --> H["Tampilkan Status Ketersediaan Stok ke Dokter"]
    H --> I["Klik 'Kirim Resep ke Farmasi'"]
    E -- "Tidak" --> I

    I --> J["Klinik -> Middleware: POST /integration/api/v1/prescriptions<br/>(X-API-KEY, X-Idempotency-Key)"]
    J --> K{"Validasi API Key,<br/>JSON & Idempotency?"}
    K -- "Gagal 401/400" --> L["Catat integration_logs & Kembalikan Error"]
    K -- "Duplikat" --> M["Catat Duplikat & Kembalikan Respons Sebelumnya"]
    K -- "Valid" --> N["Simpan ke integration_queue (PENDING)<br/>Respons 202 Accepted ke Klinik"]

    N --> O["PHP CLI Worker Mengambil Antrean<br/>(Row Lock -> PROCESSING)"]
    O --> P["Adapter: transformPrescriptionData()<br/>Mapping KLIN-xxx -> FARM-xxx"]
    P --> Q{"Semua Kode Obat<br/>Terpetakan?"}
    Q -- "Tidak" --> R["Tandai FAILED (Unmapped Drug Code)<br/>Catat integration_logs"]
    Q -- "Ya" --> S["Worker Kirim JSON Baru ke API Farmasi<br/>POST /api/v1/prescriptions"]

    S --> T{"Farmasi Terjangkau<br/>& Valid?"}
    T -- "Timeout / 5xx" --> U{"attempts < max_attempts?"}
    U -- "Ya" --> V["Jadwalkan Retry Bertahap<br/>(next_retry_at)"]
    U -- "Tidak" --> W["Tandai FAILED & Catat Log<br/>(Siap Retry Manual Admin)"]
    T -- "201 Created" --> X["Tandai Antrean SUCCESS<br/>Resep Masuk pharmacy_db (RECEIVED)"]

    X --> Y["Petugas Farmasi Validasi & Siapkan Obat<br/>(VALIDATED -> PROCESSING -> READY)"]
    Y --> Z{"Stok Semua Item<br/>Mencukupi?"}
    Z -- "Tidak" --> AA["Tolak Resep (REJECTED)<br/>atau Tahan Tanpa Kurangi Stok Parsial"]
    Z -- "Ya" --> AB["Konfirmasi Penyerahan (DISPENSED)<br/>Kurangi Stok Atomik (FOR UPDATE)"]

    AA --> AC["Farmasi Kirim Webhook Status ke Middleware<br/>(via webhook_outbox + Retry)"]
    Y --> AC
    AB --> AC
    AC --> AD["Middleware Validasi Webhook, Simpan Event,<br/>& Perbarui Status ke Sistem Klinik"]
    AD --> AE["Klinik Menampilkan Status Resep Terbaru"]
```
