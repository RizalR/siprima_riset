<?php
declare(strict_types=1);

// Uji kiosk kantor + nomor antrian QSystem: berkas fisik per jenis Cetak KTP-el, data pemohon kiosk, NIK tersamar,
// lencana sumber, serta pemeriksaan statis batas akses halaman kiosk dan endpoint agen. Tanpa database maupun sesi.
// Jalankan: php tests/kiosk_qsystem_test.php

require_once __DIR__ . '/../public/functions/cetak_ktp.php';
require_once __DIR__ . '/../public/functions/kiosk_qsystem.php';
require_once __DIR__ . '/../public/functions/sumber_pemohon.php';
require_once __DIR__ . '/../public/functions/antrian_permohonan.php';

$failures = 0;

function cek(string $judul, bool $lulus, string $catatan = ''): void
{
    global $failures;
    if (!$lulus) $failures++;
    printf("  [%s] %s%s\n", $lulus ? ' OK ' : 'GAGAL', $judul, $catatan === '' ? '' : ' — ' . $catatan);
}

$ktp = 'KTP-el / Surat Keterangan Hilang KTP-el dari Polsek';
$kk = 'Kartu Keluarga (bukti masih satu KK)';
$kuasa = 'Surat Kuasa (F-1.07, ditandatangani di atas materai)';

echo "Berkas fisik di loket (4 kombinasi jenis)\n";
$b = siprima_cetak_ktp_berkas_fisik('milik_sendiri', false, [['alasan' => 'hilang']]);
cek('milik sendiri: KTP-el/suket saja, tanpa berkas bersama', $b === ['bersama' => [], 'per_pemilik' => [[$ktp]]]);
$b = siprima_cetak_ktp_berkas_fisik('milik_sendiri', true, [['alasan' => 'rusak'], ['alasan' => 'hilang']]);
cek('milik sendiri + anggota 1 KK: KK sekali, KTP-el/suket tiap orang', $b === ['bersama' => [$kk], 'per_pemilik' => [[$ktp], [$ktp]]]);
$b = siprima_cetak_ktp_berkas_fisik('milik_orang_lain', false, [['alasan' => 'hilang']]);
cek('milik orang lain beda KK: KTP-el/suket + Surat Kuasa F-1.07', $b === ['bersama' => [], 'per_pemilik' => [[$ktp, $kuasa]]]);
$b = siprima_cetak_ktp_berkas_fisik('milik_orang_lain', true, [['alasan' => 'hilang']]);
cek('milik orang lain 1 KK: KK + KTP-el pemohon, tanpa surat kuasa',
    $b === ['bersama' => [$kk, 'KTP-el Pemohon / Surat Keterangan Hilang KTP-el'], 'per_pemilik' => [[$ktp]]]);
$b = siprima_cetak_ktp_berkas_fisik('milik_orang_lain', false, [['alasan' => 'baru']]);
cek('alasan baru: KK/suket hilang KK menggantikan KTP-el', $b['per_pemilik'][0] === ['Kartu Keluarga / Surat Keterangan Hilang KK', $kuasa]);

// Cakupan: setiap berkas wajib form web (kecuali foto memegang/selfie) ada di daftar berkas fisik.
$cakupanLengkap = true;
$tanpaSelfie = true;
foreach (['milik_sendiri', 'milik_orang_lain'] as $jenis) {
    foreach ([false, true] as $satuKk) {
        foreach (['hilang', 'baru'] as $alasan) {
            $fisik = siprima_cetak_ktp_berkas_fisik($jenis, $satuKk, [['alasan' => $alasan]]);
            $semua = array_merge($fisik['bersama'], $fisik['per_pemilik'][0]);
            foreach (siprima_cetak_ktp_dokumen_kurang($jenis, $satuKk, 1, [], 'line', [$alasan]) as $wajib) {
                if (str_contains($wajib, 'Memegang') || str_contains($wajib, 'Selfie')) continue;
                if (!in_array(preg_replace('/^Foto /u', '', $wajib), $semua, true)) $cakupanLengkap = false;
            }
            foreach ($semua as $label) if (preg_match('/selfie|^Foto /iu', $label)) $tanpaSelfie = false;
        }
    }
}
cek('semua berkas wajib web (selain foto) tercakup di 8 kombinasi', $cakupanLengkap);
cek('tidak ada label selfie / "Foto ..." di berkas fisik', $tanpaSelfie);

