<?php
require_once '../error_handler.php';
require_once __DIR__ . '/upload_compat.php';
include '../../app/middleware/user_only.php';
service_hours_guard_submission();
include '../../app/config/koneksi.php';
require_once __DIR__ . '/status_history_helper.php';
require_once __DIR__ . '/../functions/document_token.php';
require_once __DIR__ . '/../functions/cetak_ktp.php';
require_once __DIR__ . '/../functions/antrian_permohonan.php';

if (!isset($_SESSION['id_user']) || empty($_SESSION['id_user'])) {
    header('Location: ../login.php?error=session_expired');
    exit;
}

$user_id = (int)$_SESSION['id_user'];
$permohonan_id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
if ($permohonan_id <= 0) {
    header('Location: status_permohonan.php?error=not_found');
    exit;
}

// Batas akses horizontal: permohonan hanya bisa dibuka pemiliknya sendiri.
$stmt = $koneksi->prepare("SELECT id, nama_pemohon, nik_pemohon, nama_kecamatan, nama_desa,
    jenis_permohonan, satu_kk, nama_pemilik, nik_pemilik, daftar_pemilik, keterangan, dokumen, status, alasan, nama_folder,
    metode_pengambilan, alamat_pengiriman, no_hp_penerima, bukti_kurir, bukti_ktp_lama
    FROM tb_cetak_ktp WHERE id = ? AND id_user = ?");
$stmt->bind_param('ii', $permohonan_id, $user_id);
$stmt->execute();
$permohonan = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$permohonan) {
    header('Location: status_permohonan.php?error=not_found');
    exit;
}
if (!in_array(strtolower((string)$permohonan['status']), ['diajukan', 'ditolak'], true)) {
    header('Location: status_permohonan.php?error=cannot_edit');
    exit;
}

$jenis = siprima_cetak_ktp_jenis_normalize($permohonan['jenis_permohonan'] ?? null);
$milik_sendiri = $jenis === 'milik_sendiri';
// Pemohon umum: KTP milik sendiri selalu atas nama pemegang akun (orang pertama terkunci).
$kunci_pemilik = $milik_sendiri;
// Mode 1 KK (milik sendiri bersama anggota, atau mewakili anggota 1 KK tanpa surat kuasa) tetap seperti saat diajukan.
$satu_kk = !empty($permohonan['satu_kk']);
$hanya_akun = $milik_sendiri && !$satu_kk; // pemilik = pemegang akun, isian POST diabaikan
$banyak = !$hanya_akun;
$dokumen_data = json_decode((string)$permohonan['dokumen'], true);
$dokumen_data = siprima_cetak_ktp_normalisasi_dokumen(is_array($dokumen_data) ? $dokumen_data : []);
$daftar_tersimpan = siprima_cetak_ktp_daftar_dari_baris($permohonan);

$su = $koneksi->prepare("SELECT nama, nik FROM tb_users WHERE id = ?");
$su->bind_param('i', $user_id);
$su->execute();
$data_user = $su->get_result()->fetch_assoc() ?: [];
$su->close();
$akun = ['nama' => trim((string)($data_user['nama'] ?? '')), 'nik' => trim((string)($data_user['nik'] ?? ''))];

$errors = [];
$daftar_awal = $daftar_tersimpan;
$asal_awal = array_keys($daftar_tersimpan);
$keterangan_form = (string)($permohonan['keterangan'] ?? '');

