from datetime import date, timedelta
from decimal import Decimal
from flask import Blueprint, render_template, request, redirect, url_for, flash, current_app
from sqlalchemy import func
from werkzeug.security import generate_password_hash, check_password_hash

from app import db
from app.models.models import (
    User,
    DrugCategory,
    DrugUnit,
    PharmacyDrug,
    InventoryTransaction,
    PharmacyPrescription,
    WebhookOutbox,
)
from app.services.inventory_service import adjust_stock_locked, InsufficientStockError
from app.services.prescription_service import transition_prescription_status
from app.services.webhook_service import retry_pending_webhooks
from app.utils.decorators import login_required, role_required, csrf_protected, get_current_user

web_bp = Blueprint('web', __name__)


@web_bp.route('/')
@login_required
def dashboard():
    today = date.today()
    soon = today + timedelta(days=30)

    total_drugs = PharmacyDrug.query.count()
    total_stock = db.session.query(func.coalesce(func.sum(PharmacyDrug.stock), 0)).scalar()
    low_stock_drugs = PharmacyDrug.query.filter(PharmacyDrug.stock <= PharmacyDrug.min_stock, PharmacyDrug.is_active.is_(True)).all()
    expiring_drugs = PharmacyDrug.query.filter(PharmacyDrug.expiry_date <= soon, PharmacyDrug.is_active.is_(True)).all()
    expired_count = PharmacyDrug.query.filter(PharmacyDrug.expiry_date <= today).count()

    stats = {
        'total_drugs': total_drugs,
        'total_stock': int(total_stock or 0),
        'low_stock_count': len(low_stock_drugs),
        'expired_count': expired_count,
        'rx_total': PharmacyPrescription.query.count(),
        'rx_waiting': PharmacyPrescription.query.filter(PharmacyPrescription.status.in_(['RECEIVED', 'VALIDATED'])).count(),
        'rx_processing': PharmacyPrescription.query.filter(PharmacyPrescription.status.in_(['PROCESSING', 'READY'])).count(),
        'rx_dispensed': PharmacyPrescription.query.filter_by(status='DISPENSED').count(),
        'rx_rejected': PharmacyPrescription.query.filter_by(status='REJECTED').count(),
        'webhook_pending': WebhookOutbox.query.filter(WebhookOutbox.status.in_(['PENDING', 'FAILED'])).count(),
    }

    recent_rx = PharmacyPrescription.query.order_by(PharmacyPrescription.id.desc()).limit(8).all()
    return render_template(
        'dashboard.html',
        active_page='dashboard',
        page_title='Dashboard Farmasi',
        stats=stats,
        low_stock_drugs=low_stock_drugs,
        expiring_drugs=expiring_drugs,
        recent_rx=recent_rx,
    )


# ------------------------------------------------------------------
# MASTER OBAT (FARM-xxx)
# ------------------------------------------------------------------
@web_bp.route('/drugs', methods=['GET', 'POST'])
@login_required
def drugs():
    if request.method == 'POST':
        return _handle_drug_post()

    q = (request.args.get('q') or '').strip()
    query = PharmacyDrug.query
    if q:
        like = f'%{q}%'
        query = query.filter((PharmacyDrug.pharmacy_drug_code.ilike(like)) | (PharmacyDrug.drug_name.ilike(like)))
    drug_list = query.order_by(PharmacyDrug.pharmacy_drug_code.asc()).all()

    edit_id = request.args.get('edit', type=int)
    edit_item = PharmacyDrug.query.get(edit_id) if edit_id else None

    return render_template(
        'drugs.html',
        active_page='drugs',
        page_title='Master Data Obat (Kode Farmasi)',
        drugs=drug_list,
        categories=DrugCategory.query.order_by(DrugCategory.name).all(),
        units=DrugUnit.query.order_by(DrugUnit.name).all(),
        edit_item=edit_item,
        search=q,
    )


