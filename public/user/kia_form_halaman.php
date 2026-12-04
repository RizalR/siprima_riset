<?php
// Form KIA bersama. Dimuat oleh kia.php, edit_kia.php, petugas_desa_kia.php, dan petugas_desa_edit_kia.php setelah
// pembungkusnya memeriksa sesi, role, jam layanan, dan (khusus pengajuan baru) aktivasi layanan.
// Variabel dari pembungkus: $kiaPintu ('line' pemohon umum | 'add' petugas desa), $kiaEdit (bool), $koneksi.
require_once __DIR__ . '/upload_compat.php';
require_once __DIR__ . '/status_history_helper.php';
require_once __DIR__ . '/../functions/document_token.php';
require_once __DIR__ . '/../functions/kia.php';

if (!isset($kiaPintu, $kiaEdit) || !in_array($kiaPintu, ['line', 'add'], true)) {
    http_response_code(403);
    exit('Akses ditolak.');
}
$petugasDesa = $kiaPintu === 'add';
$halamanStatus = $petugasDesa ? 'petugas_desa_status_permohonan.php' : 'status_permohonan.php';
$halamanAjukan = $petugasDesa ? 'petugas_desa_ajukan_permohonan.php' : 'ajukan_permohonan.php';

$user_id = (int)($_SESSION['id_user'] ?? 0);
if ($user_id <= 0) {
    header('Location: ../login.php?error=session_expired');
    exit;
}

function esc($string)
{
    return htmlspecialchars((string)($string ?? ''), ENT_QUOTES, 'UTF-8');
}

// Identitas pemohon selalu dari akun (bukan dari form). Wilayah petugas desa terkunci pada penugasannya.
$stmt = $koneksi->prepare("SELECT u.nama, u.nik, u.no_hp, u.email, u.id_kecamatan, u.id_desa, k.nama_kecamatan, d.nama_desa
    FROM tb_users u LEFT JOIN tb_kecamatan k ON u.id_kecamatan = k.id LEFT JOIN tb_desa d ON u.id_desa = d.id WHERE u.id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$data_user = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$data_user) {
    header('Location: ../login.php?error=user_not_found');
    exit;
}

$permohonan = null;
$permohonan_id = 0;
if ($kiaEdit) {
    // Batas akses horizontal: permohonan hanya bisa dibuka pemiliknya sendiri.
    $permohonan_id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
    $stmt = $koneksi->prepare("SELECT id, id_kecamatan, id_desa, nama_pemohon, nik_pemohon, nama_kecamatan, nama_desa, data_anak, keterangan,
        dokumen, status, alasan, nama_folder, metode_pengambilan, alamat_pengiriman, no_hp_penerima, bukti_kurir, hadir_dikonfirmasi_at
        FROM tb_kia WHERE id = ? AND id_user = ?");
    $stmt->bind_param('ii', $permohonan_id, $user_id);
    $stmt->execute();
    $permohonan = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$permohonan) {
        header('Location: ' . $halamanStatus . '?error=not_found');
        exit;
    }
    if (!in_array(strtolower((string)$permohonan['status']), ['diajukan', 'ditolak'], true)) {
        header('Location: ' . $halamanStatus . '?error=cannot_edit');
        exit;
    }
    // Pemohon/kurir sudah dikonfirmasi hadir (boleh sebelum PDF selesai): data dan cara pengambilan dikunci, kecuali bila ditolak.
    if (strtolower((string)$permohonan['status']) === 'diajukan' && !empty($permohonan['hadir_dikonfirmasi_at'])) {
        header('Location: ' . ($petugasDesa ? 'petugas_desa_kia_pengambilan.php' : 'kia_pengambilan.php') . '?id=' . (int)$permohonan['id']);
        exit;
    }
}

