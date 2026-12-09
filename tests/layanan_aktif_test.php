<?php

declare(strict_types=1);

// Uji Aktivasi Layanan (app/config/layanan_aktif.php): logika sakelar induk/sub, kunci asing, fail-open, render
// kartu, serta pemeriksaan statis guard di entry point pengajuan baru, menu admin, migrasi, dan API mobile.
// Logika memakai $settings yang disuntikkan; hanya uji fail-open yang mencoba koneksi ke database yang sengaja
// tidak ada. Penyimpanan admin dan blokir HTTP diuji manual/runtime setelah migrasi dijalankan.
// Jalankan: php tests/layanan_aktif_test.php

// Basis data yang sengaja tidak ada (lihat "Gagal baca database"): env yang sudah terisi tidak ditimpa loadEnv(),
// sehingga pemanggilan tanpa $settings tidak pernah membaca pengaturan asli di database lokal.
putenv('DB_NAME=siprima_layanan_aktif_tidak_ada');
$_ENV['DB_NAME'] = 'siprima_layanan_aktif_tidak_ada';

require_once __DIR__ . '/../app/config/layanan_aktif.php';
require_once __DIR__ . '/../public/functions/kk_kategori.php';
require_once __DIR__ . '/../public/functions/akta_kelahiran_kategori.php';
require_once __DIR__ . '/../public/functions/cetak_ktp.php';

$failures = 0;
function cek(string $judul, bool $lulus, string $catatan = ''): void
{
    global $failures;
    if (!$lulus) $failures++;
    printf("  [%s] %s%s\n", $lulus ? ' OK ' : 'GAGAL', $judul, $catatan === '' ? '' : ' - ' . $catatan);
}
function sumber(string $path): string
{
    return (string)file_get_contents(__DIR__ . '/../' . $path);
}

$catalog = layanan_aktif_catalog();

echo "Katalog\n";
cek('Lima pintu berurutan', array_keys($catalog) === ['umum', 'add', 'kua', 'ahlak', 'rs']);
cek('Sub KK umum = kategori KK website', array_keys($catalog['umum']['layanan']['kk']['sub']) === array_keys(siprima_kk_kategori_options()));
cek('Sub KK ADD = kategori KK website', array_keys($catalog['add']['layanan']['kk']['sub']) === array_keys(siprima_kk_kategori_options()));
$aktaSub = array_keys($catalog['umum']['layanan']['akta_kelahiran']['sub']);
cek('Sub akta kelahiran umum = jenis website', $aktaSub == array_keys(siprima_akta_kelahiran_jenis_options()) && count($aktaSub) === 4);
cek('Sub akta kelahiran ADD = jenis website', array_keys($catalog['add']['layanan']['akta_kelahiran']['sub']) == array_keys(siprima_akta_kelahiran_jenis_options()));
cek('Sub Cetak KTP-el umum = jenis website', array_keys($catalog['umum']['layanan']['cetak_ktp']['sub']) === array_keys(siprima_cetak_ktp_jenis_options()));
cek('Cetak KTP-el ADD tanpa sub (selalu milik orang lain)', empty($catalog['add']['layanan']['cetak_ktp']['sub']));
cek('ADD tidak punya sakelar lapor peristiwa/whistleblowing', !isset($catalog['add']['layanan']['lapor_peristiwa']) && !isset($catalog['add']['layanan']['whistleblowing']));
cek('Instansi: KUA kk, AHLAK akta lahir, RS akta lahir+mati', array_keys($catalog['kua']['layanan']) === ['kk']
    && array_keys($catalog['ahlak']['layanan']) === ['akta_kelahiran'] && array_keys($catalog['rs']['layanan']) === ['akta_kelahiran', 'akta_kematian']);
$keys = layanan_aktif_keys();
cek('Kunci unik dan berformat pintu.layanan[.sub]', count($keys) === count(array_unique(array_keys($keys)))
    && !array_filter(array_keys($keys), static fn($k) => !preg_match('/^[a-z]+\.[a-z_]+(\.[a-z_]+)?$/', $k)));

