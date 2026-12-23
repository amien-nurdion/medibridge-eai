-- =====================================================================
-- MediBridge EAI — Database Integration Middleware (MySQL 8+)
-- Database: integration_db
-- Prinsip EAI: Terisolasi, hanya diakses oleh Integration Middleware & Worker.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `integration_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `integration_db`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `webhook_events`;
DROP TABLE IF EXISTS `integration_settings`;
DROP TABLE IF EXISTS `idempotency_requests`;
DROP TABLE IF EXISTS `integration_logs`;
DROP TABLE IF EXISTS `integration_queue`;
DROP TABLE IF EXISTS `drug_code_mappings`;
DROP TABLE IF EXISTS `middleware_users`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Pengguna Dashboard Monitoring Middleware
CREATE TABLE `middleware_users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('INTEGRATION_ADMIN', 'MONITOR_VIEWER') NOT NULL DEFAULT 'INTEGRATION_ADMIN',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mw_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Master Mapping Kode Obat (KLIN-xxx -> FARM-xxx)
CREATE TABLE `drug_code_mappings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `source_drug_code` VARCHAR(30) NOT NULL,
    `source_drug_name` VARCHAR(150) NOT NULL,
    `target_drug_code` VARCHAR(30) NOT NULL,
    `target_drug_name` VARCHAR(150) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mapping_source_code` (`source_drug_code`),
    KEY `idx_mapping_target_code` (`target_drug_code`),
    KEY `idx_mapping_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Antrean Asinkron (Database-Backed Queue)
CREATE TABLE `integration_queue` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `request_id` VARCHAR(100) NOT NULL,
    `transaction_id` VARCHAR(80) NOT NULL,
    `idempotency_key` VARCHAR(100) NOT NULL,
    `source_prescription_id` INT UNSIGNED NULL,
    `prescription_number` VARCHAR(60) NULL,
    `payload` LONGTEXT NOT NULL,
    `transformed_payload` LONGTEXT NULL,
    `status` ENUM('PENDING', 'PROCESSING', 'SUCCESS', 'FAILED') NOT NULL DEFAULT 'PENDING',
    `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `max_attempts` INT UNSIGNED NOT NULL DEFAULT 5,
    `next_retry_at` DATETIME NULL,
    `locked_at` DATETIME NULL,
    `locked_by` VARCHAR(80) NULL,
    `error_message` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `processed_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_queue_request_id` (`request_id`),
    UNIQUE KEY `uq_queue_transaction_id` (`transaction_id`),
    UNIQUE KEY `uq_queue_idempotency_key` (`idempotency_key`),
    KEY `idx_queue_status_retry` (`status`, `next_retry_at`),
    KEY `idx_queue_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Integration Logs (Audit Trail Tanpa Secret/Password/API Key)
CREATE TABLE `integration_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `request_id` VARCHAR(100) NULL,
    `transaction_id` VARCHAR(80) NULL,
    `source_system` VARCHAR(50) NOT NULL,
    `target_system` VARCHAR(50) NOT NULL,
    `endpoint` VARCHAR(180) NOT NULL,
    `http_method` VARCHAR(10) NOT NULL,
    `request_payload` LONGTEXT NULL,
    `response_payload` LONGTEXT NULL,
    `http_status_code` INT NULL,
    `status` VARCHAR(30) NOT NULL,
    `error_message` TEXT NULL,
    `duration_ms` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_logs_request_id` (`request_id`),
    KEY `idx_logs_transaction_id` (`transaction_id`),
    KEY `idx_logs_status` (`status`),
    KEY `idx_logs_endpoint` (`endpoint`),
    KEY `idx_logs_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Idempotency Requests
CREATE TABLE `idempotency_requests` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `idempotency_key` VARCHAR(100) NOT NULL,
    `request_id` VARCHAR(100) NOT NULL,
    `transaction_id` VARCHAR(80) NOT NULL,
    `endpoint` VARCHAR(180) NOT NULL,
    `request_hash` VARCHAR(64) NOT NULL,
    `response_status_code` INT NOT NULL DEFAULT 202,
    `response_body` LONGTEXT NOT NULL,
    `duplicate_hits` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_idempotency_key` (`idempotency_key`),
    KEY `idx_idemp_tx` (`transaction_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Pengaturan Integrasi
