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

    $hasil = kapasitas_hitung($cache, $folders, $root, $root);
    check($hasil['status'] === 'ok', 'Perhitungan berhasil');
    check($hasil['data']['situs_bytes'] === 3810, 'Folder situs (kuota hosting) dihitung seluruhnya');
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
    $proses = proc_open([PHP_BINARY, '-r', 'require $argv[1]; echo json_encode(kapasitas_hitung($argv[2], [], $argv[3], $argv[3]));',
        __DIR__ . '/../app/Monitoring/kapasitas.php', $cache, $root], [1 => ['pipe', 'w']], $pipes);
    $keluaran = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    proc_close($proses);
    flock($kunci, LOCK_UN);
    fclose($kunci);
    check(json_decode($keluaran, true) === ['status' => 'berjalan'], 'Perhitungan bersamaan ditolak');
    check(kapasitas_baca($cache)['total_bytes'] === 3810, 'Cache tidak tertimpa saat ditolak');

    $kuota = kapasitas_kuota(['total_bytes' => 400, 'situs_bytes' => 1000], ['total' => 200], 10000);
    check($kuota['terpakai'] === 1200 && $kuota['persen'] === 12.0 && $kuota['sisa'] == 8800 && $kuota['level'] === 'aman',
        'Kuota = folder situs + database');
    check($kuota['berkas'] === 400 && $kuota['database'] === 200 && $kuota['lainnya'] === 600, 'Rincian kuota: berkas, database, lainnya');
    $penuh = kapasitas_kuota(['total_bytes' => 9000, 'situs_bytes' => 9500], ['total' => 1000], 10000);
    check($penuh['persen'] === 105.0 && $penuh['sisa'] == 0 && $penuh['level'] === 'kritis', 'Kuota terlampaui: sisa 0, kritis');
    check(kapasitas_kuota(['total_bytes' => 400], ['total' => 200]) === null, 'Cache lama tanpa folder situs -> perlu hitung ulang');
    check(kapasitas_kuota(null, null) === null, 'Belum pernah dihitung -> null');
    check(kapasitas_kuota(['total_bytes' => 0, 'situs_bytes' => 0], null)['kuota'] == 11 * 1024 ** 3, 'Kuota bawaan 11 GB');

    check(kapasitas_format_bytes(512) === '512 B', 'Format byte');
    check(kapasitas_format_bytes(1536) === '1,5 KB', 'Format KB');
    check(kapasitas_format_bytes(5 * 1024 ** 3) === '5,0 GB', 'Format GB');
    check(kapasitas_level(79.9) === 'aman' && kapasitas_level(80) === 'waspada' && kapasitas_level(90) === 'kritis', 'Ambang 80% / 90%');
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($root);
}
echo "Semua pemeriksaan kapasitas lulus: $count\n";
