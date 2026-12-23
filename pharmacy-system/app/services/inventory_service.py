"""Layanan manajemen inventaris dengan transaksi database & row-level locking (FOR UPDATE)."""
from datetime import date
from sqlalchemy import select
from app import db
from app.models.models import PharmacyDrug, InventoryBatch, InventoryTransaction


class InsufficientStockError(Exception):
    def __init__(self, message: str, unavailable_items: list[dict] | None = None):
        super().__init__(message)
        self.unavailable_items = unavailable_items or []


def adjust_stock_locked(
    drug_id: int,
    transaction_type: str,
    quantity: int,
    notes: str = '',
    performed_by: int | None = None,
    reference_type: str = 'MANUAL',
    reference_id: str | None = None,
    batch_number: str | None = None,
    expiry_date: date | None = None,
    supplier: str | None = None,
) -> InventoryTransaction:
    """Memperbarui stok obat secara aman menggunakan row-level locking SELECT ... FOR UPDATE."""
    if transaction_type not in ('IN', 'OUT', 'ADJUSTMENT'):
        raise ValueError('Tipe transaksi tidak valid.')

    # Row-level lock pada baris pharmacy_drugs di PostgreSQL
    drug = db.session.execute(
        select(PharmacyDrug).where(PharmacyDrug.id == drug_id).with_for_update()
    ).scalar_one_or_none()
    if not drug:
        raise ValueError('Master obat tidak ditemukan.')

    stock_before = drug.stock

    if transaction_type == 'IN':
        if quantity <= 0:
            raise ValueError('Jumlah stok masuk harus lebih besar dari 0.')
        delta = quantity
        stock_after = stock_before + delta
    elif transaction_type == 'OUT':
        if quantity <= 0:
            raise ValueError('Jumlah stok keluar harus lebih besar dari 0.')
        if stock_before < quantity:
            raise InsufficientStockError(
                f'Stok {drug.drug_name} tidak mencukupi (tersedia {stock_before}, diminta {quantity}).'
            )
        delta = -quantity
        stock_after = stock_before - quantity
    else:  # ADJUSTMENT -> quantity adalah nilai stok baru
        if quantity < 0:
            raise ValueError('Stok penyesuaian tidak boleh negatif.')
        delta = quantity - stock_before
        stock_after = quantity

    batch_id = None
    if transaction_type == 'IN' and batch_number:
        batch = InventoryBatch.query.filter_by(drug_id=drug.id, batch_number=batch_number).first()
        if batch:
            batch.quantity += quantity
            if expiry_date:
                batch.expiry_date = expiry_date
        else:
            batch = InventoryBatch(
                drug_id=drug.id,
                batch_number=batch_number,
                quantity=quantity,
                expiry_date=expiry_date or drug.expiry_date,
                received_date=date.today(),
                supplier=supplier or '',
            )
            db.session.add(batch)
            db.session.flush()
        batch_id = batch.id
        if expiry_date and expiry_date > drug.expiry_date:
            drug.expiry_date = expiry_date

    drug.stock = stock_after
    tx = InventoryTransaction(
        drug_id=drug.id,
        batch_id=batch_id,
        transaction_type=transaction_type,
        quantity_change=delta,
        stock_before=stock_before,
        stock_after=stock_after,
        reference_type=reference_type,
        reference_id=reference_id,
        notes=notes,
        performed_by=performed_by,
    )
    db.session.add(tx)
    db.session.commit()
    return tx


def check_inventory_codes(code_qty_pairs: list[tuple[str, int]]) -> dict:
    """Memeriksa ketersediaan stok aktual pada PostgreSQL berdasarkan daftar (pharmacy_drug_code, qty)."""
    codes = [c for c, _ in code_qty_pairs]
    drugs = PharmacyDrug.query.filter(
        PharmacyDrug.pharmacy_drug_code.in_(codes),
        PharmacyDrug.is_active.is_(True),
    ).all()
    by_code = {d.pharmacy_drug_code: d for d in drugs}

    results = []
    available_all = True
    for code, req_qty in code_qty_pairs:
        d = by_code.get(code)
        if not d:
            available_all = False
            results.append({
                'pharmacy_drug_code': code,
                'found': False,
                'drug_name': None,
                'requested_quantity': req_qty,
                'available_stock': 0,
                'sufficient': False,
                'reason': 'Kode obat tidak ditemukan atau nonaktif di master Farmasi.',
            })
        else:
            sufficient = d.stock >= req_qty and not d.is_expired
            if not sufficient:
                available_all = False
            results.append({
                'pharmacy_drug_code': d.pharmacy_drug_code,
                'found': True,
                'drug_name': d.drug_name,
                'unit': d.unit.name if d.unit else '',
                'requested_quantity': req_qty,
                'available_stock': d.stock,
                'min_stock': d.min_stock,
                'is_expired': d.is_expired,
                'sufficient': sufficient,
                'reason': 'Obat sudah kedaluwarsa' if d.is_expired else ('' if sufficient else 'Stok tidak mencukupi'),
            })

    return {
        'success': True,
        'available_all': available_all,
        'items': results,
    }
