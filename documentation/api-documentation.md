# Spesifikasi Kontrak REST API — MediBridge EAI

Semua komunikasi lintas sistem menggunakan format **JSON (`Content-Type: application/json`)** dan autentikasi header **`X-API-KEY`**.

---

## 1. Konvensi Header & HTTP Status Code

### Header Standar
| Header | Wajib | Keterangan |
|---|---|---|
| `Content-Type` | Ya | `application/json` |
| `X-API-KEY` | Ya | Secret API Key sesuai sistem tujuan (disimpan di konfigurasi server, tidak di frontend) |
| `X-Request-ID` | Ya (disarankan) | UUID unik per panggilan HTTP untuk tracing log |
| `X-Idempotency-Key` | Ya (pada POST pengiriman resep) | Kunci unik per resep untuk mencegah pemrosesan ganda |

### Standar HTTP Status Code
| Status Code | Arti & Penggunaan |
|---|---|
| `200 OK` | Permintaan berhasil (GET, cek stok, webhook diterima, atau respons idempotent) |
| `201 Created` | Resource resep baru berhasil dibuat di Sistem Klinik atau Sistem Farmasi |
| `202 Accepted` | Resep diterima Middleware dan masuk antrean asinkron (`integration_queue`) |
| `400 Bad Request` | JSON rusak atau field wajib tidak lengkap |
| `401 Unauthorized` | Header `X-API-KEY` kosong atau tidak valid |
| `404 Not Found` | Resource resep / obat tidak ditemukan |
| `409 Conflict` | Konflik transaksi atau duplikasi resource |
| `422 Unprocessable Entity` | Validasi bisnis gagal (misal: kode obat belum dipetakan, qty <= 0, stok tidak mencukupi) |
| `500 Internal Server Error` | Kesalahan internal server |
| `503 Service Unavailable` | Sistem target (Farmasi/Klinik) sedang tidak dapat diakses atau timeout |

---

## 2. Daftar Endpoint REST API

### A. API Sistem Klinik (`http://localhost/medibridge-eai/clinic-system`)
| Method | Endpoint | Auth | Fungsi |
|---|---|---|---|
| `POST` | `/clinic/api/v1/prescriptions` | Session / `X-API-KEY` | Menyimpan resep elektronik baru (atau memicu pengiriman ke Middleware) |
| `GET` | `/clinic/api/v1/prescriptions/{id}` | Session / `X-API-KEY` | Mengambil detail resep beserta item obat |
| `GET` | `/clinic/api/v1/prescriptions/{id}/status` | Session / `X-API-KEY` | Mengambil status terkini & riwayat integrasi resep |
| `POST` | `/clinic/api/v1/prescriptions/{id}/status-callback` | `X-API-KEY` | Endpoint callback internal dari Middleware untuk memperbarui status resep |

### B. API Integration Middleware (`http://localhost/medibridge-eai/integration-middleware`)
| Method | Endpoint | Auth | Fungsi |
|---|---|---|---|
| `POST` | `/integration/api/v1/prescriptions` | `X-API-KEY` | Menerima resep dari Klinik, validasi idempotency, simpan ke `integration_queue` (`202 Accepted`) |
| `POST` | `/integration/api/v1/stock/check` | `X-API-KEY` | **Integrasi Sinkron:** Transformasi kode obat & cek stok real-time ke API Farmasi |
| `POST` | `/integration/api/v1/prescriptions/transform` | `X-API-KEY` | Menguji fungsi `transformPrescriptionData()` dan mengembalikan hasil transformasi / error mapping |
| `GET` | `/integration/api/v1/logs` | `X-API-KEY` / Session Admin | Mengambil riwayat `integration_logs` dengan filter `status`, `endpoint`, `date_from`, `date_to` |
| `POST` | `/integration/api/v1/webhooks/pharmacy-status` | `X-API-KEY` | Menerima webhook perubahan status resep dari Sistem Farmasi & meneruskan ke Klinik |
| `POST` | `/integration/api/v1/queue/{id}/retry` | Session Admin / `X-API-KEY` | Memicu retry manual untuk item antrean berstatus `FAILED` |

### C. API Sistem Farmasi (`http://127.0.0.1:5000`)
| Method | Endpoint | Auth | Fungsi |
|---|---|---|---|
| `POST` | `/api/v1/prescriptions` | `X-API-KEY` | Menerima resep elektronik yang sudah ditransformasi dari Middleware (idempotent via `external_prescription_id`) |
| `GET` | `/api/v1/prescriptions/{id}` | `X-API-KEY` | Mengambil detail dan status resep di Farmasi |
| `GET` | `/api/v1/inventory/check` | `X-API-KEY` | **Integrasi Sinkron:** Cek stok aktual berdasarkan query `codes=FARM-101:10,FARM-205:15` |
| `GET` | `/api/v1/health` | Publik | Health check layanan Flask & koneksi PostgreSQL |

---

## 3. Contoh JSON Request & Response

### 3.1 Integrasi Sinkron — Cek Stok (`POST /integration/api/v1/stock/check`)

**Request (Klinik -> Middleware):**
```json
{
  "request_id": "req-sync-20261216-001",
  "items": [
    { "clinic_drug_code": "KLIN-001", "quantity": 10 },
    { "clinic_drug_code": "KLIN-002", "quantity": 15 }
  ]
}
```

