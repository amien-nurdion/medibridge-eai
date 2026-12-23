# Sequence Diagrams — MediBridge EAI

## 1. Sequence Diagram Integrasi Sinkron (Pengecekan Stok & Validasi Kode Obat Real-Time)

Alur request-response langsung saat dokter atau petugas klinik mengecek ketersediaan stok obat sebelum mengirim resep.

```mermaid
sequenceDiagram
    autonumber
    actor Dokter as Dokter / Petugas Klinik
    participant Klinik as Sistem Klinik (PHP + MySQL)
    participant MW as Integration Middleware (PHP + MySQL)
    participant Adapter as Drug Code Adapter (integration_db)
    participant Farmasi as Sistem Farmasi (Flask + PostgreSQL)

    Dokter->>Klinik: Klik "Cek Ketersediaan Stok" pada Resep
    Klinik->>MW: POST /integration/api/v1/stock/check<br/>Header: X-API-KEY, X-Request-ID<br/>Body: { items: [{ clinic_drug_code: "KLIN-001", quantity: 10 }] }

    MW->>MW: Validasi X-API-KEY & Format JSON
    alt API Key Tidak Valid
        MW-->>Klinik: 401 Unauthorized (Catat integration_logs)
    else API Key Valid
        MW->>Adapter: Cari mapping aktif untuk setiap clinic_drug_code
        alt Ada Kode Obat Belum Dipetakan
            Adapter-->>MW: Error: Unmapped drug code (KLIN-xxx)
            MW->>MW: Simpan error ke integration_logs
            MW-->>Klinik: 422 Unprocessable Entity { unmapped_codes: [...] }
        else Semua Kode Terpetakan
            Adapter-->>MW: Mapped codes (KLIN-001 -> FARM-101)
            MW->>Farmasi: GET /api/v1/inventory/check?codes=FARM-101:10<br/>Header: X-API-KEY, X-Request-ID
            Farmasi->>Farmasi: Validasi X-API-KEY & Query stok di PostgreSQL
            alt Farmasi Tidak Dapat Diakses / Timeout
                Farmasi--xMW: Connection Timeout / 503
                MW->>MW: Simpan error ke integration_logs
                MW-->>Klinik: 503 Service Unavailable
            else Respons Stok Diterima
                Farmasi-->>MW: 200 OK { available_all: true, items: [{ pharmacy_drug_code: "FARM-101", stock: 120, sufficient: true }] }
                MW->>MW: Gabungkan kode Klinik + status stok & simpan integration_logs
                MW-->>Klinik: 200 OK { available_all: true, items: [{ clinic_drug_code: "KLIN-001", pharmacy_drug_code: "FARM-101", stock: 120, sufficient: true }] }
                Klinik-->>Dokter: Tampilkan Badge Ketersediaan Stok Real-Time
            end
        end
    end
```

---

## 2. Sequence Diagram Integrasi Asinkron (Pengiriman Resep, Queue Worker & Webhook Status)

Alur pengiriman resep secara loosely coupled menggunakan database-backed queue (`integration_queue`), PHP CLI Worker, dan webhook pembaruan status dua arah.

