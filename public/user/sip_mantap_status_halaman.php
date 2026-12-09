<?php

declare(strict_types=1);

// Daftar + detail laporan SIP MANTAP milik pelapor, bertampilan seperti halaman Status Permohonan:
// LINE meniru status_permohonan.php, ADD meniru petugas_desa_status_permohonan.php. Dipakai sip_mantap.php dan
// petugas_desa_sip_mantap.php. Bukan entry point: guard session/role ada di file pemanggil. Form ada di sip_mantap_halaman.php.
if (! isset($koneksi, $smUserId, $smVariant) || $smUserId <= 0) {
    http_response_code(403);
    exit('Akses ditolak.');
}
require_once __DIR__.'/service_tracking.php';

$isAdd = $smVariant === 'add';
$halaman = sm_page($smVariant);
$formUrl = sm_form_page($smVariant);
$flash = sm_take_flash();
$selectedCode = trim((string) ($_GET['kode'] ?? ''));
$selected = null;
$lampiran = [];
$berkasHasil = [];
$berkasLaporan = [];
$riwayat = [];
$komentarList = [];
if ($selectedCode !== '') {
    $selected = sm_get_for_owner($koneksi, $selectedCode, $smUserId);
    if (! $selected) {
        http_response_code(404);
        $flash = ['type' => 'error', 'message' => 'Laporan tidak ditemukan atau bukan milik Anda.'];
    } else {
        $lampiran = sm_lampiran($koneksi, (int) $selected['id']);
        // Dokumen dari operator tampil di kartu Hasil Pelayanan; foto/dokumen pelapor di kartunya sendiri.
        foreach ($lampiran as $berkas) {
            if ($berkas['jenis'] === 'hasil_operator') {
                $berkasHasil[] = $berkas;
            } else {
                $berkasLaporan[] = $berkas;
            }
        }
        // Mode non-staf: nama/peran petugas tidak ikut tampil di riwayat pelayanan.
        $riwayat = serviceTrackingHistory($koneksi, SM_TABEL, (int) $selected['id']);
        $komentarList = sm_komentar($koneksi, (int) $selected['id']);
    }
}
$wilayahPetugas = $isAdd ? kd_wilayah_petugas_desa($koneksi, $smUserId) : null;

// Daftar: disaring dan dibagi per halaman di PHP (laporan per akun sedikit).
$semua = $selected ? [] : sm_list_for_owner($koneksi, $smUserId);
$filterStatus = (string) ($_GET['status'] ?? '');
$filterStatus = isset(sm_statuses()[$filterStatus]) ? $filterStatus : '';
$filterKategori = (string) ($_GET['kategori'] ?? '');
$filterKategori = isset(sm_kategori()[$filterKategori]) ? $filterKategori : '';
$cari = mb_substr(trim((string) ($_GET['cari'] ?? '')), 0, 100);
$stats = sm_owner_stats($semua);
$tersaring = sm_owner_filter($semua, $filterStatus, $filterKategori, $cari);
$perPage = 10;
$totalPages = max(1, (int) ceil(count($tersaring) / $perPage));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $totalPages);
$rows = array_slice($tersaring, ($page - 1) * $perPage, $perPage);
$adaFilter = $filterStatus !== '' || $filterKategori !== '' || $cari !== '';

