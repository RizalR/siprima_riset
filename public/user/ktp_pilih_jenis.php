<?php
require_once '../error_handler.php';
require_once __DIR__ . '/../functions/cetak_ktp.php';
include '../../app/middleware/user_only.php';
require_once __DIR__ . '/../../app/config/layanan_aktif.php';

// Kartu dijaga sejajar dengan daftar jenis di cetak_ktp.php: label diambil dari helper,
// sedangkan tujuan dan penjelasan khusus halaman ini.
$kategori = [
    'milik_sendiri' => [
        'ikon' => '🪪',
        'tujuan' => 'cetak_ktp.php?jenis=milik_sendiri',
        'teks' => 'Cetak ulang KTP-el Anda sendiri, atau bersama anggota yang masih satu KK (tanpa surat kuasa). Siapkan foto KTP-el atau Surat Keterangan Hilang KTP-el dari Polsek tiap orang dan foto selfie Anda memegangnya; bila bersama anggota 1 KK, tambahkan foto KK.',
    ],
    'milik_orang_lain' => [
        'ikon' => '🤝',
        'tujuan' => 'cetak_ktp.php?jenis=milik_orang_lain',
        'teks' => 'Pengurusan diwakilkan, bisa sampai 5 orang dalam satu permohonan. Bila pemilik masih satu KK dengan Anda: tanpa surat kuasa, cukup foto KTP-el/Surat Keterangan Hilang tiap pemilik, foto KK, dan foto Anda memegang KTP-el Anda. Bila tidak satu KK: tiap pemilik wajib foto KTP-el/Surat Keterangan Hilang, foto Surat Kuasa F-1.07 (ditandatangani di atas materai), dan foto selfie Anda bersama pemilik KTP-el memegang surat kuasa tersebut.',
    ],
];

function esc_pilih($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Jenis Permohonan Cetak KTP-el</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="css/ajukan_permohonan.css?v=20260927-2">
  <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
  <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
  <style>
    /* Gaya sendiri: css/ajukan_permohonan.css tidak memuat .btn-secondary,
       sehingga tautan kembali akan tampil sebagai teks biasa tanpa aturan ini. */
    .tombol-kembali-baris {
      margin-top: 28px;
      padding-top: 20px;
      border-top: 1px solid #e2e8f0;
    }
    .tombol-kembali {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      padding: 12px 22px;
      border: 2px solid #1d4ed8;
      border-radius: 10px;
      background: #ffffff;
      color: #1d4ed8;
      font-size: 16px;
      font-weight: 600;
      text-decoration: none;
      box-shadow: 0 1px 3px rgba(15, 23, 42, .12);
      transition: background-color .15s ease, color .15s ease, box-shadow .15s ease;
    }
    .tombol-kembali:hover,
    .tombol-kembali:focus-visible {
      background: #1d4ed8;
      color: #ffffff;
      box-shadow: 0 4px 10px rgba(29, 78, 216, .3);
    }
    @media (max-width: 640px) {
      .tombol-kembali {
        width: 100%;
        justify-content: center;
      }
    }
  </style>
  <link rel="stylesheet" href="../assets/css/layanan-aktif.css?v=20261024-1">
</head>
<body>

  <div class="layout">

    <?php include __DIR__ . '/user_sidebar.php'; ?>

    <main class="main">
      <header class="header user-general-header">
        <?php
        require_once __DIR__ . '/user_header_brand.php';
        render_user_header_brand('Cetak KTP-el');
        ?>
        <div class="user-info">
          Hai, <?= esc_pilih($_SESSION['nama'] ?? '') ?>
          <button class="logout" id="logoutBtn2">Logout</button>
        </div>
      </header>

      <section class="content">
        <h2 class="text-2xl font-bold text-gray-800 mb-2">Pilih Jenis Permohonan Cetak KTP-el</h2>
        <p class="text-gray-600 mb-4">Pilih kategori yang sesuai dengan kondisi Anda agar dokumen yang diminta tepat:</p>

        <?php include __DIR__ . '/panduan_cetak_ktp_kartu.php'; ?>

        <div class="service-grid service-grid--sub">
          <?php foreach (siprima_cetak_ktp_jenis_options() as $kode => $label): ?>
          <?php $aktifSub = layanan_aktif_is('umum', 'cetak_ktp', $kode); ?>
          <?= layanan_aktif_kartu_buka($aktifSub, $kategori[$kode]['tujuan']) ?>
            <div class="icon"><?= esc_pilih($kategori[$kode]['ikon']) ?></div>
            <h3><?= esc_pilih($label) ?></h3>
            <p><?= esc_pilih($kategori[$kode]['teks']) ?></p>
            <button class="btn-select">Ajukan Sekarang</button>
          <?= layanan_aktif_kartu_tutup($aktifSub) ?>
          <?php endforeach; ?>
        </div>

        <div class="mt-10 p-6 bg-blue-50 border border-blue-200 rounded-lg">
          <h3 class="text-lg font-semibold text-blue-800 mb-2">📋 Informasi Penting</h3>
          <ul class="text-blue-700 space-y-2">
            <li>• Foto dokumen harus jelas dan terbaca</li>
            <li>• Cara pengambilan dipilih saat mengajukan: <strong>ambil di kantor</strong> atau <strong>COD</strong> (pesan kurir resmi sendiri, unggah screenshot pesanan dan foto KTP-el lama yang sudah digunting; ongkos dibayar langsung kepada kurir)</li>
            <li>• Hubungi <strong>Admin 081243425557</strong> jika ada kendala</li>
          </ul>
        </div>

        <div class="tombol-kembali-baris">
          <a href="ajukan_permohonan.php" class="tombol-kembali">
            <span aria-hidden="true">&#8592;</span> Kembali ke Menu Permohonan
          </a>
        </div>
      </section>
    </main>
  </div>

  <?php include __DIR__ . '/mobile_bottom_nav.php'; ?>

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
    const logoutBtn2 = document.getElementById('logoutBtn2');
    const logoutModal = document.getElementById('logoutModal');
    const confirmLogout = document.getElementById('confirmLogout');
    const cancelLogout = document.getElementById('cancelLogout');

    function showLogoutModal() {
      logoutModal.classList.add('show');
      document.body.style.overflow = 'hidden';
    }

    function hideLogoutModal() {
      logoutModal.classList.remove('show');
      document.body.style.overflow = '';
    }

    if (logoutBtn2) logoutBtn2.addEventListener('click', showLogoutModal);
    if (confirmLogout) confirmLogout.addEventListener('click', () => window.location.href = '../logout.php');
    if (cancelLogout) cancelLogout.addEventListener('click', hideLogoutModal);

    if (logoutModal) {
      logoutModal.addEventListener('click', function(event) {
        if (event.target === logoutModal) hideLogoutModal();
      });
      document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape' && logoutModal.classList.contains('show')) hideLogoutModal();
      });
    }
  });
  </script>

</body>
</html>
