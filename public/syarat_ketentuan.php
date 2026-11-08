<?php
require_once __DIR__ . '/../app/security/legal_consent.php';
$versi = htmlspecialchars(SIPRIMA_TERMS_VERSION, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Syarat &amp; Ketentuan - ST PRIMA Dukcapil Kabupaten Gorontalo</title>
    <link rel="icon" href="assets/prima1.png">
    <link rel="stylesheet" href="assets/css/informasi_whistleblowing.css?v=20260902-1">
    <link rel="stylesheet" href="assets/css/legal.css?v=20261108-1">
</head>
<body>
<header class="public-header"><a href="index.php"><img src="assets/prima1.png" alt="Logo ST PRIMA"><span><strong>ST PRIMA</strong><small>Dukcapil Kabupaten Gorontalo</small></span></a><nav><a href="index.php">Beranda</a><a href="login.php">Masuk</a></nav></header>
<main>
<section class="public-hero"><span>Ketentuan Layanan</span><h1>Syarat &amp; Ketentuan</h1><p>Versi <?= $versi ?>. Dengan membuat akun dan menggunakan ST PRIMA, Anda menyetujui ketentuan berikut.</p></section>
<section class="public-content legal-content">
    <article>
        <h2>1. Layanan</h2>
        <p>ST PRIMA adalah layanan daring Dinas Kependudukan dan Pencatatan Sipil Kabupaten Gorontalo untuk pengajuan dan pemantauan permohonan administrasi kependudukan. Layanan ini gratis.</p>

        <h2>2. Akun</h2>
        <ul>
            <li>Satu NIK hanya dapat memiliki satu akun pemohon.</li>
            <li>Akun bersifat pribadi. Anda bertanggung jawab menjaga kerahasiaan kata sandi dan atas semua aktivitas di akun Anda.</li>
            <li>Segera ganti kata sandi atau hubungi admin jika Anda menduga akun disalahgunakan.</li>
        </ul>

        <h2>3. Kebenaran Data</h2>
        <p>Anda wajib memberikan data dan dokumen yang benar, lengkap, dan milik sendiri atau yang Anda berwenang ajukan. Pemalsuan data atau dokumen dapat dikenai sanksi sesuai Undang-Undang Administrasi Kependudukan dan peraturan perundang-undangan lainnya.</p>

        <h2>4. Larangan</h2>
        <ul>
            <li>Menggunakan data pribadi orang lain tanpa hak.</li>
            <li>Mengunggah berkas berbahaya atau konten yang melanggar hukum.</li>
            <li>Mencoba mengakses data pengguna lain, mengganggu, atau menguji keamanan sistem tanpa izin tertulis.</li>
        </ul>

        <h2>5. Pemrosesan Permohonan</h2>
        <p>Permohonan diverifikasi oleh petugas. Petugas dapat meminta perbaikan atau menolak permohonan yang tidak memenuhi persyaratan. Waktu penyelesaian mengikuti standar pelayanan Disdukcapil.</p>

        <h2>6. Penonaktifan dan Penghapusan Akun</h2>
        <p>Admin dapat menonaktifkan akun yang melanggar ketentuan ini. Anda dapat menghapus akun sendiri sesuai <a href="kebijakan_privasi.php">Kebijakan Privasi</a> bagian Penghapusan Akun.</p>

        <h2>7. Data Pribadi</h2>
        <p>Pengelolaan data pribadi Anda diatur dalam <a href="kebijakan_privasi.php">Kebijakan Privasi</a>.</p>

        <h2>8. Perubahan Ketentuan</h2>
        <p>Ketentuan ini dapat diperbarui. Versi terbaru selalu tersedia di halaman ini.</p>

        <h2>9. Kontak</h2>
        <p>Email: <a href="mailto:dkpskabgor@gmail.com">dkpskabgor@gmail.com</a> &middot; Telepon/WhatsApp: 0812-4342-5557</p>
    </article>
</section>
</main>
<footer>© <?= date('Y') ?> Dinas Kependudukan dan Pencatatan Sipil Kabupaten Gorontalo</footer>
<script src="assets/js/cookie_consent.js?v=20261108-1" defer></script>
</body>
</html>
