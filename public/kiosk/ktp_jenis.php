<?php
// Kiosk: pilih jenis Cetak KTP-el, sama dengan pilihan di web (public/user/ktp_pilih_jenis.php).
require_once '../error_handler.php';
require_once '../../app/middleware/kiosk_only.php';
require_once __DIR__ . '/../functions/cetak_ktp.php';
require_once __DIR__ . '/../../app/config/layanan_aktif.php';

// Berkas dibawa fisik ke loket, bukan difoto: teks disesuaikan dari halaman web.
$teks = [
    'milik_sendiri' => ['🪪', 'KTP-el Anda sendiri, atau bersama anggota yang masih satu KK. Bawa KTP-el / Surat Keterangan Hilang KTP-el dari Polsek tiap orang; bila bersama anggota 1 KK, bawa juga KK.'],
    'milik_orang_lain' => ['🤝', 'Anda mewakili orang lain. Bila masih satu KK dengan Anda: bawa KTP-el/Surat Keterangan Hilang tiap pemilik, KK, dan KTP-el Anda. Bila tidak satu KK: tiap pemilik wajib Surat Kuasa F-1.07 bermaterai dan KTP-el/Surat Keterangan Hilang.'],
];

$judul_halaman = 'Jenis Cetak KTP-el';
$segarkan_detik = 180;
require __DIR__ . '/kepala.php';
?>
  <main class="kiosk-isi">
    <h1 class="kiosk-judul"><?= htmlspecialchars(CETAK_KTP_LABEL_LAYANAN, ENT_QUOTES, 'UTF-8') ?> untuk siapa?</h1>
    <p class="kiosk-sub">Pilih yang sesuai agar petugas memeriksa berkas yang tepat.</p>
    <div class="kiosk-grid">
      <?php foreach (siprima_cetak_ktp_jenis_options() as $kode => $label): $aktif = layanan_aktif_is('umum', 'cetak_ktp', $kode); ?>
      <a href="cetak_ktp.php?jenis=<?= urlencode($kode) ?>" class="kiosk-tombol"<?= $aktif ? '' : ' aria-disabled="true"' ?>>
        <span><?= $teks[$kode][0] ?> <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
        <small><?= htmlspecialchars($aktif ? $teks[$kode][1] : 'Sementara tidak tersedia.', ENT_QUOTES, 'UTF-8') ?></small>
      </a>
      <?php endforeach; ?>
    </div>
    <div class="kiosk-aksi"><a href="index.php" class="btn-secondary">Kembali</a></div>
  </main>
</body>
</html>
