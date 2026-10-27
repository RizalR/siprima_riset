<?php
declare(strict_types=1);

// Tes fungsi murni SIP PKK: jenis laporan, berkas wajib per jenis, isian khusus jenis,
// dokumen laporan yang dilampirkan ke permohonan tindak lanjut, dan tautan pindah datang.
require_once __DIR__ . '/../public/functions/sip_pkk.php';

$gagal = 0;
function cek(string $nama, bool $kondisi): void
{
    global $gagal;
    echo ($kondisi ? '[LULUS] ' : '[GAGAL] ') . $nama . "\n";
    if (!$kondisi) $gagal++;
}

cek('empat jenis laporan termasuk pindah datang', array_keys(siprima_laporan_jenis_options()) === ['lahir', 'mati', 'rentan_adminduk', 'pindah_datang']);
cek('pindah datang ditindaklanjuti ke Pindah Masuk', SIPRIMA_LAPORAN_TUJUAN['pindah_datang'] === 'tb_pindah_online'
    && siprima_laporan_layanan_label('tb_pindah_online') === 'Pindah Masuk'
    && siprima_laporan_url_permohonan(['id_lapor' => 7, 'jenis_peristiwa' => 'pindah_datang']) === 'petugas_desa_pindah_online.php?lapor_id=7');
cek('jenis lama tetap ke tujuan lama', siprima_laporan_url_permohonan(['id_lapor' => 3, 'jenis_peristiwa' => 'mati']) === 'petugas_desa_akta_kematian.php?lapor_id=3'
    && siprima_laporan_url_permohonan(['id_lapor' => 3, 'jenis_peristiwa' => 'rentan_adminduk']) === 'petugas_desa_kk.php?lapor_id=3');

cek('berkas wajib lahir', array_keys(siprima_laporan_berkas_wajib('lahir')) === ['surat_keterangan_lahir', 'kk_suket_hilang', 'foto_pegang_suket_lahir']);
cek('berkas wajib kematian', array_keys(siprima_laporan_berkas_wajib('mati')) === ['identitas_meninggal', 'foto_bersama_keluarga']);
cek('berkas wajib rentan = foto petugas dasawisma bersama warga (tipe lama foto_selfie)',
    siprima_laporan_berkas_wajib('rentan_adminduk') === ['foto_selfie' => 'Foto Petugas Dasawisma Bersama Warga']);
cek('berkas wajib pindah datang', array_keys(siprima_laporan_berkas_wajib('pindah_datang')) === ['foto_pegang_ktp_kk', 'kk_suket_hilang', 'ktp_suket_hilang']);
cek('jenis asing tanpa berkas wajib', siprima_laporan_berkas_wajib('admin') === []);
cek('label berkas baru & lama', siprima_laporan_dokumen_label('identitas_meninggal') === 'Foto Identitas yang Meninggal (KK/KTP)'
    && siprima_laporan_dokumen_label('kk') === 'Kartu Keluarga' && siprima_laporan_dokumen_label('lainnya') === 'Dokumen Lainnya');

$lahirOk = ['jenis_kelamin' => 'P', 'anak_ke' => '2', 'nik_ayah' => '7501010101010001', 'nik_ibu' => '7501010101010002'];
[$d, $e] = siprima_laporan_isian_jenis($lahirOk, 'lahir');
cek('isian lahir lengkap lolos', $e === [] && $d['jenis_kelamin'] === 'P' && $d['anak_ke'] === 2 && $d['nik_ibu'] === '7501010101010002' && $d['alamat_asal'] === null);
[, $e] = siprima_laporan_isian_jenis(['jenis_kelamin' => 'X', 'anak_ke' => '0', 'nik_ayah' => '123', 'nik_ibu' => ''], 'lahir');
cek('isian lahir salah: JK, anak ke, NIK ayah, NIK ibu ditolak', count($e) === 4);
[, $e] = siprima_laporan_isian_jenis(['anak_ke' => ['1']] + $lahirOk, 'lahir');
cek('anak ke berupa array ditolak', count($e) === 1);
[$d, $e] = siprima_laporan_isian_jenis(['alamat_asal' => 'Jl. Merdeka 1, Manado', 'alamat_tujuan' => 'Dusun II RT 01'], 'pindah_datang');
cek('isian pindah lengkap lolos', $e === [] && $d['alamat_asal'] === 'Jl. Merdeka 1, Manado' && $d['anak_ke'] === null);
[, $e] = siprima_laporan_isian_jenis(['alamat_asal' => '', 'alamat_tujuan' => str_repeat('a', 256)], 'pindah_datang');
cek('alamat pindah kosong / >255 ditolak', count($e) === 2);
[$d, $e] = siprima_laporan_isian_jenis($lahirOk, 'mati');
cek('isian khusus tidak berlaku untuk kematian', $e === [] && array_filter($d) === []);

