<?php
declare(strict_types=1);

// Uji aturan layanan Cetak KTP-el (jenis, satu KK, dokumen per orang, daftar pemilik, validasi) dan
// pendaftaran tb_cetak_ktp di daftar layanan bersama, tanpa menyentuh database maupun sesi.
// Jalankan: php tests/cetak_ktp_test.php

require_once __DIR__ . '/../public/functions/cetak_ktp.php';
require_once __DIR__ . '/../public/user/service_tracking.php';
require_once __DIR__ . '/../public/functions/komentar_permohonan.php';
require_once __DIR__ . '/../public/functions/notifikasi.php';
require_once __DIR__ . '/../public/functions/dokumen_hasil.php';
require_once __DIR__ . '/../public/functions/email_delivery.php';
require_once __DIR__ . '/../app/Laporan/KinerjaOperator.php';
require_once __DIR__ . '/../app/Laporan/LaporanFilter.php';

$failures = 0;

function cek(string $judul, bool $lulus, string $catatan = ''): void
{
    global $failures;
    if (!$lulus) $failures++;
    printf("  [%s] %s%s\n", $lulus ? ' OK ' : 'GAGAL', $judul, $catatan === '' ? '' : ' — ' . $catatan);
}

echo "Jenis permohonan\n";
cek('dua jenis tersedia', array_keys(siprima_cetak_ktp_jenis_options()) === ['milik_sendiri', 'milik_orang_lain']);
cek('nilai asing kembali ke milik_sendiri', siprima_cetak_ktp_jenis_normalize('admin') === 'milik_sendiri');
cek('array dari URL ditolak', siprima_cetak_ktp_jenis_normalize(['milik_orang_lain']) === 'milik_sendiri');
cek('milik_orang_lain dipertahankan', siprima_cetak_ktp_jenis_normalize(' milik_orang_lain ') === 'milik_orang_lain');
cek('label anggota 1 KK untuk kedua jenis',
    siprima_cetak_ktp_jenis_label('milik_sendiri', true) === 'KTP-el Milik Sendiri (Anggota 1 KK)'
    && siprima_cetak_ktp_jenis_label('milik_orang_lain', true) === 'KTP-el Milik Orang Lain (Anggota 1 KK)'
    && siprima_cetak_ktp_jenis_label('milik_orang_lain') === 'KTP-el Milik Orang Lain');

echo "Dokumen per orang dan bersama\n";
$perOrang = siprima_cetak_ktp_dokumen_per_orang();
cek('per orang: KTP/suket hilang + selfie', array_keys($perOrang) === ['ktp_suket_hilang', 'foto_selfie']);
cek('label suket menyebut Polsek', str_contains($perOrang['ktp_suket_hilang'], 'Polsek'));
cek('milik sendiri sendirian: tanpa berkas bersama', siprima_cetak_ktp_dokumen_bersama('milik_sendiri') === []);
cek('milik sendiri + 1 KK: foto KK + satu selfie pemohon, tanpa surat kuasa', array_keys(siprima_cetak_ktp_dokumen_bersama('milik_sendiri', true)) === ['foto_kk', 'selfie_pemohon_kk']);
cek('1 KK: per anggota hanya KTP/Suket (tanpa selfie)', array_keys(siprima_cetak_ktp_dokumen_per_orang('milik_sendiri', true)) === ['ktp_suket_hilang']);
cek('hanya milik saya tetap minta selfie per orang', array_keys(siprima_cetak_ktp_dokumen_per_orang('milik_sendiri', false)) === ['ktp_suket_hilang', 'foto_selfie']);
cek('label selfie pemohon 1 KK', str_contains(siprima_cetak_ktp_dokumen_label('selfie_pemohon_kk'), 'Pemohon Memegang KK'));
// Milik orang lain: tanpa berkas bersama; tiap pemilik = KTP/Suket + surat kuasa sendiri + selfie memegang surat kuasa.
$kuasaLine = siprima_cetak_ktp_dokumen_per_orang('milik_orang_lain', false, 'line');
$kuasaAdd = siprima_cetak_ktp_dokumen_per_orang('milik_orang_lain', false, 'add');
cek('milik orang lain (umum): KTP/Suket, surat kuasa, selfie pemohon bersama pemilik memegang surat kuasa',
    array_keys($kuasaLine) === ['ktp_suket_hilang', 'surat_kuasa_f107', 'selfie_kuasa_pemohon']
    && $kuasaLine['selfie_kuasa_pemohon'] === 'Foto Selfie Pemohon bersama Pemilik KTP-el Memegang Surat Kuasa');
foreach (['cetak_ktp.php', 'edit_cetak_ktp.php'] as $formUmumKuasa) {
    cek("$formUmumKuasa: teks bantuan memakai syarat selfie bersama pemilik",
        str_contains((string)file_get_contents(__DIR__ . '/../public/user/' . $formUmumKuasa), 'foto selfie Anda (pemohon) bersama pemilik KTP-el'));
}
cek('milik orang lain (petugas desa): KTP/Suket + selfie petugas bersama pemilik, tanpa surat kuasa',
    array_keys($kuasaAdd) === ['ktp_suket_hilang', 'selfie_ktp_petugas']
    && str_contains($kuasaAdd['selfie_ktp_petugas'], 'Petugas Desa bersama Pemilik') && str_contains($kuasaAdd['selfie_ktp_petugas'], 'Memegang KTP-el'));
$kuasaAddBaru = siprima_cetak_ktp_dokumen_per_orang('milik_orang_lain', false, 'add', 'baru');
cek('petugas desa + alasan Baru: berkas dan label selfie memakai KK',
    array_keys($kuasaAddBaru) === ['kk_suket_baru', 'selfie_ktp_petugas'] && str_contains($kuasaAddBaru['selfie_ktp_petugas'], 'Memegang KK'));
cek('surat kuasa per pemilik: label foto surat kuasa F-1.07 bermaterai', str_contains($kuasaLine['surat_kuasa_f107'], 'Foto Surat Kuasa') && str_contains($kuasaLine['surat_kuasa_f107'], 'materai'));
cek('milik orang lain beda KK: tanpa Dokumen Bersama', siprima_cetak_ktp_dokumen_bersama('milik_orang_lain') === []);
// Milik orang lain yang masih 1 KK dengan pemohon: tanpa surat kuasa; foto KK + foto pemohon memegang KTP-el di Dokumen Bersama.
$bersamaWakil = siprima_cetak_ktp_dokumen_bersama('milik_orang_lain', true);
cek('orang lain 1 KK: Dokumen Bersama = foto KK + foto pemohon memegang KTP-el/Suket',
    array_keys($bersamaWakil) === ['foto_kk', 'selfie_pemohon_ktp']
    && $bersamaWakil['selfie_pemohon_ktp'] === 'Foto Pemohon Memegang KTP-el Pemohon / Surat Keterangan Hilang KTP-el');
cek('orang lain 1 KK: per pemilik hanya KTP/Suket (tanpa surat kuasa)', array_keys(siprima_cetak_ktp_dokumen_per_orang('milik_orang_lain', true, 'line')) === ['ktp_suket_hilang']
    && array_keys(siprima_cetak_ktp_dokumen_per_orang('milik_orang_lain', true, 'line', 'baru')) === ['kk_suket_baru']);
cek('label foto pemohon memegang KTP-el untuk operator', siprima_cetak_ktp_dokumen_label('selfie_pemohon_ktp') === $bersamaWakil['selfie_pemohon_ktp']);
cek('label berkas baru & lama tersedia untuk operator', siprima_cetak_ktp_dokumen_label('selfie_ktp_petugas') === $kuasaAdd['selfie_ktp_petugas']
    && siprima_cetak_ktp_dokumen_label('selfie_kuasa_petugas') === 'Foto Selfie Pemohon KTP dan Petugas Desa Memegang Surat Kuasa'
    && str_contains(siprima_cetak_ktp_dokumen_label('surat_kuasa_f107'), 'Surat Kuasa')
    && str_contains(siprima_cetak_ktp_dokumen_label('foto_selfie'), 'Memegang KTP-el')
    && str_contains(siprima_cetak_ktp_dokumen_label('bukti_ktp_lama'), 'Digunting'));
cek('label dokumen pendukung', siprima_cetak_ktp_dokumen_label('lainnya') === 'Dokumen Pendukung');

