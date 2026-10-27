<?php
require_once '../error_handler.php';
include '../../app/middleware/petugas_dasawisma_only.php';

function esc($s) { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FAQ &amp; Panduan Petugas Dasawisma - SIP PKK</title>
    <link rel="stylesheet" href="../user/css/dashboard_user.css?v=20261004-1">
    <link rel="stylesheet" href="../user/css/mobile_bottom_nav.css?v=20260903-1">
    <link rel="stylesheet" href="../user/css/user_sidebar.css?v=20260824-1">
    <link rel="stylesheet" href="css/dasawisma.css?v=20261026-1">
</head>
<body>
<div class="layout">
    <?php include __DIR__ . '/dasawisma_sidebar.php'; ?>
    <div class="menu-toggle">☰</div>

    <main class="main">
        <header class="header user-general-header">
            <?php
            require_once __DIR__ . '/dasawisma_header_brand.php';
            render_dasawisma_header_brand('FAQ & Panduan', 'Petugas Dasawisma • Cara melaporkan peristiwa kependudukan');
            ?>
            <div class="user-info">
                <span>Hai, <?= esc($_SESSION['nama']) ?></span>
                <button class="logout" id="logoutBtn2">Logout</button>
            </div>
        </header>

        <section class="content dw-faq">
            <details open>
                <summary>Apa itu SIP PKK?</summary>
                <p>SIP PKK (Sistem Informasi Pelaporan Peristiwa Kependudukan Kolaboratif) adalah layanan bagi Petugas Dasawisma untuk melaporkan peristiwa kependudukan di wilayah tugasnya, agar dapat ditindaklanjuti oleh petugas desa dan Dinas Dukcapil.</p>
            </details>
            <details>
                <summary>Peristiwa apa saja yang dapat dilaporkan?</summary>
                <ul>
                    <li>Kelahiran (anak lahir yang belum memiliki akta kelahiran).</li>
                    <li>Kematian (termasuk data untuk Buku Pokok Pemakaman desa).</li>
                    <li>Penduduk rentan administrasi kependudukan, misalnya belum memiliki akta, KK, atau belum rekam KTP-el.</li>
                </ul>
            </details>
            <details>
                <summary>Bagaimana cara membuat laporan?</summary>
                <ul>
                    <li>Buka menu <strong>Laporkan Peristiwa</strong>.</li>
                    <li>Pilih jenis peristiwa lalu isi data subjek, tempat, dan tanggal peristiwa.</li>
                    <li>Unggah foto selfie pelapor sebagai dokumen wajib, serta dokumen pendukung bila ada (JPG/PNG).</li>
                    <li>Tekan <strong>Laporkan Peristiwa</strong>. Laporan langsung diteruskan ke petugas desa di wilayah tugas Anda.</li>
                </ul>
            </details>
            <details>
                <summary>Bagaimana memantau tindak lanjut laporan?</summary>
                <p>Buka menu <strong>Status Laporan</strong>. Status laporan: <em>Diajukan</em> (menunggu petugas desa), <em>Diproses</em> (sedang ditindaklanjuti menjadi permohonan), <em>Selesai</em>, atau <em>Ditolak</em> beserta alasannya.</p>
            </details>
            <details>
                <summary>Laporan saya ditolak, apa yang harus dilakukan?</summary>
                <p>Baca alasan penolakan pada Status Laporan, lalu tekan tombol edit untuk memperbaiki data atau dokumen dan ajukan kembali. Laporan yang sudah diproses atau selesai tidak dapat diubah.</p>
            </details>
            <details>
                <summary>Apakah wilayah tugas dapat diubah?</summary>
                <p>Wilayah tugas ditetapkan saat pendaftaran dan dilampiri SK dari Ketua PKK. Jika ada perubahan penugasan, silakan hubungi administrator SI PRIMA.</p>
            </details>
            <details>
                <summary>Bagaimana mengganti password atau data kontak?</summary>
                <p>Buka menu <strong>Profil</strong>. Anda dapat memperbarui email, nomor HP, alamat, dan mengganti password.</p>
            </details>
        </section>
    </main>
</div>
<?php include __DIR__ . '/dasawisma_page_end.php'; ?>
</body>
</html>
