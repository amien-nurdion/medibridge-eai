from datetime import datetime, date
from decimal import Decimal
from sqlalchemy import CheckConstraint, UniqueConstraint
from sqlalchemy.dialects.postgresql import JSONB
from app import db


class User(db.Model):
    __tablename__ = 'users'

    id = db.Column(db.Integer, primary_key=True)
    username = db.Column(db.String(50), unique=True, nullable=False)
    full_name = db.Column(db.String(120), nullable=False)
    email = db.Column(db.String(120), unique=True, nullable=False)
    password_hash = db.Column(db.String(255), nullable=False)
    role = db.Column(db.String(30), nullable=False, default='PETUGAS_FARMASI')
    is_active = db.Column(db.Boolean, nullable=False, default=True)
    created_at = db.Column(db.DateTime, nullable=False, default=datetime.now)
    updated_at = db.Column(db.DateTime, nullable=False, default=datetime.now, onupdate=datetime.now)


class DrugCategory(db.Model):
    __tablename__ = 'drug_categories'

    id = db.Column(db.Integer, primary_key=True)
    code = db.Column(db.String(30), unique=True, nullable=False)
    name = db.Column(db.String(100), unique=True, nullable=False)
    description = db.Column(db.Text)
    created_at = db.Column(db.DateTime, nullable=False, default=datetime.now)
    updated_at = db.Column(db.DateTime, nullable=False, default=datetime.now, onupdate=datetime.now)


class DrugUnit(db.Model):
    __tablename__ = 'drug_units'

    id = db.Column(db.Integer, primary_key=True)
    code = db.Column(db.String(30), unique=True, nullable=False)
    name = db.Column(db.String(60), unique=True, nullable=False)
    description = db.Column(db.Text)
    created_at = db.Column(db.DateTime, nullable=False, default=datetime.now)
    updated_at = db.Column(db.DateTime, nullable=False, default=datetime.now, onupdate=datetime.now)


class PharmacyDrug(db.Model):
    __tablename__ = 'pharmacy_drugs'
    __table_args__ = (
        CheckConstraint('stock >= 0', name='ck_pharmacy_drugs_stock_nonneg'),
        CheckConstraint('price >= 0', name='ck_pharmacy_drugs_price_nonneg'),
    )

    id = db.Column(db.Integer, primary_key=True)
    pharmacy_drug_code = db.Column(db.String(30), unique=True, nullable=False, index=True)
    drug_name = db.Column(db.String(150), nullable=False, index=True)
    category_id = db.Column(db.Integer, db.ForeignKey('drug_categories.id', ondelete='RESTRICT'), nullable=False)
    unit_id = db.Column(db.Integer, db.ForeignKey('drug_units.id', ondelete='RESTRICT'), nullable=False)
    price = db.Column(db.Numeric(12, 2), nullable=False, default=Decimal('0.00'))
    stock = db.Column(db.Integer, nullable=False, default=0)
    min_stock = db.Column(db.Integer, nullable=False, default=10)
    expiry_date = db.Column(db.Date, nullable=False)
    is_active = db.Column(db.Boolean, nullable=False, default=True)
    created_at = db.Column(db.DateTime, nullable=False, default=datetime.now)
    updated_at = db.Column(db.DateTime, nullable=False, default=datetime.now, onupdate=datetime.now)

    category = db.relationship('DrugCategory', backref='drugs')
    unit = db.relationship('DrugUnit', backref='drugs')

    @property
    def is_low_stock(self) -> bool:
        return self.stock <= self.min_stock

    @property
    def is_expired(self) -> bool:
        return self.expiry_date <= date.today()


class InventoryBatch(db.Model):
    __tablename__ = 'inventory_batches'
    __table_args__ = (
        UniqueConstraint('drug_id', 'batch_number', name='uq_batch_drug_number'),
    )

    id = db.Column(db.Integer, primary_key=True)
    drug_id = db.Column(db.Integer, db.ForeignKey('pharmacy_drugs.id', ondelete='CASCADE'), nullable=False)
    batch_number = db.Column(db.String(60), nullable=False)
    quantity = db.Column(db.Integer, nullable=False, default=0)
    expiry_date = db.Column(db.Date, nullable=False)
    received_date = db.Column(db.Date, nullable=False, default=date.today)
    supplier = db.Column(db.String(120))
    created_at = db.Column(db.DateTime, nullable=False, default=datetime.now)

    drug = db.relationship('PharmacyDrug', backref='batches')