$d = fn(string $tipe, ?int $owner = null) => ['type' => $tipe] + ($owner === null ? [] : ['owner' => $owner]);
$lengkap1 = [$d('ktp_suket_hilang', 0), $d('foto_selfie', 0)];
cek('milik sendiri 1 orang lengkap', siprima_cetak_ktp_dokumen_kurang('milik_sendiri', false, 1, $lengkap1) === []);
cek('1 KK 3 orang: KTP anggota ke-2/3 + foto KK + selfie pemohon kurang',
    count(siprima_cetak_ktp_dokumen_kurang('milik_sendiri', true, 3, $lengkap1)) === 4);
$lengkap3 = [$d('ktp_suket_hilang', 0), $d('ktp_suket_hilang', 1), $d('ktp_suket_hilang', 2), $d('foto_kk'), $d('selfie_pemohon_kk')];
cek('1 KK 3 orang lengkap tanpa selfie per anggota', siprima_cetak_ktp_dokumen_kurang('milik_sendiri', true, 3, $lengkap3) === []);
$kurang = siprima_cetak_ktp_dokumen_kurang('milik_sendiri', true, 2, [$d('ktp_suket_hilang', 0), $d('ktp_suket_hilang', 1), $d('foto_kk'), $d('foto_selfie', 0)]);
cek('selfie per anggota tidak menggantikan selfie pemohon bersama', count($kurang) === 1 && str_contains($kurang[0], 'Pemohon Memegang KK'));
$pemilik = fn(int $o, string $selfie = 'selfie_kuasa_pemohon') => [$d('ktp_suket_hilang', $o), $d('surat_kuasa_f107', $o), $d($selfie, $o)];
cek('orang lain 1 KK 2 pemilik lengkap tanpa surat kuasa', siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', true, 2,
    [$d('ktp_suket_hilang', 0), $d('ktp_suket_hilang', 1), $d('foto_kk'), $d('selfie_pemohon_ktp')]) === []);
