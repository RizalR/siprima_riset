<?php
declare(strict_types=1);

// Uji Web Push tanpa jaringan maupun database: vektor resmi RFC 8291 Appendix A, roundtrip dekripsi sisi browser,
// JWT VAPID (RFC 8292), whitelist endpoint layanan push, dan kait pengiriman Selesai/Ditolak.
// Jalankan: php tests/web_push_test.php

require_once __DIR__ . '/../public/functions/web_push.php';

$failures = 0;
function cek(string $judul, bool $lulus, string $catatan = ''): void
{
    global $failures;
    if (!$lulus) $failures++;
    printf("  [%s] %s%s\n", $lulus ? ' OK ' : 'GAGAL', $judul, $catatan === '' ? '' : ' — ' . $catatan);
}

// Dekripsi seperti browser (penerima), untuk roundtrip.
function dekripsiBrowser(string $body, string $uaPrivat, string $uaPublik, string $auth): string
{
    $salt = substr($body, 0, 16);
    $idlen = ord($body[20]);
    $asPublik = substr($body, 21, $idlen);
    $sandi = substr($body, 21 + $idlen);
    $ecdh = openssl_pkey_derive(openssl_pkey_get_public(webpush_kunci_publik_pem($asPublik)),
        openssl_pkey_get_private(webpush_kunci_privat_pem($uaPrivat, $uaPublik)), 32);
    $ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\0" . $uaPublik . $asPublik, $auth);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $polos = openssl_decrypt(substr($sandi, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($sandi, -16));
    return $polos === false ? '' : rtrim($polos, "\x02\0");
}

echo "Enkripsi payload (RFC 8291 Appendix A)\n";
$d = 'webpush_b64u_dekode';
$body = webpush_enkripsi(
    'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4',
    'BTBZMqHH6r4Tts7J_aSIgg',
    $d('V2hlbiBJIGdyb3cgdXAsIEkgd2FudCB0byBiZSBhIHdhdGVybWVsb24'),
    $d('DGv6ra1nlYgDCS1FRnbzlw'),
    ['privat' => $d('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'),
     'publik' => $d('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8')]
);
$header = 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8';
$sandi = '8pfeW0KbunFT06SuDKoJH9Ql87S1QUrdirN6GcG7sFz1y1sqLgVi1VhjVkHsUoEsbI_0LpXMuGvnzQ';
cek('header (salt|rs|idlen|kunci) identik dengan RFC', substr($body, 0, 86) === $d($header));
cek('ciphertext identik byte demi byte dengan RFC', substr($body, 86) === $d($sandi));

echo "Roundtrip dengan kunci acak\n";
$ua = webpush_kunci_baru();
$uaPrivat = $ua['privat'];
$uaPublik = $ua['publik'];
$auth = random_bytes(16);
$pesan = json_encode(['title' => 'ST PRIMA: Permohonan Selesai', 'body' => 'Akta Kelahiran Anda sudah selesai.', 'url' => 'user/status_permohonan.php?detail_id=5']);
$b1 = webpush_enkripsi(webpush_b64u($uaPublik), webpush_b64u($auth), $pesan);
$b2 = webpush_enkripsi(webpush_b64u($uaPublik), webpush_b64u($auth), $pesan);
cek('browser dapat mendekripsi payload', dekripsiBrowser($b1, $uaPrivat, $uaPublik, $auth) === $pesan);
cek('salt & kunci efemeral acak per pesan', substr($b1, 0, 16) !== substr($b2, 0, 16) && substr($b1, 21, 65) !== substr($b2, 21, 65));
$gagal = false;
try { webpush_enkripsi('bukan-kunci', webpush_b64u($auth), 'x'); } catch (InvalidArgumentException $e) { $gagal = true; }
cek('kunci langganan rusak ditolak', $gagal);