@csrf_protected
def _handle_drug_post():
    action = request.form.get('action')
    try:
        if action == 'create':
            drug = PharmacyDrug(
                pharmacy_drug_code=request.form['pharmacy_drug_code'].strip().upper(),
                drug_name=request.form['drug_name'].strip(),
                category_id=int(request.form['category_id']),
                unit_id=int(request.form['unit_id']),
                price=Decimal(request.form.get('price') or '0'),
                stock=max(0, int(request.form.get('stock') or 0)),
                min_stock=max(0, int(request.form.get('min_stock') or 10)),
                expiry_date=date.fromisoformat(request.form['expiry_date']),
                is_active='is_active' in request.form,
            )
            db.session.add(drug)
            db.session.commit()
            flash(f'Obat {drug.pharmacy_drug_code} berhasil ditambahkan.', 'success')
        elif action == 'update':
            drug = PharmacyDrug.query.get_or_404(int(request.form['id']))
            drug.pharmacy_drug_code = request.form['pharmacy_drug_code'].strip().upper()
            drug.drug_name = request.form['drug_name'].strip()
            drug.category_id = int(request.form['category_id'])
            drug.unit_id = int(request.form['unit_id'])
            drug.price = Decimal(request.form.get('price') or '0')
            drug.min_stock = max(0, int(request.form.get('min_stock') or 10))
            drug.expiry_date = date.fromisoformat(request.form['expiry_date'])
            drug.is_active = 'is_active' in request.form
            db.session.commit()
            flash(f'Data obat {drug.pharmacy_drug_code} berhasil diperbarui.', 'success')
        elif action == 'delete':
            drug = PharmacyDrug.query.get_or_404(int(request.form['id']))
            db.session.delete(drug)
            db.session.commit()
            flash('Master obat dihapus.', 'success')
    except Exception as exc:
        db.session.rollback()
        flash(f'Gagal memproses master obat: {exc}', 'danger')
    return redirect(url_for('web.drugs'))


# ------------------------------------------------------------------
# KATEGORI OBAT
# ------------------------------------------------------------------
@web_bp.route('/categories', methods=['GET', 'POST'])
@login_required
def categories():
    if request.method == 'POST':
        return _handle_category_post()
    return render_template(
        'categories.html',
        active_page='categories',
        page_title='Kategori Obat',
        categories=DrugCategory.query.order_by(DrugCategory.id.asc()).all(),
    )


@csrf_protected
def _handle_category_post():
    action = request.form.get('action')
    try:
        if action == 'create':
            db.session.add(DrugCategory(
                code=request.form['code'].strip().upper(),
                name=request.form['name'].strip(),
                description=(request.form.get('description') or '').strip(),
            ))
            db.session.commit()
            flash('Kategori obat ditambahkan.', 'success')
        elif action == 'delete':
            obj = DrugCategory.query.get_or_404(int(request.form['id']))
            db.session.delete(obj)
            db.session.commit()
            flash('Kategori obat dihapus.', 'success')
    except Exception as exc:
        db.session.rollback()
        flash(f'Gagal memproses kategori: {exc}', 'danger')
    return redirect(url_for('web.categories'))


# ------------------------------------------------------------------
# SATUAN OBAT
# ------------------------------------------------------------------
@web_bp.route('/units', methods=['GET', 'POST'])
@login_required
def units():
    if request.method == 'POST':
        return _handle_unit_post()
    return render_template(
        'units.html',
        active_page='units',
        page_title='Satuan Obat',
        units=DrugUnit.query.order_by(DrugUnit.id.asc()).all(),
    )


@csrf_protected
def _handle_unit_post():
    action = request.form.get('action')
    try:
        if action == 'create':
            db.session.add(DrugUnit(
                code=request.form['code'].strip().upper(),
                name=request.form['name'].strip(),
                description=(request.form.get('description') or '').strip(),
            ))
            db.session.commit()
            flash('Satuan obat ditambahkan.', 'success')
        elif action == 'delete':
            obj = DrugUnit.query.get_or_404(int(request.form['id']))
            db.session.delete(obj)
            db.session.commit()
            flash('Satuan obat dihapus.', 'success')
    except Exception as exc:
        db.session.rollback()
        flash(f'Gagal memproses satuan: {exc}', 'danger')
    return redirect(url_for('web.units'))


