<?php
require_once '../error_handler.php';
include '../../app/middleware/user_only.php';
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
  <link rel="stylesheet" href="css/ajukan_permohonan.css">
  <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
  <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
</head>
<body>

  <div class="layout">

    <?php include __DIR__ . '/user_sidebar.php'; ?>

    <main class="main">
      <header class="header user-general-header">
        <?php
        require_once __DIR__ . '/user_header_brand.php';
        render_user_header_brand('Ajukan Permohonan');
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
          <script>window._userUtils?.removeToasts(5000);</script>
        <?php endif; ?>

        <h2 class="text-2xl font-bold text-gray-800 mb-2">Pilih Jenis Permohonan</h2>
        <p class="text-gray-600 mb-8">Silakan pilih jenis permohonan yang ingin Anda ajukan:</p>

        <div class="service-grid">

          <!-- Laporkan Peristiwa -->
          <a href="lapor_peristiwa.php" class="service-card" style="text-decoration: none; color: inherit;">
            <div class="icon">⚠️</div>
            <h3>Laporkan Peristiwa</h3>
            <p>Untuk dasawisma melaporkan peristiwa lahir/mati/penduduk rentan adminduk</p>
            <button class="btn-select">Lapor Sekarang</button>
          </a>

          <!-- Kartu Keluarga -->
          <a href="kk.php" class="service-card" style="text-decoration: none; color: inherit;">
            <div class="icon">👨‍👩‍👧‍👦</div>
            <h3>Kartu Keluarga</h3>
            <p>Ajukan permohonan pembuatan atau perubahan Kartu Keluarga untuk mengelola data anggota keluarga Anda.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          </a>

          <!-- Pindah Alamat -->
          <a href="pindah_alamat.php" class="service-card" style="text-decoration: none; color: inherit;">
            <div class="icon">🏠</div>
            <h3>Pindah Alamat</h3>
            <p>Ajukan permohonan pindah alamat antar desa / kecamatan / kab / kota / Provinsi.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          </a>

          <!-- Pindah Online / dari luar kabupaten -->
          <a href="pindah_online.php" class="service-card" style="text-decoration: none; color: inherit;">
            <div class="icon">✈️</div>
            <h3>Pindah Masuk (Asal Luar Kab Gorontalo)</h3>
            <p>Ajukan permohonan pindah alamat asal alamat luar Kabupaten Gorontalo ke Kabupaten Gorontalo.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          </a>

          <!-- Akta Kelahiran -->
          <a href="akta_kelahiran.php" class="service-card" style="text-decoration: none; color: inherit;">
            <div class="icon">👶</div>
            <h3>Akta Kelahiran</h3>
            <p>Ajukan permohonan pembuatan Akta Kelahiran sebagai bukti hukum atas kelahiran seseorang.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          </a>

          <!-- Generator Nama Bayi -->
          <a href="generate_nama_bayi.php" class="service-card" style="text-decoration: none; color: inherit;">
            <div class="icon">✨</div>
            <h3>Generator Nama Bayi</h3>
            <p>Buat inspirasi rangkaian nama bayi minimal dua kata beserta arti dari nama tersebut.</p>
            <button class="btn-select">Generate Nama</button>
          </a>

          <!-- Akta Kematian -->
          <a href="akta_kematian.php" class="service-card" style="text-decoration: none; color: inherit;">
            <div class="icon">🕊️</div>
            <h3>Akta Kematian</h3>
            <p>Ajukan permohonan pembuatan Akta Kematian sebagai bukti hukum atas kematian seseorang.</p>
            <button class="btn-select">Ajukan Sekarang</button>
          </a>
        </div>

        <!-- Info Box -->
        <div class="mt-10 p-6 bg-blue-50 border border-blue-200 rounded-lg">
          <h3 class="text-lg font-semibold text-blue-800 mb-2">📋 Informasi Penting</h3>
          <ul class="text-blue-700 space-y-2">
            <li>• Pastikan data yang Anda berikan sudah benar dan lengkap</li>
            <li>• Siapkan dokumen pendukung yang diperlukan</li>
            <li>• Hubungi <strong>Admin 081243425557</strong> jika ada kendala</li>
            <li>• Hasil dokumen yang anda ajukan akan terkirim via email</li>
          </ul>
        </div>
      </section>
    </main>
  </div>

  <?php include __DIR__ . '/mobile_bottom_nav.php'; ?>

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

  <script>
  document.addEventListener('DOMContentLoaded', function() {
    // Logout Modal - SAMA dengan dashboard_user
    const logoutBtn = document.getElementById('logoutBtn');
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
      if (event.key === 'Escape' && logoutModal.classList.contains('show')) {
        hideLogoutModal();
      }
    });
  });
  </script>

<?php include __DIR__ . '/ai_chat_widget.php'; ?>
</body>
</html>
