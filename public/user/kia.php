<?php
// Pengajuan KIA - pemohon umum (LINE). Form bersama: kia_form_halaman.php.
require_once '../error_handler.php';
include '../../app/middleware/user_only.php';
service_hours_guard_submission(false);
require_once __DIR__ . '/../../app/config/layanan_aktif.php';
layanan_aktif_guard('umum', 'kia');
include '../../app/config/koneksi.php';

$kiaPintu = 'line';
$kiaEdit = false;
require __DIR__ . '/kia_form_halaman.php';
