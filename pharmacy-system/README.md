# MediBridge — Sistem Farmasi (Target System)

Aplikasi Inventaris Obat & Pelayanan Resep Elektronik berbasis **Python Flask + PostgreSQL (`pharmacy_db`) + SQLAlchemy + psycopg + Bootstrap 5**.

## Fitur Utama
- Autentikasi & RBAC (`ADMIN_FARMASI`, `PETUGAS_FARMASI`) dengan hashing password Werkzeug dan proteksi CSRF.
- Master Data: Obat Farmasi (`FARM-xxx`), Kategori Obat, Satuan Obat, Batch & Kedaluwarsa.
- Manajemen Inventaris aman menggunakan transaksi PostgreSQL & row-level locking (`SELECT ... FOR UPDATE`) untuk mencegah stok negatif.
- REST API Penerimaan Resep (`POST /api/v1/prescriptions`) dengan idempotency (`external_prescription_id` UNIQUE) dan cek stok sinkron (`GET /api/v1/inventory/check`).
- Alur pemrosesan resep (`RECEIVED` → `VALIDATED` → `PROCESSING` → `READY` → `DISPENSED` / `REJECTED`). Stok hanya dikurangi secara atomik saat `DISPENSED` apabila seluruh item tersedia (tanpa pengurangan parsial).
- Webhook Outbox (`webhook_outbox`) dengan `X-API-KEY` dan retry bertahap ke Integration Middleware.

## Menjalankan Lokal
```powershell
cd "C:\xampp 8.2 new\htdocs\medibridge-eai\pharmacy-system"
.\venv\Scripts\python.exe migrations\init_db.py
.\venv\Scripts\python.exe run.py
```
Akses UI: `http://127.0.0.1:5000`
- Admin Farmasi: `admin_farmasi` / `AdminFarm123!`
- Petugas Farmasi: `apoteker1` / `Apoteker123!`
