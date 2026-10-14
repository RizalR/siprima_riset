<?php
declare(strict_types=1);

// Uji validasi form Perubahan Data KK (per orang + nama ayah/ibu) dan teks detail anggota,
// tanpa menyentuh database maupun sesi.
// Jalankan: php tests/kk_perubahan_data_test.php

require_once __DIR__ . '/../public/functions/formulir_f101.php';
require_once __DIR__ . '/../public/functions/kk_kategori.php';

$failures = 0;

function cek(string $judul, bool $lulus, string $catatan = ''): void
{
    global $failures;
    if (!$lulus) $failures++;
    printf("  [%s] %s%s\n", $lulus ? ' OK ' : 'GAGAL', $judul, $catatan === '' ? '' : ' — ' . $catatan);
}

/** POST sintetis: tiap orang [nama, nik, pendidikan, nama_ayah, nama_ibu]. */
function postOrang(array $orang): array
{
    $post = ['anggota_nama' => [], 'anggota_nik' => [], 'anggota_hubungan' => [],
        'anggota_pendidikan' => [], 'anggota_nama_ayah' => [], 'anggota_nama_ibu' => []];
    foreach ($orang as [$nama, $nik, $pendidikan, $ayah, $ibu]) {
        $post['anggota_nama'][] = $nama;
        $post['anggota_nik'][] = $nik;
        $post['anggota_hubungan'][] = '';
        $post['anggota_pendidikan'][] = $pendidikan;
        $post['anggota_nama_ayah'][] = $ayah;
        $post['anggota_nama_ibu'][] = $ibu;
    }
    return $post;
}

$nik1 = '7501010101900001';
$nik2 = '7501010101900002';

$daftar = null;
$err = siprima_kk_perubahan_validasi(postOrang([
    ['BUDI', $nik1, 'SLTA/Sederajat', 'AHMAD', ''],
    ['SITI', $nik2, '', '', 'AMINAH'],
]), '', $daftar);
cek('dua orang dengan perubahan diterima', $err === [] && count($daftar) === 2, implode('; ', $err));
cek('nama ayah tersimpan', ($daftar[0]['nama_ayah'] ?? '') === 'AHMAD');
cek('nama ibu tersimpan', ($daftar[1]['nama_ibu'] ?? '') === 'AMINAH');
cek('field kosong tidak ditulis', !isset($daftar[0]['nama_ibu']) && !isset($daftar[1]['pendidikan']));

cek('NIK kosong ditolak', siprima_kk_perubahan_validasi(postOrang([['BUDI', '', '', 'AHMAD', '']]), '', $daftar) !== []);
cek('NIK bukan 16 digit ditolak', siprima_kk_perubahan_validasi(postOrang([['BUDI', '12345', '', 'AHMAD', '']]), '', $daftar) !== []);
cek('nama kosong ditolak', siprima_kk_perubahan_validasi(postOrang([
    ['BUDI', $nik1, '', 'AHMAD', ''],
    ['', $nik2, '', 'X', ''],
]), '', $daftar) !== []);
cek('tanpa daftar orang ditolak', siprima_kk_perubahan_validasi([], '', $daftar) !== []);

cek('orang tanpa data yang diubah ditolak',
    siprima_kk_perubahan_validasi(postOrang([['BUDI', $nik1, '', '', '']]), '', $daftar) !== []);
cek('orang tanpa data yang diubah diterima bila keterangan diisi',
    siprima_kk_perubahan_validasi(postOrang([['BUDI', $nik1, '', '', '']]), 'Perbaikan nama karena salah ketik', $daftar) === []);

$p = postOrang([['BUDI', $nik1, '', 'AHMAD', ''], ['SITI', $nik2, '', 'X', '']]);
array_pop($p['anggota_nama_ibu']);
cek('array nama ibu tidak sama panjang ditolak', siprima_kk_perubahan_validasi($p, '', $daftar) !== []);

cek('pilihan pendidikan di luar daftar ditolak',
    siprima_kk_perubahan_validasi(postOrang([['BUDI', $nik1, 'S9', '', '']]), '', $daftar) !== []);

$teks = siprima_kk_anggota_teks(json_encode([['nama' => 'BUDI', 'nik' => $nik1, 'nama_ayah' => 'AHMAD', 'pendidikan' => 'Strata II']]));
cek('teks detail memuat nama ayah dan pendidikan',
    strpos($teks, 'Nama Ayah: AHMAD') !== false && strpos($teks, 'Pendidikan Terakhir: Strata II') !== false, $teks);
cek('teks detail JSON kosong menjadi tanda strip', siprima_kk_anggota_teks('') === '-' && siprima_kk_anggota_teks(null) === '-');

// Cetak biodata: beberapa orang per permohonan, nama + NIK wajib, NIK tidak boleh kembar.
$bio = static fn(array $orang): array => ['anggota_nama' => array_column($orang, 0), 'anggota_nik' => array_column($orang, 1)];
cek('biodata dua orang diterima',
    siprima_kk_biodata_validasi($bio([['BUDI', $nik1], ['SITI', $nik2]]), $daftar) === []
    && $daftar === [['nama' => 'BUDI', 'nik' => $nik1], ['nama' => 'SITI', 'nik' => $nik2]]);
cek('biodata nama kosong ditolak', siprima_kk_biodata_validasi($bio([['BUDI', $nik1], ['', $nik2]]), $daftar) !== []);
cek('biodata NIK salah ditolak', siprima_kk_biodata_validasi($bio([['BUDI', '123']]), $daftar) !== []);
cek('biodata NIK kembar ditolak', siprima_kk_biodata_validasi($bio([['BUDI', $nik1], ['SITI', $nik1]]), $daftar) !== []);
cek('biodata tanpa orang ditolak', siprima_kk_biodata_validasi([], $daftar) !== []);
$p = $bio([['BUDI', $nik1], ['SITI', $nik2]]);
array_pop($p['anggota_nik']);
cek('biodata array NIK tidak sama panjang ditolak', siprima_kk_biodata_validasi($p, $daftar) !== []);
cek('biodata lebih dari batas ditolak', siprima_kk_biodata_validasi($bio(array_fill(0, SIPRIMA_F101_MAX_ANGGOTA + 1, ['X', $nik1])), $daftar) !== []);
$teks = siprima_kk_anggota_teks(json_encode([['nama' => 'BUDI', 'nik' => $nik1]]));
cek('teks detail biodata tanpa hubungan', $teks === "1. BUDI (NIK: {$nik1})", $teks);

cek('label KK hilang diperbarui', strpos(siprima_kk_kategori_label('kk_hilang'), 'TTE Barcode') !== false);
cek('dokumen wajib KK hilang menerima KK lama',
    siprima_kk_dokumen_label('kk_hilang', 'suket_kehilangan_kk') === 'Surat Keterangan Hilang KK / KK Lama');

echo "\n" . ($failures === 0 ? "SEMUA PEMERIKSAAN LULUS\n" : "{$failures} PEMERIKSAAN GAGAL\n");
exit($failures === 0 ? 0 : 1);
