<?php

declare(strict_types=1);

// Form pengajuan Konsultasi Data - pemohon umum (LINE), dibuka dari menu Ajukan Permohonan.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/user_only.php';
service_hours_guard_submission();
require_once __DIR__.'/../../app/config/koneksi.php';
require_once __DIR__.'/../functions/konsultasi_data.php';
require_once __DIR__.'/../../app/config/layanan_aktif.php';

$kdVariant = 'line';
$kdMode = 'ajukan';
$kdUserId = wbs_require_regular_applicant($koneksi);
layanan_aktif_guard('umum', 'konsultasi_data');
require __DIR__.'/konsultasi_data_halaman.php';
