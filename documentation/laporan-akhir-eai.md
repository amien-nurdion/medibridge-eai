# LAPORAN AKHIR PROYEK ENTERPRISE APPLICATION INTEGRATION (EAI)
## MEDIBRIDGE — INTEGRASI SISTEM PENDAFTARAN KLINIK DAN SISTEM FARMASI BERBASIS ENTERPRISE APPLICATION INTEGRATION

**Program Studi:** Sistem Informasi  
**Institusi:** STIMIK Tunas Bangsa Banjarnegara  
**Tahun Akademik:** 2026/2027  
**Studi Kasus 3:** Pertukaran Data Resep Elektronik dari Poli Dokter ke Sistem Inventaris Obat Apotek Beserta Transformasi Kode Obat Antar-Sistem

---

## BAB I: PENDAHULUAN

### 1.1 Latar Belakang Masalah
Pada banyak fasilitas pelayanan kesehatan tingkat pertama, sistem informasi pendaftaran/pelayanan klinik dan sistem informasi inventaris farmasi sering dikembangkan secara terpisah dengan platform, bahasa pemrograman, basis data, serta standar pengkodean obat yang berbeda. Ketidakterpaduan ini menimbulkan proses input ulang resep secara manual oleh petugas farmasi, risiko kesalahan pembacaan resep dan ketidaksesuaian kode obat (`KLIN-xxx` vs `FARM-xxx`), keterlambatan informasi ketersediaan stok obat kepada dokter, serta tidak adanya visibilitas status penyiapan obat bagi poli klinik.

Penerapan pendekatan **Enterprise Application Integration (EAI)** melalui lapisan **Integration Middleware** menjadi solusi strategis agar kedua aplikasi heterogen tetap dapat berjalan secara independen (*loosely coupled*), tanpa akses langsung antar-basis data (*zero direct cross-database access*), namun mampu bertukar data resep elektronik secara otomatis, aman, andal, dan teraudit.

### 1.2 Tujuan dan Manfaat Integrasi
**Tujuan:**
1. Menghubungkan Sistem Pendaftaran Klinik (PHP 8 Native + MySQL) dan Sistem Inventaris Farmasi (Python Flask + PostgreSQL) melalui lapisan Integration Middleware (PHP 8 Native + MySQL + PHP CLI Worker).
2. Mengimplementasikan komponen **Adapter/Translator** (`transformPrescriptionData()`) untuk memetakan perbedaan kode obat (`KLIN-xxx` → `FARM-xxx`) dan struktur atribut JSON antar-sistem.
3. Menerapkan komunikasi **sinkron** (pengecekan stok obat real-time) dan **asinkron** (pengiriman resep melalui database-backed queue, PHP CLI Worker, serta webhook status dua arah).
4. Menjamin keandalan integrasi dengan autentikasi `X-API-KEY`, idempotency, retry bertahap (*exponential backoff*), row-level locking, dan `integration_logs`.

**Manfaat:**
- Menghilangkan entri ulang resep manual dan menekan kesalahan pengkodean obat.
- Memberikan informasi stok obat secara real-time kepada dokter sebelum resep dikirim.
- Menjaga ketahanan sistem: apabila Sistem Farmasi sedang tidak aktif sementara, resep tetap aman di antrean Middleware dan otomatis dikirim ulang saat layanan pulih.
- Menyediakan jejak audit integrasi lengkap untuk monitoring dan pemecahan masalah.