echo "Data pemohon kiosk\n";
$e = kiosk_validasi_pemohon(['pemohon_nama' => '  Budi  Santoso ', 'pemohon_nik' => '7501010101010001', 'pemohon_hp' => '0812-3456-7890'], $p);
cek('pemohon sah dibersihkan', $e === [] && $p === ['nama' => 'Budi Santoso', 'nik' => '7501010101010001', 'no_hp' => '081234567890']);
$e = kiosk_validasi_pemohon(['pemohon_nama' => 'Ani', 'pemohon_nik' => '7501010101010001'], $p);
cek('No HP boleh kosong', $e === [] && $p['no_hp'] === '');
$e = kiosk_validasi_pemohon(['pemohon_nama' => '', 'pemohon_nik' => '12345', 'pemohon_hp' => '123'], $p);
cek('nama kosong, NIK salah, HP salah ditolak', count($e) === 3 && $p === null);
$e = kiosk_validasi_pemohon(['pemohon_nama' => ['x'], 'pemohon_nik' => ['7501010101010001']], $p);
cek('array dari POST ditolak', count($e) === 2 && $p === null);

echo "Tampilan\n";
cek('NIK tersamar 4 awal + 4 akhir', kiosk_nik_samar('7501010101010001') === '7501********0001');
cek('NIK tidak lengkap tidak dibocorkan', kiosk_nik_samar('75010') === '****');
cek('daftar layanan kiosk memuat ktp', array_key_first(kiosk_layanan()) === 'ktp' && count(kiosk_layanan()) >= 2);
$badge = sumberPemohonBadge('kiosk');
cek('lencana KIOSK tanpa gambar', str_contains($badge, 'KIOSK') && str_contains($badge, 'sumber-kiosk') && !str_contains($badge, '<img'));
cek('lencana LINE tetap bergambar', str_contains(sumberPemohonBadge('user'), '<img'));

echo "Batas akses (statis)\n";
$akar = __DIR__ . '/../public/kiosk/';
foreach (['index.php', 'ktp_jenis.php', 'cetak_ktp.php', 'nomor.php', 'nomor_status.php'] as $hal) {
    cek("kiosk/$hal dijaga kiosk_only", str_contains((string)file_get_contents($akar . $hal), "app/middleware/kiosk_only.php"));
}
$mw = (string)file_get_contents(__DIR__ . '/../app/middleware/kiosk_only.php');
cek('kiosk_only menolak role selain kiosk', str_contains($mw, "\$_SESSION['role'] !== 'kiosk'") && str_contains($mw, 'siprima_auth_guard'));
foreach (['index.php', 'cetak_ktp.php'] as $hal) {
    cek("kiosk/$hal mengirim token CSRF", str_contains((string)file_get_contents($akar . $hal), 'csrf_input()'));
}
$nomor = (string)file_get_contents($akar . 'nomor.php') . file_get_contents($akar . 'nomor_status.php');
cek('layar nomor hanya membuka tugas sesi milik akun', substr_count($nomor, "kiosk_tugas_sesi(\$koneksi, \$_SESSION, (int)\$_SESSION['id_user'])") === 2
    && str_contains($nomor, 'WHERE id = ? AND id_user = ?'));
