        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const sb = document.getElementById('mwSidebar');
    const btn = document.getElementById('mwSidebarToggle');
    if (sb && btn) {
        btn.addEventListener('click', () => {
            if (window.innerWidth < 992) sb.classList.toggle('mobile-open');
            else sb.classList.toggle('collapsed');
        });
    }
});
</script>
<?php if (!empty($extraScripts)) echo $extraScripts; ?>
</body>
</html>