echo "Logika sakelar\n";
$semua = true;
foreach ($catalog as $p => $meta) foreach ($meta['layanan'] as $l => $lm) {
    $semua = $semua && layanan_aktif_is($p, $l, null, []);
    foreach (array_keys($lm['sub'] ?? []) as $s) $semua = $semua && layanan_aktif_is($p, $l, $s, []);
}
cek('Default (payload kosong) semua aktif', $semua);
cek('Lengkapi payload kosong: semua true', !in_array(false, layanan_aktif_lengkapi([]), true) && count(layanan_aktif_lengkapi([])) === count($keys));
$s = ['umum.kk' => false];
cek('Induk nonaktif: kartu induk nonaktif', !layanan_aktif_is('umum', 'kk', null, $s));
cek('Induk nonaktif: semua sub ikut nonaktif', !layanan_aktif_is('umum', 'kk', 'kk_baru', $s) && !layanan_aktif_is('umum', 'kk', 'perubahan_data', $s));
cek('Induk nonaktif tidak menyentuh layanan lain', layanan_aktif_is('umum', 'akta_kelahiran', 'hilang', $s) && layanan_aktif_is('umum', 'pindah_alamat', null, $s));
$s = ['umum.kk.kk_hilang' => false];
cek('Sub nonaktif diblok', !layanan_aktif_is('umum', 'kk', 'kk_hilang', $s));
cek('Sub nonaktif tidak mematikan sub lain', layanan_aktif_is('umum', 'kk', 'kk_baru', $s) && layanan_aktif_is('umum', 'kk', 'cetak_biodata', $s));
cek('Sub nonaktif: kartu induk tetap aktif', layanan_aktif_is('umum', 'kk', null, $s));
$s = ['umum.cetak_ktp.milik_sendiri' => false, 'umum.cetak_ktp.milik_orang_lain' => false];
cek('Semua sub nonaktif: kartu induk abu-abu', !layanan_aktif_is('umum', 'cetak_ktp', null, $s));
$s = ['add.akta_kelahiran' => false];
cek('Pintu terpisah: ADD nonaktif tidak memblok umum', layanan_aktif_is('umum', 'akta_kelahiran', 'baru_belum_nik', $s)
    && !layanan_aktif_is('add', 'akta_kelahiran', 'pembaruan', $s));
cek('Pintu/layanan di luar katalog tidak punya sakelar', layanan_aktif_is('asing', 'kk', null, ['asing.kk' => false])
    && layanan_aktif_is('add', 'lapor_peristiwa', null, ['add.lapor_peristiwa' => false]));
cek('Sub di luar katalog mengikuti induk', layanan_aktif_is('umum', 'kk', 'tidak_ada', [])
    && !layanan_aktif_is('umum', 'kk', 'tidak_ada', ['umum.kk' => false]));
$l = layanan_aktif_lengkapi(['asing.kk' => false, 'umum.kk' => 'false', 'umum.pindah_alamat' => 0, 'kua.kk' => false]);
cek('Kunci asing dibuang', !array_key_exists('asing.kk', $l));
cek('Nilai bukan false tetap aktif (fail-open)', $l['umum.kk'] === true && $l['umum.pindah_alamat'] === true);
cek('Nilai false menonaktifkan', $l['kua.kk'] === false);
cek('layanan_aktif_pintu memetakan kartu induk', layanan_aktif_pintu('rs') === ['akta_kelahiran' => true, 'akta_kematian' => true]);

echo "Gagal baca database\n";
$hasil = layanan_aktif_settings();
cek('Gagal baca: semua layanan aktif', !in_array(false, $hasil, true) && count($hasil) === count($keys));
cek('Gagal baca: guard tidak memblok', layanan_aktif_is('umum', 'kk', 'kk_hilang'));

echo "Kartu\n";
$a = layanan_aktif_kartu_buka(true, 'kk_layanan.php?jenis=kk_hilang');
cek('Kartu aktif tetap <a href>', strpos($a, '<a href="kk_layanan.php?jenis=kk_hilang" class="service-card" style="text-decoration: none; color: inherit;">') === 0);
cek('Penutup kartu aktif </a>', layanan_aktif_kartu_tutup(true) === '</a>');
$d = layanan_aktif_kartu_buka(false, 'kk.php', 'service-card kua', '');
cek('Kartu nonaktif <div> tanpa href', strpos($d, '<div class="service-card kua is-disabled" aria-disabled="true">') === 0 && strpos($d, 'href') === false);
cek('Kartu nonaktif berlabel', strpos(layanan_aktif_kartu_tutup(false), 'Sementara tidak tersedia') !== false && substr(layanan_aktif_kartu_tutup(false), -6) === '</div>');
cek('Atribut kartu di-escape', strpos(layanan_aktif_kartu_buka(true, '"><script>x</script>'), '<script>') === false);

