<?php

declare(strict_types=1);

// Form pengajuan Konsultasi Data - petugas desa (ADD), dibuka dari menu Ajukan Permohonan.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/petugas_desa_only.php';
service_hours_guard_submission();
require_once __DIR__.'/../../app/config/koneksi.php';
require_once __DIR__.'/../functions/konsultasi_data.php';
require_once __DIR__.'/../../app/config/layanan_aktif.php';
layanan_aktif_guard('add', 'konsultasi_data');

$kdVariant = 'add';
$kdMode = 'ajukan';
$kdUserId = (int) ($_SESSION['id_user'] ?? 0);
require __DIR__.'/konsultasi_data_halaman.php';
