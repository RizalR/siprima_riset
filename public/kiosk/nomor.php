<?php
// Layar nomor antrian setelah memilih layanan / mengirim formulir. Hanya tugas terakhir di sesi kiosk ini
// yang dapat dibuka; setelah selesai, kembali ke layar awal yang membersihkan sesi.
require_once '../error_handler.php';
require_once '../../app/middleware/kiosk_only.php';
require_once __DIR__ . '/../functions/cetak_ktp.php';
require_once __DIR__ . '/../functions/kiosk_qsystem.php';

$tugas = kiosk_tugas_sesi($koneksi, $_SESSION, (int)$_SESSION['id_user']);
if ($tugas === null) {
    header('Location: index.php');
    exit;
}
$layanan = kiosk_layanan()[$tugas['layanan']] ?? $tugas['layanan'];

// Ringkasan permohonan KTP: nama pemilik dan NIK tersamar, serta berkas asli yang harus dibawa ke loket.
// Permohonan KTP baru sah setelah nomor terbit; bila nomor gagal, permohonan dihapus server dan warga mengisi ulang.
$pemilik = [];
$berkas = null;
$isi_ulang = null;
if ($tugas['layanan'] === 'ktp' && (int)$tugas['id_permohonan'] > 0) {
    $stmt = $koneksi->prepare('SELECT jenis_permohonan, satu_kk, daftar_pemilik, nama_pemilik, nik_pemilik FROM tb_cetak_ktp WHERE id = ? AND id_user = ? LIMIT 1');
    $idPermohonan = (int)$tugas['id_permohonan'];
    $idUser = (int)$_SESSION['id_user'];
    $stmt->bind_param('ii', $idPermohonan, $idUser);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
        $pemilik = siprima_cetak_ktp_daftar_dari_baris($row);
        $berkas = siprima_cetak_ktp_berkas_fisik((string)$row['jenis_permohonan'], !empty($row['satu_kk']), $pemilik);
    }
    $jenis_isi_ulang = (string)($row['jenis_permohonan'] ?? '');
    $isi_ulang = isset(siprima_cetak_ktp_jenis_options()[$jenis_isi_ulang])
        ? 'cetak_ktp.php?jenis=' . rawurlencode($jenis_isi_ulang) : 'ktp_jenis.php';
}

function esc($string) {
    return htmlspecialchars((string)($string ?? ''), ENT_QUOTES, 'UTF-8');
}

