<?php

declare(strict_types=1);

// Unduhan berkas Konsultasi Data: hanya pemilik konsultasi (pemohon umum / petugas desa)
// atau operator kecamatan yang bertugas di kecamatan terkait.
require_once __DIR__.'/error_handler.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__.'/functions/konsultasi_data.php';

$fileId = (int) ($_GET['id'] ?? 0);
$userId = (int) ($_SESSION['id_user'] ?? 0);
$role = (string) ($_SESSION['role'] ?? '');
if ($fileId <= 0 || $userId <= 0 || ! in_array($role, ['user', 'petugas_desa', 'operator'], true)) {
    http_response_code(403);
    exit('Akses ditolak.');
}

require_once __DIR__.'/../app/config/koneksi.php';
siprima_auth_guard($koneksi);

$stmt = $koneksi->prepare('SELECT l.*,k.id_user,k.id_kecamatan FROM tb_konsultasi_lampiran l INNER JOIN tb_konsultasi_data k ON k.id=l.konsultasi_id WHERE l.id=? LIMIT 1');
if (! $stmt) {
    http_response_code(503);
    exit('Berkas belum tersedia.');
}
$stmt->bind_param('i', $fileId);
$stmt->execute();
$file = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (! $file) {
    http_response_code(404);
    exit('Berkas tidak ditemukan.');
}

if ($role === 'operator') {
    $allowed = in_array((int) $file['id_kecamatan'], kd_operator_kecamatan_ids(), true);
} else {
    if ($role === 'user') {
        wbs_require_regular_applicant($koneksi);
    }
    $allowed = (int) $file['id_user'] === $userId;
}
if (! $allowed) {
    http_response_code(403);
    exit('Akses berkas ditolak.');
}

$storageRoot = realpath(kd_storage_root());
$absolutePath = realpath(dirname(__DIR__).DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $file['file_path']));
if (! $storageRoot || ! $absolutePath || ! str_starts_with($absolutePath, $storageRoot.DIRECTORY_SEPARATOR) || ! is_file($absolutePath)) {
    http_response_code(404);
    exit('Berkas tidak ditemukan.');
}

$mime = upload_security_detect_mime($absolutePath);
if (! in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
    http_response_code(404);
    exit('Berkas tidak ditemukan.');
}
$original = basename(str_replace(["\0", "\r", "\n"], '', (string) $file['original_name']));
// ?inline=1 = pratinjau di modal halaman SIPRIMA sendiri (boleh di-frame same-origin). Tanpa sandbox agar
// penampil PDF bawaan browser dapat berjalan; berkas sudah divalidasi MIME (JPG/PNG/PDF) di atas.
$inline = ($_GET['inline'] ?? '') === '1';
header('Content-Type: '.$mime);
header('Content-Length: '.filesize($absolutePath));
header('Content-Disposition: '.($inline ? 'inline' : 'attachment').'; filename="berkas"; filename*=UTF-8\'\''.rawurlencode($original));
header('X-Content-Type-Options: nosniff');
if ($inline) {
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; frame-ancestors 'self'");
    header('X-Frame-Options: SAMEORIGIN');
} else {
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('X-Frame-Options: DENY');
}
header('Cache-Control: private, no-store, max-age=0');
readfile($absolutePath);
exit;
