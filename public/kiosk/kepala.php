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
  <title><?= htmlspecialchars($judul_halaman, ENT_QUOTES, 'UTF-8') ?> - Kiosk SIPRIMA</title>
  <link rel="stylesheet" href="../user/css/kk.css">
  <link rel="stylesheet" href="../assets/css/form-kit.css?v=20261017-2">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="kiosk.css?v=20261027-1">
</head>
<body class="tema-form tema-line kiosk">
  <header class="kiosk-bar">
    <a href="index.php" class="kiosk-bar__judul">SIPRIMA &middot; Kiosk Layanan Disdukcapil</a>
    <span class="kiosk-bar__jam" id="kioskJam"></span>
  </header>
  <script>
  (function () {
    const jam = document.getElementById('kioskJam');
    const tulis = () => { jam.textContent = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }); };
    tulis(); setInterval(tulis, 30000);

    // Logout khusus petugas: tekan-tahan jam 3 detik (tidak terlihat warga, tetap bisa tanpa keyboard fisik).
    let tahan = null;
    const batal = () => { clearTimeout(tahan); tahan = null; };
    jam.addEventListener('pointerdown', function () {
      batal();
      tahan = setTimeout(function () {
        tahan = null;
        if (confirm('Logout akun kiosk? Kiosk tidak bisa dipakai warga sampai petugas login lagi.')) window.location.href = '../logout.php';
      }, 3000);
    });
    ['pointerup', 'pointerleave', 'pointercancel'].forEach(function (ev) { jam.addEventListener(ev, batal); });
    jam.addEventListener('contextmenu', function (e) { e.preventDefault(); });
  })();
  </script>
