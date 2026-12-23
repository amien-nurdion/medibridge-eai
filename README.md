# MediBridge — Integrated Clinic & Pharmacy System (EAI)

Implementasi **Enterprise Application Integration (EAI)** studi kasus pertukaran data resep elektronik dari Sistem Pendaftaran Klinik menuju Sistem Inventaris Farmasi beserta **transformasi kode obat antar-sistem** (`KLIN-xxx` → `FARM-xxx`), dibangun dengan teknologi heterogen secara *loosely coupled*.

Proyek Mata Kuliah **Enterprise Application Integration (EAI)** — Program Studi Sistem Informasi, **STIMIK Tunas Bangsa Banjarnegara** (TA 2026/2027).

---

## Arsitektur & Teknologi Wajib

| Komponen | Peran EAI | Stack Teknologi | Database (Terisolasi) | URL Lokal |
|---|---|---|---|---|
| **`clinic-system/`** | Source System | PHP 8 Native, PDO, cURL, Bootstrap 5 (Biru Medis) | MySQL (`clinic_db` — 11 tabel) | `http://localhost/medibridge-eai/clinic-system/` |
| **`integration-middleware/`** | EAI Hub / Adapter / Queue | PHP 8 Native, PDO, cURL, PHP CLI Worker, Bootstrap 5 (Navy/Ungu) | MySQL (`integration_db` — 7 tabel) | `http://localhost/medibridge-eai/integration-middleware/` |
| **`pharmacy-system/`** | Target System | Python 3 Flask, SQLAlchemy, psycopg, Bootstrap 5 (Hijau Medis) | PostgreSQL (`pharmacy_db` — 10 tabel) | `http://127.0.0.1:5000/` |

> **Prinsip Ketat EAI:** Tidak ada akses lintas database (*zero direct cross-DB access*). Seluruh komunikasi menggunakan REST API JSON + Webhook dengan autentikasi `X-API-KEY`.

---

## Fitur Utama EAI
- **Adapter / Data Transformation (`transformPrescriptionData()`):** Memetakan kode obat Klinik (`KLIN-001` → `FARM-101`, dst.) secara eksplisit dari `drug_code_mappings` dan menolak kode obat yang belum dipetakan (`KLIN-999` → HTTP `422`).
- **Integrasi Sinkron:** Pengecekan ketersediaan stok obat real-time (`Klinik → Middleware → Farmasi PostgreSQL`).
- **Integrasi Asinkron:** Database-backed queue (`integration_queue`) + **PHP CLI Worker** dengan row locking (`FOR UPDATE SKIP LOCKED`), retry bertahap (*exponential backoff*), batas percobaan, dan retry manual admin.
- **Webhook Status Dua Arah:** Setiap perubahan status di Farmasi (`RECEIVED` → `VALIDATED` → `PROCESSING` → `READY` → `DISPENSED` / `REJECTED`) dicatat pada `webhook_outbox` (dengan retry) dan dikirim balik ke Middleware → Klinik.
- **Transaksi Stok Atomik:** Pengurangan stok hanya terjadi saat `DISPENSED` dalam satu transaksi PostgreSQL (`SELECT ... FOR UPDATE`) setelah seluruh item diverifikasi mencukupi (tanpa pengurangan parsial).
- **Idempotency & Keamanan:** Header `X-API-KEY` (disimpan server-side, tidak ditampilkan di UI maupun log), `X-Idempotency-Key` di Middleware, `external_prescription_id UNIQUE` di Farmasi, CSRF protection, dan `integration_logs` teraudit.

---

## Cara Menjalankan Cepat (Windows / XAMPP + PostgreSQL)

1. Pastikan **Apache & MySQL** di XAMPP Control Panel aktif dan service **PostgreSQL** berjalan.
2. Impor database (jika belum):
   - MySQL: `clinic-system/database/clinic_db.sql` & `integration-middleware/database/integration_db.sql`
   - PostgreSQL: jalankan `pharmacy-system\venv\Scripts\python.exe pharmacy-system\migrations\init_db.py`
3. Jalankan Flask Farmasi + PHP CLI Worker dengan satu perintah:
   ```powershell
   powershell -ExecutionPolicy Bypass -File "C:\xampp 8.2 new\htdocs\medibridge-eai\start-medibridge.ps1"
   ```
   Atau secara terpisah di dua terminal:
   ```powershell
   # Terminal 1 — Sistem Farmasi (Flask :5000)
   cd "C:\xampp 8.2 new\htdocs\medibridge-eai\pharmacy-system"
   .\venv\Scripts\python.exe run.py

   # Terminal 2 — PHP CLI Queue Worker
   & "C:\xampp 8.2 new\php\php.exe" "C:\xampp 8.2 new\htdocs\medibridge-eai\integration-middleware\workers\queue_worker.php"
   ```

---

## Akun Demo (Data Dummy)

| Aplikasi | Username | Password | Role |
|---|---|---|---|
| **Sistem Klinik** | `admin` | `Admin123!` | Admin Klinik |
| **Sistem Klinik** | `petugas1` | `Petugas123!` | Petugas Pendaftaran |
| **Sistem Klinik** | `dokter1` | `Dokter123!` | Dokter |
| **Middleware** | `admin_eai` | `AdminEai123!` | Integration Admin |
| **Middleware** | `monitor1` | `Monitor123!` | Monitor Viewer |
| **Sistem Farmasi** | `admin_farmasi` | `AdminFarm123!` | Admin Farmasi |
| **Sistem Farmasi** | `apoteker1` | `Apoteker123!` | Petugas Farmasi |

---

## Dokumentasi Lengkap
- [Arsitektur & Diagram Alur](documentation/architecture.md)
- [Sequence Diagram Sinkron & Asinkron](documentation/sequence-diagram.md)
- [Desain Tiga Database & ERD](documentation/database-design.md)
- [Spesifikasi Mapping Kode Obat & Adapter](documentation/data-mapping.md)
- [Dokumentasi Kontrak REST API](documentation/api-documentation.md)
- [Hasil Pengujian 20 Skenario (20/20 PASS)](documentation/testing.md)
- [Panduan Instalasi Lengkap](documentation/installation-guide.md)
- [Bahan Laporan Akhir EAI (BAB I–V)](documentation/laporan-akhir-eai.md)
