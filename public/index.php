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
    'konsultasi_data' => 'Minta operator kecamatan memeriksa data kependudukan atau pemutakhiran data seseorang.',
];
// Ikon garis (SVG statis, bukan input) per layanan.
$home_layanan_icon = [
    'kk' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    'cetak_ktp' => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="12" r="2.5"/><path d="M13 10h5M13 14h3"/>',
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
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <meta name="theme-color" content="#063b40">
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
    <link rel="stylesheet" href="assets/css/index.css?v=20261117-3">
    <link rel="stylesheet" href="assets/css/service-notice.css?v=20260906-2">
    <link rel="icon" type="image/png" href="assets/prima1.png">
    <script src="assets/js/beranda.js?v=20261117-2"></script>
</head>
<body>

<header class="topbar">
    <div class="wrap topbar-inner">
        <a class="brand" href="./">
            <img src="assets/logo-kab-gorontalo.png" width="120" height="131" alt="Logo Pemerintah Kabupaten Gorontalo">
            <img src="assets/favicon-logo-dukcapil.png" width="250" height="250" alt="Logo Disdukcapil Kabupaten Gorontalo">
            <span class="brand-text"><strong>ST PRIMA</strong><span>Disdukcapil Kabupaten Gorontalo</span></span>
        </a>
        <a class="btn-petugas" href="#petugas-dialog" data-petugas-open>Portal Petugas</a>
    </div>
</header>

<main>
<section class="hero" aria-labelledby="judul-utama">
    <div class="wrap hero-inner">
        <img class="hero-logo" data-load style="--d:0ms" src="assets/prima1.png" width="500" height="500" alt="Logo ST PRIMA">
        <h1 id="judul-utama" data-load style="--d:80ms">ST PRIMA</h1>
        <p class="hero-sub" data-load style="--d:140ms">Sistem Terpadu Pelayanan Terintegrasi Identitas Masyarakat</p>
        <p class="hero-desc" data-load style="--d:200ms">Layanan administrasi kependudukan online Kabupaten Gorontalo.</p>
        <p class="hero-status<?= $home_service_state['is_open'] ? '' : ' is-closed' ?>" data-load style="--d:260ms"><span class="status-dot" aria-hidden="true"></span><?= e_home($home_status_text) ?></p>
        <div class="hero-actions" data-load style="--d:320ms">
            <a class="btn btn-masuk" href="login.php">Masuk</a>
            <a class="btn btn-daftar" href="register.php">Daftar Akun</a>
        </div>
        <p class="hero-petugas" data-load style="--d:380ms"><a href="#petugas-dialog" data-petugas-open>Petugas Register Adminduk, faskes, KUA, rumah sakit, atau kader dasawisma? Gunakan Portal Petugas</a></p>
    </div>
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

<section id="layanan" class="section" aria-labelledby="judul-layanan">
    <div class="wrap">
        <h2 id="judul-layanan" class="section-title">Layanan Kami</h2>
        <p class="section-sub">Semua layanan diajukan setelah masuk ke akun Anda dan tidak dipungut biaya.</p>
        <div class="layanan-grid">
            <?php $home_n = 0; foreach ($home_layanan as $home_key => $home_item): $home_aktif = layanan_aktif_is('umum', $home_key); ?>
            <article class="card layanan-card" data-reveal style="--i:<?= $home_n++ % 4 ?>">
                <div class="card-head">
                    <span class="card-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $home_layanan_icon[$home_key] ?? $home_layanan_icon['akta_kematian'] ?></svg></span>
                    <span class="badge<?= $home_aktif ? '' : ' is-off' ?>"><?= $home_aktif ? 'Aktif' : 'Sementara ditutup' ?></span>
                </div>
                <h3><?= e_home($home_item['label']) ?></h3>
                <?php if (!empty($home_item['sub'])): ?>
                <ul>
                    <?php foreach ($home_item['sub'] as $home_sub => $home_sub_label): ?>
                    <li><?= e_home($home_sub_label) ?><?php if (!layanan_aktif_is('umum', $home_key, $home_sub)): ?> <span class="is-off">(sementara ditutup)</span><?php endif; ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <p><?= e_home($home_layanan_desc[$home_key] ?? '') ?></p>
                <?php endif; ?>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section id="alur" class="section section-alt" aria-labelledby="judul-alur">
    <div class="wrap">
        <h2 id="judul-alur" class="section-title">Alur Pengajuan</h2>
        <p class="section-sub">Empat langkah dari rumah sampai dokumen selesai.</p>
        <ol class="alur">
            <li class="card" data-reveal style="--i:0"><h3>Daftar &amp; Masuk</h3><p>Buat akun lalu masuk. Gunakan email yang valid dan tidak penuh, karena dokumen dikirim ke email.</p></li>
            <li class="card" data-reveal style="--i:1"><h3>Ajukan Permohonan</h3><p>Pilih layanan, isi formulir dengan lengkap, dan unggah dokumen pendukung.</p></li>
            <li class="card" data-reveal style="--i:2"><h3>Pantau Status</h3><p>Lihat perkembangan di menu Status Permohonan: Pengajuan, Proses, Selesai.</p></li>
            <li class="card" data-reveal style="--i:3"><h3>Terima Hasil</h3><p>Dokumen dikirim ke email dan bisa dicetak mandiri lewat barcode. KTP-el dan KIA diambil di kantor Dukcapil.</p></li>
        </ol>
    </div>
</section>

<section id="informasi" class="section" aria-labelledby="judul-info">
    <div class="wrap">
        <h2 id="judul-info" class="section-title">Informasi &amp; Kontak</h2>
        <div class="info-grid">
            <a class="card info-card" href="informasi_whistleblowing.php" data-reveal style="--i:0">
                <h3>Informasi Whistleblowing</h3>
                <p>Laporkan dugaan pelanggaran dalam pelayanan administrasi kependudukan.</p>
            </a>
            <a class="card info-card" href="https://dukcapil.gorontalokab.go.id/" target="_blank" rel="noopener noreferrer" data-reveal style="--i:1">
                <h3>Portal Dukcapil</h3>
                <p>Informasi Dinas Kependudukan dan Pencatatan Sipil Kabupaten Gorontalo.</p>
            </a>
            <div class="card kontak-card" data-reveal style="--i:2">
                <h3>Kontak Kantor</h3>
                <p>Jl. Ahmad A. Wahab No. 78 (Samping Mie Gacoan Limboto), Limboto, Kabupaten Gorontalo. <a href="<?= e_home($home_map_url) ?>" target="_blank" rel="noopener noreferrer">Buka di peta</a></p>
                <?php if ($home_jam_label !== ''): ?><p>Jam pengajuan online: <strong><?= e_home($home_jam_label) ?></strong></p><?php endif; ?>
                <p>Bantuan admin: <strong>WhatsApp 0812-4342-5557</strong></p>
                <a class="btn btn-wa" href="<?= e_home($home_wa_url) ?>" target="_blank" rel="noopener noreferrer">Chat via WhatsApp</a>
            </div>
        </div>
    </div>
</section>
</main>

<footer class="footer">
    <div class="wrap footer-inner">
        <div class="footer-brand">
            <img src="assets/logo-kab-gorontalo.png" width="120" height="131" alt="Logo Pemerintah Kabupaten Gorontalo" loading="lazy">
            <img src="assets/favicon-logo-dukcapil.png" width="250" height="250" alt="Logo Disdukcapil Kabupaten Gorontalo" loading="lazy">
            <p><strong>ST PRIMA</strong><br>Dinas Kependudukan dan Pencatatan Sipil Kabupaten Gorontalo</p>
        </div>
        <nav class="footer-links" aria-label="Tautan footer">
            <a href="login.php">Masuk</a>
            <a href="register.php">Daftar Akun</a>
            <a href="#petugas-dialog" data-petugas-open>Portal Petugas</a>
            <a href="kebijakan_privasi.php">Kebijakan Privasi</a>
            <a href="syarat_ketentuan.php">Syarat &amp; Ketentuan</a>
            <a href="#" data-cookie-settings>Pengaturan Cookie</a>
        </nav>
    </div>
    <p class="wrap footer-copy">&copy; <?= date('Y') ?> ST PRIMA · Dinas Kependudukan dan Pencatatan Sipil Kabupaten Gorontalo.</p>
</footer>

<dialog id="petugas-dialog" class="petugas" aria-labelledby="judul-petugas" aria-describedby="ket-petugas">
    <button type="button" class="petugas-close" data-petugas-close aria-label="Tutup Portal Petugas">&times;</button>
    <h2 id="judul-petugas">Portal Petugas</h2>
    <p id="ket-petugas">Khusus petugas yang telah diberi akun. Masyarakat umum silakan gunakan tombol Masuk.</p>
    <ul class="petugas-list">
        <?php foreach ($home_petugas as [$home_href, $home_img, $home_nama, $home_peran]): ?>
        <li><a href="<?= e_home($home_href) ?>">
            <img src="<?= e_home($home_img) ?>" width="44" height="44" alt="" loading="lazy" decoding="async">
            <span class="petugas-nama"><?= e_home($home_nama) ?></span>
            <span class="petugas-peran"><?= e_home($home_peran) ?></span>
        </a></li>
        <?php endforeach; ?>
    </ul>
    <p class="petugas-umum">Saya masyarakat umum. <a href="login.php">Masuk di sini</a></p>
</dialog>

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
