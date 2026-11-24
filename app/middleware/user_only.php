<?php
require_once '../../public/error_handler.php';
require_once __DIR__ . '/service_submission.php';
require_once __DIR__ . '/../config/koneksi.php';
siprima_auth_guard($koneksi);

if (empty($_SESSION['id_user'])) {
    header('Location: ../login.php?error=session_expired');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'user') {
    echo "<script>alert('Akses ditolak! Halaman khusus user'); window.location='../index.php';</script>";
    exit;
}

service_hours_register_notice();
?>
