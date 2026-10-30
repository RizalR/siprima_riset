<?php
// Layar awal kiosk kantor: Cetak KTP-el lewat formulir, layanan lain langsung mengambil nomor antrian QSystem.
require_once '../error_handler.php';
require_once '../../app/middleware/kiosk_only.php';
require_once __DIR__ . '/../functions/kiosk_qsystem.php';

$user_id = (int)$_SESSION['id_user'];
$layanan = kiosk_layanan();
$pesan = (string)($_SESSION['kiosk_pesan'] ?? '');
unset($_SESSION['kiosk_pesan'], $_SESSION['kiosk_tugas']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kode = is_string($_POST['layanan'] ?? null) ? $_POST['layanan'] : '';
    if ($kode === 'ktp' || !isset($layanan[$kode])) {
        $pesan = 'Pilih layanan dari tombol yang tersedia.';
    } elseif (time() - (int)($_SESSION['kiosk_terakhir_at'] ?? 0) < KIOSK_JEDA_DETIK) {
        $pesan = 'Tunggu beberapa detik sebelum mengambil nomor lagi.';
    } else {
        try {
            $_SESSION['kiosk_tugas'] = kiosk_buat_tugas($koneksi, $kode, $user_id);
            $_SESSION['kiosk_terakhir_at'] = time();
            header('Location: nomor.php');
            exit;
        } catch (Throwable $e) {
            error_log('KIOSK tugas gagal: ' . $e->getMessage());
            $pesan = 'Nomor antrian belum dapat dibuat. Silakan lapor ke petugas Customer Service.';
        }
    }
}

$judul_halaman = 'Pilih Layanan';
$segarkan_detik = 600; // menjaga sesi kiosk tetap aktif (batas diam 30 menit)
require __DIR__ . '/kepala.php';
?>
  <main class="kiosk-isi">
    <h1 class="kiosk-judul">Selamat datang</h1>
    <p class="kiosk-sub">Sentuh layanan yang Anda butuhkan untuk mendapatkan nomor antrian.</p>
    <?php if ($pesan !== ''): ?><div class="kiosk-pesan kiosk-pesan--galat"><?= htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <div class="kiosk-grid">
      <a href="ktp_jenis.php" class="kiosk-tombol kiosk-tombol--utama">
        <span><i class="fas fa-id-card"></i> <?= htmlspecialchars($layanan['ktp'], ENT_QUOTES, 'UTF-8') ?></span>
        <small>Isi formulir permohonan, lalu dapatkan nomor antrian. Bawa berkas asli ke loket.</small>
      </a>
      <?php foreach ($layanan as $kode => $label): if ($kode === 'ktp') continue; ?>
      <form method="POST">
        <?= csrf_input() ?>
        <input type="hidden" name="layanan" value="<?= htmlspecialchars($kode, ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" class="kiosk-tombol"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?><small>Ambil nomor antrian</small></button>
      </form>
      <?php endforeach; ?>
    </div>
  </main>
  <script>
  // Cegah sentuhan ganda mengirim dua permintaan nomor.
  document.querySelectorAll('.kiosk-grid form').forEach(function (f) {
    f.addEventListener('submit', function () { f.querySelector('button').disabled = true; });
  });
  </script>
</body>
</html>
