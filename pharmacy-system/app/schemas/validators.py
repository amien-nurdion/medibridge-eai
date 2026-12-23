from datetime import date


def validate_incoming_prescription(data: dict) -> list[str]:
    errors = []
    if not isinstance(data, dict):
        return ['Payload harus berupa objek JSON.']

    required_fields = [
        'external_prescription_id',
        'clinic_prescription_number',
        'patient_name',
        'medical_record_number',
        'doctor_name',
        'prescription_date',
        'diagnosis',
        'items',
    ]
    for field in required_fields:
        val = data.get(field)
        if val is None or (isinstance(val, str) and not val.strip()):
            errors.append(f'Field wajib "{field}" tidak boleh kosong.')

    rx_date = data.get('prescription_date')
    if isinstance(rx_date, str) and rx_date.strip():
        try:
            date.fromisoformat(rx_date.strip()[:10])
        except ValueError:
            errors.append('Format prescription_date tidak valid (gunakan YYYY-MM-DD).')

    items = data.get('items')
    if not isinstance(items, list) or len(items) == 0:
        errors.append('Daftar items wajib berupa array dengan minimal 1 item obat.')
    else:
        for idx, it in enumerate(items, start=1):
            if not isinstance(it, dict):
                errors.append(f'Item #{idx} harus berupa objek JSON.')
                continue
            code = str(it.get('pharmacy_drug_code') or '').strip()
            if not code:
                errors.append(f'Item #{idx}: pharmacy_drug_code wajib diisi.')
            try:
                qty = int(it.get('quantity', 0))
                if qty <= 0:
                    errors.append(f'Item #{idx} ({code}): quantity harus lebih besar dari 0.')
            except (TypeError, ValueError):
                errors.append(f'Item #{idx} ({code}): quantity harus berupa angka bulat positif.')

    return errors