$url = static function (array $params) use ($halaman): string {
    $params = array_filter($params, static fn ($v) => $v !== '' && $v !== null);

    return $halaman.($params ? '?'.http_build_query($params) : '');
};
// Badge bergaya getStatusBadge/getJenisBadge di halaman Status Permohonan (kelas Tailwind).
$badgeStatus = static function (string $status): string {
    $warna = ['diajukan' => 'yellow', 'diverifikasi' => 'blue', 'dijadwalkan' => 'indigo', 'selesai' => 'green', 'ditolak' => 'red'][$status] ?? 'gray';

    return '<span data-status-value="'.kd_h($status).'" class="bg-'.$warna.'-100 text-'.$warna.'-800 text-xs font-medium px-2.5 py-0.5 rounded border border-'.$warna.'-300">'.kd_h(sm_status_label($status)).'</span>';
};
$badgeKategori = static fn (string $kategori): string => '<span class="bg-pink-100 text-pink-800 text-xs font-medium px-2.5 py-0.5 rounded border border-pink-300">'.kd_h(sm_kategori()[$kategori] ?? 'Lainnya').'</span>';
// Kotak keterangan di kartu: jadwal kunjungan, alasan penolakan, atau hasil pelayanan.
$kotakKartu = static function (array $row, string $class): string {
    if ($row['status'] === 'dijadwalkan' && ! empty($row['jadwal_kunjungan'])) {
        [$label, $teks, $gaya] = ['Jadwal kunjungan:', kd_format_datetime($row['jadwal_kunjungan']), 'background:#e0e7ff;border-left-color:#4f46e5;color:#312e81'];
    } elseif ($row['status'] === 'ditolak' && trim((string) $row['alasan']) !== '') {
        [$label, $teks, $gaya] = ['Alasan penolakan:', (string) $row['alasan'], ''];
    } elseif ($row['status'] === 'selesai' && trim((string) $row['catatan']) !== '') {
        [$label, $teks, $gaya] = ['Hasil pelayanan:', (string) $row['catatan'], 'background:#dcfce7;border-left-color:#16a34a;color:#14532d'];
    } else {
        return '';
    }

    return '<div class="'.$class.'"'.($gaya !== '' ? ' style="'.$gaya.'"' : '').'><strong>'.$label.'</strong> '.nl2br(kd_h($teks)).'</div>';
};
$ringkas = static fn (string $teks): string => mb_strimwidth($teks, 0, 160, '…');
$lokasi = static fn (array $row): string => implode(', ', array_filter([(string) $row['nama_desa'], (string) $row['nama_kecamatan']])) ?: '-';
$diperbarui = static fn (array $row): string => serviceTrackingUpdatedLabel($koneksi, SM_TABEL, (int) $row['id']);
// Kartu satu berkas: pratinjau (gambar inline / ikon PDF), jenis, nama, ukuran, tombol Lihat & Unduh.
// Hak akses tetap diperiksa sip_mantap_file.php per permintaan.
$kartuBerkas = static function (array $file): string {
    $url = '../sip_mantap_file.php?id='.(int) $file['id'];
    $nama = (string) $file['original_name'];
    $gambar = str_starts_with((string) $file['mime_type'], 'image/');
    $ukuran = number_format(((int) $file['file_size']) / 1024, 0, ',', '.').' KB';

    return '<div class="sm-berkas-item">'
        .'<a class="sm-berkas-item__pratinjau" href="'.kd_h($url.'&inline=1').'" target="_blank" rel="noopener" aria-label="Lihat '.kd_h($nama).'">'
        .($gambar ? '<img src="'.kd_h($url.'&inline=1').'" alt="" loading="lazy" decoding="async">' : '<span aria-hidden="true">📄</span>')
        .'</a>'
        .'<div class="sm-berkas-item__info">'
        .'<span class="sm-berkas-item__jenis">'.kd_h(sm_jenis_label((string) $file['jenis'])).'</span>'
        .'<span class="sm-berkas-item__nama" title="'.kd_h($nama).'">'.kd_h($nama).'</span>'
        .'<span class="sm-berkas-item__ukuran">'.($gambar ? 'Foto' : 'PDF').' · '.kd_h($ukuran).'</span>'
        .'</div>'
        .'<div class="sm-berkas-item__aksi">'
        .'<a class="sm-berkas-item__lihat" href="'.kd_h($url.'&inline=1').'" target="_blank" rel="noopener">Lihat</a>'
        .'<a class="sm-berkas-item__unduh" href="'.kd_h($url).'">Unduh</a>'
        .'</div></div>';
};
$statIkon = ['total' => ['#f0f9ff', '#3498db'], 'diajukan' => ['#fef3c7', '#a16207'], 'diverifikasi' => ['#dbeafe', '#1d4ed8'], 'dijadwalkan' => ['#e0e7ff', '#4338ca'], 'selesai' => ['#dcfce7', '#15803d'], 'ditolak' => ['#fee2e2', '#b91c1c']];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SIP MANTAP<?= $isAdd ? ' - Petugas Desa' : '' ?> - ST PRIMA</title>
  <link rel="icon" type="image/png" href="../assets/sip-mantap-192.png">
<?php if ($isAdd): ?>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="css/petugas_desa_status_permohonan.css?v=20261025-1">
  <link rel="stylesheet" href="css/petugas_desa_shell.css?v=20260825-1">
<?php else: ?>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css">
  <link rel="stylesheet" href="css/status_permohonan.css?v=20261025-1">
  <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
  <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
<?php endif; ?>
  <link rel="stylesheet" href="../assets/css/service-timeline.css?v=20260908-2">
  <link rel="stylesheet" href="css/konsultasi_data.css?v=20261025-1">
  <link rel="stylesheet" href="css/sip_mantap.css?v=20261209-3">
