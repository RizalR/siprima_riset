<?php
require_once '../error_handler.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: same-origin');

function ai_chat_json_response(bool $success, string $answer, int $statusCode = 200, array $links = []): void
{
    http_response_code($statusCode);
    echo json_encode([
        'success' => $success,
        'answer' => $answer,
        'links' => $links
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$role = (string)($_SESSION['role'] ?? '');
if (!in_array($role, ['user', 'petugas_desa'], true) || empty($_SESSION['id_user'])) {
    ai_chat_json_response(false, 'Sesi login tidak valid. Silakan login ulang.', 403);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ai_chat_json_response(false, 'Metode request tidak didukung.', 405);
}

$contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > 2048) {
    ai_chat_json_response(false, 'Pertanyaan terlalu panjang. Ringkas pertanyaan lalu coba lagi.', 413);
}

$now = time();
$rateWindowSeconds = 60;
$rateLimit = 20;
$rate = $_SESSION['ai_chat_rate'] ?? ['window_start' => $now, 'count' => 0];
if (!is_array($rate) || (($now - (int)($rate['window_start'] ?? 0)) >= $rateWindowSeconds)) {
    $rate = ['window_start' => $now, 'count' => 0];
}
$rate['count'] = (int)($rate['count'] ?? 0) + 1;
$_SESSION['ai_chat_rate'] = $rate;

if ($rate['count'] > $rateLimit) {
    ai_chat_json_response(false, 'Terlalu banyak pertanyaan dalam waktu singkat. Tunggu sebentar lalu coba lagi.', 429);
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody, true);
if (!is_array($payload) || json_last_error() !== JSON_ERROR_NONE) {
    ai_chat_json_response(false, 'Format pertanyaan tidak valid.', 400);
}

$message = trim((string)($payload['message'] ?? ''));
$message = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $message);

if ($message === '') {
    ai_chat_json_response(false, 'Silakan tulis pertanyaan terlebih dahulu.', 400);
}

$messageLength = function_exists('mb_strlen') ? mb_strlen($message, 'UTF-8') : strlen($message);
if ($messageLength > 500) {
    ai_chat_json_response(false, 'Pertanyaan terlalu panjang. Maksimal 500 karakter.', 400);
}

$normalized = function_exists('mb_strtolower') ? mb_strtolower($message, 'UTF-8') : strtolower($message);
$normalized = preg_replace('/\s+/', ' ', $normalized);

$containsAny = static function (array $keywords) use ($normalized): bool {
    foreach ($keywords as $keyword) {
        if (strpos($normalized, $keyword) !== false) {
            return true;
        }
    }
    return false;
};

$isPetugasDesa = $role === 'petugas_desa';
$menuAjukan = $isPetugasDesa ? 'Petugas Desa > Ajukan Permohonan' : 'Ajukan Permohonan';
$menuStatus = $isPetugasDesa ? 'Petugas Desa > Status Permohonan' : 'Status Permohonan';
$statusUrl = $isPetugasDesa ? 'petugas_desa_status_permohonan.php' : 'status_permohonan.php';
$menuProfil = $isPetugasDesa ? 'Petugas Desa > Profil' : 'Profil';

$answer = $isPetugasDesa
    ? 'Saya bisa membantu panduan penggunaan menu petugas desa. Coba tanyakan tentang ajukan permohonan, cek status, edit permohonan ditolak, laporan peristiwa, formulir kependudukan, upload dokumen, atau profil akun.'
    : 'Saya AsPrima, asisten SIPRIMA chat AI yang membantu penggunaan website. Coba tanyakan tentang cara ajukan permohonan, cek status, edit permohonan yang ditolak, upload dokumen, atau profil akun.';
$links = [];

if ($containsAny(['kendala', 'konsultasi', 'hubungi petugas', 'hubungi admin', 'whatsapp', 'nomor bantuan', 'bantuan langsung'])) {
    $answer = 'Jika ada kendala dan ingin konsultasi, silakan hubungi WhatsApp 081243425557 melalui tombol di bawah ini.';
    $links[] = [
        'label' => 'Konsultasi via WhatsApp',
        'url' => 'https://api.whatsapp.com/send?phone=6281243425557&text=Halo%2C%20saya%20ingin%20konsultasi%20terkait%20layanan%20SI%20PRIMA.',
    ];
} elseif ($containsAny(['status selesai', 'permohonan selesai', 'sudah selesai', 'dokumen belum ada', 'dokumen belum masuk', 'belum ada di email'])) {
    $answer = 'Saat status permohonan Selesai, tunggu proses verifikasi Kepala Bidang dan sertifikasi Kepala Dinas selama kurang lebih 30 menit. Setelah itu, periksa email dari SIAK Online DITJEN Dukcapil KEMENDAGRI. Jika dokumen belum masuk ke email, silakan lakukan konfirmasi melalui menu ' . $menuStatus . '.';
    $links[] = [
        'label' => 'Buka Status Permohonan',
        'url' => $statusUrl,
    ];
} elseif ($containsAny(['status', 'cek permohonan', 'proses', 'diproses', 'selesai'])) {
    $answer = 'Untuk cek status, buka menu ' . $menuStatus . '. Di sana Anda bisa melihat status Diajukan, Diproses, Ditolak, atau Selesai. Jika ada tombol edit pada permohonan yang ditolak, buka tombol itu untuk memperbaiki data.';
} elseif ($containsAny(['ditolak', 'tolak', 'alasan', 'ajukan kembali', 'perbaiki'])) {
    $answer = 'Jika permohonan ditolak, buka ' . $menuStatus . ' lalu lihat alasan penolakan. Klik tombol edit pada permohonan tersebut, perbaiki data atau dokumen sesuai alasan, lalu tekan Perbarui dan Ajukan Kembali.';
} elseif ($containsAny(['dokumen', 'upload', 'unggah', 'file', 'foto', 'gambar', 'jpg', 'png'])) {
    $answer = 'Dokumen diunggah pada form permohonan atau form edit. Gunakan format JPG, JPEG, PNG, atau GIF sesuai petunjuk halaman. Jika ukuran file terlalu besar, kompres gambar terlebih dahulu lalu upload ulang.';
} elseif ($containsAny(['akta kelahiran', 'kelahiran', 'bayi'])) {
    $answer = 'Untuk Akta Kelahiran, buka ' . $menuAjukan . ' lalu pilih Akta Kelahiran. Isi data bayi, orang tua, saksi, dan upload dokumen wajib seperti formulir kelahiran, surat keterangan lahir, buku nikah atau dokumen perkawinan, foto selfie, serta KK atau suket kehilangan KK.';
} elseif ($containsAny(['akta kematian', 'kematian', 'meninggal'])) {
    $answer = 'Untuk Akta Kematian, buka ' . $menuAjukan . ' lalu pilih Akta Kematian. Isi data pemohon dan data yang meninggal, kemudian upload dokumen pendukung sesuai petunjuk pada halaman.';
} elseif ($containsAny(['kartu keluarga', 'kk', 'keluarga'])) {
    $answer = 'Untuk pengajuan Kartu Keluarga, buka ' . $menuAjukan . ' lalu pilih Kartu Keluarga. Isi data kepala keluarga dan anggota keluarga, lalu unggah formulir serta dokumen pendukung yang diminta.';
} elseif ($containsAny(['pindah alamat', 'pindah keluar', 'surat pindah'])) {
    $answer = 'Untuk Pindah Alamat, buka ' . $menuAjukan . ' lalu pilih Pindah Alamat. Isi alamat asal dan tujuan sesuai form, lengkapi data keluarga yang pindah, lalu upload dokumen wajib.';
} elseif ($containsAny(['pindah online', 'pindah masuk'])) {
    $answer = 'Untuk Pindah Masuk atau Pindah Online, buka ' . $menuAjukan . ' lalu pilih layanan pindah online. Lengkapi data daerah asal, daerah tujuan, dan dokumen pendukung sesuai petunjuk.';
} elseif ($isPetugasDesa && $containsAny(['laporan peristiwa', 'lapor peristiwa', 'laporan', 'peristiwa'])) {
    $answer = 'Untuk membuat atau melihat laporan peristiwa, buka menu Petugas Desa > Laporan Peristiwa. Gunakan menu itu untuk mencatat laporan warga dan melihat detail laporan yang sudah dibuat.';
} elseif ($isPetugasDesa && $containsAny(['formulir', 'formulir kependudukan', 'blanko'])) {
    $answer = 'Untuk mengakses formulir kependudukan, buka menu Petugas Desa > Formulir Kependudukan. Pilih formulir sesuai kebutuhan layanan, lalu ikuti petunjuk yang tersedia pada halaman.';
} elseif ($containsAny(['profil', 'akun', 'password', 'kata sandi', 'no hp', 'email'])) {
    $answer = 'Untuk mengubah data akun, buka menu ' . $menuProfil . '. Di halaman itu Anda bisa memperbarui data kontak atau mengganti password jika fitur tersedia untuk akun Anda.';
} elseif ($containsAny(['logout', 'keluar'])) {
    $answer = 'Untuk keluar dari aplikasi, tekan menu Logout lalu konfirmasi. Pastikan data yang sedang diisi sudah tersimpan atau dikirim sebelum logout.';
} elseif ($containsAny(['halo', 'hai', 'assalam', 'selamat'])) {
    $answer = $isPetugasDesa
        ? 'Halo. Silakan tanyakan kendala penggunaan menu petugas desa, misalnya ajukan permohonan warga, cek status, memperbaiki permohonan ditolak, laporan peristiwa, formulir, atau upload dokumen.'
        : 'Halo. Silakan tanyakan kendala penggunaan SI PRIMA, misalnya cara ajukan permohonan, cek status, memperbaiki permohonan ditolak, atau upload dokumen.';
}

ai_chat_json_response(true, $answer, 200, $links);
