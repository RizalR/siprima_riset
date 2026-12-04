<?php

declare(strict_types=1);

// Pengambilan KIA. Cara pengambilan dipilih saat mengajukan. Setelah Selesai (PDF tersedia) pemohon COD mengonfirmasi
// pesanan kurir resmi, lalu memantau konfirmasi hadir (kartu dicetak saat hadir) dan tahap pengambilan. Dipakai
// kia_pengambilan.php (LINE) dan petugas_desa_kia_pengambilan.php (ADD). Bukan entry point: guard session/role
// ada di file pemanggil.
if (! isset($koneksi, $ambilUserId, $ambilVariant) || $ambilUserId <= 0) {
    http_response_code(403);
    exit('Akses ditolak.');
}
require_once __DIR__.'/status_history_helper.php';
require_once __DIR__.'/upload_compat.php';
require_once __DIR__.'/../functions/kia.php';
require_once __DIR__.'/../functions/notifikasi.php';
require_once __DIR__.'/../functions/kiosk_qsystem.php';
require_once __DIR__.'/../functions/document_token.php';

$isAdd = $ambilVariant === 'add';
$halamanIni = ($isAdd ? 'petugas_desa_' : '').'kia_pengambilan.php';
$statusUrl = $isAdd ? 'petugas_desa_status_permohonan.php' : 'status_permohonan.php';
$h = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$id = is_string($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;

// Hanya permohonan milik akun yang login (anti-IDOR). $kunci = SELECT ... FOR UPDATE di dalam transaksi.
$ambilBaris = static function (bool $kunci = false) use ($koneksi, $id, $ambilUserId): ?array {
    if ($id <= 0) {
        return null;
    }
    $stmt = $koneksi->prepare('SELECT id, id_user, status, alasan, nama_kecamatan, nama_desa, data_anak, metode_pengambilan, alamat_pengiriman,
            no_hp_penerima, tahap_pengambilan, pengambilan_updated_at, kurir, bukti_kurir, kurir_dikonfirmasi_at, hadir_dikonfirmasi_at, nama_folder, nama_pengambil, hasil_kia
        FROM tb_kia WHERE id = ? AND id_user = ? LIMIT 1'.($kunci ? ' FOR UPDATE' : ''));
    $stmt->bind_param('ii', $id, $ambilUserId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
};

$errors = [];
$old = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF sudah diperiksa global di error_handler.php; diperiksa lagi karena POST ini mengubah data.
    if (! csrf_validate()) {
        http_response_code(403);
        exit('Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.');
    }
    $old = $_POST;
    $errors = siprima_cetak_ktp_validasi_kurir($_POST, $kurir);
    $bukti = $_FILES['bukti_kurir'] ?? null;
    $buktiMime = '';
    $buktiExt = '';
    if (! is_array($bukti) || is_array($bukti['name'] ?? null) || (int) ($bukti['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'Unggah screenshot pesanan kurir.';
    } elseif ((int) $bukti['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Screenshot: '.siprima_upload_error_message((int) $bukti['error']);
    } elseif (($pesan = siprima_validate_uploaded_image($bukti['tmp_name'], (string) $bukti['name'], (int) $bukti['size'], 1024 * 1024, $buktiMime, $buktiExt)) !== '') {
        $errors[] = $pesan;
    }
    // Bahan cetak KIA habis: pesanan kurir ditahan agar kurir tidak datang sia-sia.
    $bahanPost = siprima_kia_bahan_cetak();
    if (! $bahanPost['tersedia']) {
        $errors = [$bahanPost['pesan']];
    }
    $transaksi = false;
    $fileBaru = '';
    if (! $errors) {
        try {
            if (! ensurePermohonanStatusHistoryTable($koneksi) || ! $koneksi->begin_transaction()) {
                throw new RuntimeException('Gagal memulai transaksi.');
            }
            $transaksi = true;
            $kini = $ambilBaris(true);
            if ($kini === null) {
                throw new DomainException('Permohonan tidak ditemukan atau bukan milik Anda.');
            }
            if (! in_array($kini['status'] ?? '', ['diajukan', 'diproses', 'selesai'], true) || (string) ($kini['tahap_pengambilan'] ?? '') !== '' || ($kini['metode_pengambilan'] ?? '') !== 'cod') {
                throw new DomainException('Pesanan kurir hanya untuk permohonan COD yang tidak ditolak dan KIA-nya belum diterima.');
            }
            $folder = (string) ($kini['nama_folder'] ?? '');
            if ($folder === '' || basename($folder) !== $folder) {
                throw new RuntimeException('Folder permohonan tidak valid.');
            }
            $folderRel = 'uploads/kia/'.$folder.'/';
            if (! is_dir(__DIR__.'/'.$folderRel) && ! mkdir(__DIR__.'/'.$folderRel, 0755, true)) {
                throw new RuntimeException('Gagal membuat folder permohonan.');
            }
            $fileBaru = $folderRel.'bukti_kurir_'.time().'_'.bin2hex(random_bytes(6)).'.'.$buktiExt;
            if (! move_uploaded_file($bukti['tmp_name'], __DIR__.'/'.$fileBaru)) {
                $fileBaru = '';
                throw new RuntimeException('Gagal menyimpan screenshot.');
            }
            // updated_at dipertahankan; pesanan kurir baru bisa berarti kurir lain, sehingga konfirmasi kurir hadir sebelumnya batal.
            $stmt = $koneksi->prepare("UPDATE tb_kia SET kurir = ?, bukti_kurir = ?, kurir_dikonfirmasi_at = NOW(), hadir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_oleh = NULL, updated_at = updated_at
                WHERE id = ? AND id_user = ? AND status IN ('diajukan', 'diproses', 'selesai') AND tahap_pengambilan IS NULL AND metode_pengambilan = 'cod'");
            $stmt->bind_param('ssii', $kurir, $fileBaru, $id, $ambilUserId);
            $stmt->execute();
            $diubah = $stmt->affected_rows;
            $stmt->close();
            if ($diubah !== 1) {
                throw new RuntimeException('Konfirmasi kurir tidak tersimpan.');
            }
            if (! logPermohonanStatusHistory($koneksi, KIA_TABEL, $id, (string) $kini['status'],
                'Pemohon mengonfirmasi pesanan kurir '.siprima_cetak_ktp_kurir_label($kurir),
                $ambilUserId, (string) ($_SESSION['role'] ?? ''), 'kurir_konfirmasi', ['kurir' => $kurir])) {
                throw new RuntimeException('Gagal mencatat riwayat konfirmasi kurir.');
            }
            if (! $koneksi->commit()) {
                throw new RuntimeException('Gagal menyimpan transaksi.');
            }
            $transaksi = false;
            if (! empty($kini['bukti_kurir']) && is_file(__DIR__.'/'.$kini['bukti_kurir'])) {
                @unlink(__DIR__.'/'.$kini['bukti_kurir']);
            }
            try {
                buatNotifikasiOperatorPermohonan($koneksi, KIA_TABEL, $id, 'Pesanan Kurir COD KIA',
                    'Pemohon sudah memesan kurir '.siprima_cetak_ktp_kurir_label($kurir).'. Periksa buktinya, lalu konfirmasi kehadiran kurir saat tiba di kantor dan cetak kartunya.', 'info');
            } catch (Throwable $e) {
                error_log('Notifikasi kurir KIA gagal: '.$e->getMessage());
            }
            $_SESSION['ambil_kia_flash'] = 'Pesanan kurir '.siprima_cetak_ktp_kurir_label($kurir).' tercatat. Kartu KIA dicetak dan diserahkan setelah kurir lapor ke petugas front office di kantor.';
            header('Location: '.$halamanIni.'?id='.$id);
            exit;
        } catch (Throwable $e) {
            if ($transaksi) {
                $koneksi->rollback();
            }
            if ($fileBaru !== '') {
                @unlink(__DIR__.'/'.$fileBaru);
            }
            if (! $e instanceof DomainException) {
                error_log('Konfirmasi kurir KIA: '.$e->getMessage());
            }
            $errors[] = $e instanceof DomainException ? $e->getMessage() : 'Konfirmasi kurir belum dapat disimpan. Silakan coba lagi.';
        }
    }
}

$flash = $_SESSION['ambil_kia_flash'] ?? null;
unset($_SESSION['ambil_kia_flash']);
$row = $ambilBaris();
if ($row === null) {
    http_response_code(404);
}
$metode = (string) ($row['metode_pengambilan'] ?? '');
$tahap = (string) ($row['tahap_pengambilan'] ?? '');
// Fase hadir/kurir untuk kartu fisik: sejak diajukan (tidak menunggu PDF) sampai kartu diserahkan; penyerahan tetap setelah Selesai.
$aktif = $row !== null && in_array($row['status'], ['diajukan', 'diproses', 'selesai'], true) && $tahap === '';
// Bahan cetak habis: kartu fisik ditahan sampai tersedia (PDF tetap bisa diunduh).
$bahan = siprima_kia_bahan_cetak();
$tahanKartu = $aktif && ! $bahan['tersedia'] && empty($row['hadir_dikonfirmasi_at']);
$nomorAntrian = $row !== null && $aktif ? kiosk_nomor_terbit(kiosk_nomor_permohonan($koneksi, 'kia', [(int) $row['id']]), ['jenis' => 'kia'] + $row) : '';
$old = array_filter($old, 'is_string');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Pengambilan KIA<?= $isAdd ? ' (Petugas Desa)' : '' ?> - ST PRIMA</title>
  <link rel="icon" type="image/png" href="../assets/prima1.png">
<?php if ($isAdd): ?>
  <link rel="stylesheet" href="css/petugas_desa_kk.css">
  <link rel="stylesheet" href="css/petugas_desa_shell.css?v=20260825-1">
<?php else: ?>
  <link rel="stylesheet" href="css/kk.css">
  <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
  <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
<?php endif; ?>
  <link rel="stylesheet" href="css/konsultasi_data.css?v=20261022-1">
  <link rel="stylesheet" href="../assets/css/form-kit.css?v=20261017-2">
  <style>
    /* Tahapan pengambilan: satu kolom di HP, teks + ikon (tidak hanya warna). */
    .ambil-tahap { list-style: none; margin: 0 0 12px; padding: 0; display: grid; gap: 8px; }
    .ambil-tahap li { display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 8px 12px; border: 1px solid #e2e8f0; border-radius: 10px; color: #64748b; }
    .ambil-tahap li.selesai { border-color: #86efac; background: #f0fdf4; color: #14532d; font-weight: 600; }
    .ambil-catatan { padding: 10px 12px; border-radius: 10px; background: #fef9c3; color: #713f12; font-size: 15px; line-height: 1.5; margin: 0 0 12px; }
    .ambil-nomor { padding: 12px; border-radius: 10px; background: #e0f2fe; color: #0c4a6e; font-size: 18px; margin: 0 0 12px; }
    .ambil-wrap .btn-primary { min-height: 44px; font-size: 16px; }
    .ambil-wrap .input { font-size: 16px; }
  </style>
</head>
<body class="<?= $isAdd ? 'petugas-desa-ui tema-form tema-add' : 'tema-form tema-line' ?>">
<div class="layout">
  <?php include __DIR__.($isAdd ? '/petugas_desa_sidebar.php' : '/user_sidebar.php'); ?>
  <div class="menu-toggle">☰</div>
  <main class="main">
    <header class="header <?= $isAdd ? 'petugas-desa-header' : 'user-general-header' ?>">
      <?php
      if ($isAdd) {
          require_once __DIR__.'/petugas_desa_header_brand.php';
          render_petugas_desa_header_brand('Pengambilan KIA', 'Petugas Desa');
      } else {
          require_once __DIR__.'/user_header_brand.php';
          render_user_header_brand('Pengambilan KIA');
      }
      ?>
      <div class="user-info">
        Hai, <?= $h($_SESSION['nama'] ?? '') ?>
        <?php include __DIR__.'/notification_widget.php'; ?>
        <button class="logout" id="logoutBtn2">Logout</button>
      </div>
    </header>

    <section class="kd-wrap ambil-wrap">
      <a href="<?= $h($statusUrl) ?>" class="kd-back">← Kembali ke Status Permohonan</a>
      <?php if ($flash): ?><div class="kd-alert success" role="status"><?= $h($flash) ?></div><?php endif; ?>
      <?php if ($errors): ?>
        <div class="kd-alert error" role="alert"><?= implode('<br>', array_map($h, $errors)) ?></div>
      <?php endif; ?>

      <?php if ($row === null): ?>
        <div class="kd-card"><p class="kd-empty">Permohonan KIA tidak ditemukan atau bukan milik Anda.</p></div>
      <?php else: ?>
        <div class="kd-head">
          <h1>Pengambilan KIA</h1>
          <span class="kd-status <?= $row['status'] === 'selesai' ? 'selesai' : '' ?>"><?= $h(siprima_kia_status_label($row['status'], $row['tahap_pengambilan'])) ?></span>
        </div>

        <div class="kd-card">
          <h2>Ringkasan Permohonan</h2>
          <dl class="kd-dl">
            <dt>Anak</dt><dd><?= $h(siprima_kia_nama_anak($row)) ?></dd>
            <dt>Kecamatan / Desa</dt><dd><?= $h($row['nama_kecamatan']) ?> / <?= $h($row['nama_desa']) ?></dd>
            <dt>Cara pengambilan</dt><dd><?= $h(siprima_cetak_ktp_metode_label($metode)) ?></dd>
            <?php if (! empty($row['alasan'])): ?>
              <dt>Catatan operator</dt><dd class="kd-prewrap"><?= $h($row['alasan']) ?></dd>
            <?php endif; ?>
          </dl>
        </div>

        <div class="kd-card">
          <h2>Cara Pengambilan</h2>
          <?php if ($row['status'] === 'ditolak'): ?>
            <p class="kd-empty">Permohonan ditolak. Perbaiki permohonan dari menu Status Permohonan.</p>
          <?php elseif ($row['status'] !== 'selesai' && ! ($aktif && in_array($metode, ['ambil_kantor', 'cod'], true))): ?>
            <p class="helper">KIA sedang dikerjakan petugas. Setelah status Selesai, PDF KIA setiap anak dapat diunduh di halaman ini.</p>
          <?php elseif ($aktif && $metode === 'ambil_kantor'): ?>
            <ol class="ambil-tahap">
              <li class="selesai">✔ Dipilih: <?= $h(siprima_cetak_ktp_metode_label($metode)) ?></li>
              <li class="<?= ! empty($row['hadir_dikonfirmasi_at']) ? 'selesai' : '' ?>"><?= ! empty($row['hadir_dikonfirmasi_at']) ? '✔' : '○' ?> Hadir di kantor dikonfirmasi petugas</li>
            </ol>
            <?php if ($nomorAntrian !== ''): ?>
              <p class="ambil-nomor"><strong>Nomor antrian loket KIA: <?= $h($nomorAntrian) ?></strong> &ndash; tunggu nomor dipanggil di loket.</p>
            <?php endif; ?>
            <?php if ($tahanKartu): ?>
              <?= siprima_kia_peringatan_bahan($bahan, 'kd-alert') ?>
            <?php elseif (empty($row['hadir_dikonfirmasi_at'])): ?>
              <p class="ambil-catatan"><strong>Datang ke kantor Disdukcapil</strong><?= $row['status'] !== 'selesai' ? ' kapan saja, tidak perlu menunggu PDF selesai' : '' ?>, lalu lapor ke petugas front office dengan menyebut nama anak. Setelah petugas mengonfirmasi kehadiran<?= $isAdd ? ' orang tua/wali' : ' Anda' ?>, nomor antrian loket KIA terbit dan kartu KIA dicetak.</p>
            <?php else: ?>
              <p class="helper">Kehadiran sudah dikonfirmasi. Tunggu nomor antrian dipanggil; kartu KIA <?= $row['status'] === 'selesai' ? 'segera dicetak' : 'dicetak dan diserahkan setelah data KIA selesai diproses' ?>.</p>
            <?php endif; ?>
          <?php elseif ($aktif && $metode === 'cod'): ?>
            <dl class="kd-dl">
              <dt>Alamat pengiriman</dt><dd class="kd-prewrap"><?= $h($row['alamat_pengiriman']) ?></dd>
              <dt>No HP penerima</dt><dd><?= $h($row['no_hp_penerima']) ?></dd>
              <?php if (! empty($row['kurir_dikonfirmasi_at'])): ?>
                <dt>Kurir</dt><dd><?= $h(siprima_cetak_ktp_kurir_label($row['kurir'])) ?> (dikonfirmasi <?= $h(date('d-m-Y H:i', strtotime((string) $row['kurir_dikonfirmasi_at']))) ?> WITA)</dd>
                <dt>Kurir di kantor</dt><dd><?= ! empty($row['hadir_dikonfirmasi_at']) ? 'Sudah dikonfirmasi petugas, kartu KIA '.($row['status'] === 'selesai' ? 'segera dicetak' : 'dicetak setelah data KIA selesai diproses') : 'Menunggu kurir lapor ke petugas front office' ?></dd>
              <?php endif; ?>
            </dl>
            <?php if ($tahanKartu): ?>
              <?= siprima_kia_peringatan_bahan($bahan, 'kd-alert') ?>
            <?php else: ?>
            <h3 class="f-section-title"><?= empty($row['kurir_dikonfirmasi_at']) ? 'Konfirmasi Pesanan Kurir' : 'Ganti Konfirmasi Kurir' ?></h3>
            <p class="ambil-catatan">Kartu KIA dicetak dan diserahkan setelah Anda <strong>memesan kurir resmi</strong> (Gojek, Grab, Maxim, atau InDrive) untuk mengambil KIA di kantor Disdukcapil, mengunggah screenshot pesanannya di sini, dan kurir lapor ke petugas front office. Kurir pribadi tidak dilayani. Ongkos dibayar langsung kepada kurir.</p>
            <form method="POST" action="<?= $h($halamanIni.'?id='.(int) $row['id']) ?>" enctype="multipart/form-data" class="form-ramah-hp">
              <?= csrf_input() ?>
              <fieldset style="border:0;margin:0;padding:0">
                <legend class="field-label">Kurir resmi yang dipesan <span style="color:red">*</span></legend>
                <div class="pilihan-radio">
                  <?php foreach (siprima_cetak_ktp_kurir_options() as $kode => $label): ?>
                    <label><input type="radio" name="kurir" value="<?= $h($kode) ?>" required<?= (string) ($old['kurir'] ?? $row['kurir']) === $kode ? ' checked' : '' ?>> <?= $h($label) ?></label>
                  <?php endforeach; ?>
                </div>
              </fieldset>
              <div>
                <label class="field-label" for="buktiKurir">Screenshot pesanan kurir <span style="color:red">*</span></label>
                <input type="file" id="buktiKurir" name="bukti_kurir" accept="image/jpeg,image/png,.jpg,.jpeg,.png" class="input" required>
                <p class="helper">JPG/PNG, dikompres otomatis. Pastikan nama kurir dan tujuan pengambilan terlihat.</p>
              </div>
              <label style="display:flex;gap:8px;align-items:flex-start;min-height:44px"><input type="checkbox" name="konfirmasi_kurir" value="1" required> <span>Saya sudah memesan kurir resmi untuk mengambil KIA di kantor Disdukcapil.</span></label>
              <button type="submit" class="btn-primary">Kirim Konfirmasi Kurir</button>
            </form>
            <?php endif; ?>
          <?php else: ?>
            <ol class="ambil-tahap">
              <li class="selesai">✔ Dipilih: <?= $h(siprima_cetak_ktp_metode_label($metode)) ?></li>
              <?php
              $urutan = siprima_cetak_ktp_tahap_urutan($metode);
              $posisi = array_search($tahap, $urutan, true);
              foreach ($urutan as $i => $langkah):
                  $sudah = $posisi !== false && $i <= $posisi;
              ?>
                <li class="<?= $sudah ? 'selesai' : '' ?>"><?= $sudah ? '✔' : '○' ?> <?= $h(siprima_cetak_ktp_tahap_label($langkah)) ?></li>
              <?php endforeach; ?>
            </ol>
            <?php if (siprima_cetak_ktp_tahap_final($tahap) && (string) $row['nama_pengambil'] !== ''): ?>
              <dl class="kd-dl">
                <dt><?= $h(siprima_cetak_ktp_label_pengambil($metode)) ?></dt><dd><?= $h($row['nama_pengambil']) ?></dd>
              </dl>
            <?php elseif ($metode === 'ambil_kantor'): ?>
              <p class="helper">KIA siap diambil di loket kantor Disdukcapil. Petugas mencatat nama pengambil saat kartu diserahkan.</p>
            <?php else: ?>
              <p class="helper">KIA siap diserahkan kepada kurir Anda di kantor. Ongkos dibayar langsung kepada kurir.</p>
            <?php endif; ?>
          <?php endif; ?>
          <?php if ($aktif && $row['status'] !== 'selesai' && in_array($metode, ['ambil_kantor', 'cod'], true)): ?>
            <p class="helper">PDF KIA menyusul di halaman ini setelah status Selesai. Kartu fisik diserahkan setelah PDF lengkap.</p>
          <?php endif; ?>
        </div>
        <?php $unduhPdf = siprima_kia_hasil_unduh($row, __DIR__); ?>
        <?php if ($unduhPdf): ?>
          <div class="kd-card">
            <h2>PDF KIA</h2>
            <p class="helper">PDF KIA setiap anak dapat diunduh di sini.</p>
            <ul class="ambil-tahap">
              <?php foreach ($unduhPdf as $pdf): ?>
                <li class="selesai"><a href="<?= $h($pdf['url'].'&download=1') ?>" style="color:inherit;text-decoration:underline;display:flex;align-items:center;min-height:44px;width:100%">Unduh PDF KIA <?= $h($pdf['nama']) ?></a></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </section>
  </main>
</div>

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
document.addEventListener('DOMContentLoaded', function () {
  const menuToggle = document.querySelector('.menu-toggle');
  const sidebar = document.querySelector('.sidebar');
  if (menuToggle && sidebar) menuToggle.addEventListener('click', function () { sidebar.classList.toggle('open'); });
  const logoutModal = document.getElementById('logoutModal');
  const hideLogout = function () { logoutModal.classList.remove('show'); document.body.style.overflow = ''; };
  document.getElementById('logoutBtn2').addEventListener('click', function () { logoutModal.classList.add('show'); document.body.style.overflow = 'hidden'; });
  document.getElementById('confirmLogout').addEventListener('click', function () { window.location.href = '../logout.php'; });
  document.getElementById('cancelLogout').addEventListener('click', hideLogout);
  logoutModal.addEventListener('click', function (event) { if (event.target === logoutModal) hideLogout(); });
});
</script>
<script src="../assets/js/stable-upload.js?v=20261025-1"></script>
<?php include __DIR__.($isAdd ? '/petugas_desa_mobile_bottom_nav.php' : '/mobile_bottom_nav.php'); ?>
</body>
</html>