$fn = (string)file_get_contents(__DIR__ . '/../public/functions/kiosk_qsystem.php');
cek('tugas sesi dibatasi id_user dan umur', str_contains($fn, 'WHERE id = ? AND id_user = ? AND created_at >= NOW() - INTERVAL'));
cek('lapor agen hanya untuk tugas diproses', str_contains($fn, "WHERE id = ? AND status = 'diproses'"));
$api = (string)file_get_contents(__DIR__ . '/../public/api/qsystem_agent.php');
cek('endpoint agen: token >= 32 karakter, hash_equals, sebelum database',
    str_contains($api, 'strlen($token) < 32') && str_contains($api, 'hash_equals($token')
    && strpos($api, 'hash_equals($token') < strpos($api, 'database()'));
cek('endpoint agen tidak memuat sesi/CSRF browser', !str_contains($api, 'error_handler.php') && !str_contains($api, 'session_start'));
$login = (string)file_get_contents(__DIR__ . '/../public/proses_login.php');
cek('login mengarahkan role kiosk ke kiosk/index.php', str_contains($login, "case 'kiosk':\n        \$redirect_url = 'kiosk/index.php';"));

echo "Nomor antrian pemohon online (Konfirmasi Hadir)\n";
$peta = [5 => ['status' => 'berhasil', 'nomor' => 'E62'], 6 => ['status' => 'menunggu', 'nomor' => ''], 7 => ['status' => 'berhasil', 'nomor' => '<b>X']];
$kotak = kiosk_pesan_nomor_antrian($peta, ['jenis' => 'ktp', 'id' => 5, 'status' => 'diproses'], 'kotak"x');
cek('nomor terbit tampil di kartu status (kelas di-escape)', str_contains($kotak, 'Nomor antrian loket EKTP: E62') && str_contains($kotak, 'class="kotak&quot;x"'));
cek('nomor belum terbit / selesai / jenis lain / tanpa tugas: kosong',
    kiosk_pesan_nomor_antrian($peta, ['jenis' => 'ktp', 'id' => 6, 'status' => 'diajukan'], 'k') === ''
    && kiosk_pesan_nomor_antrian($peta, ['jenis' => 'ktp', 'id' => 5, 'status' => 'selesai'], 'k') === ''
    && kiosk_pesan_nomor_antrian($peta, ['jenis' => 'kk', 'id' => 5, 'status' => 'diajukan'], 'k') === ''
    && kiosk_pesan_nomor_antrian($peta, ['jenis' => 'ktp', 'id' => 99, 'status' => 'diajukan'], 'k') === '');
cek('nomor dari database di-escape', str_contains(kiosk_pesan_nomor_antrian($peta, ['jenis' => 'ktp', 'id' => 7, 'status' => 'diajukan'], 'k'), '&lt;b&gt;X'));
echo "Nomor hari sebelumnya (hangus setelah reset)\n";
$lama = [5 => ['nomor' => 'E10', 'waktu' => 1], 6 => ['nomor' => 'E3', 'waktu' => 1], 8 => ['nomor' => '<i>Y', 'waktu' => 1], 9 => ['nomor' => 'E4', 'waktu' => 1]];
$hariIni = [6 => ['status' => 'berhasil', 'nomor' => 'E1'], 8 => ['status' => 'gagal', 'nomor' => ''], 9 => ['status' => 'menunggu', 'nomor' => '']];
cek('nomor lama tanpa nomor hari ini: hangus', (kiosk_nomor_hangus($hariIni, $lama, ['jenis' => 'ktp', 'id' => 5, 'status' => 'diajukan'])['nomor'] ?? '') === 'E10');
cek('daftar operator (tanpa kolom jenis) dianggap KTP', (kiosk_nomor_hangus($hariIni, $lama, ['id' => 5, 'status' => 'diproses'])['nomor'] ?? '') === 'E10');
cek('tugas hari ini gagal: nomor lama tetap diberitahukan', kiosk_nomor_hangus($hariIni, $lama, ['jenis' => 'ktp', 'id' => 8, 'status' => 'diajukan']) !== null);
cek('sudah bernomor / sedang dibuat hari ini, selesai, ditolak, jenis lain, tanpa nomor lama: tidak hangus',
    kiosk_nomor_hangus($hariIni, $lama, ['jenis' => 'ktp', 'id' => 6, 'status' => 'diajukan']) === null
    && kiosk_nomor_hangus($hariIni, $lama, ['jenis' => 'ktp', 'id' => 9, 'status' => 'diajukan']) === null
    && kiosk_nomor_hangus($hariIni, $lama, ['jenis' => 'ktp', 'id' => 5, 'status' => 'selesai']) === null
    && kiosk_nomor_hangus($hariIni, $lama, ['jenis' => 'ktp', 'id' => 5, 'status' => 'ditolak']) === null
    && kiosk_nomor_hangus($hariIni, $lama, ['jenis' => 'kk', 'id' => 5, 'status' => 'diajukan']) === null
    && kiosk_nomor_hangus($hariIni, $lama, ['jenis' => 'ktp', 'id' => 99, 'status' => 'diajukan']) === null);