### 1.3 Ruang Lingkup Sistem
1. **Sistem A — Klinik (`clinic-system`):** Autentikasi RBAC, master pasien/dokter/poli/jadwal, pendaftaran antrean otomatis, pemeriksaan medis, resep elektronik (`KLIN-xxx`), cek stok sinkron, pengiriman resep ke Middleware, dan penerimaan callback status.
2. **Integration Middleware (`integration-middleware`):** API Gateway (`X-API-KEY`), Adapter transformasi kode obat (`drug_code_mappings`), antrean asinkron (`integration_queue`), PHP CLI Worker, idempotency (`idempotency_requests`), webhook receiver (`webhook_events`), dan dashboard monitoring `integration_logs`.
3. **Sistem B — Farmasi (`pharmacy-system`):** Autentikasi RBAC, master obat (`FARM-xxx`), kategori, satuan, manajemen inventaris dengan `SELECT ... FOR UPDATE`, REST API penerimaan resep idempotent, pemrosesan resep (`RECEIVED` → `DISPENSED` / `REJECTED`), pengurangan stok atomik tanpa pengurangan parsial, dan `webhook_outbox`.

---

## BAB II: PERANCANGAN ARSITEKTUR INTEGRASI

### 2.1 Arsitektur Sistem
MediBridge menggunakan arsitektur tiga lapis (*Three-Component Hub-and-Spoke EAI*):
- **Sistem Klinik:** PHP 8 Native + PDO + MySQL (`clinic_db`), berjalan pada Apache XAMPP.
- **Integration Middleware:** PHP 8 Native + PDO + MySQL (`integration_db`) + PHP CLI Worker, berjalan pada Apache XAMPP.
- **Sistem Farmasi:** Python Flask + SQLAlchemy + psycopg + PostgreSQL (`pharmacy_db`), berjalan pada Flask Server port `5000`.

Seluruh database terisolasi penuh; komunikasi antar-aplikasi hanya dilakukan melalui REST API JSON dan Webhook yang diamankan dengan `X-API-KEY`. Diagram arsitektur lengkap tercantum pada [architecture.md](architecture.md).

### 2.2 Alur Proses Bisnis Terintegrasi
1. Pasien didaftarkan di poli/dokter (nomor antrean otomatis) → dokter melakukan pemeriksaan → dokter membuat, menyimpan, dan memvalidasi resep elektronik.
2. *(Sinkron)* Dokter dapat mengecek ketersediaan stok obat secara langsung via `POST /integration/api/v1/stock/check` yang mentransformasi `KLIN-xxx` → `FARM-xxx` lalu memanggil `GET /api/v1/inventory/check` di Farmasi.
3. *(Asinkron)* Resep tervalidasi dikirim ke `POST /integration/api/v1/prescriptions` (`202 Accepted` masuk `integration_queue`). PHP CLI Worker mengunci baris antrean, menjalankan `transformPrescriptionData()`, lalu mengirim ke `POST /api/v1/prescriptions` di Flask Farmasi.
4. Petugas Farmasi memvalidasi, menyiapkan, dan mengonfirmasi penyerahan obat (`DISPENSED`). Stok seluruh item dikurangi secara atomik dalam satu transaksi PostgreSQL. Setiap perubahan status dikirim balik via `webhook_outbox` → Middleware → callback Klinik.

Diagram alur & sequence diagram sinkron/asinkron tercantum pada [architecture.md](architecture.md) dan [sequence-diagram.md](sequence-diagram.md).

### 2.3 Spesifikasi dan Pemetaan Data
Pemetaan kode obat disimpan pada tabel `drug_code_mappings` di `integration_db` (contoh: `KLIN-001` → `FARM-101` untuk Paracetamol 500 mg, `KLIN-002` → `FARM-205` untuk Amoxicillin 500 mg, `KLIN-003` → `FARM-310` untuk Vitamin C 50 mg, `KLIN-004` → `FARM-415` untuk Antasida Tablet). Rincian lengkap tabel mapping dan transformasi struktur JSON tercantum pada [data-mapping.md](data-mapping.md) serta ERD tiga database pada [database-design.md](database-design.md).

