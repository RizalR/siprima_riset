<?php
require_once '../error_handler.php';
include '../../app/middleware/user_only.php';
include '../../app/config/koneksi.php';
require_once __DIR__ . '/../functions/email_delivery.php';

// PERBAIKAN: Gunakan 'id_user' bukan 'user_id'
$user_id = $_SESSION['id_user'] ?? 0; // Tambahkan null coalescing untuk safety

// Validasi jika user_id tidak ditemukan
if (!$user_id) {
    // Redirect ke login jika tidak ada user_id
    header('Location: ../login.php');
    exit;
}

$email_delivery_pending_count = email_delivery_pending_confirmation_count($koneksi, $user_id);

// Hitung status permohonan - TAMBAHKAN SEMUA TABEL
$total = $menunggu = $diproses = $selesai = $ditolak = 0;
$tablesToCheck = [
    'tb_kartukeluarga', 
    'tb_akta_kelahiran', 
    'tb_akta_kematian',
    'tb_laporan_peristiwa',
    'tb_pindah_alamat',      // TAMBAHKAN TABEL INI
    'tb_pindah_online',      // TAMBAHKAN TABEL INI
    'tb_cetak_ktp',
    'tb_kia'
];

foreach ($tablesToCheck as $tbl) {
    $check = $koneksi->query("SHOW TABLES LIKE '" . $tbl . "'");
    if ($check && $check->num_rows > 0) {
        $s = $koneksi->prepare("SELECT COUNT(*) AS total, 
            COALESCE(SUM(status = 'diajukan'),0) AS menunggu, 
            COALESCE(SUM(status = 'diproses'),0) AS diproses, 
            COALESCE(SUM(status = 'selesai'),0) AS selesai,
            COALESCE(SUM(status = 'ditolak'),0) AS ditolak 
            FROM `" . $tbl . "` WHERE id_user = ?");
        if ($s) {
            $s->bind_param('i', $user_id);
            $s->execute();
            $r = $s->get_result()->fetch_assoc();
            $total    += (int)($r['total'] ?? 0);
            $menunggu += (int)($r['menunggu'] ?? 0);
            $diproses += (int)($r['diproses'] ?? 0);
            $selesai  += (int)($r['selesai'] ?? 0);
            $ditolak  += (int)($r['ditolak'] ?? 0);
            $s->close();
        }
    }
    if (isset($check)) $check->close();
}



foreach ($tablesToCheck as $tbl) {
    $check = $koneksi->query("SHOW TABLES LIKE '" . $tbl . "'");
    if ($check && $check->num_rows > 0) {
        $s = $koneksi->prepare("SELECT COUNT(*) as total FROM `" . $tbl . "` WHERE id_user = ?");
        if ($s) {
            $s->bind_param('i', $user_id);
            $s->execute();
            $r = $s->get_result()->fetch_assoc();
            $jenis = str_replace(['tb_', 'akta_'], '', $tbl);
            $jenis = str_replace('_alamat', '', $jenis);
            $jenis = str_replace('kartu', 'kk', $jenis);
            
            if (isset($jenisStats[$jenis])) {
                $jenisStats[$jenis]['total'] = (int)($r['total'] ?? 0);
            }
            $s->close();
        }
    }
    if (isset($check)) $check->close();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard LINE - Pelayanan Layanan Identitas Online (LINE)</title>
    <link rel="stylesheet" href="css/dashboard_user.css?v=20261004-1">
    <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
    <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
</head>
<body>

<div class="layout">
    <!-- Sidebar SAMA dengan ajukan_permohonan.php -->
    <?php include __DIR__ . '/user_sidebar.php'; ?>

    <main class="main">
        <header class="header user-general-header">
            <?php
            require_once __DIR__ . '/user_header_brand.php';
            render_user_header_brand('Dashboard LINE');
            ?>
            <div class="user-info">
                <span>Hai, <?= htmlspecialchars($_SESSION['nama']) ?></span>
                <?php include __DIR__ . '/notification_widget.php'; ?>
                <button class="logout" id="logoutBtn2">Logout</button>
            </div>
        </header>

        <section class="content">
            <?php
            $email_delivery_status_url = 'status_permohonan.php';
            $email_delivery_audience = 'user';
            include __DIR__ . '/email_delivery_dashboard_alert.php';
            ?>
            <!-- Welcome Message -->
            <div class="welcome-box">
                <h1>Selamat Datang <?= htmlspecialchars($_SESSION['nama']) ?></h1>
                <p>Selamat Datang di LINE (Layanan Identitas Online)</p>
            </div>

            <!-- Peringatan hukum: perlindungan data pribadi & pemalsuan dokumen -->
            <div class="notice-row">
                <div class="privacy-warning" role="note" aria-labelledby="privacyWarningTitle">
                    <div class="privacy-warning-icon" aria-hidden="true">⚠️</div>
                    <div class="privacy-warning-content">
                        <h2 id="privacyWarningTitle">Peringatan Perlindungan Data Pribadi</h2>
                        <p>
                            Sesuai Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi,
                            harap menjaga kerahasiaan data dan dokumen pribadi. Jangan menyebarluaskan
                            NIK, nomor KK, akta, atau dokumen kependudukan kepada pihak yang tidak berwenang.
                        </p>
                    </div>
                </div>

                <div class="fraud-warning" role="note" aria-labelledby="fraudWarningTitle">
                    <div class="fraud-warning-icon" aria-hidden="true">🚫</div>
                    <div class="fraud-warning-content">
                        <h2 id="fraudWarningTitle">Peringatan Pemalsuan Data dan Dokumen</h2>
                        <p>
                            Memalsukan dokumen atau memberikan keterangan yang tidak benar dalam permohonan
                            dokumen kependudukan adalah tindak pidana, diatur dalam Pasal 93 Undang-Undang
                            Administrasi Kependudukan serta Pasal 263 dan 266 KUHP tentang pemalsuan surat.
                            Jangan memakai dokumen milik orang lain. Permohonan dengan data palsu akan
                            ditolak dan dapat diteruskan kepada aparat penegak hukum.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Panduan Alur Pengajuan -->
            <section class="guide-card" aria-labelledby="guideCardTitle">
                <div class="guide-card-content">
                    <span class="guide-card-eyebrow">Panduan Layanan</span>
                    <h2 id="guideCardTitle">Alur Pengajuan dan Penerimaan Dokumen</h2>
                    <p>
                        Pelajari tahapan pengajuan, verifikasi, perbaikan berkas, hingga dokumen
                        diterima sebelum membuat permohonan baru.
                    </p>
                </div>

                <button
                    type="button"
                    class="guide-thumbnail-button"
                    data-guide-open
                    aria-label="Buka gambar alur pengajuan dan penerimaan dokumen"
                    aria-haspopup="dialog"
                    aria-controls="guideModal"
                >
                    <img
                        src="/assets/alur-pengajuan-siprima.png"
                        alt="Diagram alur pengajuan dan penerimaan dokumen ST PRIMA"
                        width="800"
                        height="450"
                        loading="lazy"
                    >
                </button>
            </section>

            <!-- Cards Statistik -->
            <h2 style="font-size: 1.5rem; font-weight: 700; color: #2c3e50; margin-bottom: 20px;">
                📊 Ringkasan Permohonan
            </h2>
            <div class="cards">
                <div class="card">
                    <h3>Total Permohonan</h3>
                    <p><?= $total ?></p>
                </div>
                <div class="card">
                    <h3>Menunggu Verifikasi</h3>
                    <p><?= $menunggu ?></p>
                </div>
                <div class="card">
                    <h3>Sedang Diproses</h3>
                    <p><?= $diproses ?></p>
                </div>
                <div class="card">
                    <h3>Selesai</h3>
                    <p><?= $selesai ?></p>
                </div>
                <div class="card card-ditolak">
                    <h3>Ditolak</h3>
                    <p><?= $ditolak ?></p>
                </div>
            </div>

            <!-- Quick Actions -->
            <h2 style="font-size: 1.5rem; font-weight: 700; color: #2c3e50; margin-bottom: 20px; margin-top: 40px;">
                ⚡ Aksi Cepat
            </h2>
            <div class="quick-actions">
                <div class="action-card">
                    <h3>Ajukan Permohonan Baru</h3>
                    <p>Ajukan permohonan baru untuk Kartu Keluarga, Akta Kelahiran, Akta Kematian, Pindah Alamat, atau Laporan Peristiwa.</p>
                    <a href="ajukan_permohonan.php" class="btn-success">Ajukan Sekarang</a>
                </div>
                <div class="action-card">
                    <h3>Cek Status Permohonan</h3>
                    <p>Pantau perkembangan semua permohonan yang sedang Anda ajukan.</p>
                    <a href="status_permohonan.php" class="btn-primary">Lihat Status</a>
                </div>
                <div class="action-card">
                    <h3>Formulir Kependudukan</h3>
                    <p>Download formulir yang diperlukan untuk pengurusan administrasi kependudukan.</p>
                    <a href="formulir_user.php" class="btn-primary">Lihat Formulir</a>
                </div>
                <div class="action-card">
                    <h3>Whistleblowing</h3>
                    <p>Sampaikan dugaan pelanggaran pelayanan secara rahasia dan pantau tindak lanjut admin.</p>
                    <a href="whistleblowing.php" class="btn-primary">Buat atau Pantau Aduan</a>
                </div>
            </div>

            <!-- Info Box -->
            <div class="info-box">
                <p>Butuh bantuan? Hubungi kami di <strong>081243425557</strong> atau email <strong>dkpskabgor@gmail.com</strong>.
                <br><small>Jam operasional: Senin-Jumat 08:00-16:00 WIB</small></p>
            </div>
        </section>
    </main>
</div>

<?php include __DIR__ . '/mobile_bottom_nav.php'; ?>

<!-- Modal Preview Panduan -->
<div
    class="guide-modal-overlay"
    id="guideModal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="guideModalTitle"
    aria-hidden="true"
>
    <div class="guide-modal-box" role="document">
        <div class="guide-modal-header">
            <div>
                <span class="guide-modal-eyebrow">Panduan Layanan</span>
                <h2 id="guideModalTitle">Alur Pengajuan dan Penerimaan Dokumen</h2>
            </div>
            <button type="button" class="guide-close-button" id="guideCloseButton" aria-label="Tutup preview panduan">&times;</button>
        </div>

        <div class="guide-image-stage" id="guideImageStage">
            <img
                id="guidePreviewImage"
                src="/assets/alur-pengajuan-siprima.png"
                alt="Diagram lengkap alur pengajuan dan penerimaan dokumen ST PRIMA"
                width="800"
                height="450"
            >
        </div>

        <div class="guide-modal-footer">
            <p>Gambar disesuaikan otomatis dengan ukuran layar perangkat Anda.</p>
            <a href="ajukan_permohonan.php" class="guide-submit-link">Ajukan Permohonan</a>
        </div>
    </div>
</div>

<!-- Modal Logout - SAMA dengan ajukan_permohonan.php -->
<div class="modal-overlay" id="logoutModal">
    <div class="modal-box">
        <h3>Konfirmasi Logout</h3>
        <p>Apakah Anda yakin ingin logout?</p>
        <div class="modal-actions">
            <button id="confirmLogout" class="btn-yes">Ya, Logout</button>
            <button id="cancelLogout" class="btn-no">Batal</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Logout Modal - SAMA dengan ajukan_permohonan.php
    const logoutBtn = document.getElementById('logoutBtn');
    const logoutBtn2 = document.getElementById('logoutBtn2');
    const logoutModal = document.getElementById('logoutModal');
    const confirmLogout = document.getElementById('confirmLogout');
    const cancelLogout = document.getElementById('cancelLogout');

    // Preview panduan alur pengajuan
    const guideModal = document.getElementById('guideModal');
    const guideOpenButtons = document.querySelectorAll('[data-guide-open]');
    const guideCloseButton = document.getElementById('guideCloseButton');
    let guideLastFocusedElement = null;

    function showGuideModal(event) {
        guideLastFocusedElement = event.currentTarget;
        guideModal.classList.add('show');
        guideModal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        guideCloseButton.focus();
    }

    function hideGuideModal() {
        guideModal.classList.remove('show');
        guideModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';

        if (guideLastFocusedElement) {
            guideLastFocusedElement.focus();
        }
    }

    guideOpenButtons.forEach(function(button) {
        button.addEventListener('click', showGuideModal);
    });

    guideCloseButton.addEventListener('click', hideGuideModal);

    guideModal.addEventListener('click', function(event) {
        if (event.target === guideModal) {
            hideGuideModal();
        }
    });

    guideModal.addEventListener('keydown', function(event) {
        if (event.key !== 'Tab') return;

        const focusableElements = Array.from(
            guideModal.querySelectorAll('button:not([disabled]), a[href]')
        );
        const firstElement = focusableElements[0];
        const lastElement = focusableElements[focusableElements.length - 1];

        if (event.shiftKey && document.activeElement === firstElement) {
            event.preventDefault();
            lastElement.focus();
        } else if (!event.shiftKey && document.activeElement === lastElement) {
            event.preventDefault();
            firstElement.focus();
        }
    });
    
    function showLogoutModal() {
        logoutModal.classList.add('show');
        document.body.style.overflow = 'hidden';
    }
    
    function hideLogoutModal() {
        logoutModal.classList.remove('show');
        document.body.style.overflow = '';
    }
    
    if (logoutBtn) {
        logoutBtn.addEventListener('click', showLogoutModal);
    }
    
    if (logoutBtn2) {
        logoutBtn2.addEventListener('click', showLogoutModal);
    }
    
    if (confirmLogout) {
        confirmLogout.addEventListener('click', function() {
            window.location.href = '../logout.php';
        });
    }
    
    if (cancelLogout) {
        cancelLogout.addEventListener('click', hideLogoutModal);
    }
    
    // Close modal when clicking outside
    if (logoutModal) {
        logoutModal.addEventListener('click', function(event) {
            if (event.target === logoutModal) {
                hideLogoutModal();
            }
        });
    }
    
    // Close modal with ESC key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape' && guideModal.classList.contains('show')) {
            hideGuideModal();
            return;
        }

        if (event.key === 'Escape' && logoutModal.classList.contains('show')) {
            hideLogoutModal();
        }
    });
});
</script>

<?php include __DIR__ . '/ai_chat_widget.php'; ?>
</body>
</html>
