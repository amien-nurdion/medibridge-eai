from flask import Blueprint, render_template, request, redirect, url_for, session, flash
from werkzeug.security import check_password_hash
from app.models.models import User
from app.utils.security import verify_csrf
from app.utils.decorators import get_current_user

auth_bp = Blueprint('auth', __name__)


@auth_bp.route('/login', methods=['GET', 'POST'])
def login():
    if get_current_user():
        return redirect(url_for('web.dashboard'))

    error = None
    if request.method == 'POST':
        if not verify_csrf():
            error = 'Token CSRF tidak valid. Muat ulang halaman.'
        else:
            username = (request.form.get('username') or '').strip()
            password = request.form.get('password') or ''
            user = User.query.filter_by(username=username, is_active=True).first()
            if user and check_password_hash(user.password_hash, password):
                session.clear()
                session['pharmacy_user_id'] = user.id
                flash(f'Selamat datang, {user.full_name}.', 'success')
                return redirect(url_for('web.dashboard'))
            error = 'Username atau password salah, atau akun tidak aktif.'

    return render_template('auth/login.html', error=error)


@auth_bp.route('/logout')
def logout():
    session.clear()
    flash('Anda telah keluar dari Sistem Farmasi.', 'info')
    return redirect(url_for('auth.login'))
