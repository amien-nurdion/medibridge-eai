import os
from dotenv import load_dotenv

BASE_DIR = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
load_dotenv(os.path.join(BASE_DIR, '.env'))


class Config:
    SECRET_KEY = os.getenv('FLASK_SECRET_KEY', 'dev-pharmacy-secret-key')
    SQLALCHEMY_DATABASE_URI = os.getenv(
        'DATABASE_URL',
        'postgresql+psycopg://postgres:postgres@127.0.0.1:5432/pharmacy_db',
    )
    SQLALCHEMY_TRACK_MODIFICATIONS = False
    SQLALCHEMY_ENGINE_OPTIONS = {
        'pool_pre_ping': True,
    }
    SESSION_COOKIE_HTTPONLY = True
    SESSION_COOKIE_SAMESITE = 'Lax'

    PHARMACY_API_KEY = os.getenv('PHARMACY_API_KEY', '')
    MIDDLEWARE_WEBHOOK_URL = os.getenv(
        'MIDDLEWARE_WEBHOOK_URL',
        'http://127.0.0.1/medibridge-eai/integration-middleware/api/router.php?route=/integration/api/v1/webhooks/pharmacy-status',
    )
    MIDDLEWARE_WEBHOOK_API_KEY = os.getenv('MIDDLEWARE_WEBHOOK_API_KEY', '')
    WEBHOOK_TIMEOUT_SECONDS = int(os.getenv('WEBHOOK_TIMEOUT_SECONDS', '8'))
