<?php
require_once __DIR__ . '/../app/security/legal_consent.php';
$versi = htmlspecialchars(SIPRIMA_TERMS_VERSION, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Kebijakan Privasi - ST PRIMA Dukcapil Kabupaten Gorontalo</title>
    <link rel="icon" href="assets/prima1.png">
    <link rel="stylesheet" href="assets/css/informasi_whistleblowing.css?v=20260902-1">
    <link rel="stylesheet" href="assets/css/legal.css?v=20261108-1">
</head>
<body>
<header class="public-header"><a href="index.php"><img src="assets/prima1.png" alt="Logo ST PRIMA"><span><strong>ST PRIMA</strong><small>Dukcapil Kabupaten Gorontalo</small></span></a><nav><a href="index.php">Beranda</a><a href="login.php">Masuk</a></nav></header>
<main>
<section class="public-hero"><span>Perlindungan Data Pribadi</span><h1>Kebijakan Privasi</h1><p>Versi <?= $versi ?>. Kebijakan ini menjelaskan bagaimana ST PRIMA mengumpulkan, menggunakan, menyimpan, dan melindungi data pribadi Anda.</p></section>
<section class="public-content legal-content">
    <article>
        <h2>1. Pengendali Data</h2>
        <p>Data pribadi pada ST PRIMA dikelola oleh Dinas Kependudukan dan Pencatatan Sipil (Disdukcapil) Kabupaten Gorontalo sebagai pengendali data pribadi, sesuai Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi dan peraturan administrasi kependudukan yang berlaku.</p>

        <h2>2. Data yang Kami Kumpulkan</h2>
        <ul>
            <li><strong>Data akun:</strong> nama, NIK, email, nomor HP, alamat, dan kata sandi (disimpan dalam bentuk hash, tidak dapat dibaca).</li>
            <li><strong>Data permohonan:</strong> data dan dokumen yang Anda unggah saat mengajukan layanan (akta, KK, KTP-el, pindah, dan lainnya), termasuk data anggota keluarga yang Anda masukkan.</li>
            <li><strong>Data teknis:</strong> cookie sesi, alamat IP, dan catatan aktivitas keamanan (misalnya percobaan login) untuk mencegah penyalahgunaan.</li>
        </ul>

        <h2>3. Tujuan Penggunaan</h2>
        <ul>
            <li>Memverifikasi identitas dan memproses permohonan administrasi kependudukan.</li>
            <li>Mengirim notifikasi status permohonan dan dokumen hasil.</li>
            <li>Mengirim notifikasi WhatsApp ke nomor HP Anda saat permohonan Selesai atau Ditolak (beserta alasan penolakan). Notifikasi ini aktif otomatis untuk akun yang mendaftar sendiri dan dapat dimatikan kapan saja di menu Profil atau ikon lonceng notifikasi. Pesan tidak memuat nama atau NIK Anda; NIK, nomor KK, dan nomor HP di dalam alasan penolakan disamarkan.</li>
            <li>Menjaga keamanan sistem dan mencegah penipuan.</li>
            <li>Menyusun statistik layanan tanpa menampilkan identitas perorangan.</li>
        </ul>
        <p>Data Anda tidak dijual dan tidak digunakan untuk iklan.</p>

        <h2>4. Pihak Lain yang Terlibat</h2>
        <ul>
            <li>Petugas Disdukcapil, petugas desa, rumah sakit, KUA, dan puskesmas yang berwenang, sebatas yang diperlukan untuk memproses permohonan.</li>
            <li>Penyedia layanan teknis (hosting, email, dan pustaka tampilan dari CDN).</li>
            <li>Penyedia layanan pengiriman WhatsApp, yang menerima nomor HP tujuan dan isi pesan notifikasi semata-mata untuk mengirimkannya kepada Anda.</li>
            <li>Penyedia layanan asisten AI, hanya untuk teks pertanyaan yang Anda ketik di fitur chat. Jangan menulis NIK, nomor KK, kata sandi, atau data pribadi lain di fitur tersebut.</li>
        </ul>

        <h2>5. Cookie</h2>
        <p><strong>Cookie esensial</strong> (cookie sesi login dan token keamanan) selalu digunakan karena tanpa cookie ini Anda tidak dapat masuk dan mengajukan permohonan.</p>
        <p><strong>Cookie analitik/pelacak</strong> hanya dipasang jika Anda memberi izin melalui banner cookie. Anda dapat mengubah pilihan kapan saja.</p>
        <p><button type="button" class="legal-button" data-cookie-settings>Pengaturan Cookie</button></p>

        <h2>6. Penyimpanan dan Retensi</h2>
        <p>Data akun disimpan selama akun aktif. Data dan dokumen permohonan merupakan arsip administrasi kependudukan pemerintah dan disimpan sesuai ketentuan kearsipan, termasuk setelah akun dihapus.</p>

        <h2>7. Hak Anda</h2>
        <ul>
            <li>Mengakses dan memperbarui data akun melalui menu Profil.</li>
            <li>Menarik persetujuan cookie analitik kapan saja.</li>
            <li>Mematikan notifikasi WhatsApp kapan saja melalui menu Profil.</li>
            <li>Menghapus akun (lihat bagian 8).</li>
            <li>Mengajukan pertanyaan atau keberatan atas pemrosesan data pribadi melalui kontak di bawah.</li>
        </ul>

        <h2>8. Penghapusan Akun</h2>
        <p>Pemohon umum dapat menghapus akunnya sendiri melalui menu <strong>Profil &rarr; Hapus Akun</strong> dengan memasukkan kata sandi. Penghapusan hanya dapat dilakukan jika tidak ada permohonan yang masih diproses.</p>
        <p>Saat akun dihapus, NIK, email, nomor HP, alamat, dan kata sandi pada akun dihapus sehingga akun tidak dapat digunakan lagi. Nama dan data permohonan yang sudah diajukan tetap disimpan sebagai arsip pelayanan. Anda dapat mendaftar kembali dengan NIK yang sama.</p>
        <p>Akun petugas desa, petugas dasawisma, rumah sakit, KUA, dan puskesmas dihapus melalui permintaan kepada admin Disdukcapil.</p>

        <h2>9. Keamanan</h2>
        <p>Kami menggunakan koneksi terenkripsi, kata sandi ter-hash, pembatasan akses berdasarkan peran, dan pencatatan aktivitas keamanan. Jika terjadi kegagalan pelindungan data pribadi, kami akan memberi tahu sesuai ketentuan peraturan perundang-undangan.</p>

        <h2>10. Kontak</h2>
        <p>Dinas Kependudukan dan Pencatatan Sipil Kabupaten Gorontalo<br>Email: <a href="mailto:dkpskabgor@gmail.com">dkpskabgor@gmail.com</a><br>Telepon/WhatsApp: 0812-4342-5557</p>

        <h2>11. Perubahan Kebijakan</h2>
        <p>Kebijakan ini dapat diperbarui. Versi terbaru selalu tersedia di halaman ini. Lihat juga <a href="syarat_ketentuan.php">Syarat &amp; Ketentuan</a>.</p>
    </article>
</section>
</main>
<footer>© <?= date('Y') ?> Dinas Kependudukan dan Pencatatan Sipil Kabupaten Gorontalo</footer>
<script src="assets/js/cookie_consent.js?v=20261108-1" defer></script>
</body>
</html>
