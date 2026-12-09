<?php
require_once 'error_handler.php';
require_once __DIR__ . '/../app/middleware/service_submission.php';
$home_service_state = service_hours_client_state();
$service_event_notice = $home_service_state['notice'];
$show_service_event_popup = $service_event_notice !== null;

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
$scheme = $isHttps ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
$basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
if ($basePath === '.' || $basePath === '/') {
    $basePath = '';
}

$siteBaseUrl = $scheme . '://' . $host . $basePath;
$canonicalUrl = $siteBaseUrl . '/';
$ogImageUrl = $siteBaseUrl . '/assets/prima1.png';
$seoTitle = 'ST PRIMA - Layanan Administrasi Kependudukan Kabupaten Gorontalo';
$seoDescription = 'ST PRIMA adalah layanan administrasi kependudukan online Kabupaten Gorontalo untuk pengajuan KK, akta kelahiran, akta kematian, pindah alamat, dan pindah masuk secara cepat dan terintegrasi.';

require_once __DIR__ . '/../app/config/layanan_aktif.php';
require_once __DIR__ . '/../app/config/tautan_resmi.php';
$home_tautan = siprima_tautan_resmi(); // video tutorial & medsos; hanya yang diisi di .env
function e_home($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

// Jam pengajuan online untuk baris status di hero dan kartu kontak.
$home_hours = service_hours_settings();
$home_hari = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
$home_days = array_values($home_hours['days']);
sort($home_days);
$home_days_label = ($home_days && end($home_days) - $home_days[0] === count($home_days) - 1 && count($home_days) > 1)
    ? $home_hari[$home_days[0]] . '–' . $home_hari[end($home_days)]
    : implode(', ', array_map(function ($d) use ($home_hari) { return $home_hari[$d] ?? ''; }, $home_days));
// Bila pengaturan gagal dibaca, jam tidak diketahui: baris jam disembunyikan, status hero tetap "ditutup".
$home_jam_label = !empty($home_hours['unavailable']) ? '' : ($home_hours['enabled']
    ? $home_days_label . ', ' . str_replace(':', '.', $home_hours['open']) . '–' . str_replace(':', '.', $home_hours['close']) . ' WITA'
    : 'Setiap hari, 24 jam');
$home_status_text = $home_service_state['is_open']
    ? 'Pengajuan online sedang dibuka' . ($home_hours['enabled'] ? ' · tutup pukul ' . str_replace(':', '.', $home_hours['close']) . ' WITA' : '')
    : 'Pengajuan online sedang ditutup';

// Daftar layanan pemohon umum dari katalog Aktivasi Layanan (laporan peristiwa dan whistleblowing punya pintu sendiri).
$home_layanan_desc = [
    'pindah_alamat' => 'Pengajuan pindah alamat penduduk Kabupaten Gorontalo.',
    'pindah_online' => 'Pengajuan pindah dari luar Kabupaten Gorontalo masuk ke Kabupaten Gorontalo.',
    'akta_kematian' => 'Pembuatan akta kematian untuk pelaporan penduduk yang telah meninggal.',
    'kia' => 'Kartu Identitas Anak untuk anak di bawah 17 tahun, beberapa anak dalam satu permohonan.',
    'konsultasi_data' => 'Minta operator kecamatan memeriksa data kependudukan atau pemutakhiran data seseorang.',
    'sip_mantap' => 'Laporkan warga rentan (disabilitas, lansia, ODGJ, sakit keras) yang belum punya dokumen kependudukan agar dilayani jemput bola.',
];
// Ikon garis (SVG statis, bukan input) per layanan.
$home_layanan_icon = [
    'kk' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    'cetak_ktp' => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="12" r="2.5"/><path d="M13 10h5M13 14h3"/>',
    'kia' => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="11" r="2"/><path d="M5 16c.6-1.4 1.7-2 3-2s2.4.6 3 2M14 10h4"/>',
    'pindah_alamat' => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-5h4v5"/>',
    'pindah_online' => '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
    'akta_kelahiran' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M12 18v-6M9 15h6"/>',
    'akta_kematian' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8"/>',
    'konsultasi_data' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 9h8M8 13h5"/>',
];
$home_layanan = array_diff_key(layanan_aktif_catalog()['umum']['layanan'], ['lapor_peristiwa' => 1, 'whistleblowing' => 1]);
$home_wa_url = 'https://api.whatsapp.com/send?phone=6281243425557&text=Sampaikan%20aduan%20anda,%20NAMA:%20%20,%20NIK:%20%20,%20PERMASALAHAN:';
$home_map_url = 'https://www.google.com/maps/search/?api=1&query=Dinas+Kependudukan+dan+Pencatatan+Sipil+Kabupaten+Gorontalo+Limboto';
$home_petugas = [
    ['login_add.php', 'assets/petugas/add.png', 'ADD', 'Petugas Register Adminduk'],
    ['login_ahlak.php', 'assets/petugas/ahlak.png', 'AHLAK', 'Petugas Faskes / Puskesmas'],
    ['login_kua.php', 'assets/petugas/pasutri.png', 'PASUTRI', 'Petugas KUA'],
    ['login_dasawisma.php', 'assets/petugas/sip-pkk.png', 'SIP PKK', 'Kader Dasawisma'],
    ['login_rs.php', 'assets/petugas/st-sehati.png', 'ST SEHATI', 'Petugas Rumah Sakit'],
];
?>
<?php
// Ikon garis statis (bukan input) untuk tampilan halaman awal; tanpa CDN ikon.
function ikon_home(string $nama, int $ukuran = 20): string
{
    static $jalur = [
        'portal' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><circle cx="12" cy="10" r="2.5"/><path d="M8.5 16c.7-1.5 2-2.2 3.5-2.2s2.8.7 3.5 2.2"/>',
        'chevron' => '<path d="m6 9 6 6 6-6"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'tutup' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'masuk' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5M15 12H3"/>',
        'daftar' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
        'pengaduan' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M12 8v4M12 16h.01"/>',
        'unggah' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M12 18v-6M9 15l3-3 3 3"/>',
        'pantau' => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'selesai' => '<circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/>',
        'video' => '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3z"/>',
        'panah' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'bantuan' => '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/>',
        'chat' => '<path d="M21 11.5a8.4 8.4 0 0 1-12.3 7.5L3 21l2-5.5A8.4 8.4 0 1 1 21 11.5z"/>',
        'luar' => '<path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'lokasi' => '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'jam' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5h.01"/>',
        'facebook' => '<path d="M14 8h3V4h-3c-2.8 0-5 2.2-5 5v2H6v4h3v7h4v-7h3l1-4h-4V9c0-.6.4-1 1-1z"/>',
        'tiktok' => '<path d="M13 3v13a4 4 0 1 1-4-4"/><path d="M13 3c.6 2.7 2.7 4.6 5.5 5"/>',
    ];
    return '<svg class="ikon" viewBox="0 0 24 24" width="' . $ukuran . '" height="' . $ukuran . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($jalur[$nama] ?? '') . '</svg>';
}
$home_ada_video = isset($home_tautan['video_tutorial']);
$home_alur = [
    ['daftar', 'Daftar &amp; Masuk', 'Buat akun lalu masuk. Gunakan email yang valid dan tidak penuh, karena dokumen dikirim ke email.'],
    ['unggah', 'Ajukan Permohonan', 'Pilih layanan, isi formulir dengan lengkap, dan unggah dokumen pendukung.'],
    ['pantau', 'Pantau Status', 'Lihat perkembangan di menu Status Permohonan: Pengajuan, Proses, Selesai.'],
    ['selesai', 'Terima Hasil', 'Dokumen dikirim ke email dan bisa dicetak mandiri lewat barcode. KTP-el dan KIA diambil di kantor Dukcapil.'],
];
$home_nav = [['#beranda', 'Beranda'], ['#alur-layanan', 'Alur Pelayanan']];
if ($home_ada_video) $home_nav[] = ['#video-tutorial', 'Informasi'];
$home_nav[] = ['#layanan', 'Layanan Kami'];
$home_nav[] = ['#kontak', 'Kontak'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <meta name="theme-color" content="#114F57">
    <link rel="canonical" href="<?= htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:locale" content="id_ID">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="<?= htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:site_name" content="ST PRIMA">
    <meta property="og:image" content="<?= htmlspecialchars($ogImageUrl, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars($ogImageUrl, ENT_QUOTES, 'UTF-8') ?>">
    <script type="application/ld+json">
        {
            "@context": "https://schema.org",
            "@type": "WebSite",
            "name": "ST PRIMA",
            "url": "<?= htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') ?>",
            "description": "<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>",
            "inLanguage": "id-ID"
        }
    </script>
    <link rel="stylesheet" href="assets/css/index.css?v=20261203-2">
    <link rel="stylesheet" href="assets/css/service-notice.css?v=20260906-2">
    <link rel="icon" type="image/png" href="assets/prima1.png">
    <script src="assets/js/beranda.js?v=20261203-1" defer></script>
</head>
<body>
<a class="lewati" href="#konten-utama">Lewati ke konten utama</a>

<header class="kepala">
    <div class="wrap kepala-isi">
        <a class="merek" href="#beranda" aria-label="ST PRIMA - Beranda">
            <span class="merek-logo"><img src="assets/logo-kab-gorontalo.png" width="120" height="131" alt="Logo Pemerintah Kabupaten Gorontalo"></span>
            <span class="merek-logo"><img src="assets/favicon-logo-dukcapil.png" width="250" height="250" alt="Logo Disdukcapil Kabupaten Gorontalo"></span>
            <span class="merek-teks"><strong>ST PRIMA</strong><span>Disdukcapil Kab. Gorontalo</span></span>
        </a>

        <nav class="nav-utama" aria-label="Navigasi utama">
            <?php foreach ($home_nav as $home_i => [$home_href, $home_label]): ?>
            <a class="nav-link<?= $home_i === 0 ? ' is-active' : '' ?>" href="<?= e_home($home_href) ?>"><?= e_home($home_label) ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="kepala-aksi">
            <details class="portal" data-tutup-luar>
                <summary class="tombol-portal">
                    <?= ikon_home('portal', 18) ?><span class="teks-sm">Portal Petugas</span><?= ikon_home('chevron', 14) ?>
                </summary>
                <nav class="panel-portal" aria-label="Login portal petugas">
                    <p class="panel-judul">Akses Khusus Petugas</p>
                    <?php foreach ($home_petugas as [$home_href, $home_img, $home_nama, $home_peran]): ?>
                    <a href="<?= e_home($home_href) ?>">
                        <img src="<?= e_home($home_img) ?>" width="40" height="40" alt="" loading="lazy" decoding="async">
                        <span><span class="portal-nama"><?= e_home($home_nama) ?></span><span class="portal-peran"><?= e_home($home_peran) ?></span></span>
                    </a>
                    <?php endforeach; ?>
                    <p class="panel-catatan">Masyarakat umum? <a href="login.php">Masuk di sini</a></p>
                </nav>
            </details>

            <details class="menu-hp" data-tutup-luar>
                <summary class="tombol-menu" aria-label="Menu navigasi"><span class="ikon-buka"><?= ikon_home('menu') ?></span><span class="ikon-tutup"><?= ikon_home('tutup') ?></span></summary>
                <nav class="panel-menu" aria-label="Navigasi mobile">
                    <?php foreach ($home_nav as [$home_href, $home_label]): ?>
                    <a href="<?= e_home($home_href) ?>"><span><?= e_home($home_label) ?></span><?= ikon_home('panah', 16) ?></a>
                    <?php endforeach; ?>
                </nav>
            </details>
        </div>
    </div>
</header>

<main id="konten-utama">
<section id="beranda" class="hero" aria-labelledby="judul-utama">
    <div class="hero-blob hero-blob-1" aria-hidden="true"></div>
    <div class="hero-blob hero-blob-2" aria-hidden="true"></div>
    <div class="hero-titik" aria-hidden="true"></div>
    <div class="hero-cincin hero-cincin-1" aria-hidden="true"></div>
    <div class="hero-cincin hero-cincin-2" aria-hidden="true"></div>

    <div class="wrap hero-isi">
        <div class="hero-logo"><img src="assets/prima1.png" width="500" height="500" alt="Logo ST PRIMA"></div>
        <p class="hero-status<?= $home_service_state['is_open'] ? '' : ' is-closed' ?>"><span class="status-dot" aria-hidden="true"></span><?= e_home($home_status_text) ?></p>
        <h1 id="judul-utama">Layanan Administrasi Kependudukan <span class="gradasi">Digital</span></h1>
        <p class="hero-desc">Mudah, Cepat, dan Transparan untuk seluruh masyarakat Kabupaten Gorontalo. Urus dokumen Anda dari mana saja dan kapan saja.</p>
        <div class="hero-actions">
            <a class="btn btn-masuk" href="login.php"><?= ikon_home('masuk', 18) ?><span>Masuk</span></a>
            <a class="btn btn-daftar" href="register.php"><?= ikon_home('daftar', 18) ?><span>Daftar</span></a>
            <a class="btn btn-pengaduan" href="informasi_whistleblowing.php"><?= ikon_home('pengaduan', 18) ?><span>Pengaduan</span></a>
        </div>
    </div>

    <svg class="gelombang" viewBox="0 0 1440 48" preserveAspectRatio="none" aria-hidden="true"><path d="M0,24 C360,48 1080,0 1440,24 L1440,48 L0,48 Z"/></svg>
</section>

<?php if ($home_service_state['message'] !== ''): ?>
<div class="service-home-notice-wrap">
    <section id="service-home-notice" class="service-notice" aria-label="Pemberitahuan layanan">
        <h2 class="service-notice-title"><?= htmlspecialchars($home_service_state['title'], ENT_QUOTES, 'UTF-8') ?></h2>
        <p><?= htmlspecialchars($home_service_state['summary'], ENT_QUOTES, 'UTF-8') ?></p>
        <p><?= htmlspecialchars($home_service_state['resume'], ENT_QUOTES, 'UTF-8') ?></p>
        <details><summary>Lihat detail pengumuman</summary><p><?= htmlspecialchars($home_service_state['detail'], ENT_QUOTES, 'UTF-8') ?></p></details>
        <?php if ($home_service_state['countdown']): ?><p><?= htmlspecialchars($home_service_state['countdown'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    </section>
</div>
<?php endif; ?>

<section id="alur-layanan" class="seksi" aria-labelledby="judul-alur">
    <div class="wrap">
        <div class="seksi-kepala tengah">
            <span class="pil">Alur Pelayanan</span>
            <h2 id="judul-alur">Bagaimana Cara Kerjanya?</h2>
            <p>Empat langkah dari rumah sampai dokumen selesai, tanpa perlu antre.</p>
        </div>
        <ol class="alur">
            <?php foreach ($home_alur as $home_i => [$home_ikon, $home_judul, $home_teks]): ?>
            <li class="kartu interaktif">
                <span class="alur-ikon"><?= ikon_home($home_ikon, 24) ?><span class="alur-nomor"><?= $home_i + 1 ?></span></span>
                <h3><?= $home_judul ?></h3>
                <p><?= e_home($home_teks) ?></p>
            </li>
            <?php endforeach; ?>
        </ol>
    </div>
</section>

<?php if ($home_ada_video): ?>
<section id="video-tutorial" class="seksi seksi-putih" aria-labelledby="judul-video">
    <div class="wrap sempit tengah">
        <span class="pil pil-aksen">Video Tutorial</span>
        <h2 id="judul-video">Panduan Menggunakan Layanan ST PRIMA</h2>
        <p class="seksi-sub">Simak panduan singkat berikut untuk mempelajari cara menggunakan aplikasi secara mudah, mulai dari pendaftaran akun hingga memantau status dokumen.</p>
        <ul class="poin-video">
            <li><?= ikon_home('selesai', 18) ?><span>Cara membuat akun dan aktivasi</span></li>
            <li><?= ikon_home('selesai', 18) ?><span>Langkah mengunggah persyaratan dokumen</span></li>
            <li><?= ikon_home('selesai', 18) ?><span>Memantau status pengajuan</span></li>
        </ul>
        <a class="btn btn-video" href="<?= e_home($home_tautan['video_tutorial']) ?>" target="_blank" rel="noopener noreferrer"><?= ikon_home('video', 18) ?><span>Buka Video di YouTube</span></a>
    </div>
</section>
<?php endif; ?>

<section id="layanan" class="seksi seksi-layanan" aria-labelledby="judul-layanan">
    <div class="wrap">
        <div class="seksi-kepala baris">
            <div>
                <span class="pil">Layanan Daring</span>
                <h2 id="judul-layanan">Layanan Kami</h2>
                <p>Semua layanan diajukan setelah masuk ke akun Anda dan tidak dipungut biaya.</p>
            </div>
            <a class="tautan-panah" href="login.php"><span>Masuk untuk Mengajukan</span><?= ikon_home('panah', 16) ?></a>
        </div>
        <div class="layanan-grid">
            <?php foreach ($home_layanan as $home_key => $home_item): $home_aktif = layanan_aktif_is('umum', $home_key); ?>
            <?= $home_aktif ? '<a class="kartu interaktif kartu-layanan" href="login.php">' : '<article class="kartu kartu-layanan is-off">' ?>
                <div class="kartu-kepala">
                    <span class="kartu-ikon" aria-hidden="true"><?php if ($home_key === 'sip_mantap'): ?><img src="assets/sip-mantap-192.png" alt="" width="40" height="40"><?php else: ?><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $home_layanan_icon[$home_key] ?? $home_layanan_icon['akta_kematian'] ?></svg><?php endif; ?></span>
                    <span class="badge<?= $home_aktif ? '' : ' is-off' ?>"><?= $home_aktif ? 'Aktif' : 'Sementara ditutup' ?></span>
                </div>
                <h3><?= e_home($home_item['label']) ?></h3>
                <?php if (!empty($home_item['sub'])): ?>
                <ul>
                    <?php foreach ($home_item['sub'] as $home_sub => $home_sub_label): ?>
                    <li><?= e_home($home_sub_label) ?><?php if (!layanan_aktif_is('umum', $home_key, $home_sub)): ?> <span class="teks-off">(sementara ditutup)</span><?php endif; ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <p><?= e_home($home_layanan_desc[$home_key] ?? '') ?></p>
                <?php endif; ?>
                <?php if ($home_aktif): ?><span class="tautan-panah"><span>Mulai Pengajuan</span><?= ikon_home('panah', 16) ?></span><?php endif; ?>
            <?= $home_aktif ? '</a>' : '</article>' ?>
            <?php endforeach; ?>
        </div>
    </div>
    <svg class="gelombang gelombang-putih" viewBox="0 0 1440 32" preserveAspectRatio="none" aria-hidden="true"><path d="M0,12 Q720,32 1440,12 L1440,32 L0,32 Z"/></svg>
</section>

<section id="bantuan" class="seksi seksi-putih" aria-labelledby="judul-bantuan">
    <div class="wrap">
        <div class="seksi-kepala tengah">
            <h2 id="judul-bantuan">Butuh Bantuan?</h2>
            <p>Akses panduan resmi, hubungi admin layanan, atau sampaikan laporan melalui kanal pengaduan.</p>
        </div>
        <div class="bantuan-grid">
            <a class="kartu interaktif kartu-bantuan" href="https://dukcapil.gorontalokab.go.id/" target="_blank" rel="noopener noreferrer">
                <span class="kartu-ikon"><?= ikon_home('bantuan', 24) ?></span>
                <h3>FAQ &amp; Panduan</h3>
                <p>Baca informasi dan panduan pada portal resmi Disdukcapil Kabupaten Gorontalo.</p>
            </a>
            <a class="kartu interaktif kartu-bantuan" href="<?= e_home($home_wa_url) ?>" target="_blank" rel="noopener noreferrer">
                <span class="kartu-ikon"><?= ikon_home('chat', 24) ?></span>
                <h3>Bantuan Admin</h3>
                <p>Hubungi admin melalui WhatsApp di 0812-4342-5557.</p>
            </a>
            <a class="kartu interaktif kartu-bantuan" href="informasi_whistleblowing.php">
                <span class="kartu-ikon"><?= ikon_home('pengaduan', 24) ?></span>
                <h3>Whistleblowing</h3>
                <p>Laporkan dugaan pelanggaran dalam pelayanan administrasi kependudukan.</p>
            </a>
        </div>
    </div>
</section>
</main>

<footer id="kontak" class="kaki">
    <div class="kaki-cahaya" aria-hidden="true"></div>
    <div class="wrap kaki-isi">
        <div class="kaki-grid">
            <div>
                <a class="kaki-merek" href="#beranda" aria-label="Kembali ke beranda ST PRIMA">
                    <span class="kaki-logo"><img src="assets/prima1.png" width="500" height="500" alt="" loading="lazy"></span>
                    <span>ST PRIMA</span>
                </a>
                <p class="kaki-teks">Sistem Terpadu Pelayanan Terintegrasi Identitas Masyarakat. Dinas Kependudukan dan Pencatatan Sipil Kabupaten Gorontalo.</p>
                <a class="kaki-tautan" href="https://dukcapil.gorontalokab.go.id/" target="_blank" rel="noopener noreferrer">Portal Resmi Dukcapil <?= ikon_home('luar', 14) ?></a>
            </div>

            <nav aria-label="Navigasi footer">
                <h2>Navigasi</h2>
                <ul class="kaki-daftar">
                    <li><a href="#beranda">Beranda</a></li>
                    <li><a href="#layanan">Layanan Kami</a></li>
                    <li><a href="#alur-layanan">Alur Pelayanan</a></li>
                    <li><a href="login.php">Masuk Masyarakat</a></li>
                    <li><a href="register.php">Daftar Akun</a></li>
                    <li><a href="#beranda" data-portal-open>Portal Petugas</a></li>
                    <li><a href="kebijakan_privasi.php">Kebijakan Privasi</a></li>
                    <li><a href="syarat_ketentuan.php">Syarat &amp; Ketentuan</a></li>
                    <li><a href="#" data-cookie-settings>Pengaturan Cookie</a></li>
                </ul>
            </nav>

            <div>
                <h2>Informasi Kontak</h2>
                <ul class="kaki-kontak">
                    <li><?= ikon_home('lokasi', 18) ?><span>Jl. Ahmad A. Wahab No. 78 (Samping Mie Gacoan Limboto), Limboto, Kabupaten Gorontalo</span></li>
                    <?php if ($home_jam_label !== ''): ?><li><?= ikon_home('jam', 18) ?><span>Jam pengajuan online:<br><?= e_home($home_jam_label) ?></span></li><?php endif; ?>
                    <li><?= ikon_home('chat', 18) ?><a href="<?= e_home($home_wa_url) ?>" target="_blank" rel="noopener noreferrer">Bantuan Admin:<br>0812-4342-5557</a></li>
                </ul>
                <?php if (isset($home_tautan['instagram']) || isset($home_tautan['facebook']) || isset($home_tautan['tiktok'])): ?>
                <div class="kaki-sosial">
                    <h3>Media Sosial Resmi</h3>
                    <div class="sosial-tombol">
                        <?php if (isset($home_tautan['instagram'])): ?><a href="<?= e_home($home_tautan['instagram']) ?>" target="_blank" rel="noopener noreferrer"><?= ikon_home('instagram', 16) ?><span>Instagram</span></a><?php endif; ?>
                        <?php if (isset($home_tautan['facebook'])): ?><a href="<?= e_home($home_tautan['facebook']) ?>" target="_blank" rel="noopener noreferrer"><?= ikon_home('facebook', 16) ?><span>Facebook</span></a><?php endif; ?>
                        <?php if (isset($home_tautan['tiktok'])): ?><a href="<?= e_home($home_tautan['tiktok']) ?>" target="_blank" rel="noopener noreferrer"><?= ikon_home('tiktok', 16) ?><span>TikTok</span></a><?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div>
                <h2>Lokasi Kami</h2>
                <div class="kaki-peta">
                    <span class="peta-ikon"><?= ikon_home('lokasi', 28) ?></span>
                    <p>Dinas Kependudukan dan Pencatatan Sipil Kabupaten Gorontalo, Limboto.</p>
                    <a class="btn btn-peta" href="<?= e_home($home_map_url) ?>" target="_blank" rel="noopener noreferrer"><span>Buka Peta</span><?= ikon_home('luar', 16) ?></a>
                </div>
            </div>
        </div>

        <div class="kaki-bawah">
            <p>&copy; <?= date('Y') ?> ST PRIMA - Dinas Kependudukan dan Pencatatan Sipil Kabupaten Gorontalo.</p>
            <a href="https://dukcapil.gorontalokab.go.id/" target="_blank" rel="noopener noreferrer">Portal Dinas <span aria-hidden="true">&#8599;</span></a>
        </div>
    </div>
</footer>

<?php if ($show_service_event_popup && $service_event_notice['type'] === 'closure'): ?>
<dialog id="service-announcement-dialog" class="service-announcement-dialog" aria-labelledby="serviceEventTitle" aria-describedby="serviceEventDescription">
    <button type="button" class="service-dialog-close" data-notice-close aria-label="Tutup pengumuman">&times;</button>
    <span class="service-dialog-label">Pengumuman layanan</span>
    <h2 id="serviceEventTitle"><?= htmlspecialchars($service_event_notice['title'], ENT_QUOTES, 'UTF-8') ?></h2>
    <p id="serviceEventDescription"><?= htmlspecialchars($service_event_notice['description'], ENT_QUOTES, 'UTF-8') ?></p>
    <p><strong><?= htmlspecialchars($service_event_notice['summary'], ENT_QUOTES, 'UTF-8') ?></strong></p>
    <p><?= htmlspecialchars($service_event_notice['resume'], ENT_QUOTES, 'UTF-8') ?></p>
    <p>Login, melihat status, dan unduh dokumen tetap tersedia.</p>
    <button type="button" class="service-dialog-confirm" data-notice-close autofocus>Saya Mengerti</button>
</dialog>
<?php endif; ?>
<?php if ($home_service_state['message'] !== ''): ?>
<script type="application/json" id="service-home-notice-state"><?= json_encode($home_service_state, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="assets/js/service-notice.js?v=20260906-1"></script>
<?php endif; ?>
<script src="assets/js/cookie_consent.js?v=20261108-1" defer></script>

</body>
</html>
