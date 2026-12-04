<?php
// Nyalakan/matikan notifikasi WhatsApp pemohon umum (tombol di notification_widget.php).
// CSRF POST divalidasi otomatis oleh error_handler.php (field csrf_token).
require_once '../error_handler.php';
include '../../app/config/koneksi.php';
require_once __DIR__ . '/../functions/whatsapp.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (session_status() === PHP_SESSION_NONE) session_start();

function wa_jawab(int $kode, array $isi): void
{
    http_response_code($kode);
    echo json_encode($isi);
    exit;
}

$user_id = (int)($_SESSION['id_user'] ?? 0);
if ($user_id <= 0) wa_jawab(401, ['success' => false, 'message' => 'Sesi login tidak valid.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') wa_jawab(405, ['success' => false]);
if (!wa_aktif()) wa_jawab(404, ['success' => false, 'message' => 'Notifikasi WhatsApp belum diaktifkan pengelola.']);
$pemohon = ($_SESSION['role'] ?? '') === 'user' ? wa_status_pemohon($koneksi, $user_id) : null;
if ($pemohon === null) wa_jawab(403, ['success' => false, 'message' => 'Notifikasi WhatsApp hanya untuk pemohon umum.']);

$aksi = (string)($_POST['aksi'] ?? '');
if ($aksi === 'aktifkan') {
    if ($pemohon['nomor'] === null) wa_jawab(422, ['success' => false, 'message' => 'Nomor HP di profil tidak valid. Perbarui nomor HP terlebih dahulu.']);
    $stmt = $koneksi->prepare('UPDATE tb_users SET wa_notif_at = NOW() WHERE id = ? AND wa_notif_at IS NULL');
} elseif ($aksi === 'matikan') {
    $stmt = $koneksi->prepare('UPDATE tb_users SET wa_notif_at = NULL WHERE id = ?');
} else {
    wa_jawab(422, ['success' => false, 'message' => 'Aksi tidak valid.']);
}
if (!$stmt) wa_jawab(500, ['success' => false, 'message' => 'Gagal menyimpan pengaturan.']);
$stmt->bind_param('i', $user_id);
$ok = $stmt->execute();
$stmt->close();
wa_jawab($ok ? 200 : 500, ['success' => $ok, 'aktif' => $ok ? $aksi === 'aktifkan' : $pemohon['aktif']]);
