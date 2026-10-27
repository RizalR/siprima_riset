<div class="modal-overlay" id="logoutModal">
    <div class="modal-box">
        <h3>Konfirmasi Logout</h3>
        <p>Apakah Anda yakin ingin logout?</p>
        <div class="modal-actions">
            <button id="confirmLogout" class="btn-yes">Ya, Logout</button>
            <button id="cancelLogout" class="btn-no">Batal</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const menuToggle = document.querySelector('.menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', function () { sidebar.classList.toggle('open'); });
        document.addEventListener('click', function (event) {
            if (window.innerWidth <= 768 && !sidebar.contains(event.target) && !menuToggle.contains(event.target)) {
                sidebar.classList.remove('open');
            }
        });
    }

    const logoutModal = document.getElementById('logoutModal');
    const showLogout = function () { logoutModal.classList.add('show'); document.body.style.overflow = 'hidden'; };
    const hideLogout = function () { logoutModal.classList.remove('show'); document.body.style.overflow = ''; };
    ['logoutBtn', 'logoutBtn2'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.addEventListener('click', showLogout);
    });
    document.getElementById('confirmLogout').addEventListener('click', function () { window.location.href = '../logout.php'; });
    document.getElementById('cancelLogout').addEventListener('click', hideLogout);
    logoutModal.addEventListener('click', function (event) { if (event.target === logoutModal) hideLogout(); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') hideLogout(); });
});
</script>
<?php include __DIR__ . '/dasawisma_mobile_bottom_nav.php'; ?>
