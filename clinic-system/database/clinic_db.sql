-- =====================================================================
-- MediBridge EAI — Database Sistem A: Sistem Klinik (MySQL 8+)
-- Database: clinic_db
-- Prinsip EAI: Terisolasi, hanya diakses oleh aplikasi clinic-system.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `clinic_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `clinic_db`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `prescription_status_histories`;
DROP TABLE IF EXISTS `prescription_items`;
DROP TABLE IF EXISTS `prescriptions`;
DROP TABLE IF EXISTS `clinic_drugs`;
DROP TABLE IF EXISTS `examinations`;
DROP TABLE IF EXISTS `registrations`;
DROP TABLE IF EXISTS `doctor_schedules`;
DROP TABLE IF EXISTS `doctors`;
DROP TABLE IF EXISTS `polyclinics`;
DROP TABLE IF EXISTS `patients`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Tabel Pengguna Klinik
CREATE TABLE `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(120) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('ADMIN_KLINIK', 'PETUGAS_PENDAFTARAN', 'DOKTER') NOT NULL DEFAULT 'PETUGAS_PENDAFTARAN',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Poliklinik
CREATE TABLE `polyclinics` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(20) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `description` TEXT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_polyclinics_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Dokter
CREATE TABLE `doctors` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NULL,
    `polyclinic_id` INT UNSIGNED NOT NULL,
    `internal_id_number` VARCHAR(40) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `specialization` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(30) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_doctors_internal_id` (`internal_id_number`),
    UNIQUE KEY `uq_doctors_user_id` (`user_id`),
    KEY `idx_doctors_polyclinic` (`polyclinic_id`),
    CONSTRAINT `fk_doctors_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_doctors_polyclinic` FOREIGN KEY (`polyclinic_id`) REFERENCES `polyclinics` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Jadwal Praktik Dokter
CREATE TABLE `doctor_schedules` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `doctor_id` INT UNSIGNED NOT NULL,
    `polyclinic_id` INT UNSIGNED NOT NULL,
    `day_of_week` ENUM('Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu') NOT NULL,
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `quota` INT UNSIGNED NOT NULL DEFAULT 25,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_schedules_doctor` (`doctor_id`),
    KEY `idx_schedules_poli` (`polyclinic_id`),
    CONSTRAINT `fk_schedules_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_schedules_polyclinic` FOREIGN KEY (`polyclinic_id`) REFERENCES `polyclinics` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Pasien (Data Dummy)
CREATE TABLE `patients` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `medical_record_number` VARCHAR(30) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `gender` ENUM('L', 'P') NOT NULL,
    `birth_date` DATE NOT NULL,
    `address` TEXT NOT NULL,
    `phone` VARCHAR(30) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_patients_mrn` (`medical_record_number`),
    KEY `idx_patients_name` (`full_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Pendaftaran Kunjungan
CREATE TABLE `registrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `registration_number` VARCHAR(40) NOT NULL,
    `queue_number` VARCHAR(20) NOT NULL,
    `patient_id` INT UNSIGNED NOT NULL,
    `polyclinic_id` INT UNSIGNED NOT NULL,
    `doctor_id` INT UNSIGNED NOT NULL,
    `visit_date` DATE NOT NULL,
    `status` ENUM('WAITING', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED') NOT NULL DEFAULT 'WAITING',
    `notes` TEXT NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_registrations_number` (`registration_number`),
    KEY `idx_registrations_date_status` (`visit_date`, `status`),
    KEY `idx_registrations_patient` (`patient_id`),
    KEY `idx_registrations_doctor` (`doctor_id`),
    CONSTRAINT `fk_registrations_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_registrations_polyclinic` FOREIGN KEY (`polyclinic_id`) REFERENCES `polyclinics` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_registrations_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_registrations_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel Pemeriksaan Medis
CREATE TABLE `examinations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `registration_id` INT UNSIGNED NOT NULL,
    `patient_id` INT UNSIGNED NOT NULL,
    `doctor_id` INT UNSIGNED NOT NULL,
    `chief_complaint` TEXT NOT NULL,
    `physical_exam` TEXT NOT NULL,
    `diagnosis` VARCHAR(255) NOT NULL,
    `clinical_notes` TEXT NULL,
    `examined_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_examinations_registration` (`registration_id`),
    KEY `idx_examinations_patient` (`patient_id`),
    KEY `idx_examinations_doctor` (`doctor_id`),
    CONSTRAINT `fk_examinations_registration` FOREIGN KEY (`registration_id`) REFERENCES `registrations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_examinations_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_examinations_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel Referensi Obat Internal Klinik (Format Kode: KLIN-xxx)