**Response `200 OK` (Middleware -> Klinik):**
```json
{
  "success": true,
  "request_id": "req-sync-20261216-001",
  "available_all": true,
  "items": [
    {
      "clinic_drug_code": "KLIN-001",
      "pharmacy_drug_code": "FARM-101",
      "drug_name": "Paracetamol 500 mg",
      "requested_quantity": 10,
      "available_stock": 250,
      "sufficient": true
    },
    {
      "clinic_drug_code": "KLIN-002",
      "pharmacy_drug_code": "FARM-205",
      "drug_name": "Amoxicillin 500 mg",
      "requested_quantity": 15,
      "available_stock": 180,
      "sufficient": true
    }
  ]
}
```

---

### 3.2 Integrasi Asinkron — Kirim Resep (`POST /integration/api/v1/prescriptions`)

**Request (Klinik -> Middleware):**
```json
{
  "request_id": "req-rx-20261216-0001",
  "idempotency_key": "IDEMP-RX-KLIN-20261216-0001",
  "prescription_id": 12,
  "prescription_number": "RX-KLIN-20261216-0001",
  "prescription_date": "2026-12-16",
  "diagnosis": "ISPA Akut dengan Demam",
  "doctor_notes": "Habiskan antibiotik, istirahat cukup",
  "patient": {
    "medical_record_number": "RM-202612-0001",
    "full_name": "Budi Santoso"
  },
  "doctor": {
    "internal_id_number": "DOK-001",
    "full_name": "dr. Hendra Wijaya"
  },
  "items": [
    {
      "clinic_drug_code": "KLIN-001",
      "drug_name": "Paracetamol 500 mg",
      "dosage": "500 mg",
      "quantity": 10,
      "unit": "Tablet",
      "frequency": "3x1 sehari",
      "usage_rules": "Sesudah makan bila demam",
      "duration": "3 hari"
    },
    {
      "clinic_drug_code": "KLIN-002",
      "drug_name": "Amoxicillin 500 mg",
      "dosage": "500 mg",
      "quantity": 15,
      "unit": "Kapsul",
      "frequency": "3x1 sehari",
      "usage_rules": "Sesudah makan, harus dihabiskan",
      "duration": "5 hari"
    }
  ]
}
```

**Response `202 Accepted` (Middleware -> Klinik):**
```json
{
  "success": true,
  "message": "Resep diterima dan masuk antrean integrasi.",
  "request_id": "req-rx-20261216-0001",
  "transaction_id": "TRX-20261216-9F8A21",
  "idempotency_key": "IDEMP-RX-KLIN-20261216-0001",
  "queue_id": 45,
  "queue_status": "PENDING",
  "duplicate": false
}
```

---

### 3.3 Payload Hasil Transformasi (`POST /api/v1/prescriptions` ke Farmasi)

**Request (Worker Middleware -> Flask Farmasi):**
```json
{
  "external_prescription_id": "KLIN-RX-12",
  "clinic_prescription_number": "RX-KLIN-20261216-0001",
  "transaction_id": "TRX-20261216-9F8A21",
  "patient_name": "Budi Santoso",
  "medical_record_number": "RM-202612-0001",
  "doctor_name": "dr. Hendra Wijaya",
  "prescription_date": "2026-12-16",
  "diagnosis": "ISPA Akut dengan Demam",
  "doctor_notes": "Habiskan antibiotik, istirahat cukup",
  "items": [
    {
      "pharmacy_drug_code": "FARM-101",
      "drug_name": "Paracetamol 500 mg",
      "dosage": "500 mg",
      "quantity": 10,
      "usage_rules": "3x1 sehari - Sesudah makan bila demam (3 hari)"
    },
    {
      "pharmacy_drug_code": "FARM-205",
      "drug_name": "Amoxicillin 500 mg",
      "dosage": "500 mg",
      "quantity": 15,
      "usage_rules": "3x1 sehari - Sesudah makan, harus dihabiskan (5 hari)"
    }
  ]
}
```

**Response `201 Created` (Flask Farmasi -> Worker Middleware):**
```json
{
  "success": true,
  "message": "Resep elektronik berhasil diterima oleh Sistem Farmasi.",
  "data": {
    "pharmacy_prescription_id": 7,
    "external_prescription_id": "KLIN-RX-12",
    "status": "RECEIVED",
    "all_items_in_stock": true
  }
}
```

---

### 3.4 Webhook Pembaruan Status (`POST /integration/api/v1/webhooks/pharmacy-status`)

**Request (Flask Farmasi -> Middleware):**
```json
{
  "event_id": "EVT-PHARM-20261216-0007-DISPENSED",
  "external_prescription_id": "KLIN-RX-12",
  "pharmacy_prescription_id": 7,
  "clinic_prescription_number": "RX-KLIN-20261216-0001",
  "transaction_id": "TRX-20261216-9F8A21",
  "status": "DISPENSED",
  "note": "Obat telah diserahkan kepada pasien Budi Santoso",
  "updated_at": "2026-12-16T21:45:00+07:00"
}
```

**Response `200 OK` (Middleware -> Farmasi):**
```json
{
  "success": true,
  "acknowledged": true,
  "event_id": "EVT-PHARM-20261216-0007-DISPENSED",
  "clinic_notified": true
}
```

---

### 3.5 Contoh Respons Error

**Error Kode Obat Belum Dipetakan (`422 Unprocessable Entity`):**
```json
{
  "success": false,
  "error_code": "UNMAPPED_DRUG_CODE",
  "message": "Transformasi gagal: ditemukan kode obat Klinik yang belum dipetakan.",
  "errors": [
    {
      "clinic_drug_code": "KLIN-999",
      "reason": "Mapping aktif tidak ditemukan di drug_code_mappings"
    }
  ]
}
```

**Error API Key Tidak Valid (`401 Unauthorized`):**
```json
{
  "success": false,
  "error_code": "UNAUTHORIZED",
  "message": "API Key tidak valid atau tidak disertakan pada header X-API-KEY."
}
```
