<?php
require_once '../error_handler.php';
require_once __DIR__ . '/upload_compat.php';
require_once __DIR__ . '/../functions/cetak_ktp.php';
require_once __DIR__ . '/../functions/antrian_permohonan.php';
include '../../app/middleware/user_only.php';
service_hours_guard_submission();
include '../../app/config/koneksi.php';

// Validasi session
if (!isset($_SESSION['id_user']) || empty($_SESSION['id_user'])) {
    header('Location: ../login.php?error=session_expired');
    exit;
}

$user_id = (int)$_SESSION['id_user'];

// Jenis wajib dipilih dari halaman pilihan; nilai tidak dikenal kembali ke pilihan.
$jenis_raw = $_POST['jenis'] ?? $_GET['jenis'] ?? null;
if (!is_string($jenis_raw) || !isset(siprima_cetak_ktp_jenis_options()[$jenis_raw])) {
    header('Location: ktp_pilih_jenis.php');
    exit;
}
$jenis = siprima_cetak_ktp_jenis_normalize($jenis_raw);
require_once __DIR__ . '/../../app/config/layanan_aktif.php';
layanan_aktif_guard('umum', 'cetak_ktp', $jenis);
$milik_sendiri = $jenis === 'milik_sendiri';
// Pemohon umum: KTP milik sendiri selalu atas nama pemegang akun (orang pertama terkunci) dan boleh
// ditambah anggota yang masih satu KK tanpa surat kuasa.
$kunci_pemilik = $milik_sendiri;
// Milik orang lain: boleh mewakili anggota yang masih 1 KK dengan pemohon tanpa surat kuasa.
$izin_satu_kk = true;

$stmt_user = $koneksi->prepare("SELECT nama, nik, no_hp, email FROM tb_users WHERE id = ?");
$stmt_user->bind_param("i", $user_id);
$stmt_user->execute();
$data_user = $stmt_user->get_result()->fetch_assoc();
$stmt_user->close();
if (!$data_user) {
    header('Location: ../login.php?error=user_not_found');
    exit;
}
$akun = ['nama' => trim((string)($data_user['nama'] ?? '')), 'nik' => trim((string)($data_user['nik'] ?? ''))];