CREATE TABLE `clinic_drugs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `clinic_drug_code` VARCHAR(30) NOT NULL,
    `drug_name` VARCHAR(150) NOT NULL,
    `default_dosage` VARCHAR(60) NOT NULL,
    `unit` VARCHAR(40) NOT NULL,
    `description` TEXT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_clinic_drugs_code` (`clinic_drug_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tabel Resep Elektronik
CREATE TABLE `prescriptions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `prescription_number` VARCHAR(50) NOT NULL,
    `examination_id` INT UNSIGNED NOT NULL,
    `patient_id` INT UNSIGNED NOT NULL,
    `doctor_id` INT UNSIGNED NOT NULL,
    `prescription_date` DATE NOT NULL,
    `diagnosis` VARCHAR(255) NOT NULL,
    `doctor_notes` TEXT NULL,
    `status` ENUM(
        'DRAFT',
        'VALIDATED',
        'QUEUED',
        'SENT',
        'RECEIVED',
        'VALIDATED_PHARMACY',
        'PROCESSING',
        'READY',
        'DISPENSED',
        'REJECTED',
        'FAILED'
    ) NOT NULL DEFAULT 'DRAFT',
    `idempotency_key` VARCHAR(100) NOT NULL,
    `integration_transaction_id` VARCHAR(80) NULL,
    `pharmacy_prescription_id` VARCHAR(50) NULL,
    `last_integration_error` TEXT NULL,
    `validated_at` DATETIME NULL,
    `sent_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_prescriptions_number` (`prescription_number`),
    UNIQUE KEY `uq_prescriptions_idempotency` (`idempotency_key`),
    KEY `idx_prescriptions_status` (`status`),
    KEY `idx_prescriptions_tx` (`integration_transaction_id`),
    KEY `idx_prescriptions_patient` (`patient_id`),
    CONSTRAINT `fk_prescriptions_examination` FOREIGN KEY (`examination_id`) REFERENCES `examinations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_prescriptions_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_prescriptions_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tabel Item Obat pada Resep Elektronik
CREATE TABLE `prescription_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `prescription_id` INT UNSIGNED NOT NULL,
    `clinic_drug_id` INT UNSIGNED NULL,
    `clinic_drug_code` VARCHAR(30) NOT NULL,
    `drug_name` VARCHAR(150) NOT NULL,
    `dosage` VARCHAR(60) NOT NULL,
    `quantity` INT UNSIGNED NOT NULL,
    `unit` VARCHAR(40) NOT NULL,
    `frequency` VARCHAR(80) NOT NULL,
    `usage_rules` VARCHAR(150) NOT NULL,
    `duration` VARCHAR(60) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_items_prescription` (`prescription_id`),
    KEY `idx_items_code` (`clinic_drug_code`),
    CONSTRAINT `fk_items_prescription` FOREIGN KEY (`prescription_id`) REFERENCES `prescriptions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_items_clinic_drug` FOREIGN KEY (`clinic_drug_id`) REFERENCES `clinic_drugs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Tabel Riwayat Status Resep & Integrasi
CREATE TABLE `prescription_status_histories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `prescription_id` INT UNSIGNED NOT NULL,
    `status` VARCHAR(40) NOT NULL,
    `source` ENUM('CLINIC', 'MIDDLEWARE', 'PHARMACY') NOT NULL DEFAULT 'CLINIC',
    `note` TEXT NULL,
    `external_event_id` VARCHAR(100) NULL,
    `changed_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_psh_prescription` (`prescription_id`),
    KEY `idx_psh_event` (`external_event_id`),
    CONSTRAINT `fk_psh_prescription` FOREIGN KEY (`prescription_id`) REFERENCES `prescriptions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_psh_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- DATA DUMMY AWAL (BUKAN DATA PASIEN ASLI)
-- Password default:
--   admin    : Admin123!
--   petugas1 : Petugas123!
--   dokter1  : Dokter123!
--   dokter2  : Dokter123!
-- =====================================================================

INSERT INTO `users` (`id`, `username`, `full_name`, `email`, `password_hash`, `role`, `is_active`) VALUES
(1, 'admin', 'Administrator Klinik', 'admin@klinik-medibridge.local', '$2y$10$lTnpM6vOpmPv5Buk9hxmNOw4qKxYcGsAmAb.oV43VzQwE8RAi2kA6', 'ADMIN_KLINIK', 1),
(2, 'petugas1', 'Rina Puspita', 'rina@klinik-medibridge.local', '$2y$10$aTAotaHncvlCuHSQCH80meYeHqkoXCEP9F0kh7l2kaDNl.cfigfYC', 'PETUGAS_PENDAFTARAN', 1),
(3, 'dokter1', 'dr. Hendra Wijaya', 'hendra@klinik-medibridge.local', '$2y$10$wGEK2tBt57U1k8dHUZ5MEeujHOX36RuxPplSGzcnhNDlSq2ya4lw.', 'DOKTER', 1),
(4, 'dokter2', 'dr. Siti Rahmawati', 'siti@klinik-medibridge.local', '$2y$10$wGEK2tBt57U1k8dHUZ5MEeujHOX36RuxPplSGzcnhNDlSq2ya4lw.', 'DOKTER', 1);

INSERT INTO `polyclinics` (`id`, `code`, `name`, `description`, `is_active`) VALUES
(1, 'POLI-UMUM', 'Poli Umum', 'Pelayanan pemeriksaan kesehatan umum rawat jalan.', 1),
(2, 'POLI-ANAK', 'Poli Anak', 'Pelayanan kesehatan dan tumbuh kembang anak.', 1),
(3, 'POLI-GIGI', 'Poli Gigi', 'Pelayanan pemeriksaan dan perawatan kesehatan gigi.', 1),
(4, 'POLI-PDL', 'Poli Penyakit Dalam', 'Pelayanan konsultasi penyakit dalam.', 1);

INSERT INTO `doctors` (`id`, `user_id`, `polyclinic_id`, `internal_id_number`, `full_name`, `specialization`, `phone`, `is_active`) VALUES
(1, 3, 1, 'DOK-KLIN-001', 'dr. Hendra Wijaya', 'Dokter Umum', '081234560001', 1),
(2, 4, 2, 'DOK-KLIN-002', 'dr. Siti Rahmawati, Sp.A', 'Spesialis Anak', '081234560002', 1),
(3, NULL, 4, 'DOK-KLIN-003', 'dr. Agus Pratama, Sp.PD', 'Spesialis Penyakit Dalam', '081234560003', 1);

INSERT INTO `doctor_schedules` (`doctor_id`, `polyclinic_id`, `day_of_week`, `start_time`, `end_time`, `quota`, `is_active`) VALUES
(1, 1, 'Senin', '08:00:00', '14:00:00', 30, 1),
(1, 1, 'Rabu', '08:00:00', '14:00:00', 30, 1),
(1, 1, 'Jumat', '08:00:00', '12:00:00', 20, 1),
(2, 2, 'Selasa', '09:00:00', '15:00:00', 25, 1),
(2, 2, 'Kamis', '09:00:00', '15:00:00', 25, 1),
(3, 4, 'Senin', '13:00:00', '17:00:00', 15, 1);

INSERT INTO `patients` (`id`, `medical_record_number`, `full_name`, `gender`, `birth_date`, `address`, `phone`) VALUES
(1, 'RM-202612-0001', 'Budi Santoso (Dummy)', 'L', '1990-05-14', 'Jl. Pemuda No. 10, Banjarnegara', '081300001001'),
(2, 'RM-202612-0002', 'Dewi Lestari (Dummy)', 'P', '1995-08-21', 'Jl. Diponegoro No. 24, Banjarnegara', '081300001002'),
(3, 'RM-202612-0003', 'Ahmad Fauzi (Dummy)', 'L', '1984-11-03', 'Jl. Ahmad Yani No. 7, Banjarnegara', '081300001003'),
(4, 'RM-202612-0004', 'Nadia Kusuma (Dummy)', 'P', '2001-02-18', 'Jl. Sudirman No. 45, Banjarnegara', '081300001004');

INSERT INTO `clinic_drugs` (`id`, `clinic_drug_code`, `drug_name`, `default_dosage`, `unit`, `description`, `is_active`) VALUES
(1, 'KLIN-001', 'Paracetamol 500 mg', '500 mg', 'Tablet', 'Analgesik dan antipiretik untuk demam dan nyeri ringan.', 1),
(2, 'KLIN-002', 'Amoxicillin 500 mg', '500 mg', 'Kapsul', 'Antibiotik spektrum luas golongan penisilin.', 1),
(3, 'KLIN-003', 'Vitamin C 50 mg', '50 mg', 'Tablet', 'Suplemen vitamin C untuk daya tahan tubuh.', 1),
(4, 'KLIN-004', 'Antasida Tablet', '400 mg', 'Tablet Kunyah', 'Meredakan gejala asam lambung dan maag.', 1),
(5, 'KLIN-005', 'Ibuprofen 400 mg', '400 mg', 'Tablet', 'Antiinflamasi nonsteroid untuk nyeri dan radang.', 1),
(6, 'KLIN-006', 'Cetirizine 10 mg', '10 mg', 'Tablet', 'Antihistamin untuk meredakan reaksi alergi.', 1),
(7, 'KLIN-007', 'Omeprazole 20 mg', '20 mg', 'Kapsul', 'Penghambat pompa proton untuk tukak lambung.', 1),
(8, 'KLIN-008', 'Ambroxol 30 mg', '30 mg', 'Tablet', 'Mukolitik pengencer dahak saluran napas.', 1),
(9, 'KLIN-009', 'Salbutamol 2 mg', '2 mg', 'Tablet', 'Bronkodilator untuk asma (stok uji rendah di Farmasi).', 1),
(10, 'KLIN-010', 'Metformin 500 mg', '500 mg', 'Tablet', 'Terapi pengendalian glukosa darah.', 1),
(11, 'KLIN-999', 'Obat Uji Belum Dipetakan', '100 mg', 'Tablet', 'Khusus pengujian skenario kode obat belum dipetakan (TC-07).', 1);

INSERT INTO `registrations` (`id`, `registration_number`, `queue_number`, `patient_id`, `polyclinic_id`, `doctor_id`, `visit_date`, `status`, `notes`, `created_by`) VALUES
(1, 'REG-20261216-0001', 'A-001', 1, 1, 1, CURDATE(), 'COMPLETED', 'Keluhan demam 2 hari dan batuk ringan.', 2),
(2, 'REG-20261216-0002', 'A-002', 2, 1, 1, CURDATE(), 'IN_PROGRESS', 'Keluhan nyeri ulu hati dan mual.', 2),
(3, 'REG-20261216-0003', 'B-001', 3, 2, 2, CURDATE(), 'WAITING', 'Kontrol rutin.', 2);

INSERT INTO `examinations` (`id`, `registration_id`, `patient_id`, `doctor_id`, `chief_complaint`, `physical_exam`, `diagnosis`, `clinical_notes`, `examined_at`) VALUES
(1, 1, 1, 1, 'Demam sejak 2 hari, tenggorokan terasa gatal dan batuk.', 'TD 120/80 mmHg, Suhu 38.2 C, Nadi 84x/menit, Faring hiperemis ringan.', 'ISPA Akut dengan Demam', 'Anjurkan istirahat cukup dan perbanyak minum air putih.', NOW());

INSERT INTO `prescriptions` (`id`, `prescription_number`, `examination_id`, `patient_id`, `doctor_id`, `prescription_date`, `diagnosis`, `doctor_notes`, `status`, `idempotency_key`, `validated_at`) VALUES
(1, 'RX-KLIN-20261216-0001', 1, 1, 1, CURDATE(), 'ISPA Akut dengan Demam', 'Antibiotik wajib dihabiskan sesuai aturan.', 'VALIDATED', 'IDEMP-RX-KLIN-20261216-0001', NOW());

INSERT INTO `prescription_items` (`prescription_id`, `clinic_drug_id`, `clinic_drug_code`, `drug_name`, `dosage`, `quantity`, `unit`, `frequency`, `usage_rules`, `duration`) VALUES
(1, 1, 'KLIN-001', 'Paracetamol 500 mg', '500 mg', 10, 'Tablet', '3x1 sehari', 'Sesudah makan bila demam', '3 hari'),
(1, 2, 'KLIN-002', 'Amoxicillin 500 mg', '500 mg', 15, 'Kapsul', '3x1 sehari', 'Sesudah makan, harus dihabiskan', '5 hari'),
(1, 3, 'KLIN-003', 'Vitamin C 50 mg', '50 mg', 10, 'Tablet', '1x1 sehari', 'Sesudah makan pagi', '10 hari');

INSERT INTO `prescription_status_histories` (`prescription_id`, `status`, `source`, `note`, `changed_by`) VALUES
(1, 'DRAFT', 'CLINIC', 'Resep elektronik dibuat oleh dr. Hendra Wijaya.', 3),
(1, 'VALIDATED', 'CLINIC', 'Resep telah divalidasi dokter dan siap dikirim ke Farmasi.', 3);
