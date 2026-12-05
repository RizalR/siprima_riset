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
if (!in_array($aksi, ['aktifkan', 'matikan'], true)) wa_jawab(422, ['success' => false, 'message' => 'Aksi tidak valid.']);
if ($aksi === 'aktifkan' && $pemohon['nomor'] === null) wa_jawab(422, ['success' => false, 'message' => 'Nomor HP di profil tidak valid. Perbarui nomor HP terlebih dahulu.']);
$ok = wa_atur_pemohon($koneksi, $user_id, $aksi === 'aktifkan');
wa_jawab($ok ? 200 : 500, ['success' => $ok, 'aktif' => $ok ? $aksi === 'aktifkan' : $pemohon['aktif']]);
