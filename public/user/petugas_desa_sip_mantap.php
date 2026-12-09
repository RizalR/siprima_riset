<?php

declare(strict_types=1);

// SIP MANTAP - petugas desa (ADD): daftar + detail laporan milik sendiri. Form ada di petugas_desa_sip_mantap_ajukan.php.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/petugas_desa_only.php';
require_once __DIR__.'/../../app/config/koneksi.php';
require_once __DIR__.'/../functions/sip_mantap.php';

$smVariant = 'add';
$smUserId = (int) ($_SESSION['id_user'] ?? 0);
require __DIR__.'/sip_mantap_status_halaman.php';
