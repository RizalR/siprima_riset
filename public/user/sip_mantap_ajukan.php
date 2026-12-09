<?php

declare(strict_types=1);

// Form laporan SIP MANTAP - pemohon umum (LINE), dibuka dari menu Ajukan Permohonan. Buka 24 jam.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/user_only.php';
service_hours_guard_submission(false);
require_once __DIR__.'/../../app/config/koneksi.php';
require_once __DIR__.'/../functions/sip_mantap.php';
require_once __DIR__.'/../../app/config/layanan_aktif.php';

$smVariant = 'line';
$smUserId = wbs_require_regular_applicant($koneksi);
layanan_aktif_guard('umum', 'sip_mantap');
require __DIR__.'/sip_mantap_halaman.php';
