<?php
require_once '../../public/error_handler.php';
require_once __DIR__ . '/service_submission.php';
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    echo "<script>alert('Akses ditolak! Halaman khusus user'); window.location='home.php';</script>";
    exit;
}

service_hours_register_notice();
?>
