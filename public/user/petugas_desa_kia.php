<?php
// Pengajuan KIA - petugas desa (ADD) untuk warga desanya. Form bersama: kia_form_halaman.php.
require_once '../error_handler.php';
include '../../app/middleware/petugas_desa_only.php';
service_hours_guard_submission(false);
require_once __DIR__ . '/../../app/config/layanan_aktif.php';
layanan_aktif_guard('add', 'kia');
include '../../app/config/koneksi.php';

$kiaPintu = 'add';
$kiaEdit = false;
require __DIR__ . '/kia_form_halaman.php';