$dokumen_data = [];
if ($permohonan) {
    $dokumen_data = json_decode((string)$permohonan['dokumen'], true);
    $dokumen_data = is_array($dokumen_data) ? $dokumen_data : [];
}
$errors = [];
$daftar_awal = $permohonan ? siprima_kia_daftar_dari_baris($permohonan) : [];
$asal_awal = array_keys($daftar_awal);
$selected_kecamatan = $petugasDesa ? (int)$data_user['id_kecamatan'] : (int)($_POST['id_kecamatan'] ?? 0);
$selected_desa = $petugasDesa ? (int)$data_user['id_desa'] : (int)($_POST['id_desa'] ?? 0);
$keterangan_form = $permohonan ? (string)($permohonan['keterangan'] ?? '') : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $keterangan = trim((string)($_POST['keterangan'] ?? ''));
    $keterangan_form = $keterangan;
    $errors = siprima_kia_validasi_anak($_POST, $daftar_anak);
    if (mb_strlen($keterangan, 'UTF-8') > 500) $errors[] = 'Keterangan maksimal 500 karakter.';
    $errors = array_merge($errors, siprima_cetak_ktp_validasi_pilihan($_POST, $pilihan));

    // Wilayah: edit tetap memakai wilayah tersimpan; petugas desa terkunci; pemohon umum memilih (desa harus di kecamatannya).
    $nama_kecamatan = '';
    $nama_desa = '';
    if ($permohonan) {
        $id_kecamatan = (int)$permohonan['id_kecamatan'];
        $id_desa = (int)$permohonan['id_desa'];
    } elseif ($petugasDesa) {
        $id_kecamatan = (int)$data_user['id_kecamatan'];
        $id_desa = (int)$data_user['id_desa'];
        if ((isset($_POST['id_kecamatan']) && (int)$_POST['id_kecamatan'] !== $id_kecamatan) || (isset($_POST['id_desa']) && (int)$_POST['id_desa'] !== $id_desa)) {
            $errors[] = 'Anda tidak memiliki akses untuk mengubah kecamatan/desa tujuan.';
        }
        if ($id_kecamatan <= 0 || $id_desa <= 0) $errors[] = 'Wilayah penugasan Anda belum lengkap. Hubungi admin.';
        $nama_kecamatan = (string)($data_user['nama_kecamatan'] ?? '');
        $nama_desa = (string)($data_user['nama_desa'] ?? '');
    } else {
        $id_kecamatan = (int)($_POST['id_kecamatan'] ?? 0);
        $id_desa = (int)($_POST['id_desa'] ?? 0);
        if ($id_kecamatan <= 0) $errors[] = 'Kecamatan wajib dipilih.';
        if ($id_desa <= 0) $errors[] = 'Desa wajib dipilih.';
        if ($id_kecamatan > 0 && $id_desa > 0) {
            $qw = $koneksi->prepare("SELECT k.nama_kecamatan, d.nama_desa FROM tb_desa d JOIN tb_kecamatan k ON d.kecamatan_id = k.id WHERE d.id = ? AND k.id = ?");
            $qw->bind_param('ii', $id_desa, $id_kecamatan);
            $qw->execute();
            $rw = $qw->get_result()->fetch_assoc();
            $qw->close();
            if ($rw) {
                $nama_kecamatan = (string)$rw['nama_kecamatan'];
                $nama_desa = (string)$rw['nama_desa'];
            } else {
                $errors[] = 'Desa tidak sesuai dengan kecamatan yang dipilih.';
            }
        }
    }

    // anak_asal[] sejajar dengan kartu anak: indeks anak di data tersimpan ('' = kartu baru).
    $asal_post = array_map('strval', array_values(is_array($_POST['anak_asal'] ?? null) ? $_POST['anak_asal'] : []));
    if (!$errors && count($asal_post) !== count($daftar_anak)) $errors[] = 'Data anak tidak terkirim lengkap. Muat ulang halaman lalu coba lagi.';

    $base_upload_dir = __DIR__ . '/uploads/kia/';
    if ($permohonan) {
        // nama_folder berasal dari DB, tetapi tetap dicek agar unggahan tidak pernah keluar dari uploads/kia/.
        $folder_name = (string)($permohonan['nama_folder'] ?? '');
        if ($folder_name === '' || basename($folder_name) !== $folder_name) $errors[] = 'Folder dokumen permohonan tidak valid. Hubungi admin.';
    } else {
        $bersih = static function ($teks) {
            $teks = preg_replace('/[^\p{L}\p{N}\s]/u', '', (string)$teks);
            return preg_replace('/\s+/', '_', trim((string)$teks));
        };
        $folder_name = $bersih($nama_kecamatan) . '_' . $bersih($nama_desa) . '_' . preg_replace('/[^0-9]/', '', (string)$data_user['nik'])
            . '_' . $bersih($daftar_anak[0]['nama'] ?? '') . '_KIA_' . date('Ymd_His');
        if (strlen($folder_name) > 190) {
            $folder_name = $bersih($nama_kecamatan) . '_' . $bersih($nama_desa) . '_' . substr(md5($folder_name), 0, 8) . '_KIA_' . date('Ymd_His');
        }
        // Akhiran acak: dua pengajuan dalam detik yang sama tidak boleh berbagi folder (pembersihan gagal menghapus seluruh folder).
        $folder_name .= '_' . bin2hex(random_bytes(3));
    }
    $folder_path = $base_upload_dir . $folder_name . '/';
    $folder_baru = !$permohonan && !is_dir($folder_path);

    $unggahan = [];
    $dokumen_baru = [];
    $dipertahankan = [];
    if (empty($errors)) {
        $docTypes = isset($_POST['doc_type']) && is_array($_POST['doc_type']) ? $_POST['doc_type'] : [];
        $docOwners = isset($_POST['doc_owner']) && is_array($_POST['doc_owner']) ? $_POST['doc_owner'] : [];
        $unggahan = siprima_kia_simpan_unggahan($kiaPintu, count($daftar_anak), $docTypes, $docOwners, $folder_path, 'uploads/kia/' . $folder_name . '/', $errors);
    }
    if (empty($errors)) {
        // Edit: berkas lama yang dicentang dipertahankan, kecuali tergantikan unggahan baru dengan tipe & anak yang sama.
        $diganti = [];
        foreach ($unggahan as $u) {
            if (($u['type'] ?? '') !== 'lainnya') $diganti[($u['type'] ?? '') . '|' . (isset($u['owner']) ? (int)$u['owner'] : '')] = true;
        }
        $minta = array_map('intval', isset($_POST['existing_docs']) && is_array($_POST['existing_docs']) ? $_POST['existing_docs'] : []);
        foreach ($permohonan ? array_unique($minta) : [] as $idx) {
            if (!isset($dokumen_data[$idx]) || !is_array($dokumen_data[$idx])) continue;
            $doc = $dokumen_data[$idx];
            if (isset($doc['owner'])) {
                // Anak dipetakan ke posisi barunya; anak yang dihapus ikut menggugurkan berkasnya.
                $baru = array_search((string)(int)$doc['owner'], $asal_post, true);
                if ($baru === false) continue;
                $doc['owner'] = (int)$baru;
            }
            if (isset($diganti[($doc['type'] ?? '') . '|' . (isset($doc['owner']) ? (int)$doc['owner'] : '')])) continue;
            $dipertahankan[] = $idx;
            $dokumen_baru[] = $doc;
        }
        $dokumen_baru = array_merge($dokumen_baru, $unggahan);
        $kurang = siprima_kia_dokumen_kurang($kiaPintu, $daftar_anak, $dokumen_baru);
        if ($kurang) $errors[] = 'Dokumen wajib belum ada: ' . implode('; ', $kurang);
    }

    if (empty($errors)) {
        $data_anak_json = json_encode($daftar_anak, JSON_UNESCAPED_UNICODE);
        $dokumen_json = json_encode(array_values($dokumen_baru));
        if ($permohonan) {
            $stmt = $koneksi->prepare("UPDATE tb_kia SET data_anak = ?, keterangan = ?, dokumen = ?, status = 'diajukan', alasan = NULL,
                metode_pengambilan = ?, alamat_pengiriman = ?, no_hp_penerima = ?,
                kurir = NULL, bukti_kurir = NULL, kurir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_oleh = NULL,
                resubmitted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND id_user = ? AND (status = 'ditolak' OR (status = 'diajukan' AND hadir_dikonfirmasi_at IS NULL))");
            $ok = $stmt && $stmt->bind_param('ssssssii', $data_anak_json, $keterangan, $dokumen_json, $pilihan['metode'], $pilihan['alamat'], $pilihan['no_hp'],
                $permohonan_id, $user_id) && $stmt->execute() && $stmt->affected_rows === 1;
        } else {
            $nama_pemohon = (string)$data_user['nama'];
            $nik_pemohon = (string)$data_user['nik'];
            $no_hp = (string)($data_user['no_hp'] ?? '');
            $email = (string)($data_user['email'] ?? '');
            $stmt = $koneksi->prepare("INSERT INTO tb_kia (id_user, id_kecamatan, id_desa, nama_pemohon, nik_pemohon, no_hp, email, nama_kecamatan, nama_desa,
                data_anak, dokumen, status, keterangan, nama_folder, metode_pengambilan, alamat_pengiriman, no_hp_penerima, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'diajukan', ?, ?, ?, ?, ?, NOW(), NOW())");
            // 3 integer + 13 string, urut sama dengan daftar kolom di atas.
            $ok = $stmt && $stmt->bind_param('iii' . str_repeat('s', 13), $user_id, $id_kecamatan, $id_desa, $nama_pemohon, $nik_pemohon, $no_hp, $email,
                $nama_kecamatan, $nama_desa, $data_anak_json, $dokumen_json, $keterangan, $folder_name, $pilihan['metode'], $pilihan['alamat'], $pilihan['no_hp'])
                && $stmt->execute();
        }
        if ($stmt) $stmt->close();
        if ($ok) {
            if ($permohonan) {
                logPermohonanStatusHistory($koneksi, KIA_TABEL, $permohonan_id, 'diajukan', null, $user_id, (string)($_SESSION['role'] ?? ''), 'resubmit');
                // Konfirmasi hadir/kurir berlaku untuk pengajuan sebelumnya; screenshot pesanan lama dan berkas yang tidak dipertahankan dibuang.
                if (!empty($permohonan['bukti_kurir']) && is_file(__DIR__ . '/' . $permohonan['bukti_kurir'])) @unlink(__DIR__ . '/' . $permohonan['bukti_kurir']);
                foreach ($dokumen_data as $index => $doc) {
                    if (!in_array((int)$index, $dipertahankan, true) && isset($doc['path']) && is_file(__DIR__ . '/' . $doc['path'])) @unlink(__DIR__ . '/' . $doc['path']);
                }
            }
            $_SESSION['success_message'] = 'Permohonan ' . KIA_LABEL_LAYANAN . ($permohonan ? ' berhasil diperbarui dan diajukan kembali.' : ' berhasil diajukan.')
                . ($pilihan['metode'] === 'cod'
                    ? ' Buka Pengambilan KIA di menu Status Permohonan untuk mengunggah screenshot pesanan kurir.'
                    : ' Datang ke kantor Disdukcapil dan lapor ke petugas front office; nomor antrian loket KIA terbit saat kehadiran dikonfirmasi.');
            header('Location: ' . ($permohonan || $petugasDesa ? $halamanStatus : $halamanAjukan));
            exit;
        }
        error_log('KIA simpan gagal: ' . $koneksi->error);
        $errors[] = 'Data belum dapat disimpan. Periksa kembali isian Anda lalu coba lagi.';
    }

    // Gagal: unggahan baru dibuang; dokumen lama tetap utuh. Folder pengajuan baru dihapus seluruhnya.
    foreach ($unggahan as $doc) @unlink(__DIR__ . '/' . $doc['path']);
    if ($folder_baru && is_dir($folder_path)) siprima_remove_upload_tree($folder_path, $base_upload_dir);

    // Tampilkan kembali isian terakhir: kartu dari POST, berkas lama mengikuti anak asalnya.
    $daftar_awal = [];
    $asal_awal = [];
    $namaPost = array_values(is_array($_POST['anak_nama'] ?? null) ? $_POST['anak_nama'] : []);
    $nikPost = array_values(is_array($_POST['anak_nik'] ?? null) ? $_POST['anak_nik'] : []);
    $tglPost = array_values(is_array($_POST['anak_tgl'] ?? null) ? $_POST['anak_tgl'] : []);
    foreach (array_slice($namaPost, 0, KIA_MAKS_ANAK) as $i => $n) {
        $daftar_awal[] = ['nama' => is_string($n) ? $n : '', 'nik' => is_string($nikPost[$i] ?? null) ? $nikPost[$i] : '',
            'tanggal_lahir' => is_string($tglPost[$i] ?? null) ? $tglPost[$i] : ''];
        $asal_awal[] = preg_match('/^[0-9]{1,2}$/D', $asal_post[$i] ?? '') === 1 ? (int)$asal_post[$i] : null;
    }
}
if (!$daftar_awal) {
    $daftar_awal = [['nama' => '', 'nik' => '', 'tanggal_lahir' => '']];
    $asal_awal = [null];
}