$kotakLama = kiosk_pesan_nomor_hangus($hariIni, $lama, ['jenis' => 'ktp', 'id' => 5, 'status' => 'diajukan'], 'kotak"x');
cek('kotak pemohon: nomor, tidak berlaku, lapor front office, kelas di-escape', str_contains($kotakLama, 'Nomor antrian loket EKTP E10')
    && str_contains($kotakLama, 'sudah tidak berlaku') && str_contains($kotakLama, 'pukul 08.00 WITA') && str_contains($kotakLama, 'Datang lagi ke kantor')
    && str_contains($kotakLama, 'class="kotak&quot;x"'));
cek('kotak Petugas Desa: minta pemohon datang lagi', str_contains(kiosk_pesan_nomor_hangus($hariIni, $lama, ['jenis' => 'ktp', 'id' => 5, 'status' => 'diajukan'], 'k', true), 'Minta pemohon datang lagi'));
cek('kotak: nomor lama di-escape, kosong bila tidak hangus', str_contains(kiosk_pesan_nomor_hangus($hariIni, $lama, ['jenis' => 'ktp', 'id' => 8, 'status' => 'diajukan'], 'k'), '&lt;i&gt;Y')
    && kiosk_pesan_nomor_hangus($hariIni, $lama, ['jenis' => 'ktp', 'id' => 6, 'status' => 'diajukan'], 'k') === '');
$jamWita = static fn(string $t): int => (new DateTimeImmutable($t, new DateTimeZone('Asia/Makassar')))->getTimestamp();
$kini = $jamWita('2026-11-10 10:00:00');
cek('label: nomor hari antrian sebelumnya -> kemarin', kiosk_label_hari_nomor($jamWita('2026-11-09 09:15:00'), $kini) === 'kemarin'
    && kiosk_label_hari_nomor($jamWita('2026-11-10 07:30:00'), $kini) === 'kemarin');
cek('label: lebih lama -> tanggal WITA', kiosk_label_hari_nomor($jamWita('2026-11-07 09:00:00'), $kini) === '07/11/2026'
    && kiosk_label_hari_nomor($jamWita('2026-11-09 07:59:00'), $kini) === '09/11/2026');
cek('badge nomor loket EKTP di samping jenis Cetak KTP-el',
    kiosk_badge_nomor_antrian($peta, ['jenis' => 'ktp', 'id' => 5, 'status' => 'diajukan']) === '<span class="antrian-badge antrian-badge--ktp">&#128337; Antrian E62</span>');
cek('badge: belum terbit / selesai / jenis lain kosong, nomor di-escape',
    kiosk_badge_nomor_antrian($peta, ['jenis' => 'ktp', 'id' => 6, 'status' => 'diajukan']) === ''
    && kiosk_badge_nomor_antrian($peta, ['jenis' => 'ktp', 'id' => 5, 'status' => 'selesai']) === ''
    && kiosk_badge_nomor_antrian($peta, ['jenis' => 'kk', 'id' => 5, 'status' => 'diajukan']) === ''
    && str_contains(kiosk_badge_nomor_antrian($peta, ['jenis' => 'ktp', 'id' => 7, 'status' => 'diproses']), '&lt;b&gt;X'));
