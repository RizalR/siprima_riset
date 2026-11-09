<?php
// Status nomor antrian tugas terakhir di sesi kiosk ini (dipanggil berkala oleh nomor.php).
require_once '../error_handler.php';
require_once '../../app/middleware/kiosk_only.php';
require_once __DIR__ . '/../functions/kiosk_qsystem.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
// Tugas yang lewat batas ditandai gagal dulu (permohonan KTP-nya ikut dibatalkan) sebelum jawaban "gagal" dikirim ke layar.
kiosk_tugas_kedaluwarsa($koneksi);
$tugas = kiosk_tugas_sesi($koneksi, $_SESSION, (int)$_SESSION['id_user']);
if ($tugas === null) {
    http_response_code(404);
    echo json_encode(['status' => 'tidak_ada']);
    exit;
}
$habis = $tugas['status'] !== 'berhasil' && ($tugas['status'] === 'gagal' || (int)$tugas['umur_detik'] > KIOSK_NOMOR_TUNGGU_DETIK);
echo json_encode([
    'status' => $tugas['status'] === 'berhasil' ? 'berhasil' : ($habis ? 'gagal' : 'menunggu'),
    'nomor' => (string)($tugas['nomor_tiket'] ?? ''),
]);
