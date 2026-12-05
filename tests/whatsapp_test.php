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
cek('08 dengan strip', wa_normalisasi_nomor('0812-3456-7890') === '6281234567890');
cek('62 tanpa +', wa_normalisasi_nomor('6281234567890') === '6281234567890');
cek('spasi depan/belakang', wa_normalisasi_nomor(' 081234567890 ') === '6281234567890');
cek('08 dengan spasi', wa_normalisasi_nomor('0812 3456 7890') === '6281234567890');
cek('08 dengan titik', wa_normalisasi_nomor('0812.3456.7890') === '6281234567890');
cek('salin-tempel kontak (tanda arah & strip Unicode)', wa_normalisasi_nomor("\u{202A}+62 812\u{2011}3456\u{2011}7890\u{202C}") === '6281234567890');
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
cek('WA_PROVIDER kosong = meta', ($cfg['provider'] ?? '') === 'meta');

echo "Konfigurasi Fonnte\n";
$pasang($sah);
$pasang(['WA_PROVIDER' => 'fonnte', 'FONNTE_TOKEN' => '']);
cek('fonnte mati bila token kosong (walau env Meta lengkap)', wa_konfigurasi() === null);
$pasang(['FONNTE_TOKEN' => 'AbCd1234+xyz!']);
$cfg = wa_konfigurasi();
cek('fonnte aktif bila token sah', ($cfg['provider'] ?? '') === 'fonnte' && $cfg['token'] === 'AbCd1234+xyz!');
$pasang(['WA_PROVIDER' => ' Fonnte ']);
cek('WA_PROVIDER tidak peka huruf/spasi', (wa_konfigurasi()['provider'] ?? '') === 'fonnte');
$pasang(['WA_PROVIDER' => 'fonnte', 'FONNTE_TOKEN' => "AbCd1234\r\nX-Sisip: 1"]);
cek('token berisi baris baru ditolak (tidak bisa menyisipkan header)', wa_konfigurasi() === null);
$pasang(['FONNTE_TOKEN' => 'AbCd 1234xyz']);
cek('token berspasi ditolak', wa_konfigurasi() === null);
$pasang(['FONNTE_TOKEN' => 'abc']);
cek('token terlalu pendek ditolak', wa_konfigurasi() === null);
$pasang(['WA_PROVIDER' => 'wablas', 'FONNTE_TOKEN' => 'AbCd1234xyz']);
cek('provider tidak dikenal = mati', wa_konfigurasi() === null && !wa_aktif());
$pasang(['WA_PROVIDER' => '', 'FONNTE_TOKEN' => '']);

echo "Isi pesan Fonnte\n";
$pesan = wa_pesan_status('selesai', 'Kartu Keluarga');
cek('selesai memuat layanan & status', strpos($pesan, 'Permohonan Kartu Keluarga Anda sudah SELESAI') !== false);
cek('memakai nama ST PRIMA', strncmp($pesan, 'ST PRIMA - Disdukcapil Kab. Gorontalo', 37) === 0 && stripos($pesan, 'SI PRIMA') === false);
cek('ditolak memuat status', strpos(wa_pesan_status('ditolak', 'Akta Kelahiran'), 'Permohonan Akta Kelahiran Anda DITOLAK') !== false);
$pesan = wa_pesan_status('selesai', "KK\n\nPesan palsu");
cek('baris baru di nama layanan dirapikan', strpos($pesan, "KK Pesan palsu Anda") !== false && substr_count($pesan, "\n") === 3);
cek('nama layanan dipotong 80 karakter', strpos(wa_pesan_status('selesai', str_repeat('a', 200)), str_repeat('a', 81)) === false);

