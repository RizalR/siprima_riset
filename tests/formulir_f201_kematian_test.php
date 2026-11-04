<?php
declare(strict_types=1);

// Uji renderer lembar data setara F-2.01 (Akta Kematian) tanpa menyentuh database maupun sesi.
// Jalankan: php tests/formulir_f201_kematian_test.php [direktori_output]

require_once __DIR__ . '/../public/functions/formulir_f201_kematian.php';

$outDir = rtrim($argv[1] ?? sys_get_temp_dir(), '/\\');
$failures = 0;

function cek(string $judul, bool $lulus, string $catatan = ''): void
{
    global $failures;
    if (!$lulus) $failures++;
    printf("  [%s] %s%s\n", $lulus ? ' OK ' : 'GAGAL', $judul, $catatan === '' ? '' : ' — ' . $catatan);
}

function ttdDummy(int $w = 600, int $h = 200): string
{
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
    imagealphablending($im, true);
    imagesetthickness($im, 6);
    $tinta = imagecolorallocate($im, 20, 30, 90);
    $prevX = 40; $prevY = (int)($h / 2);
    for ($x = 40; $x < $w - 40; $x += 10) {
        $y = (int)($h / 2 + sin($x / 28) * ($h / 4) - cos($x / 61) * ($h / 8));
        imageline($im, $prevX, $prevY, $x, $y, $tinta);
        $prevX = $x; $prevY = $y;
    }
    ob_start();
    imagepng($im);
    $png = (string)ob_get_clean();
    unset($im);
    return $png;
}

function dataUrl(string $png): string
{
    return 'data:image/png;base64,' . base64_encode($png);
}

$dataLengkap = [
    'nama_meninggal' => 'Hasan Mahmud Pakaya',
    'nik_meninggal' => '7501015012800001',
    'tempat' => 'Kabupaten Gorontalo',
    'tanggal_kematian' => '2026-09-15',
    'jam_kematian' => '14:35',
    'anak_ke' => '3',
    'nama_ayah' => 'Ibrahim Pakaya',
    'nik_ayah' => '7501010101500001',
    'nama_ibu' => 'Sitti Rahma Hulukati',
    'nik_ibu' => '7501014504550002',
    'nama_saksi1' => 'Yusuf Mohamad',
    'nik_saksi1' => '7501011203880003',
    'nama_saksi2' => 'Rahmawati Ibrahim',
    'nik_saksi2' => '7501015506910004',
];
$pemohon = ['nama' => 'Hasan Mahmud Pakaya Jr', 'nik' => '7501010101900005'];

echo "== Bangun data ==\n";
$data = siprima_f201_kematian_data($dataLengkap, $pemohon, 'LIMBOTO', 'KAYUBULAN', '2026-09-20 09:00:00');
cek('nama_meninggal terbawa', $data['nama_meninggal'] === 'Hasan Mahmud Pakaya');
cek('nik_saksi2 terbawa', $data['nik_saksi2'] === '7501015506910004');
cek('nama_pemohon dari akun, bukan dari POST', $data['nama_pemohon'] === 'Hasan Mahmud Pakaya Jr');
cek('jam kematian dan anak ke- terbawa', $data['jam_kematian'] === '14:35' && $data['anak_ke'] === '3');

echo "\n== Validasi jam kematian dan anak ke- ==\n";
$uji = fn(array $post) => siprima_f201_kematian_validasi_tambahan($post, $jam, $anak);
cek('isian sah diterima dan dinormalkan',
    siprima_f201_kematian_validasi_tambahan(['jam_kematian' => '14:35', 'anak_ke' => '3'], $jam, $anak) === []
    && $jam === '14:35:00' && $anak === 3);
cek('jam dengan detik dari edit tetap diterima',
    siprima_f201_kematian_validasi_tambahan(['jam_kematian' => '07:05:30', 'anak_ke' => '1'], $jam, $anak) === [] && $jam === '07:05:00');
cek('batas jam 00:00 dan 23:59 serta anak ke- 1 dan 20 diterima',
    $uji(['jam_kematian' => '00:00', 'anak_ke' => '1']) === [] && $uji(['jam_kematian' => '23:59', 'anak_ke' => '20']) === []);
