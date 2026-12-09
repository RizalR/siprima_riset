<?php
declare(strict_types=1);

// Uji tampilan bersama: sidebar operator/admin, label status "wajib alasan", dan validasi tautan resmi
// halaman awal. Tanpa database; sidebar dirender dengan sesi palsu.
// Jalankan: php tests/tampilan_bersama_test.php

require_once __DIR__ . '/../app/config/tautan_resmi.php';

$failures = 0;

function cek(string $judul, bool $lulus, string $catatan = ''): void
{
    global $failures;
    if (!$lulus) $failures++;
    printf("  [%s] %s%s\n", $lulus ? ' OK ' : 'GAGAL', $judul, $catatan === '' ? '' : ' — ' . $catatan);
}
function sumber(string $path): string
{
    return (string)file_get_contents(__DIR__ . '/../' . $path);
}
function render(string $file, array $variabel): string
{
    extract($variabel);
    ob_start();
    include $file;
    return (string)ob_get_clean();
}

echo "Sidebar operator\n";
$halamanOperator = [
    'dashboard_operator.php' => 'dashboard', 'proses_pengajuan.php' => 'proses', 'proses_cetak_ktp.php' => 'ktp',
    'proses_kia.php' => 'kia', 'proses_konsultasi_data.php' => 'konsultasi', 'riwayat_operator.php' => 'riwayat',
    'formulir_operator.php' => 'formulir',
];
foreach ($halamanOperator as $file => $kunci) {
    $src = sumber('public/user/' . $file);
    cek("$file memakai operator_sidebar.php (menu $kunci)",
        str_contains($src, "\$operatorHalamanAktif = '$kunci'") && str_contains($src, "include __DIR__ . '/operator_sidebar.php'"));
    cek("$file tidak lagi memuat menu inline", !str_contains($src, '<li><a href="proses_pengajuan.php">'));
    cek("$file memuat css/operator_bersama.css", str_contains($src, 'css/operator_bersama.css'));
}
$_SESSION = ['role' => 'operator', 'operator_type' => 'desa'];
$htmlDesa = render(__DIR__ . '/../public/user/operator_sidebar.php', ['operatorHalamanAktif' => 'kia']);
cek('menu aktif KIA bertanda aria-current', (bool)preg_match('#<li class="active"><a href="proses_kia.php" aria-current="page">#', $htmlDesa));
cek('hanya satu menu aktif', substr_count($htmlDesa, 'aria-current="page"') === 1);
cek('Konsultasi Data tersembunyi untuk operator non-kecamatan', !str_contains($htmlDesa, 'proses_konsultasi_data.php'));
cek('logout default tombol #logoutBtn', str_contains($htmlDesa, 'id="logoutBtn"'));
cek('ikon SVG disembunyikan dari pembaca layar', substr_count($htmlDesa, 'aria-hidden="true"') >= 8);
$_SESSION = ['role' => 'operator', 'operator_type' => 'kecamatan'];
$htmlKec = render(__DIR__ . '/../public/user/operator_sidebar.php', ['operatorLogoutLangsung' => true, 'operatorSidebarId' => 'operatorSidebar']);
cek('Konsultasi Data tampil untuk operator kecamatan', str_contains($htmlKec, 'proses_konsultasi_data.php'));
cek('varian logout langsung memakai tautan', str_contains($htmlKec, 'href="../logout.php"') && !str_contains($htmlKec, 'id="logoutBtn"'));
cek('id sidebar diteruskan', str_contains($htmlKec, '<aside class="sidebar" id="operatorSidebar">'));
cek('sidebar operator menolak akses selain operator', str_contains(sumber('public/user/operator_sidebar.php'), "!== 'operator'"));

echo "\nSidebar admin\n";
$halamanAdmin = ['aktivasi_layanan', 'dashboard_admin', 'dokumen_belum_diterima', 'formulir', 'kapasitas', 'kinerja_operator',
    'laporan_admin', 'manajemen_formulir_digital', 'manajemen_operator', 'pengaturan_layanan', 'reset_password', 'sip_pkk',
    'tanggapan_pemohon', 'verifikasi_pendaftaran', 'whistleblowing'];
