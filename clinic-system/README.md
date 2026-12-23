# MediBridge — Sistem Klinik (Source System)

Aplikasi Sistem Pendaftaran Klinik dan Resep Elektronik berbasis **PHP 8 Native + MySQL 8+ (PDO) + Bootstrap 5**.

## Fitur Utama
- Autentikasi berbasis role (`ADMIN_KLINIK`, `PETUGAS_PENDAFTARAN`, `DOKTER`) dengan `password_hash()` & `password_verify()`.
- Proteksi CSRF pada seluruh form dan prepared statements PDO pada seluruh query.
- Master Data: Pasien (No. RM otomatis unik), Dokter, Poliklinik, Jadwal Praktik.
- Pelayanan: Pendaftaran antrean otomatis, Pemeriksaan medis, Resep Elektronik (kode internal `KLIN-xxx`).
- Integrasi EAI via REST API + cURL PHP ke Integration Middleware (Cek Stok Sinkron & Kirim Resep Asinkron).
- Callback endpoint untuk pembaruan status real-time dari Sistem Farmasi via Middleware.

## Akses Lokal (XAMPP)
1. Impor `database/clinic_db.sql` ke MySQL XAMPP.
2. Pastikan `config/local.php` sesuai kredensial MySQL dan API Key Middleware.
3. Buka `http://localhost/medibridge-eai/clinic-system/`.

## Akun Demo (Data Dummy)
- Admin Klinik: `admin` / `Admin123!`
- Petugas Pendaftaran: `petugas1` / `Petugas123!`
- Dokter: `dokter1` / `Dokter123!`
