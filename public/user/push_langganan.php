<?php
// Simpan/hapus langganan Web Push perangkat ini (public/assets/js/web_push.js). Hanya pemohon umum yang login.
// CSRF POST divalidasi otomatis oleh error_handler.php (header X-CSRF-Token).
require_once '../error_handler.php';
include '../../app/config/koneksi.php';
require_once __DIR__ . '/../functions/web_push.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (session_status() === PHP_SESSION_NONE) session_start();

function push_jawab(int $kode, array $isi): void
{
    http_response_code($kode);
    echo json_encode($isi);
    exit;
}

$user_id = (int)($_SESSION['id_user'] ?? 0);
if ($user_id <= 0) push_jawab(401, ['success' => false, 'message' => 'Sesi login tidak valid.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') push_jawab(405, ['success' => false]);
if (!webpush_aktif()) push_jawab(404, ['success' => false, 'message' => 'Notifikasi browser belum diaktifkan pengelola.']);
if (($_SESSION['role'] ?? '') !== 'user' || !webpush_pemohon_umum($koneksi, $user_id)) {
    push_jawab(403, ['success' => false, 'message' => 'Notifikasi browser hanya untuk pemohon umum.']);
}

$input = json_decode((string)file_get_contents('php://input', false, null, 0, 4096), true);
$aksi = is_array($input) ? (string)($input['aksi'] ?? '') : '';
$langganan = is_array($input['langganan'] ?? null) ? $input['langganan'] : [];
$endpoint = is_string($langganan['endpoint'] ?? null) ? $langganan['endpoint'] : '';
if (!webpush_endpoint_sah($endpoint)) push_jawab(422, ['success' => false, 'message' => 'Layanan push browser tidak dikenali.']);
$hash = hash('sha256', $endpoint);

if ($aksi === 'hapus') {
    $stmt = $koneksi->prepare('DELETE FROM tb_push_langganan WHERE endpoint_hash = ? AND user_id = ?');
    $stmt->bind_param('si', $hash, $user_id);
    $stmt->execute();
    $stmt->close();
    push_jawab(200, ['success' => true]);
}
if ($aksi !== 'simpan') push_jawab(422, ['success' => false, 'message' => 'Aksi tidak valid.']);

$p256dh = is_string($langganan['keys']['p256dh'] ?? null) ? $langganan['keys']['p256dh'] : '';
$auth = is_string($langganan['keys']['auth'] ?? null) ? $langganan['keys']['auth'] : '';
if (preg_match('/^[A-Za-z0-9_-]{80,100}$/D', $p256dh) !== 1 || strlen(webpush_b64u_dekode($p256dh)) !== 65
    || preg_match('/^[A-Za-z0-9_-]{16,30}$/D', $auth) !== 1 || strlen(webpush_b64u_dekode($auth)) !== 16) {
    push_jawab(422, ['success' => false, 'message' => 'Kunci langganan tidak valid.']);
}
$ua = mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')) ?? '', 0, 255, 'UTF-8');

// Endpoint yang sama dari akun lain (perangkat bersama) berpindah ke akun yang mengaktifkannya sekarang.
$stmt = $koneksi->prepare('INSERT INTO tb_push_langganan (user_id, endpoint, endpoint_hash, p256dh, auth, user_agent)
    VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth = VALUES(auth), user_agent = VALUES(user_agent)');
$stmt->bind_param('isssss', $user_id, $endpoint, $hash, $p256dh, $auth, $ua);
$ok = $stmt->execute();
$stmt->close();
push_jawab($ok ? 200 : 500, ['success' => $ok]);