# ------------------------------------------------------------------
# INVENTARIS & PENYESUAIAN STOK
# ------------------------------------------------------------------
@web_bp.route('/inventory', methods=['GET', 'POST'])
@login_required
def inventory():
    if request.method == 'POST':
        return _handle_inventory_adjust()

    today = date.today()
    soon = today + timedelta(days=30)
    drugs = PharmacyDrug.query.order_by(PharmacyDrug.stock.asc()).all()
    return render_template(
        'inventory.html',
        active_page='inventory',
        page_title='Inventaris & Penyesuaian Stok',
        drugs=drugs,
        today=today,
        soon=soon,
    )


@csrf_protected
def _handle_inventory_adjust():
    user = get_current_user()
    try:
        adjust_stock_locked(
            drug_id=int(request.form['drug_id']),
            transaction_type='ADJUSTMENT',
            quantity=int(request.form['new_stock']),
            notes=(request.form.get('notes') or 'Penyesuaian stok opname').strip(),
            performed_by=user.id,
        )
        flash('Penyesuaian stok berhasil disimpan dengan row-level locking.', 'success')
    except Exception as exc:
        db.session.rollback()
        flash(f'Gagal menyesuaikan stok: {exc}', 'danger')
    return redirect(url_for('web.inventory'))


# ------------------------------------------------------------------
# STOK MASUK
# ------------------------------------------------------------------
@web_bp.route('/stock-in', methods=['GET', 'POST'])
@login_required
def stock_in():
    if request.method == 'POST':
        return _handle_stock_in()

    txs = InventoryTransaction.query.filter_by(transaction_type='IN').order_by(InventoryTransaction.id.desc()).limit(30).all()
    return render_template(
        'stock_in.html',
        active_page='stock_in',
        page_title='Stok Masuk Obat',
        drugs=PharmacyDrug.query.filter_by(is_active=True).order_by(PharmacyDrug.drug_name).all(),
        transactions=txs,
    )


@csrf_protected
def _handle_stock_in():
    user = get_current_user()
    try:
        exp_str = (request.form.get('expiry_date') or '').strip()
        exp = date.fromisoformat(exp_str) if exp_str else None
        adjust_stock_locked(
            drug_id=int(request.form['drug_id']),
            transaction_type='IN',
            quantity=int(request.form['quantity']),
            notes=(request.form.get('notes') or 'Penerimaan stok obat').strip(),
            performed_by=user.id,
            reference_type='PURCHASE',
            reference_id=(request.form.get('batch_number') or '').strip() or None,
            batch_number=(request.form.get('batch_number') or '').strip() or None,
            expiry_date=exp,
            supplier=(request.form.get('supplier') or '').strip() or None,
        )
        flash('Stok masuk berhasil dicatat.', 'success')
    except Exception as exc:
        db.session.rollback()
        flash(f'Gagal mencatat stok masuk: {exc}', 'danger')
    return redirect(url_for('web.stock_in'))


# ------------------------------------------------------------------
# STOK KELUAR
# ------------------------------------------------------------------
@web_bp.route('/stock-out', methods=['GET', 'POST'])
@login_required
def stock_out():
    if request.method == 'POST':
        return _handle_stock_out()

    txs = InventoryTransaction.query.filter(
        InventoryTransaction.transaction_type.in_(['OUT', 'DISPENSE'])
    ).order_by(InventoryTransaction.id.desc()).limit(30).all()
    return render_template(
        'stock_out.html',
        active_page='stock_out',
        page_title='Stok Keluar Obat',
        drugs=PharmacyDrug.query.filter_by(is_active=True).order_by(PharmacyDrug.drug_name).all(),
        transactions=txs,
    )