$laporan = ['id_lapor' => 9, 'dokumen' => json_encode([
    ['path' => 'uploads/laporan_peristiwa/F1/foto_pegang_ktp_kk_1.jpg', 'type' => 'foto_pegang_ktp_kk', 'size' => 10],
    ['path' => 'uploads/laporan_peristiwa/F1/kk_suket_hilang_1.jpg', 'type' => 'kk_suket_hilang'],
    ['path' => 'uploads/laporan_peristiwa/F1/ktp_suket_hilang_1.jpg', 'type' => 'ktp_suket_hilang'],
    ['path' => 'uploads/laporan_peristiwa/../akta/x.jpg', 'type' => 'kk_suket_hilang'],
    ['path' => 'uploads/akta_kelahiran/F2/x.jpg', 'type' => 'kk_suket_hilang'],
])];
$pindah = siprima_laporan_dokumen_terlampir($laporan, 'tb_pindah_online');
cek('dokumen pindah dipetakan ke tipe Pindah Masuk, path sama (tidak disalin)',
    array_column($pindah, 'type') === ['foto_pemohon', 'kk_ktp', 'lainnya']
    && $pindah[0]['path'] === 'uploads/laporan_peristiwa/F1/foto_pegang_ktp_kk_1.jpg' && $pindah[0]['dari_laporan'] === 9);
cek('path di luar uploads/laporan_peristiwa/ atau berisi .. tidak dilampirkan', count($pindah) === 3);
cek('dokumen lahir: suket lahir & KK/suket hilang KK memenuhi syarat akta',
    array_column(siprima_laporan_dokumen_terlampir(['id_lapor' => 1, 'dokumen' => json_encode([
        ['path' => 'uploads/laporan_peristiwa/F/a.jpg', 'type' => 'surat_keterangan_lahir'],
        ['path' => 'uploads/laporan_peristiwa/F/b.jpg', 'type' => 'kk_suket_hilang'],
        ['path' => 'uploads/laporan_peristiwa/F/c.jpg', 'type' => 'foto_pegang_suket_lahir'],
    ])], 'tb_akta_kelahiran'), 'type') === ['surat_keterangan_lahir', 'kk', 'lainnya']);
cek('dokumen kematian: identitas yang meninggal -> kk_ktp_meninggal',
    array_column(siprima_laporan_dokumen_terlampir(['id_lapor' => 1, 'dokumen' => json_encode([
        ['path' => 'uploads/laporan_peristiwa/F/a.jpg', 'type' => 'identitas_meninggal'],
        ['path' => 'uploads/laporan_peristiwa/F/b.jpg', 'type' => 'foto_bersama_keluarga'],
    ])], 'tb_akta_kematian'), 'type') === ['kk_ktp_meninggal', 'lainnya']);
cek('tujuan tanpa peta / JSON rusak: tidak ada lampiran', siprima_laporan_dokumen_terlampir($laporan, 'tb_kartukeluarga') === []
    && siprima_laporan_dokumen_terlampir(['id_lapor' => 1, 'dokumen' => '{rusak'], 'tb_pindah_online') === []);
