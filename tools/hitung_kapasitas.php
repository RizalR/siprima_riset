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
printf("%-40s %10s %8d file\nSelesai dalam %s detik.\n", 'TOTAL', kapasitas_format_bytes($data['total_bytes']), $data['total_files'], $data['durasi_detik']);
