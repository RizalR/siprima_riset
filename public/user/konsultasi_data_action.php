<?php

declare(strict_types=1);

// Simpan pengajuan Konsultasi Data dari pemohon umum (LINE), atau komentar pada konsultasi milik sendiri.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/user_only.php';
require_once __DIR__.'/../../app/config/koneksi.php';
require_once __DIR__.'/../functions/konsultasi_data.php';
require_once __DIR__.'/../../app/config/layanan_aktif.php';

$userId = wbs_require_regular_applicant($koneksi);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ! csrf_validate()) {
    http_response_code(403);
    exit('Permintaan tidak valid.');
}
// Komentar tetap terbuka; guard aktivasi layanan hanya untuk pengajuan baru.
if (($_POST['action'] ?? '') === 'komentar') {
    kd_handle_komentar_request($koneksi, $userId, 'line');
}
layanan_aktif_guard('umum', 'konsultasi_data');

kd_handle_create_request($koneksi, $userId, 'line');
