document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('clinicSidebar');
    const toggleBtn = document.getElementById('sidebarToggle');
    if (sidebar && toggleBtn) {
        toggleBtn.addEventListener('click', () => {
            if (window.innerWidth < 992) {
                sidebar.classList.toggle('mobile-open');
            } else {
                sidebar.classList.toggle('collapsed');
            }
        });
    }

    // Konfirmasi modal generik untuk form/tombol
    const confirmModalEl = document.getElementById('globalConfirmModal');
    let pendingForm = null;
    if (confirmModalEl && typeof bootstrap !== 'undefined') {
        const confirmModal = new bootstrap.Modal(confirmModalEl);
        const msgEl = document.getElementById('globalConfirmMessage');
        const okBtn = document.getElementById('globalConfirmOk');

        document.querySelectorAll('[data-confirm]').forEach((el) => {
            el.addEventListener('click', (ev) => {
                ev.preventDefault();
                msgEl.textContent = el.getAttribute('data-confirm') || 'Apakah Anda yakin ingin melanjutkan?';
                pendingForm = el.closest('form');
                confirmModal.show();
            });
        });

        okBtn.addEventListener('click', () => {
            if (pendingForm) {
                pendingForm.submit();
            }
            confirmModal.hide();
        });
    }
});

function showClinicToast(type, message) {
    const container = document.getElementById('clinicToastContainer');
    if (!container || typeof bootstrap === 'undefined') {
        alert(message);
        return;
    }
    const bg = type === 'success' ? 'text-bg-success'
        : type === 'danger' ? 'text-bg-danger'
        : type === 'warning' ? 'text-bg-warning'
        : 'text-bg-primary';

    const el = document.createElement('div');
    el.className = `toast align-items-center ${bg} border-0 mb-2`;
    el.setAttribute('role', 'alert');
    el.innerHTML = `
        <div class="d-flex">
            <div class="toast-body">${message}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>`;
    container.appendChild(el);
    const toast = new bootstrap.Toast(el, { delay: 4500 });
    toast.show();
    el.addEventListener('hidden.bs.toast', () => el.remove());
}

function setButtonLoading(btn, isLoading, loadingText = 'Memproses...') {
    if (!btn) return;
    if (isLoading) {
        btn.dataset.originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span>${loadingText}`;
    } else {
        btn.disabled = false;
        if (btn.dataset.originalHtml) {
            btn.innerHTML = btn.dataset.originalHtml;
        }
    }
}
