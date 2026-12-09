<?php
// Perbaiki & ajukan ulang KIA - pemohon umum (LINE). Form bersama: kia_form_halaman.php.
require_once '../error_handler.php';
include '../../app/middleware/user_only.php';
service_hours_guard_submission(false);
include '../../app/config/koneksi.php';

$kiaPintu = 'line';
$kiaEdit = true;
require __DIR__ . '/kia_form_halaman.php';