cek('tugas aktif tidak dibuat dua kali, tugas gagal boleh diulang',
    str_contains($fn, "in_array(\$terakhir, ['menunggu', 'diproses', 'berhasil'], true)) return null;"));
$proses = (string)file_get_contents(__DIR__ . '/../public/user/proses_cetak_ktp.php');
$posHadir = strpos($proses, "UPDATE tb_cetak_ktp SET hadir_dikonfirmasi_at = NOW()");
cek('Konfirmasi Hadir membuat nomor setelah UPDATE berhasil, tanpa membatalkan konfirmasi',
    $posHadir !== false && strpos($proses, "kiosk_tiket_permohonan(\$koneksi, 'ktp', \$permohonan_id, \$operator_id)") > $posHadir
    && str_contains($proses, "error_log('Nomor antrian konfirmasi hadir gagal: '"));
cek('COD tanpa nomor antrian: kurir dilayani langsung front office', str_contains($proses, 'if ($hadir && !$cod) {')
    && str_contains($proses, "\$boleh_nomor = in_array(\$detail_data['status'] ?? '', ['diajukan', 'diproses'], true) && (\$detail_data['metode_pengambilan'] ?? '') !== 'cod'"));
$blokUlang = substr($proses, (int)strpos($proses, "if (\$_POST['action'] === 'buat_nomor_antrian')"), 1200);
cek('Buat Ulang Nomor: cek akses wilayah dan syarat sudah hadir',
    str_contains($blokUlang, '!$boleh_akses($baris)') && str_contains($blokUlang, "empty(\$baris['hadir_dikonfirmasi_at'])"));
foreach (['status_permohonan.php', 'petugas_desa_status_permohonan.php'] as $hal) {
    $isi = (string)file_get_contents(__DIR__ . '/../public/user/' . $hal);
    cek("$hal: nomor hanya dari baris KTP akun ini", str_contains($isi, "array_filter(\$permohonan, static fn(\$r) => (\$r['jenis'] ?? '') === 'ktp')")
        && str_contains($isi, 'kiosk_pesan_nomor_antrian($nomor_map($row), $row'));
    // Peta nomor dipilih per jenis karena id tb_kia bisa sama dengan id tb_cetak_ktp.
    cek("$hal: badge KTP memakai nomor loket EKTP", str_contains($isi, 'kiosk_badge_nomor_antrian($nomor_map($row), $row)')
        && str_contains($isi, "\$nomor_map = static fn(array \$r): array => (\$r['jenis'] ?? '') === 'kia' ? \$kia_nomor_map : \$ktp_nomor_map;"));
}
foreach (['status_permohonan.php' => 2, 'petugas_desa_status_permohonan.php' => 1] as $hal => $jumlah) {
    $isi = (string)file_get_contents(__DIR__ . '/../public/user/' . $hal);
    cek("$hal: pemberitahuan nomor hangus di setiap kartu", substr_count($isi, 'kiosk_pesan_nomor_hangus($nomor_map($row), $nomor_lama_map($row), $row') === $jumlah
        && str_contains($isi, "\$ktp_nomor_lama_map = kiosk_nomor_sebelumnya(\$koneksi, 'ktp', \$ktp_ids);"));
}
cek('detail operator: Buat Nomor minta konfirmasi pemohon hadir hari ini', str_contains($proses, "confirm('Pemohon sudah hadir di kantor hari ini?')"));
cek('daftar operator: nomor hangus dicoret dengan keterangan hari', str_contains($proses, 'kiosk_nomor_hangus($kiosk_nomor_daftar ?? [], $kiosk_nomor_lama_daftar ?? [], $row)'));
cek('daftar operator: yang bernomor hari ini diurut menurut nomor antrian', str_contains($proses, 'nomor_antrian IS NULL, LENGTH(nomor_antrian), nomor_antrian')
    && str_contains($proses, "array_merge([kiosk_awal_hari_antrian()], \$params, [\$per_page, \$offset])"));
