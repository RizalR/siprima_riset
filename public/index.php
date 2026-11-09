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
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="robots" content="index, follow, max-image-preview:large">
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
    <link rel="stylesheet" href="assets/css/index.css?v=20260906-1">
    <link rel="stylesheet" href="assets/css/service-notice.css?v=20260906-2">
    <link rel="icon" type="image/png" href="assets/prima1.png">
    <style>
        .seo-heading {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

    </style>
</head>
<body>

<header class="main-header">
    <div class="header-container">
        <div class="logo">
            <div class="logo-text">
                <span class="logo-icon">ST PRIMA</span>
                <span class="logo-subtitle">Sistem Terpadu Pelayanan Terintegrasi Identitas Masyarakat</span>
            </div>
        </div>
    </div>
</header>

<section class="hero-landing">
    <div class="hero-content">
        <div class="hero-badge">
            <img src="assets/prima1.png" alt="Logo ST PRIMA" class="hero-logo">
        </div>
        <h1 class="seo-heading">ST PRIMA Kabupaten Gorontalo - Layanan Administrasi Kependudukan Online</h1>
        <p class="hero-description">Layanan administrasi kependudukan yang cepat, mudah, dan terintegrasi untuk kemudahan masyarakat Kabupaten Gorontalo</p>
        
        <!-- Gambar inovasi dipindahkan ke sini -->
        <div class="innovations-container">
            <h2>Inovasi ST PRIMA</h2>
            <div class="innovations-grid">
                <a href="login_add.php">
                    <div class="innovation-item">
                        <div class="innovation-icon">
                            <img src="assets/add.png" alt="ADD - Adminduk Dari Desa" class="innovation-image">
                        </div>
                        <h3>ADD</h3>
                        <p>Adminduk Dari Desa</p>
                    </div>
                </a>
                <a href="login.php">
                    <div class="innovation-item">
                        <div class="innovation-icon">
                            <img src="assets/line.png" alt="LINE - Layanan Identitas Online" class="innovation-image">
                        </div>
                        <h3>LINE</h3>
                        <p>Layanan Identitas Online</p>
                    </div>
                </a>
                <a href="login_ahlak.php">
                    <div class="innovation-item">
                        <div class="innovation-icon">
                            <img src="assets/ahlak.png" alt="AHLAK - Anak Lahir Ada Akta Kelahiran" class="innovation-image">
                        </div>
                        <h3>AHLAK</h3>
                        <p>Anak Lahir Ada Akta Kelahiran</p>
                    </div>
                </a>
                <a href="login_kua.php">
                    <div class="innovation-item">
                        <div class="innovation-icon">
                            <img src="assets/PASUTRI.png" alt="PASUTRI - Pelayanan Administrasi Terintegrasi" class="innovation-image">
                        </div>
                        <h3>PASUTRI</h3>
                        <p>Pelayanan Administrasi Terintegrasi</p>
                    </div>
                </a>
                <a href="login_dasawisma.php">
                    <div class="innovation-item">
                        <div class="innovation-icon">
                            <img src="assets/logo sip pkk.png" alt="SIP PKK - Sistem Informasi Pelaporan Peristiwa Kependudukan Kolaboratif" class="innovation-image">
                        </div>
                        <h3>SIP PKK</h3>
                        <p>Sistem Informasi Pelaporan Peristiwa Kependudukan Kolaboratif</p>
                    </div>
                </a>
                <a href="login_rs.php">
                    <div class="innovation-item">
                        <div class="innovation-icon">
                            <img src="assets/st sehati.png?v=20261109" alt="ST SEHATI - Sistem Terpadu Sinergi Kelahiran dan Kematian Terintegrasi" class="innovation-image">
                        </div>
                        <h3>ST SEHATI</h3>
                        <p>Sistem Terpadu Sinergi Kelahiran dan Kematian Terintegrasi</p>
                    </div>
                </a>
            </div>
        </div>
        
        <!-- Tombol Aksi -->
        <div class="hero-buttons">
            <a href="login.php" class="btn-primary">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                    <polyline points="10 17 15 12 10 7"></polyline>
                    <line x1="15" y1="12" x2="3" y2="12"></line>
                </svg>
                Masuk Sekarang
            </a>
            <a href="register.php" class="btn-secondary">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="8.5" cy="7" r="4"></circle>
                    <line x1="20" y1="8" x2="20" y2="14"></line>
                    <line x1="23" y1="11" x2="17" y2="11"></line>
                </svg>
                Daftar Akun
            </a>
            <a href="informasi_whistleblowing.php" class="btn-wbs">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    <line x1="12" y1="8" x2="12" y2="13"></line>
                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                </svg>
                Informasi Whistleblowing
            </a>
        </div>
        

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
<section class="portal-info" aria-labelledby="portal-info-title">
    <div class="portal-info-card">
        <div class="portal-info-icon" aria-hidden="true">
            <img src="assets/favicon-logo-dukcapil.png" alt="" width="40" height="40" style="object-fit: contain;">
        </div>
        <div class="portal-info-copy">
            <h2 id="portal-info-title">Portal Informasi Dukcapil</h2>
            <p>Akses informasi Dinas Kependudukan dan Pencatatan Sipil Kabupaten Gorontalo melalui portal dinas.</p>
        </div>
        <div class="portal-info-action">
            <a class="portal-info-link" href="https://dukcapil.gorontalokab.go.id/" target="_blank" rel="noopener noreferrer" aria-describedby="portal-info-note">
                Kunjungi Portal <span aria-hidden="true">&#8599;</span>
            </a>
            <!--<small id="portal-info-note">Terbuka di tab baru</small> -->
        </div>
    </div>
</section>
<section class="visual-flow">
    <div class="container">
        <h2>Alur Pemakaian Aplikasi ST PRIMA</h2>
        <p class="section-subtitle">Visualisasi langkah-langkah mudah menggunakan layanan kami</p>
        
        <!-- Diagram Alur Utama -->
        <div class="flow-diagram">
            <div class="flow-diagram-container">
                <!-- Baris 1: Gambar Inovasi -->
                <div class="innovation-row">
                    <a href="login_add.php">
                    <div class="innovation-flow-item" data-innovation="ADD">
                        <div class="innovation-flow-icon">
                            <img src="assets/add.png" alt="ADD" class="flow-innovation-image">
                        </div>
                        <h4>ADD</h4>
                        <p>Petugas Desa</p><br>
                    </div>
                    </a>
                    
                    <a href="login.php">
                    <div class="innovation-flow-item" data-innovation="LINE">
                        <div class="innovation-flow-icon">
                            <img src="assets/line.png" alt="LINE" class="flow-innovation-image">
                        </div>
                        <h4>LINE</h4>
                        <p>Masyarakat Umum</p>
                    </div>
                    </a>
                    
                    <a href="login_ahlak.php">
                    <div class="innovation-flow-item" data-innovation="AHLAK">
                        <div class="innovation-flow-icon">
                            <img src="assets/ahlak.png" alt="AHLAK" class="flow-innovation-image">
                        </div>
                        <h4>AHLAK</h4>
                        <p>Petugas Faskes</p><br>
                    </div>
                    </a>
                    
                    <a href="login_kua.php">
                    <div class="innovation-flow-item" data-innovation="PASUTRI">
                        <div class="innovation-flow-icon">
                            <img src="assets/PASUTRI.png" alt="PASUTRI" class="flow-innovation-image">
                        </div>
                        <h4>PASUTRI</h4>
                        <p>Petugas KUA</p><br>
                    </div>
                    </a>

                    <a href="login.php">
                    <div class="innovation-flow-item" data-innovation="SIP PKK">
                        <div class="innovation-flow-icon">
                            <img src="assets/logo sip pkk.png" alt="SIP PKK" class="flow-innovation-image">
                        </div>
                        <h4>SIP PKK</h4>
                        <p>Petugas Dasawisma</p>
                    </div>
                    </a>

                    <a href="login_rs.php">
                    <div class="innovation-flow-item" data-innovation="ST SEHATI">
                        <div class="innovation-flow-icon">
                            <img src="assets/st sehati.png?v=20261109" alt="ST SEHATI" class="flow-innovation-image">
                        </div>
                        <h4>ST SEHATI</h4>
                        <p>Petugas Rumah Sakit</p>
                    </div>
                    </a>
                </div>
                
                <!-- Garis panah ke bawah -->
                <div class="flow-arrow">
                    <svg width="50" height="50" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2">
                        <path d="M12 5v14m0 0l-7-7m7 7l7-7"/>
                    </svg>
                </div>
                
                <!-- Baris 2: Registrasi/Login -->
                <div class="flow-step-row">
                    <div class="flow-step-card">
                        <div class="step-number-circle">1</div>
                        <div class="step-icon">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                                <circle cx="8.5" cy="7" r="4"></circle>
                                <line x1="20" y1="8" x2="20" y2="14"></line>
                                <line x1="23" y1="11" x2="17" y2="11"></line>
                            </svg>
                        </div>
                        <h3>Registrasi & Login</h3>
                        <div class="step-details">
                            <p><strong>Petugas Desa:</strong> Klik ADD kemudian registrasi jika belum memiliki akun, Wajib pakai email kantor desa</p>
                            <p><strong>Masyarakat:</strong> Klik masuk sekarang / daftar akun, di harapkan emailnya valid dan tidak penuh</p>
                            <p><strong>KUA/Faskes:</strong> Pakai Akun untuk login dari Dukcapil Kab. Gorontalo</p>
                        </div>
                    </div>
                </div>
                
                <!-- Garis panah ke bawah -->
                <div class="flow-arrow">
                    <svg width="50" height="50" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2">
                        <path d="M12 5v14m0 0l-7-7m7 7l7-7"/>
                    </svg>
                </div>
                
                <!-- Baris 3: Update Profil -->
                <div class="flow-step-row">
                    <div class="flow-step-card">
                        <div class="step-number-circle">2</div>
                        <div class="step-icon">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                        </div>
                        <h3>Update Profil</h3>
                        <div class="step-details">
                            <p><strong>KUA/Faskes:</strong> Wajib ganti email & no HP</p>
                            <p>Gunakan email faskes/KUA Kecamatan</p>
                            <p>Simpan perubahan data</p>
                        </div>
                    </div>
                </div>
                
                <!-- Garis panah ke bawah -->
                <div class="flow-arrow">
                    <svg width="50" height="50" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2">
                        <path d="M12 5v14m0 0l-7-7m7 7l7-7"/>
                    </svg>
                </div>
                
                <!-- Baris 4: Ajukan Permohonan -->
                <div class="flow-step-row">
                    <div class="flow-step-card">
                        <div class="step-number-circle">3</div>
                        <div class="step-icon">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                <polyline points="14 2 14 8 20 8"></polyline>
                                <line x1="16" y1="13" x2="8" y2="13"></line>
                                <line x1="16" y1="17" x2="8" y2="17"></line>
                            </svg>
                        </div>
                        <h3>Ajukan Permohonan</h3>
                        <div class="step-details">
                            <p>Pilih layanan yang dibutuhkan</p>
                            <p>Isi form dengan lengkap</p>
                            <p>Upload dokumen pendukung</p>
                            <p>Klik "Ajukan Permohonan"</p>
                        </div>
                    </div>
                </div>
                
                <!-- Garis panah ke bawah -->
                <div class="flow-arrow">
                    <svg width="50" height="50" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2">
                        <path d="M12 5v14m0 0l-7-7m7 7l7-7"/>
                    </svg>
                </div>
                
                <!-- Baris 5: Pantau Status -->
                <div class="flow-step-row">
                    <div class="flow-step-card">
                        <div class="step-number-circle">4</div>
                        <div class="step-icon">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                                <path d="M9 12l2 2 4-4"></path>
                            </svg>
                        </div>
                        <h3>Pantau Status</h3>
                        <div class="step-details">
                            <p>Pantau di menu Status Permohonan</p>
                            <p>Tahap: Pengajuan  Proses → Selesai</p>
                            
                        </div>
                    </div>
                </div>
                
                <!-- Garis panah ke bawah -->
                <div class="flow-arrow">
                    <svg width="50" height="50" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2">
                        <path d="M12 5v14m0 0l-7-7m7 7l7-7"/>
                    </svg>
                </div>
                
                <!-- Baris 6: Terima Hasil -->
                <div class="flow-step-row">
                    <div class="flow-step-card">
                        <div class="step-number-circle">5</div>
                        <div class="step-icon">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2">
                                <path d="M22 12h-4l-3 9L9 3l-3 9H2"></path>
                            </svg>
                        </div>
                        <h3>Terima Hasil</h3>
                        <div class="step-details">
                            <p>Dokumen dikirim ke email</p>
                            <p>Klik pada barcode untuk Cetak Mandiri/Download hasil permohonan</p>
                            <p>KTP / KIA jemput di kantor Dukcapil</p>
                            <p>Layanan selesai</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Keterangan Warna -->
        <div class="flow-legend">
            <h3>Keterangan Alur:</h3>
            <div class="legend-items">
                <div class="legend-item">
                    <div class="legend-color legend-1"></div>
                    <span>Pilih Inovasi Sesuai Peran</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color legend-2"></div>
                    <span>Proses Registrasi & Login</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color legend-3"></div>
                    <span>Update Profil Wajib (KUA/Faskes)</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color legend-4"></div>
                    <span>Pengajuan Permohonan</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color legend-5"></div>
                    <span>Pemantauan Status</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color legend-6"></div>
                    <span>Penerimaan Hasil</span>
                </div>
            </div>
        </div>
        
        <!-- Tombol Aksi 
        <div class="flow-actions">
            <a href="register.php" class="flow-action-btn primary">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="8.5" cy="7" r="4"></circle>
                    <line x1="20" y1="8" x2="20" y2="14"></line>
                    <line x1="23" y1="11" x2="17" y2="11"></line>
                </svg>
                Daftar Akun Sekarang
            </a>
            <a href="login.php" class="flow-action-btn secondary">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                    <polyline points="10 17 15 12 10 7"></polyline>
                    <line x1="15" y1="12" x2="3" y2="12"></line>
                </svg>
                Login ke Aplikasi
            </a>
        </div>
        -->

    </div>
</section>

<section class="features">
    <div class="container">
        <h2>Layanan Kami</h2>
        <p class="section-subtitle">Berbagai layanan administrasi kependudukan yang dapat Anda akses</p>
        
        <div class="features-grid">
            <div class="feature-card">
                <div class="feature-icon">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                </div>
                <h3>Kartu Keluarga</h3>
                <p>Pengajuan KK baru, perubahan data, atau cetak ulang dengan mudah dan cepat</p>
            </div>

            <div class="feature-card">
                <div class="feature-icon">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="12" y1="18" x2="12" y2="12"></line>
                        <line x1="9" y1="15" x2="15" y2="15"></line>
                    </svg>
                </div>
                <h3>Akta Kelahiran</h3>
                <p>Pembuatan akta kelahiran untuk anak baru lahir dengan proses yang mudah</p>
            </div>

            <div class="feature-card">
                <div class="feature-icon">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="16" y1="13" x2="8" y2="13"></line>
                        <line x1="16" y1="17" x2="8" y2="17"></line>
                    </svg>
                </div>
                <h3>Akta Kematian</h3>
                <p>Pembuatan akta kematian untuk pelaporan penduduk yang telah meninggal</p>
            </div>

            <div class="feature-card">
                <div class="feature-icon">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="16" y1="13" x2="8" y2="13"></line>
                        <line x1="16" y1="17" x2="8" y2="17"></line>
                    </svg>
                </div>
                <h3>Pindah Alamat</h3>
                <p>Pengajuan pindah alamat dengan proses yang mudah dan cepat</p>
            </div>

            <div class="feature-card">
                <div class="feature-icon">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="16" y1="13" x2="8" y2="13"></line>
                        <line x1="16" y1="17" x2="8" y2="17"></line>
                    </svg>
                </div>
                <h3>Pindah Masuk</h3>
                <p>Pengajuan pindah dari luar Kabupaten Gorontalo masuk ke Kabupaten Gorontalo</p>
            </div>
        </div>
    </div>
</section>

<footer class="main-footer">
    <div class="container">
        <div class="footer-content">
            <div class="footer-brand">
                <h3>ST PRIMA</h3>
                <p>Sistem Terpadu Pelayanan Terintegrasi Identitas Masyarakat</p>
            </div>
            <div class="footer-links">
                <h4>Layanan</h4>
                <ul>
                    <li><a href="login.php">Kartu Keluarga</a></li>
                    <li><a href="login.php">Pindah Alamat</a></li>
                    <li><a href="login.php">Akta Kelahiran</a></li>
                    <li><a href="login.php">Akta Kematian</a></li>
                </ul>
            </div>
            <div class="footer-links">
                <h4>Informasi</h4>
                <ul>
                    <li><a href="https://dukcapil.gorontalokab.go.id/" target="_blank" rel="noopener noreferrer" aria-label="Portal Dukcapil (terbuka di tab baru)">Portal Dukcapil <span aria-hidden="true">&#8599;</span></a></li>
                    <li><a href="https://dukcapil.gorontalokab.go.id/about/">Tentang Kami</a></li>
                    <li><a href="https://dukcapil.gorontalokab.go.id/contact/">Kontak</a></li>
                    <li><a href="https://dukcapil.gorontalokab.go.id/faq/">FAQ</a></li>
                    <li><a href="kebijakan_privasi.php">Kebijakan Privasi</a></li>
                    <li><a href="syarat_ketentuan.php">Syarat &amp; Ketentuan</a></li>
                    <li><a href="#" data-cookie-settings>Pengaturan Cookie</a></li>
                    <li><a href="https://api.whatsapp.com/send?phone=6281243425557&text=Sampaikan%20aduan%20anda,%20NAMA:%20%20,%20NIK:%20%20,%20PERMASALAHAN:">Bantuan</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; 2026 ST PRIMA - Dinas Kependudukan & Pencatatan Sipil Kabupaten Gorontalo. All rights reserved.</p>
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
