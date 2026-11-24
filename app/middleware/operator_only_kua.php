<?php
require_once '../../public/error_handler.php';
// operator_ahlak_only.php - Middleware untuk validasi akses operator AHLak (P
require_once __DIR__ . '/../config/koneksi.php';
siprima_auth_guard($koneksi);


// 1. Cek apakah user sudah login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    error_log("❌ FAILED: User not logged in or session expired");
    header('Location: ../login_kua.php');
    exit;
}

// 2. Cek apakah user adalah operator
if ($_SESSION['role'] !== 'operator') {
    error_log("❌ FAILED: User role is " . ($_SESSION['role'] ?? 'NULL') . ", not operator");
    header('Location: ../index.php');
    exit;
}

// 3. Cek apakah operator memiliki KUA (opsional, tergantung kebutuhan)
//    Jika ingin strict, uncomment kode berikut:
/*
if (!isset($_SESSION['id_kua']) || empty($_SESSION['id_kua'])) {
    error_log("❌ FAILED: Operator has no KUA assignment");
    session_destroy();
    header('Location: ../login_kua.php?error=no_kua_assigned');
    exit;
}
*/

?>
