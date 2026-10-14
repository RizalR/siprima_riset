<?php
require_once '../error_handler.php';
include '../../app/middleware/user_only.php';

$faqPeran = 'user';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FAQ &amp; Panduan - Sistem Pelayanan</title>

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/formulir_user.css">
    <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
    <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
    <link rel="stylesheet" href="css/faq.css?v=20261006-1">
</head>
<body class="faq-umum">

<div class="layout">
    <?php include __DIR__ . '/user_sidebar.php'; ?>

    <main class="main">
        <header class="header user-general-header">
            <?php
            require_once __DIR__ . '/user_header_brand.php';
            render_user_header_brand(
                'FAQ & Panduan',
                'Cara pengajuan dan informasi administrasi kependudukan'
            );
            ?>
            <div class="user-info">
                <span>Hai, <?= htmlspecialchars((string)($_SESSION['nama'] ?? 'Pengguna'), ENT_QUOTES, 'UTF-8') ?></span>
                <button class="logout" id="logoutBtn2">Logout</button>
            </div>
        </header>

        <section class="content">
            <?php include __DIR__ . '/faq_konten.php'; ?>
        </section>
    </main>
</div>

<?php include __DIR__ . '/mobile_bottom_nav.php'; ?>

<!-- Modal Logout -->
<div class="modal-overlay" id="logoutModal">
    <div class="modal-box">
        <h3><i class="fas fa-sign-out-alt"></i> Konfirmasi Logout</h3>
        <p>Apakah Anda yakin ingin logout?</p>
        <div class="modal-actions">
            <button id="confirmLogout" class="btn-save">Ya, Logout</button>
            <button id="cancelLogout" class="btn-cancel">Batal</button>
        </div>
    </div>
</div>

<script>
(function () {
    const logoutModal = document.getElementById('logoutModal');
    const show = function () { logoutModal.classList.add('show'); document.body.style.overflow = 'hidden'; };
    const hide = function () { logoutModal.classList.remove('show'); document.body.style.overflow = ''; };
    document.getElementById('logoutBtn')?.addEventListener('click', show);
    document.getElementById('logoutBtn2')?.addEventListener('click', show);
    document.getElementById('confirmLogout')?.addEventListener('click', function () { window.location.href = '../logout.php'; });
    document.getElementById('cancelLogout')?.addEventListener('click', hide);
    logoutModal?.addEventListener('click', function (event) { if (event.target === logoutModal) hide(); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') hide(); });
})();
</script>

<?php include __DIR__ . '/ai_chat_widget.php'; ?>
</body>
</html>