$dokSlot = [
    ['path' => 'uploads/laporan_peristiwa/F/a.jpg', 'type' => 'kk', 'original_name' => '<b>KK</b>'],
    ['path' => 'uploads/laporan_peristiwa/F/b.jpg', 'type' => 'lainnya', 'original_name' => 'Foto warga'],
];
$html = siprima_laporan_dokumen_terlampir_html($dokSlot, __DIR__);
cek('kotak umum hanya berkas tanpa slot (lainnya)', str_contains($html, 'Foto warga') && !str_contains($html, 'KK'));
cek('kotak umum kosong bila semua berkas punya slot', siprima_laporan_dokumen_terlampir_html([$dokSlot[0]], __DIR__) === '');
$slot = siprima_laporan_dokumen_slot_html($dokSlot, 'kk', __DIR__);
cek('slot menampilkan berkas laporan bertipe sama (di-escape)', str_contains($slot, 'Terlampir dari laporan dasawisma') && str_contains($slot, '&lt;b&gt;KK&lt;/b&gt;') && !str_contains($slot, '<b>KK</b>'));
cek('slot kosong untuk tipe yang tidak ada di laporan', siprima_laporan_dokumen_slot_html($dokSlot, 'buku_nikah', __DIR__) === '');
cek('unggahan baru bertipe sama menggantikan berkas laporan; lainnya tetap',
    array_column(siprima_laporan_dokumen_tanpa_tipe($dokSlot, ['kk']), 'type') === ['lainnya']
    && count(siprima_laporan_dokumen_tanpa_tipe($dokSlot, ['buku_nikah', 'lainnya'])) === 2);
foreach (['user/petugas_desa_akta_kelahiran.php', 'user/petugas_desa_akta_kematian.php'] as $f) {
    $isi = (string)file_get_contents(__DIR__ . '/../public/' . $f);
    cek("$f: saksi 1 otomatis dari petugas dasawisma pelapor (hanya saat dibuka dari laporan)",
        str_contains($isi, 'siprima_laporan_saksi_dasawisma($koneksi, $laporan)') && str_contains($isi, "'nama_saksi1' => \$saksi_dasawisma['nama']"));
}

$sumber = static fn(string $f): string => (string)file_get_contents(__DIR__ . '/../public/' . $f);
$pindahForm = $sumber('user/petugas_desa_pindah_online.php');
cek('form pindah masuk: tindak lanjut laporan dicek desa, ditautkan dalam transaksi',
    str_contains($pindahForm, "siprima_laporan_tindak_lanjut(\$koneksi, \$lapor_id, 'tb_pindah_online'")
    && str_contains($pindahForm, 'begin_transaction()') && str_contains($pindahForm, "siprima_laporan_tautkan(\$koneksi, \$laporan, 'tb_pindah_online'")
    && str_contains($pindahForm, '$koneksi->rollback()'));
foreach (['user/petugas_desa_pindah_online.php' => 'tb_pindah_online', 'user/petugas_desa_akta_kelahiran.php' => 'tb_akta_kelahiran', 'user/petugas_desa_akta_kematian.php' => 'tb_akta_kematian'] as $f => $tabel) {
    $isi = $sumber($f);
    cek("$f: dokumen laporan terlampir otomatis dan dihitung sebagai dokumen wajib",
        str_contains($isi, "siprima_laporan_dokumen_terlampir(\$laporan, '$tabel')") && str_contains($isi, '$uploadedDocTypes = $tipe_dari_laporan;')
        && str_contains($isi, "siprima_laporan_dokumen_tanpa_tipe(\$dokumen_laporan, array_column(\$uploadedFiles, 'type'))")
        && str_contains($isi, 'siprima_laporan_dokumen_slot_html($dokumen_laporan, '));
}
foreach (['user_dasawisma/dasawisma_lapor_peristiwa.php', 'user_dasawisma/dasawisma_edit_laporan.php'] as $f) {
    $isi = $sumber($f);
    cek("$f: jenis di-whitelist, berkas wajib & isian per jenis dari sip_pkk.php",
        str_contains($isi, 'siprima_laporan_jenis_options()[$jenis_peristiwa]') && str_contains($isi, 'siprima_laporan_berkas_wajib(')
        && str_contains($isi, 'siprima_laporan_isian_jenis($_POST, $jenis_peristiwa)') && !str_contains($isi, 'Foto Selfie Pemohon'));
}
$migrasi = (string)@file_get_contents(__DIR__ . '/../sql/20261027_laporan_peristiwa_dasawisma.sql');
cek('migrasi idempoten (6 cek information_schema), tanpa DROP/UPDATE data',
    substr_count($migrasi, 'information_schema.COLUMNS') === 6 && stripos($migrasi, 'DROP') === false && stripos($migrasi, 'UPDATE ') === false
    && str_contains($migrasi, "''pindah_datang''"));

echo $gagal === 0 ? "\nSEMUA LULUS\n" : "\n$gagal GAGAL\n";
exit($gagal === 0 ? 0 : 1);
