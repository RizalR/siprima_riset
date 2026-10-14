<?php
require_once '../error_handler.php';
include '../../app/middleware/petugas_desa_only.php';

$faqPeran = 'desa';
$nama_user = $_SESSION['nama'] ?? 'Petugas Desa';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FAQ &amp; Panduan - Petugas Desa</title>

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">

    <link rel="stylesheet" href="css/petugas_desa_formulir.css">
    <link rel="stylesheet" href="css/petugas_desa_shell.css?v=20260825-1">
    <link rel="stylesheet" href="css/faq.css?v=20261006-1">
</head>
<body class="petugas-desa-ui">

<div class="layout">
    <?php include __DIR__ . '/petugas_desa_sidebar.php'; ?>

    <div class="menu-toggle">☰</div>

    <main class="main">
        <header class="header petugas-desa-header">
            <?php
            require_once __DIR__ . '/petugas_desa_header_brand.php';
            render_petugas_desa_header_brand(
                'FAQ & Panduan',
                'Petugas Desa • Cara pengajuan dan informasi administrasi kependudukan'
            );
            ?>
            <div class="user-info">
                <span class="user-role">Petugas Desa</span>
                <span>Hai, <?= htmlspecialchars((string)$nama_user, ENT_QUOTES, 'UTF-8') ?></span>
                <button class="logout" id="logoutBtn2">Logout</button>
            </div>
        </header>

        <section class="content">
            <?php include __DIR__ . '/faq_konten.php'; ?>
        </section>
    </main>
</div>

<!-- Modal Logout -->
<div class="modal-overlay" id="logoutModal">
    <div class="modal-box">
        <h3><i class="bi bi-box-arrow-right"></i> Konfirmasi Logout</h3>
        <p>Apakah Anda yakin ingin logout dari sistem?</p>
        <div class="modal-actions">
            <button id="confirmLogout" class="btn-logout-confirm">Ya, Logout</button>
            <button id="cancelLogout" class="btn-logout-cancel">Batal</button>
        </div>
    </div>
</div>

<!-- Menu samping di HP dan modal logout memakai skrip halaman formulir petugas desa. -->
<script src="js/petugas_desa_formulir.js"></script>
<?php include __DIR__ . '/ai_chat_widget.php'; ?>
<?php include __DIR__ . '/petugas_desa_mobile_bottom_nav.php'; ?>
</body>
</html>
