<?php

declare(strict_types=1);

// Tampilan Konsultasi Data untuk pemohon: dipakai konsultasi_data.php (LINE) dan
// petugas_desa_konsultasi_data.php (ADD). Bukan entry point: guard session/role ada di file pemanggil.
if (! isset($koneksi, $kdUserId, $kdVariant) || $kdUserId <= 0) {
    http_response_code(403);
    exit('Akses ditolak.');
}
require_once __DIR__.'/service_tracking.php';

$isAdd = $kdVariant === 'add';
// 'ajukan' = form pengajuan (menu Ajukan Permohonan); 'daftar' = daftar + detail (menu Konsultasi Data).
$isForm = ($kdMode ?? 'daftar') === 'ajukan';
$actionUrl = ($isAdd ? 'petugas_desa_' : '').'konsultasi_data_action.php';
$ajukanUrl = $isAdd ? 'petugas_desa_ajukan_permohonan.php' : 'ajukan_permohonan.php';
$flash = kd_take_flash();
$old = is_array($flash['old'] ?? null) ? $flash['old'] : [];
$selectedCode = $isForm ? '' : trim((string) ($_GET['kode'] ?? ''));
$selected = null;
$jawabanList = [];
$lampiran = [];
$dicekList = [];
if ($selectedCode !== '') {
    $selected = kd_get_for_owner($koneksi, $selectedCode, $kdUserId);
    if (! $selected) {
        http_response_code(404);
        $flash = ['type' => 'error', 'message' => 'Konsultasi tidak ditemukan atau bukan milik Anda.'];
    } else {
        $jawabanList = kd_jawaban($koneksi, (int) $selected['id']);
        $lampiran = kd_lampiran($koneksi, (int) $selected['id']);
        $dicekList = kd_dicek($koneksi, (int) $selected['id']);
        // Mode non-staf: nama/peran petugas tidak ikut tampil di riwayat pelayanan.
        $riwayat = serviceTrackingHistory($koneksi, 'tb_konsultasi_data', (int) $selected['id']);
    }
}
// Form: data pemohon dari akun yang login; isian data yang dicek dari flash bila validasi gagal.
$akun = $isForm ? kd_akun_pemohon($koneksi, $kdUserId) : [];
$oldDicek = is_array($old['dicek'] ?? null) && $old['dicek'] ? array_values($old['dicek']) : [['nama' => '', 'nik' => '']];
$renderDicek = static function (array $row, ?int $nomor): void { ?>
              <div class="kd-dicek-card">
                <div class="kd-dicek-card__head">
                  <strong class="kd-dicek-nomor">Data ke-<?= $nomor ?? '' ?></strong>
                  <button type="button" class="btn-remove kd-dicek-hapus"<?= $nomor === 1 ? ' hidden' : '' ?>>Hapus</button>
                </div>
                <div class="form-grid-2">
                  <div>
                    <label class="field-label">Nama yang dicek <span style="color:red">*</span></label>
                    <input type="text" name="nama_dicek[]" aria-label="Nama yang dicek" class="input" maxlength="100" required autocomplete="off" value="<?= kd_h($row['nama'] ?? '') ?>">
                  </div>
                  <div>
                    <label class="field-label">NIK yang dicek (16 digit) <span style="color:red">*</span></label>
                    <input type="text" name="nik_dicek[]" aria-label="NIK yang dicek" class="input" inputmode="numeric" pattern="[0-9]{16}" maxlength="16" required autocomplete="off" value="<?= kd_h($row['nik'] ?? '') ?>">
                  </div>
                </div>
              </div>
<?php };
$renderDokumen = static function (bool $hapus, string $id = ''): void { ?>
                <div class="file-input-group">
                  <div class="file-wrapper">
                    <label class="file-label"<?= $id !== '' ? ' for="'.kd_h($id).'"' : '' ?>>Pilih File</label>
                    <span class="file-name">Belum ada file dipilih</span>
                    <input type="file"<?= $id !== '' ? ' id="'.kd_h($id).'"' : '' ?> name="dokumen[]" accept="image/jpeg,image/png,application/pdf,.jpg,.jpeg,.png,.pdf" class="file-input">
                  </div>
                  <div class="file-size-warning">JPG, PNG, atau PDF; maksimal 5 MB.</div>
                  <?php if ($hapus): ?><button type="button" class="btn-remove">Hapus</button><?php endif; ?>
                </div>
<?php };
$cases = ($selected || $isForm) ? [] : kd_list_for_owner($koneksi, $kdUserId);

