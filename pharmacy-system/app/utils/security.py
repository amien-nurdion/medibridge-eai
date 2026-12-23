import hmac
import secrets
from flask import session, request, current_app


def csrf_token() -> str:
    token = session.get('_csrf_token')
    if not token:
        token = secrets.token_hex(32)
        session['_csrf_token'] = token
    return token


def verify_csrf() -> bool:
    expected = session.get('_csrf_token', '')
    provided = request.form.get('csrf_token') or request.headers.get('X-CSRF-TOKEN', '')
    return bool(expected and provided and hmac.compare_digest(expected, provided))


def verify_pharmacy_api_key() -> bool:
    expected = current_app.config.get('PHARMACY_API_KEY', '')
    provided = (request.headers.get('X-API-KEY') or '').strip()
    return bool(expected and provided and hmac.compare_digest(expected, provided))


def status_badge_info(status: str) -> tuple[str, str]:
    mapping = {
        'RECEIVED': ('primary', 'Diterima'),
        'VALIDATED': ('info text-dark', 'Divalidasi'),
        'REJECTED': ('danger', 'Ditolak'),
        'PROCESSING': ('warning text-dark', 'Disiapkan'),
        'READY': ('success', 'Siap Diserahkan'),
        'DISPENSED': ('success', 'Sudah Diserahkan'),
        'PENDING': ('warning text-dark', 'Pending'),
        'SENT': ('success', 'Terkirim'),
        'FAILED': ('danger', 'Gagal'),
    }
    return mapping.get(status, ('secondary', status))
