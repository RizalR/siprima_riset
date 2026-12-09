<?php

declare(strict_types=1);

// Simpan laporan SIP MANTAP dari pemohon umum (LINE). Jam layanan (24 jam) diperiksa di sm_handle_create_request.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/user_only.php';
require_once __DIR__.'/../../app/config/koneksi.php';
require_once __DIR__.'/../functions/sip_mantap.php';
require_once __DIR__.'/../../app/config/layanan_aktif.php';

$userId = wbs_require_regular_applicant($koneksi);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ! csrf_validate()) {
    http_response_code(403);
    exit('Permintaan tidak valid.');
}
// Komentar tetap terbuka walau layanan dinonaktifkan, agar laporan yang sudah masuk bisa ditindaklanjuti.
if (($_POST['action'] ?? '') === 'komentar') {
    sm_handle_komentar_request($koneksi, $userId, 'line');
}
layanan_aktif_guard('umum', 'sip_mantap');

sm_handle_create_request($koneksi, $userId, 'line');
