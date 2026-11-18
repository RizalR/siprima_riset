<?php
// Hitung ukuran folder unggahan/backup/log dan simpan ke storage/kapasitas.json untuk halaman admin.
// Khusus CLI (cron), contoh tiap jam 02.00:
//   0 2 * * * php /home/<situs>/public_html/tools/hitung_kapasitas.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../app/Monitoring/kapasitas.php';

set_time_limit(0);
$hasil = kapasitas_hitung();
if ($hasil['status'] !== 'ok') {
    fwrite(STDERR, "Perhitungan lain sedang berjalan, dilewati.\n");
    exit(0);
}
$data = $hasil['data'];
foreach ($data['folders'] as $folder) {
    printf("%-40s %10s %8d file%s\n", $folder['label'], kapasitas_format_bytes($folder['bytes']), $folder['files'], $folder['ada'] ? '' : ' (tidak ada)');
}
printf("%-40s %10s %8d file\n", 'TOTAL berkas di atas', kapasitas_format_bytes($data['total_bytes']), $data['total_files']);
printf("%-40s %10s %8d file (%.1f%% dari kuota %d GB, belum termasuk database)\n", 'SELURUH folder situs',
    kapasitas_format_bytes($data['situs_bytes']), $data['situs_files'], $data['situs_bytes'] / (KAPASITAS_KUOTA_GB * 1024 ** 3) * 100, KAPASITAS_KUOTA_GB);
printf("Selesai dalam %s detik.\n", $data['durasi_detik']);
