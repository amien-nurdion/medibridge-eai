# Rencana Implementasi & Hasil Pengujian — MediBridge EAI

**Tanggal Eksekusi Pengujian End-to-End:** 16 Desember 2026  
**Lingkungan Uji:** Apache/PHP 8.2.12 + MySQL 8 (XAMPP), Python 3.14.11 + Flask 3.1.3 + SQLAlchemy 2.1 + psycopg 3.3 + PostgreSQL 19.0  
**Hasil Ringkas:** **20 / 20 Skenario PASS (100%)**

---

## Matriks Hasil Pengujian (TC-01 s.d. TC-20)

Seluruh pengujian menggunakan **data dummy** (bukan data pasien asli).

| ID | Skenario Pengujian | Data Masukan | Hasil yang Diharapkan | Hasil Aktual (Teruji) | Status |
|---|---|---|---|---|---|
| TC-01 | Login Sistem Klinik | `username: dokter1`, password valid + CSRF token | Login berhasil, masuk Dashboard Klinik | Redirect ke Dashboard Klinik (`HTTP 200`), sesi `DOKTER` aktif | **PASS** |
| TC-02 | Login Sistem Farmasi | `username: apoteker1`, password valid + CSRF token | Login berhasil, masuk Dashboard Farmasi | Redirect ke Dashboard Farmasi (`HTTP 200`), sesi `PETUGAS_FARMASI` aktif | **PASS** |
| TC-03 | Pembuatan resep elektronik | `POST /clinic/api/v1/prescriptions`, item `KLIN-003` (5), `KLIN-004` (6) | Resep tersimpan & tervalidasi di `clinic_db` | `HTTP 201 Created`, `prescription_id=2` tersimpan dengan `idempotency_key` unik | **PASS** |
| TC-04 | Pengiriman resep melalui REST API | `POST /integration/api/v1/prescriptions` dengan `X-API-KEY` & `X-Idempotency-Key` | Klinik berhasil mengirim payload JSON ke Middleware | Permintaan terkirim dan divalidasi Middleware (`HTTP 202`) | **PASS** |
| TC-05 | Penerimaan resep oleh Middleware | Payload JSON valid resep `RX-KLIN-...` | Middleware merespons `202 Accepted` & simpan antrean `PENDING` | `HTTP 202 Accepted`, `transaction_id` terbuat, baris masuk `integration_queue` status `PENDING` | **PASS** |
| TC-06 | Transformasi kode obat berhasil | Item `KLIN-001` & `KLIN-002` pada `transformPrescriptionData()` | Menghasilkan `FARM-101` & `FARM-205` sesuai kontrak Farmasi | `transformed_payload` berisi `FARM-101` (Paracetamol 500 mg) & `FARM-205` (Amoxicillin 500 mg) | **PASS** |
| TC-07 | Kode obat tidak ditemukan | Item `KLIN-999` (sengaja belum dipetakan) | Ditolak `422`, tidak diteruskan ke Farmasi, tercatat `UNMAPPED` | `HTTP 422 UNMAPPED_DRUG_CODE`, `unmapped_codes: ["KLIN-999"]`, log `UNMAPPED` tercatat | **PASS** |
| TC-08 | Penerimaan resep di Farmasi | Payload hasil transformasi dikirim PHP CLI Worker | Farmasi merespons `201 Created` & simpan resep (`RECEIVED`) di PostgreSQL | `GET /api/v1/prescriptions/1` mengembalikan `external_prescription_id: KLIN-RX-1`, `status: RECEIVED` | **PASS** |
| TC-09 | Pemeriksaan stok tersedia (Sinkron) | `POST /integration/api/v1/stock/check` (`KLIN-001:10`, `KLIN-002:15`) | Respons `200 OK`, `available_all: true`, kode terpetakan ke `FARM-101` & `FARM-205` | `HTTP 200 OK`, `available_all: true`, `sufficient: true` untuk semua item | **PASS** |
| TC-10 | Pemeriksaan stok tidak mencukupi | `POST /integration/api/v1/stock/check` (`KLIN-009:500` vs stok `FARM-901`=5) | `available_all: false`, `sufficient: false`; penyerahan tanpa potong parsial | `HTTP 200 OK`, `available_all: false`, `available_stock: 5`, `sufficient: false`; uji unit `DISPENSED` membuktikan 0 pengurangan parsial | **PASS** |
| TC-11 | Pengiriman status melalui webhook | Apoteker ubah status `RECEIVED` → `VALIDATED` → `PROCESSING` → `READY` | Farmasi kirim webhook → Middleware forward → Klinik status `READY` | `GET /clinic/api/v1/prescriptions/1/status` menampilkan `status: READY` & riwayat lengkap | **PASS** |
| TC-12 | API Key tidak valid | Request dengan `X-API-KEY: KEY-SALAH-123` ke Middleware & Farmasi | Mengembalikan `401 Unauthorized` & catat log `UNAUTHORIZED` | Middleware `HTTP 401` + Farmasi `HTTP 401`; tercatat `UNAUTHORIZED` di `integration_logs` | **PASS** |
| TC-13 | Pengiriman request duplikat | Kirim ulang `POST /integration/api/v1/prescriptions` dengan `X-Idempotency-Key` sama | Mengembalikan hasil transaksi sebelumnya (`duplicate: true`) tanpa antrean baru | `HTTP 200 OK`, `duplicate: true`, `transaction_id` identik, log `DUPLICATE` tercatat | **PASS** |
| TC-14 | Idempotency mencegah transaksi ganda | Kirim ulang payload `external_prescription_id: KLIN-RX-1` ke API Farmasi | Farmasi mencegah pembuatan baris kedua (`duplicate: true`) | `HTTP 200 OK`, `duplicate: true`, jumlah baris resep di PostgreSQL tetap 1 | **PASS** |
| TC-15 | Farmasi tidak dapat diakses | Hentikan server Flask, jalankan `queue_worker.php --once` pada antrean #1 | Worker tangkap error koneksi, `attempts=1`, set `next_retry_at`, log `RETRYING` | `HTTP 503` (*Couldn't connect to server*), `status=PENDING`, `attempts=1`, `next_retry_at` terjadwal, log `RETRYING` | **PASS** |
| TC-16 | Retry antrean berhasil | Nyalakan Flask, panggil `POST /integration/api/v1/queue/1/retry`, jalankan Worker | Antrean diproses ulang hingga `SUCCESS` dan resep masuk Farmasi | Job #1 berubah `status=SUCCESS`, resep diterima PostgreSQL Farmasi | **PASS** |
| TC-17 | Worker memproses antrean pending | Jalankan `php workers/queue_worker.php --once` via PHP CLI XAMPP | Worker mengunci baris `PENDING` (`FOR UPDATE SKIP LOCKED`) dan memprosesnya | Output CLI Worker melaporkan job diproses dan status berubah `SUCCESS` | **PASS** |
| TC-18 | Pengurangan stok setelah konfirmasi penyerahan | Apoteker konfirmasi `DISPENSED` pada resep #1 (`FARM-101`: 10, `FARM-205`: 15) | Stok tidak berubah sebelum `DISPENSED`; berkurang atomik saat `DISPENSED` + webhook ke Klinik | `FARM-101`: 250 → 240, `FARM-205`: 180 → 165, `inventory_transactions` tercatat, status Klinik menjadi `DISPENSED` | **PASS** |
| TC-19 | Pengiriman webhook gagal dan dicoba ulang | Simulasikan target webhook unreachable → gagal → pulihkan URL → retry outbox | Event tersimpan di `webhook_outbox`, lalu berubah `SENT` saat retry | Percobaan 1 gagal (`PENDING`, `attempts=1`), setelah retry berubah `SENT` (`attempts=2`) | **PASS** |
| TC-20 | Integration logs menyimpan riwayat transaksi | `GET /integration/api/v1/logs` setelah seluruh skenario | Seluruh jenis event tercatat tanpa membocorkan API Key/password | 20 entri tercatat (`QUEUED`, `TRANSFORM_SUCCESS`, `RETRYING`, `SUCCESS`, `DUPLICATE`, `UNMAPPED`, `UNAUTHORIZED`, `WEBHOOK_SUCCESS`), 0 kebocoran secret | **PASS** |
