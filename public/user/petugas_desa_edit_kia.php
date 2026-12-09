<?php
// Perbaiki & ajukan ulang KIA - petugas desa (ADD). Form bersama: kia_form_halaman.php.
require_once '../error_handler.php';
include '../../app/middleware/petugas_desa_only.php';
service_hours_guard_submission(false);
include '../../app/config/koneksi.php';

$kiaPintu = 'add';
$kiaEdit = true;
require __DIR__ . '/kia_form_halaman.php';