cek('antrian internal tidak lagi memuat Cetak KTP-el', !isset(antrianPermohonanSources()['ktp']));

echo "Hari antrian (reset server antrian pukul " . KIOSK_QSYSTEM_JAM_MULAI . " WITA)\n";
$wita = static fn(string $t): int => (new DateTimeImmutable($t, new DateTimeZone('Asia/Makassar')))->getTimestamp();
cek('07:59 -> masih hari antrian kemarin (08:00 kemarin)', kiosk_awal_hari_antrian($wita('2026-10-28 07:59:59')) === $wita('2026-10-27 08:00:00'));
cek('08:00 tepat -> hari antrian baru', kiosk_awal_hari_antrian($wita('2026-10-28 08:00:00')) === $wita('2026-10-28 08:00:00'));
cek('23:00 -> hari antrian hari itu', kiosk_awal_hari_antrian($wita('2026-10-28 23:00:00')) === $wita('2026-10-28 08:00:00'));
cek('awal bulan 07:00 -> 08:00 akhir bulan sebelumnya', kiosk_awal_hari_antrian($wita('2026-11-01 07:00:00')) === $wita('2026-10-31 08:00:00'));
cek('nomor hanya dari hari antrian berjalan (TIMESTAMP, aman zona waktu)', str_contains($fn, 'UNIX_TIMESTAMP(created_at) >= ?')
    && str_contains($fn, '$awal = kiosk_awal_hari_antrian();'));
// Satu batas untuk tiga keputusan: layar kiosk gagal (umur > batas), tugas diproses kedaluwarsa (umur > batas), dan
// laporan berhasil diterima (umur <= batas). Ekspresi umur sama persis agar tidak ada celah di antara ketiganya.
$umur = 'TIMESTAMPDIFF(SECOND, created_at, NOW())';
cek('tugas diproses kedaluwarsa pada batas layar kiosk, bukan 60 detik',
    str_contains($fn, "status = 'diproses' AND $umur > \" . KIOSK_NOMOR_TUNGGU_DETIK") && !str_contains($fn, 'INTERVAL 60 SECOND'));
cek('laporan berhasil hanya sampai batas layar kiosk', str_contains($fn, "' AND $umur <= ' . KIOSK_NOMOR_TUNGGU_DETIK"));
cek('layar kiosk gagal setelah batas yang sama', str_contains((string)file_get_contents(__DIR__ . '/../public/kiosk/nomor_status.php'),
    "(int)\$tugas['umur_detik'] > KIOSK_NOMOR_TUNGGU_DETIK") && str_contains($fn, "$umur AS umur_detik"));
cek('agen menerima sisa_detik dari jam server', str_contains($fn, "$umur AS umur FROM tb_qsystem_tugas")
    && str_contains($fn, "'sisa_detik' => KIOSK_NOMOR_TUNGGU_DETIK - (int)\$t['umur']"));
cek('batas tugas menunggu lebih pendek dari batas layar', KIOSK_TUGAS_AGEN_DETIK < KIOSK_NOMOR_TUNGGU_DETIK);
cek('laporan ulang nomor yang sudah tercatat tetap berhasil (agen tidak membatalkan tiket warga)',
    str_contains($fn, "WHERE id = ? AND status = 'berhasil' AND nomor_tiket = ?"));
$proses = (string)file_get_contents(__DIR__ . '/../public/user/proses_cetak_ktp.php');
cek('detail operator: tombol Buat Nomor Antrian Hari Ini bila belum ada nomor hari ini', str_contains($proses, 'Buat Nomor Antrian Hari Ini')
    && str_contains($proses, '<?php if ($kiosk_nomor !== null || $boleh_nomor): ?>'));

