from flask import Flask
from flask_sqlalchemy import SQLAlchemy
from config.settings import Config

db = SQLAlchemy()


def create_app(config_object=Config):
    app = Flask(
        __name__,
        template_folder='../templates',
        static_folder='../static',
    )
    app.config.from_object(config_object)

    db.init_app(app)

    from app.utils.security import csrf_token, status_badge_info
    from app.utils.decorators import get_current_user

    @app.context_processor
    def inject_globals():
        return {
            'csrf_token': csrf_token,
            'current_user': get_current_user(),
            'status_badge_info': status_badge_info,
        }

    from app.routes.auth_routes import auth_bp
    from app.routes.web_routes import web_bp
    from app.routes.api_routes import api_bp

    app.register_blueprint(auth_bp)
    app.register_blueprint(web_bp)
    app.register_blueprint(api_bp)

    return app