### 2.4 Spesifikasi Kontrak API
Kontrak lengkap seluruh endpoint Klinik, Middleware, dan Farmasi beserta header (`X-API-KEY`, `X-Request-ID`, `X-Idempotency-Key`), kode status HTTP (`200`, `201`, `202`, `400`, `401`, `404`, `409`, `422`, `500`, `503`), serta contoh JSON request/response tercantum pada [api-documentation.md](api-documentation.md).

---

## BAB III: IMPLEMENTASI DAN MEKANISME KEANDALAN

### 3.1 Lingkungan Pengembangan
- Sistem Operasi: Windows (XAMPP 8.2, Apache 2.4.58, PHP 8.2.12, MySQL/MariaDB)
- Runtime Farmasi: Python 3.14.11, Flask 3.1.3, SQLAlchemy 2.1.10, psycopg 3.3.10, PostgreSQL 19.0
- UI Framework: Bootstrap 5.3, Bootstrap Icons, Chart.js 4.4

### 3.2 Implementasi Transformasi Data dan Keamanan Autentikasi
- **Adapter (`integration-middleware/adapters/PrescriptionAdapter.php`):** Fungsi `transformPrescriptionData($prescription)` memeriksa kelengkapan header & item resep, mencari mapping aktif pada `drug_code_mappings`, menolak transaksi apabila ditemukan kode obat yang belum dipetakan (mis. `KLIN-999` → HTTP `422 UNMAPPED_DRUG_CODE`), dan tidak pernah melakukan pencocokan otomatis berdasarkan kemiripan nama.
- **Keamanan API & Aplikasi:** Setiap arah komunikasi menggunakan `X-API-KEY` khusus yang disimpan pada `config/local.php` (PHP) dan `.env` (Flask) di luar publik dan diabaikan pada `.gitignore`. Validasi menggunakan `hash_equals()` / `hmac.compare_digest()`. Form web dilindungi CSRF token, query menggunakan PDO prepared statements / SQLAlchemy ORM, serta `LogService::sanitize()` menyensor field sensitif agar tidak tercatat di log.

### 3.3 Implementasi Idempotency dan Pencatatan Log
- **Idempotency Middleware (`idempotency_requests`):** Mengunci setiap pengiriman berdasarkan `X-Idempotency-Key` unik. Request ulang mengembalikan respons sebelumnya (`duplicate: true`) dan menaikkan `duplicate_hits` tanpa menambah antrean baru.
- **Idempotency Farmasi (`pharmacy_prescriptions.external_prescription_id` UNIQUE):** Mencegah duplikasi resep dan pengurangan stok ganda di PostgreSQL.
- **Database-Backed Queue & Worker (`workers/queue_worker.php`):** Mengunci antrean dengan `SELECT ... FOR UPDATE SKIP LOCKED`, menerapkan penundaan retry bertahap (`base * 2^(attempt-1)`), batas `max_attempts`, serta retry manual dari dashboard.
- **Transaksi Stok Atomik (`inventory_service.py` & `prescription_service.py`):** Menggunakan `with_for_update()` pada PostgreSQL saat `DISPENSED`; jika salah satu item stok tidak mencukupi, transaksi di-rollback penuh tanpa pengurangan parsial.
- **Integration Logging (`integration_logs`):** Mencatat seluruh peristiwa `QUEUED`, `TRANSFORM_SUCCESS`, `UNMAPPED`, `RETRYING`, `SUCCESS`, `DUPLICATE`, `UNAUTHORIZED`, dan `WEBHOOK_SUCCESS` beserta durasi (`duration_ms`).

---

## BAB IV: PENGUJIAN DAN ANALISIS

### 4.1 Tabel Skenario Pengujian
Seluruh **20 skenario pengujian (TC-01 s.d. TC-20)** telah dieksekusi langsung terhadap Apache/PHP, MySQL (`clinic_db` & `integration_db`), PHP CLI Worker, dan Python Flask + PostgreSQL (`pharmacy_db`) dengan hasil **20/20 PASS (100%)**. Tabel hasil pengujian lengkap tersedia pada [testing.md](testing.md).

