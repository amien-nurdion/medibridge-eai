"""Layanan penerimaan & pemrosesan resep elektronik di Sistem Farmasi."""
from datetime import date, datetime
from sqlalchemy import select
from app import db
from app.models.models import (
    PharmacyDrug,
    PharmacyPrescription,
    PharmacyPrescriptionItem,
    PharmacyStatusHistory,
    InventoryTransaction,
)
from app.services.inventory_service import InsufficientStockError
from app.services.webhook_service import enqueue_status_webhook, dispatch_single_webhook


ALLOWED_TRANSITIONS = {
    'RECEIVED': {'VALIDATED', 'REJECTED'},
    'VALIDATED': {'PROCESSING', 'REJECTED'},
    'PROCESSING': {'READY', 'REJECTED'},
    'READY': {'DISPENSED', 'REJECTED'},
    'DISPENSED': set(),
    'REJECTED': set(),
}


def receive_prescription_from_middleware(data: dict) -> tuple[PharmacyPrescription, bool]:
    """
    Menerima resep dari Middleware secara idempotent berdasarkan external_prescription_id.
    Mengembalikan (prescription, is_duplicate).
    """
    ext_id = str(data['external_prescription_id']).strip()
    existing = PharmacyPrescription.query.filter_by(external_prescription_id=ext_id).first()
    if existing:
        return existing, True

    # Validasi seluruh kode obat terhadap master pharmacy_drugs
    missing_codes = []
    drug_map: dict[str, PharmacyDrug] = {}
    for it in data['items']:
        code = str(it['pharmacy_drug_code']).strip()
        drug = PharmacyDrug.query.filter_by(pharmacy_drug_code=code, is_active=True).first()
        if not drug:
            missing_codes.append(code)
        else:
            drug_map[code] = drug

    if missing_codes:
        raise ValueError(f'Kode obat tidak ditemukan atau nonaktif di master Farmasi: {", ".join(sorted(set(missing_codes)))}')

    rx = PharmacyPrescription(
        external_prescription_id=ext_id,
        clinic_prescription_number=str(data['clinic_prescription_number']).strip(),
        transaction_id=str(data.get('transaction_id') or '').strip() or None,
        patient_name=str(data['patient_name']).strip(),
        medical_record_number=str(data['medical_record_number']).strip(),
        doctor_name=str(data['doctor_name']).strip(),
        prescription_date=date.fromisoformat(str(data['prescription_date'])[:10]),
        diagnosis=str(data['diagnosis']).strip(),
        doctor_notes=str(data.get('doctor_notes') or '').strip(),
        status='RECEIVED',
    )
    db.session.add(rx)
    db.session.flush()

    for it in data['items']:
        code = str(it['pharmacy_drug_code']).strip()
        qty = int(it['quantity'])
        drug = drug_map[code]
        rx_item = PharmacyPrescriptionItem(
            pharmacy_prescription_id=rx.id,
            drug_id=drug.id,
            pharmacy_drug_code=drug.pharmacy_drug_code,
            drug_name=drug.drug_name,
            dosage=str(it.get('dosage') or ''),
            quantity=qty,
            usage_rules=str(it.get('usage_rules') or ''),
            stock_sufficient=(drug.stock >= qty and not drug.is_expired),
        )
        db.session.add(rx_item)

    hist = PharmacyStatusHistory(
        pharmacy_prescription_id=rx.id,
        status='RECEIVED',
        notes='Resep elektronik diterima dari Integration Middleware.',
    )
    db.session.add(hist)

    outbox = enqueue_status_webhook(rx, 'RECEIVED', 'Resep elektronik berhasil diterima Sistem Farmasi.')
    db.session.commit()

    # Coba kirim webhook segera; jika gagal tetap tersimpan di webhook_outbox untuk retry
    dispatch_single_webhook(outbox)
    return rx, False


