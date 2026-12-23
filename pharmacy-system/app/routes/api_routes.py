from flask import Blueprint, request, jsonify
from sqlalchemy import text
from app import db
from app.models.models import PharmacyPrescription
from app.schemas.validators import validate_incoming_prescription
from app.services.inventory_service import check_inventory_codes
from app.services.prescription_service import receive_prescription_from_middleware
from app.services.webhook_service import retry_pending_webhooks
from app.utils.decorators import api_key_required

api_bp = Blueprint('api', __name__, url_prefix='/api/v1')


@api_bp.route('/health', methods=['GET'])
def health():
    try:
        db.session.execute(text('SELECT 1'))
        return jsonify({'success': True, 'service': 'pharmacy-system', 'database': 'pharmacy_db (PostgreSQL)', 'status': 'UP'}), 200
    except Exception as exc:
        return jsonify({'success': False, 'status': 'DOWN', 'error': str(exc)}), 503


@api_bp.route('/prescriptions', methods=['POST'])
@api_key_required
def create_prescription():
    if not request.is_json:
        return jsonify({
            'success': False,
            'error_code': 'INVALID_CONTENT_TYPE',
            'message': 'Header Content-Type harus application/json.',
        }), 400

    data = request.get_json(silent=True)
    if data is None:
        return jsonify({
            'success': False,
            'error_code': 'INVALID_JSON',
            'message': 'Payload JSON tidak valid.',
        }), 400

    errors = validate_incoming_prescription(data)
    if errors:
        return jsonify({
            'success': False,
            'error_code': 'VALIDATION_ERROR',
            'message': 'Validasi data resep gagal.',
            'errors': errors,
        }), 422

    try:
        rx, is_duplicate = receive_prescription_from_middleware(data)
        all_sufficient = all(it.stock_sufficient for it in rx.items)
        response_payload = {
            'success': True,
            'duplicate': is_duplicate,
            'message': (
                'Resep sudah pernah diterima sebelumnya (idempotent replay).'
                if is_duplicate
                else 'Resep elektronik berhasil diterima oleh Sistem Farmasi.'
            ),
            'data': {
                'pharmacy_prescription_id': rx.id,
                'external_prescription_id': rx.external_prescription_id,
                'clinic_prescription_number': rx.clinic_prescription_number,
                'transaction_id': rx.transaction_id,
                'status': rx.status,
                'all_items_in_stock': all_sufficient,
                'items': [
                    {
                        'pharmacy_drug_code': it.pharmacy_drug_code,
                        'drug_name': it.drug_name,
                        'quantity': it.quantity,
                        'stock_sufficient': it.stock_sufficient,
                    }
                    for it in rx.items
                ],
            },
        }
        return jsonify(response_payload), (200 if is_duplicate else 201)
    except ValueError as exc:
        db.session.rollback()
        return jsonify({
            'success': False,
            'error_code': 'DRUG_NOT_FOUND',
            'message': str(exc),
        }), 422
    except Exception as exc:
        db.session.rollback()
        return jsonify({
            'success': False,
            'error_code': 'INTERNAL_ERROR',
            'message': f'Kesalahan internal Sistem Farmasi: {exc}',
        }), 500


@api_bp.route('/prescriptions/<int:rx_id>', methods=['GET'])
@api_key_required
def get_prescription(rx_id: int):
    rx = PharmacyPrescription.query.get(rx_id)
    if not rx:
        return jsonify({'success': False, 'error_code': 'NOT_FOUND', 'message': 'Resep tidak ditemukan.'}), 404

    return jsonify({
        'success': True,
        'data': {
            'pharmacy_prescription_id': rx.id,
            'external_prescription_id': rx.external_prescription_id,
            'clinic_prescription_number': rx.clinic_prescription_number,
            'transaction_id': rx.transaction_id,
            'patient_name': rx.patient_name,
            'medical_record_number': rx.medical_record_number,
            'doctor_name': rx.doctor_name,
            'prescription_date': rx.prescription_date.isoformat(),
            'diagnosis': rx.diagnosis,
            'status': rx.status,
            'rejection_reason': rx.rejection_reason,
            'dispensed_at': rx.dispensed_at.isoformat() if rx.dispensed_at else None,
            'items': [
                {
                    'pharmacy_drug_code': it.pharmacy_drug_code,
                    'drug_name': it.drug_name,
                    'dosage': it.dosage,
                    'quantity': it.quantity,
                    'usage_rules': it.usage_rules,
                    'current_stock': it.drug.stock if it.drug else 0,
                    'sufficient': (it.drug.stock >= it.quantity) if it.drug else False,
                }
                for it in rx.items
            ],
        },
    }), 200


@api_bp.route('/inventory/check', methods=['GET'])
@api_key_required
def inventory_check():
    """
    Integrasi Sinkron: cek stok aktual di PostgreSQL.
    Format query: ?codes=FARM-101:10,FARM-205:15 atau ?code=FARM-101&qty=10
    """
    codes_param = (request.args.get('codes') or '').strip()
    pairs: list[tuple[str, int]] = []

    if codes_param:
        for chunk in codes_param.split(','):
            chunk = chunk.strip()
            if not chunk:
                continue
            if ':' in chunk:
                c, q = chunk.split(':', 1)
                try:
                    qty = max(1, int(q.strip()))
                except ValueError:
                    return jsonify({'success': False, 'message': f'Format quantity tidak valid pada {chunk}'}), 400
                pairs.append((c.strip().upper(), qty))
            else:
                pairs.append((chunk.upper(), 1))
    elif request.args.get('code'):
        code = request.args.get('code', '').strip().upper()
        try:
            qty = max(1, int(request.args.get('qty', '1')))
        except ValueError:
            return jsonify({'success': False, 'message': 'Parameter qty harus berupa angka.'}), 400
        pairs.append((code, qty))

    if not pairs:
        return jsonify({
            'success': False,
            'error_code': 'MISSING_CODES',
            'message': 'Sertakan parameter query ?codes=FARM-101:10,FARM-205:15',
        }), 400

    result = check_inventory_codes(pairs)
    return jsonify(result), 200


@api_bp.route('/webhooks/retry', methods=['POST'])
@api_key_required
def retry_webhooks_api():
    force = request.args.get('force', 'false').lower() == 'true'
    summary = retry_pending_webhooks(force_all=force)
    return jsonify({'success': True, 'summary': summary}), 200
