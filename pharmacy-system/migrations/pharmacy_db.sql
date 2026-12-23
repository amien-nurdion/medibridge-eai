-- =====================================================================
-- MediBridge EAI — Database Sistem B: Sistem Farmasi (PostgreSQL)
-- Database: pharmacy_db
-- Prinsip EAI: Terisolasi, hanya diakses oleh aplikasi pharmacy-system.
-- =====================================================================

DROP TABLE IF EXISTS webhook_outbox CASCADE;
DROP TABLE IF EXISTS pharmacy_status_histories CASCADE;
DROP TABLE IF EXISTS pharmacy_prescription_items CASCADE;
DROP TABLE IF EXISTS pharmacy_prescriptions CASCADE;
DROP TABLE IF EXISTS inventory_transactions CASCADE;
DROP TABLE IF EXISTS inventory_batches CASCADE;
DROP TABLE IF EXISTS pharmacy_drugs CASCADE;
DROP TABLE IF EXISTS drug_units CASCADE;
DROP TABLE IF EXISTS drug_categories CASCADE;
DROP TABLE IF EXISTS users CASCADE;

CREATE TABLE users (
    id SERIAL PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(30) NOT NULL CHECK (role IN ('ADMIN_FARMASI', 'PETUGAS_FARMASI')),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE drug_categories (
    id SERIAL PRIMARY KEY,
    code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE drug_units (
    id SERIAL PRIMARY KEY,
    code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(60) NOT NULL UNIQUE,
    description TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE pharmacy_drugs (
    id SERIAL PRIMARY KEY,
    pharmacy_drug_code VARCHAR(30) NOT NULL UNIQUE,
    drug_name VARCHAR(150) NOT NULL,
    category_id INTEGER NOT NULL REFERENCES drug_categories(id) ON DELETE RESTRICT,
    unit_id INTEGER NOT NULL REFERENCES drug_units(id) ON DELETE RESTRICT,
    price NUMERIC(12, 2) NOT NULL DEFAULT 0 CHECK (price >= 0),
    stock INTEGER NOT NULL DEFAULT 0 CHECK (stock >= 0),
    min_stock INTEGER NOT NULL DEFAULT 10 CHECK (min_stock >= 0),
    expiry_date DATE NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_pharmacy_drugs_name ON pharmacy_drugs(drug_name);

CREATE TABLE inventory_batches (
    id SERIAL PRIMARY KEY,
    drug_id INTEGER NOT NULL REFERENCES pharmacy_drugs(id) ON DELETE CASCADE,
    batch_number VARCHAR(60) NOT NULL,
    quantity INTEGER NOT NULL DEFAULT 0 CHECK (quantity >= 0),
    expiry_date DATE NOT NULL,
    received_date DATE NOT NULL DEFAULT CURRENT_DATE,
    supplier VARCHAR(120),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (drug_id, batch_number)
);

CREATE TABLE inventory_transactions (
    id SERIAL PRIMARY KEY,
    drug_id INTEGER NOT NULL REFERENCES pharmacy_drugs(id) ON DELETE RESTRICT,
    batch_id INTEGER REFERENCES inventory_batches(id) ON DELETE SET NULL,
    transaction_type VARCHAR(20) NOT NULL CHECK (transaction_type IN ('IN', 'OUT', 'ADJUSTMENT', 'DISPENSE')),
    quantity_change INTEGER NOT NULL,
    stock_before INTEGER NOT NULL,
    stock_after INTEGER NOT NULL CHECK (stock_after >= 0),
    reference_type VARCHAR(30) NOT NULL DEFAULT 'MANUAL',
    reference_id VARCHAR(80),
    notes TEXT,
    performed_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_inv_tx_drug ON inventory_transactions(drug_id);
CREATE INDEX idx_inv_tx_created ON inventory_transactions(created_at DESC);

CREATE TABLE pharmacy_prescriptions (
    id SERIAL PRIMARY KEY,
    external_prescription_id VARCHAR(80) NOT NULL UNIQUE,
    clinic_prescription_number VARCHAR(60) NOT NULL,
    transaction_id VARCHAR(80),
    patient_name VARCHAR(120) NOT NULL,
    medical_record_number VARCHAR(40) NOT NULL,
    doctor_name VARCHAR(120) NOT NULL,
    prescription_date DATE NOT NULL,
    diagnosis VARCHAR(255) NOT NULL,
    doctor_notes TEXT,
    status VARCHAR(20) NOT NULL DEFAULT 'RECEIVED'
        CHECK (status IN ('RECEIVED', 'VALIDATED', 'REJECTED', 'PROCESSING', 'READY', 'DISPENSED')),
    rejection_reason TEXT,
    processed_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    dispensed_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_pharm_rx_status ON pharmacy_prescriptions(status);
CREATE INDEX idx_pharm_rx_tx ON pharmacy_prescriptions(transaction_id);

CREATE TABLE pharmacy_prescription_items (
    id SERIAL PRIMARY KEY,
    pharmacy_prescription_id INTEGER NOT NULL REFERENCES pharmacy_prescriptions(id) ON DELETE CASCADE,
    drug_id INTEGER NOT NULL REFERENCES pharmacy_drugs(id) ON DELETE RESTRICT,
    pharmacy_drug_code VARCHAR(30) NOT NULL,
    drug_name VARCHAR(150) NOT NULL,
    dosage VARCHAR(80),
    quantity INTEGER NOT NULL CHECK (quantity > 0),
    usage_rules TEXT,
    stock_sufficient BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_pharm_items_rx ON pharmacy_prescription_items(pharmacy_prescription_id);

CREATE TABLE pharmacy_status_histories (
    id SERIAL PRIMARY KEY,
    pharmacy_prescription_id INTEGER NOT NULL REFERENCES pharmacy_prescriptions(id) ON DELETE CASCADE,
    status VARCHAR(20) NOT NULL,
    notes TEXT,
    changed_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE webhook_outbox (
    id SERIAL PRIMARY KEY,
    event_id VARCHAR(100) NOT NULL UNIQUE,
    pharmacy_prescription_id INTEGER NOT NULL REFERENCES pharmacy_prescriptions(id) ON DELETE CASCADE,
    external_prescription_id VARCHAR(80) NOT NULL,
    transaction_id VARCHAR(80),
    target_url TEXT NOT NULL,
    payload JSONB NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'PENDING' CHECK (status IN ('PENDING', 'SENT', 'FAILED')),
    attempts INTEGER NOT NULL DEFAULT 0,
    max_attempts INTEGER NOT NULL DEFAULT 5,
    next_retry_at TIMESTAMP,
    last_http_status INTEGER,
    last_error TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at TIMESTAMP
);
CREATE INDEX idx_webhook_outbox_status ON webhook_outbox(status, next_retry_at);
