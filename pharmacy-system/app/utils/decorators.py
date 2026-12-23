from functools import wraps
from flask import session, redirect, url_for, flash, jsonify
from app.models.models import User
from app.utils.security import verify_pharmacy_api_key, verify_csrf


def get_current_user():
    uid = session.get('pharmacy_user_id')
    if not uid:
        return None
    return User.query.filter_by(id=uid, is_active=True).first()


def login_required(fn):
    @wraps(fn)
    def wrapper(*args, **kwargs):
        if not get_current_user():
            flash('Silakan login terlebih dahulu untuk mengakses Sistem Farmasi.', 'warning')
            return redirect(url_for('auth.login'))
        return fn(*args, **kwargs)
    return wrapper


def role_required(*roles):
    def decorator(fn):
        @wraps(fn)
        def wrapper(*args, **kwargs):
            user = get_current_user()
            if not user:
                flash('Silakan login terlebih dahulu.', 'warning')
                return redirect(url_for('auth.login'))
            if user.role not in roles:
                flash('Akses ditolak: peran Anda tidak memiliki izin untuk halaman ini.', 'danger')
                return redirect(url_for('web.dashboard'))
            return fn(*args, **kwargs)
        return wrapper
    return decorator


def csrf_protected(fn):
    @wraps(fn)
    def wrapper(*args, **kwargs):
        if not verify_csrf():
            flash('Permintaan ditolak: token CSRF tidak valid.', 'danger')
            return redirect(url_for('web.dashboard'))
        return fn(*args, **kwargs)
    return wrapper


def api_key_required(fn):
    @wraps(fn)
    def wrapper(*args, **kwargs):
        if not verify_pharmacy_api_key():
            return jsonify({
                'success': False,
                'error_code': 'UNAUTHORIZED',
                'message': 'API Key tidak valid atau tidak disertakan pada header X-API-KEY.',
            }), 401
        return fn(*args, **kwargs)
    return wrapper