cek('keduanya kosong: dua pesan wajib', count($uji([])) === 2 && str_contains($uji([])[0], 'Jam kematian wajib'));
cek('jam salah ditolak', count($uji(['jam_kematian' => '24:00', 'anak_ke' => '1'])) === 1
    && count($uji(['jam_kematian' => '9:30', 'anak_ke' => '1'])) === 1 && count($uji(['jam_kematian' => 'pagi', 'anak_ke' => '1'])) === 1);
cek('anak ke- 0, 21, negatif, desimal, dan huruf ditolak',
    count($uji(['jam_kematian' => '10:00', 'anak_ke' => '0'])) === 1 && count($uji(['jam_kematian' => '10:00', 'anak_ke' => '21'])) === 1
    && count($uji(['jam_kematian' => '10:00', 'anak_ke' => '-1'])) === 1 && count($uji(['jam_kematian' => '10:00', 'anak_ke' => '1.5'])) === 1
    && count($uji(['jam_kematian' => '10:00', 'anak_ke' => 'dua'])) === 1);
cek('nilai array ditolak, bukan error', count($uji(['jam_kematian' => ['10:00'], 'anak_ke' => ['1']])) === 2);

echo "\n== Urutan parameter SQL di semua pintu ==\n";
// php -l tidak mendeteksi salah urut bind_param: jumlah tanda tanya, tipe, dan variabel dicocokkan dari sumber.
$halamanKematian = ['user/akta_kematian.php', 'user/edit_permohonan_akta_kematian.php', 'user/petugas_desa_akta_kematian.php',
    'user/petugas_desa_edit_akta_kematian.php', 'user_rs/rs_akta_kematian.php', 'user_rs/rs_edit_akta_kematian.php'];
foreach ($halamanKematian as $file) {
    $sumber = (string)file_get_contents(__DIR__ . '/../public/' . $file);
    $tanpaKomentar = (string)preg_replace('~(?<!:)//[^\n]*~', '', $sumber);
    cek("$file: validasi bersama, isian wajib, dan kedua kolom ada",
        str_contains($sumber, 'siprima_f201_kematian_validasi_tambahan($_POST, $jam_kematian, $anak_ke)')
        && preg_match('/name="jam_kematian"(?:(?!<input).)*?required/s', $sumber) === 1 && preg_match('/name="anak_ke"(?:(?!<input).)*?required/s', $sumber) === 1);
    preg_match('/(INSERT INTO tb_akta_kematian[^"]*|UPDATE tb_akta_kematian[^"]*)"/', $sumber, $sql);
    $tanda = substr_count($sql[1] ?? '', '?');
    if (str_contains($sumber, '$params_update = [')) {
        // Petugas Desa edit: kolom pemakaman dinamis, dihitung di luar tanda tanya tetap.
        preg_match("/bind_param\('([is]+)' \. \\\$tipe_pemakaman \. 'ii'/", $tanpaKomentar, $m);
        preg_match('/\$params_update = \[(.*?)\];/s', $tanpaKomentar, $v);
        $tipe = ($m[1] ?? '') . 'ii';
        $vars = array_values(array_filter(array_map('trim', explode(',', $v[1] ?? '')), fn($x) => $x !== '' && !str_starts_with($x, '...')));
    } else {
        preg_match('/\$(?:stmt|update_query)->bind_param\(\s*["\']([is]{20,})["\']\s*,(.*?)\);/s', $tanpaKomentar, $m);
        $tipe = $m[1] ?? '';
        $vars = array_values(array_filter(array_map('trim', explode(',', $m[2] ?? '')), fn($x) => $x !== ''));
    }
    $posisi = array_search('$jam_kematian', $vars, true);
    cek("$file: jumlah ? = tipe = variabel", $tanda === strlen($tipe) && strlen($tipe) === count($vars),
        "$tanda tanda, " . strlen($tipe) . ' tipe, ' . count($vars) . ' variabel');
    cek("$file: jam string, anak ke- integer, tepat setelah tanggal",
        $posisi !== false && ($vars[$posisi - 1] ?? '') === '$tanggal_kematian' && ($vars[$posisi + 1] ?? '') === '$anak_ke'
        && ($tipe[$posisi] ?? '') === 's' && ($tipe[$posisi + 1] ?? '') === 'i' && ($tipe[$posisi + 2] ?? '') === 's');
    $salahTipe = [];
    foreach ($vars as $i => $var) {
        $harusAngka = preg_match('/^\$(user_id|id_kecamatan|id_desa|id_rs|anak_ke|id|permohonan_id)$|\[\'umur\'\]/', $var) === 1;
        if (($tipe[$i] ?? '') !== ($harusAngka ? 'i' : 's')) $salahTipe[] = $var;
    }
    cek("$file: tipe tiap variabel sesuai", $salahTipe === [], implode(', ', $salahTipe));
    $kolom = (bool)preg_match('/\btanggal_kematian(?: = \?)?,\s*jam_kematian(?: = \?)?,\s*anak_ke(?: = \?)?,\s*[Tt]empat\b/', $sql[1] ?? '');
    cek("$file: urutan kolom SQL sama dengan urutan variabel", $kolom);
}
$migrasi = (string)@file_get_contents(__DIR__ . '/../sql/20261102_akta_kematian_jam_anak_ke.sql');
cek('migrasi idempoten untuk kedua tabel, tanpa DROP/UPDATE data',
    substr_count($migrasi, 'information_schema.COLUMNS') === 4 && substr_count($migrasi, 'ADD COLUMN jam_kematian TIME NULL') === 2
    && substr_count($migrasi, 'ADD COLUMN anak_ke TINYINT UNSIGNED NULL') === 2 && stripos($migrasi, 'DROP') === false && stripos($migrasi, 'UPDATE ') === false);
