<?php
require_once '../error_handler.php';

include '../../app/middleware/petugas_desa_only.php';
require_once __DIR__ . '/../../app/config/layanan_aktif.php';
$aktif = layanan_aktif_pintu('add');
$flash_success = null;
if (isset($_SESSION['success_message'])) {
    $flash_success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Ajukan Permohonan</title>
  <!-- Tailwind CSS CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="css/petugas_desa_ajukan_permohonan.page.css?v=20260927-2">
  <link rel="stylesheet" href="css/petugas_desa_shell.css?v=20260825-1">
  <link rel="stylesheet" href="../assets/css/layanan-aktif.css?v=20261024-1">
  <link rel="stylesheet" href="../assets/css/cari_layanan.css?v=20261204-1">
  <script src="../assets/js/cari_layanan.js?v=20261204-1" defer></script>
</head>
<body class="petugas-desa-ui">

  <div class="layout">

    <?php include __DIR__ . '/petugas_desa_sidebar.php'; ?>

    <div class="menu-toggle">☰</div>

    <main class="main">
      <header class="header petugas-desa-header">
        <?php
        require_once __DIR__ . '/petugas_desa_header_brand.php';
        render_petugas_desa_header_brand('Ajukan Permohonan', 'Adminduk Dari Desa (ADD)');
        ?>
        <div class="user-info">
          Hai, <?= htmlspecialchars($_SESSION['nama']) ?>
          <button class="logout" id="logoutBtn2">Logout</button>
        </div>
      </header>

      <section class="content">
        <!-- Flash Toast -->
        <?php if (!empty($flash_success)): ?>
          <div class="toast toast-success">
            <?= htmlspecialchars($flash_success) ?>
          </div>
        <?php endif; ?>

        <h2 class="text-2xl font-bold text-gray-800 mb-2">Pilih Jenis Permohonan</h2>
        <p class="text-gray-600 mb-8">Silakan pilih jenis permohonan yang ingin Anda ajukan:</p>

        <div class="cari-layanan" data-cari-layanan="serviceGrid" hidden>
          <label class="cari-layanan__label" for="cariLayanan">Cari layanan</label>
          <div class="cari-layanan__kolom">
            <svg class="cari-layanan__ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" id="cariLayanan" placeholder="Misal: KK, akta, KTP, KIA" autocomplete="off" enterkeyhint="search">
            <button type="button" class="cari-layanan__hapus" aria-label="Hapus pencarian" hidden>&times;</button>
          </div>
          <p class="cari-layanan__info" aria-live="polite"></p>
        </div>
        <div class="service-grid" id="serviceGrid">

          <!-- Laporkan Peristiwa 
          <a href="lapor_peristiwa.php" class="service-card" style="text-decoration: none; color: inherit;">
            <div class="icon">⚠️</div>
            <h3>Laporkan Peristiwa</h3>
            <p>Untuk dasawisma melaporkan peristiwa lahir/mati/penduduk rentan adminduk</p>
            <button class="btn-select">Lapor Sekarang</button>
          </a>
          -->

          <!-- Kartu Keluarga -->
          <?= layanan_aktif_kartu_buka($aktif['kk'], 'petugas_desa_kk_pilih_jenis.php') ?>
            <div class="icon">👨‍👩‍👧‍👦</div>
            <h3>Kartu Keluarga</h3>
            <p>Ajukan KK baru, KK hilang, cetak biodata, atau perubahan data Kartu Keluarga.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          <?= layanan_aktif_kartu_tutup($aktif['kk']) ?>

          <!-- Cetak KTP-el -->
          <?= layanan_aktif_kartu_buka($aktif['cetak_ktp'], 'petugas_desa_cetak_ktp.php') ?>
            <div class="icon">🪪</div>
            <h3>Cetak KTP-el</h3>
            <p>Ajukan cetak ulang KTP-el warga yang hilang atau rusak, tanpa surat kuasa. Bisa untuk 5 orang dalam satu permohonan.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          <?= layanan_aktif_kartu_tutup($aktif['cetak_ktp']) ?>

          <!-- KIA -->
          <?= layanan_aktif_kartu_buka($aktif['kia'], 'petugas_desa_kia.php') ?>
            <div class="icon">🧒</div>
            <h3>Kartu Identitas Anak (KIA)</h3>
            <p>Ajukan KIA untuk anak warga di bawah 17 tahun. Bisa untuk beberapa anak dalam satu permohonan.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          <?= layanan_aktif_kartu_tutup($aktif['kia']) ?>

          <!-- Pindah Alamat -->
          <?= layanan_aktif_kartu_buka($aktif['pindah_alamat'], 'petugas_desa_pindah_alamat.php') ?>
            <div class="icon">🏠</div>
            <h3>Pindah Alamat</h3>
            <p>Ajukan permohonan pindah alamat antar desa / kecamatan / kab / kota / Provinsi.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          <?= layanan_aktif_kartu_tutup($aktif['pindah_alamat']) ?>

          <!-- Pindah Online / dari luar kabupaten -->
          <?= layanan_aktif_kartu_buka($aktif['pindah_online'], 'petugas_desa_pindah_online.php') ?>
            <div class="icon">✈️</div>
            <h3><span class="judul-lengkap">Pindah Masuk (Asal Luar Kab Gorontalo)</span><span class="judul-mobile">Pindah Masuk</span></h3>
            <p>Ajukan permohonan pindah alamat asal alamat luar Kabupaten Gorontalo ke Kabupaten Gorontalo.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          <?= layanan_aktif_kartu_tutup($aktif['pindah_online']) ?>

          <!-- Akta Kelahiran -->
          <?= layanan_aktif_kartu_buka($aktif['akta_kelahiran'], 'petugas_desa_akta_kelahiran_pilih_jenis.php') ?>
            <div class="icon">👶</div>
            <h3>Akta Kelahiran</h3>
            <p>Ajukan permohonan pembuatan Akta Kelahiran sebagai bukti hukum atas kelahiran seseorang.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          <?= layanan_aktif_kartu_tutup($aktif['akta_kelahiran']) ?>

          <!-- Akta Kematian -->
          <?= layanan_aktif_kartu_buka($aktif['akta_kematian'], 'petugas_desa_akta_kematian.php') ?>
            <div class="icon">🕊️</div>
            <h3>Akta Kematian</h3>
            <p>Ajukan permohonan pembuatan Akta Kematian sebagai bukti hukum atas kematian seseorang.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          <?= layanan_aktif_kartu_tutup($aktif['akta_kematian']) ?>

          <!-- Konsultasi Data -->
          <?= layanan_aktif_kartu_buka($aktif['konsultasi_data'], 'petugas_desa_konsultasi_data_ajukan.php') ?>
            <div class="icon">🔎</div>
            <h3>Konsultasi Data</h3>
            <p>Minta operator kecamatan mengecek data kependudukan atau pemutakhiran data.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          <?= layanan_aktif_kartu_tutup($aktif['konsultasi_data']) ?>

          <!-- SIP MANTAP -->
          <?= layanan_aktif_kartu_buka($aktif['sip_mantap'], 'petugas_desa_sip_mantap_ajukan.php') ?>
            <div class="icon"><img src="../assets/sip-mantap-192.png" alt="" width="56" height="56" style="display:block;width:1.25em;height:1.25em"></div>
            <h3>SIP MANTAP</h3>
            <p>Laporkan warga disabilitas, lansia, ODGJ, atau sakit keras yang belum punya dokumen kependudukan untuk pelayanan jemput bola.</p>
            <button class="btn-select">Buat Laporan</button>
          <?= layanan_aktif_kartu_tutup($aktif['sip_mantap']) ?>
        </div>

        <div class="cari-layanan__kosong" id="cariLayananKosong" role="status" hidden>
          <h3>Layanan tidak ditemukan</h3>
          <p>Coba kata lain seperti “KK”, “Akta”, atau “KIA”.</p>
          <button type="button">Reset pencarian</button>
        </div>
        <!-- Info Box -->
        <div class="mt-10 p-6 bg-blue-50 border border-blue-200 rounded-lg">
          <h3 class="text-lg font-semibold text-blue-800 mb-2">📋 Informasi Penting</h3>
          <ul class="text-blue-700 space-y-2">
            <li>• Pastikan data yang Anda berikan sudah benar dan lengkap</li>
            <li>• Siapkan dokumen pendukung yang diperlukan</li>
            <li>• Hubungi <strong>Admin 081243425557</strong> jika ada kendala</li>
            <li>• Anda akan menerima notifikasi via email</li>
          </ul>
        </div>
      </section>
    </main>
  </div>

  <!-- Modal Logout - SAMA dengan dashboard_user -->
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

  <script src="js/petugas_desa_ajukan_permohonan.page.js"></script>


<?php include __DIR__ . '/petugas_desa_mobile_bottom_nav.php'; ?>
</body>
</html>
