<?php

declare(strict_types=1);

// Konsultasi Data - pemohon umum (LINE): daftar + detail. Form ada di konsultasi_data_ajukan.php.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/user_only.php';
require_once __DIR__.'/../../app/config/koneksi.php';
require_once __DIR__.'/../functions/konsultasi_data.php';

$kdVariant = 'line';
$kdMode = 'daftar';
$kdUserId = wbs_require_regular_applicant($koneksi);
require __DIR__.'/konsultasi_data_halaman.php';