echo "VAPID (RFC 8292)\n";
$k = webpush_kunci_baru();
$vapid = ['privat' => $k['privat'], 'publik' => $k['publik'], 'subjek' => 'mailto:admin@example.invalid'];
$waktu = 1_800_000_000;
$hdr = webpush_vapid_header('https://fcm.googleapis.com/fcm/send/abc:def', $vapid, $waktu);
cek('format header: vapid t=<jwt>, k=<kunci publik>', preg_match('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', $hdr, $m) === 1);
$klaim = json_decode(webpush_b64u_dekode($m[2] ?? ''), true);
cek('klaim aud = origin layanan push, exp +12 jam, sub', ($klaim['aud'] ?? '') === 'https://fcm.googleapis.com'
    && ($klaim['exp'] ?? 0) === $waktu + 43200 && ($klaim['sub'] ?? '') === 'mailto:admin@example.invalid');
cek('header JWT ES256', json_decode(webpush_b64u_dekode($m[1] ?? ''), true) === ['typ' => 'JWT', 'alg' => 'ES256']);
$mentah = webpush_b64u_dekode($m[3] ?? '');
$derUlang = static function (string $r): string {
    $int = static function (string $n): string { $n = ltrim($n, "\0"); if ($n === '' || ord($n[0]) & 0x80) $n = "\0" . $n; return "\x02" . chr(strlen($n)) . $n; };
    $isi = $int(substr($r, 0, 32)) . $int(substr($r, 32));
    return "\x30" . chr(strlen($isi)) . $isi;
};
cek('tanda tangan 64 byte r||s, sah terhadap kunci publik VAPID', strlen($mentah) === 64
    && openssl_verify($m[1] . '.' . $m[2], $derUlang($mentah), webpush_kunci_publik_pem($vapid['publik']), OPENSSL_ALGO_SHA256) === 1);
cek('k = kunci publik VAPID', webpush_b64u_dekode($m[4] ?? '') === $vapid['publik']);

echo "Whitelist endpoint (anti SSRF)\n";
foreach (['https://fcm.googleapis.com/fcm/send/x', 'https://updates.push.services.mozilla.com/wpush/v2/x',
    'https://web.push.apple.com/QK0', 'https://wns2-sg2p.notify.windows.com/w/?token=x'] as $u) {
    cek("diterima: " . parse_url($u, PHP_URL_HOST), webpush_endpoint_sah($u));
}
foreach (['http://fcm.googleapis.com/x', 'https://localhost/x', 'https://127.0.0.1/x', 'https://evil.example/x',
    'https://fcm.googleapis.com.evil.example/x', 'https://notify.windows.com.evil.example/x', 'https://user:pw@fcm.googleapis.com/x',
    'https://fcm.googleapis.com:8443/x', 'file:///etc/passwd', 'https://' . str_repeat('a', 500) . '.push.apple.com/x'] as $u) {
    cek('ditolak: ' . substr($u, 0, 50), !webpush_endpoint_sah($u));
}

echo "Kait notifikasi status\n";
$notif = (string)file_get_contents(__DIR__ . '/../public/functions/notifikasi.php');
$fungsi = substr($notif, (int)strpos($notif, 'function buatNotifikasiStatusPermohonan'), 3000);
cek('push hanya untuk selesai/ditolak, pemohon umum, di dalam try/catch', str_contains($fungsi, "in_array(\$status, ['selesai', 'ditolak'], true)")
    && str_contains($fungsi, 'webpush_pemohon_umum(') && str_contains($fungsi, 'webpush_kirim_ke_user(') && str_contains($fungsi, "error_log('WEBPUSH"));
cek('isi push tanpa nama/NIK pemohon atau subjek', !preg_match("/'body'\s*=>[^\n]*(nama_pemohon|nama_subjek|nik)/", $fungsi));

echo "\n" . ($failures === 0 ? "SEMUA PEMERIKSAAN LULUS\n" : "{$failures} PEMERIKSAAN GAGAL\n");
exit($failures === 0 ? 0 : 1);