echo "Teks Selesai per layanan\n";
$pesan = wa_pesan_status('selesai', 'Cetak KTP-el');
cek('KTP-el: siap diambil, tanpa email/TTE', strpos($pesan, 'KTP-el sudah dicetak dan dapat diambil') !== false && stripos($pesan, 'email') === false && strpos($pesan, 'TTE') === false);
$pesan = wa_pesan_status('selesai', 'KIA');
cek('KIA: PDF di halaman Pengambilan KIA, tanpa email/TTE', strpos($pesan, 'PDF KIA sudah dapat diunduh di halaman Pengambilan KIA') !== false && stripos($pesan, 'email') === false && strpos($pesan, 'TTE') === false);
cek('layanan lain tetap teks TTE/email', strpos(wa_pesan_status('selesai', 'Akta Kelahiran'), 'TTE Kepala Dinas') !== false);
cek('KTP-el ditolak tetap pakai alasan', strpos(wa_pesan_status('ditolak', 'Cetak KTP-el', 'Foto buram'), 'Alasan: Foto buram') !== false);
$notifSrc = (string)file_get_contents(__DIR__ . '/../public/functions/notifikasi.php');
cek("nama layanan 'Cetak KTP-el' & 'KIA' masih ada di notifikasiLayananMap",
    strpos($notifSrc, "'tb_cetak_ktp' => ['layanan' => 'Cetak KTP-el'") !== false && strpos($notifSrc, "'tb_kia' => ['layanan' => 'KIA'") !== false);

echo "Pengaturan opt-in (lonceng & Profil)\n";
$waSrc = (string)file_get_contents(__DIR__ . '/../public/functions/whatsapp.php');
$atur = substr($waSrc, (int)strpos($waSrc, 'function wa_atur_pemohon'));
$atur = substr($atur, 0, (int)strpos($atur, "\n}\n"));
cek('wa_atur_pemohon hanya mengubah baris milik akun (WHERE id = ?)', substr_count($atur, 'WHERE id = ?') === 2 && strpos($atur, "bind_param('i', \$userId)") !== false);
$endpoint = (string)file_get_contents(__DIR__ . '/../public/user/wa_notifikasi.php');
cek('lonceng memakai wa_atur_pemohon dengan id sesi', strpos($endpoint, 'wa_atur_pemohon($koneksi, $user_id,') !== false && strpos($endpoint, "\$user_id = (int)(\$_SESSION['id_user']") !== false);
$profil = (string)file_get_contents(__DIR__ . '/../public/user/profil.php');
cek('Profil memakai wa_atur_pemohon dengan id sesi', strpos($profil, 'wa_atur_pemohon($koneksi, (int)$user_id,') !== false && strpos($profil, "\$user_id = \$_SESSION['id_user']") !== false);
cek('Profil: bagian WA hanya bila $waProfil ada', strpos($profil, '<?php if ($waProfil !== null): ?>') !== false);
cek('Profil: WA hanya untuk pemohon umum & fitur aktif', (bool)preg_match('/if \(\$canDeleteAccount\) \{.*?if \(wa_aktif\(\)\) \$waProfil = wa_status_pemohon/s', $profil));
cek('Profil: form WA memuat token CSRF', (bool)preg_match('/name="csrf_token"[^\n]*\n\s*<input type="hidden" name="action" value="wa_notifikasi">/', $profil));

$daftar = (string)file_get_contents(__DIR__ . '/../public/register.php');
cek('Pendaftaran: WA aktif otomatis setelah INSERT berhasil, dalam try/catch',
    (bool)preg_match('/if \(\$insert_stmt->execute\(\)\) \{.*?try \{.*?wa_atur_pemohon\(\$koneksi, \(int\)\$insert_stmt->insert_id, true\).*?catch \(Throwable/s', $daftar));
cek('Pendaftaran: hanya bila nomor sah', strpos($daftar, "if (wa_normalisasi_nomor(\$formData['no_hp']) !== null) wa_atur_pemohon(") !== false);
cek('Pendaftaran: keterangan WA aktif otomatis tampil di form', strpos($daftar, 'aktif otomatis ke nomor ini. Dapat dimatikan kapan saja di menu Profil') !== false);
cek('Pendaftaran: INSERT tb_users tidak memakai kolom wa_notif_at (aman sebelum migrasi)', (bool)preg_match('/INSERT INTO tb_users \([^)]*\)/', $daftar, $m) && strpos($m[0], 'wa_notif_at') === false);

