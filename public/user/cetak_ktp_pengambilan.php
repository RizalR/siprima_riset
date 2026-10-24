<?php

declare(strict_types=1);

// Pilihan pengambilan KTP-el (Ambil di Kantor / COD) - pemohon umum (LINE), dibuka dari Status Permohonan.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/user_only.php';
require_once __DIR__.'/../../app/config/koneksi.php';

$ambilVariant = 'line';
$ambilUserId = (int) ($_SESSION['id_user'] ?? 0);
require __DIR__.'/cetak_ktp_pengambilan_halaman.php';
