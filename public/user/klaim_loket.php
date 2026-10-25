<?php
declare(strict_types=1);

// Klaim "Saya sedang di kantor" dari halaman Status Permohonan (pemohon umum dan petugas desa).
// Klaim belum mengubah antrean; operator yang mengonfirmasi. CSRF sudah ditegakkan global di error_handler.php.
require_once __DIR__ . '/../error_handler.php';
require_once __DIR__ . '/../../app/middleware/user_or_petugas_desa.php';
require_once __DIR__ . '/../../app/config/koneksi.php';
require_once __DIR__ . '/../functions/antrian_permohonan.php';
require_once __DIR__ . '/../functions/permohonan_loket.php';

$kembali = ($_SESSION['role'] ?? '') === 'petugas_desa' ? 'petugas_desa_status_permohonan.php' : 'status_permohonan.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_validate()) {
    http_response_code(405);
    header('Location: ' . $kembali);
    exit;
}

$aksi = is_string($_POST['aksi'] ?? null) ? $_POST['aksi'] : '';
$tabel = permohonanLoketTabelDariJenis(is_string($_POST['jenis'] ?? null) ? $_POST['jenis'] : '');
if ($tabel === null || !in_array($aksi, ['klaim', 'batal'], true)) {
    $_SESSION['success_message'] = 'Permintaan tidak valid.';
    header('Location: ' . $kembali);
    exit;
}

[, $pesan] = permohonanLoketKlaim($koneksi, $tabel, (int)($_POST['id'] ?? 0), (int)$_SESSION['id_user'], $aksi === 'klaim');
$_SESSION['success_message'] = $pesan;
header('Location: ' . $kembali);
exit;
