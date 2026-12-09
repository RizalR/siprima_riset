<?php

declare(strict_types=1);

// Form laporan SIP MANTAP: dipakai sip_mantap_ajukan.php (LINE) dan petugas_desa_sip_mantap_ajukan.php (ADD).
// Bukan entry point: guard session/role/jam layanan/aktivasi ada di file pemanggil.
// Daftar + detail laporan ada di sip_mantap_status_halaman.php.
if (! isset($koneksi, $smUserId, $smVariant) || $smUserId <= 0) {
    http_response_code(403);
    exit('Akses ditolak.');
}

$isAdd = $smVariant === 'add';
$actionUrl = ($isAdd ? 'petugas_desa_' : '').'sip_mantap_action.php';
$ajukanUrl = $isAdd ? 'petugas_desa_ajukan_permohonan.php' : 'ajukan_permohonan.php';
$flash = sm_take_flash();
$old = is_array($flash['old'] ?? null) ? $flash['old'] : [];
$akun = kd_akun_pemohon($koneksi, $smUserId);
$oldValue = static fn (string $key): string => kd_h($old[$key] ?? '');

// ADD: wilayah terkunci pada penugasan. LINE: dipilih pelapor.
$wilayahPetugas = $isAdd ? kd_wilayah_petugas_desa($koneksi, $smUserId) : null;
$kecamatanList = [];
$desaList = [];
if (! $isAdd) {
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
$renderSlot = static function (string $field, bool $wajib, bool $hapus = false, string $id = ''): void { ?>
                <div class="file-input-group">
                  <div class="file-wrapper">
                    <label class="file-label"<?= $id !== '' ? ' for="'.kd_h($id).'"' : '' ?>>Pilih Foto</label>
                    <span class="file-name">Belum ada file dipilih</span>
                    <input type="file"<?= $id !== '' ? ' id="'.kd_h($id).'"' : '' ?> name="<?= kd_h($field) ?>[]" accept="image/jpeg,image/png,.jpg,.jpeg,.png" class="file-input"<?= $wajib ? ' data-wajib="1"' : '' ?>>
                  </div>
                  <div class="file-size-warning"><?= $wajib ? 'Wajib. ' : 'Opsional. ' ?>Foto JPG atau PNG, maksimal 5 MB.</div>
                  <?php if ($hapus): ?><button type="button" class="btn-remove">Hapus</button><?php endif; ?>
                </div>
<?php };
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SIP MANTAP<?= $isAdd ? ' (Petugas Desa)' : '' ?> - ST PRIMA</title>
  <link rel="icon" type="image/png" href="../assets/sip-mantap-192.png">
<?php if ($isAdd): ?>
  <link rel="stylesheet" href="css/petugas_desa_kk.css">
  <link rel="stylesheet" href="css/petugas_desa_shell.css?v=20260825-1">
<?php else: ?>
  <link rel="stylesheet" href="css/kk.css">
  <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
  <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
<?php endif; ?>
  <link rel="stylesheet" href="css/konsultasi_data.css?v=20261025-1">
  <link rel="stylesheet" href="css/sip_mantap.css?v=20261209-1">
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
          render_petugas_desa_header_brand('SIP MANTAP', $wilayahPetugas ? 'Petugas Desa - '.$wilayahPetugas['nama_kecamatan'].' / '.$wilayahPetugas['nama_desa'] : 'Petugas Desa');
      } else {
          require_once __DIR__.'/user_header_brand.php';
          render_user_header_brand('SIP MANTAP');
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

        <a href="<?= kd_h($ajukanUrl) ?>" class="kd-back">← Kembali ke Ajukan Permohonan</a>
        <div class="form-card">
          <div class="form-header sm-judul"><img class="sm-logo" src="../assets/sip-mantap-192.png" alt="" width="56" height="56"><div>
            <h2 class="form-title">Laporan SIP MANTAP</h2>
            <p class="helper">Sistem Pelayanan Masyarakat Rentan Administrasi Kependudukan. Laporkan warga disabilitas, lansia, ODGJ, atau sakit keras yang tidak bisa datang ke kantor dan belum memiliki dokumen kependudukan. Petugas akan melakukan pelayanan jemput bola.</p>
          </div></div>
          <p class="kd-privasi">Data dan foto hanya dapat dilihat oleh Anda dan operator kecamatan yang bertugas di wilayah terkait.</p>

          <form method="POST" action="<?= kd_h($actionUrl) ?>" enctype="multipart/form-data" class="space-y-4 form-ramah-hp" id="smForm">
            <?= csrf_input() ?>
            <h3 class="f-section-title">Data Pelapor</h3>
            <div class="form-grid-2">
              <div><label class="field-label">Nama Pelapor</label><input type="text" class="input bg-gray-100" readonly value="<?= kd_h($akun['nama'] ?? '') ?>"></div>
              <div><label class="field-label">No HP Pelapor</label><input type="text" class="input bg-gray-100" readonly value="<?= kd_h($akun['no_hp'] ?? '') ?>"></div>
            </div>
            <p class="helper">Data pelapor diambil dari akun Anda.</p>

            <h3 class="f-section-title">Data Warga yang Dilaporkan</h3>
            <div class="form-grid-2">
              <div>
                <label class="field-label" for="smNama">Nama lengkap <span style="color:red">*</span></label>
                <input type="text" id="smNama" name="nama" class="input" maxlength="100" required autocomplete="off" value="<?= $oldValue('nama') ?>">
              </div>
              <div>
                <label class="field-label" for="smNik">NIK (opsional)</label>
                <input type="text" id="smNik" name="nik" class="input" inputmode="numeric" pattern="[0-9]{16}" maxlength="16" autocomplete="off" value="<?= $oldValue('nik') ?>">
                <p class="helper">16 digit. Kosongkan bila belum punya atau tidak diketahui.</p>
              </div>
              <div>
                <label class="field-label" for="smTempatLahir">Tempat lahir <span style="color:red">*</span></label>
                <input type="text" id="smTempatLahir" name="tempat_lahir" class="input" maxlength="100" required value="<?= $oldValue('tempat_lahir') ?>">
              </div>
              <div>
                <label class="field-label" for="smTanggalLahir">Tanggal lahir <span style="color:red">*</span></label>
                <input type="date" id="smTanggalLahir" name="tanggal_lahir" class="input" required min="1900-01-01" max="<?= kd_h((new DateTimeImmutable('now', new DateTimeZone('Asia/Makassar')))->format('Y-m-d')) ?>" value="<?= $oldValue('tanggal_lahir') ?>">
              </div>
              <div>
                <label class="field-label" for="smKategori">Kategori <span style="color:red">*</span></label>
                <select id="smKategori" name="kategori" class="select" required>
                  <option value="">-- Pilih Kategori --</option>
                  <?php foreach (sm_kategori() as $value => $label): ?>
                    <option value="<?= kd_h($value) ?>"<?= ($old['kategori'] ?? '') === $value ? ' selected' : '' ?>><?= kd_h($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>

            <h3 class="f-section-title">Lokasi</h3>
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
            <div>
              <label class="field-label" for="smAlamat">Alamat lengkap / patokan rumah <span style="color:red">*</span></label>
              <textarea id="smAlamat" name="alamat" class="input" rows="3" maxlength="<?= SM_MAX_ALAMAT ?>" required placeholder="Dusun, RT/RW, nama jalan, dan patokan rumah"><?= $oldValue('alamat') ?></textarea>
            </div>

            <h3 class="f-section-title">Data Wali</h3>
            <div class="form-grid-2">
              <div>
                <label class="field-label" for="smNamaWali">Nama wali <span style="color:red">*</span></label>
                <input type="text" id="smNamaWali" name="nama_wali" class="input" maxlength="100" required value="<?= $oldValue('nama_wali') ?>">
              </div>
              <div>
                <label class="field-label" for="smHpWali">No HP wali <span style="color:red">*</span></label>
                <input type="tel" id="smHpWali" name="hp_wali" class="input" inputmode="tel" maxlength="20" required placeholder="081234567890" value="<?= $oldValue('hp_wali') ?>">
              </div>
            </div>

            <h3 class="f-section-title">Keterangan</h3>
            <div>
              <label class="field-label" for="smKeterangan">Jelaskan kondisi warga dan dokumen yang belum dimiliki <span style="color:red">*</span></label>
              <textarea id="smKeterangan" name="keterangan" class="input" rows="5" maxlength="<?= SM_MAX_KETERANGAN ?>" required><?= $oldValue('keterangan') ?></textarea>
              <p class="helper">Maksimal <?= SM_MAX_KETERANGAN ?> karakter.</p>
            </div>

            <h3 class="f-section-title">Foto &amp; Dokumen</h3>
            <p class="helper">Semua berkas berupa foto (JPG atau PNG). Dokumen kertas cukup difoto dengan jelas.</p>
            <?php foreach (sm_slot_berkas() as $field => [$label, $wajib, $maks]): ?>
              <?php if ($field === 'lainnya') continue; ?>
              <div class="f-doc-group<?= $wajib ? '' : ' f-doc-group--opsional' ?>">
                <h4 class="f-doc-group__judul"><?= kd_h($label) ?><?= $wajib ? ' <span style="color:red">*</span>' : ' (Opsional)' ?></h4>
                <?php $renderSlot($field, $wajib, false, 'sm_'.$field); ?>
              </div>
            <?php endforeach; ?>
            <div class="f-doc-group f-doc-group--opsional">
              <h4 class="f-doc-group__judul">Dokumen Tambahan (Opsional)</h4>
              <div id="smLainnyaWadah" data-maks="<?= (int) sm_slot_berkas()['lainnya'][2] ?>">
                <?php $renderSlot('lainnya', false, false, 'smLainnya1'); ?>
              </div>
              <!-- Isi <template> tidak ikut terkirim; disalin ke wadah saat tombol Tambah ditekan. -->
              <template id="smLainnyaTemplate"><?php $renderSlot('lainnya', false, true); ?></template>
              <button type="button" class="btn-secondary mt-2" id="smTambahLainnya">+ Tambah Dokumen</button>
              <p class="helper">Unggah satu per satu, maksimal <?= (int) sm_slot_berkas()['lainnya'][2] ?> foto.</p>
            </div>

            <div class="flex justify-between items-center mt-6 pt-4 border-t">
              <button type="submit" class="btn-primary">Kirim Laporan</button>
            </div>
          </form>
        </div>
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

  const form = document.getElementById('smForm');
  if (!form) return;

  form.addEventListener('change', function (event) {
    const input = event.target;
    if (input.type !== 'file') return;
    const nameSpan = input.closest('.file-wrapper').querySelector('.file-name');
    nameSpan.textContent = input.files.length === 0 ? 'Belum ada file dipilih' : input.files[0].name;
  });

  // Dokumen tambahan satu per satu: tambah slot dari <template>, hapus per slot.
  const wadah = document.getElementById('smLainnyaWadah');
  const tambah = document.getElementById('smTambahLainnya');
  const maks = parseInt(wadah.dataset.maks, 10) || 5;
  const segarkan = function () { tambah.hidden = wadah.querySelectorAll('.file-input-group').length >= maks; };
  let slot = 1;
  tambah.addEventListener('click', function () {
    if (wadah.querySelectorAll('.file-input-group').length >= maks) return;
    slot++;
    const baru = document.getElementById('smLainnyaTemplate').content.firstElementChild.cloneNode(true);
    baru.querySelector('input[type="file"]').id = 'smLainnya' + slot;
    baru.querySelector('.file-label').htmlFor = 'smLainnya' + slot;
    wadah.appendChild(baru);
    segarkan();
  });
  wadah.addEventListener('click', function (event) {
    const hapus = event.target.closest('.btn-remove');
    if (hapus) { hapus.closest('.file-input-group').remove(); segarkan(); }
  });

  form.addEventListener('submit', function (event) {
    const errors = [];
    const nik = document.getElementById('smNik').value.trim();
    if (nik !== '' && !/^[0-9]{16}$/.test(nik)) errors.push('NIK harus 16 digit angka (kosongkan bila belum punya).');
    const hp = document.getElementById('smHpWali').value.replace(/[\s.-]+/g, '');
    if (!/^(?:\+62|62|0)8[0-9]{7,12}$/.test(hp)) errors.push('No HP wali tidak valid (contoh: 081234567890).');
    form.querySelectorAll('input[type="file"][data-wajib]').forEach(function (input) {
      if (!input.files.length) errors.push(input.closest('.f-doc-group').querySelector('.f-doc-group__judul').textContent.replace('*', '').trim() + ' wajib diunggah.');
    });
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
<script src="../assets/js/stable-upload.js?v=20261025-1"></script>
<?php include __DIR__.($isAdd ? '/petugas_desa_mobile_bottom_nav.php' : '/mobile_bottom_nav.php'); ?>
</body>
</html>