</head>
<body class="<?= $isAdd ? 'petugas-desa-ui' : 'status-page' ?>">
<div class="layout">
  <?php include __DIR__.($isAdd ? '/petugas_desa_sidebar.php' : '/user_sidebar.php'); ?>
  <?php if ($isAdd): ?><div class="menu-toggle">☰</div><?php endif; ?>
  <main class="main">
    <header class="header <?= $isAdd ? 'petugas-desa-header' : 'user-general-header' ?>">
      <?php
      if ($isAdd) {
          require_once __DIR__.'/petugas_desa_header_brand.php';
          render_petugas_desa_header_brand('SIP MANTAP', $wilayahPetugas ? 'Petugas Desa • '.$wilayahPetugas['nama_kecamatan'].' / '.$wilayahPetugas['nama_desa'] : 'Petugas Desa');
      } else {
          require_once __DIR__.'/user_header_brand.php';
          render_user_header_brand('SIP MANTAP', 'Sistem Pelayanan Masyarakat Rentan Administrasi Kependudukan');
      }
      ?>
      <div class="user-info">
        <span<?= $isAdd ? '' : ' class="user-name"' ?>><?= $isAdd ? 'Hai, ' : '' ?><?= kd_h($_SESSION['nama'] ?? '') ?></span>
        <?php include __DIR__.'/notification_widget.php'; ?>
        <button class="logout" id="logoutBtn2">Logout</button>
      </div>
    </header>

    <section class="content">
      <?php if ($flash): ?><div class="kd-alert <?= kd_h($flash['type'] ?? 'error') ?>" role="alert"><?= kd_h($flash['message'] ?? '') ?></div><?php endif; ?>

      <?php if ($selected): ?>
        <a href="<?= kd_h($halaman) ?>" class="kd-back">← Kembali ke daftar</a>
        <div class="kd-card sm-detail-kepala" data-permohonan-status="<?= kd_h($selected['status']) ?>">
          <div class="sm-detail-kepala__baris">
            <div class="sm-detail-kepala__identitas"><?= $badgeKategori((string) $selected['kategori']) ?><span class="sm-kode"><?= kd_h($selected['kode']) ?></span></div>
            <?= $badgeStatus((string) $selected['status']) ?>
          </div>
          <h1><?= kd_h($selected['nama']) ?></h1>
          <div class="sm-detail-kepala__meta">
            <div><span>Lokasi</span><strong><?= kd_h($lokasi($selected)) ?></strong></div>
            <div><span>Dilaporkan</span><strong><?= kd_h(kd_format_datetime($selected['created_at'])) ?></strong></div>
            <div><span>Status diperbarui</span><strong><?= kd_h($diperbarui($selected)) ?></strong></div>
          </div>
        </div>
        <?php if ($selected['status'] === 'dijadwalkan' && ! empty($selected['jadwal_kunjungan'])): ?>
        <div class="kd-card sm-jadwal">
          <h2>Jadwal Kunjungan</h2>
          <p class="sm-jadwal-waktu"><?= kd_h(kd_format_datetime($selected['jadwal_kunjungan'])) ?></p>
          <p class="kd-privasi">Petugas akan datang ke alamat yang dilaporkan. Pastikan wali dapat dihubungi di nomor <?= kd_h($selected['hp_wali']) ?>.</p>
        </div>
        <?php endif; ?>
        <?php if ($selected['status'] === 'ditolak' && trim((string) ($selected['alasan'] ?? '')) !== ''): ?>
        <div class="kd-card sm-ditolak">
          <h2>Alasan Penolakan</h2>
          <div class="kd-prewrap"><?= kd_h($selected['alasan']) ?></div>
        </div>
        <?php endif; ?>
        <?php $adaCatatan = $selected['status'] !== 'ditolak' && trim((string) ($selected['catatan'] ?? '')) !== ''; ?>
        <?php if ($adaCatatan || $berkasHasil): ?>
        <div class="kd-card<?= $selected['status'] === 'selesai' ? ' kd-catatan' : '' ?>">
          <h2><?= $selected['status'] === 'selesai' ? 'Hasil Pelayanan' : 'Catatan Petugas' ?></h2>
          <?php if ($adaCatatan): ?><div class="kd-prewrap"><?= kd_h($selected['catatan']) ?></div><?php endif; ?>
          <?php if ($berkasHasil): ?>
            <h3 class="sm-hasil-dokumen-judul">Dokumen dari Petugas</h3>
            <div class="sm-berkas-grid"><?php foreach ($berkasHasil as $berkas) echo $kartuBerkas($berkas); ?></div>
          <?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="kd-card">
          <h2>Data Warga yang Dilaporkan</h2>
          <dl class="kd-dl">
            <dt>Nama</dt><dd><?= kd_h($selected['nama']) ?></dd>
            <dt>NIK</dt><dd><?= kd_h($selected['nik'] ?: 'Belum ada / tidak diketahui') ?></dd>
            <dt>Tempat, tanggal lahir</dt><dd><?= kd_h($selected['tempat_lahir']) ?>, <?= kd_h(sm_format_tanggal($selected['tanggal_lahir'])) ?></dd>
            <dt>Kategori</dt><dd><?= kd_h(sm_kategori()[$selected['kategori']] ?? $selected['kategori']) ?></dd>
            <dt>Kecamatan / Desa</dt><dd><?= kd_h($selected['nama_kecamatan']) ?> / <?= kd_h($selected['nama_desa']) ?></dd>
            <dt>Alamat</dt><dd class="kd-prewrap"><?= kd_h($selected['alamat']) ?></dd>
            <dt>Wali</dt><dd><?= kd_h($selected['nama_wali']) ?> · <?= kd_h($selected['hp_wali']) ?></dd>
            <dt>Keterangan</dt><dd class="kd-prewrap"><?= kd_h($selected['keterangan']) ?></dd>
          </dl>
        </div>
        <?php if ($berkasLaporan): ?>
        <div class="kd-card">
          <h2>Foto &amp; Dokumen Laporan</h2>
          <div class="sm-berkas-grid"><?php foreach ($berkasLaporan as $berkas) echo $kartuBerkas($berkas); ?></div>
        </div>
        <?php endif; ?>
        <div class="kd-card kd-tracking">
          <?= serviceTrackingHtml($riwayat, true, (string) $selected['status']) ?>
        </div>
        <div class="kd-card">
          <h2>Komentar</h2>
          <?php if (! $komentarList): ?>
            <p class="kd-empty">Belum ada komentar. Tulis komentar bila ada informasi tambahan atau pertanyaan untuk operator kecamatan.</p>
          <?php else: ?>
            <div class="kd-thread">
              <?php foreach ($komentarList as $komentar): ?>
                <?php $dariOperator = ($komentar['penulis_role'] ?? '') === 'operator'; ?>
                <article class="kd-bubble<?= $dariOperator ? '' : ' dari-pemohon' ?>">
                  <?php // Nama petugas tidak ditampilkan ke pelapor, sama seperti riwayat pelayanan. ?>
                  <div class="kd-bubble-meta"><strong><?= $dariOperator ? 'Operator Kecamatan' : 'Anda' ?></strong><span><?= kd_h(kd_format_datetime($komentar['created_at'])) ?></span></div>
                  <div class="kd-prewrap"><?= kd_h($komentar['pesan']) ?></div>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <form method="POST" action="<?= $isAdd ? 'petugas_desa_sip_mantap_action.php' : 'sip_mantap_action.php' ?>" class="kd-form-ops" style="margin-top:16px;padding-top:16px;border-top:1px solid #e5e7eb;">
            <?= csrf_input() ?>
            <input type="hidden" name="action" value="komentar">
            <input type="hidden" name="kode" value="<?= kd_h($selected['kode']) ?>">
            <label for="smKomentar">Tulis komentar untuk operator</label>
            <textarea id="smKomentar" name="pesan" rows="4" minlength="3" maxlength="<?= KD_MAX_JAWABAN ?>" required placeholder="Tuliskan informasi tambahan atau pertanyaan..."></textarea>
            <small style="display:block;color:#64748b;margin:5px 0 12px;">3-<?= KD_MAX_JAWABAN ?> karakter, hanya teks (tanpa lampiran).</small>
            <button type="submit" class="kd-btn">Kirim Komentar</button>
          </form>
        </div>

      <?php else: ?>
        <?php if (! $isAdd): ?>
        <!-- Ringkasan khusus ponsel -->
        <div class="mobile-status-overview sm-overview" aria-label="Ringkasan status laporan">
          <a class="mobile-total-card" href="<?= kd_h($halaman) ?>">
            <span>Total Laporan</span>
            <strong><?= (int) $stats['total'] ?></strong>
          </a>
          <div class="mobile-status-chips">
            <?php foreach (sm_statuses() as $statusKey => $statusLabel): ?>
              <a class="mobile-status-chip mobile-status-chip--<?= kd_h($statusKey) ?><?= $filterStatus === $statusKey ? ' is-active' : '' ?>" href="<?= kd_h($url(['status' => $statusKey])) ?>"<?= $filterStatus === $statusKey ? ' aria-current="true"' : '' ?>>
                <span><?= kd_h($statusLabel) ?></span>
                <strong><?= (int) $stats[$statusKey] ?></strong>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <div class="stats-grid<?= $isAdd ? '' : ' desktop-stats-grid' ?>">
          <?php foreach (array_merge(['total' => 'Total Laporan'], sm_statuses()) as $statKey => $statLabel): ?>
            <div class="stat-card">
              <div class="stat-icon" style="background: <?= $statIkon[$statKey][0] ?>; color: <?= $statIkon[$statKey][1] ?>;">
                <?php if ($statKey === 'total'): ?>
                  <img src="../assets/sip-mantap-192.png" alt="" width="28" height="28">
                <?php else: ?>
                  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"></circle><path d="m8.5 12 2.5 2.5 4.5-5"></path></svg>
                <?php endif; ?>
              </div>
              <div class="stat-info">
                <h3><?= kd_h($statLabel) ?></h3>
                <div class="number"><?= (int) $stats[$statKey] ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <?php
        $pilihanStatus = '<option value="">Semua Status</option>';
        foreach (sm_statuses() as $value => $label) {
            $pilihanStatus .= '<option value="'.kd_h($value).'"'.($filterStatus === $value ? ' selected' : '').'>'.kd_h($label).'</option>';
        }
        $pilihanKategori = '<option value="">Semua Kategori</option>';
        foreach (sm_kategori() as $value => $label) {
            $pilihanKategori .= '<option value="'.kd_h($value).'"'.($filterKategori === $value ? ' selected' : '').'>'.kd_h($label).'</option>';
        }
        ?>
        <?php if ($isAdd): ?>
        <div class="filter-section">
          <div class="filter-group">
            <div>
              <label for="filterStatus" style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151;">Status</label>
              <select id="filterStatus" class="select" onchange="applyFilters()"><?= $pilihanStatus ?></select>
            </div>
            <div>
              <label for="filterKategori" style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151;">Kategori</label>
              <select id="filterKategori" class="select" onchange="applyFilters()"><?= $pilihanKategori ?></select>
            </div>
            <div>
              <label for="searchLaporan" style="display:block;margin-bottom:8px;font-weight:600;color:#374151;">Pencarian</label>
              <div style="display:flex;gap:8px;">
                <input id="searchLaporan" class="select" type="search" value="<?= kd_h($cari) ?>" placeholder="Nama, kode, desa, kecamatan" style="min-width:250px;" onkeydown="if(event.key==='Enter'){event.preventDefault();applyFilters();}">
                <button type="button" class="btn-view" onclick="applyFilters()">Cari</button>
              </div>
            </div>
          </div>
          <a href="<?= kd_h($formUrl) ?>" class="btn-view" style="padding: 10px 20px; font-size: 14px;">+ Buat Laporan Baru</a>
        </div>
        <?php else: ?>
        <div class="status-toolbar">
          <div class="status-search-row">
            <label for="searchLaporan" class="sr-only">Cari laporan</label>
            <input id="searchLaporan" class="status-search-input" type="search" value="<?= kd_h($cari) ?>" placeholder="Cari nama, kode, kecamatan, atau desa" onkeydown="if(event.key==='Enter'){event.preventDefault();applyFilters();}">
            <button type="button" class="status-search-button" onclick="applyFilters()">Cari</button>
            <button type="button" class="mobile-filter-button" id="openStatusFilters" aria-controls="statusFilterPanel" aria-expanded="false">
              Filter
              <?php if ($filterStatus !== '' || $filterKategori !== ''): ?>
                <span class="mobile-filter-count"><?= ($filterStatus !== '' ? 1 : 0) + ($filterKategori !== '' ? 1 : 0) ?></span>
              <?php endif; ?>
            </button>
          </div>

          <?php if ($adaFilter): ?>
            <div class="active-filter-chips" aria-label="Filter aktif">
              <?php if ($filterStatus !== ''): ?>
                <a href="<?= kd_h($url(['kategori' => $filterKategori, 'cari' => $cari])) ?>">Status: <?= kd_h(sm_status_label($filterStatus)) ?> <span aria-hidden="true">×</span></a>
              <?php endif; ?>
              <?php if ($filterKategori !== ''): ?>
                <a href="<?= kd_h($url(['status' => $filterStatus, 'cari' => $cari])) ?>">Kategori: <?= kd_h(sm_kategori()[$filterKategori]) ?> <span aria-hidden="true">×</span></a>
              <?php endif; ?>
              <?php if ($cari !== ''): ?>
                <a href="<?= kd_h($url(['status' => $filterStatus, 'kategori' => $filterKategori])) ?>">Pencarian: <?= kd_h($cari) ?> <span aria-hidden="true">×</span></a>
              <?php endif; ?>
              <a class="clear-all-filters" href="<?= kd_h($halaman) ?>">Hapus semua</a>
            </div>
          <?php endif; ?>

          <div class="status-filter-backdrop" id="statusFilterBackdrop" aria-hidden="true"></div>
          <div class="filter-section" id="statusFilterPanel" aria-hidden="false">
            <div class="mobile-filter-header">
              <div>
                <strong>Filter Laporan</strong>
                <span>Pilih status dan kategori</span>
              </div>
              <button type="button" id="closeStatusFilters" aria-label="Tutup filter">&times;</button>
            </div>
            <div class="filter-group">
              <div>
                <label for="filterStatus" style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151;">Status</label>
                <select id="filterStatus" class="select"><?= $pilihanStatus ?></select>
              </div>
              <div>
                <label for="filterKategori" style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151;">Kategori</label>
                <select id="filterKategori" class="select"><?= $pilihanKategori ?></select>
              </div>
            </div>
            <button type="button" class="apply-filter-button" onclick="applyFilters()">Terapkan Filter</button>
            <a href="<?= kd_h($formUrl) ?>" class="btn-view filter-new-application">+ Buat Laporan Baru</a>
          </div>
        </div>
        <?php endif; ?>

        <?php
        $kosongJudul = $adaFilter ? 'Laporan tidak ditemukan' : 'Belum ada laporan';
        $kosongTeks = $adaFilter ? 'Tidak ada laporan yang cocok dengan filter yang dipilih.' : 'Anda belum mengirim laporan SIP MANTAP.';
        $nomorAwal = ($page - 1) * $perPage + 1;
        ?>
        <?php if ($isAdd): ?>
        <section class="petugas-status-list-section" aria-labelledby="smListTitle">
          <div class="petugas-status-list-section__header">
            <div>
              <h2 id="smListTitle">Riwayat Laporan SIP MANTAP</h2>
              <p><?= $wilayahPetugas ? 'Wilayah '.kd_h($wilayahPetugas['nama_desa']).', '.kd_h($wilayahPetugas['nama_kecamatan']) : 'Laporan yang Anda kirim' ?></p>
            </div>
            <span><?= count($tersaring) ?> laporan</span>
          </div>
          <?php if (! $rows): ?>
            <div class="empty-state petugas-status-empty">
              <div class="icon" aria-hidden="true">📄</div>
              <h3><?= kd_h($kosongJudul) ?></h3>
              <p><?= kd_h($kosongTeks) ?></p>
              <a href="<?= kd_h($formUrl) ?>" class="btn-view">Buat Laporan</a>
            </div>
          <?php else: ?>
            <div class="petugas-permohonan-list">
              <?php foreach ($rows as $i => $row): ?>
                <article class="petugas-permohonan-card" data-permohonan-status="<?= kd_h($row['status']) ?>">
                  <header class="petugas-permohonan-card__header">
                    <div class="petugas-permohonan-card__identity">
                      <span class="petugas-permohonan-card__number">No. <?= $nomorAwal + $i ?></span>
                      <?= $badgeKategori((string) $row['kategori']) ?>
                      <span class="sm-kode"><?= kd_h($row['kode']) ?></span>
                    </div>
                    <?= $badgeStatus((string) $row['status']) ?>
                  </header>
                  <div class="petugas-permohonan-card__body">
                    <div class="petugas-permohonan-card__summary">
                      <h3><?= kd_h($row['nama']) ?></h3>
                      <p class="petugas-permohonan-card__description"><?= kd_h($ringkas((string) $row['keterangan'])) ?></p>
                      <div class="petugas-permohonan-card__meta">
                        <div><span>Lokasi</span><strong><?= kd_h($lokasi($row)) ?></strong></div>
                        <div><span>Dilaporkan</span><strong><?= kd_h(kd_format_datetime($row['created_at'])) ?></strong></div>
                        <div><span>Status diperbarui</span><strong><?= kd_h($diperbarui($row)) ?></strong></div>
                      </div>
                      <?= $kotakKartu($row, 'petugas-permohonan-card__reason') ?>
                    </div>
                    <aside class="petugas-permohonan-card__side" aria-label="Tindakan">
                      <div class="petugas-permohonan-card__actions">
                        <a class="btn-view sm-detail-link" href="<?= kd_h($url(['kode' => $row['kode']])) ?>">Lihat Detail</a>
                      </div>
                    </aside>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        <?php else: ?>
        <div class="table-card">
          <div class="table-header">
            <h2 class="table-title">Riwayat Laporan SIP MANTAP</h2>
          </div>

          <!-- Kartu khusus ponsel -->
          <div class="mobile-permohonan-list">
            <?php if (! $rows): ?>
              <div class="mobile-empty-state">
                <div aria-hidden="true">📄</div>
                <h3><?= kd_h($kosongJudul) ?></h3>
                <p><?= kd_h($kosongTeks) ?></p>
                <a href="<?= kd_h($formUrl) ?>">Buat Laporan</a>
              </div>
            <?php else: ?>
              <?php foreach ($rows as $row): ?>
                <article class="mobile-permohonan-card" data-permohonan-status="<?= kd_h($row['status']) ?>">
                  <div class="mobile-permohonan-card__badges">
                    <div class="antrian-badge-group"><?= $badgeKategori((string) $row['kategori']) ?><span class="sm-kode"><?= kd_h($row['kode']) ?></span></div>
                    <?= $badgeStatus((string) $row['status']) ?>
                  </div>
                  <h3><?= kd_h($row['nama']) ?></h3>
                  <p class="mobile-permohonan-card__description"><?= kd_h($ringkas((string) $row['keterangan'])) ?></p>
                  <div class="mobile-permohonan-card__meta">
                    <div><span>Lokasi</span><strong><?= kd_h($lokasi($row)) ?></strong></div>
                    <div><span>Dilaporkan</span><strong><?= kd_h(kd_format_datetime($row['created_at'])) ?></strong></div>
                    <div><span>Status diperbarui</span><strong><?= kd_h($diperbarui($row)) ?></strong></div>
                  </div>
                  <?= $kotakKartu($row, 'mobile-rejection-reason') ?>
                  <div class="mobile-permohonan-card__actions">
                    <a class="mobile-action mobile-action--detail sm-detail-link" href="<?= kd_h($url(['kode' => $row['kode']])) ?>">Lihat Detail</a>
                  </div>
                </article>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <div class="table-container">
            <?php if (! $rows): ?>
              <div class="empty-state">
                <div class="icon"><img src="../assets/sip-mantap-192.png" alt="" width="48" height="48" style="margin:0 auto"></div>
                <h3><?= kd_h($kosongJudul) ?></h3>
                <p><?= kd_h($kosongTeks) ?></p>
                <a href="<?= kd_h($formUrl) ?>" class="btn-view" style="margin-top: 20px; padding: 10px 20px;">Buat Laporan</a>
              </div>
            <?php else: ?>
              <div class="desktop-permohonan-list">
                <?php foreach ($rows as $i => $row): ?>
                  <article class="desktop-permohonan-card" data-permohonan-status="<?= kd_h($row['status']) ?>">
                    <header class="desktop-permohonan-card__header">
                      <div class="desktop-permohonan-card__identity">
                        <span class="desktop-permohonan-card__number">No. <?= $nomorAwal + $i ?></span>
                        <?= $badgeKategori((string) $row['kategori']) ?>
                        <span class="sm-kode"><?= kd_h($row['kode']) ?></span>
                      </div>
                      <?= $badgeStatus((string) $row['status']) ?>
                    </header>
                    <div class="desktop-permohonan-card__body">
                      <div class="desktop-permohonan-card__summary">
                        <h3><?= kd_h($row['nama']) ?></h3>
                        <p class="desktop-permohonan-card__description"><?= kd_h($ringkas((string) $row['keterangan'])) ?></p>
                        <div class="desktop-permohonan-card__meta">
                          <div><span>Lokasi</span><strong><?= kd_h($lokasi($row)) ?></strong></div>
                          <div><span>Dilaporkan</span><strong><?= kd_h(kd_format_datetime($row['created_at'])) ?></strong></div>
                          <div><span>Status diperbarui</span><strong><?= kd_h($diperbarui($row)) ?></strong></div>
                        </div>
                        <?= $kotakKartu($row, 'desktop-permohonan-card__reason') ?>
                      </div>
                      <aside class="desktop-permohonan-card__side" aria-label="Tindakan">
                        <div class="desktop-permohonan-card__actions">
                          <a class="btn-view sm-detail-link" href="<?= kd_h($url(['kode' => $row['kode']])) ?>">Lihat Detail</a>
                        </div>
                      </aside>
                    </div>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

          <?php if ($totalPages > 1): ?>
            <div class="pagination">
              <button class="page-btn page-prev" onclick="changePage(<?= $page - 1 ?>)" <?= $page <= 1 ? 'disabled' : '' ?>>&laquo; Sebelumnya</button>
              <div class="page-info">Halaman <?= $page ?> dari <?= $totalPages ?></div>
              <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                <button class="page-btn page-number <?= $i === $page ? 'active' : '' ?>" onclick="changePage(<?= $i ?>)"><?= $i ?></button>
              <?php endfor; ?>
              <button class="page-btn page-next" onclick="changePage(<?= $page + 1 ?>)" <?= $page >= $totalPages ? 'disabled' : '' ?>>Selanjutnya &raquo;</button>
            </div>
          <?php endif; ?>
        <?= $isAdd ? '</section>' : '</div>' ?>
      <?php endif; ?>
    </section>
  </main>