CREATE TABLE `integration_settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(80) NOT NULL,
    `setting_value` TEXT NOT NULL,
    `description` VARCHAR(255) NULL,
    `is_sensitive` TINYINT(1) NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel Webhook Events (Status Masuk dari Farmasi & Forward ke Klinik)
CREATE TABLE `webhook_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_id` VARCHAR(100) NOT NULL,
    `source_system` VARCHAR(50) NOT NULL DEFAULT 'PHARMACY',
    `external_prescription_id` VARCHAR(80) NOT NULL,
    `transaction_id` VARCHAR(80) NULL,
    `event_status` VARCHAR(40) NOT NULL,
    `payload` LONGTEXT NOT NULL,
    `forward_status` ENUM('PENDING', 'FORWARDED', 'FAILED') NOT NULL DEFAULT 'PENDING',
    `forward_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_error` TEXT NULL,
    `received_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `forwarded_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_webhook_event_id` (`event_id`),
    KEY `idx_webhook_ext_rx` (`external_prescription_id`),
    KEY `idx_webhook_forward_status` (`forward_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- SEED DATA AWAL MIDDLEWARE
-- Login Demo:
--   admin_eai / AdminEai123!
--   monitor1  / Monitor123!
-- =====================================================================

INSERT INTO `middleware_users` (`username`, `full_name`, `password_hash`, `role`, `is_active`) VALUES
('admin_eai', 'Administrator Integrasi EAI', '$2y$10$pjh0cpPhTmgzIB4qVofKO.7XWnl3b7UEIOYc7weB8Za8cARMhydnK', 'INTEGRATION_ADMIN', 1),
('monitor1', 'Operator Monitoring EAI', '$2y$10$2FDxH8eoA8XE76ts8KLEMOKiqjSEvNZycKDwFu/WjK04rbUshp8Fy', 'MONITOR_VIEWER', 1);

-- Catatan: KLIN-999 sengaja TIDAK dipetakan untuk skenario pengujian TC-07!
INSERT INTO `drug_code_mappings` (`source_drug_code`, `source_drug_name`, `target_drug_code`, `target_drug_name`, `is_active`) VALUES
('KLIN-001', 'Paracetamol 500 mg', 'FARM-101', 'Paracetamol 500 mg', 1),
('KLIN-002', 'Amoxicillin 500 mg', 'FARM-205', 'Amoxicillin 500 mg', 1),
('KLIN-003', 'Vitamin C 50 mg', 'FARM-310', 'Vitamin C 50 mg', 1),
('KLIN-004', 'Antasida Tablet', 'FARM-415', 'Antasida Tablet', 1),
('KLIN-005', 'Ibuprofen 400 mg', 'FARM-502', 'Ibuprofen 400 mg', 1),
('KLIN-006', 'Cetirizine 10 mg', 'FARM-608', 'Cetirizine 10 mg', 1),
('KLIN-007', 'Omeprazole 20 mg', 'FARM-712', 'Omeprazole 20 mg', 1),
('KLIN-008', 'Ambroxol 30 mg', 'FARM-804', 'Ambroxol 30 mg', 1),
('KLIN-009', 'Salbutamol 2 mg', 'FARM-901', 'Salbutamol 2 mg', 1),
('KLIN-010', 'Metformin 500 mg', 'FARM-950', 'Metformin 500 mg', 1);

INSERT INTO `integration_settings` (`setting_key`, `setting_value`, `description`, `is_sensitive`) VALUES
('queue_max_attempts', '5', 'Batas maksimal percobaan pengiriman antrean oleh CLI Worker', 0),
('queue_base_backoff_sec', '10', 'Jeda dasar retry bertahap (detik, dikali 2^(attempt-1))', 0),
('http_timeout_seconds', '10', 'Batas waktu tunggu HTTP cURL ke Sistem Farmasi / Klinik (detik)', 0),
('strict_drug_mapping', 'true', 'Tolak resep bila ada kode obat yang belum dipetakan di drug_code_mappings', 0);
