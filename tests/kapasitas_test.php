<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../app/Monitoring/kapasitas.php';

$count = 0;
function check(bool $ok, string $label): void
{
    global $count;
    if (!$ok) throw new RuntimeException('GAGAL: ' . $label);
    $count++;
}

// Struktur folder sementara: a/ (rinci) berisi berkas utama + 2 subfolder, b/ tanpa rincian, c/ tidak ada.
$root = sys_get_temp_dir() . '/kapasitas_test_' . bin2hex(random_bytes(4));
mkdir($root . '/a/kk/2026', 0777, true);
mkdir($root . '/a/akta', 0777, true);
mkdir($root . '/b/x', 0777, true);
file_put_contents($root . '/a/catatan.txt', str_repeat('1', 10));
file_put_contents($root . '/a/kk/2026/f1.jpg', str_repeat('2', 1000));
file_put_contents($root . '/a/kk/f2.jpg', str_repeat('3', 500));
file_put_contents($root . '/a/akta/f3.pdf', str_repeat('4', 2000));
file_put_contents($root . '/b/x/f4.bin', str_repeat('5', 300));
$folders = [['Folder A', 'a', true], ['Folder B', 'b', false], ['Folder C', 'c', false]];
$cache = $root . '/kapasitas.json';

try {
    check(kapasitas_baca($cache) === null, 'Cache belum ada mengembalikan null');

    $hasil = kapasitas_hitung($cache, $folders, $root);
    check($hasil['status'] === 'ok', 'Perhitungan berhasil');
    [$a, $b, $c] = $hasil['data']['folders'];
    check($a['bytes'] === 3510 && $a['files'] === 4, 'Folder A: 3510 byte, 4 file');
    check(array_keys($a['sub']) === ['akta', 'kk', '(berkas di folder utama)'], 'Rincian A diurutkan dari terbesar');
    check($a['sub']['kk'] === ['bytes' => 1500, 'files' => 2], 'Subfolder kk termasuk isi bersarang');
    check($b['bytes'] === 300 && $b['files'] === 1 && $b['sub'] === [], 'Folder B tanpa rincian');
    check($c['ada'] === false && $c['bytes'] === 0, 'Folder yang tidak ada dilewati');
    check($hasil['data']['total_bytes'] === 3810 && $hasil['data']['total_files'] === 5, 'Total semua folder');

    $baca = kapasitas_baca($cache);
    check($baca !== null && $baca['total_bytes'] === 3810, 'Cache tersimpan dan terbaca');
    check(!is_file($cache . '.tmp'), 'File sementara tidak tertinggal');

    // Kunci dipegang proses lain -> perhitungan kedua ditolak dan cache tidak berubah.
    $kunci = fopen($cache . '.lock', 'c');
    flock($kunci, LOCK_EX);
    $proses = proc_open([PHP_BINARY, '-r', 'require $argv[1]; echo json_encode(kapasitas_hitung($argv[2], [], $argv[3]));',
        __DIR__ . '/../app/Monitoring/kapasitas.php', $cache, $root], [1 => ['pipe', 'w']], $pipes);
    $keluaran = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    proc_close($proses);
    flock($kunci, LOCK_UN);
    fclose($kunci);
    check(json_decode($keluaran, true) === ['status' => 'berjalan'], 'Perhitungan bersamaan ditolak');
    check(kapasitas_baca($cache)['total_bytes'] === 3810, 'Cache tidak tertimpa saat ditolak');

    $diskUji = ['total' => 10000.0, 'terpakai' => 8000.0, 'sisa' => 2000.0, 'persen' => 80.0, 'level' => 'waspada'];
    check(kapasitas_pemakaian_app(['total_bytes' => 400], ['total' => 100], $diskUji) === ['bytes' => 500, 'persen' => 5.0, 'lengkap' => true],
        'Pemakaian ST PRIMA = berkas + database, persen terhadap disk');
    check(kapasitas_pemakaian_app(null, ['total' => 100], $diskUji)['lengkap'] === false, 'Berkas belum dihitung ditandai tidak lengkap');
    check(kapasitas_pemakaian_app(['total_bytes' => 400], null, null) === ['bytes' => 400, 'persen' => null, 'lengkap' => true],
        'Tanpa data disk/database tetap aman');

    check(kapasitas_format_bytes(512) === '512 B', 'Format byte');
    check(kapasitas_format_bytes(1536) === '1,5 KB', 'Format KB');
    check(kapasitas_format_bytes(5 * 1024 ** 3) === '5,0 GB', 'Format GB');
    check(kapasitas_level(79.9) === 'aman' && kapasitas_level(80) === 'waspada' && kapasitas_level(90) === 'kritis', 'Ambang 80% / 90%');

    $disk = kapasitas_disk($root);
    check($disk === null || ($disk['total'] > 0 && abs($disk['terpakai'] + $disk['sisa'] - $disk['total']) < 1), 'Data disk konsisten');
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($root);
}
echo "Semua pemeriksaan kapasitas lulus: $count\n";
