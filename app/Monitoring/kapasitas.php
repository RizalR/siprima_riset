<?php
// Monitoring kapasitas penyimpanan untuk admin.
// - Ukuran database dibaca langsung (cepat).
// - Ukuran folder situs & unggahan butuh menelusuri semua file, jadi HANYA dihitung oleh cron
//   (tools/hitung_kapasitas.php) atau tombol "Hitung ulang" admin, lalu disimpan ke
//   storage/kapasitas.json (storage/ ditolak untuk akses web). Halaman cukup membaca file itu.
// - Batas utama adalah KUOTA HOSTING (paket CyberPanel), bukan disk fisik server.

// Kuota paket hosting situs ini (GB). Ubah bila paket hosting diganti.
const KAPASITAS_KUOTA_GB = 11;

function kapasitas_root(): string
{
    return dirname(__DIR__, 2);
}

function kapasitas_cache_file(): string
{
    return kapasitas_root() . '/storage/kapasitas.json';
}

// [label, path relatif terhadap public_html, tampilkan rincian per subfolder]
function kapasitas_folders(): array
{
    return [
        ['Unggahan Pemohon Umum & Petugas Desa', 'public/user/uploads', true],
        ['AHLAK', 'public/user_ahlak/uploads', false],
        ['PASUTRI (KUA)', 'public/user_kua/uploads', false],
        ['ST SEHATI (RS)', 'public/user_rs/uploads', false],
        ['SIP PKK', 'public/siprima/user/uploads', false],
        ['Dokumen hasil, email & formulir', 'public/uploads', true],
        ['Konsultasi Data', 'storage/konsultasi_data', false],
        ['SIP MANTAP', 'storage/sip_mantap', false],
        ['Whistleblowing', 'storage/whistleblowing', false],
        ['Backup lokal', 'backup', false],
        ['Backup bulanan (di luar public_html)', '../backups/siprima', false],
        ['Log aplikasi', 'logs', false],
    ];
}

function kapasitas_level(float $persen): string
{
    return $persen >= 90 ? 'kritis' : ($persen >= 80 ? 'waspada' : 'aman');
}

function kapasitas_format_bytes(float $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return number_format($bytes, $i === 0 ? 0 : 1, ',', '.') . ' ' . $units[$i];
}

// Ukuran database aktif dan 5 tabel terbesar. null bila tidak dapat dibaca.
function kapasitas_database(mysqli $db): ?array
{
    $result = $db->query('SELECT table_name AS nama, COALESCE(data_length, 0) + COALESCE(index_length, 0) AS bytes
                          FROM information_schema.TABLES WHERE table_schema = DATABASE() ORDER BY bytes DESC');
    if (!$result) {
        return null;
    }
    $total = 0;
    $tabel = [];
    while ($row = $result->fetch_assoc()) {
        $total += (int)$row['bytes'];
        if (count($tabel) < 5) {
            $tabel[] = ['nama' => (string)$row['nama'], 'bytes' => (int)$row['bytes']];
        }
    }
    return ['total' => $total, 'tabel' => $tabel];
}

// Jumlah ukuran & file satu folder (rekursif, symlink tidak diikuti). null bila folder tidak ada.
function kapasitas_ukur_folder(string $path, bool $rinci): ?array
{
    if (!is_dir($path)) {
        return null;
    }
    $hasil = ['bytes' => 0, 'files' => 0, 'sub' => []];
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY,
        RecursiveIteratorIterator::CATCH_GET_CHILD
    );
    $prefix = strlen(rtrim($path, '/\\')) + 1;
    foreach ($files as $file) {
        if ($file->isLink() || !$file->isFile()) {
            continue;
        }
        $size = (int)$file->getSize();
        $hasil['bytes'] += $size;
        $hasil['files']++;
        if ($rinci) {
            $bagian = preg_split('#[\\\\/]#', substr($file->getPathname(), $prefix), 2);
            $nama = count($bagian) > 1 ? $bagian[0] : '(berkas di folder utama)';
            $hasil['sub'][$nama]['bytes'] = ($hasil['sub'][$nama]['bytes'] ?? 0) + $size;
            $hasil['sub'][$nama]['files'] = ($hasil['sub'][$nama]['files'] ?? 0) + 1;
        }
    }
    uasort($hasil['sub'], static function (array $a, array $b): int { return $b['bytes'] <=> $a['bytes']; });
    return $hasil;
}

