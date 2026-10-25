<?php
declare(strict_types=1);

// Tes fungsi murni penanda loket: daftar tabel, lencana, tombol aksi operator, pemetaan jenis -> tabel.
require_once __DIR__ . '/../public/functions/antrian_permohonan.php';
require_once __DIR__ . '/../public/functions/permohonan_loket.php';
if (!function_exists('csrf_input')) {
    function csrf_input(): string { return '<input type="hidden" name="csrf_token" value="x">'; }
}

$gagal = 0;
function cek(string $nama, bool $kondisi): void
{
    global $gagal;
    echo ($kondisi ? '[LULUS] ' : '[GAGAL] ') . $nama . "\n";
    if (!$kondisi) $gagal++;
}

cek('daftar tabel loket = 6 tabel permohonan, tanpa tb_users', count(PERMOHONAN_LOKET_TABEL) === 6 && !in_array('tb_users', PERMOHONAN_LOKET_TABEL, true));
cek('semua tabel sumber antrean ada di daftar loket', (function () {
    foreach (antrianPermohonanSources() as $items) foreach ($items as $def) if (!in_array($def[0], PERMOHONAN_LOKET_TABEL, true)) return false;
    return true;
})());
cek('lencana: loket, klaim, kosong', str_contains(loketBadge('loket'), 'loket-ya') && str_contains(loketBadge('klaim'), 'loket-klaim') && loketBadge(null) === '' && loketBadge('x') === '');
cek('jenis ktp -> tb_cetak_ktp; jenis tak dikenal -> null', permohonanLoketTabelDariJenis('ktp') === 'tb_cetak_ktp' && permohonanLoketTabelDariJenis('ngawur') === null);

$html = loketAksiOperator('tb_cetak_ktp', 7, null, true);
cek('tanpa tanda: hanya "Tandai Loket", memuat CSRF dan id', substr_count($html, '<form') === 1 && str_contains($html, 'Tandai Loket') && str_contains($html, 'csrf_token') && str_contains($html, 'value="7"'));
$html = loketAksiOperator('tb_cetak_ktp', 7, 'klaim', true);
cek('klaim: Konfirmasi + Tolak', str_contains($html, 'Konfirmasi Loket') && str_contains($html, 'Tolak Klaim') && substr_count($html, '<form') === 2);
$html = loketAksiOperator('tb_cetak_ktp', 7, 'klaim', false);
cek('klaim tanpa hak tandai: hanya Tolak', !str_contains($html, 'Konfirmasi Loket') && str_contains($html, 'Tolak Klaim'));
cek('loket: hanya Batalkan; tanpa hak & tanpa tanda: kosong', str_contains(loketAksiOperator('tb_cetak_ktp', 7, 'loket', true), 'Batalkan Tanda Loket') && loketAksiOperator('tb_cetak_ktp', 7, null, false) === '');
cek('nama tabel di-escape pada form', !str_contains(loketAksiOperator('a"b', 1, null, true), 'value="a"b"'));

echo $gagal === 0 ? "\nSEMUA LULUS\n" : "\n$gagal GAGAL\n";
exit($gagal === 0 ? 0 : 1);