function esc($string) {
    return htmlspecialchars((string)($string ?? ''), ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $keterangan = trim((string)($_POST['keterangan'] ?? ''));
    $keterangan_form = $keterangan;
    $errors = siprima_cetak_ktp_pemilik_validasi($_POST, $akun, $kunci_pemilik, $hanya_akun, $daftar_pemilik, true);
    $errors = array_merge($errors, siprima_cetak_ktp_validasi_keterangan($keterangan));
    $errors = array_merge($errors, siprima_cetak_ktp_validasi_pengambilan_form($_POST, $daftar_pemilik ?? [], $pilihan));

    // pemilik_asal[] sejajar dengan kartu: indeks pemilik di data tersimpan ('' = kartu baru).
    $asal_post = $hanya_akun ? ['0'] : array_map('strval', array_values(is_array($_POST['pemilik_asal'] ?? null) ? $_POST['pemilik_asal'] : []));
    if (!$errors && count($asal_post) !== count($daftar_pemilik)) $errors[] = 'Data pemilik KTP-el tidak terkirim lengkap. Muat ulang halaman lalu coba lagi.';

    // nama_folder berasal dari DB, tetapi tetap dicek agar unggahan tidak pernah keluar dari uploads/ktp_el/.
    $folder_name = (string)($permohonan['nama_folder'] ?? '');
    if ($folder_name === '' || basename($folder_name) !== $folder_name) {
        $errors[] = 'Folder dokumen permohonan tidak valid. Hubungi admin.';
    }
    $folder_path = __DIR__ . '/uploads/ktp_el/' . $folder_name . '/';

    $unggahan = [];
    $dokumen_baru = [];
    $dipertahankan = [];
    if (empty($errors)) {
        // Unggahan baru dulu: berkas yang diganti menggugurkan berkas lama dengan tipe & pemilik sama.
        $doc_types = isset($_POST['doc_type']) && is_array($_POST['doc_type']) ? $_POST['doc_type'] : [];
        $doc_owners = isset($_POST['doc_owner']) && is_array($_POST['doc_owner']) ? $_POST['doc_owner'] : [];
        $unggahan = siprima_cetak_ktp_simpan_unggahan($jenis, $satu_kk, count($daftar_pemilik), $doc_types, $doc_owners, $folder_path, 'uploads/ktp_el/' . $folder_name . '/', $errors, 'line', array_column($daftar_pemilik, 'alasan'));
    }
    if (empty($errors)) {
        $diganti = [];
        foreach ($unggahan as $u) {
            if (($u['type'] ?? '') !== 'lainnya') $diganti[($u['type'] ?? '') . '|' . (isset($u['owner']) ? (int)$u['owner'] : '')] = true;
        }
        $minta = array_map('intval', isset($_POST['existing_docs']) && is_array($_POST['existing_docs']) ? $_POST['existing_docs'] : []);
        foreach (array_unique($minta) as $idx) {
            if (!isset($dokumen_data[$idx]) || !is_array($dokumen_data[$idx])) continue;
            $doc = $dokumen_data[$idx];
            if (isset($doc['owner'])) {
                // Pemilik dipetakan ke posisi barunya; pemilik yang dihapus ikut menggugurkan berkasnya.
                $baru = array_search((string)(int)$doc['owner'], $asal_post, true);
                if ($baru === false) continue;
                $doc['owner'] = (int)$baru;
            }
            if (isset($diganti[($doc['type'] ?? '') . '|' . (isset($doc['owner']) ? (int)$doc['owner'] : '')])) continue;
            $dipertahankan[] = $idx;
            $dokumen_baru[] = $doc;
        }
        $dokumen_baru = array_merge($dokumen_baru, $unggahan);
        $kurang = siprima_cetak_ktp_dokumen_kurang($jenis, $satu_kk, count($daftar_pemilik), $dokumen_baru, 'line', array_column($daftar_pemilik, 'alasan'));
        if ($kurang) $errors[] = 'Dokumen wajib belum ada: ' . implode('; ', $kurang);
    }

    if (empty($errors)) {
        $dokumen_json = json_encode(array_values($dokumen_baru));
        $daftar_json = json_encode($daftar_pemilik, JSON_UNESCAPED_UNICODE);
        $nama_pemilik = (string)$daftar_pemilik[0]['nama'];
        $nik_pemilik = (string)$daftar_pemilik[0]['nik'];
        $stmt = $koneksi->prepare("UPDATE tb_cetak_ktp SET
            nama_pemilik = ?, nik_pemilik = ?, daftar_pemilik = ?, keterangan = ?, dokumen = ?,
            status = 'diajukan', alasan = NULL,
            metode_pengambilan = ?, alamat_pengiriman = ?, no_hp_penerima = ?,
            kurir = NULL, bukti_kurir = NULL, bukti_ktp_lama = NULL, kurir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_oleh = NULL,
            resubmitted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND id_user = ?");
        if (!$stmt) {
            error_log('Cetak KTP update prepare error: ' . $koneksi->error);
            $errors[] = 'Terjadi gangguan sistem saat memperbarui permohonan. Silakan coba lagi.';
        } else {
            $stmt->bind_param('ssssssssii', $nama_pemilik, $nik_pemilik, $daftar_json, $keterangan, $dokumen_json,
                $pilihan['metode'], $pilihan['alamat'], $pilihan['no_hp'], $permohonan_id, $user_id);
            if ($stmt->execute()) {
                logPermohonanStatusHistory($koneksi, 'tb_cetak_ktp', $permohonan_id, 'diajukan', null,
                    $user_id, (string)($_SESSION['role'] ?? 'user'), 'resubmit');
                // Konfirmasi hadir/kurir berlaku untuk pengajuan sebelumnya; screenshot pesanan lama dibuang.
                foreach (['bukti_kurir', 'bukti_ktp_lama'] as $kolom_bukti) {
                    if (!empty($permohonan[$kolom_bukti]) && is_file(__DIR__ . '/' . $permohonan[$kolom_bukti])) {
                        @unlink(__DIR__ . '/' . $permohonan[$kolom_bukti]);
                    }
                }
                // Hapus file lama yang tidak dipertahankan.
                foreach ($dokumen_data as $index => $doc) {
                    if (!in_array((int)$index, $dipertahankan, true)
                        && isset($doc['path']) && file_exists(__DIR__ . '/' . $doc['path'])) {
                        @unlink(__DIR__ . '/' . $doc['path']);
                    }
                }
                $_SESSION['success_message'] = 'Permohonan ' . CETAK_KTP_LABEL_LAYANAN . ' berhasil diperbarui dan diajukan kembali!' . antrianPermohonanPesanNomor($koneksi, 'ktp', $permohonan_id);
                header('Location: status_permohonan.php');
                exit;
            }
            error_log('Cetak KTP update execute error: ' . $stmt->error);
            $errors[] = 'Data belum dapat disimpan. Periksa kembali isian Anda lalu coba lagi.';
            $stmt->close();
        }
    }

    // Unggahan baru dibuang jika perubahan gagal disimpan; dokumen lama tetap utuh.
    foreach ($unggahan as $doc) {
        @unlink(__DIR__ . '/' . $doc['path']);
    }

    // Tampilkan kembali isian terakhir: kartu dari POST, berkas lama mengikuti pemilik asalnya.
    if (is_array($_POST['pemilik_nama'] ?? null) && is_array($_POST['pemilik_nik'] ?? null) && !$hanya_akun) {
        $niks = array_values($_POST['pemilik_nik']);
        $asals = array_map('strval', array_values(is_array($_POST['pemilik_asal'] ?? null) ? $_POST['pemilik_asal'] : []));
        $daftar_awal = [];
        $asal_awal = [];
        foreach (array_values($_POST['pemilik_nama']) as $i => $n) {
            $daftar_awal[] = ['nama' => is_string($n) ? $n : '', 'nik' => is_string($niks[$i] ?? null) ? $niks[$i] : ''] + siprima_cetak_ktp_isian_tambahan($_POST, $i);
            $asal_awal[] = preg_match('/^[0-9]{1,2}$/D', $asals[$i] ?? '') === 1 ? (int)$asals[$i] : null;
        }
        $daftar_awal = array_slice($daftar_awal, 0, CETAK_KTP_MAKS_PEMILIK);
    }
}
if ($kunci_pemilik) {
    $tambahan = $_SERVER['REQUEST_METHOD'] === 'POST'
        ? siprima_cetak_ktp_isian_tambahan($_POST, 0)
        : array_intersect_key($daftar_awal[0] ?? [], ['alasan' => 1, 'ganti_foto' => 1]);
    $daftar_awal[0] = $akun + $tambahan;
}

$link_f107 = $milik_sendiri ? '' : siprima_cetak_ktp_link_f107($koneksi);
$url_dokumen = static fn(string $path): ?string => siprima_document_token_url(__DIR__, $path);
$grup_dokumen = siprima_cetak_ktp_dokumen_per_pemilik($dokumen_data);
// Mode 1 KK: kartu anggota hanya berisi KTP/Suket; selfie pemohon ada di Dokumen Bersama.
$per_orang = siprima_cetak_ktp_dokumen_per_orang($jenis, $satu_kk);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Edit <?= esc(CETAK_KTP_LABEL_LAYANAN) ?></title>
  <link rel="stylesheet" href="css/edit_permohonan_akta_kelahiran.css">
  <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
  <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
  <link rel="stylesheet" href="../assets/css/form-kit.css?v=20261017-2">
</head>
<body class="tema-form tema-line">

  <div class="layout">
    <?php include __DIR__ . '/user_sidebar.php'; ?>

    <div class="menu-toggle">☰</div>

    <main class="main">
      <header class="header user-general-header">
        <?php
        require_once __DIR__ . '/user_header_brand.php';
        render_user_header_brand('Edit ' . CETAK_KTP_LABEL_LAYANAN);
        ?>
        <div class="user-info">
          Hai, <?= esc($_SESSION['nama'] ?? '') ?>
          <button class="logout" id="logoutBtn2">Logout</button>
        </div>
      </header>

      <section class="content">
        <div class="form-card">
          <div class="form-header">
            <div>
              <h2 class="form-title">Perbaiki Permohonan <?= esc(CETAK_KTP_LABEL_LAYANAN) ?></h2>
              <p class="helper">Jenis: <strong><?= esc(siprima_cetak_ktp_jenis_label($jenis, $satu_kk)) ?></strong></p>
            </div>
          </div>

          <?php if (!empty($permohonan['alasan'])): ?>
            <div class="error-box">
              <p><strong>Alasan penolakan petugas:</strong></p>
              <p><?= esc($permohonan['alasan']) ?></p>
            </div>
          <?php endif; ?>

          <?php if (!empty($errors)): ?>
            <div class="error-box">
              <?php foreach ($errors as $err) echo '<p>' . esc($err) . '</p>'; ?>
              <p>Data teks tetap tersimpan. Demi keamanan browser, pilih ulang file yang disebut gagal di atas.</p>
            </div>
          <?php endif; ?>

          <form method="POST" enctype="multipart/form-data" class="form-ramah-hp" id="editCetakKtpForm">
<?php echo csrf_input(); ?>
            <input type="hidden" name="id" value="<?= (int)$permohonan_id ?>">

            <h3 class="f-section-title">Data Pemohon</h3>
            <div class="form-grid-2">
              <div>
                <label class="field-label">Nama Pemohon</label>
                <input type="text" value="<?= esc($permohonan['nama_pemohon']) ?>" readonly class="input bg-gray-100">
              </div>
              <div>
                <label class="field-label">NIK Pemohon</label>
                <input type="text" value="<?= esc($permohonan['nik_pemohon']) ?>" readonly class="input bg-gray-100">
              </div>
              <div>
                <label class="field-label">Kecamatan</label>
                <input type="text" value="<?= esc($permohonan['nama_kecamatan']) ?>" readonly class="input bg-gray-100">
              </div>
              <div>
                <label class="field-label">Desa</label>
                <input type="text" value="<?= esc($permohonan['nama_desa']) ?>" readonly class="input bg-gray-100">
              </div>
            </div>

            <h3 class="f-section-title">Pemilik KTP-el dan Dokumennya</h3>
            <p class="helper">Pada setiap pemilik, centang <strong>Pertahankan</strong> untuk memakai berkas lama, atau unggah berkas baru untuk menggantinya.</p>
            <?php if (!$milik_sendiri && $satu_kk): ?>
            <p class="helper">Pemilik KTP-el masih satu KK dengan Anda: tanpa surat kuasa. Setiap pemilik wajib foto KTP-el / Surat Keterangan Hilang; foto KK dan foto Anda memegang KTP-el Anda ada di Dokumen Bersama.</p>
            <?php elseif (!$milik_sendiri): ?>
            <p class="helper">
              Setiap pemilik wajib: foto KTP-el / Surat Keterangan Hilang, <strong>foto Surat Kuasa F-1.07</strong> miliknya sendiri, dan <strong>foto selfie Anda (pemohon) bersama pemilik KTP-el</strong> memegang surat kuasa tersebut.
              <?php if ($link_f107 !== ''): ?>Formulir F-1.07 dapat diunduh <a href="<?= esc($link_f107) ?>" target="_blank" rel="noopener noreferrer">di sini</a>, lalu isi dan tanda tangani di atas materai.<?php endif; ?>
            </p>
            <?php endif; ?>
            <div id="pemilikWadah" data-maks="<?= (int)CETAK_KTP_MAKS_PEMILIK ?>" data-kunci-pertama="<?= $kunci_pemilik ? '1' : '0' ?>">
              <?php foreach ($daftar_awal as $i => $p): ?>
                <?php
                $asal = $asal_awal[$i] ?? null;
                siprima_cetak_ktp_kartu_pemilik($p, $i + 1, [
                    'kunci' => $kunci_pemilik && $i === 0, 'edit' => true, 'urlFn' => $url_dokumen, 'per_orang' => $per_orang,
                    'asal' => $asal, 'dokumen' => $asal !== null ? ($grup_dokumen[$asal] ?? []) : [],
                ]);
                ?>
              <?php endforeach; ?>
            </div>
            <template id="pemilikTemplate"><?php siprima_cetak_ktp_kartu_pemilik(['nama' => '', 'nik' => ''], null, ['edit' => true, 'per_orang' => $per_orang]); ?></template>
            <?php if ($banyak): ?>
            <div id="bagianTambahPemilik">
              <button type="button" id="btnTambahPemilik" class="btn-secondary btn-tambah-pemilik">+ Tambah Anggota</button>
              <p id="pesanPemilik" class="helper" style="display:none; color:#b45309;"></p>
            </div>
            <?php endif; ?>

            <?php $bersama = siprima_cetak_ktp_dokumen_bersama($jenis, $satu_kk); ?>
            <?php if ($bersama): ?>
            <div class="f-doc-group">
              <h4 class="f-doc-group__judul"><i class="fas fa-file-signature"></i> Dokumen Bersama</h4>
              <?php foreach ($bersama as $type => $label): ?>
                <?php
                $ada = [];
                foreach ($grup_dokumen['bersama'] ?? [] as $i => $d) if (($d['type'] ?? '') === $type) $ada[$i] = $d;
                siprima_cetak_ktp_slot($type, $label, null, 'bersama_' . $type, true, $ada, $url_dokumen);
                ?>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php siprima_cetak_ktp_form_pengambilan([
                'metode' => is_string($_POST['metode_pengambilan'] ?? null) ? $_POST['metode_pengambilan'] : (string)($permohonan['metode_pengambilan'] ?? ''),
                'alamat' => is_string($_POST['alamat_pengiriman'] ?? null) ? $_POST['alamat_pengiriman'] : (string)($permohonan['alamat_pengiriman'] ?? ''),
                'no_hp' => is_string($_POST['no_hp_penerima'] ?? null) ? $_POST['no_hp_penerima'] : (string)($permohonan['no_hp_penerima'] ?? ''),
            ]); ?>

            <div>
              <label class="field-label" for="keteranganKtp">Keterangan (Opsional)</label>
              <textarea id="keteranganKtp" name="keterangan" class="input" rows="3" maxlength="255"><?= esc($keterangan_form) ?></textarea>
              <p class="helper">Maksimal 255 karakter. Jika alasan cetak adalah &ldquo;Lainnya&rdquo;, jelaskan di sini.</p>
            </div>

            <h3 class="f-section-title">Dokumen Pendukung Lainnya</h3>
            <div class="f-doc-group f-doc-group--opsional">
              <h4 class="f-doc-group__judul"><i class="fas fa-check-circle"></i> Dokumen Pendukung Lainnya (Opsional)</h4>
              <div id="opsionalUploadContainer">
                <?php
                $lainnya = [];
                foreach ($grup_dokumen['bersama'] ?? [] as $i => $d) if (($d['type'] ?? '') === 'lainnya') $lainnya[$i] = $d;
                siprima_cetak_ktp_slot('lainnya', 'Dokumen pendukung', null, 'lainnya_1', true, $lainnya, $url_dokumen);
                ?>
              </div>
              <template id="templateOpsional">
                <div class="file-input-group">
                  <input type="hidden" name="doc_type[]" value="lainnya">
                  <input type="hidden" name="doc_owner[]" value="">
                  <div class="file-wrapper">
                    <label class="file-label">Pilih File</label>
                    <span class="file-name">Belum ada file dipilih</span>
                    <input type="file" name="dokumen[]" accept="image/jpeg,image/png,.jpg,.jpeg,.png" class="file-input">
                  </div>
                  <div class="file-size-warning">Maksimal 5 MB per file (Opsional, dikompres otomatis)</div>
                  <button type="button" class="btn-remove">Hapus</button>
                </div>
              </template>
              <button type="button" class="btn-secondary mt-2" id="btnTambahOpsional">+ Tambah Dokumen Lainnya</button>
            </div>

            <div class="flex justify-between items-center mt-6 pt-4 border-t">
              <a href="status_permohonan.php" class="btn-secondary">Batal</a>
              <button type="submit" class="btn-primary">Simpan &amp; Ajukan Ulang</button>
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
  const MAX_FILE_SIZE = 1 * 1024 * 1024;

  document.addEventListener('DOMContentLoaded', function() {
    const menuToggle = document.querySelector('.menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    if (menuToggle && sidebar) {
      menuToggle.addEventListener('click', function() { sidebar.classList.toggle('open'); });
    }

    const logoutModal = document.getElementById('logoutModal');
    document.getElementById('logoutBtn2').addEventListener('click', function() { logoutModal.classList.add('show'); });
    document.getElementById('confirmLogout').addEventListener('click', () => window.location.href = '../logout.php');
    document.getElementById('cancelLogout').addEventListener('click', function() { logoutModal.classList.remove('show'); });

    document.getElementById('editCetakKtpForm').addEventListener('change', function(event) {
      const input = event.target;
      if (input.type !== 'file') return;
      const nameSpan = input.closest('.file-input-group').querySelector('.file-name');
      if (!input.files.length) {
        nameSpan.textContent = 'Belum ada file dipilih';
        return;
      }
      if (input.files[0].size > MAX_FILE_SIZE) {
        alert('File "' + input.files[0].name + '" belum berhasil dikompres, pilih ulang file tersebut');
        input.value = '';
        nameSpan.textContent = 'File terlalu besar, pilih file lain';
        return;
      }
      nameSpan.textContent = input.files[0].name;
    });

    let nomorOpsional = 1;
    const containerOpsional = document.getElementById('opsionalUploadContainer');
    document.getElementById('btnTambahOpsional').addEventListener('click', function() {
      nomorOpsional++;
      const slotBaru = document.getElementById('templateOpsional').content.firstElementChild.cloneNode(true);
      slotBaru.querySelector('input[type="file"]').id = 'fileOpsional' + nomorOpsional;
      slotBaru.querySelector('.file-label').htmlFor = 'fileOpsional' + nomorOpsional;
      containerOpsional.appendChild(slotBaru);
    });
    containerOpsional.addEventListener('click', function(event) {
      const tombolHapus = event.target.closest('.btn-remove');
      if (tombolHapus) tombolHapus.closest('.file-input-group').remove();
    });
  });

  // Dokumen wajib dihitung per pemilik dari berkas lama yang dicentang + berkas baru,
  // sama seperti pemeriksaan di sisi server (yang mengikat).
  document.getElementById('editCetakKtpForm').addEventListener('submit', function(e) {
    const kurang = [];
    const kartu = document.querySelectorAll('#pemilikWadah .pemilik-kartu');
    kartu.forEach(function(k, i) {
      k.querySelectorAll('.file-input-group[data-doc-type]').forEach(function(g) {
        const ada = g.querySelector('input[name="existing_docs[]"]:checked') || (g.querySelector('input[type="file"]').files.length > 0);
        if (!ada) kurang.push(g.querySelector('.field-label').textContent.trim() + (kartu.length > 1 ? ' (pemilik ke-' + (i + 1) + ')' : ''));
      });
    });
    document.querySelectorAll('.f-doc-group > .file-input-group[data-doc-type]').forEach(function(g) {
      if (g.dataset.docType === 'lainnya' || g.closest('.pemilik-kartu') || g.closest('#opsionalUploadContainer')) return;
      const ada = g.querySelector('input[name="existing_docs[]"]:checked') || (g.querySelector('input[type="file"]').files.length > 0);
      if (!ada) kurang.push(g.querySelector('.field-label').textContent.trim());
    });
    if (kurang.length > 0) {
      e.preventDefault();
      alert('Dokumen wajib belum ada:\n• ' + kurang.join('\n• '));
    }
  });
  </script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script src="../assets/js/cetak_ktp_pemilik.js?v=20261025-1"></script>
<?php include __DIR__ . '/mobile_bottom_nav.php'; ?>
</body>
</html>