// Menelusuri semua folder lalu menyimpan hasil ke cache.
// $situsRoot = folder situs yang dihitung kuota hosting (default: induk public_html, mis. /home/<situs>).
// Mengembalikan ['status' => 'ok', 'data' => ...] atau ['status' => 'berjalan'] bila perhitungan lain sedang jalan.
function kapasitas_hitung(?string $cacheFile = null, ?array $folders = null, ?string $root = null, ?string $situsRoot = null): array
{
    $cacheFile = $cacheFile ?? kapasitas_cache_file();
    $folders = $folders ?? kapasitas_folders();
    $root = $root ?? kapasitas_root();
    $situsRoot = $situsRoot ?? dirname($root);

    $lock = fopen($cacheFile . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock) {
            fclose($lock);
        }
        return ['status' => 'berjalan'];
    }
    try {
        $mulai = microtime(true);
        $data = ['waktu' => date('c'), 'durasi_detik' => 0, 'total_bytes' => 0, 'total_files' => 0, 'folders' => []];
        foreach ($folders as [$label, $relatif, $rinci]) {
            $ukur = kapasitas_ukur_folder($root . '/' . $relatif, $rinci);
            $data['folders'][] = ['label' => $label, 'path' => $relatif, 'ada' => $ukur !== null]
                + ($ukur ?? ['bytes' => 0, 'files' => 0, 'sub' => []]);
            $data['total_bytes'] += $ukur['bytes'] ?? 0;
            $data['total_files'] += $ukur['files'] ?? 0;
        }
        // Seluruh isi folder situs (kode, unggahan, backup, log) = yang dihitung kuota hosting.
        $situs = kapasitas_ukur_folder($situsRoot, false);
        $data['situs_bytes'] = $situs['bytes'] ?? 0;
        $data['situs_files'] = $situs['files'] ?? 0;
        $data['durasi_detik'] = round(microtime(true) - $mulai, 2);

        $tmp = $cacheFile . '.tmp';
        if (file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false || !rename($tmp, $cacheFile)) {
            throw new RuntimeException('Hasil perhitungan kapasitas tidak dapat disimpan.');
        }
        return ['status' => 'ok', 'data' => $data];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

// Pemakaian kuota hosting = seluruh folder situs (hasil hitungan tersimpan) + database.
// Database dimasukkan agar peringatan tidak terlambat walau hosting mungkin tidak menghitungnya.
// null bila folder situs belum pernah dihitung (cache lama/kosong) -> admin perlu "Hitung ulang".
function kapasitas_kuota(?array $cache, ?array $database, float $kuotaBytes = KAPASITAS_KUOTA_GB * 1024 ** 3): ?array
{
    if (!isset($cache['situs_bytes'])) {
        return null;
    }
    $berkas = (int)$cache['total_bytes'];
    $db = (int)($database['total'] ?? 0);
    $terpakai = (int)$cache['situs_bytes'] + $db;
    $persen = round($terpakai / $kuotaBytes * 100, 1);
    return [
        'kuota' => $kuotaBytes,
        'terpakai' => $terpakai,
        'sisa' => max(0, $kuotaBytes - $terpakai),
        'persen' => $persen,
        'level' => kapasitas_level($persen),
        // Rincian: berkas ST PRIMA (unggahan, backup, log), database, dan sisanya di folder situs (kode aplikasi, dll.).
        'berkas' => $berkas,
        'database' => $db,
        'lainnya' => max(0, (int)$cache['situs_bytes'] - $berkas),
    ];
}

// Hasil perhitungan terakhir, atau null bila belum pernah dihitung.
function kapasitas_baca(?string $cacheFile = null): ?array
{
    $cacheFile = $cacheFile ?? kapasitas_cache_file();
    if (!is_file($cacheFile)) {
        return null;
    }
    $data = json_decode((string)file_get_contents($cacheFile), true);
    return is_array($data) ? $data : null;
}