foreach ($halamanAdmin as $h) {
    $src = sumber("public/admin/$h.php");
    cek("$h.php memakai admin_sidebar.php", str_contains($src, "include __DIR__ . '/admin_sidebar.php'"));
    cek("$h.php tidak lagi memuat menu inline", !str_contains($src, '<li><a href="manajemen_operator.php">'));
    cek("$h.php: modal logout tersedia bila memakai tombol #logoutBtn",
        str_contains($src, '$adminLogoutLangsung = true') || str_contains($src, "getElementById('logoutBtn')") || str_contains($src, 'getElementById("logoutBtn")')
        || str_contains($src, '<script src="common.js"></script>'));
}
$_SESSION = ['role' => 'admin'];
$_SERVER['SCRIPT_NAME'] = '/public/admin/kapasitas.php';
$htmlAdmin = render(__DIR__ . '/../public/admin/admin_sidebar.php', []);
foreach ($halamanAdmin as $h) cek("menu admin memuat $h.php", str_contains($htmlAdmin, 'href="' . $h . '.php"'));
cek('menu Kapasitas aktif di kapasitas.php', (bool)preg_match('#<li class="active"><a href="kapasitas.php" aria-current="page">#', $htmlAdmin));
cek('hanya satu menu admin aktif', substr_count($htmlAdmin, 'aria-current="page"') === 1);
cek('logout admin default tombol #logoutBtn', str_contains($htmlAdmin, 'id="logoutBtn" class="sidebar-btn"'));
cek('label di-escape (Laporan &amp; Analisis)', str_contains($htmlAdmin, 'Laporan &amp; Analisis'));
$_SERVER['SCRIPT_NAME'] = '/public/admin/kinerja_operator.php';
$htmlKinerja = render(__DIR__ . '/../public/admin/admin_sidebar.php', ['adminLogoutLangsung' => true]);
cek('logout langsung admin memakai tautan', str_contains($htmlKinerja, 'href="../logout.php"') && !str_contains($htmlKinerja, 'id="logoutBtn"'));
cek('menu Kinerja Operator aktif di kinerja_operator.php', (bool)preg_match('#<a href="kinerja_operator.php" aria-current="page">#', $htmlKinerja));
cek('sidebar admin menolak akses selain admin', str_contains(sumber('public/admin/admin_sidebar.php'), "!== 'admin'"));

echo "\nLabel status wajib alasan\n";
foreach (['proses_pengajuan.php', 'proses_cetak_ktp.php', 'proses_kia.php'] as $file) {
    $src = sumber('public/user/' . $file);
    cek("$file: opsi Ditolak (wajib isi alasan)", str_contains($src, 'Ditolak (wajib isi alasan)'));
    cek("$file: nilai opsi tetap ditolak", str_contains($src, 'value="ditolak"'));
}
cek('server tetap mewajibkan alasan penolakan', str_contains(sumber('public/user/service_tracking.php'), 'ditolak'));

echo "\nTautan resmi halaman awal\n";
$valid = [
    ['video_tutorial', 'https://www.youtube.com/watch?v=contoh'], ['video_tutorial', 'https://youtu.be/contoh'],
    ['instagram', 'https://www.instagram.com/contoh'], ['facebook', 'https://facebook.com/contoh'],
];
foreach ($valid as [$jenis, $url]) cek("diterima: $jenis $url", siprima_tautan_resmi_valid($jenis, $url));
$tolak = [
    ['video_tutorial', 'http://www.youtube.com/watch?v=contoh', 'bukan https'],
    ['video_tutorial', 'https://youtube.com.contoh.net/x', 'host asing menyerupai'],
    ['instagram', 'javascript:alert(1)', 'skema javascript'],
    ['instagram', 'https://www.facebook.com/contoh', 'host tidak sesuai jenis'],
    ['facebook', 'https://user:pass@facebook.com/contoh', 'memuat kredensial'],
    ['facebook', '//facebook.com/contoh', 'tanpa skema'],
    ['lain', 'https://www.youtube.com/', 'jenis tidak dikenal'],
];
foreach ($tolak as [$jenis, $url, $alasan]) cek("ditolak: $alasan", !siprima_tautan_resmi_valid($jenis, $url));
echo "\nHalaman awal (tampilan Jihan, fitur ST PRIMA)\n";
$index = sumber('public/index.php');
cek('tombol Pengaduan di hero', (bool)preg_match('#class="btn btn-pengaduan" href="informasi_whistleblowing.php"#', $index));
cek('halaman awal tidak menulis nama lama aplikasi', !preg_match('/SI ?PRIMA/', $index));
foreach (['cdn.tailwindcss', 'fonts.googleapis', 'font-awesome', '<iframe'] as $asing) {
    cek("tanpa $asing (tanpa CDN/iframe)", !str_contains($index, $asing));
}
cek('portal memakai <details> agar jalan tanpa JS', str_contains($index, '<details class="portal"'));
cek('dialog Portal Petugas lama sudah dihapus', !str_contains($index, 'petugas-dialog'));
cek('pengumuman layanan tetap ada', str_contains($index, 'id="service-home-notice"') && str_contains($index, 'id="service-announcement-dialog"'));
cek('tautan cookie dan kebijakan tetap ada', str_contains($index, 'data-cookie-settings') && str_contains($index, 'kebijakan_privasi.php') && str_contains($index, 'syarat_ketentuan.php'));

