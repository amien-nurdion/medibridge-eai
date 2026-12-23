# Desain Tiga Database & ERD — MediBridge EAI

Sesuai prinsip **Enterprise Application Integration (EAI) — Loosely Coupled**, masing-masing komponen memiliki database terpisah. **Tidak ada Foreign Key lintas database dan tidak ada direct cross-database access.** Relasi antar-sistem hanya dihubungkan melalui `external_prescription_id`, `prescription_number`, `request_id`, dan `transaction_id` via REST API & Webhook.

---

## 1. Database Sistem A: `clinic_db` (MySQL 8+)

Diakses **eksklusif** oleh aplikasi Sistem Klinik (`clinic-system`) via PDO.

### Daftar Tabel & Spesifikasi
| No | Nama Tabel | Kolom Utama & Constraint |
|---|---|---|
| 1 | `users` | `id` (PK), `username` (UNIQUE), `full_name`, `email` (UNIQUE), `password_hash`, `role` (`ADMIN_KLINIK`, `PETUGAS_PENDAFTARAN`, `DOKTER`), `is_active`, `created_at`, `updated_at` |
| 2 | `polyclinics` | `id` (PK), `code` (UNIQUE), `name`, `description`, `is_active`, `created_at`, `updated_at` |
| 3 | `doctors` | `id` (PK), `user_id` (FK->users, NULLABLE, UNIQUE), `polyclinic_id` (FK->polyclinics), `internal_id_number` (UNIQUE), `full_name`, `specialization`, `phone`, `is_active`, `created_at`, `updated_at` |
| 4 | `doctor_schedules` | `id` (PK), `doctor_id` (FK->doctors), `polyclinic_id` (FK->polyclinics), `day_of_week` (ENUM Mon–Sun), `start_time`, `end_time`, `quota`, `is_active`, `created_at`, `updated_at` |
| 5 | `patients` | `id` (PK), `medical_record_number` (UNIQUE, auto `RM-YYYYMM-XXXX`), `full_name`, `gender` (`L`,`P`), `birth_date`, `address`, `phone`, `created_at`, `updated_at` |
| 6 | `registrations` | `id` (PK), `registration_number` (UNIQUE), `queue_number`, `patient_id` (FK->patients), `polyclinic_id` (FK->polyclinics), `doctor_id` (FK->doctors), `visit_date` (INDEX), `status` (`WAITING`,`IN_PROGRESS`,`COMPLETED`,`CANCELLED`), `notes`, `created_by` (FK->users), `created_at`, `updated_at` |
| 7 | `examinations` | `id` (PK), `registration_id` (FK->registrations, UNIQUE), `patient_id` (FK->patients), `doctor_id` (FK->doctors), `chief_complaint`, `physical_exam`, `diagnosis`, `clinical_notes`, `examined_at`, `created_at`, `updated_at` |
| 8 | `clinic_drugs` | `id` (PK), `clinic_drug_code` (UNIQUE, e.g. `KLIN-001`), `drug_name`, `default_dosage`, `unit`, `description`, `is_active`, `created_at`, `updated_at` |
| 9 | `prescriptions` | `id` (PK), `prescription_number` (UNIQUE, e.g. `RX-KLIN-20261216-0001`), `examination_id` (FK->examinations), `patient_id` (FK->patients), `doctor_id` (FK->doctors), `prescription_date`, `diagnosis`, `doctor_notes`, `status` (`DRAFT`,`VALIDATED`,`QUEUED`,`SENT`,`RECEIVED`,`VALIDATED_PHARMACY`,`PROCESSING`,`READY`,`DISPENSED`,`REJECTED`,`FAILED`), `integration_transaction_id` (INDEX), `idempotency_key` (UNIQUE), `pharmacy_prescription_id` (NULLABLE), `last_integration_error` (TEXT), `sent_at`, `created_at`, `updated_at` |
| 10 | `prescription_items` | `id` (PK), `prescription_id` (FK->prescriptions ON DELETE CASCADE), `clinic_drug_id` (FK->clinic_drugs, NULLABLE), `clinic_drug_code` (INDEX), `drug_name`, `dosage`, `quantity` (INT > 0), `unit`, `frequency`, `usage_rules`, `duration`, `created_at`, `updated_at` |
| 11 | `prescription_status_histories` | `id` (PK), `prescription_id` (FK->prescriptions ON DELETE CASCADE), `status`, `source` (`CLINIC`,`MIDDLEWARE`,`PHARMACY`), `note`, `external_event_id`, `changed_by` (NULLABLE), `created_at` |