cek('field yang tidak ada di POST jadi string kosong, bukan error',
    siprima_f201_kematian_data([], [], '', '', '2026-01-01 00:00:00')['nama_meninggal'] === '');

echo "\n== Render dengan saksi 2 lengkap ==\n";
$ttd = null;
siprima_formulir_validate_signature(dataUrl(ttdDummy()), $ttd);
cek('tanda tangan dummy sah', $ttd !== null);

$sebelum = memory_get_peak_usage(true);
$jpeg = siprima_f201_kematian_render($data, (string)$ttd);
$puncak = memory_get_peak_usage(true);

$info = getimagesizefromstring($jpeg);
cek('keluaran berupa JPEG', ($info['mime'] ?? '') === 'image/jpeg');
cek('ukuran kanvas 1240x1754', ($info[0] ?? 0) === 1240 && ($info[1] ?? 0) === 1754,
    ($info[0] ?? 0) . 'x' . ($info[1] ?? 0));
cek('berkas di bawah 900 KB', strlen($jpeg) <= 900000, number_format(strlen($jpeg)) . ' byte');
cek('puncak memori wajar (<96 MB)', $puncak < 96 * 1024 * 1024, sprintf('%.1f MB', $puncak / 1048576));
file_put_contents($outDir . DIRECTORY_SEPARATOR . 'formulir_f201_kematian_contoh.jpg', $jpeg);

echo "\n== Saksi II selalu tampil (server tidak pernah menerima kosong) ==\n";
// Renderer sendiri tidak memvalidasi kewajiban saksi 2 (itu tanggung jawab akta_kematian.php),
// tapi harus tetap mencetak nilai apa pun yang diberikan tanpa membuatnya jadi "-" secara diam-diam.
cek('nama saksi 2 tercetak apa adanya, bukan diganti "-"',
    $data['nama_saksi2'] === 'Rahmawati Ibrahim' && $data['nama_saksi2'] !== '-');

echo "\n== Ketahanan render ==\n";
$ekstrem = $data;
$ekstrem['nama_meninggal'] = str_repeat('Namasangatpanjangsekali ', 40);
$ekstrem['nama_saksi2'] = str_repeat('X', 500);
$jpegEkstrem = siprima_f201_kematian_render($ekstrem, (string)$ttd);
cek('nama sangat panjang tetap ter-render', strlen($jpegEkstrem) > 0);
file_put_contents($outDir . DIRECTORY_SEPARATOR . 'formulir_f201_kematian_ekstrem.jpg', $jpegEkstrem);

$kosong = siprima_f201_kematian_data([], [], '', '', '2026-01-01 00:00:00');
$jpegKosong = siprima_f201_kematian_render($kosong, (string)$ttd);
cek('data minimal tetap ter-render', strlen($jpegKosong) > 0);

echo "\nContoh keluaran: {$outDir}\n";
echo "\n" . ($failures === 0 ? "SEMUA PEMERIKSAAN LULUS\n" : "{$failures} PEMERIKSAAN GAGAL\n");
exit($failures === 0 ? 0 : 1);
