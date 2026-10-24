<?php

declare(strict_types=1);

// Konsultasi Data - petugas desa (ADD): daftar + detail. Form ada di petugas_desa_konsultasi_data_ajukan.php.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/petugas_desa_only.php';
require_once __DIR__.'/../../app/config/koneksi.php';
require_once __DIR__.'/../functions/konsultasi_data.php';

$kdVariant = 'add';
$kdMode = 'daftar';
$kdUserId = (int) ($_SESSION['id_user'] ?? 0);
require __DIR__.'/konsultasi_data_halaman.php';