### ERD `clinic_db`

```mermaid
erDiagram
    users ||--o| doctors : "akun dokter"
    polyclinics ||--o{ doctors : "memiliki"
    doctors ||--o{ doctor_schedules : "jadwal praktik"
    polyclinics ||--o{ doctor_schedules : "lokasi poli"
    patients ||--o{ registrations : "mendaftar"
    polyclinics ||--o{ registrations : "tujuan poli"
    doctors ||--o{ registrations : "ditangani"
    registrations ||--o| examinations : "menghasilkan"
    patients ||--o{ examinations : "riwayat periksa"
    doctors ||--o{ examinations : "memeriksa"
    examinations ||--o{ prescriptions : "menerbitkan"
    patients ||--o{ prescriptions : "pemilik resep"
    doctors ||--o{ prescriptions : "penulis resep"
    prescriptions ||--|{ prescription_items : "berisi item"
    clinic_drugs ||--o{ prescription_items : "referensi obat"
    prescriptions ||--o{ prescription_status_histories : "riwayat status"

    users {
        int id PK
        varchar username UK
        varchar role
        varchar password_hash
    }
    patients {
        int id PK
        varchar medical_record_number UK
        varchar full_name
        enum gender
        date birth_date
    }
    doctors {
        int id PK
        int polyclinic_id FK
        varchar internal_id_number UK
        varchar full_name
        varchar specialization
    }
    polyclinics {
        int id PK
        varchar code UK
        varchar name
    }
    doctor_schedules {
        int id PK
        int doctor_id FK
        varchar day_of_week
        time start_time
        time end_time
    }
    registrations {
        int id PK
        varchar registration_number UK
        varchar queue_number
        int patient_id FK
        int doctor_id FK
        varchar status
    }
    examinations {
        int id PK
        int registration_id FK
        text chief_complaint
        text diagnosis
    }
    clinic_drugs {
        int id PK
        varchar clinic_drug_code UK
        varchar drug_name
        varchar unit
    }
    prescriptions {
        int id PK
        varchar prescription_number UK
        int examination_id FK
        varchar status
        varchar idempotency_key UK
        varchar integration_transaction_id
    }
    prescription_items {
        int id PK
        int prescription_id FK
        varchar clinic_drug_code
        varchar drug_name
        int quantity
        varchar usage_rules
    }
    prescription_status_histories {
        int id PK
        int prescription_id FK
        varchar status
        varchar source
        datetime created_at
    }
```

---

## 2. Database Middleware: `integration_db` (MySQL 8+)

Diakses **eksklusif** oleh aplikasi Integration Middleware & PHP CLI Worker via PDO.

### Daftar Tabel & Spesifikasi
| No | Nama Tabel | Kolom Utama & Constraint |
|---|---|---|
| 1 | `middleware_users` | `id` (PK), `username` (UNIQUE), `full_name`, `password_hash`, `role` (`INTEGRATION_ADMIN`, `MONITOR_VIEWER`), `is_active`, `created_at`, `updated_at` |
| 2 | `drug_code_mappings` | `id` (PK), `source_drug_code` (UNIQUE, e.g. `KLIN-001`), `source_drug_name`, `target_drug_code` (INDEX, e.g. `FARM-101`), `target_drug_name`, `is_active` (TINYINT DEFAULT 1), `created_at`, `updated_at` |
| 3 | `integration_queue` | `id` (PK), `request_id` (UNIQUE), `transaction_id` (UNIQUE), `idempotency_key` (UNIQUE), `source_prescription_id`, `prescription_number`, `payload` (LONGTEXT JSON), `transformed_payload` (LONGTEXT JSON NULL), `status` (`PENDING`,`PROCESSING`,`SUCCESS`,`FAILED`), `attempts` (INT DEFAULT 0), `max_attempts` (INT DEFAULT 5), `next_retry_at` (DATETIME NULL, INDEX), `locked_at` (DATETIME NULL), `locked_by` (VARCHAR NULL), `error_message` (TEXT NULL), `created_at`, `processed_at` |
| 4 | `integration_logs` | `id` (PK), `request_id` (INDEX), `transaction_id` (INDEX), `source_system`, `target_system`, `endpoint` (INDEX), `http_method`, `request_payload` (LONGTEXT — disanitasi tanpa secret), `response_payload` (LONGTEXT), `http_status_code`, `status` (`SUCCESS`,`FAILED`,`DUPLICATE`,`RETRYING`,`UNMAPPED`,`UNAUTHORIZED`), `error_message` (TEXT), `duration_ms` (INT), `created_at` (INDEX) |
| 5 | `idempotency_requests` | `id` (PK), `idempotency_key` (UNIQUE), `request_id` (INDEX), `transaction_id`, `endpoint`, `request_hash`, `response_status_code`, `response_body` (LONGTEXT), `duplicate_hits` (INT DEFAULT 0), `created_at`, `updated_at` |
| 6 | `integration_settings` | `id` (PK), `setting_key` (UNIQUE), `setting_value` (TEXT), `description`, `is_sensitive` (TINYINT DEFAULT 0), `updated_at` |
| 7 | `webhook_events` | `id` (PK), `event_id` (UNIQUE), `source_system`, `external_prescription_id` (INDEX), `transaction_id`, `event_status`, `payload` (LONGTEXT), `forward_status` (`PENDING`,`FORWARDED`,`FAILED`), `forward_attempts`, `last_error`, `received_at`, `forwarded_at` |

