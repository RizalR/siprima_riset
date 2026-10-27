<?php
require_once '../../public/error_handler.php';
require_once __DIR__ . '/../config/koneksi.php';
siprima_auth_guard($koneksi);

if (!isset($_SESSION['id_user']) || empty($_SESSION['id_user'])) {
    header('Location: ../login_dasawisma.php?error=session_expired');
    exit;
}

if ($_SESSION['role'] !== 'petugas_dasawisma') {
    header('Location: ../unauthorized.php');
    exit;
}