// Render halaman di proses PHP terpisah (fungsi halaman tidak bisa dideklarasikan dua kali) dengan env tertentu.
function render_beranda(array $env): string
{
    $kode = '$_SERVER["REQUEST_METHOD"]="GET";$_SERVER["SCRIPT_NAME"]="/public/index.php";$_SERVER["HTTP_HOST"]="localhost";'
        . '$_SERVER["REQUEST_URI"]="/public/index.php";$_SERVER["REMOTE_ADDR"]="127.0.0.1";chdir(' . var_export(__DIR__ . '/../public', true) . ');'
        . 'include "index.php";';
    $proses = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-r', $kode], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipa, null, $env + getenv());
    if (!is_resource($proses)) return '';
    $html = (string)stream_get_contents($pipa[1]);
    stream_get_contents($pipa[2]);
    proc_close($proses);
    return $html;
}
$kosong = render_beranda(['TAUTAN_VIDEO_TUTORIAL' => '', 'TAUTAN_INSTAGRAM' => '', 'TAUTAN_FACEBOOK' => '', 'TAUTAN_TIKTOK' => '']);
cek('render halaman awal berhasil', str_contains($kosong, '</html>'), strlen($kosong) . ' byte');
cek('env kosong: seksi Video Tutorial disembunyikan', !str_contains($kosong, 'id="video-tutorial"'));
cek('env kosong: menu Informasi disembunyikan', !str_contains($kosong, '>Informasi</a>'));
cek('env kosong: Media Sosial Resmi disembunyikan', !str_contains($kosong, 'Media Sosial Resmi'));
cek('portal memuat 5 pintu petugas', substr_count($kosong, 'assets/petugas/') === 5 && str_contains($kosong, 'href="login_dasawisma.php"'));
cek('kartu layanan dari katalog dengan badge', (bool)preg_match('#class="badge(?: is-off)?">(Aktif|Sementara ditutup)<#', $kosong));
cek('tidak ada nama lama di hasil render', !preg_match('/SI ?PRIMA/', $kosong));
$isi = render_beranda(['TAUTAN_VIDEO_TUTORIAL' => 'https://www.youtube.com/watch?v=contoh',
    'TAUTAN_INSTAGRAM' => 'https://www.instagram.com/contoh', 'TAUTAN_FACEBOOK' => 'https://www.facebook.com/contoh', 'TAUTAN_TIKTOK' => 'https://www.tiktok.com/@contoh']);
cek('env terisi: seksi Video Tutorial tampil', str_contains($isi, 'id="video-tutorial"') && str_contains($isi, 'href="https://www.youtube.com/watch?v=contoh" target="_blank" rel="noopener noreferrer"'));
cek('env terisi: menu Informasi tampil', str_contains($isi, '>Informasi</a>'));
cek('env terisi: Instagram & Facebook tampil', str_contains($isi, 'href="https://www.instagram.com/contoh" target="_blank" rel="noopener noreferrer"')
    && str_contains($isi, 'href="https://www.facebook.com/contoh" target="_blank" rel="noopener noreferrer"'));
cek('env terisi: TikTok tampil', str_contains($isi, 'href="https://www.tiktok.com/@contoh" target="_blank" rel="noopener noreferrer"') && str_contains($isi, '<span>TikTok</span>'));
$jahat = render_beranda(['TAUTAN_VIDEO_TUTORIAL' => 'javascript:alert(1)', 'TAUTAN_INSTAGRAM' => 'http://www.instagram.com/x',
    'TAUTAN_FACEBOOK' => 'https://contoh-asing.example/x', 'TAUTAN_TIKTOK' => 'https://contoh-asing.example/@x']);
cek('env tidak valid: tidak ada tautan yang tampil', !str_contains($jahat, 'id="video-tutorial"') && !str_contains($jahat, 'Media Sosial Resmi')
    && !str_contains($jahat, 'javascript:alert') && !str_contains($jahat, 'contoh-asing.example'));

echo "\nHalaman daftar akun (tampilan Jihan, keamanan ST PRIMA)\n";
foreach (['register', 'register_petugas_desa'] as $hal) {
    $src = sumber("public/$hal.php");
    cek("$hal: tanpa CDN", !preg_match('#cdn\.tailwindcss|fonts\.googleapis|unpkg\.com|lucide#i', $src));
    cek("$hal: memuat daftar_akun.css dan logo prima1.png", str_contains($src, 'assets/css/daftar_akun.css') && str_contains($src, 'assets/prima1.png'));
    cek("$hal: tidak menulis nama lama aplikasi (konstanta SIPRIMA_* dikecualikan)", !preg_match('/SI ?PRIMA(?!_)/', $src));
    cek("$hal: token CSRF dan persetujuan S&K tetap ada", str_contains($src, 'csrf_input()') && str_contains($src, 'name="agree_privacy"'));
}
$reg = sumber('public/register.php');
cek('register: checklist password bersama tetap terpasang', str_contains($reg, 'data-password-rules>') && str_contains($reg, 'data-password-match="password"')
    && str_contains($reg, 'data-password-rules-config') && str_contains($reg, 'assets/js/password_rules.js'));