echo "Alasan penolakan\n";
$pesan = wa_pesan_status('ditolak', 'Kartu Keluarga', 'Foto KK buram, NIK 7501012345670001 tidak terbaca.');
cek('alasan tampil di pesan Ditolak', strpos($pesan, "Alasan: Foto KK buram, NIK 7501********0001 tidak terbaca.") !== false);
cek('NIK asli tidak ikut terkirim', strpos($pesan, '7501012345670001') === false);
cek('NIK berspasi disamarkan', wa_samarkan_angka('NIK 7501 0123 4567 0001.') === 'NIK 7501********0001.');
cek('nomor HP disamarkan', wa_samarkan_angka('hubungi 0812-3456-7890') === 'hubungi 0812****7890');
cek('angka pendek tidak berubah', wa_samarkan_angka('RT 03 RW 02 tahun 2024, akta no 123/2020') === 'RT 03 RW 02 tahun 2024, akta no 123/2020');
$pesan = wa_pesan_status('ditolak', 'KK', str_repeat('a', 350));
cek('alasan > 300 karakter dipotong dengan …', strpos($pesan, str_repeat('a', 300) . "\u{2026}") !== false && strpos($pesan, str_repeat('a', 301)) === false);
cek('baris baru di alasan diringkas', strpos(wa_pesan_status('ditolak', 'KK', "baris 1\n\n\nbaris 2"), 'Alasan: baris 1 baris 2') !== false);
cek('alasan kosong = teks lama', strpos(wa_pesan_status('ditolak', 'KK', '  '), 'Lihat alasannya dan ajukan ulang') !== false);
cek('pesan Selesai tanpa Alasan', strpos(wa_pesan_status('selesai', 'KK', 'catatan'), 'Alasan') === false);

echo "Balasan Fonnte\n";
cek('status true = berhasil', wa_fonnte_berhasil(200, '{"status":true,"detail":"success! message in queue"}'));
cek('status false = gagal walau HTTP 200', !wa_fonnte_berhasil(200, '{"status":false,"reason":"invalid token"}'));
cek('status "true" (string) = gagal', !wa_fonnte_berhasil(200, '{"status":"true"}'));
cek('bukan JSON = gagal', !wa_fonnte_berhasil(200, '<html>error</html>'));
cek('tanpa body = gagal', !wa_fonnte_berhasil(0, null));
cek('HTTP 500 = gagal', !wa_fonnte_berhasil(500, '{"status":true}'));

echo "Kait notifikasi\n";
$notif = (string)file_get_contents(__DIR__ . '/../public/functions/notifikasi.php');
$fungsi = substr($notif, (int)strpos($notif, 'function buatNotifikasiStatusPermohonan'));
$fungsi = substr($fungsi, 0, (int)strpos($fungsi, "\nfunction "));
cek('dipanggil dari buatNotifikasiStatusPermohonan', strpos($fungsi, 'wa_kirim_status($koneksi, $userId, $status, $context[\'layanan\'], $alasan)') !== false);
cek('hanya di blok Selesai/Ditolak', (bool)preg_match("/in_array\\(\\\$status, \\['selesai', 'ditolak'\\], true\\)\\) \\{.*wa_kirim_status/s", $fungsi));
cek('dibungkus try/catch', (bool)preg_match('/try \{\s*require_once __DIR__ \. \'\/whatsapp\.php\';.*?catch \(Throwable/s', $fungsi));

echo $failures === 0 ? "\nSemua lulus.\n" : "\n$failures uji GAGAL.\n";
exit($failures === 0 ? 0 : 1);
