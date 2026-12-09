<?php

declare(strict_types=1);

// Form laporan SIP MANTAP - petugas desa (ADD), dibuka dari menu Ajukan Permohonan. Buka 24 jam.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/petugas_desa_only.php';
service_hours_guard_submission(false);
require_once __DIR__.'/../../app/config/koneksi.php';
require_once __DIR__.'/../functions/sip_mantap.php';
require_once __DIR__.'/../../app/config/layanan_aktif.php';
layanan_aktif_guard('add', 'sip_mantap');

$smVariant = 'add';
$smUserId = (int) ($_SESSION['id_user'] ?? 0);
require __DIR__.'/sip_mantap_halaman.php';