### 4.2 Analisis Hasil Pengujian & Bukti Log Integrasi
- **Transformasi & Validasi:** Pengiriman resep berisi `KLIN-001` & `KLIN-002` sukses ditransformasi menjadi `FARM-101` & `FARM-205`; sebaliknya `KLIN-999` ditolak pada lapisan Adapter (`422`) sebelum mencapai Farmasi.
- **Toleransi Kegagalan (TC-15 & TC-16):** Ketika server Flask dimatikan, PHP CLI Worker menangkap error koneksi (`HTTP 503`), mengubah status log menjadi `RETRYING`, dan menjadwalkan `next_retry_at`. Setelah Flask dinyalakan kembali, retry berhasil mengirimkan resep hingga `SUCCESS`.
- **Integritas Stok & Webhook (TC-11, TC-18, TC-19):** Penyerahan `DISPENSED` menurunkan stok `FARM-101` (250 → 240) dan `FARM-205` (180 → 165) dalam satu transaksi atomik dan mengirimkan webhook balik ke Middleware → Klinik sehingga status resep di Klinik otomatis berubah menjadi `DISPENSED`.

*(Tambahkan tangkapan layar Dashboard Klinik, Mapping & Integration Logs Middleware, Pemrosesan Resep Farmasi, serta output terminal PHP CLI Worker pada saat penyusunan dokumen Word/PDF akhir).*

---

## BAB V: PENUTUP

### 5.1 Kesimpulan
Proyek **MediBridge – Integrated Clinic & Pharmacy System** berhasil mengimplementasikan arsitektur **Enterprise Application Integration (EAI)** secara nyata pada lingkungan teknologi heterogen (PHP 8 Native + MySQL dan Python Flask + PostgreSQL). Seluruh 16 kriteria keberhasilan — termasuk pemisahan tiga database, transformasi kode obat oleh Adapter, integrasi sinkron & asinkron, webhook status dua arah, keamanan `X-API-KEY`, idempotency, row-level locking, retry error handling, dan integration logging — telah terverifikasi berfungsi dengan tingkat kelulusan pengujian 100% (20/20 skenario PASS).

### 5.2 Kendala Teknis dan Solusi yang Diterapkan
1. **Perbedaan Platform & Driver Database:** Sistem Klinik/Middleware berjalan pada PHP 8 + MySQL (XAMPP), sedangkan Sistem Farmasi menggunakan Python 3.14 + PostgreSQL 19. *Solusi:* Penggunaan virtual environment (`venv`), driver `psycopg[binary]` 3.3 + SQLAlchemy 2.1, serta isolasi penuh antar-database dengan kontrak REST JSON standar.
2. **Risiko Race Condition pada Antrean & Stok Obat:** Pemrosesan bersamaan berpotensi memotong stok menjadi negatif atau memproses antrean dua kali. *Solusi:* Penerapan row-level locking `FOR UPDATE SKIP LOCKED` pada PHP CLI Worker dan `SELECT ... FOR UPDATE` dalam satu transaksi atomik di PostgreSQL saat konfirmasi `DISPENSED`.
3. **Kegagalan Layanan Sementara (Network/Service Outage):** Jika Farmasi atau Middleware sedang tidak dapat diakses, pertukaran data langsung akan gagal. *Solusi:* Penerapan database-backed queue (`integration_queue`) pada Middleware dan pola Transactional Outbox (`webhook_outbox`) pada Farmasi dengan retry bertahap dan retry manual.

---

## LAMPIRAN
- **Tautan Repositori GitHub:** *(Isi tautan repositori GitHub kelompok setelah `git push`)*
- **Tautan Video Demo:** *(Isi tautan rekaman demo alur lengkap Klinik → Middleware → Worker → Farmasi → Webhook)*
- **Bukti Kontribusi Commit Anggota:** *(Lampirkan output `git log --stat` atau grafik Contributors GitHub)*