// ADD: wilayah terkunci pada penugasan. LINE: dipilih pemohon.
$wilayahPetugas = $isAdd ? kd_wilayah_petugas_desa($koneksi, $kdUserId) : null;
$kecamatanList = [];
$desaList = [];
if (! $isAdd && $isForm) {
    $kecamatanList = $koneksi->query('SELECT id,nama_kecamatan FROM tb_kecamatan ORDER BY nama_kecamatan')->fetch_all(MYSQLI_ASSOC);
    $oldKecamatan = (int) ($old['id_kecamatan'] ?? 0);
    if ($oldKecamatan > 0) {
        $stmt = $koneksi->prepare('SELECT id,nama_desa FROM tb_desa WHERE kecamatan_id=? ORDER BY nama_desa');
        $stmt->bind_param('i', $oldKecamatan);
        $stmt->execute();
        $desaList = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Konsultasi Data<?= $isAdd ? ' (Petugas Desa)' : '' ?> - SI PRIMA</title>
<?php if ($isAdd): ?>
  <link rel="stylesheet" href="css/petugas_desa_kk.css">
  <link rel="stylesheet" href="css/petugas_desa_shell.css?v=20260825-1">
<?php else: ?>
  <link rel="stylesheet" href="css/kk.css">
  <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
  <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
<?php endif; ?>
  <link rel="stylesheet" href="css/konsultasi_data.css?v=20261025-1">
  <link rel="stylesheet" href="../assets/css/service-timeline.css?v=20260908-2">
  <link rel="stylesheet" href="../assets/css/form-kit.css?v=20261017-2">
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
          render_petugas_desa_header_brand('Konsultasi Data', $wilayahPetugas ? 'Petugas Desa - '.$wilayahPetugas['nama_kecamatan'].' / '.$wilayahPetugas['nama_desa'] : 'Petugas Desa');
      } else {
          require_once __DIR__.'/user_header_brand.php';
          render_user_header_brand('Konsultasi Data');
      }
      ?>
      <div class="user-info">
        Hai, <?= kd_h($_SESSION['nama'] ?? '') ?>
        <?php include __DIR__.'/notification_widget.php'; ?>
        <button class="logout" id="logoutBtn2">Logout</button>
      </div>
    </header>

    <section class="kd-wrap">
      <?php if ($flash): ?><div class="kd-alert <?= kd_h($flash['type'] ?? 'error') ?>" role="alert"><?= kd_h($flash['message'] ?? '') ?></div><?php endif; ?>

      <?php if ($selected): ?>
        <a href="<?= kd_h(kd_page($kdVariant)) ?>" class="kd-back">← Kembali ke daftar</a>
        <div class="kd-head">
          <h1><?= kd_h($selected['kode_konsultasi']) ?></h1>
          <span class="kd-status <?= kd_h($selected['status']) ?>"><?= kd_h(kd_status_label((string) $selected['status'])) ?></span>
        </div>
        <div class="kd-card">
          <h2>Data yang Dicek</h2>
          <ol class="kd-dicek-list">
            <?php foreach ($dicekList ?: [['nama_dicek' => $selected['nama_dicek'], 'nik_dicek' => $selected['nik_dicek']]] as $orang): ?>
              <li><strong><?= kd_h($orang['nama_dicek']) ?></strong><span>NIK <?= kd_h($orang['nik_dicek']) ?></span></li>
            <?php endforeach; ?>
          </ol>
          <dl class="kd-dl">
            <dt>Kecamatan / Desa</dt><dd><?= kd_h($selected['nama_kecamatan']) ?> / <?= kd_h($selected['nama_desa']) ?></dd>
            <dt>Diajukan</dt><dd><?= kd_h(kd_format_datetime($selected['created_at'])) ?></dd>
            <dt>Keterangan</dt><dd class="kd-prewrap"><?= kd_h($selected['keterangan']) ?></dd>
          </dl>
          <?= kd_render_files(array_values(array_filter($lampiran, static fn (array $f): bool => $f['jawaban_id'] === null))) ?>
        </div>
        <?php if (trim((string) ($selected['catatan'] ?? '')) !== ''): ?>
        <div class="kd-card<?= $selected['status'] === 'selesai' ? ' kd-catatan' : '' ?>">
          <h2><?= $selected['status'] === 'selesai' ? 'Hasil Konsultasi' : 'Catatan Petugas' ?></h2>
          <div class="kd-prewrap"><?= kd_h($selected['catatan']) ?></div>
        </div>
        <?php endif; ?>
        <div class="kd-card kd-tracking">
          <?= serviceTrackingHtml($riwayat, true, (string) $selected['status']) ?>
        </div>
        <div class="kd-card">
          <h2>Komentar</h2>
          <?php if (! $jawabanList): ?>
            <p class="kd-empty"><?= $selected['status'] === 'diajukan' ? 'Konsultasi menunggu diperiksa operator kecamatan.' : ($selected['status'] === 'selesai' ? 'Belum ada komentar.' : 'Konsultasi sedang dicek. Komentar operator akan muncul di sini.') ?></p>
          <?php else: ?>
            <div class="kd-thread">
              <?php foreach ($jawabanList as $jawaban): ?>
                <?php $peran = (string) ($jawaban['penulis_role'] ?? 'operator'); ?>
                <article class="kd-bubble<?= $peran !== 'operator' ? ' dari-pemohon' : '' ?>">
                  <div class="kd-bubble-meta"><strong><?= $peran === 'operator' ? kd_h($jawaban['nama_penulis'] ?: 'Operator').' (Operator)' : 'Anda' ?></strong><span><?= kd_h(kd_format_datetime($jawaban['created_at'])) ?></span></div>
                  <div class="kd-prewrap"><?= kd_h($jawaban['pesan']) ?></div>
                  <?= kd_render_files(array_values(array_filter($lampiran, static fn (array $f): bool => (int) $f['jawaban_id'] === (int) $jawaban['id']))) ?>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <form method="POST" action="<?= kd_h($actionUrl) ?>" class="kd-form-ops" style="margin-top:16px;padding-top:16px;border-top:1px solid #e5e7eb;">
            <?= csrf_input() ?>
            <input type="hidden" name="action" value="komentar">
            <input type="hidden" name="kode" value="<?= kd_h($selected['kode_konsultasi']) ?>">
            <label for="kdKomentar">Tulis komentar untuk operator</label>
            <textarea id="kdKomentar" name="pesan" rows="4" minlength="3" maxlength="<?= KD_MAX_JAWABAN ?>" required placeholder="Tuliskan pertanyaan atau klarifikasi..."></textarea>
            <small style="display:block;color:#64748b;margin:5px 0 12px;">3-<?= KD_MAX_JAWABAN ?> karakter, hanya teks (tanpa lampiran).</small>
            <button type="submit" class="kd-btn">Kirim Komentar</button>
          </form>
        </div>

      <?php elseif ($isForm): ?>
        <a href="<?= kd_h($ajukanUrl) ?>" class="kd-back">← Kembali ke Ajukan Permohonan</a>
        <div class="form-card">
          <div class="form-header"><div>
            <h2 class="form-title">Ajukan Konsultasi Data</h2>
            <p class="helper">Minta operator kecamatan memeriksa data kependudukan atau pemutakhiran data seseorang.</p>
          </div></div>
          <p class="kd-privasi">Foto KTP dan data NIK hanya dapat dilihat oleh Anda dan operator kecamatan yang bertugas di wilayah terkait.</p>

          <form method="POST" action="<?= kd_h($actionUrl) ?>" enctype="multipart/form-data" class="space-y-4 form-ramah-hp" id="kdForm">
            <?= csrf_input() ?>
            <h3 class="f-section-title">Data Pemohon</h3>
            <div class="form-grid-2">
              <div><label class="field-label">Nama Pemohon</label><input type="text" class="input bg-gray-100" readonly value="<?= kd_h($akun['nama'] ?? '') ?>"></div>
              <div><label class="field-label">NIK Pemohon</label><input type="text" class="input bg-gray-100" readonly value="<?= kd_h($akun['nik'] ?? '') ?>"></div>
              <div><label class="field-label">No HP</label><input type="text" class="input bg-gray-100" readonly value="<?= kd_h($akun['no_hp'] ?? '') ?>"></div>
              <div><label class="field-label">Email</label><input type="email" class="input bg-gray-100" readonly value="<?= kd_h($akun['email'] ?? '') ?>"></div>
            </div>
            <p class="helper">Data pemohon diambil dari akun Anda. Ubah lewat menu Profil bila ada yang salah.</p>

            <h3 class="f-section-title">Data yang Dicek</h3>
            <p class="helper">Jika ingin mengecek lebih dari satu orang, tekan <strong>Tambah Data yang Dicek</strong> (maksimal <?= KD_MAX_DICEK ?> data).</p>
            <div id="kdDicekWadah" data-maks="<?= KD_MAX_DICEK ?>">
              <?php foreach (array_slice($oldDicek, 0, KD_MAX_DICEK) as $i => $row) $renderDicek($row, $i + 1); ?>
            </div>
            <template id="kdDicekTemplate"><?php $renderDicek(['nama' => '', 'nik' => ''], null); ?></template>
            <button type="button" id="kdTambahDicek" class="btn-secondary">+ Tambah Data yang Dicek</button>

            <h3 class="f-section-title">Kecamatan &amp; Desa</h3>
            <div class="form-grid-2">
              <?php if ($isAdd): ?>
                <div><label class="field-label">Kecamatan</label><input type="text" class="input bg-gray-100" readonly value="<?= kd_h($wilayahPetugas['nama_kecamatan'] ?? '') ?>"></div>
                <div><label class="field-label">Desa</label><input type="text" class="input bg-gray-100" readonly value="<?= kd_h($wilayahPetugas['nama_desa'] ?? '') ?>"></div>
              <?php else: ?>
                <div>
                  <label class="field-label" for="kecamatanSelect">Kecamatan <span style="color:red">*</span></label>
                  <select name="id_kecamatan" id="kecamatanSelect" required class="select">
                    <option value="">-- Pilih Kecamatan --</option>
                    <?php foreach ($kecamatanList as $row): ?>
                      <option value="<?= (int) $row['id'] ?>"<?= (int) ($old['id_kecamatan'] ?? 0) === (int) $row['id'] ? ' selected' : '' ?>><?= kd_h($row['nama_kecamatan']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div>
                  <label class="field-label" for="desaSelect">Desa <span style="color:red">*</span></label>
                  <select name="id_desa" id="desaSelect" required class="select">
                    <option value="">-- Pilih Desa --</option>
                    <?php foreach ($desaList as $row): ?>
                      <option value="<?= (int) $row['id'] ?>"<?= (int) ($old['id_desa'] ?? 0) === (int) $row['id'] ? ' selected' : '' ?>><?= kd_h($row['nama_desa']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              <?php endif; ?>
            </div>

            <h3 class="f-section-title">Keterangan</h3>
            <div>
              <label class="field-label" for="kdKeterangan">Jelaskan data yang ingin dicek atau dimutakhirkan <span style="color:red">*</span></label>
              <textarea id="kdKeterangan" name="keterangan" class="input" rows="5" maxlength="1000" required><?= kd_h($old['keterangan'] ?? '') ?></textarea>
              <p class="helper">Maksimal 1000 karakter.</p>
            </div>

            <h3 class="f-section-title">Foto &amp; Dokumen</h3>
            <div class="f-doc-group">
              <h4 class="f-doc-group__judul">Foto Pemohon Memegang KTP <span style="color:red">*</span></h4>
              <div class="file-input-group">
                <div class="file-wrapper">
                  <label class="file-label" for="kdFoto">Pilih Foto</label>
                  <span class="file-name">Belum ada file dipilih</span>
                  <input type="file" id="kdFoto" name="foto_ktp[]" accept="image/jpeg,image/png,.jpg,.jpeg,.png" class="file-input">
                </div>
                <div class="file-size-warning">Wajib. Foto diri Anda sambil memegang KTP; JPG atau PNG, maksimal 5 MB.</div>
              </div>
            </div>
            <div class="f-doc-group f-doc-group--opsional">
              <h4 class="f-doc-group__judul">Dokumen Pendukung (Opsional)</h4>
              <div id="kdDokumenWadah" data-maks="<?= KD_MAX_DOKUMEN_PEMOHON ?>">
                <?php $renderDokumen(false, 'kdDokumen1'); ?>
              </div>
              <!-- Isi <template> tidak ikut terkirim; disalin ke wadah saat tombol Tambah ditekan. -->
              <template id="kdDokumenTemplate"><?php $renderDokumen(true); ?></template>
              <button type="button" class="btn-secondary mt-2" id="kdTambahDokumen">+ Tambah Dokumen</button>
              <p class="helper">Unggah satu per satu, maksimal <?= KD_MAX_DOKUMEN_PEMOHON ?> dokumen.</p>
            </div>

            <div class="flex justify-between items-center mt-6 pt-4 border-t">
              <button type="submit" class="btn-primary">Kirim Konsultasi</button>
            </div>
          </form>
        </div>

      <?php else: ?>
        <div class="kd-card">
          <h2>Konsultasi Saya</h2>
          <a href="<?= kd_h(kd_form_page($kdVariant)) ?>" class="btn-primary kd-new">+ Ajukan Konsultasi Baru</a>
          <?php if (! $cases): ?>
            <p class="kd-empty">Belum ada konsultasi yang dikirim.</p>
          <?php else: ?>
            <div class="kd-list">
              <?php foreach ($cases as $case): ?>
                <a href="?kode=<?= kd_h(rawurlencode((string) $case['kode_konsultasi'])) ?>">
                  <div><strong><?= kd_h(kd_dicek_ringkas($case)) ?></strong><small><?= kd_h($case['kode_konsultasi']) ?> · <?= kd_h(kd_format_datetime($case['created_at'])) ?></small></div>
                  <span class="kd-status <?= kd_h($case['status']) ?>"><?= kd_h(kd_status_label((string) $case['status'])) ?></span>
                </a>
              <?php endforeach; ?>
            </div>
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

  const form = document.getElementById('kdForm');
  if (!form) return;

  form.addEventListener('change', function (event) {
    const input = event.target;
    if (input.type !== 'file') return;
    const nameSpan = input.closest('.file-wrapper').querySelector('.file-name');
    nameSpan.textContent = input.files.length === 0 ? 'Belum ada file dipilih' : input.files[0].name;
  });

  // Kartu data yang dicek: tambah dari <template>, hapus, lalu nomori ulang.
  const dicekWadah = document.getElementById('kdDicekWadah');
  const tambahDicek = document.getElementById('kdTambahDicek');
  const maksDicek = parseInt(dicekWadah.dataset.maks, 10) || 10;
  const segarkanDicek = function () {
    const kartu = dicekWadah.querySelectorAll('.kd-dicek-card');
    kartu.forEach(function (item, i) {
      item.querySelector('.kd-dicek-nomor').textContent = 'Data ke-' + (i + 1);
      item.querySelector('.kd-dicek-hapus').hidden = kartu.length === 1;
    });
    tambahDicek.hidden = kartu.length >= maksDicek;
  };
  tambahDicek.addEventListener('click', function () {
    if (dicekWadah.querySelectorAll('.kd-dicek-card').length >= maksDicek) return;
    const kartu = document.getElementById('kdDicekTemplate').content.firstElementChild.cloneNode(true);
    dicekWadah.appendChild(kartu);
    segarkanDicek();
    kartu.querySelector('input').focus();
  });
  dicekWadah.addEventListener('click', function (event) {
    const hapus = event.target.closest('.kd-dicek-hapus');
    if (hapus) { hapus.closest('.kd-dicek-card').remove(); segarkanDicek(); }
  });
  segarkanDicek();

  // Dokumen pendukung satu per satu (pola form layanan): tambah slot dari <template>, hapus per slot.
  const dokumenWadah = document.getElementById('kdDokumenWadah');
  const tambahDokumen = document.getElementById('kdTambahDokumen');
  const maksDokumen = parseInt(dokumenWadah.dataset.maks, 10) || 5;
  const segarkanDokumen = function () {
    tambahDokumen.hidden = dokumenWadah.querySelectorAll('.file-input-group').length >= maksDokumen;
  };
  let slotDokumen = 1;
  tambahDokumen.addEventListener('click', function () {
    if (dokumenWadah.querySelectorAll('.file-input-group').length >= maksDokumen) return;
    slotDokumen++;
    const slot = document.getElementById('kdDokumenTemplate').content.firstElementChild.cloneNode(true);
    slot.querySelector('input[type="file"]').id = 'kdDokumen' + slotDokumen;
    slot.querySelector('.file-label').htmlFor = 'kdDokumen' + slotDokumen;
    dokumenWadah.appendChild(slot);
    segarkanDokumen();
  });
  dokumenWadah.addEventListener('click', function (event) {
    const hapus = event.target.closest('.btn-remove');
    if (hapus) { hapus.closest('.file-input-group').remove(); segarkanDokumen(); }
  });

  form.addEventListener('submit', function (event) {
    const errors = [];
    const nikTerpakai = {};
    dicekWadah.querySelectorAll('input[name="nik_dicek[]"]').forEach(function (input, i) {
      const nik = input.value.trim();
      if (!/^[0-9]{16}$/.test(nik)) errors.push('Data ke-' + (i + 1) + ': NIK harus 16 digit angka.');
      else if (nikTerpakai[nik]) errors.push('Data ke-' + (i + 1) + ': NIK sama dengan data ke-' + nikTerpakai[nik] + '.');
      else nikTerpakai[nik] = i + 1;
    });
    if (!document.getElementById('kdFoto').files.length) errors.push('Foto pemohon memegang KTP wajib diunggah.');
    if (errors.length) {
      event.preventDefault();
      event.stopImmediatePropagation();
      alert('Perbaiki kesalahan berikut:\n• ' + errors.join('\n• '));
    }
  }, true);

  const kecamatan = document.getElementById('kecamatanSelect');
  const desa = document.getElementById('desaSelect');
  if (kecamatan && desa) {
    kecamatan.addEventListener('change', function () {
      desa.innerHTML = "<option value=''>-- Pilih Desa --</option>";
      if (this.value === '') return;
      fetch('get_desa.php?id_kecamatan=' + encodeURIComponent(this.value))
        .then(function (response) { return response.text(); })
        .then(function (html) { desa.innerHTML += html; })
        .catch(function () {});
    });
  }
});
</script>
<script src="../assets/js/stable-upload.js?v=20260821-2"></script>
<?php include __DIR__.($isAdd ? '/petugas_desa_mobile_bottom_nav.php' : '/mobile_bottom_nav.php'); ?>
</body>
</html>
