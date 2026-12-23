"""Layanan Webhook Outbox: simpan event ke PostgreSQL dan kirim ke Integration Middleware dengan retry."""
import uuid
from datetime import datetime, timedelta
import requests
from flask import current_app
from app import db
from app.models.models import PharmacyPrescription, WebhookOutbox


def enqueue_status_webhook(rx: PharmacyPrescription, status: str, note: str = '') -> WebhookOutbox:
    event_id = f'EVT-PHARM-{rx.id}-{status}-{uuid.uuid4().hex[:8].upper()}'
    target_url = current_app.config['MIDDLEWARE_WEBHOOK_URL']
    payload = {
        'event_id': event_id,
        'external_prescription_id': rx.external_prescription_id,
        'pharmacy_prescription_id': rx.id,
        'clinic_prescription_number': rx.clinic_prescription_number,
        'transaction_id': rx.transaction_id,
        'status': status,
        'note': note or f'Status resep di Farmasi diperbarui menjadi {status}.',
        'rejection_reason': rx.rejection_reason,
        'updated_at': datetime.now().isoformat(),
    }
    outbox = WebhookOutbox(
        event_id=event_id,
        pharmacy_prescription_id=rx.id,
        external_prescription_id=rx.external_prescription_id,
        transaction_id=rx.transaction_id,
        target_url=target_url,
        payload=payload,
        status='PENDING',
        attempts=0,
        max_attempts=5,
        next_retry_at=datetime.now(),
    )
    db.session.add(outbox)
    return outbox


def dispatch_single_webhook(outbox: WebhookOutbox) -> bool:
    """Mengirim satu event dari webhook_outbox ke Middleware dengan X-API-KEY."""
    api_key = current_app.config.get('MIDDLEWARE_WEBHOOK_API_KEY', '')
    timeout = current_app.config.get('WEBHOOK_TIMEOUT_SECONDS', 8)

    outbox.attempts += 1
    try:
        resp = requests.post(
            outbox.target_url,
            json=outbox.payload,
            headers={
                'Content-Type': 'application/json',
                'X-API-KEY': api_key,
                'X-Request-ID': outbox.event_id,
            },
            timeout=timeout,
        )
        outbox.last_http_status = resp.status_code
        if 200 <= resp.status_code < 300:
            outbox.status = 'SENT'
            outbox.sent_at = datetime.now()
            outbox.last_error = None
            outbox.next_retry_at = None
            db.session.commit()
            return True
        else:
            outbox.last_error = f'HTTP {resp.status_code}: {resp.text[:300]}'
    except requests.RequestException as exc:
        outbox.last_http_status = None
        outbox.last_error = f'Gagal koneksi webhook: {str(exc)[:300]}'

    # Jadwalkan retry bertahap (exponential backoff: 15s, 30s, 60s, 120s)
    if outbox.attempts >= outbox.max_attempts:
        outbox.status = 'FAILED'
        outbox.next_retry_at = None
    else:
        backoff_seconds = 15 * (2 ** (outbox.attempts - 1))
        outbox.status = 'PENDING'
        outbox.next_retry_at = datetime.now() + timedelta(seconds=backoff_seconds)

    db.session.commit()
    return False


def retry_pending_webhooks(force_all: bool = False) -> dict:
    """Memproses ulang webhook_outbox yang gagal atau menunggu retry."""
    query = WebhookOutbox.query.filter(WebhookOutbox.status.in_(['PENDING', 'FAILED']))
    if not force_all:
        query = query.filter(
            (WebhookOutbox.next_retry_at.is_(None)) | (WebhookOutbox.next_retry_at <= datetime.now())
        )
    events = query.order_by(WebhookOutbox.id.asc()).limit(50).all()

    sent_count = 0
    failed_count = 0
    for ev in events:
        if force_all and ev.status == 'FAILED':
            ev.attempts = max(0, ev.max_attempts - 1)
        if dispatch_single_webhook(ev):
            sent_count += 1
        else:
            failed_count += 1

    return {'processed': len(events), 'sent': sent_count, 'failed': failed_count}