$errors = [];
$selected_kecamatan = isset($_POST['id_kecamatan']) ? (int)$_POST['id_kecamatan'] : '';
$selected_desa = isset($_POST['id_desa']) ? (int)$_POST['id_desa'] : '';
$pre_nama_kecamatan = '';
$pre_nama_desa = '';
$satu_kk = $izin_satu_kk && ($_POST['satu_kk'] ?? '0') === '1';
$hanya_akun = $milik_sendiri && !$satu_kk; // pemilik = pemegang akun, isian POST diabaikan

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_kecamatan = (int)($_POST['id_kecamatan'] ?? 0);
    $id_desa = (int)($_POST['id_desa'] ?? 0);
    $keterangan = trim((string)($_POST['keterangan'] ?? ''));

    // Hanya milik saya: pemilik selalu pemegang akun, isian POST diabaikan.
    $errors = siprima_cetak_ktp_pemilik_validasi($_POST, $akun, $kunci_pemilik, $hanya_akun, $daftar_pemilik, true);
    $errors = array_merge($errors, siprima_cetak_ktp_validasi_keterangan($keterangan));
    $errors = array_merge($errors, siprima_cetak_ktp_validasi_pengambilan_form($_POST, $daftar_pemilik ?? [], $pilihan));
    $nama_pemilik = (string)($daftar_pemilik[0]['nama'] ?? '');
    $nik_pemilik = (string)($daftar_pemilik[0]['nik'] ?? '');
    if ($id_kecamatan <= 0) $errors[] = 'Kecamatan wajib dipilih.';
    if ($id_desa <= 0) $errors[] = 'Desa wajib dipilih.';

    // Desa harus berada di kecamatan yang dipilih.
    $nama_kecamatan = '';
    $nama_desa = '';
    if ($id_kecamatan > 0 && $id_desa > 0) {
        $qw = $koneksi->prepare("SELECT k.nama_kecamatan, d.nama_desa
            FROM tb_desa d JOIN tb_kecamatan k ON d.kecamatan_id = k.id
            WHERE d.id = ? AND k.id = ?");
        $qw->bind_param("ii", $id_desa, $id_kecamatan);
        $qw->execute();
        $rw = $qw->get_result()->fetch_assoc();
        $qw->close();
        if ($rw) {
            $nama_kecamatan = $rw['nama_kecamatan'];
            $nama_desa = $rw['nama_desa'];
        } else {
            $errors[] = 'Desa tidak sesuai dengan kecamatan yang dipilih.';
        }
    }

    $nama_pemohon = (string)($data_user['nama'] ?? '');
    $nik_pemohon = (string)($data_user['nik'] ?? '');
    $bersih = static function ($teks) {
        $teks = preg_replace('/[^\p{L}\p{N}\s]/u', '', (string)$teks);
        return preg_replace('/\s+/', '_', trim((string)$teks));
    };
    $folder_name = $bersih($nama_kecamatan) . '_' . $bersih($nama_desa) . '_' .
        preg_replace('/[^0-9]/', '', $nik_pemohon) . '_' . $bersih($nama_pemilik) . '_' . $jenis . '_' . date('Ymd_His');
    if (strlen($folder_name) > 190) {
        $folder_name = $bersih($nama_kecamatan) . '_' . $bersih($nama_desa) . '_' .
            substr(md5($folder_name), 0, 8) . '_' . $jenis . '_' . date('Ymd_His');
    }
    // Akhiran acak: dua pengajuan dalam detik yang sama (nama pemilik pertama sama) tidak boleh berbagi
    // folder, karena pembersihan pengajuan yang gagal menghapus seluruh folder.
    $folder_name .= '_' . bin2hex(random_bytes(3));

    $base_upload_dir = __DIR__ . '/uploads/ktp_el/';
    $permohonan_dir = $base_upload_dir . $folder_name . '/';

    $uploadedFiles = [];
    if (empty($errors)) {
        $docTypes = isset($_POST['doc_type']) && is_array($_POST['doc_type']) ? $_POST['doc_type'] : [];
        $docOwners = isset($_POST['doc_owner']) && is_array($_POST['doc_owner']) ? $_POST['doc_owner'] : [];
        $uploadedFiles = siprima_cetak_ktp_simpan_unggahan($jenis, $satu_kk, count($daftar_pemilik), $docTypes, $docOwners, $permohonan_dir, 'uploads/ktp_el/' . $folder_name . '/', $errors, 'line', array_column($daftar_pemilik, 'alasan'));
        if (empty($errors)) {
            $kurang = siprima_cetak_ktp_dokumen_kurang($jenis, $satu_kk, count($daftar_pemilik), $uploadedFiles, 'line', array_column($daftar_pemilik, 'alasan'));
            if ($kurang) $errors[] = 'Dokumen wajib belum diupload: ' . implode('; ', $kurang);
        }
    }

    if (empty($errors)) {
        $no_hp = (string)($data_user['no_hp'] ?? '');
        $email = (string)($data_user['email'] ?? '');
        $dokumenJson = json_encode($uploadedFiles);
        $daftarJson = json_encode($daftar_pemilik, JSON_UNESCAPED_UNICODE);
        $satuKkInt = $satu_kk ? 1 : 0;

        $stmt = $koneksi->prepare("INSERT INTO tb_cetak_ktp
            (id_user, id_kecamatan, id_desa, nama_pemohon, nik_pemohon, no_hp, email,
             nama_kecamatan, nama_desa, jenis_permohonan, satu_kk, nama_pemilik, nik_pemilik, daftar_pemilik,
             dokumen, status, alasan, keterangan, nama_folder, metode_pengambilan, alamat_pengiriman, no_hp_penerima, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'diajukan', '', ?, ?, ?, ?, ?, NOW(), NOW())");

        if (!$stmt) {
            error_log('Cetak KTP insert prepare error: ' . $koneksi->error);
            $errors[] = 'Terjadi gangguan sistem saat memproses permohonan. Silakan coba lagi.';
        } else {
            $stmt->bind_param(
                "iiisssssssisssssssss", // 3 integer + 7 string + 1 integer + 9 string, urut sama dengan daftar kolom di atas
                $user_id, $id_kecamatan, $id_desa,
                $nama_pemohon, $nik_pemohon, $no_hp, $email,
                $nama_kecamatan, $nama_desa, $jenis, $satuKkInt, $nama_pemilik, $nik_pemilik, $daftarJson,
                $dokumenJson, $keterangan, $folder_name, $pilihan['metode'], $pilihan['alamat'], $pilihan['no_hp']
            );
            if ($stmt->execute()) {
                $_SESSION['success_message'] = 'Permohonan ' . CETAK_KTP_LABEL_LAYANAN . ' (' . siprima_cetak_ktp_jenis_label($jenis, $satu_kk) . ') berhasil diajukan.' . antrianPermohonanPesanNomor($koneksi, 'ktp', (int)$stmt->insert_id);
                header('Location: ajukan_permohonan.php');
                exit;
            }
            error_log('Cetak KTP insert execute error: ' . $stmt->error);
            $errors[] = 'Data belum dapat disimpan. Periksa kembali isian Anda lalu coba lagi.';
            $stmt->close();
        }
    }

    // Pengajuan bersifat atomik: bersihkan semua file jika salah satu validasi/insert gagal.
    if (!empty($errors) && is_dir($permohonan_dir)) {
        siprima_remove_upload_tree($permohonan_dir, $base_upload_dir);
    }
    $selected_kecamatan = $id_kecamatan;
    $selected_desa = $id_desa;
}

if (!empty($selected_kecamatan)) {
    $qk2 = $koneksi->prepare("SELECT nama_kecamatan FROM tb_kecamatan WHERE id = ?");
    $qk2->bind_param("i", $selected_kecamatan);
    $qk2->execute();
    $rk2 = $qk2->get_result()->fetch_assoc();
    if ($rk2) $pre_nama_kecamatan = $rk2['nama_kecamatan'];
    $qk2->close();
}
if (!empty($selected_desa)) {
    $qd2 = $koneksi->prepare("SELECT nama_desa FROM tb_desa WHERE id = ?");
    $qd2->bind_param("i", $selected_desa);
    $qd2->execute();
    $rd2 = $qd2->get_result()->fetch_assoc();
    if ($rd2) $pre_nama_desa = $rd2['nama_desa'];
    $qd2->close();
}

$link_f107 = $milik_sendiri ? '' : siprima_cetak_ktp_link_f107($koneksi);

// Kartu pemilik yang ditampilkan: dari isian terakhir (setelah gagal) atau satu kartu awal.
$daftar_awal = [];
if (is_array($_POST['pemilik_nama'] ?? null) && is_array($_POST['pemilik_nik'] ?? null)) {
    $niks = array_values($_POST['pemilik_nik']);
    foreach (array_values($_POST['pemilik_nama']) as $i => $n) {
        $daftar_awal[] = ['nama' => is_string($n) ? $n : '', 'nik' => is_string($niks[$i] ?? null) ? $niks[$i] : ''] + siprima_cetak_ktp_isian_tambahan($_POST, $i);
    }
}
if (!$daftar_awal) $daftar_awal = [['nama' => '', 'nik' => '']];
$daftar_awal = array_slice($daftar_awal, 0, CETAK_KTP_MAKS_PEMILIK);
if ($kunci_pemilik) $daftar_awal[0] = $akun + siprima_cetak_ktp_isian_tambahan($_POST, 0);
$banyak = !$hanya_akun;

function esc($string) {
    return htmlspecialchars((string)($string ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Ajukan <?= esc(CETAK_KTP_LABEL_LAYANAN) ?> - <?= esc(siprima_cetak_ktp_jenis_label($jenis)) ?></title>
  <link rel="stylesheet" href="css/kk.css">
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
        render_user_header_brand(CETAK_KTP_LABEL_LAYANAN);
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
              <h2 class="form-title">Form <?= esc(CETAK_KTP_LABEL_LAYANAN) ?></h2>
              <p class="helper">Jenis: <strong><?= esc(siprima_cetak_ktp_jenis_label($jenis)) ?></strong></p>
            </div>
          </div>

          <?php if (!empty($errors)): ?>
            <div class="toast toast-error"><?= esc($errors[0]) ?></div>
            <script>setTimeout(() => document.querySelector('.toast').remove(), 5000);</script>
            <div class="error-box">
              <?php foreach ($errors as $err) echo "<p>" . esc($err) . "</p>"; ?>
              <p>Data teks tetap tersimpan. Demi keamanan browser, pilih ulang file yang disebut gagal di atas.</p>
            </div>
          <?php endif; ?>

          <form method="POST" enctype="multipart/form-data" class="space-y-4 form-ramah-hp" id="cetakKtpForm">
<?php echo csrf_input(); ?>
            <input type="hidden" name="jenis" value="<?= esc($jenis) ?>">

            <h3 class="f-section-title">Data Pemohon</h3>
            <div class="form-grid-2">
              <div>
                <label class="field-label">Nama Pemohon</label>
                <input type="text" value="<?= esc($data_user['nama'] ?? '') ?>" readonly class="input bg-gray-100">
              </div>
              <div>
                <label class="field-label">NIK Pemohon</label>
                <input type="text" value="<?= esc($data_user['nik'] ?? '') ?>" readonly class="input bg-gray-100">
              </div>
              <div>
                <label class="field-label">No HP</label>
                <input type="text" value="<?= esc($data_user['no_hp'] ?? '') ?>" readonly class="input bg-gray-100">
              </div>
              <div>
                <label class="field-label">Email</label>
                <input type="email" value="<?= esc($data_user['email'] ?? '') ?>" readonly class="input bg-gray-100">
              </div>
            </div>

            <h3 class="f-section-title">Kecamatan &amp; Desa Tujuan</h3>
            <div class="form-grid-2">
              <div>
                <label class="field-label" for="kecamatanSelect">Kecamatan <span style="color:red">*</span></label>
                <select name="id_kecamatan" id="kecamatanSelect" required class="select">
                  <option value="">-- Pilih Kecamatan --</option>
                  <?php
                  $kec = $koneksi->query("SELECT id, nama_kecamatan FROM tb_kecamatan ORDER BY nama_kecamatan");
                  while ($row = $kec->fetch_assoc()) {
                      $sel = ($selected_kecamatan == $row['id']) ? ' selected' : '';
                      echo "<option value='" . esc($row['id']) . "'{$sel}>" . esc($row['nama_kecamatan']) . "</option>";
                  }
                  ?>
                </select>
              </div>
              <div>
                <label class="field-label" for="desaSelect">Desa <span style="color:red">*</span></label>
                <select name="id_desa" id="desaSelect" required class="select">
                  <option value="">-- Pilih Desa --</option>
                <?php
                if (!empty($selected_kecamatan)) {
                    $des = $koneksi->prepare("SELECT id, nama_desa FROM tb_desa WHERE kecamatan_id = ? ORDER BY nama_desa");
                    $des->bind_param("i", $selected_kecamatan);
                    $des->execute();
                    $resDes = $des->get_result();
                    while ($drow = $resDes->fetch_assoc()) {
                        $selD = ($selected_desa == $drow['id']) ? ' selected' : '';
                        echo "<option value='" . esc($drow['id']) . "'{$selD}>" . esc($drow['nama_desa']) . "</option>";
                    }
                    $des->close();
                }
                ?>
                </select>
              </div>
              <div>
                <label class="field-label">Nama Kecamatan</label>
                <input type="text" id="namaKecamatan" readonly class="input bg-gray-100" value="<?= esc($pre_nama_kecamatan) ?>">
              </div>
              <div>
                <label class="field-label">Nama Desa</label>
                <input type="text" id="namaDesa" readonly class="input bg-gray-100" value="<?= esc($pre_nama_desa) ?>">
              </div>
            </div>

            <h3 class="f-section-title">Pemilik KTP-el dan Dokumennya</h3>
            <?php if ($milik_sendiri): ?>
            <p class="helper">Pilih untuk siapa KTP-el diambil. Anggota yang masih dalam satu KK tidak perlu surat kuasa.</p>
            <div class="pilihan-radio" role="radiogroup" aria-label="KTP-el untuk siapa">
              <label><input type="radio" name="satu_kk" value="0"<?= $satu_kk ? '' : ' checked' ?>> Hanya milik saya</label>
              <label><input type="radio" name="satu_kk" value="1"<?= $satu_kk ? ' checked' : '' ?>> Saya dan anggota yang masih 1 KK</label>
            </div>
            <?php else: ?>
            <p class="helper">Apakah pemilik KTP-el masih satu KK dengan Anda? Anggota yang masih dalam satu KK tidak perlu surat kuasa.</p>
            <div class="pilihan-radio" role="radiogroup" aria-label="Hubungan dengan pemilik KTP-el">
              <label><input type="radio" name="satu_kk" value="0"<?= $satu_kk ? '' : ' checked' ?>> Tidak satu KK (pakai Surat Kuasa F-1.07)</label>
              <label><input type="radio" name="satu_kk" value="1"<?= $satu_kk ? ' checked' : '' ?>> Masih 1 KK dengan saya (tanpa surat kuasa)</label>
            </div>
            <p class="helper">Isi nama dan NIK pemilik KTP-el, lengkap dengan dokumennya. Jika lebih dari satu orang, tekan <strong>Tambah Anggota</strong> (maksimal <?= (int)CETAK_KTP_MAKS_PEMILIK ?> orang dalam satu permohonan).</p>
            <p class="helper" id="infoSuratKuasa"<?= $satu_kk ? ' hidden' : '' ?>>
              Setiap pemilik wajib: foto KTP-el / Surat Keterangan Hilang, <strong>foto Surat Kuasa F-1.07</strong> miliknya sendiri, dan <strong>foto selfie Anda (pemohon) bersama pemilik KTP-el</strong> memegang surat kuasa tersebut.
              <?php if ($link_f107 !== ''): ?>Formulir F-1.07 dapat diunduh <a href="<?= esc($link_f107) ?>" target="_blank" rel="noopener noreferrer">di sini</a>, lalu isi dan tanda tangani di atas materai.<?php endif; ?>
            </p>
            <?php endif; ?>

            <?php
            // Milik orang lain: slot per pemilik = KTP/Suket, surat kuasa, selfie pemohon bersama pemilik memegang surat kuasa.
            // Mode 1 KK menonaktifkan slot surat kuasa lewat JS (data-sembunyi-satu-kk); server tetap yang menentukan.
            $opsi_kartu = $milik_sendiri ? [] : ['per_orang' => siprima_cetak_ktp_dokumen_per_orang($jenis, false, 'line')];
            $sembunyi_1kk = $milik_sendiri ? 'foto_selfie' : 'surat_kuasa_f107 selfie_kuasa_pemohon';
            ?>
            <div id="pemilikWadah" data-maks="<?= (int)CETAK_KTP_MAKS_PEMILIK ?>" data-kunci-pertama="<?= $kunci_pemilik ? '1' : '0' ?>"
                 data-selalu-banyak="<?= $milik_sendiri ? '0' : '1' ?>" data-sembunyi-satu-kk="<?= esc($sembunyi_1kk) ?>">
              <?php foreach ($daftar_awal as $i => $p): ?>
                <?php siprima_cetak_ktp_kartu_pemilik($p, $i + 1, ['kunci' => $kunci_pemilik && $i === 0] + $opsi_kartu); ?>
              <?php endforeach; ?>
            </div>
            <template id="pemilikTemplate"><?php siprima_cetak_ktp_kartu_pemilik(['nama' => '', 'nik' => ''], null, $opsi_kartu); ?></template>
            <div id="bagianTambahPemilik"<?= $banyak ? '' : ' hidden' ?>>
              <button type="button" id="btnTambahPemilik" class="btn-secondary btn-tambah-pemilik">
                <i class="fas fa-plus"></i> Tambah Anggota
              </button>
              <p id="pesanPemilik" class="helper" style="display:none; color:#b45309;"></p>
            </div>

            <?php if ($izin_satu_kk): ?>
            <div id="bagianFotoKk"<?= $satu_kk ? '' : ' hidden' ?>>
              <div class="f-doc-group">
                <h4 class="f-doc-group__judul"><i class="fas fa-users"></i> Dokumen Bersama</h4>
                <?php if ($milik_sendiri): ?>
                <p class="helper">Cukup satu foto KK dan satu foto selfie Anda (pemohon) memegang KK atau Surat Keterangan Hilang KTP-el. Anggota tidak perlu selfie masing-masing.</p>
                <?php else: ?>
                <p class="helper">Cukup satu foto KK (bukti Anda dan pemilik KTP-el masih satu KK) dan satu foto Anda (pemohon) memegang KTP-el Anda atau Surat Keterangan Hilang KTP-el. Identitas Anda diambil dari akun.</p>
                <?php endif; ?>
                <?php foreach (siprima_cetak_ktp_dokumen_bersama($jenis, true) as $type => $label): ?>
                  <?php siprima_cetak_ktp_slot($type, $label, null, 'bersama_' . $type); ?>
                <?php endforeach; ?>
              </div>
            </div>
            <?php endif; ?>

            <?php siprima_cetak_ktp_form_pengambilan([
                'metode' => is_string($_POST['metode_pengambilan'] ?? null) ? $_POST['metode_pengambilan'] : '',
                'alamat' => is_string($_POST['alamat_pengiriman'] ?? null) ? $_POST['alamat_pengiriman'] : '',
                'no_hp' => is_string($_POST['no_hp_penerima'] ?? null) ? $_POST['no_hp_penerima'] : (string)($data_user['no_hp'] ?? ''),
            ]); ?>

            <div>
              <label class="field-label" for="keteranganKtp">Keterangan (Opsional)</label>
              <textarea id="keteranganKtp" name="keterangan" class="input" rows="3" maxlength="255" placeholder="Contoh: KTP-el hilang saat bepergian / KTP-el rusak"><?= esc($_POST['keterangan'] ?? '') ?></textarea>
              <p class="helper">Maksimal 255 karakter. Jika alasan cetak adalah &ldquo;Lainnya&rdquo;, jelaskan di sini.</p>
            </div>

            <h3 class="f-section-title">Dokumen Pendukung Lainnya</h3>
            <div class="f-doc-group f-doc-group--opsional">
              <h4 class="f-doc-group__judul"><i class="fas fa-check-circle"></i> Dokumen Pendukung Lainnya (Opsional)</h4>
              <div id="opsionalUploadContainer">
                <div class="file-input-group">
                  <input type="hidden" name="doc_type[]" value="lainnya">
                  <input type="hidden" name="doc_owner[]" value="">
                  <div class="file-wrapper">
                    <label class="file-label" for="fileOpsional1">Pilih File</label>
                    <span class="file-name">Belum ada file dipilih</span>
                    <input type="file" id="fileOpsional1" name="dokumen[]" accept="image/jpeg,image/png,.jpg,.jpeg,.png" class="file-input">
                  </div>
                  <div class="file-size-warning">Maksimal 5 MB per file (Opsional, dikompres otomatis)</div>
                </div>
              </div>
              <!-- Isi <template> tidak ikut terkirim; disalin ke container saat tombol Tambah ditekan. -->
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
              <button type="button" class="btn-secondary mt-2" id="btnTambahOpsional">
                <i class="fas fa-plus"></i> Tambah Dokumen Opsional Lainnya
              </button>
            </div>
            <p class="helper">
              <strong>Format:</strong> JPG, JPEG, JFIF, JPE, PNG. <strong>Maksimal 5 MB per file; gambar dikompresi menjadi kurang dari 500 KB.</strong>
            </p>

            <div class="flex justify-between items-center mt-6 pt-4 border-t">
              <a href="ktp_pilih_jenis.php" class="btn-secondary">Kembali</a>
              <button type="submit" class="btn-primary">Ajukan Permohonan</button>
            </div>
          </form>
        </div>
      </section>
    </main>
  </div>

  <!-- Modal Logout -->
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
  const MAX_FILE_SIZE = 1 * 1024 * 1024; // 1MB

  function formatFileSize(bytes) {
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(2) + ' KB';
    return bytes + ' Bytes';
  }

  document.addEventListener('DOMContentLoaded', function() {
    const menuToggle = document.querySelector('.menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    if (menuToggle && sidebar) {
      menuToggle.addEventListener('click', function() { sidebar.classList.toggle('open'); });
      document.addEventListener('click', function(event) {
        if (window.innerWidth <= 768 && !sidebar.contains(event.target) &&
            !menuToggle.contains(event.target) && sidebar.classList.contains('open')) {
          sidebar.classList.remove('open');
        }
      });
    }

    const logoutModal = document.getElementById('logoutModal');
    const hideLogoutModal = function() { logoutModal.classList.remove('show'); document.body.style.overflow = ''; };
    document.getElementById('logoutBtn2').addEventListener('click', function() {
      logoutModal.classList.add('show');
      document.body.style.overflow = 'hidden';
    });
    document.getElementById('confirmLogout').addEventListener('click', () => window.location.href = '../logout.php');
    document.getElementById('cancelLogout').addEventListener('click', hideLogoutModal);
    logoutModal.addEventListener('click', function(event) { if (event.target === logoutModal) hideLogoutModal(); });

    // Listener dipasang di form (delegasi) agar slot yang ditambahkan belakangan ikut tertangani.
    document.getElementById('cetakKtpForm').addEventListener('change', function(event) {
      const input = event.target;
      if (input.type !== 'file') return;
      const group = input.closest('.file-input-group');
      const fileNameSpan = group.querySelector('.file-name');
      const fileSizeSpan = group.querySelector('.file-size-warning');
      if (!fileSizeSpan.dataset.teksAwal) fileSizeSpan.dataset.teksAwal = fileSizeSpan.textContent;
      if (input.files.length === 0) {
        fileNameSpan.textContent = 'Belum ada file dipilih';
        fileSizeSpan.textContent = fileSizeSpan.dataset.teksAwal;
        return;
      }
      const file = input.files[0];
      fileNameSpan.textContent = file.name;
      if (file.size > MAX_FILE_SIZE) {
        fileSizeSpan.innerHTML = '<span style="color: red;">&#10060; Ukuran file: ' + formatFileSize(file.size) + ' (gagal dikompres, pilih gambar lain)</span>';
        input.value = '';
        fileNameSpan.textContent = 'File terlalu besar, pilih file lain';
      } else {
        fileSizeSpan.textContent = 'Ukuran: ' + formatFileSize(file.size);
      }
    });

    let slotOpsional = 1;
    const containerOpsional = document.getElementById('opsionalUploadContainer');
    document.getElementById('btnTambahOpsional').addEventListener('click', function() {
      slotOpsional++;
      const slotBaru = document.getElementById('templateOpsional').content.firstElementChild.cloneNode(true);
      slotBaru.querySelector('input[type="file"]').id = 'fileOpsional' + slotOpsional;
      slotBaru.querySelector('.file-label').htmlFor = 'fileOpsional' + slotOpsional;
      containerOpsional.appendChild(slotBaru);
    });
    containerOpsional.addEventListener('click', function(event) {
      const tombolHapus = event.target.closest('.btn-remove');
      if (tombolHapus) tombolHapus.closest('.file-input-group').remove();
    });
  });

  // AJAX untuk Desa & Auto-fill Nama
  document.getElementById("kecamatanSelect").addEventListener("change", function() {
    var desaSelect = document.getElementById("desaSelect");
    var namaKecamatanInput = document.getElementById("namaKecamatan");
    var namaDesaInput = document.getElementById("namaDesa");
    desaSelect.innerHTML = "<option value=''>-- Pilih Desa --</option>";
    namaDesaInput.value = "";
    if (this.value !== "") {
      namaKecamatanInput.value = this.options[this.selectedIndex].text;
      fetch("get_desa.php?id_kecamatan=" + encodeURIComponent(this.value))
        .then(response => response.text())
        .then(data => { desaSelect.innerHTML += data; })
        .catch(error => console.error('Error:', error));
    } else {
      namaKecamatanInput.value = "";
    }
  });
  document.getElementById("desaSelect").addEventListener("change", function() {
    document.getElementById("namaDesa").value = this.value !== "" ? this.options[this.selectedIndex].text : "";
  });

  // Alur submit sama dengan form KK layanan: file disalin ke Blob stabil lebih dulu
  // karena Chrome Android dapat menampilkan ERR_UPLOAD_FILE_CHANGED saat membuat multipart.
  document.getElementById('cetakKtpForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    if (this.dataset.submitting === '1') return;

    const submitButton = this.querySelector('button[type="submit"]');
    const errorMessages = [];
    let nikSalah = false;
    this.querySelectorAll('input[name="pemilik_nik[]"]:not(:disabled)').forEach(function(nik) {
      if (!/^[0-9]{16}$/.test(nik.value)) { nikSalah = true; nik.style.borderColor = '#ef4444'; }
    });
    if (nikSalah) errorMessages.push('NIK pemilik KTP-el harus 16 digit angka');
    for (const input of this.querySelectorAll('input[type="file"]:not(:disabled)')) {
      if (input.value && input.files.length === 0) {
        errorMessages.push('Ada file yang tidak dapat diakses dari browser. Pilih ulang file tersebut.');
      }
      if (input.files.length > 0 && input.files[0].size > MAX_FILE_SIZE) {
        errorMessages.push('File "' + input.files[0].name + '" belum berhasil dikompres, pilih ulang file tersebut');
      }
      if (input.required && !input.files.length) {
        errorMessages.push((input.dataset.label || 'Dokumen wajib') + ' wajib diupload');
      }
    }
    if (errorMessages.length > 0) {
      alert('Perbaiki kesalahan berikut:\n• ' + Array.from(new Set(errorMessages)).join('\n• '));
      return;
    }
    if (!confirm('Apakah Anda yakin data sudah benar dan siap mengajukan permohonan?\n\nPastikan semua dokumen wajib sudah diupload.')) {
      return;
    }

    this.dataset.submitting = '1';
    if (submitButton) {
      submitButton.disabled = true;
      submitButton.textContent = 'Menyiapkan berkas...';
    }

    try {
      const formData = new FormData(this);
      const stableFiles = [];
      for (const file of formData.getAll('dokumen[]')) {
        if (!(file instanceof File) || file.size === 0) {
          stableFiles.push(file);
          continue;
        }
        const copyFile = window.SiprimaStableUpload && window.SiprimaStableUpload.copyFile;
        if (typeof copyFile === 'function') {
          stableFiles.push(await copyFile(file));
        } else {
          const bytes = await file.arrayBuffer();
          stableFiles.push({ blob: new Blob([bytes], { type: file.type || 'application/octet-stream' }), name: file.name });
        }
      }
      formData.delete('dokumen[]');
      for (const file of stableFiles) {
        if (file && file.blob) formData.append('dokumen[]', file.blob, file.name);
        else formData.append('dokumen[]', file);
      }

      const uploader = window.SiprimaStableUpload && window.SiprimaStableUpload.uploadFormData;
      const response = typeof uploader === 'function'
        ? await uploader(this.action || window.location.href, 'POST', formData, function(percent) {
            if (submitButton) submitButton.textContent = percent < 100 ? 'Mengunggah ' + percent + '%' : 'Menyimpan permohonan...';
          })
        : await fetch(this.action || window.location.href, { method: 'POST', body: formData, credentials: 'same-origin', redirect: 'follow' });

      if (!response.ok) throw new Error('Server merespons dengan status ' + response.status);
      const html = typeof response.text === 'function' ? await response.text() : response.text;
      if (response.url) window.history.replaceState(null, '', response.url);
      document.open();
      document.write(html);
      document.close();
    } catch (error) {
      console.error('Gagal membaca atau mengunggah dokumen:', error);
      this.dataset.submitting = '0';
      if (submitButton) {
        submitButton.disabled = false;
        submitButton.textContent = 'Ajukan Permohonan';
      }
      alert('Salah satu dokumen tidak dapat dibaca oleh perangkat. Pilih ulang dokumen tersebut dari folder Download, lalu segera tekan Ajukan Permohonan. Data formulir Anda tidak hilang.');
    }
  });
  </script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script src="../assets/js/stable-upload.js?v=20261025-1"></script>
<script src="../assets/js/cetak_ktp_pemilik.js?v=20261025-1"></script>
<?php include __DIR__ . '/mobile_bottom_nav.php'; ?>
</body>
</html>