$url_dokumen = static fn(string $path): ?string => siprima_document_token_url(__DIR__, $path);
$grup_dokumen = siprima_kia_dokumen_per_anak_grup($dokumen_data);
$isian_ambil = [
    'metode' => is_string($_POST['metode_pengambilan'] ?? null) ? $_POST['metode_pengambilan'] : (string)($permohonan['metode_pengambilan'] ?? ''),
    'alamat' => is_string($_POST['alamat_pengiriman'] ?? null) ? $_POST['alamat_pengiriman'] : (string)($permohonan['alamat_pengiriman'] ?? ''),
    'no_hp' => is_string($_POST['no_hp_penerima'] ?? null) ? $_POST['no_hp_penerima'] : (string)($permohonan['no_hp_penerima'] ?? ($data_user['no_hp'] ?? '')),
];
$slot_bersama = static function (string $type, string $label, bool $wajib) use ($grup_dokumen, $kiaEdit, $url_dokumen): void {
    $ada = [];
    foreach ($grup_dokumen['bersama'] ?? [] as $i => $d) if (($d['type'] ?? '') === $type) $ada[$i] = $d;
    // Berkas opsional tidak wajib dipilih; slot edit tidak pernah wajib karena berkas lama bisa dipertahankan.
    siprima_cetak_ktp_slot($type, $label . ($wajib ? '' : ' (Opsional)'), null, 'bersama_' . $type, $kiaEdit || !$wajib, $ada, $url_dokumen);
};
$judul = ($kiaEdit ? 'Perbaiki Permohonan ' : 'Form ') . KIA_LABEL_LAYANAN;
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= esc($judul) ?> - ST PRIMA</title>
  <link rel="icon" type="image/png" href="../assets/prima1.png">
  <?php if ($petugasDesa): ?>
  <link rel="stylesheet" href="css/petugas_desa_kk.css">
  <link rel="stylesheet" href="css/petugas_desa_shell.css?v=20260825-1">
  <?php else: ?>
  <link rel="stylesheet" href="css/kk.css">
  <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
  <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
  <?php endif; ?>
  <link rel="stylesheet" href="../assets/css/form-kit.css?v=20261017-2">
  <link rel="stylesheet" href="../assets/css/kia_pasfoto.css?v=20261204-1">
