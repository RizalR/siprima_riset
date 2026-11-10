<?php
declare(strict_types=1);

// Membuat pasangan kunci VAPID (P-256) untuk Web Push lalu mencetak baris .env. Hanya dari baris perintah:
//   php app/tools/buat_kunci_vapid.php
// Salin hasilnya ke app/config/.env sekali saja; kunci privat jangan dibagikan atau di-commit.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../../public/functions/web_push.php';

$kunci = webpush_kunci_baru();
echo 'WEBPUSH_VAPID_PUBLIC=' . webpush_b64u($kunci['publik']) . PHP_EOL;
echo 'WEBPUSH_VAPID_PRIVATE=' . webpush_b64u($kunci['privat']) . PHP_EOL;
echo 'WEBPUSH_SUBJECT=mailto:ganti-dengan-email-pengelola@example.com' . PHP_EOL;
