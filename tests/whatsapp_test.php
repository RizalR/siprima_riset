<?php
declare(strict_types=1);

// Uji notifikasi WhatsApp tanpa jaringan maupun database: normalisasi/penyamaran nomor, validasi konfigurasi env,
// dan kait pengiriman Selesai/Ditolak di notifikasi.php. Jalankan: php tests/whatsapp_test.php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../public/functions/whatsapp.php';

$failures = 0;
function cek(string $judul, bool $lulus): void
{
    global $failures;
    if (!$lulus) $failures++;
    printf("  [%s] %s\n", $lulus ? ' OK ' : 'GAGAL', $judul);
}

echo "Normalisasi nomor\n";
cek('08xx -> 628xx', wa_normalisasi_nomor('081234567890') === '6281234567890');
cek('+62 dengan spasi/strip', wa_normalisasi_nomor('+62 812-3456-7890') === '6281234567890');
cek('8xx tanpa awalan', wa_normalisasi_nomor('81234567890') === '6281234567890');
cek('telepon rumah ditolak', wa_normalisasi_nomor('0435881234') === null);
cek('nomor luar negeri ditolak', wa_normalisasi_nomor('+60123456789') === null);
cek('terlalu pendek ditolak', wa_normalisasi_nomor('08123') === null);
cek('terlalu panjang ditolak', wa_normalisasi_nomor('0812345678901234') === null);
cek('kosong ditolak', wa_normalisasi_nomor('') === null);

echo "Penyamaran nomor\n";
cek('0812*****557', wa_samarkan_nomor('6281243425557') === '0812*****557');
cek('angka tengah tidak tampil', strpos(wa_samarkan_nomor('6281243425557'), '4342') === false);

echo "Konfigurasi\n";
$sah = ['WA_PHONE_NUMBER_ID' => '123456789012345', 'WA_ACCESS_TOKEN' => 'tok', 'WA_API_VERSION' => 'v23.0',
    'WA_TEMPLATE_SELESAI' => 'stprima_permohonan_selesai', 'WA_TEMPLATE_DITOLAK' => 'stprima_permohonan_ditolak', 'WA_TEMPLATE_LANG' => 'id'];
$pasang = function (array $env): void { foreach ($env as $k => $v) putenv($k . '=' . $v); };
$pasang(array_fill_keys(array_keys($sah), ''));
cek('mati bila env kosong', wa_konfigurasi() === null && !wa_aktif());
$pasang($sah);
cek('aktif bila env lengkap', wa_konfigurasi() !== null);
$pasang(['WA_PHONE_NUMBER_ID' => '123/../me']);
cek('phone number ID non-angka ditolak (tidak bisa membelokkan URL)', wa_konfigurasi() === null);
$pasang($sah);
$pasang(['WA_API_VERSION' => 'v23.0/../x']);
cek('versi API tidak valid ditolak', wa_konfigurasi() === null);
$pasang($sah);
$pasang(['WA_TEMPLATE_DITOLAK' => 'Nama Template']);
cek('nama template tidak valid ditolak', wa_konfigurasi() === null);
$pasang($sah);
$pasang(['WA_API_VERSION' => '', 'WA_TEMPLATE_LANG' => '']);
$cfg = wa_konfigurasi();
cek('versi & bahasa punya nilai bawaan', $cfg !== null && $cfg['versi'] === 'v23.0' && $cfg['bahasa'] === 'id');

echo "Kait notifikasi\n";
$notif = (string)file_get_contents(__DIR__ . '/../public/functions/notifikasi.php');
$fungsi = substr($notif, (int)strpos($notif, 'function buatNotifikasiStatusPermohonan'));
$fungsi = substr($fungsi, 0, (int)strpos($fungsi, "\nfunction "));
cek('dipanggil dari buatNotifikasiStatusPermohonan', strpos($fungsi, 'wa_kirim_status($koneksi, $userId, $status, $context[\'layanan\'])') !== false);
cek('hanya di blok Selesai/Ditolak', (bool)preg_match("/in_array\\(\\\$status, \\['selesai', 'ditolak'\\], true\\)\\) \\{.*wa_kirim_status/s", $fungsi));
cek('dibungkus try/catch', (bool)preg_match('/try \{\s*require_once __DIR__ \. \'\/whatsapp\.php\';.*?catch \(Throwable/s', $fungsi));

echo $failures === 0 ? "\nSemua lulus.\n" : "\n$failures uji GAGAL.\n";
exit($failures === 0 ? 0 : 1);