</head>
<body class="<?= $petugasDesa ? 'petugas-desa-ui tema-form tema-add' : 'tema-form tema-line' ?>">
  <div class="layout">
    <?php include __DIR__ . ($petugasDesa ? '/petugas_desa_sidebar.php' : '/user_sidebar.php'); ?>
    <div class="menu-toggle">☰</div>

    <main class="main">
      <header class="header <?= $petugasDesa ? 'petugas-desa-header' : 'user-general-header' ?>">
        <?php
        if ($petugasDesa) {
            require_once __DIR__ . '/petugas_desa_header_brand.php';
            render_petugas_desa_header_brand(KIA_LABEL_LAYANAN, 'Petugas Desa - ' . ($data_user['nama_kecamatan'] ?? '') . ' / ' . ($data_user['nama_desa'] ?? ''));
        } else {
            require_once __DIR__ . '/user_header_brand.php';
            render_user_header_brand(KIA_LABEL_LAYANAN);
        }
        ?>
        <div class="user-info">
          Hai, <?= esc($_SESSION['nama'] ?? '') ?>
          <?php if ($petugasDesa): ?><span class="user-role">Petugas Desa</span><?php endif; ?>
          <button class="logout" id="logoutBtn2">Logout</button>
        </div>
      </header>

      <section class="content">
        <div class="form-card">
          <div class="form-header">
            <div>
              <h2 class="form-title"><?= esc($judul) ?></h2>
              <p class="helper">KIA untuk anak berusia di bawah <?= (int)KIA_USIA_MAKS ?> tahun. Satu permohonan boleh untuk beberapa anak (maksimal <?= (int)KIA_MAKS_ANAK ?>).</p>
            </div>
          </div>

          <?php if ($permohonan && !empty($permohonan['alasan'])): ?>
            <div class="error-box">
              <p><strong>Alasan penolakan petugas:</strong></p>
              <p><?= esc($permohonan['alasan']) ?></p>
            </div>
          <?php endif; ?>

          <?php if (!empty($errors)): ?>
            <div class="error-box" role="alert">
              <?php foreach ($errors as $err) echo '<p>' . esc($err) . '</p>'; ?>
              <p>Data teks tetap tersimpan. Demi keamanan browser, pilih ulang file yang disebut gagal di atas.</p>
            </div>
          <?php endif; ?>

          <form method="POST" enctype="multipart/form-data" class="space-y-4 form-ramah-hp" id="kiaForm">
            <?= csrf_input() ?>
            <?php if ($kiaEdit): ?><input type="hidden" name="id" value="<?= (int)$permohonan_id ?>"><?php endif; ?>

            <h3 class="f-section-title">Data Pemohon</h3>
            <div class="form-grid-2">
              <div>
                <label class="field-label">Nama Pemohon</label>
                <input type="text" value="<?= esc($permohonan['nama_pemohon'] ?? $data_user['nama']) ?>" readonly class="input bg-gray-100">
              </div>
              <div>
                <label class="field-label">NIK Pemohon</label>
                <input type="text" value="<?= esc($permohonan['nik_pemohon'] ?? $data_user['nik']) ?>" readonly class="input bg-gray-100">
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

            <h3 class="f-section-title">Kecamatan &amp; Desa</h3>
            <?php if ($permohonan || $petugasDesa): ?>
            <div class="form-grid-2">
              <div>
                <label class="field-label">Kecamatan</label>
                <input type="text" value="<?= esc($permohonan['nama_kecamatan'] ?? $data_user['nama_kecamatan']) ?>" readonly class="input bg-gray-100">
              </div>
              <div>
                <label class="field-label">Desa</label>
                <input type="text" value="<?= esc($permohonan['nama_desa'] ?? $data_user['nama_desa']) ?>" readonly class="input bg-gray-100">
              </div>
            </div>
            <?php else: ?>
            <div class="form-grid-2">
              <div>
                <label class="field-label" for="kecamatanSelect">Kecamatan <span style="color:red">*</span></label>
                <select name="id_kecamatan" id="kecamatanSelect" required class="select">
                  <option value="">-- Pilih Kecamatan --</option>
                  <?php
                  $kec = $koneksi->query("SELECT id, nama_kecamatan FROM tb_kecamatan ORDER BY nama_kecamatan");
                  while ($row = $kec->fetch_assoc()) {
                      echo '<option value="' . (int)$row['id'] . '"' . ($selected_kecamatan === (int)$row['id'] ? ' selected' : '') . '>' . esc($row['nama_kecamatan']) . '</option>';
                  }
                  ?>
                </select>
              </div>
              <div>
                <label class="field-label" for="desaSelect">Desa <span style="color:red">*</span></label>
                <select name="id_desa" id="desaSelect" required class="select">
                  <option value="">-- Pilih Desa --</option>
                  <?php
                  if ($selected_kecamatan > 0) {
                      $des = $koneksi->prepare("SELECT id, nama_desa FROM tb_desa WHERE kecamatan_id = ? ORDER BY nama_desa");
                      $des->bind_param('i', $selected_kecamatan);
                      $des->execute();
                      foreach ($des->get_result()->fetch_all(MYSQLI_ASSOC) as $drow) {
                          echo '<option value="' . (int)$drow['id'] . '"' . ($selected_desa === (int)$drow['id'] ? ' selected' : '') . '>' . esc($drow['nama_desa']) . '</option>';
                      }
                      $des->close();
                  }
                  ?>
                </select>
              </div>
            </div>
            <?php endif; ?>

            <h3 class="f-section-title">Data Anak dan Dokumennya</h3>
            <p class="helper">Setiap anak wajib: foto Akta Kelahiran. Anak berusia <?= (int)KIA_USIA_PASFOTO ?> tahun ke atas juga wajib pasfoto (dipotong otomatis menjadi ukuran pasfoto 4:5; posisinya bisa disesuaikan setelah foto dipilih).
              <?php if ($kiaEdit): ?>Centang <strong>Pertahankan</strong> untuk memakai berkas lama, atau unggah berkas baru untuk menggantinya.<?php endif; ?></p>
            <div id="anakWadah" data-maks="<?= (int)KIA_MAKS_ANAK ?>" data-usia-pasfoto="<?= (int)KIA_USIA_PASFOTO ?>">
              <?php foreach ($daftar_awal as $i => $a): ?>
                <?php
                $asal = $asal_awal[$i] ?? null;
                siprima_kia_kartu_anak($a, $i + 1, ['edit' => $kiaEdit, 'urlFn' => $url_dokumen, 'asal' => $asal,
                    'dokumen' => $asal !== null ? ($grup_dokumen[$asal] ?? []) : []]);
                ?>
              <?php endforeach; ?>
            </div>
            <template id="anakTemplate"><?php siprima_kia_kartu_anak(['nama' => '', 'nik' => '', 'tanggal_lahir' => ''], null, ['edit' => $kiaEdit]); ?></template>
            <div>
              <button type="button" id="btnTambahAnak" class="btn-secondary btn-tambah-pemilik"><i class="fas fa-plus"></i> Tambah Anak</button>
              <p id="pesanAnak" class="helper" style="display:none; color:#b45309;"></p>
            </div>

            <div class="f-doc-group">
              <h4 class="f-doc-group__judul"><i class="fas fa-users"></i> Dokumen Bersama</h4>
              <?php foreach (siprima_kia_dokumen_bersama($kiaPintu) as $type => $label) $slot_bersama($type, $label, true); ?>
              <?php foreach (siprima_kia_dokumen_opsional($kiaPintu) as $type => $label) $slot_bersama($type, $label, false); ?>
            </div>

            <?php siprima_kia_form_pengambilan($isian_ambil); ?>

            <div>
              <label class="field-label" for="keteranganKia">Keterangan (Opsional)</label>
              <textarea id="keteranganKia" name="keterangan" class="input" rows="3" maxlength="500"><?= esc($keterangan_form) ?></textarea>
              <p class="helper">Maksimal 500 karakter.</p>
            </div>

            <h3 class="f-section-title">Dokumen Pendukung Lainnya</h3>
            <div class="f-doc-group f-doc-group--opsional">
              <h4 class="f-doc-group__judul"><i class="fas fa-check-circle"></i> Dokumen Pendukung Lainnya (Opsional)</h4>
              <div id="opsionalUploadContainer"><?php $slot_bersama('lainnya', 'Dokumen pendukung', false); ?></div>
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
              <button type="button" class="btn-secondary mt-2" id="btnTambahOpsional"><i class="fas fa-plus"></i> Tambah Dokumen Lainnya</button>
            </div>
            <p class="helper"><strong>Format:</strong> JPG, JPEG, PNG. Maksimal 5 MB per file; gambar dikompres otomatis.</p>

            <div class="flex justify-between items-center mt-6 pt-4 border-t">
              <a href="<?= esc($kiaEdit ? $halamanStatus : $halamanAjukan) ?>" class="btn-secondary"><?= $kiaEdit ? 'Batal' : 'Kembali' ?></a>
              <button type="submit" class="btn-primary"><?= $kiaEdit ? 'Simpan &amp; Ajukan Ulang' : 'Ajukan Permohonan' ?></button>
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
  document.addEventListener('DOMContentLoaded', function () {
    const menuToggle = document.querySelector('.menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    if (menuToggle && sidebar) menuToggle.addEventListener('click', function () { sidebar.classList.toggle('open'); });

    const logoutModal = document.getElementById('logoutModal');
    document.getElementById('logoutBtn2').addEventListener('click', function () { logoutModal.classList.add('show'); });
    document.getElementById('confirmLogout').addEventListener('click', function () { window.location.href = '../logout.php'; });
    document.getElementById('cancelLogout').addEventListener('click', function () { logoutModal.classList.remove('show'); });

    const form = document.getElementById('kiaForm');
    form.addEventListener('change', function (event) {
      const input = event.target;
      if (input.type !== 'file') return;
      const nameSpan = input.closest('.file-input-group').querySelector('.file-name');
      if (!input.files.length) { nameSpan.textContent = 'Belum ada file dipilih'; return; }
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
    document.getElementById('btnTambahOpsional').addEventListener('click', function () {
      nomorOpsional++;
      const slotBaru = document.getElementById('templateOpsional').content.firstElementChild.cloneNode(true);
      slotBaru.querySelector('input[type="file"]').id = 'fileOpsional' + nomorOpsional;
      slotBaru.querySelector('.file-label').htmlFor = 'fileOpsional' + nomorOpsional;
      containerOpsional.appendChild(slotBaru);
    });
    containerOpsional.addEventListener('click', function (event) {
      const tombolHapus = event.target.closest('.btn-remove');
      if (tombolHapus) tombolHapus.closest('.file-input-group').remove();
    });

    const kecamatan = document.getElementById('kecamatanSelect');
    if (kecamatan) kecamatan.addEventListener('change', function () {
      const desa = document.getElementById('desaSelect');
      desa.innerHTML = '<option value="">-- Pilih Desa --</option>';
      if (this.value === '') return;
      fetch('get_desa.php?id_kecamatan=' + encodeURIComponent(this.value), { credentials: 'same-origin' })
        .then(function (r) { return r.text(); })
        .then(function (html) { desa.insertAdjacentHTML('beforeend', html); });
    });

    // Berkas disalin ke Blob stabil lebih dulu (Chrome Android dapat menampilkan ERR_UPLOAD_FILE_CHANGED), sama dengan form Cetak KTP-el.
    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (this.dataset.submitting === '1') return;
      const pesan = [];
      this.querySelectorAll('input[name="anak_nik[]"]').forEach(function (nik) {
        if (!/^[0-9]{16}$/.test(nik.value)) { pesan.push('NIK anak harus 16 digit angka'); nik.style.borderColor = '#ef4444'; }
      });
      this.querySelectorAll('.file-input-group[data-doc-type]').forEach(function (g) {
        const file = g.querySelector('input[type="file"]');
        if (!file || file.disabled || !file.required) return;
        if (!file.files.length && !g.querySelector('input[name="existing_docs[]"]:checked')) pesan.push((file.dataset.label || 'Dokumen wajib') + ' wajib diupload');
      });
      if (pesan.length) { alert('Perbaiki kesalahan berikut:\n• ' + Array.from(new Set(pesan)).join('\n• ')); return; }
      if (!confirm('Apakah data sudah benar dan siap diajukan?')) return;

      const tombol = this.querySelector('button[type="submit"]');
      this.dataset.submitting = '1';
      tombol.disabled = true;
      tombol.textContent = 'Menyiapkan berkas...';
      try {
        const formData = new FormData(this);
        const berkas = [];
        for (const file of formData.getAll('dokumen[]')) {
          if (!(file instanceof File) || file.size === 0) { berkas.push(file); continue; }
          const salin = window.SiprimaStableUpload && window.SiprimaStableUpload.copyFile;
          berkas.push(typeof salin === 'function' ? await salin(file) : { blob: new Blob([await file.arrayBuffer()], { type: file.type || 'application/octet-stream' }), name: file.name });
        }
        formData.delete('dokumen[]');
        berkas.forEach(function (f) { if (f && f.blob) formData.append('dokumen[]', f.blob, f.name); else formData.append('dokumen[]', f); });
        const unggah = window.SiprimaStableUpload && window.SiprimaStableUpload.uploadFormData;
        const res = typeof unggah === 'function'
          ? await unggah(this.action || window.location.href, 'POST', formData, function (p) { tombol.textContent = p < 100 ? 'Mengunggah ' + p + '%' : 'Menyimpan permohonan...'; })
          : await fetch(this.action || window.location.href, { method: 'POST', body: formData, credentials: 'same-origin', redirect: 'follow' });
        if (!res.ok) throw new Error('Status ' + res.status);
        const html = typeof res.text === 'function' ? await res.text() : res.text;
        if (res.url) window.history.replaceState(null, '', res.url);
        document.open();
        document.write(html);
        document.close();
      } catch (err) {
        this.dataset.submitting = '0';
        tombol.disabled = false;
        tombol.textContent = <?= json_encode($kiaEdit ? 'Simpan & Ajukan Ulang' : 'Ajukan Permohonan') ?>;
        alert('Salah satu dokumen tidak dapat dibaca oleh perangkat. Pilih ulang dokumen tersebut, lalu tekan tombol kirim lagi. Data formulir Anda tidak hilang.');
      }
    });
  });
  </script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <script src="../assets/js/stable-upload.js?v=20261025-1"></script>
  <script src="../assets/js/kia_anak.js?v=20261203-1"></script>
  <script src="../assets/js/kia_pasfoto.js?v=20261204-1"></script>
  <?php include __DIR__ . ($petugasDesa ? '/petugas_desa_mobile_bottom_nav.php' : '/mobile_bottom_nav.php'); ?>
</body>
</html>
