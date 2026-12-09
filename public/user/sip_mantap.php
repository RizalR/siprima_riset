<?php

declare(strict_types=1);

// SIP MANTAP - pemohon umum (LINE): daftar + detail laporan milik sendiri. Form ada di sip_mantap_ajukan.php.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/user_only.php';
require_once __DIR__.'/../../app/config/koneksi.php';
require_once __DIR__.'/../functions/sip_mantap.php';

$smVariant = 'line';
$smUserId = wbs_require_regular_applicant($koneksi);
require __DIR__.'/sip_mantap_status_halaman.php';