echo "Permohonan KTP kiosk hanya sah bila nomor terbit\n";
$batal = substr($fn, (int)strpos($fn, 'function kiosk_batalkan_ktp_gagal'), 900);
$hadirOto = substr($fn, (int)strpos($fn, 'function kiosk_hadir_otomatis'), 1600);
$lapor = substr($fn, (int)strpos($fn, 'function kiosk_agen_lapor'), 1600);
$batasKiosk = "t.id_user = k.id_user";
cek('nomor gagal: hanya permohonan pengajuan akun kiosk yang masih diajukan & belum hadir yang dihapus',
    str_contains($batal, 'DELETE k FROM tb_cetak_ktp k') && str_contains($batal, $batasKiosk) && str_contains($batal, "u.role = 'kiosk'")
    && str_contains($batal, "t.status = 'gagal'") && str_contains($batal, "k.status = 'diajukan' AND k.hadir_dikonfirmasi_at IS NULL")
    && str_contains($batal, "t2.status = 'berhasil'") && str_contains($batal, 'INTERVAL " . KIOSK_TUGAS_MAKS_MENIT . " MINUTE'));
cek('tugas kedaluwarsa ikut membatalkan permohonan KTP kiosk (galat tidak menghentikan agen)',
    str_contains($fn, "try {\n        kiosk_batalkan_ktp_gagal(\$db);"));
cek('nomor terbit: kehadiran kiosk dikonfirmasi otomatis + riwayat, hanya akun kiosk',
    str_contains($hadirOto, $batasKiosk) && str_contains($hadirOto, "u.role = 'kiosk'")
    && str_contains($hadirOto, 'SET hadir_dikonfirmasi_at = NOW(), hadir_dikonfirmasi_oleh = NULL')
    && str_contains($hadirOto, "'sistem', 'hadir_konfirmasi'"));
cek('laporan agen: efek permohonan di dalam try/catch, jawaban ke agen tetap dari UPDATE tugas',
    str_contains($lapor, "try {\n            if (\$status === 'berhasil') kiosk_hadir_otomatis(\$db, \$id, (string)\$nomor);\n            else kiosk_batalkan_ktp_gagal(\$db);")
    && str_contains($lapor, "error_log('KIOSK efek laporan agen gagal: '"));
cek('nomor_status: kedaluwarsa diproses sebelum layar diberi status',
    strpos((string)file_get_contents(__DIR__ . '/../public/kiosk/nomor_status.php'), 'kiosk_tugas_kedaluwarsa($koneksi);') !== false);
$nomorHal = (string)file_get_contents(__DIR__ . '/../public/kiosk/nomor.php');
cek('layar nomor: gagal = tidak tersimpan + Isi Ulang; ringkasan baru tampil setelah berhasil; jaringan putus = lapor CS',
    str_contains($nomorHal, 'id="tombolIsiUlang"') && str_contains($nomorHal, '<strong>tidak tersimpan</strong>')
    && str_contains($nomorHal, '<div id="ringkasanPermohonan" hidden>') && str_contains($nomorHal, "selesai({ status: 'tidak_pasti' })"));

echo "Logout petugas di kiosk\n";
$kepala = (string)file_get_contents(__DIR__ . '/../public/kiosk/kepala.php');
cek('tombol Logout di header membuka modal konfirmasi', str_contains($kepala, 'id="kioskLogout"')
    && str_contains($kepala, 'id="logoutModal"') && str_contains($kepala, "getElementById('kioskLogout').addEventListener('click', function () { logoutModal.classList.add('show'); })"));
cek('Ya, Logout mengarah ke ../logout.php; Batal dan sentuhan di luar kotak menutup modal',
    str_contains($kepala, "getElementById('confirmLogout').addEventListener('click', function () { window.location.href = '../logout.php'; })")
    && str_contains($kepala, "getElementById('cancelLogout').addEventListener('click', tutupLogout)")
    && str_contains($kepala, 'if (e.target === logoutModal) tutupLogout();'));
cek('logout tekan-tahan jam sudah dihapus', !str_contains($kepala, "jam.addEventListener('pointerdown'") && !str_contains($kepala, 'confirm('));

echo $failures === 0 ? "\nSEMUA PEMERIKSAAN LULUS\n" : "\n$failures PEMERIKSAAN GAGAL\n";
exit($failures === 0 ? 0 : 1);