class InventoryTransaction(db.Model):
    __tablename__ = 'inventory_transactions'

    id = db.Column(db.Integer, primary_key=True)
    drug_id = db.Column(db.Integer, db.ForeignKey('pharmacy_drugs.id', ondelete='RESTRICT'), nullable=False, index=True)
    batch_id = db.Column(db.Integer, db.ForeignKey('inventory_batches.id', ondelete='SET NULL'))
    transaction_type = db.Column(db.String(20), nullable=False)  # IN, OUT, ADJUSTMENT, DISPENSE
    quantity_change = db.Column(db.Integer, nullable=False)
    stock_before = db.Column(db.Integer, nullable=False)
    stock_after = db.Column(db.Integer, nullable=False)
    reference_type = db.Column(db.String(30), nullable=False, default='MANUAL')
    reference_id = db.Column(db.String(80))
    notes = db.Column(db.Text)
    performed_by = db.Column(db.Integer, db.ForeignKey('users.id', ondelete='SET NULL'))
    created_at = db.Column(db.DateTime, nullable=False, default=datetime.now, index=True)

    drug = db.relationship('PharmacyDrug')
    actor = db.relationship('User')


class PharmacyPrescription(db.Model):
    __tablename__ = 'pharmacy_prescriptions'

    id = db.Column(db.Integer, primary_key=True)
    external_prescription_id = db.Column(db.String(80), unique=True, nullable=False, index=True)
    clinic_prescription_number = db.Column(db.String(60), nullable=False, index=True)
    transaction_id = db.Column(db.String(80), index=True)
    patient_name = db.Column(db.String(120), nullable=False)
    medical_record_number = db.Column(db.String(40), nullable=False)
    doctor_name = db.Column(db.String(120), nullable=False)
    prescription_date = db.Column(db.Date, nullable=False)
    diagnosis = db.Column(db.String(255), nullable=False)
    doctor_notes = db.Column(db.Text)
    status = db.Column(db.String(20), nullable=False, default='RECEIVED', index=True)
    rejection_reason = db.Column(db.Text)
    processed_by = db.Column(db.Integer, db.ForeignKey('users.id', ondelete='SET NULL'))
    dispensed_at = db.Column(db.DateTime)
    created_at = db.Column(db.DateTime, nullable=False, default=datetime.now)
    updated_at = db.Column(db.DateTime, nullable=False, default=datetime.now, onupdate=datetime.now)

    items = db.relationship('PharmacyPrescriptionItem', backref='prescription', cascade='all, delete-orphan')
    histories = db.relationship('PharmacyStatusHistory', backref='prescription', cascade='all, delete-orphan', order_by='PharmacyStatusHistory.id.desc()')
    processor = db.relationship('User')


class PharmacyPrescriptionItem(db.Model):
    __tablename__ = 'pharmacy_prescription_items'

    id = db.Column(db.Integer, primary_key=True)
    pharmacy_prescription_id = db.Column(db.Integer, db.ForeignKey('pharmacy_prescriptions.id', ondelete='CASCADE'), nullable=False)
    drug_id = db.Column(db.Integer, db.ForeignKey('pharmacy_drugs.id', ondelete='RESTRICT'), nullable=False)
    pharmacy_drug_code = db.Column(db.String(30), nullable=False)
    drug_name = db.Column(db.String(150), nullable=False)
    dosage = db.Column(db.String(80))
    quantity = db.Column(db.Integer, nullable=False)
    usage_rules = db.Column(db.Text)
    stock_sufficient = db.Column(db.Boolean, nullable=False, default=True)
    created_at = db.Column(db.DateTime, nullable=False, default=datetime.now)

    drug = db.relationship('PharmacyDrug')


class PharmacyStatusHistory(db.Model):
    __tablename__ = 'pharmacy_status_histories'

    id = db.Column(db.Integer, primary_key=True)
    pharmacy_prescription_id = db.Column(db.Integer, db.ForeignKey('pharmacy_prescriptions.id', ondelete='CASCADE'), nullable=False)
    status = db.Column(db.String(20), nullable=False)
    notes = db.Column(db.Text)
    changed_by = db.Column(db.Integer, db.ForeignKey('users.id', ondelete='SET NULL'))
    created_at = db.Column(db.DateTime, nullable=False, default=datetime.now)

    actor = db.relationship('User')


class WebhookOutbox(db.Model):
    __tablename__ = 'webhook_outbox'

    id = db.Column(db.Integer, primary_key=True)
    event_id = db.Column(db.String(100), unique=True, nullable=False)
    pharmacy_prescription_id = db.Column(db.Integer, db.ForeignKey('pharmacy_prescriptions.id', ondelete='CASCADE'), nullable=False)
    external_prescription_id = db.Column(db.String(80), nullable=False)
    transaction_id = db.Column(db.String(80))
    target_url = db.Column(db.Text, nullable=False)
    payload = db.Column(JSONB, nullable=False)
    status = db.Column(db.String(20), nullable=False, default='PENDING', index=True)  # PENDING, SENT, FAILED
    attempts = db.Column(db.Integer, nullable=False, default=0)
    max_attempts = db.Column(db.Integer, nullable=False, default=5)
    next_retry_at = db.Column(db.DateTime)
    last_http_status = db.Column(db.Integer)
    last_error = db.Column(db.Text)
    created_at = db.Column(db.DateTime, nullable=False, default=datetime.now)
    sent_at = db.Column(db.DateTime)