```mermaid
sequenceDiagram
    autonumber
    actor Dokter as Dokter (Klinik)
    participant Klinik as Sistem Klinik (PHP)
    participant MW as Middleware API (PHP)
    participant QDB as integration_db (Queue & Logs)
    participant Worker as PHP CLI Worker
    participant Farmasi as Sistem Farmasi (Flask + PostgreSQL)
    actor Apoteker as Petugas Farmasi

    Dokter->>Klinik: Validasi Resep & Klik "Kirim Resep ke Farmasi"
    Klinik->>MW: POST /integration/api/v1/prescriptions<br/>Headers: X-API-KEY, X-Request-ID, X-Idempotency-Key
    MW->>MW: Validasi X-API-KEY & Schema JSON
    MW->>QDB: Cek idempotency_requests (idempotency_key)

    alt Request Duplikat
        QDB-->>MW: Sudah pernah diproses (cached response)
        MW->>QDB: Catat duplikat di integration_logs
        MW-->>Klinik: 200/202 Respons Sebelumnya (duplicate: true)
    else Request Baru
        MW->>QDB: INSERT idempotency_requests + integration_queue (status=PENDING)
        MW->>QDB: INSERT integration_logs (QUEUED)
        MW-->>Klinik: 202 Accepted { transaction_id, queue_status: "PENDING" }
        Klinik-->>Dokter: Status Resep = "QUEUED / MENUNGGU PENGIRIMAN"
    end

    loop Polling PHP CLI Worker
        Worker->>QDB: BEGIN; SELECT ... FROM integration_queue<br/>WHERE status='PENDING' AND (next_retry_at IS NULL OR next_retry_at <= NOW())<br/>FOR UPDATE SKIP LOCKED
        Worker->>QDB: UPDATE status='PROCESSING', attempts = attempts + 1; COMMIT
        Worker->>Worker: transformPrescriptionData($prescription)<br/>(KLIN-xxx -> FARM-xxx)

        alt Transformasi Gagal (Kode Obat Tidak Ditemukan)
            Worker->>QDB: UPDATE integration_queue SET status='FAILED', error_message=...
            Worker->>QDB: INSERT integration_logs (TRANSFORM_FAILED)
            Worker->>Klinik: Callback status: INTEGRATION_FAILED
        else Transformasi Berhasil
            Worker->>Farmasi: POST /api/v1/prescriptions<br/>Headers: X-API-KEY, X-Request-ID, X-Idempotency-Key<br/>Body: Transformed JSON (FARM-xxx)

            alt Farmasi 201 Created / 200 Idempotent
                Farmasi->>Farmasi: Validasi & Simpan ke pharmacy_prescriptions (RECEIVED)
                Farmasi-->>Worker: 201 Created { pharmacy_prescription_id, status: "RECEIVED" }
                Worker->>QDB: UPDATE integration_queue SET status='SUCCESS', processed_at=NOW()
                Worker->>QDB: INSERT integration_logs (DELIVERED)
                Worker->>Klinik: Callback status: RECEIVED_BY_PHARMACY
            else Farmasi Timeout / 503 / Error Jaringan
                Farmasi--xWorker: Timeout / Connection Refused
                alt attempts < max_attempts
                    Worker->>QDB: UPDATE status='PENDING', next_retry_at = NOW() + backoff
                    Worker->>QDB: INSERT integration_logs (RETRY_SCHEDULED)
                else attempts >= max_attempts
                    Worker->>QDB: UPDATE status='FAILED', error_message='Max retries exceeded'
                    Worker->>QDB: INSERT integration_logs (DELIVERY_FAILED)
                end
            end
        end
    end

    Note over Apoteker,Farmasi: Pemrosesan Resep di Sistem Farmasi
    Apoteker->>Farmasi: Validasi -> Proses -> Siap -> Konfirmasi Penyerahan (DISPENSED)
    Farmasi->>Farmasi: BEGIN TX; SELECT stock FOR UPDATE; Cek semua item; Kurangi stok; INSERT webhook_outbox; COMMIT

    Farmasi->>MW: POST /integration/api/v1/webhooks/pharmacy-status<br/>Header: X-API-KEY<br/>Body: { external_prescription_id, status: "DISPENSED", updated_at }
    alt Webhook Gagal / Middleware Down
        MW--xFarmasi: Error / Timeout
        Farmasi->>Farmasi: Tandai webhook_outbox untuk retry berkala
    else Webhook Diterima
        MW->>QDB: Validasi API Key, simpan webhook_events & integration_logs
        MW->>Klinik: POST /clinic/api/v1/prescriptions/{id}/status-callback<br/>Header: X-API-KEY
        Klinik->>Klinik: Update prescriptions.status & INSERT prescription_status_histories
        Klinik-->>MW: 200 OK
        MW-->>Farmasi: 200 OK { acknowledged: true }
    end
```
