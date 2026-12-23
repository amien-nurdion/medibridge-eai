# Spesifikasi Data Mapping & Adapter Transformasi — MediBridge EAI

## 1. Tabel Master Mapping Kode Obat (`drug_code_mappings` di `integration_db`)

Sistem Klinik dan Sistem Farmasi memiliki skema pengkodean obat yang berbeda. Transformasi **wajib** dilakukan secara eksplisit oleh Adapter pada Integration Middleware berdasarkan konfigurasi tervalidasi di `drug_code_mappings` — **bukan** berdasarkan kemiripan nama secara otomatis.

| No | Kode Klinik (`source_drug_code`) | Nama Obat Klinik (`source_drug_name`) | Kode Farmasi (`target_drug_code`) | Nama Obat Farmasi (`target_drug_name`) | Status (`is_active`) | Keterangan |
|---|---|---|---|---|---|---|
| 1 | `KLIN-001` | Paracetamol 500 mg | `FARM-101` | Paracetamol 500 mg | Aktif (`1`) | Analgesik / Antipiretik |
| 2 | `KLIN-002` | Amoxicillin 500 mg | `FARM-205` | Amoxicillin 500 mg | Aktif (`1`) | Antibiotik |
| 3 | `KLIN-003` | Vitamin C 50 mg | `FARM-310` | Vitamin C 50 mg | Aktif (`1`) | Suplemen / Vitamin |
| 4 | `KLIN-004` | Antasida Tablet | `FARM-415` | Antasida Tablet | Aktif (`1`) | Obat Lambung |
| 5 | `KLIN-005` | Ibuprofen 400 mg | `FARM-502` | Ibuprofen 400 mg | Aktif (`1`) | Antiinflamasi NSAID |
| 6 | `KLIN-006` | Cetirizine 10 mg | `FARM-608` | Cetirizine 10 mg | Aktif (`1`) | Antihistamin |
| 7 | `KLIN-007` | Omeprazole 20 mg | `FARM-712` | Omeprazole 20 mg | Aktif (`1`) | Proton Pump Inhibitor |
| 8 | `KLIN-008` | Ambroxol 30 mg | `FARM-804` | Ambroxol 30 mg | Aktif (`1`) | Mukolitik |
| 9 | `KLIN-009` | Salbutamol 2 mg | `FARM-901` | Salbutamol 2 mg | Aktif (`1`) | Bronkodilator (stok awal diset rendah untuk uji stok tidak cukup) |
| 10 | `KLIN-010` | Metformin 500 mg | `FARM-950` | Metformin 500 mg | Aktif (`1`) | Antidiabetik |
| — | `KLIN-999` | Obat Uji Belum Dipetakan | *(Belum Dipetakan)* | — | — | Khusus pengujian skenario kegagalan transformasi (#7) |

---

## 2. Pemetaan Struktur Atribut Payload (Klinik -> Farmasi)

Fungsi inti PHP pada Middleware: `transformPrescriptionData(array $prescription): array`

| Atribut Sumber (Klinik JSON) | Atribut Target (Farmasi JSON) | Aturan Transformasi |
|---|---|---|
| `prescription_id` (int) | `external_prescription_id` (string) | Format `"KLIN-RX-" . $prescription_id` |
| `prescription_number` (string) | `clinic_prescription_number` (string) | Copy langsung (wajib tidak kosong) |
| `transaction_id` (string) | `transaction_id` (string) | Correlation ID dari Middleware |
| `patient.full_name` | `patient_name` | Trim & wajib isi |
| `patient.medical_record_number` | `medical_record_number` | Wajib isi |
| `doctor.full_name` | `doctor_name` | Wajib isi |
| `prescription_date` | `prescription_date` | Validasi format `YYYY-MM-DD` / ISO-8601 |
| `diagnosis` | `diagnosis` | Copy langsung |
| `doctor_notes` | `doctor_notes` | Opsional (string kosong jika null) |
| `items[].clinic_drug_code` | `items[].pharmacy_drug_code` | **Lookup tabel `drug_code_mappings` (`is_active = 1`). Jika tidak ditemukan -> gagal & tolak transformasi.** |
| `items[].drug_name` | `items[].drug_name` | Gunakan `target_drug_name` dari mapping agar konsisten dengan master Farmasi |
| `items[].dosage` | `items[].dosage` | Copy langsung |
| `items[].quantity` | `items[].quantity` | Cast ke integer, wajib `> 0` |
| `items[].frequency` + `items[].usage_rules` + `items[].duration` | `items[].usage_rules` | Gabungkan menjadi instruksi lengkap, misal `"3x1 sehari - Sesudah makan (5 hari)"` |

---

## 3. Aturan Validasi Adapter (`transformPrescriptionData`)

1. Seluruh field wajib header resep (`prescription_id`, `prescription_number`, `patient.full_name`, `patient.medical_record_number`, `doctor.full_name`, `prescription_date`, `diagnosis`) harus tersedia dan tidak kosong.
2. Array `items` minimal berisi 1 item obat.
3. Setiap item wajib memiliki `clinic_drug_code` valid dan `quantity > 0`.
4. Setiap `clinic_drug_code` wajib ditemukan pada `drug_code_mappings` dengan `is_active = 1`.
5. Jika terdapat satu atau lebih kode obat yang belum dipetakan atau tidak aktif, fungsi **tidak meneruskan resep** ke Farmasi, mengembalikan daftar error terperinci (`unmapped_codes`), dan mencatat hasil error di `integration_logs`.
