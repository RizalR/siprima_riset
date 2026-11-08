<?php

declare(strict_types=1);

// Pengambilan KTP-el. Cara pengambilan dipilih saat mengajukan; di sini pemohon COD mengonfirmasi pesanan
// kurir resmi (syarat lanjut cetak), lalu memantau tahap pengambilan. Pengajuan lama tanpa pilihan masih
// memilih Ambil di Kantor / COD setelah permohonan Selesai. Dipakai
// cetak_ktp_pengambilan.php (LINE) dan petugas_desa_cetak_ktp_pengambilan.php (ADD).
// Bukan entry point: guard session/role ada di file pemanggil.
if (! isset($koneksi, $ambilUserId, $ambilVariant) || $ambilUserId <= 0) {
    http_response_code(403);
    exit('Akses ditolak.');
}
require_once __DIR__.'/status_history_helper.php';
require_once __DIR__.'/upload_compat.php';
require_once __DIR__.'/../functions/cetak_ktp.php';
require_once __DIR__.'/../functions/notifikasi.php';

$isAdd = $ambilVariant === 'add';
$halamanIni = ($isAdd ? 'petugas_desa_' : '').'cetak_ktp_pengambilan.php';
$statusUrl = $isAdd ? 'petugas_desa_status_permohonan.php' : 'status_permohonan.php';
$h = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$id = is_string($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
if (! siprima_cetak_ktp_pengambilan_aktif($koneksi) || ! siprima_cetak_ktp_syarat_aktif($koneksi)) {
    http_response_code(503);
    exit('Fitur pengambilan KTP-el belum aktif. Silakan hubungi admin.');
}

// Hanya permohonan milik akun yang login (anti-IDOR). $kunci = SELECT ... FOR UPDATE di dalam transaksi.
$ambilBaris = static function (bool $kunci = false) use ($koneksi, $id, $ambilUserId): ?array {
    if ($id <= 0) {
        return null;
    }
    $kolomNama = siprima_cetak_ktp_bukti_pengambilan_aktif($koneksi) ? 'nama_pengambil' : 'NULL AS nama_pengambil';
    $stmt = $koneksi->prepare('SELECT id, id_user, status, alasan, nama_kecamatan, nama_desa, jenis_permohonan, satu_kk,
            nama_pemilik, nik_pemilik, daftar_pemilik, metode_pengambilan, alamat_pengiriman, no_hp_penerima,
            tahap_pengambilan, pengambilan_updated_at, kurir, bukti_kurir, bukti_ktp_lama, kurir_dikonfirmasi_at, hadir_dikonfirmasi_at, nama_folder, '.$kolomNama.'
        FROM tb_cetak_ktp WHERE id = ? AND id_user = ? LIMIT 1'.($kunci ? ' FOR UPDATE' : ''));
    $stmt->bind_param('ii', $id, $ambilUserId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
};

$errors = [];
$old = [];
$pesanKurirCod = 'Silakan pesan kurir atau ojek online sendiri untuk pengambilan KTP-el di kantor. Ongkos dibayar langsung kepada kurir.';
// COD: konfirmasi pesanan kurir resmi + screenshot + foto KTP-el lama digunting sebelum Selesai. Syarat ini yang membuka pencetakan KTP-el.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'kurir') {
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
    // Foto KTP-el lama: satu foto untuk satu permohonan; saat ganti konfirmasi kurir, foto tersimpan tetap dipakai.
    $ktpLama = $_FILES['bukti_ktp_lama'] ?? null;
    $ktpLamaMime = '';
    $ktpLamaExt = '';
    $adaKtpLama = is_array($ktpLama) && (int) ($ktpLama['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if (! $adaKtpLama) {
        $awal = $ambilBaris();
        if ($awal !== null && empty($awal['bukti_ktp_lama']) && siprima_cetak_ktp_wajib_bukti_ktp_lama($awal)) {
            $errors[] = 'Unggah foto KTP-el lama yang sudah digunting.';
        }
    } elseif (is_array($ktpLama['name'] ?? null)) {
        $errors[] = 'Foto KTP-el lama: pilih satu file.';
    } elseif ((int) $ktpLama['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Foto KTP-el lama: '.siprima_upload_error_message((int) $ktpLama['error']);
    } elseif (($pesan = siprima_validate_uploaded_image($ktpLama['tmp_name'], (string) $ktpLama['name'], (int) $ktpLama['size'], 1024 * 1024, $ktpLamaMime, $ktpLamaExt)) !== '') {
        $errors[] = $pesan;
    }
    $transaksi = false;
    $fileBaru = '';
    $ktpLamaBaru = '';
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
            if (! in_array($kini['status'] ?? '', ['diajukan', 'diproses'], true) || ($kini['metode_pengambilan'] ?? '') !== 'cod') {
                throw new DomainException('Konfirmasi kurir hanya untuk permohonan COD yang masih Diajukan atau Diproses.');
            }
            $folder = (string) ($kini['nama_folder'] ?? '');
            if ($folder === '' || basename($folder) !== $folder) {
                throw new RuntimeException('Folder permohonan tidak valid.');
            }
            $folderRel = 'uploads/ktp_el/'.$folder.'/';
            if (! is_dir(__DIR__.'/'.$folderRel) && ! mkdir(__DIR__.'/'.$folderRel, 0755, true)) {
                throw new RuntimeException('Gagal membuat folder permohonan.');
            }
            $fileBaru = $folderRel.'bukti_kurir_'.time().'_'.bin2hex(random_bytes(6)).'.'.$buktiExt;
            if (! move_uploaded_file($bukti['tmp_name'], __DIR__.'/'.$fileBaru)) {
                $fileBaru = '';
                throw new RuntimeException('Gagal menyimpan screenshot.');
            }
            if ($adaKtpLama && siprima_cetak_ktp_wajib_bukti_ktp_lama($kini)) {
                $ktpLamaBaru = $folderRel.'bukti_ktp_lama_'.time().'_'.bin2hex(random_bytes(6)).'.'.$ktpLamaExt;
                if (! move_uploaded_file($ktpLama['tmp_name'], __DIR__.'/'.$ktpLamaBaru)) {
                    $ktpLamaBaru = '';
                    throw new RuntimeException('Gagal menyimpan foto KTP-el lama.');
                }
            }
            $ktpLamaSimpan = $ktpLamaBaru !== '' ? $ktpLamaBaru : ($kini['bukti_ktp_lama'] ?? null);
            // updated_at dipertahankan: tanggal aktivitas permohonan (riwayat operator, laporan) tidak ikut bergeser.
            // Pesanan kurir baru bisa berarti kurir lain: konfirmasi kurir hadir sebelumnya tidak berlaku lagi.
            $stmt = $koneksi->prepare("UPDATE tb_cetak_ktp SET kurir = ?, bukti_kurir = ?, bukti_ktp_lama = ?, kurir_dikonfirmasi_at = NOW(), hadir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_oleh = NULL, updated_at = updated_at
                WHERE id = ? AND id_user = ? AND status IN ('diajukan', 'diproses') AND metode_pengambilan = 'cod'");
            $stmt->bind_param('sssii', $kurir, $fileBaru, $ktpLamaSimpan, $id, $ambilUserId);
            $stmt->execute();
            $diubah = $stmt->affected_rows;
            $stmt->close();
            if ($diubah !== 1) {
                throw new RuntimeException('Konfirmasi kurir tidak tersimpan.');
            }
            if (! logPermohonanStatusHistory($koneksi, 'tb_cetak_ktp', $id, (string) $kini['status'],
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
            if ($ktpLamaBaru !== '' && ! empty($kini['bukti_ktp_lama']) && is_file(__DIR__.'/'.$kini['bukti_ktp_lama'])) {
                @unlink(__DIR__.'/'.$kini['bukti_ktp_lama']);
            }
            try {
                buatNotifikasiOperatorPermohonan($koneksi, 'tb_cetak_ktp', $id, 'Pesanan Kurir COD KTP-el',
                    'Pemohon sudah memesan kurir '.siprima_cetak_ktp_kurir_label($kurir).'. Periksa buktinya, lalu konfirmasi kehadiran kurir saat tiba di kantor.', 'info');
            } catch (Throwable $e) {
                error_log('Notifikasi kurir KTP-el gagal: '.$e->getMessage());
            }
            $_SESSION['ambil_ktp_flash'] = 'Pesanan kurir '.siprima_cetak_ktp_kurir_label($kurir).' tercatat. KTP-el dicetak setelah kurir lapor ke petugas front office di kantor.';
            header('Location: '.$halamanIni.'?id='.$id);
            exit;
        } catch (Throwable $e) {
            if ($transaksi) {
                $koneksi->rollback();
            }
            if ($fileBaru !== '') {
                @unlink(__DIR__.'/'.$fileBaru);
            }
            if ($ktpLamaBaru !== '') {
                @unlink(__DIR__.'/'.$ktpLamaBaru);
            }
            if (! $e instanceof DomainException) {
                error_log('Konfirmasi kurir KTP-el: '.$e->getMessage());
            }
            $errors[] = $e instanceof DomainException ? $e->getMessage() : 'Konfirmasi kurir belum dapat disimpan. Silakan coba lagi.';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF sudah diperiksa global di error_handler.php; diperiksa lagi karena POST ini mengubah data.
    if (! csrf_validate()) {
        http_response_code(403);
        exit('Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.');
    }
    $old = $_POST;
    $errors = siprima_cetak_ktp_validasi_pilihan($_POST, $pilihan);
    $transaksi = false;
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
            if ($pilihan['metode'] === 'cod' && siprima_cetak_ktp_wajib_datang_kantor($kini)) {
                throw new DomainException('Penggantian foto dilakukan di kantor, sehingga KTP-el harus diambil di kantor. Pilih Ambil di Kantor.');
            }
            if (($kini['status'] ?? '') !== 'selesai') {
                throw new DomainException('Cara pengambilan baru dapat dipilih setelah KTP-el selesai dicetak.');
            }
            if (! siprima_cetak_ktp_boleh_ganti_pilihan($kini)) {
                throw new DomainException('Pilihan tidak dapat diubah lagi karena operator sudah memproses pengambilan KTP-el.');
            }
            $berubah = [$kini['metode_pengambilan'], $kini['alamat_pengiriman'], $kini['no_hp_penerima']] !== [$pilihan['metode'], $pilihan['alamat'], $pilihan['no_hp']];
            if ($berubah) {
                // updated_at dipertahankan: tanggal aktivitas permohonan (riwayat operator, laporan) tidak ikut bergeser.
                $stmt = $koneksi->prepare("UPDATE tb_cetak_ktp SET metode_pengambilan = ?, alamat_pengiriman = ?, no_hp_penerima = ?, pengambilan_updated_at = NOW(), updated_at = updated_at
                    WHERE id = ? AND id_user = ? AND status = 'selesai' AND tahap_pengambilan IS NULL");
                $stmt->bind_param('sssii', $pilihan['metode'], $pilihan['alamat'], $pilihan['no_hp'], $id, $ambilUserId);
                $stmt->execute();
                $diubah = $stmt->affected_rows;
                $stmt->close();
                if ($diubah !== 1) {
                    throw new RuntimeException('Pilihan pengambilan tidak tersimpan.');
                }
                // Riwayat tanpa alamat/no HP (data pribadi hanya di kolom permohonan).
                if (! logPermohonanStatusHistory($koneksi, 'tb_cetak_ktp', $id, 'selesai',
                    'Cara pengambilan dipilih: '.siprima_cetak_ktp_metode_label($pilihan['metode']),
                    $ambilUserId, (string) ($_SESSION['role'] ?? ''), 'pengambilan_pilih',
                    ['metode' => $pilihan['metode'], 'metode_sebelumnya' => $kini['metode_pengambilan']])) {
                    throw new RuntimeException('Gagal mencatat riwayat pengambilan.');
                }
            }
            if (! $koneksi->commit()) {
                throw new RuntimeException('Gagal menyimpan transaksi.');
            }
            $transaksi = false;
            // Operator hanya diberi tahu saat pilihan pertama atau metode berganti (bukan tiap ubah alamat).
            if ($berubah && $kini['metode_pengambilan'] !== $pilihan['metode']) {
                try {
                    buatNotifikasiOperatorPermohonan($koneksi, 'tb_cetak_ktp', $id, 'Pilihan Pengambilan KTP-el',
                        'Pemohon memilih '.siprima_cetak_ktp_metode_label($pilihan['metode']).'.', 'info');
                } catch (Throwable $e) {
                    error_log('Notifikasi pengambilan KTP-el gagal: '.$e->getMessage());
                }
            }
            // COD: pemohon sendiri yang memesan kurir/ojek online; diberi tahu lewat notifikasi dan pesan di halaman ini.
            if ($berubah && $pilihan['metode'] === 'cod' && $kini['metode_pengambilan'] !== 'cod') {
                try {
                    buatNotifikasi($koneksi, $ambilUserId, 'Pesan Kurir/Ojek Online untuk Pengambilan KTP-el', $pesanKurirCod, 'warning',
                        $halamanIni.'?id='.$id, 'tb_cetak_ktp', $id);
                } catch (Throwable $e) {
                    error_log('Notifikasi COD KTP-el gagal: '.$e->getMessage());
                }
            }
            $_SESSION['ambil_ktp_flash'] = $berubah
                ? 'Pilihan disimpan: '.siprima_cetak_ktp_metode_label($pilihan['metode']).'. '.($pilihan['metode'] === 'cod' ? $pesanKurirCod.' ' : '').'Anda masih dapat menggantinya selama operator belum memproses pengambilan.'
                : 'Pilihan Anda tidak berubah.';
            header('Location: '.$halamanIni.'?id='.$id);
            exit;
        } catch (Throwable $e) {
            if ($transaksi) {
                $koneksi->rollback();
            }
            if (! $e instanceof DomainException) {
                error_log('Pengambilan KTP-el: '.$e->getMessage());
            }
            $errors[] = $e instanceof DomainException ? $e->getMessage() : 'Pilihan belum dapat disimpan. Silakan coba lagi.';
        }
    }
}

$flash = $_SESSION['ambil_ktp_flash'] ?? null;
unset($_SESSION['ambil_ktp_flash']);
$row = $ambilBaris();
if ($row === null) {
    http_response_code(404);
}
$bolehGanti = $row !== null && siprima_cetak_ktp_boleh_ganti_pilihan($row);
$metode = (string) ($row['metode_pengambilan'] ?? '');
$tahap = (string) ($row['tahap_pengambilan'] ?? '');
$wajibKtpLama = $row !== null && siprima_cetak_ktp_wajib_bukti_ktp_lama($row);
$kurangKtpLama = $wajibKtpLama && empty($row['bukti_ktp_lama']);

// Isian awal COD: isian terakhir yang gagal divalidasi, lalu pilihan tersimpan, lalu data akun.
$old = array_filter($old, 'is_string');
$isian = ['metode' => (string) ($old['metode_pengambilan'] ?? $metode), 'alamat' => '', 'no_hp' => ''];
if ($bolehGanti) {
    $akun = [];
    if ($row['alamat_pengiriman'] === null) {
        $stmt = $koneksi->prepare('SELECT alamat, no_hp FROM tb_users WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $ambilUserId);
        $stmt->execute();
        $akun = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
    }
    $isian['alamat'] = (string) ($old['alamat_pengiriman'] ?? $row['alamat_pengiriman'] ?? $akun['alamat'] ?? '');
    $isian['no_hp'] = (string) ($old['no_hp_penerima'] ?? $row['no_hp_penerima'] ?? $akun['no_hp'] ?? '');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Pengambilan KTP-el<?= $isAdd ? ' (Petugas Desa)' : '' ?> - ST PRIMA</title>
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
          render_petugas_desa_header_brand('Pengambilan KTP-el', 'Petugas Desa');
      } else {
          require_once __DIR__.'/user_header_brand.php';
          render_user_header_brand('Pengambilan KTP-el');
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
        <div class="kd-card"><p class="kd-empty">Permohonan Cetak KTP-el tidak ditemukan atau bukan milik Anda.</p></div>
      <?php else: ?>
        <div class="kd-head">
          <h1>Pengambilan KTP-el</h1>
          <span class="kd-status <?= $row['status'] === 'selesai' ? 'selesai' : '' ?>"><?= $h(siprima_cetak_ktp_status_label($row['status'], $row['tahap_pengambilan'])) ?></span>
        </div>

        <div class="kd-card">
          <h2>Ringkasan Permohonan</h2>
          <dl class="kd-dl">
            <dt>Jenis</dt><dd><?= $h(siprima_cetak_ktp_jenis_label($row['jenis_permohonan'], ! empty($row['satu_kk']))) ?></dd>
            <dt>Pemilik KTP-el</dt><dd class="kd-prewrap"><?= $h(siprima_cetak_ktp_pemilik_teks($row)) ?></dd>
            <dt>Kecamatan / Desa</dt><dd><?= $h($row['nama_kecamatan']) ?> / <?= $h($row['nama_desa']) ?></dd>
            <?php if (! empty($row['alasan'])): ?>
              <dt>Catatan operator</dt><dd class="kd-prewrap"><?= $h($row['alasan']) ?></dd>
            <?php endif; ?>
          </dl>
        </div>

        <div class="kd-card">
          <h2>Cara Pengambilan</h2>
          <?php if ($row['status'] !== 'selesai' && $metode === 'ambil_kantor'): ?>
            <ol class="ambil-tahap">
              <li class="selesai">✔ Dipilih: <?= $h(siprima_cetak_ktp_metode_label($metode)) ?></li>
              <li class="<?= ! empty($row['hadir_dikonfirmasi_at']) ? 'selesai' : '' ?>"><?= ! empty($row['hadir_dikonfirmasi_at']) ? '✔' : '○' ?> Hadir di kantor dikonfirmasi petugas</li>
            </ol>
            <?php if (in_array($row['status'], ['diajukan', 'diproses'], true) && empty($row['hadir_dikonfirmasi_at'])): ?>
              <p class="ambil-catatan"><strong>Datang ke kantor Disdukcapil</strong>, lalu lapor ke petugas front office dengan menyebut nama dan NIK pemilik KTP-el. Setelah petugas mengonfirmasi kehadiran Anda, KTP-el baru dicetak.</p>
            <?php elseif ($row['status'] !== 'ditolak'): ?>
              <p class="helper">Kehadiran Anda sudah dikonfirmasi. Tunggu di kantor, KTP-el segera dicetak.</p>
            <?php endif; ?>
          <?php elseif ($row['status'] !== 'selesai' && $metode === 'cod'): ?>
            <dl class="kd-dl">
              <dt>Dipilih</dt><dd><?= $h(siprima_cetak_ktp_metode_label($metode)) ?></dd>
              <dt>Alamat pengiriman</dt><dd class="kd-prewrap"><?= $h($row['alamat_pengiriman']) ?></dd>
              <dt>No HP penerima</dt><dd><?= $h($row['no_hp_penerima']) ?></dd>
              <?php if (! empty($row['kurir_dikonfirmasi_at'])): ?>
                <dt>Kurir</dt><dd><?= $h(siprima_cetak_ktp_kurir_label($row['kurir'])) ?> (dikonfirmasi <?= $h(date('d-m-Y H:i', strtotime((string) $row['kurir_dikonfirmasi_at']))) ?> WITA)</dd>
                <dt>Kurir di kantor</dt><dd><?= ! empty($row['hadir_dikonfirmasi_at']) ? 'Sudah dikonfirmasi petugas, KTP-el segera dicetak' : ($kurangKtpLama ? 'Unggah dulu foto KTP-el lama yang sudah digunting' : 'Menunggu kurir lapor ke petugas front office') ?></dd>
              <?php endif; ?>
            </dl>
            <?php if (in_array($row['status'], ['diajukan', 'diproses'], true)): ?>
              <h3 class="f-section-title"><?= empty($row['kurir_dikonfirmasi_at']) ? 'Konfirmasi Pesanan Kurir' : 'Ganti Konfirmasi Kurir' ?></h3>
              <p class="ambil-catatan">KTP-el baru dicetak setelah Anda <strong>memesan kurir resmi</strong> (Gojek, Grab, Maxim, atau InDrive) untuk mengambil KTP-el di kantor Disdukcapil, mengunggah screenshot pesanannya di sini<?= $wajibKtpLama ? ' bersama foto KTP-el lama yang sudah digunting' : '' ?>, dan kurir lapor ke petugas front office. Kurir pribadi tidak dilayani. Ongkos dibayar langsung kepada kurir.</p>
              <form method="POST" action="<?= $h($halamanIni.'?id='.(int) $row['id']) ?>" enctype="multipart/form-data" class="form-ramah-hp">
                <?= csrf_input() ?>
                <input type="hidden" name="aksi" value="kurir">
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
                <?php if ($wajibKtpLama): ?>
                <div>
                  <label class="field-label" for="buktiKtpLama">Foto KTP-el lama yang sudah digunting<?= $kurangKtpLama ? ' <span style="color:red">*</span>' : '' ?></label>
                  <input type="file" id="buktiKtpLama" name="bukti_ktp_lama" accept="image/jpeg,image/png,.jpg,.jpeg,.png" class="input"<?= $kurangKtpLama ? ' required' : '' ?>>
                  <p class="helper">JPG/PNG, dikompres otomatis. Gunting dulu KTP-el lama. Bila lebih dari satu pemilik, foto semua KTP-el lama dalam satu gambar.<?= $kurangKtpLama ? '' : ' Foto sudah tersimpan; pilih file hanya bila ingin menggantinya.' ?></p>
                </div>
                <?php endif; ?>
                <label style="display:flex;gap:8px;align-items:flex-start;min-height:44px"><input type="checkbox" name="konfirmasi_kurir" value="1" required> <span>Saya sudah memesan kurir resmi untuk mengambil KTP-el di kantor Disdukcapil.</span></label>
                <button type="submit" class="btn-primary">Kirim Konfirmasi Kurir</button>
              </form>
            <?php endif; ?>
          <?php elseif ($row['status'] !== 'selesai'): ?>
            <p class="kd-empty">Cara pengambilan dapat dipilih setelah status permohonan <strong>Selesai</strong> (KTP-el sudah dicetak).</p>
          <?php elseif ($bolehGanti): ?>
            <?php if ($metode !== ''): ?>
              <p class="helper">Pilihan saat ini: <strong><?= $h(siprima_cetak_ktp_metode_label($metode)) ?></strong>. Anda masih dapat menggantinya selama operator belum memproses pengambilan.</p>
            <?php endif; ?>
            <form method="POST" action="<?= $h($halamanIni.'?id='.(int) $row['id']) ?>" class="form-ramah-hp" id="ambilForm">
              <?= csrf_input() ?>
              <fieldset style="border:0;margin:0;padding:0">
                <legend class="field-label">Pilih cara pengambilan <span style="color:red">*</span></legend>
                <div class="pilihan-radio">
                  <?php $wajibKantor = siprima_cetak_ktp_wajib_datang_kantor($row); ?>
                  <?php foreach (siprima_cetak_ktp_metode_options() as $kode => $label): ?>
                    <?php if ($kode === 'cod' && $wajibKantor) continue; ?>
                    <label><input type="radio" name="metode_pengambilan" value="<?= $h($kode) ?>" required<?= $isian['metode'] === $kode ? ' checked' : '' ?>> <?= $h($label) ?></label>
                  <?php endforeach; ?>
                </div>
              </fieldset>
              <?php if ($wajibKantor): ?>
              <p class="ambil-catatan"><strong>Penggantian foto dilakukan di kantor.</strong> Pemilik KTP-el yang mengganti foto wajib datang langsung, sehingga KTP-el tidak dapat dikirim (COD).</p>
              <?php endif; ?>
              <div id="ambilCod">
                <h3 class="f-section-title">Data Pengiriman COD</h3>
                <p class="ambil-catatan"><strong>Silakan pesan kurir atau ojek online sendiri</strong> untuk pengambilan KTP-el di kantor. Ongkos dibayar langsung kepada kurir, tidak dibayar lewat ST PRIMA.</p>
                <div>
                  <label class="field-label" for="ambilAlamat">Alamat pengiriman lengkap <span style="color:red">*</span></label>
                  <textarea id="ambilAlamat" name="alamat_pengiriman" class="input" rows="3" maxlength="255" autocomplete="street-address"><?= $h($isian['alamat']) ?></textarea>
                  <p class="helper">Dusun/jalan, RT/RW, desa, kecamatan, dan patokan. 10–255 karakter.</p>
                </div>
                <div>
                  <label class="field-label" for="ambilHp">No HP penerima <span style="color:red">*</span></label>
                  <input type="tel" id="ambilHp" name="no_hp_penerima" class="input" maxlength="20" inputmode="tel" autocomplete="tel" placeholder="081234567890" value="<?= $h($isian['no_hp']) ?>">
                </div>
              </div>
              <p class="helper">Ambil di Kantor: bawa bukti permohonan ini dan ikuti catatan operator untuk lokasi/jadwal pengambilan.</p>
              <button type="submit" class="btn-primary">Simpan Pilihan</button>
            </form>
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
            <?php endif; ?>
            <?php if ($metode === 'cod'): ?>
              <dl class="kd-dl">
                <dt>Alamat pengiriman</dt><dd class="kd-prewrap"><?= $h($row['alamat_pengiriman']) ?></dd>
                <dt>No HP penerima</dt><dd><?= $h($row['no_hp_penerima']) ?></dd>
              </dl>
              <?php if ($tahap === ''): ?>
                <p class="ambil-catatan"><strong>Jangan lupa:</strong> pesan kurir atau ojek online sendiri untuk pengambilan KTP-el di kantor.</p>
              <?php endif; ?>
            <?php endif; ?>
            <p class="helper">Pilihan terkunci karena operator sudah memproses pengambilan KTP-el<?= ! empty($row['pengambilan_updated_at']) ? ' (diperbarui '.$h(date('d-m-Y H:i', strtotime((string) $row['pengambilan_updated_at']))).' WITA)' : '' ?>.</p>
          <?php endif; ?>
        </div>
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
  if (menuToggle && sidebar) {
    menuToggle.addEventListener('click', function () { sidebar.classList.toggle('open'); });
    document.addEventListener('click', function (event) {
      if (window.innerWidth <= 768 && !sidebar.contains(event.target) && !menuToggle.contains(event.target) && sidebar.classList.contains('open')) sidebar.classList.remove('open');
    });
  }

  const logoutModal = document.getElementById('logoutModal');
  const hideLogout = function () { logoutModal.classList.remove('show'); document.body.style.overflow = ''; };
  const showLogout = function () { logoutModal.classList.add('show'); document.body.style.overflow = 'hidden'; };
  document.getElementById('logoutBtn2').addEventListener('click', showLogout);
  document.getElementById('logoutBtn')?.addEventListener('click', showLogout);
  document.getElementById('confirmLogout').addEventListener('click', function () { window.location.href = '../logout.php'; });
  document.getElementById('cancelLogout').addEventListener('click', hideLogout);
  logoutModal.addEventListener('click', function (event) { if (event.target === logoutModal) hideLogout(); });

  // Data COD hanya tampil dan wajib bila COD dipilih; server tetap memvalidasi ulang.
  const form = document.getElementById('ambilForm');
  const cod = document.getElementById('ambilCod');
  if (!form || !cod) return;
  const sesuaikan = function () {
    const terpilih = form.querySelector('input[name="metode_pengambilan"]:checked');
    const pilihCod = terpilih !== null && terpilih.value === 'cod';
    cod.hidden = !pilihCod;
    cod.querySelectorAll('input, textarea').forEach(function (el) { el.required = pilihCod; });
  };
  form.querySelectorAll('input[name="metode_pengambilan"]').forEach(function (radio) { radio.addEventListener('change', sesuaikan); });
  sesuaikan();
});
</script>
<script src="../assets/js/stable-upload.js?v=20261025-1"></script>
<?php include __DIR__.($isAdd ? '/petugas_desa_mobile_bottom_nav.php' : '/mobile_bottom_nav.php'); ?>
</body>
</html>