echo "Entry point pengajuan baru\n";
$guard = [
    'public/user/kk.php' => "'umum', 'kk', 'kk_baru'",
    'public/user/kk_layanan.php' => "'umum', 'kk', \$kategori",
    'public/user/cetak_ktp.php' => "'umum', 'cetak_ktp', \$jenis",
    'public/user/kia.php' => "'umum', 'kia'",
    'public/user/pindah_alamat.php' => "'umum', 'pindah_alamat'",
    'public/user/pindah_online.php' => "'umum', 'pindah_online'",
    'public/user/akta_kelahiran.php' => "'umum', 'akta_kelahiran', \$jenis_permohonan",
    'public/user/akta_kelahiran_hilang.php' => "'umum', 'akta_kelahiran', 'hilang'",
    'public/user/akta_kematian.php' => "'umum', 'akta_kematian'",
    'public/user/konsultasi_data_ajukan.php' => "'umum', 'konsultasi_data'",
    'public/user/konsultasi_data_action.php' => "'umum', 'konsultasi_data'",
    'public/user/sip_mantap_ajukan.php' => "'umum', 'sip_mantap'",
    'public/user/sip_mantap_action.php' => "'umum', 'sip_mantap'",
    'public/user/whistleblowing_action.php' => "'umum', 'whistleblowing'",
    'public/user/petugas_desa_kk.php' => "'add', 'kk', 'kk_baru'",
    'public/user/petugas_desa_kk_layanan.php' => "'add', 'kk', \$kategori",
    'public/user/petugas_desa_cetak_ktp.php' => "'add', 'cetak_ktp'",
    'public/user/petugas_desa_kia.php' => "'add', 'kia'",
    'public/user/petugas_desa_pindah_alamat.php' => "'add', 'pindah_alamat'",
    'public/user/petugas_desa_pindah_online.php' => "'add', 'pindah_online'",
    'public/user/petugas_desa_akta_kelahiran.php' => "'add', 'akta_kelahiran', \$jenis_permohonan",
    'public/user/petugas_desa_akta_kelahiran_hilang.php' => "'add', 'akta_kelahiran', 'hilang'",
    'public/user/petugas_desa_akta_kematian.php' => "'add', 'akta_kematian'",
    'public/user/petugas_desa_konsultasi_data_ajukan.php' => "'add', 'konsultasi_data'",
    'public/user/petugas_desa_konsultasi_data_action.php' => "'add', 'konsultasi_data'",
    'public/user/petugas_desa_sip_mantap_ajukan.php' => "'add', 'sip_mantap'",
    'public/user/petugas_desa_sip_mantap_action.php' => "'add', 'sip_mantap'",
    'public/user_kua/kua_kartukeluarga.php' => "'kua', 'kk'",
    'public/user_ahlak/ahlak_akta_kelahiran.php' => "'ahlak', 'akta_kelahiran'",
    'public/user_rs/rs_akta_kelahiran.php' => "'rs', 'akta_kelahiran'",
    'public/user_rs/rs_akta_kematian.php' => "'rs', 'akta_kematian'",
];
foreach ($guard as $file => $args) {
    $src = sumber($file);
    cek('Guard ' . basename($file), strpos($src, "layanan_aktif_guard($args);") !== false
        && strpos($src, "require_once __DIR__") !== false && strpos($src, "app/config/layanan_aktif.php';") !== false);
}
$semuaGuard = [];
foreach (array_merge(glob(__DIR__ . '/../public/*/*.php'), glob(__DIR__ . '/../public/*.php')) as $file) {
    if (preg_match_all("/layanan_aktif_guard\\('([a-z]+)', '([a-z_]+)'/", (string)file_get_contents($file), $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) $semuaGuard[] = [basename($file), $hit[1], $hit[2]];
    }
}
cek('Tidak ada guard di luar daftar', count($semuaGuard) === count($guard), count($semuaGuard) . ' guard ditemukan');
cek('Semua guard memakai pintu/layanan katalog', !array_filter($semuaGuard, static fn($g) => !isset($catalog[$g[1]]['layanan'][$g[2]])));
// Literal sub pada guard harus ada di katalog (sub dari variabel sudah dinormalisasi halaman ke nilai katalog).
preg_match_all("/layanan_aktif_guard\\('([a-z]+)', '([a-z_]+)', '([a-z_]+)'\\)/", implode("\n", array_map('sumber', array_keys($guard))), $m, PREG_SET_ORDER);
cek('Sub literal guard ada di katalog', $m && !array_filter($m, static fn($h) => !isset($catalog[$h[1]]['layanan'][$h[2]]['sub'][$h[3]])));
cek('Whistleblowing: hanya aksi create yang diguard', preg_match("/if \\(\\\$action === 'create'\\) \\{\\s*layanan_aktif_guard\\('umum', 'whistleblowing'\\);\\s*\\}/", sumber('public/user/whistleblowing_action.php')) === 1);
cek('Whistleblowing: form aduan baru disembunyikan bila nonaktif', strpos(sumber('public/user/whistleblowing.php'), "layanan_aktif_is('umum', 'whistleblowing')") !== false);
$edit = array_merge(glob(__DIR__ . '/../public/user/edit_*.php'), glob(__DIR__ . '/../public/user/petugas_desa_edit_*.php'),
    glob(__DIR__ . '/../public/user_kua/edit_kua_*.php'), glob(__DIR__ . '/../public/user_ahlak/ahlak_edit_*.php'), glob(__DIR__ . '/../public/user_rs/rs_edit_*.php'));
