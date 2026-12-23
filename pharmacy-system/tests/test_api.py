"""Pengujian otomatis REST API & transaksi stok Sistem Farmasi (Flask + PostgreSQL)."""
import os
import sys

sys.path.insert(0, os.path.abspath(os.path.join(os.path.dirname(__file__), '..')))

from app import create_app, db
from app.models.models import PharmacyDrug, PharmacyPrescription, User
from app.services.prescription_service import transition_prescription_status
from app.services.inventory_service import InsufficientStockError


def run_tests():
    app = create_app()
    client = app.test_client()
    api_key = app.config['PHARMACY_API_KEY']
    headers = {'X-API-KEY': api_key, 'Content-Type': 'application/json'}

    # 1. Health check
    r = client.get('/api/v1/health')
    assert r.status_code == 200 and r.get_json()['success'] is True, f'Health failed: {r.data}'
    print('[PASS] GET /api/v1/health -> 200 OK')

    # 2. Unauthorized without API key
    r = client.get('/api/v1/inventory/check?codes=FARM-101:10')
    assert r.status_code == 401, f'Expected 401, got {r.status_code}'
    print('[PASS] GET /api/v1/inventory/check tanpa API Key -> 401 Unauthorized')

    # 3. Sync inventory check (sufficient & insufficient)
    r = client.get('/api/v1/inventory/check?codes=FARM-101:10,FARM-901:500', headers={'X-API-KEY': api_key})
    assert r.status_code == 200
    body = r.get_json()
    assert body['available_all'] is False
    assert body['items'][0]['sufficient'] is True
    assert body['items'][1]['sufficient'] is False
    print('[PASS] GET /api/v1/inventory/check -> FARM-101 cukup, FARM-901 tidak cukup')

    # 4. Receive prescription + Idempotency test
    ext_id = 'TEST-UNIT-RX-001'
    with app.app_context():
        old = PharmacyPrescription.query.filter_by(external_prescription_id=ext_id).first()
        if old:
            db.session.delete(old)
            db.session.commit()

    payload = {
        'external_prescription_id': ext_id,
        'clinic_prescription_number': 'RX-UNIT-001',
        'transaction_id': 'TRX-UNIT-001',
        'patient_name': 'Pasien Uji Unit',
        'medical_record_number': 'RM-UNIT-001',
        'doctor_name': 'dr. Uji',
        'prescription_date': '2026-12-16',
        'diagnosis': 'Demam Uji',
        'items': [
            {'pharmacy_drug_code': 'FARM-101', 'drug_name': 'Paracetamol 500 mg', 'dosage': '500 mg', 'quantity': 2, 'usage_rules': '3x1'},
            {'pharmacy_drug_code': 'FARM-901', 'drug_name': 'Salbutamol 2 mg', 'dosage': '2 mg', 'quantity': 999, 'usage_rules': '2x1'},
        ],
    }
    r1 = client.post('/api/v1/prescriptions', json=payload, headers=headers)
    assert r1.status_code == 201 and r1.get_json()['duplicate'] is False
    rx_id = r1.get_json()['data']['pharmacy_prescription_id']
    print('[PASS] POST /api/v1/prescriptions -> 201 Created')

    r2 = client.post('/api/v1/prescriptions', json=payload, headers=headers)
    assert r2.status_code == 200 and r2.get_json()['duplicate'] is True
    print('[PASS] POST /api/v1/prescriptions (duplikat) -> 200 OK Idempotent Replay')

    # 5. Atomic stock guard: FARM-101 cukup, FARM-901 kurang -> tidak boleh ada pengurangan parsial!
    with app.app_context():
        stock_before = PharmacyDrug.query.filter_by(pharmacy_drug_code='FARM-101').first().stock
        actor = User.query.filter_by(username='apoteker1').first()
        transition_prescription_status(rx_id, 'VALIDATED', actor.id)
        transition_prescription_status(rx_id, 'PROCESSING', actor.id)
        transition_prescription_status(rx_id, 'READY', actor.id)
        try:
            transition_prescription_status(rx_id, 'DISPENSED', actor.id)
            raise AssertionError('Seharusnya gagal karena stok FARM-901 kurang!')
        except InsufficientStockError:
            pass
        stock_after = PharmacyDrug.query.filter_by(pharmacy_drug_code='FARM-101').first().stock
        assert stock_after == stock_before, 'BUG: terjadi pengurangan stok parsial!'
        # Bersihkan data uji unit
        rx_obj = PharmacyPrescription.query.get(rx_id)
        db.session.delete(rx_obj)
        db.session.commit()
    print('[PASS] Atomic stock check mencegah pengurangan stok parsial pada DISPENSED')


if __name__ == '__main__':
    run_tests()