cek('register: kolom password tetap dalam .password-wrapper', substr_count($reg, 'password-wrapper') === 2);
cek('register: pemeriksaan sesi CSRF sebelum submit tetap ada', str_contains($reg, 'requestFreshCsrfToken') && str_contains($reg, 'sessionProblemMessage'));
$ptg = sumber('public/register_petugas_desa.php');
cek('petugas: persetujuan, unggah surat tugas, dan pemuat desa tetap ada', str_contains($ptg, 'name="agree_terms"') && str_contains($ptg, 'name="surat_tugas"')
    && str_contains($ptg, 'function loadDesa') && str_contains($ptg, 'assets/js/stable-upload.js'));
cek('petugas: nilai desa dari POST di-escape', !str_contains($ptg, '<?= $formData[\'id_desa\'] ?>'));

echo "\nHalaman login (tampilan Jihan, warna & logo per portal)\n";
foreach (['login', 'login_add'] as $hal) {
    $src = sumber("public/$hal.php");
    cek("$hal: tanpa CDN", !preg_match('#cdn\.tailwindcss|fonts\.googleapis|unpkg\.com|lucide#i', $src));
    cek("$hal: memuat daftar_akun.css", str_contains($src, 'assets/css/daftar_akun.css'));
    cek("$hal: tidak menulis nama lama aplikasi", !preg_match('/SI ?PRIMA(?!_)/', $src));
    cek("$hal: token CSRF, CAPTCHA, dan kunci percobaan tetap ada", str_contains($src, 'csrf_input()') && str_contains($src, 'name="captcha_answer"')
        && str_contains($src, "\$throttle_status['is_locked']"));
    cek("$hal: kolom login tetap name=username/password", str_contains($src, 'name="username"') && str_contains($src, 'name="password"'));
}
$lgn = sumber('public/login.php');
cek('login: penyegaran token CSRF sebelum submit tetap ada', str_contains($lgn, "\$_GET['csrf_refresh']") && str_contains($lgn, "csrfUrl.searchParams.set('csrf_refresh', '1')"));
cek('login_add: tetap mengirim ke proses_login.php?type=petugas_desa', str_contains(sumber('public/login_add.php'), 'action="proses_login.php?type=petugas_desa"'));

// Render tiap portal di proses terpisah: tema warna & logo harus mengikuti portalnya.
function render_login(string $halaman): string
{
    $kode = '$_SERVER["REQUEST_METHOD"]="GET";$_SERVER["SCRIPT_NAME"]="/public/' . $halaman . '";$_SERVER["HTTP_HOST"]="localhost";'
        . '$_SERVER["REQUEST_URI"]="/public/' . $halaman . '";$_SERVER["REMOTE_ADDR"]="127.0.0.1";chdir(' . var_export(__DIR__ . '/../public', true) . ');'
        . 'include ' . var_export($halaman, true) . ';';
    $proses = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-d', 'session.save_path=' . sys_get_temp_dir(), '-r', $kode],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipa);
    if (!is_resource($proses)) return '';
    $html = (string)stream_get_contents($pipa[1]);
    stream_get_contents($pipa[2]);
    proc_close($proses);
    return $html;
}
$portal = [
    'login.php' => ['assets/prima1.png', null],
    'login_kua.php' => ['assets/petugas/pasutri.png', '--secondary: #2e6b34'],
    'login_ahlak.php' => ['assets/petugas/ahlak.png', '--secondary: #0b7a6b'],
    'login_rs.php' => ['assets/petugas/st-sehati.png', '--latar: linear-gradient(135deg, #b91c1c 0%, #111827 50%, #1d4ed8 100%)'],
    'login_dasawisma.php' => ['assets/petugas/sip-pkk.png', '--secondary: #1e3a8a'],
    'login_add.php' => ['assets/petugas/add.png', '--secondary: #2f7d32'],
];
foreach ($portal as $hal => [$logo, $tema]) {
    $html = render_login($hal);
    $ok = str_contains($html, '</html>') && str_contains($html, 'src="' . $logo . '"')
        && ($tema === null ? !str_contains($html, '--latar:') : str_contains($html, $tema));
    cek("$hal: logo & warna portal benar", $ok, strlen($html) . ' byte');
}

echo $failures === 0 ? "\nSEMUA PEMERIKSAAN LULUS\n" : "\n{$failures} PEMERIKSAAN GAGAL\n";
exit($failures === 0 ? 0 : 1);