@csrf_protected
def _handle_stock_out():
    user = get_current_user()
    try:
        adjust_stock_locked(
            drug_id=int(request.form['drug_id']),
            transaction_type='OUT',
            quantity=int(request.form['quantity']),
            notes=(request.form.get('notes') or 'Pengeluaran stok manual').strip(),
            performed_by=user.id,
        )
        flash('Stok keluar berhasil dicatat.', 'success')
    except InsufficientStockError as exc:
        db.session.rollback()
        flash(str(exc), 'warning')
    except Exception as exc:
        db.session.rollback()
        flash(f'Gagal mencatat stok keluar: {exc}', 'danger')
    return redirect(url_for('web.stock_out'))


# ------------------------------------------------------------------
# RESEP MASUK & PEMROSESAN RESEP
# ------------------------------------------------------------------
@web_bp.route('/prescriptions')
@login_required
def prescriptions():
    status = (request.args.get('status') or '').strip()
    query = PharmacyPrescription.query
    if status:
        query = query.filter_by(status=status)
    rows = query.order_by(PharmacyPrescription.id.desc()).all()
    return render_template(
        'prescriptions.html',
        active_page='prescriptions',
        page_title='Resep Elektronik Masuk',
        prescriptions=rows,
        filter_status=status,
    )


@web_bp.route('/processing')
@login_required
def processing_queue():
    rows = PharmacyPrescription.query.filter(
        PharmacyPrescription.status.in_(['RECEIVED', 'VALIDATED', 'PROCESSING', 'READY'])
    ).order_by(PharmacyPrescription.id.asc()).all()
    return render_template(
        'prescriptions.html',
        active_page='processing',
        page_title='Pemrosesan Resep Aktif',
        prescriptions=rows,
        filter_status='',
    )


@web_bp.route('/prescriptions/<int:rx_id>', methods=['GET', 'POST'])
@login_required
def prescription_detail(rx_id: int):
    if request.method == 'POST':
        return _handle_prescription_action(rx_id)

    rx = PharmacyPrescription.query.get_or_404(rx_id)
    webhooks = WebhookOutbox.query.filter_by(pharmacy_prescription_id=rx.id).order_by(WebhookOutbox.id.desc()).all()
    all_sufficient = all(it.drug and it.drug.stock >= it.quantity and not it.drug.is_expired for it in rx.items)
    return render_template(
        'prescription_detail.html',
        active_page='processing',
        page_title=f'Proses Resep {rx.clinic_prescription_number}',
        rx=rx,
        webhooks=webhooks,
        all_sufficient=all_sufficient,
    )


@csrf_protected
def _handle_prescription_action(rx_id: int):
    user = get_current_user()
    new_status = (request.form.get('new_status') or '').strip().upper()
    notes = (request.form.get('notes') or '').strip()
    rejection_reason = (request.form.get('rejection_reason') or '').strip()
    try:
        rx = transition_prescription_status(
            rx_id=rx_id,
            new_status=new_status,
            actor_id=user.id,
            notes=notes,
            rejection_reason=rejection_reason,
        )
        flash(f'Status resep {rx.clinic_prescription_number} diperbarui menjadi {rx.status} dan webhook status dikirim ke Middleware.', 'success')
    except InsufficientStockError as exc:
        flash(str(exc), 'danger')
    except Exception as exc:
        db.session.rollback()
        flash(f'Gagal memproses resep: {exc}', 'danger')
    return redirect(url_for('web.prescription_detail', rx_id=rx_id))


# ------------------------------------------------------------------
# RIWAYAT TRANSAKSI & WEBHOOK OUTBOX
# ------------------------------------------------------------------
@web_bp.route('/transactions', methods=['GET', 'POST'])
@login_required
def transactions():
    if request.method == 'POST':
        return _handle_webhook_retry_web()

    txs = InventoryTransaction.query.order_by(InventoryTransaction.id.desc()).limit(80).all()
    outboxes = WebhookOutbox.query.order_by(WebhookOutbox.id.desc()).limit(40).all()
    return render_template(
        'transactions.html',
        active_page='transactions',
        page_title='Riwayat Transaksi & Webhook Outbox',
        transactions=txs,
        outboxes=outboxes,
    )