### ERD `integration_db`

```mermaid
erDiagram
    idempotency_requests ||--o| integration_queue : "idempotency_key (logis)"
    integration_queue ||--o{ integration_logs : "transaction_id (logis)"
    webhook_events ||--o{ integration_logs : "transaction_id (logis)"

    middleware_users {
        int id PK
        varchar username UK
        varchar role
        varchar password_hash
    }
    drug_code_mappings {
        int id PK
        varchar source_drug_code UK
        varchar source_drug_name
        varchar target_drug_code
        varchar target_drug_name
        tinyint is_active
    }
    integration_queue {
        int id PK
        varchar request_id UK
        varchar transaction_id UK
        varchar idempotency_key UK
        longtext payload
        varchar status
        int attempts
        int max_attempts
        datetime next_retry_at
    }
    integration_logs {
        bigint id PK
        varchar request_id
        varchar transaction_id
        varchar source_system
        varchar target_system
        varchar endpoint
        int http_status_code
        varchar status
        datetime created_at
    }
    idempotency_requests {
        int id PK
        varchar idempotency_key UK
        varchar request_id
        varchar transaction_id
        int response_status_code
        int duplicate_hits
    }
    integration_settings {
        int id PK
        varchar setting_key UK
        text setting_value
        tinyint is_sensitive
    }
    webhook_events {
        int id PK
        varchar event_id UK
        varchar external_prescription_id
        varchar event_status
        varchar forward_status
        datetime received_at
    }
```

---

## 3. Database Sistem B: `pharmacy_db` (PostgreSQL)

Diakses **eksklusif** oleh aplikasi Sistem Farmasi (`pharmacy-system` Python Flask) via SQLAlchemy + `psycopg`.

