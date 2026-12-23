# Panduan Instalasi & Konfigurasi Lingkungan — MediBridge EAI

Panduan ini mencakup instalasi **XAMPP (Apache + MySQL + PHP 8.2)**, **Python 3**, dan **PostgreSQL** pada Windows untuk menjalankan ketiga komponen **MediBridge EAI**.

---

## 1. Prasyarat Sistem Klinik & Integration Middleware (XAMPP)

1. Pastikan **XAMPP PHP 8.2** terpasang di `C:\xampp 8.2 new\`.
2. Buka **XAMPP Control Panel**, lalu klik **Start** pada **Apache** dan **MySQL**.
3. Pastikan folder proyek berada di:
   ```text
   C:\xampp 8.2 new\htdocs\medibridge-eai\
   ```
4. Impor database MySQL melalui phpMyAdmin (`http://localhost/phpmyadmin`) atau CLI:
   - `clinic-system/database/clinic_db.sql` → database `clinic_db`
   - `integration-middleware/database/integration_db.sql` → database `integration_db` (tersedia pada Tahap 4)
5. Salin `config/local.example.php` menjadi `config/local.php` pada `clinic-system` dan `integration-middleware`, lalu sesuaikan kredensial DB, URL API, dan `X-API-KEY`.

---

## 2. Instalasi Python 3 (untuk Sistem Farmasi — Flask)

### Opsi A — Menggunakan Installer Resmi (Disarankan)
1. Unduh Python 3.12 (Windows installer 64-bit) dari:
   https://www.python.org/downloads/windows/
2. Jalankan file `.exe` installer.
3. **WAJIB CENTANG** kotak **"Add python.exe to PATH"** di bagian bawah layar pertama.
4. Klik **Install Now** dan tunggu hingga selesai.

### Opsi B — Menggunakan PowerShell (`winget`)
Buka PowerShell (bukan admin atau admin) lalu jalankan:
```powershell
winget install -e --id Python.Python.3.12
```

### Verifikasi Instalasi Python
Tutup lalu buka kembali PowerShell/Terminal baru, jalankan:
```powershell
python --version
pip --version
```
Pastikan muncul versi Python 3.12.x dan pip.

---

## 3. Instalasi PostgreSQL & pgAdmin 4 (untuk Database `pharmacy_db`)

### Opsi A — Menggunakan Installer Resmi EDB (Disarankan, sudah termasuk pgAdmin 4)
1. Unduh PostgreSQL 16 (Windows x86-64) dari:
   https://www.enterprisedb.com/downloads/postgres-postgresql-downloads
2. Jalankan installer:
   - **Installation Directory:** biarkan default (`C:\Program Files\PostgreSQL\16`).
   - **Select Components:** centang **PostgreSQL Server**, **pgAdmin 4**, dan **Command Line Tools**.
   - **Data Directory:** biarkan default.
   - **Password superuser (`postgres`):** masukkan password yang mudah diingat untuk lingkungan lokal (contoh: `postgres` atau `AdminPG123!`) — **catat password ini** untuk file `.env` Flask.
   - **Port:** biarkan default `5432`.
   - **Locale:** Default locale.
3. Klik **Next** hingga selesai (tidak perlu menjalankan Stack Builder).

### Opsi B — Menggunakan PowerShell (`winget`)
```powershell
winget install -e --id PostgreSQL.PostgreSQL.16
```

### Tambahkan `psql` ke PATH Windows (Opsional namun Disarankan)
1. Cari **Edit the system environment variables** di Windows Search → **Environment Variables**.
2. Pada **System variables**, pilih `Path` → **Edit** → **New**.
3. Tambahkan: `C:\Program Files\PostgreSQL\16\bin`
4. Klik **OK** lalu buka PowerShell baru dan uji:
```powershell
psql --version
```

### Membuat Database `pharmacy_db`
- **Via pgAdmin 4:** Buka pgAdmin 4 → masuk ke server lokal (`PostgreSQL 16`) → klik kanan **Databases** → **Create** → **Database...** → beri nama `pharmacy_db` → **Save**.
- **Via PowerShell (`psql`):**
  ```powershell
  psql -U postgres -c "CREATE DATABASE pharmacy_db;"
  ```

---

## 4. Menjalankan Sistem Farmasi (Flask) — Setelah Tahap 3 Selesai

```powershell
cd "C:\xampp 8.2 new\htdocs\medibridge-eai\pharmacy-system"
python -m venv venv
.\venv\Scripts\Activate.ps1
pip install -r requirements.txt
copy .env.example .env
# Edit .env dan isi DATABASE_URL dengan password PostgreSQL Anda
python migrations/init_db.py
python run.py
```
Aplikasi Farmasi akan berjalan di `http://127.0.0.1:5000`.

---

## 5. Menjalankan PHP CLI Worker (Integration Middleware) — Setelah Tahap 4 Selesai

Buka PowerShell terpisah dan jalankan:
```powershell
& "C:\xampp 8.2 new\php\php.exe" "C:\xampp 8.2 new\htdocs\medibridge-eai\integration-middleware\workers\queue_worker.php"
```
Worker akan terus memantau tabel `integration_queue` di `integration_db`, melakukan transformasi kode obat (`KLIN-xxx` → `FARM-xxx`), mengirim ke API Farmasi, dan menjalankan mekanisme retry bertahap jika terjadi gangguan.