cek('orang lain 1 KK tanpa foto KK / foto pemohon ditolak',
    siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', true, 1, [$d('ktp_suket_hilang', 0), $d('selfie_pemohon_ktp')]) === ['Foto Kartu Keluarga (bukti masih satu KK)']
    && count(siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', true, 1, [$d('ktp_suket_hilang', 0), $d('foto_kk')])) === 1);
cek('orang lain beda KK tetap wajib surat kuasa', count(siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', false, 1, [$d('ktp_suket_hilang', 0), $d('foto_kk'), $d('selfie_pemohon_ktp')])) === 2);
$formUmum = (string)file_get_contents(__DIR__ . '/../public/user/cetak_ktp.php');
$formAdd = (string)file_get_contents(__DIR__ . '/../public/user/petugas_desa_cetak_ktp.php');
cek('pemohon umum boleh memilih 1 KK untuk milik orang lain; petugas desa tidak',
    str_contains($formUmum, '$izin_satu_kk = true;') && str_contains($formAdd, '$izin_satu_kk = false;')
    && str_contains((string)file_get_contents(__DIR__ . '/../public/user/petugas_desa_edit_cetak_ktp.php'), "\$satu_kk = \$milik_sendiri && !empty(\$permohonan['satu_kk']);"));
cek('milik orang lain 2 pemilik lengkap (umum)', siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', false, 2, array_merge($pemilik(0), $pemilik(1))) === []);
$pemilikAdd = fn(int $o) => [$d('ktp_suket_hilang', $o), $d('selfie_ktp_petugas', $o)];
cek('milik orang lain 2 pemilik lengkap tanpa surat kuasa (petugas desa)',
    siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', false, 2, array_merge($pemilikAdd(0), $pemilikAdd(1)), 'add') === []);
$kurang = siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', false, 2, array_merge($pemilikAdd(0), [$d('ktp_suket_hilang', 1)]), 'add');
cek('petugas desa: selfie wajib per NIK', count($kurang) === 1 && str_contains($kurang[0], 'pemilik ke-2'));
cek('petugas desa: berkas lama surat kuasa tidak menggantikan selfie baru',
    count(siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', false, 1, $pemilik(0, 'selfie_kuasa_petugas'), 'add')) === 1);
cek('pemohon umum: selfie petugas tidak menggantikan surat kuasa',
    count(siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', false, 1, $pemilikAdd(0))) === 2);
$kurang = siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', false, 2, array_merge($pemilik(0), [$d('ktp_suket_hilang', 1), $d('selfie_kuasa_pemohon', 1)]));
cek('surat kuasa wajib untuk tiap pemilik', count($kurang) === 1 && str_contains($kurang[0], 'Surat Kuasa') && str_contains($kurang[0], 'pemilik ke-2'));
cek('surat kuasa pemilik 1 tidak menggantikan pemilik 2',
    count(siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', false, 2, array_merge($pemilik(0), [$d('surat_kuasa_f107', 0), $d('ktp_suket_hilang', 1), $d('selfie_kuasa_pemohon', 1)]))) === 1);
cek('selfie umum tidak memenuhi syarat petugas desa',
    count(siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', false, 1, $pemilik(0), 'add')) === 1);
cek('selfie memegang KTP (lama) tidak menggantikan selfie memegang surat kuasa',
    count(siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', false, 1, [$d('ktp_suket_hilang', 0), $d('surat_kuasa_f107', 0), $d('foto_selfie', 0)])) === 1);
cek('dokumen lainnya tidak menggantikan dokumen wajib', count(siprima_cetak_ktp_dokumen_kurang('milik_sendiri', false, 1, [$d('lainnya'), $d('lainnya')])) === 2);

echo "Pengajuan lama tanpa 'owner'\n";
$lama = siprima_cetak_ktp_normalisasi_dokumen([5 => ['type' => 'ktp_suket_hilang'], 6 => ['type' => 'foto_selfie'], 7 => ['type' => 'surat_kuasa_f107']]);
cek('berkas per orang tanpa owner = pemilik pertama (termasuk surat kuasa lama), kunci array tetap', $lama[5]['owner'] === 0 && $lama[6]['owner'] === 0 && $lama[7]['owner'] === 0);
$kurang = siprima_cetak_ktp_dokumen_kurang('milik_orang_lain', false, 1, [['type' => 'ktp_suket_hilang'], ['type' => 'foto_selfie'], ['type' => 'surat_kuasa_f107']]);
cek('pengajuan lama 1 orang diedit: surat kuasa lama terpakai, hanya kurang foto memegang surat kuasa', count($kurang) === 1 && str_contains($kurang[0], 'Memegang Surat Kuasa'));
$grup = siprima_cetak_ktp_dokumen_per_pemilik([0 => $d('surat_kuasa_f107'), 1 => $d('ktp_suket_hilang', 1), 2 => ['type' => 'foto_selfie'], 3 => $d('lainnya')]);
cek('pengelompokan: surat kuasa lama ke pemilik 1, lainnya tetap bersama', array_keys($grup['bersama']) === [3] && isset($grup[0][0], $grup[0][2]) && isset($grup[1][1]));

echo "Daftar pemilik\n";
$akun = ['nama' => 'Siti Akun', 'nik' => '7501000000000100'];
$post = fn(array $nama, array $nik) => ['pemilik_nama' => $nama, 'pemilik_nik' => $nik];
cek('hanya milik saya: POST diabaikan, pemilik = akun',
    siprima_cetak_ktp_pemilik_validasi($post(['X'], ['7501999999999999']), $akun, true, true, $dp) === [] && $dp === [$akun]);
cek('1 KK: orang pertama dipaksa akun, anggota dari POST',
    siprima_cetak_ktp_pemilik_validasi($post(['Palsu', 'Budi'], ['7501999999999999', '7501000000000101']), $akun, true, false, $dp) === []
    && $dp[0] === $akun && $dp[1] === ['nama' => 'Budi', 'nik' => '7501000000000101']);
cek('milik orang lain: tiap orang bebas', siprima_cetak_ktp_pemilik_validasi($post(['A', 'B'], ['7501000000000201', '7501000000000202']), $akun, false, false, $dp) === [] && count($dp) === 2);
cek('NIK kembar ditolak', count(siprima_cetak_ktp_pemilik_validasi($post(['A', 'B'], ['7501000000000201', '7501000000000201']), $akun, false, false, $dp)) === 1);
cek('NIK anggota sama dengan NIK akun ditolak', count(siprima_cetak_ktp_pemilik_validasi($post(['Palsu', 'Budi'], ['x', '7501000000000100']), $akun, true, false, $dp)) === 1);
cek('NIK 15 digit / berhuruf ditolak', count(siprima_cetak_ktp_pemilik_validasi($post(['A'], ['750100000000020']), $akun, false, false, $dp)) === 1
    && count(siprima_cetak_ktp_pemilik_validasi($post(['A'], ['75010000000002a1']), $akun, false, false, $dp)) === 1);
cek('spasi/baris baru di tepi NIK dibersihkan sebelum disimpan',
    siprima_cetak_ktp_pemilik_validasi($post(['A'], [" 7501000000000201\n"]), $akun, false, false, $dp) === [] && $dp[0]['nik'] === '7501000000000201');
cek('NIK dengan spasi di tengah ditolak', count(siprima_cetak_ktp_pemilik_validasi($post(['A'], ['7501 00000000201']), $akun, false, false, $dp)) === 1);
cek('nama kosong ditolak', count(siprima_cetak_ktp_pemilik_validasi($post([' '], ['7501000000000201']), $akun, false, false, $dp)) === 1);
cek('jumlah nama dan NIK tidak sama ditolak', count(siprima_cetak_ktp_pemilik_validasi($post(['A', 'B'], ['7501000000000201']), $akun, false, false, $dp)) === 1);
$banyak = array_map(fn($i) => '75010000000003' . str_pad((string)$i, 2, '0', STR_PAD_LEFT), range(1, CETAK_KTP_MAKS_PEMILIK + 1));
cek('lebih dari batas maksimal ditolak', count(siprima_cetak_ktp_pemilik_validasi($post(array_fill(0, CETAK_KTP_MAKS_PEMILIK + 1, 'A'), $banyak), $akun, false, false, $dp)) === 1);
$batas = fn(int $n) => siprima_cetak_ktp_pemilik_validasi($post(array_fill(0, $n, 'A'), array_slice($banyak, 0, $n)), $akun, false, false, $dp);
cek('semua pintu: 5 NIK diterima, NIK ke-6 ditolak', CETAK_KTP_MAKS_PEMILIK === 5 && $batas(5) === []
    && count($batas(6)) === 1 && str_contains($batas(6)[0], 'maksimal 5'));
foreach (['user/cetak_ktp.php', 'user/edit_cetak_ktp.php', 'user/petugas_desa_cetak_ktp.php', 'user/petugas_desa_edit_cetak_ktp.php', 'kiosk/cetak_ktp.php'] as $formBatas) {
    cek("$formBatas: batas pemilik memakai satu konstanta",
        str_contains((string)file_get_contents(__DIR__ . '/../public/' . $formBatas), 'data-maks="<?= (int)CETAK_KTP_MAKS_PEMILIK ?>"'));
}
foreach (['form' => 'petugas_desa_cetak_ktp.php', 'edit' => 'petugas_desa_edit_cetak_ktp.php'] as $namaForm => $fileForm) {
    $sumber = (string)file_get_contents(__DIR__ . '/../public/user/' . $fileForm);
    cek("petugas desa $namaForm: tanpa tautan F-1.07", !str_contains($sumber, 'link_f107') && !str_contains($sumber, 'F-1.07'));
}
cek('POST bukan array ditolak', count(siprima_cetak_ktp_pemilik_validasi(['pemilik_nama' => 'A', 'pemilik_nik' => '1'], $akun, false, false, $dp)) === 1);
cek('akun tanpa NIK valid: pesan profil', str_contains(siprima_cetak_ktp_pemilik_validasi($post(['x'], ['x']), ['nama' => 'S', 'nik' => ''], true, true, $dp)[0], 'profil'));
cek('keterangan > 255 ditolak', count(siprima_cetak_ktp_validasi_keterangan(str_repeat('a', 256))) === 1 && siprima_cetak_ktp_validasi_keterangan('ok') === []);
cek('daftar dari baris lama (tanpa daftar_pemilik) = satu pemilik',
    siprima_cetak_ktp_daftar_dari_baris(['nama_pemilik' => 'Budi', 'nik_pemilik' => '7501000000000201']) === [['nama' => 'Budi', 'nik' => '7501000000000201']]);
cek('daftar dari JSON + teks detail',
    siprima_cetak_ktp_pemilik_teks(['daftar_pemilik' => json_encode([['nama' => 'A', 'nik' => '1'], ['nama' => 'B', 'nik' => '2']])]) === "1. A (NIK: 1)\n2. B (NIK: 2)");

echo "Alasan cetak & ganti foto per pemilik\n";
cek('lima alasan', array_keys(siprima_cetak_ktp_alasan_options()) === ['baru', 'hilang', 'perubahan_elemen', 'rusak', 'lainnya']);
cek('label alasan', siprima_cetak_ktp_alasan_label('perubahan_elemen') === 'Perubahan elemen data' && siprima_cetak_ktp_alasan_label('x') === '-');
$postA = fn(array $nama, array $nik, array $alasan, array $ganti = []) => $post($nama, $nik) + ['pemilik_alasan' => $alasan, 'pemilik_ganti_foto' => $ganti];
cek('alasan wajib bila diminta', count(siprima_cetak_ktp_pemilik_validasi($postA(['A'], ['7501000000000201'], ['']), $akun, false, false, $dp, true)) === 1);
cek('alasan di luar daftar ditolak', count(siprima_cetak_ktp_pemilik_validasi($postA(['A'], ['7501000000000201'], ['curi']), $akun, false, false, $dp, true)) === 1);
cek('alasan sah + ganti foto tersimpan per pemilik',
    siprima_cetak_ktp_pemilik_validasi($postA(['A', 'B'], ['7501000000000201', '7501000000000202'], ['hilang', 'baru'], ['0', '1']), $akun, false, false, $dp, true) === []
    && $dp[0] === ['nama' => 'A', 'nik' => '7501000000000201', 'alasan' => 'hilang', 'ganti_foto' => 0]
    && $dp[1] === ['nama' => 'B', 'nik' => '7501000000000202', 'alasan' => 'baru', 'ganti_foto' => 1]);
cek('ganti foto selain "1" dianggap tidak', siprima_cetak_ktp_pemilik_validasi($postA(['A'], ['7501000000000201'], ['rusak'], ['ya']), $akun, false, false, $dp, true) === [] && $dp[0]['ganti_foto'] === 0);
cek('alasan kurang dari jumlah pemilik: pemilik ke-2 wajib alasan',
    count(siprima_cetak_ktp_pemilik_validasi($postA(['A', 'B'], ['7501000000000201', '7501000000000202'], ['hilang']), $akun, false, false, $dp, true)) === 1);
cek('hanya milik saya tetap membaca alasan (nama/NIK dari akun)',
    siprima_cetak_ktp_pemilik_validasi($postA(['X'], ['1'], ['rusak'], ['1']), $akun, true, true, $dp, true) === [] && $dp === [$akun + ['alasan' => 'rusak', 'ganti_foto' => 1]]);
cek('tanpa $wajibAlasan perilaku lama tidak berubah', siprima_cetak_ktp_pemilik_validasi($postA(['A'], ['7501000000000201'], ['']), $akun, false, false, $dp) === [] && $dp === [['nama' => 'A', 'nik' => '7501000000000201']]);
cek('isian tambahan dari POST', siprima_cetak_ktp_isian_tambahan(['pemilik_alasan' => ['x', 'rusak'], 'pemilik_ganti_foto' => ['0', '1']], 1) === ['alasan' => 'rusak', 'ganti_foto' => 1]
    && siprima_cetak_ktp_isian_tambahan([], 0) === ['alasan' => '', 'ganti_foto' => 0]);
$barisBaru = ['daftar_pemilik' => json_encode([['nama' => 'A', 'nik' => '1', 'alasan' => 'hilang', 'ganti_foto' => 0], ['nama' => 'B', 'nik' => '2', 'alasan' => 'baru', 'ganti_foto' => 1]])];
cek('daftar dari baris memuat alasan & ganti foto', siprima_cetak_ktp_daftar_dari_baris($barisBaru)[1] === ['nama' => 'B', 'nik' => '2', 'alasan' => 'baru', 'ganti_foto' => 1]);
cek('teks pemilik memuat alasan dan ganti foto', str_contains(siprima_cetak_ktp_pemilik_teks($barisBaru), "1. A (NIK: 1)\nAlasan cetak: Hilang\nGanti foto: Tidak")
    && str_contains(siprima_cetak_ktp_pemilik_teks($barisBaru), "2. B (NIK: 2)\nAlasan cetak: Baru\nGanti foto: Ya – wajib datang ke kantor"));
cek('wajib datang ke kantor bila ada pemilik ganti foto', siprima_cetak_ktp_wajib_datang_kantor($barisBaru) === true
    && siprima_cetak_ktp_wajib_datang_kantor(['daftar_pemilik' => json_encode([['nama' => 'A', 'nik' => '1', 'alasan' => 'hilang', 'ganti_foto' => 0]])]) === false
    && siprima_cetak_ktp_wajib_datang_kantor(['nama_pemilik' => 'Budi', 'nik_pemilik' => '7501000000000201']) === false);
cek('data lama tanpa alasan: kunci baru tidak ditambahkan', siprima_cetak_ktp_daftar_dari_baris(['daftar_pemilik' => json_encode([['nama' => 'A', 'nik' => '1']])]) === [['nama' => 'A', 'nik' => '1']]);

$baru1 = siprima_cetak_ktp_dokumen_per_orang('milik_sendiri', false, 'line', 'baru');
cek('alasan Baru: KK/suket hilang KK menggantikan KTP-el/suket, selfie berlabel KK',
    array_keys($baru1) === ['kk_suket_baru', 'foto_selfie'] && str_contains($baru1['foto_selfie'], 'KK') && !isset($baru1['ktp_suket_hilang']));
cek('alasan lain memakai berkas standar', array_keys(siprima_cetak_ktp_dokumen_per_orang('milik_sendiri', false, 'line', 'hilang')) === ['ktp_suket_hilang', 'foto_selfie']);
cek('milik orang lain + Baru: surat kuasa dan selfie kuasa tetap',
    array_keys(siprima_cetak_ktp_dokumen_per_orang('milik_orang_lain', false, 'line', 'baru')) === ['kk_suket_baru', 'surat_kuasa_f107', 'selfie_kuasa_pemohon']);
cek('label berkas baru tersedia untuk operator', str_contains(siprima_cetak_ktp_dokumen_label('kk_suket_baru'), 'Kartu Keluarga'));
$kurang = siprima_cetak_ktp_dokumen_kurang('milik_sendiri', false, 2, [$d('kk_suket_baru', 0), $d('foto_selfie', 0), $d('ktp_suket_hilang', 1), $d('foto_selfie', 1)], 'line', ['baru', 'rusak']);
cek('dokumen kurang mengikuti alasan tiap pemilik (lengkap)', $kurang === []);
$kurang = siprima_cetak_ktp_dokumen_kurang('milik_sendiri', false, 2, [$d('ktp_suket_hilang', 0), $d('foto_selfie', 0), $d('ktp_suket_hilang', 1), $d('foto_selfie', 1)], 'line', ['baru', 'rusak']);
cek('pemilik Baru yang hanya mengunggah KTP-el tetap kurang berkas KK', count($kurang) === 1 && str_contains($kurang[0], 'Kartu Keluarga') && str_contains($kurang[0], 'pemilik ke-1'));
cek('tanpa daftar alasan perilaku lama (standar)', siprima_cetak_ktp_dokumen_kurang('milik_sendiri', false, 1, $lengkap1) === []);

$p = ['metode_pengambilan' => 'cod', 'alamat_pengiriman' => 'Dusun Mawar RT 01 Desa Contoh', 'no_hp_penerima' => '081234567890'];
cek('validasi pilihan: COD lengkap dan Ambil di Kantor valid', siprima_cetak_ktp_validasi_pilihan($p, $pil) === [] && $pil['metode'] === 'cod'
    && siprima_cetak_ktp_validasi_pilihan(['metode_pengambilan' => 'ambil_kantor'], $pil) === [] && $pil['metode'] === 'ambil_kantor');
// Penolakan COD bila ada pemilik ganti foto dijaga di cetak_ktp_pengambilan_halaman.php (dalam transaksi) dan diuji lewat HTTP.

echo "Status selesai = siap diambil\n";
cek('label selesai', siprima_cetak_ktp_status_label('selesai') === CETAK_KTP_LABEL_SELESAI);
cek('label sudah diterima setelah tahap terakhir (kantor dan COD)',
    siprima_cetak_ktp_status_label('selesai', 'sudah_diambil') === CETAK_KTP_LABEL_DITERIMA
    && siprima_cetak_ktp_status_label('selesai', 'diterima') === CETAK_KTP_LABEL_DITERIMA);
cek('label tetap siap diambil sebelum tahap terakhir (termasuk data lama dikirim)',
    siprima_cetak_ktp_status_label('selesai', null) === CETAK_KTP_LABEL_SELESAI
    && siprima_cetak_ktp_status_label('selesai', '') === CETAK_KTP_LABEL_SELESAI
    && siprima_cetak_ktp_status_label('selesai', 'dikirim') === CETAK_KTP_LABEL_SELESAI);
cek('tahap tidak mengubah label status lain', siprima_cetak_ktp_status_label('ditolak', 'diterima') === 'Ditolak');
cek('tahap final hanya sudah_diambil dan diterima',
    siprima_cetak_ktp_tahap_final('sudah_diambil') && siprima_cetak_ktp_tahap_final('diterima')
    && !siprima_cetak_ktp_tahap_final('dikirim') && !siprima_cetak_ktp_tahap_final(null));
cek('label lain tidak berubah', siprima_cetak_ktp_status_label('diproses') === 'Diproses');

echo "Pengambilan: Ambil di Kantor / COD\n";
cek('label metode & tahap', siprima_cetak_ktp_metode_label('ambil_kantor') === 'Ambil di Kantor' && siprima_cetak_ktp_metode_label('cod') === 'COD Pengiriman'
    && siprima_cetak_ktp_metode_label(null) === 'Belum memilih' && siprima_cetak_ktp_tahap_label('dikirim') === 'Dikirim' && siprima_cetak_ktp_tahap_label(null) === 'Belum ditandai');
cek('ambil di kantor valid, alamat/no HP tidak disimpan',
    siprima_cetak_ktp_validasi_pilihan(['metode_pengambilan' => 'ambil_kantor', 'alamat_pengiriman' => 'x', 'no_hp_penerima' => 'y'], $pl) === []
    && $pl === ['metode' => 'ambil_kantor', 'alamat' => null, 'no_hp' => null]);
cek('metode asing / array ditolak', count(siprima_cetak_ktp_validasi_pilihan(['metode_pengambilan' => 'kurir'], $pl)) === 1 && $pl === null
    && count(siprima_cetak_ktp_validasi_pilihan(['metode_pengambilan' => ['cod']], $pl)) === 1);
cek('COD tanpa alamat ditolak', count(siprima_cetak_ktp_validasi_pilihan(['metode_pengambilan' => 'cod', 'alamat_pengiriman' => '  ', 'no_hp_penerima' => '081234567890'], $pl)) === 1 && $pl === null);
cek('COD alamat > 255 ditolak', count(siprima_cetak_ktp_validasi_pilihan(['metode_pengambilan' => 'cod', 'alamat_pengiriman' => str_repeat('a', 256), 'no_hp_penerima' => '081234567890'], $pl)) === 1);
$alamatOk = 'Jl. Pangeran Hidayat, Desa Bongomeme';
foreach (['12345', '0712345678', '+1 8123456789', '08123', '0812345678901234', '0812abc45678'] as $hpSalah) {
    cek("no HP salah ditolak: $hpSalah", count(siprima_cetak_ktp_validasi_pilihan(['metode_pengambilan' => 'cod', 'alamat_pengiriman' => $alamatOk, 'no_hp_penerima' => $hpSalah], $pl)) === 1);
}
cek('COD lengkap: spasi/strip no HP dibersihkan, baris baru alamat dirapikan',
    siprima_cetak_ktp_validasi_pilihan(['metode_pengambilan' => 'cod', 'alamat_pengiriman' => " Jl. Pangeran Hidayat\nDesa Bongomeme ", 'no_hp_penerima' => '0812-3456 7890'], $pl) === []
    && $pl === ['metode' => 'cod', 'alamat' => 'Jl. Pangeran Hidayat Desa Bongomeme', 'no_hp' => '081234567890']);
cek('format +62 / 62 diterima', siprima_cetak_ktp_validasi_pilihan(['metode_pengambilan' => 'cod', 'alamat_pengiriman' => $alamatOk, 'no_hp_penerima' => '+6281234567890'], $pl) === []
    && siprima_cetak_ktp_validasi_pilihan(['metode_pengambilan' => 'cod', 'alamat_pengiriman' => $alamatOk, 'no_hp_penerima' => '6281234567890'], $pl) === []);
cek('ambil di kantor: belum ditandai -> sudah_diambil', siprima_cetak_ktp_tahap_berikutnya('ambil_kantor', null) === 'sudah_diambil' && siprima_cetak_ktp_tahap_berikutnya('ambil_kantor', '') === 'sudah_diambil');
cek('ambil di kantor tidak bisa "dikirim"', siprima_cetak_ktp_tahap_berikutnya('ambil_kantor', null) !== 'dikirim' && siprima_cetak_ktp_tahap_berikutnya('ambil_kantor', 'dikirim') === null);
cek('COD satu tahap: belum ditandai -> diterima', siprima_cetak_ktp_tahap_urutan('cod') === ['diterima'] && siprima_cetak_ktp_tahap_berikutnya('cod', null) === 'diterima');
cek('COD data lama: dikirim tetap lanjut ke diterima', siprima_cetak_ktp_tahap_berikutnya('cod', 'dikirim') === 'diterima');
cek('COD tidak bisa ke sudah_diambil', siprima_cetak_ktp_tahap_berikutnya('cod', 'sudah_diambil') === null);
cek('tahap final tanpa lanjutan', siprima_cetak_ktp_tahap_berikutnya('cod', 'diterima') === null && siprima_cetak_ktp_tahap_berikutnya('ambil_kantor', 'sudah_diambil') === null);
cek('belum memilih / metode asing: tidak ada tahap', siprima_cetak_ktp_tahap_berikutnya(null, null) === null && siprima_cetak_ktp_tahap_berikutnya('kurir', null) === null);
cek('boleh memilih setelah selesai hanya untuk pengajuan lama tanpa pilihan & belum ditandai',
    siprima_cetak_ktp_boleh_ganti_pilihan(['status' => 'selesai', 'metode_pengambilan' => null, 'tahap_pengambilan' => null])
    && !siprima_cetak_ktp_boleh_ganti_pilihan(['status' => 'selesai', 'metode_pengambilan' => 'cod', 'tahap_pengambilan' => null])
    && !siprima_cetak_ktp_boleh_ganti_pilihan(['status' => 'selesai', 'tahap_pengambilan' => 'dikirim'])
    && !siprima_cetak_ktp_boleh_ganti_pilihan(['status' => 'diproses', 'tahap_pengambilan' => null]));
$codA = ['metode_pengambilan' => 'cod', 'alamat_pengiriman' => 'Jl. A No. 1', 'no_hp_penerima' => '081234567890', 'tahap_pengambilan' => null];
cek('versi pengambilan stabil untuk data sama', siprima_cetak_ktp_versi_pengambilan($codA) === siprima_cetak_ktp_versi_pengambilan($codA));
cek('versi pengambilan berubah bila alamat/no HP/metode diganti',
    siprima_cetak_ktp_versi_pengambilan($codA) !== siprima_cetak_ktp_versi_pengambilan(array_merge($codA, ['alamat_pengiriman' => 'Jl. B No. 2']))
    && siprima_cetak_ktp_versi_pengambilan($codA) !== siprima_cetak_ktp_versi_pengambilan(array_merge($codA, ['no_hp_penerima' => '081299999999']))
    && siprima_cetak_ktp_versi_pengambilan($codA) !== siprima_cetak_ktp_versi_pengambilan(array_merge($codA, ['metode_pengambilan' => 'ambil_kantor'])));
$sumberProses = (string)file_get_contents(__DIR__ . '/../public/user/proses_cetak_ktp.php');
$sumberPilih = (string)file_get_contents(__DIR__ . '/../public/user/cetak_ktp_pengambilan_halaman.php');
cek('operator mencocokkan versi pengambilan sebelum menandai', str_contains($sumberProses, "hash_equals(siprima_cetak_ktp_versi_pengambilan(\$baris), \$versi_diminta)"));
cek('UPDATE pengambilan/syarat tidak menggeser updated_at', substr_count($sumberProses . $sumberPilih, 'UPDATE tb_cetak_ktp SET') === substr_count($sumberProses . $sumberPilih, 'updated_at = updated_at'));
$riwayat = [
    ['id' => 1, 'status' => 'diajukan', 'epoch' => 0, 'created_at_formatted' => '08:00 WITA'],
    ['id' => 2, 'status' => 'diproses', 'epoch' => 3600, 'created_at_formatted' => '09:00 WITA'],
    ['id' => 3, 'status' => 'selesai', 'epoch' => 9000, 'created_at_formatted' => '10:30 WITA'],
    ['id' => 4, 'status' => 'selesai', 'event_type' => 'pengambilan_pilih', 'epoch' => 90000, 'created_at_formatted' => 'besok', 'alasan' => 'Cara pengambilan dipilih: COD Pengiriman'],
    ['id' => 5, 'status' => 'selesai', 'event_type' => 'pengambilan_update', 'epoch' => 190000, 'created_at_formatted' => 'lusa', 'alasan' => 'Pengambilan KTP-el: Dikirim'],
];
foreach ([false, true] as $visual) {
    $timeline = serviceTrackingHtml($riwayat, $visual, 'selesai');
    cek('riwayat: event pengambilan tidak menggeser durasi' . ($visual ? ' (visual)' : ''),
        str_contains($timeline, 'Total pelayanan: 0 hari 2 jam 30 menit') && str_contains($timeline, 'Waktu proses: 0 hari 1 jam 30 menit')
        && str_contains($timeline, 'Pengambilan KTP-el'));
}

echo "Pengambilan: pemeriksaan statis\n";
$migrasi = (string)@file_get_contents(__DIR__ . '/../sql/20261023_cetak_ktp_pengambilan.sql');
cek('migrasi idempoten untuk 5 kolom, tanpa DROP/UPDATE data',
    substr_count($migrasi, 'information_schema.COLUMNS') === 5 && stripos($migrasi, 'DROP') === false && stripos($migrasi, 'UPDATE ') === false
    && str_contains($migrasi, "ENUM(''ambil_kantor'',''cod'')") && str_contains($migrasi, "ENUM(''sudah_diambil'',''dikirim'',''diterima'')"));
$halaman = (string)file_get_contents(__DIR__ . '/../public/user/cetak_ktp_pengambilan_halaman.php');
cek('halaman pemohon: anti-IDOR, CSRF, kunci baris, hanya selesai & belum ditandai',
    str_contains($halaman, 'WHERE id = ? AND id_user = ?') && str_contains($halaman, 'csrf_validate()') && str_contains($halaman, 'FOR UPDATE')
    && str_contains($halaman, "AND status = 'selesai' AND tahap_pengambilan IS NULL"));
cek('entry point pemohon umum & petugas desa memakai guard role',
    str_contains((string)file_get_contents(__DIR__ . '/../public/user/cetak_ktp_pengambilan.php'), 'middleware/user_only.php')
    && str_contains((string)file_get_contents(__DIR__ . '/../public/user/petugas_desa_cetak_ktp_pengambilan.php'), 'middleware/petugas_desa_only.php'));
$operator = (string)file_get_contents(__DIR__ . '/../public/user/proses_cetak_ktp.php');
$aksi = substr($operator, (int)strpos($operator, "'update_pengambilan'"), 8000);
cek('aksi operator: $boleh_akses, FOR UPDATE, tahap NULL-safe, terpisah dari serviceTrackingUpdate',
    str_contains($aksi, '$boleh_akses($baris)') && str_contains($aksi, 'FOR UPDATE') && str_contains($aksi, 'tahap_pengambilan <=> ?')
    && !str_contains($aksi, 'serviceTrackingUpdate') && !str_contains($aksi, 'SET status'));
cek('notifikasi selesai menunjuk cara pengambilan',
    str_contains((string)file_get_contents(__DIR__ . '/../public/functions/notifikasi.php'), 'Lihat cara pengambilan (ambil di kantor atau COD) di Status Permohonan.'));

echo "Syarat cetak (hadir di kantor / kurir resmi)\n";
$migrasiSyarat = (string)@file_get_contents(__DIR__ . '/../sql/20261026_cetak_ktp_syarat_cetak.sql');
cek('migrasi syarat idempoten untuk 5 kolom, tanpa DROP/UPDATE data',
    substr_count($migrasiSyarat, 'information_schema.COLUMNS') === 5 && stripos($migrasiSyarat, 'DROP') === false && stripos($migrasiSyarat, 'UPDATE ') === false
    && str_contains($migrasiSyarat, "ENUM(''gojek'',''grab'',''maxim'',''indrive'')"));
cek('kurir resmi hanya Gojek/Grab/Maxim/InDrive', array_keys(siprima_cetak_ktp_kurir_options()) === ['gojek', 'grab', 'maxim', 'indrive']);
cek('validasi kurir: resmi + centang lolos', siprima_cetak_ktp_validasi_kurir(['kurir' => 'maxim', 'konfirmasi_kurir' => '1'], $kr) === [] && $kr === 'maxim');
cek('validasi kurir: kurir pribadi / array / tanpa centang ditolak',
    count(siprima_cetak_ktp_validasi_kurir(['kurir' => 'pribadi', 'konfirmasi_kurir' => '1'], $kr)) === 1 && $kr === null
    && count(siprima_cetak_ktp_validasi_kurir(['kurir' => ['gojek'], 'konfirmasi_kurir' => '1'], $kr)) === 1
    && count(siprima_cetak_ktp_validasi_kurir(['kurir' => 'grab'], $kr)) === 1 && $kr === null);
cek('syarat: data lama tanpa metode tidak ditahan', siprima_cetak_ktp_syarat_cetak_kurang(['metode_pengambilan' => null]) === null);
cek('syarat ambil di kantor: butuh konfirmasi hadir',
    siprima_cetak_ktp_syarat_cetak_kurang(['metode_pengambilan' => 'ambil_kantor', 'hadir_dikonfirmasi_at' => null]) !== null
    && siprima_cetak_ktp_syarat_cetak_kurang(['metode_pengambilan' => 'ambil_kantor', 'hadir_dikonfirmasi_at' => '2026-10-26 09:00:00']) === null);
$codSiap = ['metode_pengambilan' => 'cod', 'kurir' => 'gojek', 'bukti_kurir' => 'uploads/ktp_el/x/bukti_kurir_1.jpg', 'kurir_dikonfirmasi_at' => '2026-10-26 09:00:00', 'hadir_dikonfirmasi_at' => '2026-10-26 10:00:00'];
cek('syarat COD: butuh kurir, screenshot, konfirmasi, dan kurir hadir',
    siprima_cetak_ktp_syarat_cetak_kurang($codSiap) === null
    && siprima_cetak_ktp_syarat_cetak_kurang(array_merge($codSiap, ['kurir' => null])) !== null
    && siprima_cetak_ktp_syarat_cetak_kurang(array_merge($codSiap, ['bukti_kurir' => null])) !== null
    && siprima_cetak_ktp_syarat_cetak_kurang(array_merge($codSiap, ['kurir_dikonfirmasi_at' => null])) !== null
    && str_contains((string)siprima_cetak_ktp_syarat_cetak_kurang(array_merge($codSiap, ['hadir_dikonfirmasi_at' => null])), 'kehadiran kurir'));
cek('teks syarat COD: tiga keadaan',
    str_contains(siprima_cetak_ktp_syarat_teks(['metode_pengambilan' => 'cod']), 'Menunggu pemohon')
    && str_contains(siprima_cetak_ktp_syarat_teks(array_merge($codSiap, ['hadir_dikonfirmasi_at' => null])), 'Menunggu kurir Gojek lapor')
    && str_contains(siprima_cetak_ktp_syarat_teks($codSiap), 'Kurir Gojek sudah hadir'));
cek('form: COD ditolak bila ada pemilik ganti foto',
    siprima_cetak_ktp_validasi_pengambilan_form(['metode_pengambilan' => 'cod', 'alamat_pengiriman' => $alamatOk, 'no_hp_penerima' => '081234567890'], [['ganti_foto' => 1]], $pf) !== [] && $pf === null
    && siprima_cetak_ktp_validasi_pengambilan_form(['metode_pengambilan' => 'ambil_kantor'], [['ganti_foto' => 1]], $pf) === [] && $pf['metode'] === 'ambil_kantor'
    && siprima_cetak_ktp_validasi_pengambilan_form([], [['ganti_foto' => 0]], $pf) !== []);
$tahan = substr($operator, (int)strpos($operator, "if (\$_POST['action'] === 'update_status')"), 900);
cek('operator: ke Diproses/Selesai ditahan syarat cetak pada baris terkunci (tetap Diajukan)',
    str_contains($tahan, "in_array(\$_POST['status'] ?? '', ['diproses', 'selesai'], true)") && str_contains($tahan, 'siprima_cetak_ktp_syarat_cetak_kurang($row)'));
cek('operator: opsi Diproses dinonaktifkan di form selama syarat belum terpenuhi',
    str_contains($operator, "array_diff(\$trackingTransitions['diajukan'], ['diproses'])"));
$aksiSyarat = substr($operator, (int)strpos($operator, "['konfirmasi_hadir', 'tolak_kurir']"), 3000);
cek('operator: konfirmasi hadir/tolak kurir dibatasi wilayah dan status',
    str_contains($aksiSyarat, '$boleh_akses($baris)') && substr_count($aksiSyarat, "status IN ('diajukan', 'diproses')") === 2);
cek('pemohon: konfirmasi kurir anti-IDOR, CSRF, validasi gambar',
    str_contains($halaman, "WHERE id = ? AND id_user = ? AND status IN ('diajukan', 'diproses') AND metode_pengambilan = 'cod'")
    && str_contains($halaman, 'siprima_validate_uploaded_image($bukti[') && substr_count($halaman, 'csrf_validate()') === 2);
foreach (['cetak_ktp.php', 'edit_cetak_ktp.php', 'petugas_desa_cetak_ktp.php', 'petugas_desa_edit_cetak_ktp.php'] as $formKtp) {
    $sumberForm = (string)file_get_contents(__DIR__ . '/../public/user/' . $formKtp);
    cek("form $formKtp: cara pengambilan dipilih & divalidasi saat mengajukan",
        str_contains($sumberForm, 'siprima_cetak_ktp_form_pengambilan(') && str_contains($sumberForm, 'siprima_cetak_ktp_validasi_pengambilan_form(')
        && str_contains($sumberForm, 'metode_pengambilan'));
}
cek('operator: Konfirmasi Hadir COD butuh screenshot; tolak kurir membatalkan konfirmasi hadir',
    str_contains($aksiSyarat, "(metode_pengambilan = 'cod' AND kurir_dikonfirmasi_at IS NOT NULL)")
    && str_contains($aksiSyarat, 'kurir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_oleh = NULL'));
cek('pemohon: ganti pesanan kurir membatalkan konfirmasi kurir hadir',
    str_contains($halaman, 'kurir_dikonfirmasi_at = NOW(), hadir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_oleh = NULL'));

echo "COD: foto KTP-el lama yang sudah digunting\n";
$alasanCod = fn(string ...$alasan) => ['daftar_pemilik' => json_encode(array_map(fn($a) => ['nama' => 'A', 'nik' => '1', 'alasan' => $a, 'ganti_foto' => 0], $alasan))];
cek('wajib bila alasan Rusak, Perubahan elemen data, atau Lainnya',
    siprima_cetak_ktp_wajib_bukti_ktp_lama($alasanCod('rusak')) && siprima_cetak_ktp_wajib_bukti_ktp_lama($alasanCod('perubahan_elemen'))
    && siprima_cetak_ktp_wajib_bukti_ktp_lama($alasanCod('lainnya')));
cek('tidak diminta bila semua Hilang/Baru atau data lama tanpa alasan',
    !siprima_cetak_ktp_wajib_bukti_ktp_lama($alasanCod('hilang')) && !siprima_cetak_ktp_wajib_bukti_ktp_lama($alasanCod('baru'))
    && !siprima_cetak_ktp_wajib_bukti_ktp_lama($alasanCod('hilang', 'baru')) && !siprima_cetak_ktp_wajib_bukti_ktp_lama(['nama_pemilik' => 'Budi', 'nik_pemilik' => '1']));
cek('satu pemilik Rusak di antara pemilik Hilang tetap wajib', siprima_cetak_ktp_wajib_bukti_ktp_lama($alasanCod('hilang', 'rusak')));
$codRusak = array_merge($codSiap, $alasanCod('rusak'), ['hadir_dikonfirmasi_at' => null, 'bukti_ktp_lama' => null]);
cek('syarat COD: alasan Rusak ditahan sampai foto ada',
    str_contains((string)siprima_cetak_ktp_syarat_cetak_kurang($codRusak), 'digunting') && str_contains(siprima_cetak_ktp_syarat_teks($codRusak), 'digunting')
    && str_contains((string)siprima_cetak_ktp_syarat_cetak_kurang(array_merge($codRusak, ['bukti_ktp_lama' => 'uploads/ktp_el/x/l.jpg'])), 'kehadiran kurir'));
cek('syarat COD: alasan Hilang langsung menunggu kurir, tanpa foto',
    str_contains((string)siprima_cetak_ktp_syarat_cetak_kurang(array_merge($codSiap, $alasanCod('hilang'), ['hadir_dikonfirmasi_at' => null])), 'kehadiran kurir'));
cek('syarat COD: kurir yang sudah hadir sebelum aturan ini tidak ikut ditahan',
    siprima_cetak_ktp_syarat_cetak_kurang(array_merge($codRusak, ['hadir_dikonfirmasi_at' => '2026-11-01 09:00:00'])) === null);
cek('syarat Ambil di Kantor tidak meminta foto',
    siprima_cetak_ktp_syarat_cetak_kurang(array_merge($alasanCod('rusak'), ['metode_pengambilan' => 'ambil_kantor', 'hadir_dikonfirmasi_at' => '2026-11-01 09:00:00'])) === null);
cek('pemohon: foto divalidasi di server, tersimpan bersama kurir, file baru dihapus bila gagal',
    str_contains($halaman, 'siprima_validate_uploaded_image($ktpLama[') && str_contains($halaman, 'bukti_kurir = ?, bukti_ktp_lama = ?, kurir_dikonfirmasi_at = NOW()')
    && str_contains($halaman, "bind_param('sssii', \$kurir, \$fileBaru, \$ktpLamaSimpan, \$id, \$ambilUserId)")
    && str_contains($halaman, "@unlink(__DIR__.'/'.\$ktpLamaBaru)"));
cek('operator: Konfirmasi Hadir ditolak bila foto wajib belum ada; tolak kurir menghapus kedua bukti',
    str_contains($aksiSyarat, "empty(\$baris['bukti_ktp_lama']) && siprima_cetak_ktp_wajib_bukti_ktp_lama(\$baris)")
    && str_contains($aksiSyarat, 'bukti_kurir = NULL, bukti_ktp_lama = NULL') && str_contains($aksiSyarat, "['bukti_kurir', 'bukti_ktp_lama']"));
cek('operator: foto tampil di detail, kolom ikut dimuat daftar',
    str_contains($operator, "'type' => 'bukti_ktp_lama'") && str_contains($operator, 't.bukti_kurir, t.bukti_ktp_lama,'));
foreach (['edit_cetak_ktp.php', 'petugas_desa_edit_cetak_ktp.php'] as $editKtp) {
    $sumberEdit = (string)file_get_contents(__DIR__ . '/../public/user/' . $editKtp);
    cek("$editKtp: ajukan ulang mengosongkan dan menghapus foto",
        str_contains($sumberEdit, 'bukti_kurir = NULL, bukti_ktp_lama = NULL') && str_contains($sumberEdit, "['bukti_kurir', 'bukti_ktp_lama']")
        && str_contains($sumberEdit, 'bukti_kurir, bukti_ktp_lama'));
}
$migrasiKtpLama = (string)@file_get_contents(__DIR__ . '/../sql/20261102_cetak_ktp_bukti_ktp_lama.sql');
cek('migrasi foto KTP-el lama idempoten, tanpa DROP/UPDATE data',
    substr_count($migrasiKtpLama, 'information_schema.COLUMNS') === 1 && str_contains($migrasiKtpLama, 'ADD COLUMN bukti_ktp_lama VARCHAR(255) NULL')
    && stripos($migrasiKtpLama, 'DROP') === false && stripos($migrasiKtpLama, 'UPDATE ') === false);

echo "Bukti pengambilan (nama pengambil / foto terima)\n";
cek('nama wajib saat Sudah Diambil dan Diterima, tidak saat Dikirim',
    siprima_cetak_ktp_tahap_wajib_nama('sudah_diambil') && siprima_cetak_ktp_tahap_wajib_nama('diterima')
    && !siprima_cetak_ktp_tahap_wajib_nama('dikirim') && !siprima_cetak_ktp_tahap_wajib_nama(null));
cek('foto hanya wajib saat Diterima (Ambil di Kantor tanpa foto)',
    siprima_cetak_ktp_tahap_wajib_foto('diterima') && !siprima_cetak_ktp_tahap_wajib_foto('sudah_diambil') && !siprima_cetak_ktp_tahap_wajib_foto(null));
cek('label: penerima untuk COD, pengambil untuk kantor',
    siprima_cetak_ktp_label_pengambil('cod') === 'Nama Penerima' && siprima_cetak_ktp_label_pengambil('ambil_kantor') === 'Nama Pengambil');
$migrasiBukti = (string)@file_get_contents(__DIR__ . '/../sql/20261101_cetak_ktp_bukti_pengambilan.sql');
cek('migrasi bukti idempoten untuk 2 kolom, tanpa DROP/UPDATE data',
    substr_count($migrasiBukti, 'information_schema.COLUMNS') === 2 && stripos($migrasiBukti, 'DROP') === false && stripos($migrasiBukti, 'UPDATE ') === false);
cek('aksi operator: foto divalidasi di server, file dihapus bila gagal, nama tidak masuk riwayat',
    str_contains($aksi, 'siprima_validate_uploaded_image($foto[') && str_contains($aksi, "@unlink(__DIR__ . '/' . \$file_bukti)")
    && str_contains($aksi, 'nama_pengambil = ?, bukti_pengambilan = ?') && !preg_match('/logPermohonanStatusHistory\([^;]*\$nama_pengambil/s', $aksi));
cek('form operator: multipart hanya bila wajib foto, tanpa foto untuk tahap lain',
    str_contains($operator, "\$ambil_wajib_foto ? ' enctype=\"multipart/form-data\"' : ''") && str_contains($operator, 'name="nama_pengambil"'));
foreach (['get_detail_permohonan_user.php', 'get_detail_permohonan_petugas_desa.php'] as $endpoint) {
    $sumberEndpoint = (string)file_get_contents(__DIR__ . '/../public/user/' . $endpoint);
    cek("$endpoint: foto bukti tidak terkirim ke pemohon, nama tetap terkirim",
        str_contains($sumberEndpoint, "unset(\$data['bukti_pengambilan']);") && !str_contains($sumberEndpoint, "unset(\$data['nama_pengambil']"));
}
cek('halaman pemohon tidak memuat foto bukti', !str_contains(str_replace('siprima_cetak_ktp_bukti_pengambilan_aktif', '', $halaman), 'bukti_pengambilan'));
cek('halaman pemohon: nama aman bila migrasi belum jalan', str_contains($halaman, "siprima_cetak_ktp_bukti_pengambilan_aktif(\$koneksi) ? 'nama_pengambil' : 'NULL AS nama_pengambil'"));
$petaDiterima = [5 => ['metode_pengambilan' => 'cod', 'tahap_pengambilan' => 'diterima', 'nama_pengambil' => 'Kurir <b>'],
    6 => ['metode_pengambilan' => 'ambil_kantor', 'tahap_pengambilan' => 'sudah_diambil', 'nama_pengambil' => 'Siti'],
    7 => ['metode_pengambilan' => 'cod', 'tahap_pengambilan' => 'diterima', 'nama_pengambil' => null],
    8 => ['metode_pengambilan' => 'cod', 'tahap_pengambilan' => 'dikirim', 'nama_pengambil' => 'Budi']];
$pesanDiterima = siprima_cetak_ktp_pesan_diterima($petaDiterima, ['jenis' => 'ktp', 'id' => 5, 'status' => 'selesai'], 'kotak"x');
cek('kartu status: nama penerima COD tampil dan di-escape', str_contains($pesanDiterima, 'Nama Penerima:') && str_contains($pesanDiterima, 'Kurir &lt;b&gt;') && str_contains($pesanDiterima, 'class="kotak&quot;x"'));
cek('kartu status: nama pengambil untuk Ambil di Kantor', str_contains(siprima_cetak_ktp_pesan_diterima($petaDiterima, ['jenis' => 'ktp', 'id' => 6, 'status' => 'selesai'], 'k'), 'Nama Pengambil:'));
cek('kartu status: kosong untuk data lama tanpa nama / belum final / bukan KTP / tidak ada di peta',
    siprima_cetak_ktp_pesan_diterima($petaDiterima, ['jenis' => 'ktp', 'id' => 7, 'status' => 'selesai'], 'k') === ''
    && siprima_cetak_ktp_pesan_diterima($petaDiterima, ['jenis' => 'ktp', 'id' => 8, 'status' => 'selesai'], 'k') === ''
    && siprima_cetak_ktp_pesan_diterima($petaDiterima, ['jenis' => 'kk', 'id' => 5, 'status' => 'selesai'], 'k') === ''
    && siprima_cetak_ktp_pesan_diterima($petaDiterima, ['jenis' => 'ktp', 'id' => 99, 'status' => 'selesai'], 'k') === '');

echo "Label sudah diterima di sisi pemohon\n";
$sumberFungsi = (string)file_get_contents(__DIR__ . '/../public/functions/cetak_ktp.php');
cek('info_pengambilan memuat selesai dan tahap, tetap dibatasi id_user',
    str_contains($sumberFungsi, "['diajukan', 'diproses', 'selesai']") && str_contains($sumberFungsi, "SELECT id, metode_pengambilan, hadir_dikonfirmasi_at, tahap_pengambilan, ' . \$kolomNama . ' FROM tb_cetak_ktp")
    && str_contains($sumberFungsi, ") AND id_user = ?'"));
foreach (['status_permohonan.php' => 2, 'petugas_desa_status_permohonan.php' => 1] as $hal => $jumlah) {
    $sumberHal = (string)file_get_contents(__DIR__ . '/../public/user/' . $hal);
    cek("$hal: badge memakai tahap, modal memakai ktp_diterima",
        substr_count($sumberHal, "getStatusBadge(\$row['status'], (string)\$row['jenis'], \$tahap_ambil(\$row))") === $jumlah
        && str_contains($sumberHal, "((\$r['jenis'] ?? '') === 'kia' ? \$kia_ambil_map : \$ktp_ambil_map)[(int)\$r['id']]['tahap_pengambilan'] ?? null")
        && str_contains($sumberHal, 'siprima_cetak_ktp_status_label($status, $tahap)') && substr_count($sumberHal, 'data.ktp_diterima') === 3
        && substr_count($sumberHal, 'siprima_cetak_ktp_pesan_diterima($ktp_ambil_map, $row') === $jumlah
        && str_contains($sumberHal, 'escapeHtml(data.nama_pengambil)'));
}
foreach (['get_detail_permohonan_user.php', 'get_detail_permohonan_petugas_desa.php'] as $endpoint) {
    $sumberEndpoint = (string)file_get_contents(__DIR__ . '/../public/user/' . $endpoint);
    cek("$endpoint: label dan ktp_diterima mengikuti tahap",
        str_contains($sumberEndpoint, "siprima_cetak_ktp_status_label(\$data['status'] ?? '', \$data['tahap_pengambilan'] ?? null)")
        && str_contains($sumberEndpoint, "\$data['ktp_diterima'] = siprima_cetak_ktp_tahap_final("));
}
cek('halaman Pengambilan: label mengikuti tahap', str_contains($halaman, "siprima_cetak_ktp_status_label(\$row['status'], \$row['tahap_pengambilan'])"));

$petaHadir = [5 => ['metode_pengambilan' => 'ambil_kantor', 'hadir_dikonfirmasi_at' => null], 6 => ['metode_pengambilan' => 'ambil_kantor', 'hadir_dikonfirmasi_at' => '2026-10-26 09:00:00'],
    7 => ['metode_pengambilan' => 'cod', 'hadir_dikonfirmasi_at' => null]];
$pesanFo = siprima_cetak_ktp_pesan_front_office($petaHadir, ['jenis' => 'ktp', 'id' => 5, 'status' => 'diajukan'], 'kotak"x');
cek('kartu status: pesan front office untuk Ambil di Kantor yang belum hadir (kelas di-escape)',
    str_contains($pesanFo, 'petugas front office') && str_contains($pesanFo, 'class="kotak&quot;x"')
    && str_contains(siprima_cetak_ktp_pesan_front_office($petaHadir, ['jenis' => 'ktp', 'id' => 5, 'status' => 'diproses'], 'k', true), 'Minta pemohon datang'));
cek('kartu status: tanpa pesan bila sudah hadir / COD / selesai / bukan KTP / tidak ada di peta',
    siprima_cetak_ktp_pesan_front_office($petaHadir, ['jenis' => 'ktp', 'id' => 6, 'status' => 'diajukan'], 'k') === ''
    && siprima_cetak_ktp_pesan_front_office($petaHadir, ['jenis' => 'ktp', 'id' => 7, 'status' => 'diajukan'], 'k') === ''
    && siprima_cetak_ktp_pesan_front_office($petaHadir, ['jenis' => 'ktp', 'id' => 5, 'status' => 'selesai'], 'k') === ''
    && siprima_cetak_ktp_pesan_front_office($petaHadir, ['jenis' => 'kk', 'id' => 5, 'status' => 'diajukan'], 'k') === ''
    && siprima_cetak_ktp_pesan_front_office($petaHadir, ['jenis' => 'ktp', 'id' => 99, 'status' => 'diajukan'], 'k') === '');
foreach (['status_permohonan.php' => 2, 'petugas_desa_status_permohonan.php' => 1] as $halamanStatus => $jumlah) {
    $sumberStatus = (string)file_get_contents(__DIR__ . '/../public/user/' . $halamanStatus);
    cek("$halamanStatus: pesan front office di kartu ($jumlah tata letak), peta dibatasi akun",
        substr_count($sumberStatus, 'siprima_cetak_ktp_pesan_front_office($ktp_ambil_map, $row') === $jumlah
        && str_contains($sumberStatus, 'siprima_cetak_ktp_info_pengambilan($koneksi, $permohonan, $user_id)'));
}
cek('fitur klaim loket sudah dihapus', !is_file(__DIR__ . '/../public/functions/permohonan_loket.php') && !is_file(__DIR__ . '/../public/user/klaim_loket.php'));

echo "Pendaftaran tabel\n";
cek('pelacakan status', in_array('tb_cetak_ktp', serviceTrackingTables(), true));
cek('jenis ktp -> tabel', serviceTrackingTableForKind('ktp') === 'tb_cetak_ktp' && serviceTrackingTableForKind('Cetak KTP-el') === 'tb_cetak_ktp');
cek('komentar', komentar_permohonan_is_allowed_source_table('tb_cetak_ktp') && komentar_permohonan_map_jenis('ktp') === 'tb_cetak_ktp');
cek('notifikasi', (notifikasiLayananMap()['tb_cetak_ktp']['subjek'] ?? '') === 'nama_pemilik');
cek('tautan notifikasi operator ke menu Cetak KTP-el', notifikasiTautanPenerima('operator', 'tb_cetak_ktp', 12) === '../user/proses_cetak_ktp.php?detail_id=12');
cek('tautan notifikasi operator layanan lain tidak berubah', str_starts_with((string)notifikasiTautanPenerima('operator', 'tb_kartukeluarga', 3), '../user/proses_pengajuan.php?detail_id=3'));
cek('kinerja operator', isset(kinerjaServices()['tb_cetak_ktp']));
cek('filter laporan admin', in_array('Cetak KTP-el', LaporanFilter::LAYANAN, true));
cek('tanpa dokumen hasil PDF (kartu fisik)', !in_array('tb_cetak_ktp', dokumen_hasil_allowed_source_tables(), true));
cek('tanpa konfirmasi email (kartu fisik)', !in_array('tb_cetak_ktp', email_delivery_tables(), true));

echo "\n" . ($failures === 0 ? "SEMUA PEMERIKSAAN LULUS\n" : "{$failures} PEMERIKSAAN GAGAL\n");
exit($failures === 0 ? 0 : 1);
