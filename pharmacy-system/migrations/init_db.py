"""Inisialisasi & seeding database PostgreSQL pharmacy_db."""
import os
import sys
from datetime import date, timedelta
from decimal import Decimal
from werkzeug.security import generate_password_hash

sys.path.insert(0, os.path.abspath(os.path.join(os.path.dirname(__file__), '..')))

from app import create_app, db
from app.models.models import (
    User,
    DrugCategory,
    DrugUnit,
    PharmacyDrug,
    InventoryBatch,
    InventoryTransaction,
)


def init_and_seed(reset: bool = False):
    app = create_app()
    with app.app_context():
        if reset:
            db.drop_all()
        db.create_all()

        # 1. Seed Users
        if User.query.count() == 0:
            users = [
                User(
                    username='admin_farmasi',
                    full_name='Administrator Farmasi',
                    email='admin@farmasi-medibridge.local',
                    password_hash=generate_password_hash('AdminFarm123!'),
                    role='ADMIN_FARMASI',
                    is_active=True,
                ),
                User(
                    username='apoteker1',
                    full_name='apt. Ratna Dewi, S.Farm',
                    email='ratna@farmasi-medibridge.local',
                    password_hash=generate_password_hash('Apoteker123!'),
                    role='PETUGAS_FARMASI',
                    is_active=True,
                ),
            ]
            db.session.add_all(users)
            db.session.flush()

        # 2. Seed Categories
        cat_data = [
            ('CAT-ANALG', 'Analgesik & Antipiretik', 'Pereda nyeri dan penurun demam'),
            ('CAT-ANTIB', 'Antibiotik', 'Terapi infeksi bakteri'),
            ('CAT-VIT', 'Vitamin & Suplemen', 'Suplemen daya tahan tubuh'),
            ('CAT-GASTR', 'Obat Lambung', 'Antasida dan penghambat asam lambung'),
            ('CAT-RESP', 'Saluran Pernapasan', 'Mukolitik dan bronkodilator'),
            ('CAT-ALERGI', 'Antihistamin', 'Meredakan gejala alergi'),
            ('CAT-METAB', 'Antidiabetik', 'Pengendali glukosa darah'),
        ]
        cats = {}
        for code, name, desc in cat_data:
            obj = DrugCategory.query.filter_by(code=code).first()
            if not obj:
                obj = DrugCategory(code=code, name=name, description=desc)
                db.session.add(obj)
                db.session.flush()
            cats[code] = obj

        # 3. Seed Units
        unit_data = [
            ('UNIT-TAB', 'Tablet', 'Sediaan padat tablet'),
            ('UNIT-KAP', 'Kapsul', 'Sediaan padat kapsul'),
            ('UNIT-TK', 'Tablet Kunyah', 'Sediaan tablet kunyah'),
            ('UNIT-BTL', 'Botol', 'Sediaan cair / sirup'),
        ]
        units = {}
        for code, name, desc in unit_data:
            obj = DrugUnit.query.filter_by(code=code).first()
            if not obj:
                obj = DrugUnit(code=code, name=name, description=desc)
                db.session.add(obj)
                db.session.flush()
            units[code] = obj

        # 4. Seed Master Obat Farmasi (Format Kode: FARM-xxx — Berbeda dari Klinik KLIN-xxx)
        today = date.today()
        drug_data = [
            ('FARM-101', 'Paracetamol 500 mg', 'CAT-ANALG', 'UNIT-TAB', Decimal('1500.00'), 250, 30, today + timedelta(days=365)),
            ('FARM-205', 'Amoxicillin 500 mg', 'CAT-ANTIB', 'UNIT-KAP', Decimal('3000.00'), 180, 25, today + timedelta(days=300)),
            ('FARM-310', 'Vitamin C 50 mg', 'CAT-VIT', 'UNIT-TAB', Decimal('1000.00'), 300, 40, today + timedelta(days=420)),
            ('FARM-415', 'Antasida Tablet', 'CAT-GASTR', 'UNIT-TK', Decimal('1200.00'), 120, 20, today + timedelta(days=270)),
            ('FARM-502', 'Ibuprofen 400 mg', 'CAT-ANALG', 'UNIT-TAB', Decimal('2200.00'), 90, 20, today + timedelta(days=240)),
            ('FARM-608', 'Cetirizine 10 mg', 'CAT-ALERGI', 'UNIT-TAB', Decimal('2500.00'), 75, 15, today + timedelta(days=210)),
            ('FARM-712', 'Omeprazole 20 mg', 'CAT-GASTR', 'UNIT-KAP', Decimal('4000.00'), 60, 15, today + timedelta(days=190)),
            ('FARM-804', 'Ambroxol 30 mg', 'CAT-RESP', 'UNIT-TAB', Decimal('1800.00'), 8, 15, today + timedelta(days=180)),
            ('FARM-901', 'Salbutamol 2 mg', 'CAT-RESP', 'UNIT-TAB', Decimal('2000.00'), 5, 15, today + timedelta(days=150)),
            ('FARM-950', 'Metformin 500 mg', 'CAT-METAB', 'UNIT-TAB', Decimal('2500.00'), 140, 25, today + timedelta(days=20)),
        ]
        admin_user = User.query.filter_by(username='admin_farmasi').first()

        for code, name, cat_c, unit_c, price, stock, min_stock, exp in drug_data:
            drug = PharmacyDrug.query.filter_by(pharmacy_drug_code=code).first()
            if not drug:
                drug = PharmacyDrug(
                    pharmacy_drug_code=code,
                    drug_name=name,
                    category_id=cats[cat_c].id,
                    unit_id=units[unit_c].id,
                    price=price,
                    stock=stock,
                    min_stock=min_stock,
                    expiry_date=exp,
                    is_active=True,
                )
                db.session.add(drug)
                db.session.flush()

                batch = InventoryBatch(
                    drug_id=drug.id,
                    batch_number=f'BATCH-{code}-2026A',
                    quantity=stock,
                    expiry_date=exp,
                    received_date=today,
                    supplier='PT Distributor Farmasi Nusantara (Dummy)',
                )
                db.session.add(batch)
                db.session.flush()

                tx = InventoryTransaction(
                    drug_id=drug.id,
                    batch_id=batch.id,
                    transaction_type='IN',
                    quantity_change=stock,
                    stock_before=0,
                    stock_after=stock,
                    reference_type='PURCHASE',
                    reference_id='INIT-SEED-2026',
                    notes='Stok awal inisialisasi Sistem Farmasi MediBridge.',
                    performed_by=admin_user.id if admin_user else None,
                )
                db.session.add(tx)

        db.session.commit()
        print('Inisialisasi & seeding database PostgreSQL pharmacy_db selesai.')


if __name__ == '__main__':
    reset_flag = '--reset' in sys.argv
    init_and_seed(reset=reset_flag)