### Daftar Tabel & Spesifikasi
| No | Nama Tabel | Kolom Utama & Constraint |
|---|---|---|
| 1 | `users` | `id` (SERIAL PK), `username` (UNIQUE), `full_name`, `email` (UNIQUE), `password_hash`, `role` (`ADMIN_FARMASI`, `PETUGAS_FARMASI`), `is_active`, `created_at`, `updated_at` |
| 2 | `drug_categories` | `id` (SERIAL PK), `code` (UNIQUE), `name` (UNIQUE), `description`, `created_at`, `updated_at` |
| 3 | `drug_units` | `id` (SERIAL PK), `code` (UNIQUE), `name` (UNIQUE), `description`, `created_at`, `updated_at` |
| 4 | `pharmacy_drugs` | `id` (SERIAL PK), `pharmacy_drug_code` (UNIQUE, e.g. `FARM-101`), `drug_name`, `category_id` (FK->drug_categories), `unit_id` (FK->drug_units), `price` (NUMERIC(12,2)), `stock` (INT CHECK >= 0), `min_stock` (INT DEFAULT 10), `expiry_date` (DATE), `is_active`, `created_at`, `updated_at` |
| 5 | `inventory_batches` | `id` (SERIAL PK), `drug_id` (FK->pharmacy_drugs), `batch_number` (UNIQUE per drug), `quantity` (INT CHECK >= 0), `expiry_date` (DATE), `received_date` (DATE), `supplier`, `created_at` |
| 6 | `inventory_transactions` | `id` (SERIAL PK), `drug_id` (FK->pharmacy_drugs), `batch_id` (FK->inventory_batches, NULLABLE), `transaction_type` (`IN`,`OUT`,`ADJUSTMENT`,`DISPENSE`), `quantity_change` (INT), `stock_before` (INT), `stock_after` (INT), `reference_type` (`PRESCRIPTION`,`PURCHASE`,`MANUAL`), `reference_id` (VARCHAR), `notes`, `performed_by` (FK->users, NULLABLE), `created_at` |
| 7 | `pharmacy_prescriptions` | `id` (SERIAL PK), `external_prescription_id` (UNIQUE — kunci idempotency Farmasi), `clinic_prescription_number` (INDEX), `transaction_id` (INDEX), `patient_name`, `medical_record_number`, `doctor_name`, `prescription_date`, `diagnosis`, `doctor_notes`, `status` (`RECEIVED`,`VALIDATED`,`REJECTED`,`PROCESSING`,`READY`,`DISPENSED`), `rejection_reason` (TEXT NULL), `processed_by` (FK->users, NULLABLE), `dispensed_at` (TIMESTAMP NULL), `created_at`, `updated_at` |
| 8 | `pharmacy_prescription_items` | `id` (SERIAL PK), `pharmacy_prescription_id` (FK->pharmacy_prescriptions ON DELETE CASCADE), `drug_id` (FK->pharmacy_drugs), `pharmacy_drug_code` (INDEX), `drug_name`, `dosage`, `quantity` (INT CHECK > 0), `usage_rules`, `stock_sufficient` (BOOLEAN), `created_at` |
| 9 | `pharmacy_status_histories` | `id` (SERIAL PK), `pharmacy_prescription_id` (FK->pharmacy_prescriptions ON DELETE CASCADE), `status`, `notes`, `changed_by` (FK->users, NULLABLE), `created_at` |
| 10 | `webhook_outbox` | `id` (SERIAL PK), `event_id` (UNIQUE), `pharmacy_prescription_id` (FK->pharmacy_prescriptions), `external_prescription_id`, `transaction_id`, `target_url`, `payload` (JSONB), `status` (`PENDING`,`SENT`,`FAILED`), `attempts` (INT DEFAULT 0), `max_attempts` (INT DEFAULT 5), `next_retry_at` (TIMESTAMP NULL), `last_http_status`, `last_error` (TEXT), `created_at`, `sent_at` |

### ERD `pharmacy_db`

```mermaid
erDiagram
    drug_categories ||--o{ pharmacy_drugs : "kategori"
    drug_units ||--o{ pharmacy_drugs : "satuan"
    pharmacy_drugs ||--o{ inventory_batches : "batch stok"
    pharmacy_drugs ||--o{ inventory_transactions : "mutasi stok"
    inventory_batches ||--o{ inventory_transactions : "mutasi batch"
    users ||--o{ inventory_transactions : "dilakukan oleh"
    users ||--o{ pharmacy_prescriptions : "diproses oleh"
    pharmacy_prescriptions ||--|{ pharmacy_prescription_items : "item obat"
    pharmacy_drugs ||--o{ pharmacy_prescription_items : "referensi obat"
    pharmacy_prescriptions ||--o{ pharmacy_status_histories : "riwayat status"
    pharmacy_prescriptions ||--o{ webhook_outbox : "event webhook"

    users {
        serial id PK
        varchar username UK
        varchar role
    }
    drug_categories {
        serial id PK
        varchar code UK
        varchar name UK
    }
    drug_units {
        serial id PK
        varchar code UK
        varchar name UK
    }
    pharmacy_drugs {
        serial id PK
        varchar pharmacy_drug_code UK
        varchar drug_name
        int category_id FK
        int unit_id FK
        numeric price
        int stock
        int min_stock
        date expiry_date
    }
    inventory_batches {
        serial id PK
        int drug_id FK
        varchar batch_number
        int quantity
        date expiry_date
    }
    inventory_transactions {
        serial id PK
        int drug_id FK
        varchar transaction_type
        int quantity_change
        int stock_before
        int stock_after
    }
    pharmacy_prescriptions {
        serial id PK
        varchar external_prescription_id UK
        varchar clinic_prescription_number
        varchar transaction_id
        varchar patient_name
        varchar status
    }
    pharmacy_prescription_items {
        serial id PK
        int pharmacy_prescription_id FK
        int drug_id FK
        varchar pharmacy_drug_code
        int quantity
    }
    pharmacy_status_histories {
        serial id PK
        int pharmacy_prescription_id FK
        varchar status
        timestamp created_at
    }
    webhook_outbox {
        serial id PK
        varchar event_id UK
        int pharmacy_prescription_id FK
        varchar status
        int attempts
    }
```