$judul_halaman = 'Nomor Antrian';
$segarkan_detik = 0;
require __DIR__ . '/kepala.php';
?>
  <main class="kiosk-isi">
    <div class="kiosk-nomor">
      <p class="kiosk-nomor__label" id="nomorLabel">Sedang membuat nomor antrian&hellip;</p>
      <div class="kiosk-nomor__angka" id="nomorAngka"><?= $tugas['status'] === 'berhasil' ? esc($tugas['nomor_tiket']) : '&hellip;' ?></div>
      <p class="kiosk-nomor__layanan"><?= esc($layanan) ?></p>
      <div class="kiosk-pesan kiosk-pesan--galat" id="nomorGagal" hidden>
        <?php if ($isi_ulang !== null): ?>
        Nomor antrian gagal dibuat, jadi permohonan <?= esc(CETAK_KTP_LABEL_LAYANAN) ?> Anda <strong>tidak tersimpan</strong>. Silakan isi ulang formulir.
        <?php else: ?>
        Nomor antrian belum dapat dibuat otomatis. Silakan lapor ke petugas Customer Service.
        <?php endif; ?>
      </div>
      <div class="kiosk-pesan kiosk-pesan--galat" id="nomorTidakPasti" hidden>
        Status nomor antrian belum dapat dipastikan. Silakan lapor ke petugas Customer Service<?= $isi_ulang !== null ? ' sebelum mengisi formulir lagi' : '' ?>.
      </div>

      <?php if ($pemilik): ?>
      <div id="ringkasanPermohonan" hidden>
      <p class="kiosk-nomor__info">Permohonan <?= esc(CETAK_KTP_LABEL_LAYANAN) ?> sudah terkirim untuk:</p>
      <?php foreach ($pemilik as $i => $p): ?>
      <p class="kiosk-nomor__info"><strong><?= esc($p['nama']) ?></strong> (NIK <?= esc(kiosk_nik_samar($p['nik'])) ?>)
        <?php if (!empty($berkas['per_pemilik'][$i])): ?><br><small>Bawa: <?= esc(implode(', ', $berkas['per_pemilik'][$i])) ?></small><?php endif; ?></p>
      <?php endforeach; ?>
      <?php if (!empty($berkas['bersama'])): ?><p class="kiosk-nomor__info">Bawa juga: <?= esc(implode(', ', $berkas['bersama'])) ?></p><?php endif; ?>
      <p class="kiosk-nomor__info">Silakan tunggu nomor Anda dipanggil.</p>
      </div>
      <?php else: ?>
      <p class="kiosk-nomor__info">Silakan tunggu nomor Anda dipanggil.</p>
      <?php endif; ?>

      <div class="kiosk-aksi" style="justify-content:center">
        <?php if ($isi_ulang !== null): ?>
        <a href="<?= esc($isi_ulang) ?>" class="btn-primary" id="tombolIsiUlang" hidden style="align-items:center;text-decoration:none">Isi Ulang Formulir</a>
        <?php endif; ?>
        <a href="index.php" class="btn-primary" style="display:inline-flex;align-items:center;text-decoration:none">Selesai (<span id="hitungMundur">30</span>)</a>
      </div>
    </div>
  </main>
  <script>
  (function () {
    const label = document.getElementById('nomorLabel');
    const angka = document.getElementById('nomorAngka');
    const gagal = document.getElementById('nomorGagal');
    const tidakPasti = document.getElementById('nomorTidakPasti');
    const ringkasan = document.getElementById('ringkasanPermohonan');
    const isiUlang = document.getElementById('tombolIsiUlang');
    const hitung = document.getElementById('hitungMundur');
    let sisa = 30;
    let mundur = null;
    const batas = Date.now() + <?= (KIOSK_NOMOR_TUNGGU_DETIK + 5) * 1000 ?>; // jaringan putus pun tetap berakhir

    function mulaiHitungMundur() {
      if (mundur) return;
      mundur = setInterval(function () {
        sisa--;
        hitung.textContent = String(sisa);
        if (sisa <= 0) window.location.href = 'index.php';
      }, 1000);
    }

    // 'gagal' = jawaban server (permohonan KTP sudah dibatalkan, isi ulang); 'tidak_pasti' = server tidak terjangkau.
    function selesai(data) {
      if (data.status === 'berhasil') {
        label.textContent = 'Nomor antrian Anda';
        angka.textContent = data.nomor;
        if (ringkasan) ringkasan.hidden = false;
      } else {
        label.textContent = 'Nomor antrian';
        angka.textContent = '-';
        if (data.status === 'gagal') {
          gagal.hidden = false;
          if (isiUlang) { isiUlang.hidden = false; isiUlang.style.display = 'inline-flex'; }
        } else {
          tidakPasti.hidden = false;
        }
      }
      mulaiHitungMundur();
    }

    function periksa() {
      if (Date.now() > batas) { selesai({ status: 'tidak_pasti' }); return; }
      fetch('nomor_status.php', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data.status === 'menunggu') setTimeout(periksa, 1500);
          else selesai(data);
        })
        .catch(function () { setTimeout(periksa, 3000); });
    }

    <?php if ($tugas['status'] === 'berhasil'): ?>
    selesai({ status: 'berhasil', nomor: <?= json_encode((string)$tugas['nomor_tiket'], JSON_HEX_TAG | JSON_HEX_AMP) ?> });
    <?php else: ?>
    periksa();
    <?php endif; ?>
  })();
  </script>
</body>
</html>