@csrf_protected
def _handle_webhook_retry_web():
    summary = retry_pending_webhooks(force_all=True)
    flash(
        f"Retry webhook selesai: diproses {summary['processed']}, berhasil {summary['sent']}, gagal {summary['failed']}.",
        'success' if summary['failed'] == 0 else 'warning',
    )
    return redirect(url_for('web.transactions'))


# ------------------------------------------------------------------
# LAPORAN
# ------------------------------------------------------------------
@web_bp.route('/reports')
@login_required
def reports():
    rx_by_status = db.session.query(
        PharmacyPrescription.status, func.count(PharmacyPrescription.id)
    ).group_by(PharmacyPrescription.status).all()
    drugs = PharmacyDrug.query.order_by(PharmacyDrug.pharmacy_drug_code.asc()).all()
    return render_template(
        'reports.html',
        active_page='reports',
        page_title='Laporan Inventaris & Pelayanan Farmasi',
        rx_by_status=rx_by_status,
        drugs=drugs,
    )


# ------------------------------------------------------------------
# MANAJEMEN PENGGUNA (ADMIN_FARMASI)
# ------------------------------------------------------------------
@web_bp.route('/users', methods=['GET', 'POST'])
@role_required('ADMIN_FARMASI')
def users():
    if request.method == 'POST':
        return _handle_user_post()
    return render_template(
        'users.html',
        active_page='users',
        page_title='Manajemen Pengguna Farmasi',
        users=User.query.order_by(User.id.asc()).all(),
    )


@csrf_protected
def _handle_user_post():
    action = request.form.get('action')
    me = get_current_user()
    try:
        if action == 'create':
            pwd = request.form.get('password') or ''
            if len(pwd) < 6:
                raise ValueError('Password minimal 6 karakter.')
            db.session.add(User(
                username=request.form['username'].strip(),
                full_name=request.form['full_name'].strip(),
                email=request.form['email'].strip(),
                password_hash=generate_password_hash(pwd),
                role=request.form['role'],
                is_active='is_active' in request.form,
            ))
            db.session.commit()
            flash('Pengguna farmasi baru ditambahkan.', 'success')
        elif action == 'toggle':
            u = User.query.get_or_404(int(request.form['id']))
            if u.id == me.id:
                raise ValueError('Tidak dapat menonaktifkan akun sendiri.')
            u.is_active = not u.is_active
            db.session.commit()
            flash('Status aktif pengguna diperbarui.', 'success')
    except Exception as exc:
        db.session.rollback()
        flash(f'Gagal memproses pengguna: {exc}', 'danger')
    return redirect(url_for('web.users'))


# ------------------------------------------------------------------
# PENGATURAN
# ------------------------------------------------------------------
@web_bp.route('/settings', methods=['GET', 'POST'])
@login_required
def settings():
    user = get_current_user()
    if request.method == 'POST':
        return _handle_settings_post(user)

    return render_template(
        'settings.html',
        active_page='settings',
        page_title='Pengaturan Profil & Integrasi Farmasi',
        webhook_url=current_app.config['MIDDLEWARE_WEBHOOK_URL'],
        api_key_configured=bool(current_app.config.get('PHARMACY_API_KEY')),
        webhook_key_configured=bool(current_app.config.get('MIDDLEWARE_WEBHOOK_API_KEY')),
    )


@csrf_protected
def _handle_settings_post(user: User):
    action = request.form.get('action')
    try:
        if action == 'profile':
            user.full_name = request.form['full_name'].strip()
            user.email = request.form['email'].strip()
            db.session.commit()
            flash('Profil diperbarui.', 'success')
        elif action == 'password':
            if not check_password_hash(user.password_hash, request.form.get('old_password') or ''):
                raise ValueError('Password lama tidak sesuai.')
            new_pwd = request.form.get('new_password') or ''
            if len(new_pwd) < 6:
                raise ValueError('Password baru minimal 6 karakter.')
            user.password_hash = generate_password_hash(new_pwd)
            db.session.commit()
            flash('Password berhasil diubah.', 'success')
    except Exception as exc:
        db.session.rollback()
        flash(str(exc), 'danger')
    return redirect(url_for('web.settings'))