def transition_prescription_status(
    rx_id: int,
    new_status: str,
    actor_id: int,
    notes: str = '',
    rejection_reason: str = '',
) -> PharmacyPrescription:
    """
    Memperbarui status resep.
    Khusus DISPENSED: mengunci seluruh baris obat dengan SELECT ... FOR UPDATE dalam satu transaksi.
    Jika ada satu item saja stok tidak cukup, seluruh pengurangan dibatalkan (tidak ada pengurangan parsial).
    """
    rx = db.session.execute(
        select(PharmacyPrescription).where(PharmacyPrescription.id == rx_id).with_for_update()
    ).scalar_one_or_none()
    if not rx:
        raise ValueError('Resep tidak ditemukan.')

    allowed = ALLOWED_TRANSITIONS.get(rx.status, set())
    if new_status not in allowed:
        raise ValueError(f'Transisi status dari {rx.status} ke {new_status} tidak diizinkan.')

    if new_status == 'REJECTED':
        if not rejection_reason.strip():
            raise ValueError('Alasan penolakan wajib diisi saat menolak resep.')
        rx.rejection_reason = rejection_reason.strip()

    if new_status == 'DISPENSED':
        # Kunci semua baris obat secara terurut (by drug_id) untuk mencegah deadlock & race condition
        drug_ids = sorted({it.drug_id for it in rx.items})
        locked_drugs = db.session.execute(
            select(PharmacyDrug).where(PharmacyDrug.id.in_(drug_ids)).order_by(PharmacyDrug.id.asc()).with_for_update()
        ).scalars().all()
        drugs_by_id = {d.id: d for d in locked_drugs}

        # Agregasi kebutuhan total per drug_id (antisipasi duplikasi kode obat dalam satu resep)
        needed_by_drug: dict[int, int] = {}
        for it in rx.items:
            needed_by_drug[it.drug_id] = needed_by_drug.get(it.drug_id, 0) + it.quantity

        unavailable = []
        for did, needed_qty in needed_by_drug.items():
            d = drugs_by_id.get(did)
            if not d or d.stock < needed_qty or d.is_expired:
                unavailable.append({
                    'pharmacy_drug_code': d.pharmacy_drug_code if d else str(did),
                    'drug_name': d.drug_name if d else 'Unknown',
                    'needed': needed_qty,
                    'available': d.stock if d else 0,
                    'expired': d.is_expired if d else False,
                })

        if unavailable:
            db.session.rollback()
            detail_str = '; '.join(
                f"{u['pharmacy_drug_code']} ({u['drug_name']}): butuh {u['needed']}, tersedia {u['available']}"
                + (' [KEDALUWARSA]' if u['expired'] else '')
                for u in unavailable
            )
            raise InsufficientStockError(
                f'Penyerahan dibatalkan (tidak ada pengurangan stok parsial). Item tidak mencukupi: {detail_str}',
                unavailable_items=unavailable,
            )

        # Semua item mencukupi -> kurangi stok secara atomik dalam 1 transaksi database
        for did, needed_qty in needed_by_drug.items():
            d = drugs_by_id[did]
            before = d.stock
            d.stock = before - needed_qty
            db.session.add(InventoryTransaction(
                drug_id=d.id,
                transaction_type='DISPENSE',
                quantity_change=-needed_qty,
                stock_before=before,
                stock_after=d.stock,
                reference_type='PRESCRIPTION',
                reference_id=rx.external_prescription_id,
                notes=f'Penyerahan obat resep {rx.clinic_prescription_number} (Pasien: {rx.patient_name}).',
                performed_by=actor_id,
            ))

        rx.dispensed_at = datetime.now()

    rx.status = new_status
    rx.processed_by = actor_id

    note_text = notes.strip() or (
        f'Resep ditolak: {rx.rejection_reason}' if new_status == 'REJECTED'
        else f'Status resep diperbarui menjadi {new_status}.'
    )
    db.session.add(PharmacyStatusHistory(
        pharmacy_prescription_id=rx.id,
        status=new_status,
        notes=note_text,
        changed_by=actor_id,
    ))
    outbox = enqueue_status_webhook(rx, new_status, note_text)
    db.session.commit()

    # Kirim webhook status balik ke Middleware
    dispatch_single_webhook(outbox)
    return rx