</div>

<?php include __DIR__.($isAdd ? '/petugas_desa_mobile_bottom_nav.php' : '/mobile_bottom_nav.php'); ?>

<!-- Modal Logout (markup halaman Status Permohonan) -->
<div class="modal-overlay" id="logoutModal">
  <div class="modal-box">
    <div class="modal-header">
      <h3 class="modal-title">Konfirmasi Logout</h3>
      <button type="button" class="btn-close" id="closeLogout" aria-label="Tutup">&times;</button>
    </div>
    <p style="margin: 20px 0;">Apakah Anda yakin ingin logout?</p>
    <div style="display: flex; gap: 10px; justify-content: flex-end;">
      <button id="confirmLogout" class="btn-view" style="background: #e74c3c;">Ya, Logout</button>
      <button id="cancelLogout" class="btn-view" style="background: #6b7280;">Batal</button>
    </div>
  </div>
</div>

<script>
// Filter & halaman: parameter status, kategori, cari, page (lihat sip_mantap_status_halaman.php).
function applyFilters(page) {
  const params = new URLSearchParams();
  const status = document.getElementById('filterStatus')?.value || '';
  const kategori = document.getElementById('filterKategori')?.value || '';
  const cari = document.getElementById('searchLaporan')?.value.trim() || '';
  if (status) params.set('status', status);
  if (kategori) params.set('kategori', kategori);
  if (cari) params.set('cari', cari);
  if (page && page > 1) params.set('page', page);
  window.location.href = <?= json_encode($halaman) ?> + (params.toString() ? '?' + params : '');
}
function changePage(page) {
  if (page < 1 || page > <?= (int) $totalPages ?>) return;
  applyFilters(page);
}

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
  const showLogout = function () { logoutModal.classList.add('show'); document.body.style.overflow = 'hidden'; };
  const hideLogout = function () { logoutModal.classList.remove('show'); document.body.style.overflow = ''; };
  document.getElementById('logoutBtn')?.addEventListener('click', showLogout);
  document.getElementById('logoutBtn2')?.addEventListener('click', showLogout);
  document.getElementById('confirmLogout').addEventListener('click', function () { window.location.href = '../logout.php'; });
  document.getElementById('cancelLogout').addEventListener('click', hideLogout);
  document.getElementById('closeLogout').addEventListener('click', hideLogout);
  logoutModal.addEventListener('click', function (event) { if (event.target === logoutModal) hideLogout(); });

  // Panel filter geser di ponsel (pola status_permohonan.php).
  const panel = document.getElementById('statusFilterPanel');
  const backdrop = document.getElementById('statusFilterBackdrop');
  const trigger = document.getElementById('openStatusFilters');
  const setFilterOpen = function (isOpen) {
    if (!panel || !backdrop || !trigger) return;
    panel.classList.toggle('is-open', isOpen);
    backdrop.classList.toggle('is-open', isOpen);
    panel.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
    backdrop.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
    trigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    document.body.classList.toggle('status-filter-open', isOpen);
    if (isOpen) window.setTimeout(function () { document.getElementById('filterStatus')?.focus(); }, 100);
  };
  const syncFilter = function () {
    if (!panel || !backdrop || !trigger) return;
    if (window.innerWidth > 768) {
      setFilterOpen(false);
      panel.setAttribute('aria-hidden', 'false');
    } else if (!panel.classList.contains('is-open')) {
      panel.setAttribute('aria-hidden', 'true');
    }
  };
  trigger?.addEventListener('click', function () { setFilterOpen(true); });
  document.getElementById('closeStatusFilters')?.addEventListener('click', function () { setFilterOpen(false); });
  backdrop?.addEventListener('click', function () { setFilterOpen(false); });
  window.addEventListener('resize', syncFilter);
  syncFilter();

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    if (panel?.classList.contains('is-open')) setFilterOpen(false);
    if (logoutModal.classList.contains('show')) hideLogout();
  });
});
</script>
</body>
</html>
