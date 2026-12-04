<?php
declare(strict_types=1);

// Endpoint popup survei & tanggapan setelah permohonan Selesai (web). Survei wajib, tidak bisa dilewati, cukup sekali
// sehari (WITA) per pengguna. Aksi: cek (saat halaman status dimuat), trigger (Sudah Masuk/unduh), submit.
// API mobile memakai jalurnya sendiri (app/Api/Interactions.php) dan tidak diubah.
require_once '../error_handler.php';
require_once '../../app/config/koneksi.php';
require_once __DIR__ . '/functions/permohonan_feedback.php';
require_once __DIR__ . '/functions/permohonan_survei.php';
if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');

function feedback_response(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data + ['csrf_token' => csrf_token()], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_validate()) {
    feedback_response(403, ['success'=>false, 'message'=>'Permintaan tidak valid.']);
}

$action = (string)($_POST['action'] ?? '');
$userId = (int)($_SESSION['id_user'] ?? 0);

// Catat tanggapan pending (sekali per permohonan & peran), lalu tentukan apakah popup dibuka: hanya untuk permohonan
// Selesai, catatan milik pengguna ini, dan pengguna belum mengisi survei hari ini.
$pemicu = static function (array $identity, string $table, int $id, string $trigger) use ($koneksi, $userId): bool {
    if ($identity['status'] !== 'selesai' || !permohonan_survei_boleh_tampil($koneksi, $userId)) return false;
    $stmt = $koneksi->prepare("INSERT IGNORE INTO tb_permohonan_feedback (source_table,permohonan_id,respondent_user_id,respondent_role,jenis_layanan,nama_pemohon,nama_subjek,trigger_type) VALUES (?,?,?,?,?,?,?,?)");
    if (!$stmt) return false;
    $stmt->bind_param('siisssss', $table, $id, $identity['user_id'], $identity['role'], $identity['layanan'], $identity['nama_pemohon'], $identity['nama_subjek'], $trigger);
    $stmt->execute();
    $stmt->close();
    $record = permohonan_feedback_get($koneksi, $table, $id, $identity['role']);
    return ($record['status'] ?? '') === 'pending' && (int)$record['respondent_user_id'] === $userId;
};
$tampilkan = static fn(string $table, int $id, array $identity): array => ['success'=>true, 'should_prompt'=>true,
    'source_table'=>$table, 'permohonan_id'=>$id, 'layanan'=>$identity['layanan'], 'nama_subjek'=>$identity['nama_subjek']];

if ($action === 'cek') {
    $next = permohonan_survei_boleh_tampil($koneksi, $userId) ? permohonan_feedback_berikutnya($koneksi, $userId) : null;
    if (!$next || !$pemicu($next[2], $next[0], $next[1], 'konfirmasi')) feedback_response(200, ['success'=>true, 'should_prompt'=>false]);
    feedback_response(200, $tampilkan($next[0], $next[1], $next[2]));
}

$sourceTable = trim((string)($_POST['source_table'] ?? ''));
$permohonanId = (int)($_POST['permohonan_id'] ?? 0);
$identity = permohonan_feedback_identity($koneksi, $sourceTable, $permohonanId);
if (!$identity) feedback_response(403, ['success'=>false, 'message'=>'Akses permohonan ditolak.']);

$role = $identity['role'];
if ($action === 'trigger') {
    $trigger = (string)($_POST['trigger_type'] ?? '');
    if (!in_array($trigger, ['konfirmasi', 'download'], true)) {
        feedback_response(422, ['success'=>false, 'message'=>'Pemicu feedback tidak valid.']);
    }
    if (!$pemicu($identity, $sourceTable, $permohonanId, $trigger)) feedback_response(200, ['success'=>true, 'should_prompt'=>false]);
    feedback_response(200, $tampilkan($sourceTable, $permohonanId, $identity));
}

if ($action === 'skip') feedback_response(422, ['success'=>false, 'message'=>'Survei wajib diisi dan tidak dapat dilewati.']);
if ($action !== 'submit') feedback_response(422, ['success'=>false, 'message'=>'Aksi tidak valid.']);

$record = permohonan_feedback_get($koneksi, $sourceTable, $permohonanId, $role);
if (!$record || $record['status'] !== 'pending' || (int)$record['respondent_user_id'] !== $userId) {
    feedback_response(200, ['success'=>true, 'saved'=>false]);
}

require_once __DIR__ . '/functions/feedback_validation.php';
try {
    // Web: bintang aplikasi & pelayanan selalu wajib; saran/pengaduan disimpan sebagai pesan tanggapan.
    $feedback = permohonan_feedback_validate(['jenis_feedback'=>'tanggapan'] + $_POST);
    $survei = permohonan_survei_validasi($_POST);
} catch (InvalidArgumentException $e) {
    feedback_response(422, ['success'=>false, 'message'=>$e->getMessage()]);
}
$type = $feedback['type'];
$ratingValue = $feedback['rating'];
$serviceRating = $feedback['service_rating'];
$message = $feedback['message'];
$transaksi = false;
try {
    if (!$koneksi->begin_transaction()) throw new RuntimeException('Transaction unavailable');
    $transaksi = true;
    $stmt = $koneksi->prepare("UPDATE tb_permohonan_feedback SET status='submitted',jenis_feedback=?,rating=?,service_rating=?,pesan=?,submitted_at=NOW(),updated_at=NOW() WHERE id=? AND status='pending'");
    if (!$stmt) throw new RuntimeException('Feedback storage unavailable');
    $stmt->bind_param('siisi', $type, $ratingValue, $serviceRating, $message, $record['id']);
    if (!$stmt->execute()) throw new RuntimeException('Feedback storage failed');
    $saved = $stmt->affected_rows > 0;
    $stmt->close();
    if ($saved) permohonan_survei_simpan($koneksi, (int)$record['id'], $userId, permohonan_survei_tanggal(), $survei);
    if (!$koneksi->commit()) throw new RuntimeException('Feedback commit failed');
    $transaksi = false;
} catch (Throwable $e) {
    if ($transaksi) $koneksi->rollback();
    if ($e->getCode() === 1062) {
        // Survei hari ini sudah terisi dari tab/perangkat lain; tanggapan ini tetap pending untuk hari berikutnya.
        feedback_response(200, ['success'=>true, 'saved'=>false, 'message'=>'Anda sudah mengisi survei hari ini. Terima kasih.']);
    }
    error_log('Survei permohonan: ' . $e->getMessage());
    feedback_response(503, ['success'=>false, 'message'=>'Survei belum dapat disimpan. Silakan coba lagi atau hubungi administrator.']);
}
feedback_response(200, ['success'=>true, 'saved'=>$saved]);