cek('Halaman edit/ajukan ulang tidak diguard', count($edit) >= 20 && !array_filter($edit, static fn($f) => strpos((string)file_get_contents($f), 'layanan_aktif') !== false), count($edit) . ' halaman edit');
foreach (['public/user/petugas_desa_lapor_peristiwa.php', 'public/user/status_permohonan.php', 'public/user/konsultasi_data.php', 'public/user/sip_mantap.php', 'public/user/service_tracking.php'] as $file) {
    cek('Tanpa guard: ' . basename($file), strpos(sumber($file), 'layanan_aktif_guard') === false);
}

echo "Kartu halaman Ajukan Permohonan & pilih jenis\n";
foreach (['public/user/ajukan_permohonan.php' => 'umum', 'public/user/petugas_desa_ajukan_permohonan.php' => 'add',
    'public/user_kua/kua_ajukan_permohonan.php' => 'kua', 'public/user_ahlak/ahlak_ajukan_permohonan.php' => 'ahlak',
    'public/user_rs/rs_ajukan_permohonan.php' => 'rs'] as $file => $pintu) {
    $src = sumber($file);
    preg_match_all("/layanan_aktif_kartu_buka\\(\\\$aktif\\['([a-z_]+)'\\]/", $src, $m);
    // Whistleblowing tidak punya kartu; aduan baru diatur di halaman whistleblowing.php.
    // Laporkan Peristiwa kini ada di portal Petugas Dasawisma (user_dasawisma), bukan di halaman ini.
    $harap = array_values(array_diff(array_keys($catalog[$pintu]['layanan']), ['whistleblowing', 'lapor_peristiwa']));
    cek('Kartu ' . basename($file), strpos($src, "layanan_aktif_pintu('$pintu')") !== false && strpos($src, 'assets/css/layanan-aktif.css') !== false
        && $m[1] === $harap, implode(',', $m[1]));
    cek('Kartu buka/tutup seimbang ' . basename($file), substr_count($src, 'layanan_aktif_kartu_buka(') === substr_count($src, 'layanan_aktif_kartu_tutup('));
}
foreach (['kk_pilih_jenis.php' => "'umum', 'kk'", 'ktp_pilih_jenis.php' => "'umum', 'cetak_ktp'", 'akta_kelahiran_pilih_jenis.php' => "'umum', 'akta_kelahiran'",
    'petugas_desa_kk_pilih_jenis.php' => "'add', 'kk'", 'petugas_desa_akta_kelahiran_pilih_jenis.php' => "'add', 'akta_kelahiran'"] as $file => $args) {
    $src = sumber('public/user/' . $file);
    cek('Pilih jenis ' . $file, strpos($src, "layanan_aktif_is($args, \$kode)") !== false && strpos($src, 'layanan_aktif_kartu_tutup($aktifSub)') !== false
        && strpos($src, 'assets/css/layanan-aktif.css') !== false);
}
cek('Gaya kartu nonaktif tersedia', strpos(sumber('public/assets/css/layanan-aktif.css'), '.service-card.is-disabled') !== false);

