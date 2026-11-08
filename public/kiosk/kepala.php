<?php
// Kepala halaman kiosk: $judul_halaman wajib, $segarkan_detik opsional (meta refresh ke halaman awal).
// Perangkat dipakai bergantian: halaman tidak disimpan di cache agar tombol Back tidak menampilkan data warga sebelumnya.
header('Cache-Control: no-store, max-age=0');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php if (!empty($segarkan_detik)): ?><meta http-equiv="refresh" content="<?= (int)$segarkan_detik ?>;url=index.php"><?php endif; ?>
  <title><?= htmlspecialchars($judul_halaman, ENT_QUOTES, 'UTF-8') ?> - Kiosk ST PRIMA</title>
  <link rel="stylesheet" href="../user/css/kk.css">
  <link rel="stylesheet" href="../assets/css/form-kit.css?v=20261017-2">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="kiosk.css?v=20261101-1">
</head>
<body class="tema-form tema-line kiosk">
  <header class="kiosk-bar">
    <a href="index.php" class="kiosk-bar__judul">ST PRIMA &middot; Kiosk Layanan Disdukcapil</a>
    <div class="kiosk-bar__kanan">
      <span class="kiosk-bar__jam" id="kioskJam"></span>
      <button type="button" id="kioskLogout" class="kiosk-bar__logout"><i class="fas fa-right-from-bracket"></i> Logout</button>
    </div>
  </header>
  <div class="modal-overlay" id="logoutModal">
    <div class="modal-box">
      <h3>Konfirmasi Logout</h3>
      <p>Logout akun kiosk? Kiosk tidak bisa dipakai warga sampai petugas login lagi.</p>
      <div class="modal-actions">
        <button type="button" id="confirmLogout" class="btn-yes">Ya, Logout</button>
        <button type="button" id="cancelLogout" class="btn-no">Batal</button>
      </div>
    </div>
  </div>
  <script>
  (function () {
    const jam = document.getElementById('kioskJam');
    const tulis = () => { jam.textContent = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }); };
    tulis(); setInterval(tulis, 30000);

    const logoutModal = document.getElementById('logoutModal');
    const tutupLogout = () => { logoutModal.classList.remove('show'); };
    document.getElementById('kioskLogout').addEventListener('click', function () { logoutModal.classList.add('show'); });
    document.getElementById('confirmLogout').addEventListener('click', function () { window.location.href = '../logout.php'; });
    document.getElementById('cancelLogout').addEventListener('click', tutupLogout);
    logoutModal.addEventListener('click', function (e) { if (e.target === logoutModal) tutupLogout(); });
  })();
  </script>