echo "Admin\n";
$admin = sumber('public/admin/aktivasi_layanan.php');
cek('Halaman admin: admin_only, CSRF, revisi, FOR UPDATE, audit, PRG', strpos($admin, "app/middleware/admin_only.php") !== false
    && strpos($admin, 'csrf_validate()') !== false && strpos($admin, 'csrf_input()') !== false && strpos($admin, 'FOR UPDATE') !== false
    && strpos($admin, "(int)\$locked['revision'] !== (int)(\$_POST['revision'] ?? 0)") !== false
    && strpos($admin, 'INSERT INTO tb_layanan_aktif_audit') !== false && strpos($admin, "header('Location: aktivasi_layanan.php?pintu='") !== false);
cek('Halaman admin: hanya prepared statement untuk tulis', strpos($admin, '$db->prepare(\'UPDATE tb_layanan_aktif SET payload=?') !== false
    && !preg_match('/->query\([^)]*\$/', $admin));
$menu = ['dashboard_admin', 'formulir', 'laporan_admin', 'kinerja_operator', 'reset_password', 'manajemen_operator', 'verifikasi_pendaftaran',
    'manajemen_formulir_digital', 'pengaturan_layanan', 'dokumen_belum_diterima', 'whistleblowing', 'sip_pkk', 'tanggapan_pemohon', 'aktivasi_layanan'];
// Menu admin kini satu sumber di admin_sidebar.php; tiap halaman wajib meng-include-nya.
$tanpaMenu = array_filter($menu, static fn($f) => strpos(sumber("public/admin/$f.php"), "include __DIR__ . '/admin_sidebar.php'") === false);
cek('14 halaman admin memuat menu Aktivasi Layanan', !$tanpaMenu && strpos(sumber('public/admin/admin_sidebar.php'), "'aktivasi_layanan.php'") !== false, implode(',', $tanpaMenu));

echo "Migrasi\n";
$sql = sumber('sql/20261024_layanan_aktif.sql');
cek('Migrasi idempoten', substr_count($sql, 'CREATE TABLE IF NOT EXISTS') === 2 && strpos($sql, "INSERT IGNORE INTO tb_layanan_aktif (id, payload) VALUES (1, '{}')") !== false);
cek('Migrasi tanpa DROP/DELETE/TRUNCATE/ALTER/UPDATE', !preg_match('/\b(DROP|DELETE|TRUNCATE|ALTER|UPDATE)\b/i', $sql));

echo "API mobile\n";
$apps = sumber('app/Api/Applications.php');
preg_match('/public function create\(.*?\n    \}\n/s', $apps, $create);
preg_match('/public function edit\(.*?\n    \}\n/s', $apps, $editFn);
preg_match('/public function resubmit\(.*?\n    \}\n/s', $apps, $resubmit);
// Sakelar dicek sekali, di dalam closure idempotent setelah resolve kategori (induk + sub), agar retry
// dengan Idempotency-Key yang sama tetap menerima respons tersimpan walau layanan kemudian dinonaktifkan.
$createSrc = $create[0] ?? '';
$posIdem = strpos($createSrc, 'idempotent(');
$posGuard = strpos($createSrc, 'Catalog::guardActive($s);');
cek('create memanggil guardActive sekali, di dalam idempotent setelah resolve kategori',
    substr_count($createSrc, 'Catalog::guardActive($s);') === 1 && $posIdem !== false && $posGuard !== false
    && $posGuard > $posIdem && $posGuard > (int) strpos($createSrc, 'Catalog::resolve('));
cek('edit/resubmit tidak membaca sakelar', strpos(($editFn[0] ?? 'x') . ($resubmit[0] ?? 'x'), 'guardActive') === false && $editFn && $resubmit);
cek('Unggahan tidak membaca sakelar', strpos(sumber('app/Api/Uploads.php'), 'guardActive') === false);
cek('Kode galat SERVICE_DISABLED', strpos(sumber('app/Api/Catalog.php'), "fail(403,'SERVICE_DISABLED'") !== false);
cek('Uji API terisolasi menyalin helper', strpos(sumber('tests/mobile_api_test.js'), "'app/config/layanan_aktif.php'") !== false);

echo $failures === 0 ? "\nSEMUA PEMERIKSAAN AKTIVASI LAYANAN LULUS\n" : "\n$failures PEMERIKSAAN GAGAL\n";
exit($failures === 0 ? 0 : 1);
