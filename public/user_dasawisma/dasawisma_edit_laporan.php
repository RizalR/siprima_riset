<?php
require_once '../error_handler.php';
include '../../app/middleware/petugas_dasawisma_only.php';
include '../../app/config/koneksi.php';
require_once __DIR__ . '/../user/status_history_helper.php';
require_once __DIR__ . '/../functions/sip_pkk.php';
require_once __DIR__ . '/../functions/document_token.php';

$has_resubmitted_at = false;
$resubmitted_col_check = $koneksi->query("SHOW COLUMNS FROM tb_laporan_peristiwa LIKE 'resubmitted_at'");
if ($resubmitted_col_check && $resubmitted_col_check->num_rows > 0) {
    $has_resubmitted_at = true;
}

// Validasi session
if (!isset($_SESSION['id_user']) || empty($_SESSION['id_user'])) {
    header('Location: ../login_dasawisma.php?error=session_expired');
    exit;
}

$user_id = (int)$_SESSION['id_user'];

// Cek apakah ID laporan diberikan
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: dasawisma_status_laporan.php?error=no_id');
    exit;
}

$laporan_id = (int)$_GET['id'];

// Query untuk ambil data laporan
$query = "SELECT 
    id_lapor,
    id_kecamatan,
    id_desa,
    nama_pelapor,
    nik_pelapor,
    no_hp,
    email,
    nama_kecamatan, 
    nama_desa,
    jenis_peristiwa,
    nama_subjek,
    nik_subjek,
    tempat_lahir_mati,
    tanggal_lahir_mati,
    nama_ayah,
    nama_ibu,
    keterangan,
    dokumen, 
    status,
    alasan,
    nama_folder,
    created_at,
    jenis_kelamin, umur, dusun, rt, rw, sebab_kematian, tanggal_dimakamkan,
    lokasi_makam, nomor_makam, nama_ahli_waris, no_hp_ahli_waris,
    anak_ke, nik_ayah, nik_ibu, alamat_asal, alamat_tujuan
    FROM tb_laporan_peristiwa 
    WHERE id_lapor = ? AND id_user = ?";

$stmt = $koneksi->prepare($query);
if (!$stmt) {
    logWithRotation('Prepare failed: ' . $koneksi->error, 'DB_ERROR');
    die('Terjadi kesalahan sistem. Silakan coba lagi.');
}

$stmt->bind_param('ii', $laporan_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    header('Location: dasawisma_status_laporan.php?error=not_found');
    exit;
}

$laporan = $res->fetch_assoc();

// Hanya izinkan edit saat status diajukan atau ditolak
if (!in_array(strtolower((string)$laporan['status']), ['diajukan', 'ditolak'], true)) {
    header('Location: dasawisma_status_laporan.php?error=cannot_edit');
    exit;
}

// Dekode data JSON dokumen
$dokumen_data = [];
if (!empty($laporan['dokumen']) && $laporan['dokumen'] !== 'null' && $laporan['dokumen'] !== '') {
    $decoded = json_decode($laporan['dokumen'], true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $dokumen_data = $decoded;
    }
}

// ================================================
// BAGIAN UTAMA: PROSES FORM SUBMISSION
// ================================================

$errors = [];
$success = false;

// Gunakan folder yang sudah ada dari data lama
$folder_name = $laporan['nama_folder'] ?? '';

// Path folder uploads berdasarkan nama folder yang sudah ada
$base_upload_dir = __DIR__ . '/../user/uploads/laporan_peristiwa/'; // sama dengan lapor_peristiwa.php
$user_folder_path = '';

// Jika ada nama folder dari data lama, gunakan folder tersebut
if (!empty($folder_name)) {
    $user_folder_path = $base_upload_dir . $folder_name . '/';
    
    // Buat folder jika belum ada
    if (!is_dir($user_folder_path)) {
        mkdir($user_folder_path, 0755, true);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi input
    $nama_pelapor = trim($_POST['nama_pelapor'] ?? '');
    $nik_pelapor = trim($_POST['nik_pelapor'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $email = trim($_POST['email'] ?? '');
    // Wilayah tidak dapat diubah dari form edit.
    $id_kecamatan = (int)$laporan['id_kecamatan'];
    $id_desa = (int)$laporan['id_desa'];
    $jenis_peristiwa = trim($_POST['jenis_peristiwa'] ?? '');
    $nama_subjek = trim($_POST['nama_subjek'] ?? '');
    $nik_subjek = trim($_POST['nik_subjek'] ?? '');
    $tempat_lahir_mati = trim($_POST['tempat_lahir_mati'] ?? '');
    $tanggal_lahir_mati = trim($_POST['tanggal_lahir_mati'] ?? '');
    $nama_ayah = trim($_POST['nama_ayah'] ?? '');
    $nama_ibu = trim($_POST['nama_ibu'] ?? '');
    $keterangan = trim($_POST['keterangan'] ?? '');
    
    // Validasi
    if (empty($nama_pelapor)) $errors[] = "Nama pelapor harus diisi";
    if (empty($nik_pelapor)) $errors[] = "NIK pelapor harus diisi";
    if (empty($no_hp)) $errors[] = "No HP harus diisi";
    if (empty($email)) $errors[] = "Email harus diisi";
    if (empty($id_kecamatan)) $errors[] = "Kecamatan harus dipilih";
    if (empty($id_desa)) $errors[] = "Desa harus dipilih";
    if (!isset(siprima_laporan_jenis_options()[$jenis_peristiwa])) $errors[] = "Jenis peristiwa harus dipilih";
    // Pindah datang: subjek = kepala keluarga (NIK wajib); tanpa tempat/tanggal peristiwa dan orang tua.
    $pindah = $jenis_peristiwa === 'pindah_datang';
    if (empty($nama_subjek)) $errors[] = $pindah ? "Nama kepala keluarga harus diisi" : "Nama subjek harus diisi";
    if ($pindah) {
        $tempat_lahir_mati = $tanggal_lahir_mati = $nama_ayah = $nama_ibu = null;
    } else {
        if (empty($tempat_lahir_mati)) $errors[] = "Tempat peristiwa harus diisi";
        if (empty($tanggal_lahir_mati)) $errors[] = "Tanggal peristiwa harus diisi";
        if (empty($nama_ayah)) $errors[] = "Nama ayah harus diisi";
        if (empty($nama_ibu)) $errors[] = "Nama ibu harus diisi";
    }

    // Validasi NIK (wajib untuk pindah datang)
    if ($pindah && !preg_match('/^[0-9]{16}$/', $nik_subjek)) {
        $errors[] = "NIK kepala keluarga wajib 16 digit angka";
    } elseif (!empty($nik_subjek) && !preg_match('/^[0-9]{16}$/', $nik_subjek)) {
        $errors[] = "NIK subjek harus 16 digit angka atau dikosongkan";
    }

    // Isian khusus jenis: lahir (jenis kelamin, anak ke-, NIK ayah/ibu), pindah datang (alamat asal/tujuan).
    [$isian_jenis, $errors_jenis] = siprima_laporan_isian_jenis($_POST, $jenis_peristiwa);
    $errors = array_merge($errors, $errors_jenis);
    
    // Validasi tanggal tidak lebih dari hari ini
    if (!empty($tanggal_lahir_mati)) {
        $today = date('Y-m-d');
        if ($tanggal_lahir_mati > $today) {
            $errors[] = "Tanggal peristiwa tidak boleh lebih dari hari ini";
        }
    }

    // Data Buku Pokok Pemakaman: hanya untuk laporan kematian.
    $pemakaman = siprima_pemakaman_kosong();
    if ($jenis_peristiwa === 'mati') {
        [$pemakaman, $errors_pemakaman] = siprima_pemakaman_dari_post($_POST, $tanggal_lahir_mati);
        $errors = array_merge($errors, $errors_pemakaman);
    } elseif ($jenis_peristiwa === 'lahir') {
        $pemakaman['jenis_kelamin'] = $isian_jenis['jenis_kelamin']; // kolom jenis_kelamin dipakai juga untuk bayi
    }
    
    // Ambil nama kecamatan dan desa untuk folder name
    $nama_kecamatan_db = '';
    $nama_desa_db = '';
    
    if (!empty($id_kecamatan)) {
        $qk = $koneksi->prepare("SELECT nama_kecamatan FROM tb_kecamatan WHERE id = ?");
        if ($qk) {
            $qk->bind_param('i', $id_kecamatan);
            $qk->execute();
            $qk->bind_result($nama_kecamatan_db);
            $qk->fetch();
            $qk->close();
        }
    }
    
    if (!empty($id_desa)) {
        $qd = $koneksi->prepare("SELECT nama_desa FROM tb_desa WHERE id = ?");
        if ($qd) {
            $qd->bind_param('i', $id_desa);
            $qd->execute();
            $qd->bind_result($nama_desa_db);
            $qd->fetch();
            $qd->close();
        }
    }
    
    // ================================================
    // BAGIAN UPLOAD FILE KE FOLDER YANG SUDAH ADA
    // ================================================
    
    // Jika folder belum ada, buat folder baru
    if (empty($folder_name)) {
        // Fungsi untuk membersihkan nama folder
        function sanitizeFolderName($string) {
            if (empty($string)) return '';
            $string = preg_replace('/[^\p{L}\p{N}\s]/u', '', $string);
            $string = preg_replace('/\s+/', '_', trim($string));
            return $string;
        }
        
        // Buat nama folder baru
        $timestamp = date('Ymd_His');
        $kec_sanitized = sanitizeFolderName($nama_kecamatan_db);
        $desa_sanitized = sanitizeFolderName($nama_desa_db);
        $pemohon_sanitized = sanitizeFolderName($nama_pelapor);
        $subjek_sanitized = sanitizeFolderName($nama_subjek);
        
        $folder_name = $kec_sanitized . '_' . 
                      $desa_sanitized . '_' . 
                      $nik_pelapor . '_' . 
                      $pemohon_sanitized . '_' . 
                      $subjek_sanitized . '_' . 
                      $timestamp;
        
        if (strlen($folder_name) > 200) {
            $max_subjek_length = 200 - (strlen($kec_sanitized) + strlen($desa_sanitized) + 
                                       strlen($nik_pelapor) + strlen($pemohon_sanitized) + 
                                       strlen($timestamp) + 5);
            
            if ($max_subjek_length > 10) {
                $subjek_sanitized = substr($subjek_sanitized, 0, $max_subjek_length);
                $folder_name = $kec_sanitized . '_' . 
                              $desa_sanitized . '_' . 
                              $nik_pelapor . '_' . 
                              $pemohon_sanitized . '_' . 
                              $subjek_sanitized . '_' . 
                              $timestamp;
            } else {
                $folder_hash = substr(md5($folder_name), 0, 8);
                $folder_name = $kec_sanitized . '_' . 
                              $desa_sanitized . '_' . 
                              $folder_hash . '_' . 
                              $timestamp;
            }
        }
        
        $user_folder_path = $base_upload_dir . $folder_name . '/';
        
        // Buat folder baru
        if (!is_dir($user_folder_path)) {
            mkdir($user_folder_path, 0755, true);
        }
    }
    
    // Handle upload dokumen
    $dokumen_baru = [];
    // Berkas wajib per jenis (sip_pkk.php); tipe dari klien dibatasi, selain itu dicatat 'lainnya'.
    $berkas_wajib = siprima_laporan_berkas_wajib($jenis_peristiwa);
    $tipe_diizinkan = array_merge(array_keys($berkas_wajib), ['surat_keterangan_lahir', 'kk', 'ktp', 'akta_lahir', 'akta_kematian', 'ijazah', 'buku_nikah', 'lainnya']);
    $allowedMimesByExt = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];
    // Satu berkas: validasi ekstensi/MIME/ukuran lalu simpan ke folder laporan. null bila gagal (pesan di $errors).
    $simpan_berkas = static function (array $files, int $i, string $tipe) use (&$errors, $allowedMimesByExt, $user_folder_path, $folder_name, $laporan_id): ?array {
        $file_name = basename((string)$files['name'][$i]);
        $file_tmp = (string)$files['tmp_name'][$i];
        $file_size = (int)$files['size'][$i];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        if (!isset($allowedMimesByExt[$file_ext])) { $errors[] = "Format file $file_name tidak didukung. Gunakan JPG, JPEG, atau PNG"; return null; }
        if (!is_uploaded_file($file_tmp) || !is_readable($file_tmp)) { $errors[] = "Upload $file_name tidak valid"; return null; }
        if ($file_size > 1 * 1024 * 1024) { $errors[] = "Ukuran file $file_name terlalu besar (maksimal 1MB)"; return null; }
        $detectedMime = function_exists('finfo_open') && ($finfo = finfo_open(FILEINFO_MIME_TYPE)) ? (string)finfo_file($finfo, $file_tmp) : '';
        if (!in_array($detectedMime, $allowedMimesByExt[$file_ext], true)) { $errors[] = "Tipe file $file_name tidak valid atau tidak sesuai ekstensi"; return null; }
        $new_filename = $tipe . '_' . $laporan_id . '_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $file_ext;
        if (!move_uploaded_file($file_tmp, $user_folder_path . $new_filename)) { $errors[] = "Gagal mengupload $file_name"; return null; }
        return [
            'type' => $tipe,
            'original_name' => $file_name,
            'path' => 'uploads/laporan_peristiwa/' . $folder_name . '/' . $new_filename,
            'uploaded_name' => $new_filename,
            'size' => $file_size,
            'uploaded_at' => date('Y-m-d H:i:s')
        ];
    };

    // Unggahan berkas wajib baru (dokumen_wajib[] berpasangan dengan dokumen_wajib_type[]).
    $wajib_baru = [];
    if (isset($_FILES['dokumen_wajib']) && is_array($_FILES['dokumen_wajib']['name'])) {
        foreach (array_keys($_FILES['dokumen_wajib']['name']) as $i) {
            if ((int)$_FILES['dokumen_wajib']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
            $tipe = is_string($_POST['dokumen_wajib_type'][$i] ?? null) ? $_POST['dokumen_wajib_type'][$i] : '';
            if (!isset($berkas_wajib[$tipe])) continue;
            if ((int)$_FILES['dokumen_wajib']['error'][$i] !== UPLOAD_ERR_OK) { $errors[] = 'Gagal mengunggah ' . $berkas_wajib[$tipe]; continue; }
            $item = $simpan_berkas($_FILES['dokumen_wajib'], $i, $tipe);
            if ($item !== null) $wajib_baru[$tipe] = $item;
        }
    }

    // Tambahkan dokumen lama yang tidak dihapus; berkas wajib yang diganti tidak dipertahankan.
    if (isset($_POST['existing_docs']) && is_array($_POST['existing_docs'])) {
        foreach ($_POST['existing_docs'] as $doc_index) {
            if (isset($dokumen_data[$doc_index]) && !isset($wajib_baru[$dokumen_data[$doc_index]['type'] ?? ''])) {
                $dokumen_baru[] = $dokumen_data[$doc_index];
            }
        }
    }
    $dokumen_baru = array_merge($dokumen_baru, array_values($wajib_baru));

    // Proses dokumen tambahan dari input dinamis
    if (isset($_FILES['dokumen_tambahan']) && !empty($_FILES['dokumen_tambahan']['name'][0])) {
        $total_files = count($_FILES['dokumen_tambahan']['name']);
        
        for ($i = 0; $i < $total_files; $i++) {
            if ($_FILES['dokumen_tambahan']['error'][$i] === 0) {
                $file_name = $_FILES['dokumen_tambahan']['name'][$i];
                $file_tmp = $_FILES['dokumen_tambahan']['tmp_name'][$i];
                $file_size = $_FILES['dokumen_tambahan']['size'][$i];
                
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                if (isset($allowedMimesByExt[$file_ext])) {
                    if (!is_uploaded_file($file_tmp) || !is_readable($file_tmp)) {
                        $errors[] = "Upload dokumen tambahan $file_name tidak valid";
                    } elseif ($file_size <= 1 * 1024 * 1024) {
                        $detectedMime = '';
                        if (function_exists('finfo_open')) {
                            $finfo = finfo_open(FILEINFO_MIME_TYPE);
                            if ($finfo) {
                                $detectedMime = (string)finfo_file($finfo, $file_tmp);
                                finfo_close($finfo);
                            }
                        }
                        if ($detectedMime === '' && function_exists('mime_content_type')) {
                            $detectedMime = (string)mime_content_type($file_tmp);
                        }
                        if ($detectedMime === '' || !in_array($detectedMime, $allowedMimesByExt[$file_ext], true)) {
                            $errors[] = "Tipe file dokumen tambahan $file_name tidak valid";
                            continue;
                        }

                        $timestamp = time();
                        $randomString = bin2hex(random_bytes(6));
                        $dokumen_type = is_string($_POST['dokumen_type'][$i] ?? null) ? $_POST['dokumen_type'][$i] : '';
                        if (!in_array($dokumen_type, $tipe_diizinkan, true)) {
                            $dokumen_type = 'lainnya';
                        }
                        
                        $new_filename = $dokumen_type . '_' . 
                                      $laporan_id . '_' . 
                                      $timestamp . '_' . 
                                      $randomString . '.' . $file_ext;
                        
                        $upload_path = $user_folder_path . $new_filename;
                        
                        if (move_uploaded_file($file_tmp, $upload_path)) {
                            // Path untuk disimpan di database
                            $path_for_db = 'uploads/laporan_peristiwa/' . $folder_name . '/' . $new_filename;
                            
                            $dokumen_baru[] = [
                                'type' => $dokumen_type,
                                'original_name' => $file_name,
                                'path' => $path_for_db,
                                'uploaded_name' => $new_filename,
                                'size' => $file_size,
                                'uploaded_at' => date('Y-m-d H:i:s')
                            ];
                        }
                    } else {
                        $errors[] = "Ukuran file dokumen tambahan $file_name terlalu besar (maksimal 1MB)";
                    }
                } else {
                    $errors[] = "Format file dokumen tambahan $file_name tidak didukung";
                }
            }
        }
    }

    $tipe_ada = array_column($dokumen_baru, 'type');
    $wajib_kurang = array_diff_key($berkas_wajib, array_flip($tipe_ada));
    if ($wajib_kurang) {
        $errors[] = "Dokumen wajib harus diunggah atau dipertahankan: " . implode(', ', $wajib_kurang);
    }
    
    // Jika tidak ada error, update data
    if (empty($errors)) {
        $tanggal_submit_clause = $has_resubmitted_at
            ? "resubmitted_at = CURRENT_TIMESTAMP,\n            updated_at = CURRENT_TIMESTAMP"
            : "created_at = CURRENT_TIMESTAMP,\n            updated_at = CURRENT_TIMESTAMP";

        // Convert data dokumen ke JSON
        $dokumen_json = !empty($dokumen_baru) ? json_encode($dokumen_baru, JSON_UNESCAPED_UNICODE) : null;
        
        // Update query
        $update_query = "UPDATE tb_laporan_peristiwa SET 
            nama_pelapor = ?,
            nik_pelapor = ?,
            no_hp = ?,
            email = ?,
            id_kecamatan = ?,
            id_desa = ?,
            nama_kecamatan = ?,
            nama_desa = ?,
            jenis_peristiwa = ?,
            nama_subjek = ?,
            nik_subjek = ?,
            tempat_lahir_mati = ?,
            tanggal_lahir_mati = ?,
            nama_ayah = ?,
            nama_ibu = ?,
            keterangan = ?,
            dokumen = ?,
            nama_folder = ?,
            jenis_kelamin = ?, umur = ?, dusun = ?, rt = ?, rw = ?, sebab_kematian = ?,
            tanggal_dimakamkan = ?, lokasi_makam = ?, nomor_makam = ?, nama_ahli_waris = ?, no_hp_ahli_waris = ?,
            anak_ke = ?, nik_ayah = ?, nik_ibu = ?, alamat_asal = ?, alamat_tujuan = ?,
            status = 'diajukan',
            alasan = NULL,
            {$tanggal_submit_clause}
            WHERE id_lapor = ? AND id_user = ?";
        
        $stmt = $koneksi->prepare($update_query);
        if ($stmt) {
            $stmt->bind_param('ssssiissssssssssss' . 'sisssssssss' . 'issss' . 'ii', 
                $nama_pelapor,
                $nik_pelapor,
                $no_hp,
                $email,
                $id_kecamatan,
                $id_desa,
                $nama_kecamatan_db,
                $nama_desa_db,
                $jenis_peristiwa,
                $nama_subjek,
                $nik_subjek,
                $tempat_lahir_mati,
                $tanggal_lahir_mati,
                $nama_ayah,
                $nama_ibu,
                $keterangan,
                $dokumen_json,
                $folder_name,
                $pemakaman['jenis_kelamin'],
                $pemakaman['umur'],
                $pemakaman['dusun'],
                $pemakaman['rt'],
                $pemakaman['rw'],
                $pemakaman['sebab_kematian'],
                $pemakaman['tanggal_dimakamkan'],
                $pemakaman['lokasi_makam'],
                $pemakaman['nomor_makam'],
                $pemakaman['nama_ahli_waris'],
                $pemakaman['no_hp_ahli_waris'],
                $isian_jenis['anak_ke'],
                $isian_jenis['nik_ayah'],
                $isian_jenis['nik_ibu'],
                $isian_jenis['alamat_asal'],
                $isian_jenis['alamat_tujuan'],
                $laporan_id,
                $user_id
            );
            
            if ($stmt->execute()) {
            logPermohonanStatusHistory(
                $koneksi,
                'tb_laporan_peristiwa',
                $laporan_id,
                'diajukan',
                null,
                (int)($_SESSION['id_user'] ?? 0),
                (string)($_SESSION['role'] ?? 'user'),
                'resubmit'
            );
                $_SESSION['success_message'] = "Laporan peristiwa berhasil diperbarui dan diajukan kembali!";
                header('Location: dasawisma_status_laporan.php');
                exit;
            }
            $stmt->close();
        }
    }
}

// Fungsi helper
function esc($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

function selected($value, $compare) {
    return $value == $compare ? 'selected' : '';
}

function checked($value, $compare) {
    return $value == $compare ? 'checked' : '';
}

// Map jenis dokumen ke label yang lebih baik
function getDocTypeLabel($type) {
    return siprima_laporan_dokumen_label((string)$type);
}

// Map jenis peristiwa ke label
function getJenisPeristiwaLabel($jenis) {
    return siprima_laporan_jenis_label((string)$jenis);
}

$jenis_form = (string)($_POST['jenis_peristiwa'] ?? $laporan['jenis_peristiwa'] ?? '');
$nilai = static fn(string $k): string => (string)($_POST[$k] ?? $laporan[$k] ?? '');
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Laporan Peristiwa</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../user/css/edit_lapor_peristiwa.css">
    <link rel="stylesheet" href="../user/css/mobile_bottom_nav.css?v=20260903-1">
    <link rel="stylesheet" href="../user/css/user_sidebar.css?v=20260824-1">
  <link rel="stylesheet" href="../assets/css/form-kit.css?v=20260922-1">
</head>
<body class="tema-form tema-line">

<div class="layout">
    <!-- SIDEBAR -->
    <?php include __DIR__ . '/dasawisma_sidebar.php'; ?>

    <div class="menu-toggle">☰</div>

    <main class="main">
        <header class="header user-general-header">
            <?php
            require_once __DIR__ . '/dasawisma_header_brand.php';
            render_dasawisma_header_brand('Edit Laporan Peristiwa');
            ?>
            <div class="user-info">
                <span>Hai, <?= esc($_SESSION['nama']) ?></span>
                <button class="logout" id="logoutBtn2">Logout</button>
            </div>
        </header>

        <section class="content">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong>Terjadi kesalahan:</strong>
                    <ul style="margin: 10px 0 0 0; padding-left: 20px;">
                        <?php foreach ($errors as $error): ?>
                            <li><?= esc($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="form-container">
                <div class="form-header">
                    <h2>Edit Laporan Peristiwa #<?= $laporan_id ?></h2>
                    <span class="status-badge">Status: <?= esc(ucfirst($laporan['status'])) ?></span>
                </div>

                <!-- Info Box -->
                <div class="info-box">
                    <p><strong>Petunjuk Pengeditan:</strong></p>
                    <ul>
                        <li>Perbaiki data yang sesuai dengan alasan penolakan</li>
                        <li>Dokumen wajib mengikuti jenis peristiwa (lihat bagian Dokumen Pendukung)</li>
                        <li>Format file yang diperbolehkan: JPG, JPEG, PNG, GIF</li>
                        <li>Ukuran maksimal per file: 1MB</li>
                        <li>Setelah diedit, status akan berubah menjadi "Diajukan"</li>
                    </ul>
                </div>

                <form method="POST" enctype="multipart/form-data" id="editPeristiwaForm">
<?php echo csrf_input(); ?>
                    <!-- Data Pelapor -->
                    <div class="form-section">
                        <h3 class="section-title">Data Pelapor</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Nama Pelapor <span class="required">*</span></label>
                                <input type="text" name="nama_pelapor" class="form-control" 
                                       value="<?= esc($laporan['nama_pelapor'] ?? '') ?>" required readonly>
                            </div>
                            
                            <div class="form-group">
                                <label>NIK Pelapor <span class="required">*</span></label>
                                <input type="text" name="nik_pelapor" class="form-control" 
                                       value="<?= esc($laporan['nik_pelapor'] ?? '') ?>" required readonly>
                            </div>
                            
                            <div class="form-group">
                                <label>No HP <span class="required">*</span></label>
                                <input type="tel" name="no_hp" class="form-control" 
                                       value="<?= esc($laporan['no_hp'] ?? '') ?>" required readonly>
                            </div>
                            
                            <div class="form-group">
                                <label>Email <span class="required">*</span></label>
                                <input type="email" name="email" class="form-control" 
                                       value="<?= esc($laporan['email'] ?? '') ?>" required readonly>
                            </div>
                        </div>
                    </div>

                    <!-- Data Domisili -->
                    <div class="form-section">
                        <h3 class="section-title">Data Domisili</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Kecamatan</label>
                                <input type="text" class="form-control" value="<?= esc($laporan['nama_kecamatan'] ?? '') ?>" readonly>
                            </div>

                            <div class="form-group">
                                <label>Desa</label>
                                <input type="text" class="form-control" value="<?= esc($laporan['nama_desa'] ?? '') ?>" readonly>
                            </div>
                        </div>
                    </div>

                    <!-- Jenis Peristiwa -->
                    <div class="form-section">
                        <h3 class="section-title">Jenis Peristiwa</h3>
                        <div class="form-group">
                            <select name="jenis_peristiwa" class="form-control" required onchange="showPeristiwaInfo()">
                                <option value="">Pilih Jenis Peristiwa</option>
                                <option value="lahir" <?= selected('lahir', $laporan['jenis_peristiwa'] ?? '') ?>>Lahir</option>
                                <option value="mati" <?= selected('mati', $laporan['jenis_peristiwa'] ?? '') ?>>Meninggal Dunia</option>
                                <option value="rentan_adminduk" <?= selected('rentan_adminduk', $laporan['jenis_peristiwa'] ?? '') ?>>Rentan Administrasi Kependudukan</option>
                                <option value="pindah_datang" <?= selected('pindah_datang', $laporan['jenis_peristiwa'] ?? '') ?>>Pindah Datang (sudah tinggal di desa, domisili masih di luar desa)</option>
                            </select>
                        </div>
                        
                        <div id="peristiwaInfo" class="info-box" style="display: none;">
                            <p><strong>Informasi:</strong></p>
                            <div id="infoContent"></div>
                        </div>
                    </div>

                    <!-- Data Subjek -->
                    <div class="form-section">
                        <h3 class="section-title">Data Subjek</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label id="labelNamaSubjek">Nama Subjek <span class="required">*</span></label>
                                <input type="text" name="nama_subjek" class="form-control" 
                                       value="<?= esc($laporan['nama_subjek'] ?? '') ?>" required 
                                       placeholder="Nama lengkap" id="namaSubjekInput">
                            </div>
                            
                            <div class="form-group">
                                <label id="labelNikSubjek">NIK Subjek (Opsional)</label>
                                <input type="text" name="nik_subjek" class="form-control" 
                                       value="<?= esc($laporan['nik_subjek'] ?? '') ?>" 
                                       placeholder="16 digit angka" id="nikSubjekInput" 
                                       oninput="validateNik(this)">
                                <div id="nikError" style="color: #dc3545; font-size: 14px; display: none;">NIK harus 16 digit angka</div>
                            </div>
                            
                            <div class="form-group" data-isian-untuk="lahir mati rentan_adminduk">
                                <label id="labelTempat">Tempat Peristiwa <span class="required">*</span></label>
                                <input type="text" name="tempat_lahir_mati" class="form-control" 
                                       value="<?= esc($laporan['tempat_lahir_mati'] ?? '') ?>" required 
                                       placeholder="Contoh: Kabupaten Gorontalo / Kota Gorontalo">
                            </div>
                            
                            <div class="form-group" data-isian-untuk="lahir mati rentan_adminduk">
                                <label id="labelTanggal">Tanggal Peristiwa <span class="required">*</span></label>
                                <input type="date" name="tanggal_lahir_mati" class="form-control" 
                                       value="<?= esc($laporan['tanggal_lahir_mati'] ?? '') ?>" required 
                                       max="<?= date('Y-m-d') ?>">
                            </div>
                        </div>
                    </div>

                    <!-- Data Orang Tua -->
                    <div class="form-section" data-isian-untuk="lahir mati rentan_adminduk">
                        <h3 class="section-title">Data Orang Tua</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label id="labelAyah">Nama Ayah <span class="required">*</span></label>
                                <input type="text" name="nama_ayah" class="form-control" 
                                       value="<?= esc($laporan['nama_ayah'] ?? '') ?>" required 
                                       placeholder="Nama lengkap ayah">
                            </div>
                            
                            <div class="form-group">
                                <label id="labelIbu">Nama Ibu <span class="required">*</span></label>
                                <input type="text" name="nama_ibu" class="form-control" 
                                       value="<?= esc($laporan['nama_ibu'] ?? '') ?>" required 
                                       placeholder="Nama lengkap ibu">
                            </div>
                        </div>
                    </div>

                    <!-- Data kelahiran tambahan -->
                    <div class="form-section" data-isian-untuk="lahir"<?= $jenis_form === 'lahir' ? '' : ' hidden' ?>>
                        <h3 class="section-title">Data Kelahiran</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Jenis Kelamin Bayi <span class="required">*</span></label>
                                <select name="jenis_kelamin" class="form-control" data-wajib>
                                    <option value="">-- Pilih --</option>
                                    <option value="L" <?= selected('L', $nilai('jenis_kelamin')) ?>>Laki-laki</option>
                                    <option value="P" <?= selected('P', $nilai('jenis_kelamin')) ?>>Perempuan</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Anak Ke- <span class="required">*</span></label>
                                <input type="number" name="anak_ke" min="1" max="20" inputmode="numeric" class="form-control" value="<?= esc($nilai('anak_ke')) ?>" data-wajib>
                            </div>
                            <div class="form-group">
                                <label>NIK Ayah <span class="required">*</span></label>
                                <input type="text" name="nik_ayah" maxlength="16" pattern="[0-9]{16}" inputmode="numeric" placeholder="16 digit angka" class="form-control" value="<?= esc($nilai('nik_ayah')) ?>" data-wajib>
                            </div>
                            <div class="form-group">
                                <label>NIK Ibu <span class="required">*</span></label>
                                <input type="text" name="nik_ibu" maxlength="16" pattern="[0-9]{16}" inputmode="numeric" placeholder="16 digit angka" class="form-control" value="<?= esc($nilai('nik_ibu')) ?>" data-wajib>
                            </div>
                        </div>
                    </div>

                    <!-- Data pindah datang -->
                    <div class="form-section" data-isian-untuk="pindah_datang"<?= $jenis_form === 'pindah_datang' ? '' : ' hidden' ?>>
                        <h3 class="section-title">Data Pindah Datang</h3>
                        <div class="form-group">
                            <label>Alamat Asal (domisili lama) <span class="required">*</span></label>
                            <textarea name="alamat_asal" class="form-control" rows="2" maxlength="255" data-wajib><?= esc($nilai('alamat_asal')) ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>Alamat Tujuan di Desa Ini <span class="required">*</span></label>
                            <textarea name="alamat_tujuan" class="form-control" rows="2" maxlength="255" data-wajib><?= esc($nilai('alamat_tujuan')) ?></textarea>
                            <small>Kecamatan dan desa tujuan otomatis: <strong><?= esc($laporan['nama_kecamatan'] ?? '') ?> / <?= esc($laporan['nama_desa'] ?? '') ?></strong> (wilayah dasawisma).</small>
                        </div>
                    </div>

                    <!-- Data Buku Pokok Pemakaman (khusus laporan kematian) -->
                    <div class="form-section" id="dataPemakaman"<?= ($laporan['jenis_peristiwa'] ?? '') === 'mati' ? '' : ' hidden' ?>>
                        <h3 class="section-title">Data Buku Pokok Pemakaman</h3>
                        <div class="form-grid">
                            <?php foreach (siprima_pemakaman_isian() as $nama_isian => [$label_isian, , $wajib_isian]): ?>
                            <div class="form-group">
                                <label><?= esc($label_isian) ?><?= $wajib_isian ? ' <span class="required">*</span>' : ' (Opsional)' ?></label>
                                <?= siprima_pemakaman_input($nama_isian, $_POST[$nama_isian] ?? $laporan[$nama_isian] ?? '', 'form-control') ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Keterangan -->
                    <div class="form-section">
                        <h3 class="section-title">Keterangan</h3>
                        <div class="form-group">
                            <label>Keterangan Tambahan</label>
                            <textarea name="keterangan" class="form-control" rows="3" 
                                      placeholder="Berikan penjelasan tambahan mengenai peristiwa yang dilaporkan" maxlength="500"><?= esc($laporan['keterangan'] ?? '') ?></textarea>
                        </div>
                    </div>

                    <!-- Dokumen Pendukung -->
                    <div class="form-section">
                        <h3 class="section-title">Dokumen Pendukung</h3>
                        <div style="background: #fef2f2; padding: 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid #fee2e2;">
                            <strong style="color: #b91c1c;">Dokumen Wajib:</strong> pertahankan berkas lama di bawah atau unggah pengganti sesuai jenis peristiwa.
                        </div>
                        <?php foreach (siprima_laporan_jenis_options() as $kode_jenis => $_): ?>
                        <div data-berkas-untuk="<?= esc($kode_jenis) ?>"<?= $jenis_form === $kode_jenis ? '' : ' hidden' ?>>
                            <?php foreach (siprima_laporan_berkas_wajib($kode_jenis) as $tipe_berkas => $label_berkas): ?>
                            <div class="form-group slot-wajib" style="margin-bottom: 15px;" data-tipe="<?= esc($tipe_berkas) ?>">
                                <label><?= esc($label_berkas) ?> <span class="required">*</span></label>
                                <input type="hidden" name="dokumen_wajib_type[]" value="<?= esc($tipe_berkas) ?>">
                                <div class="file-upload">
                                    <label class="file-upload-label">
                                        <i class="fas fa-upload"></i> Unggah / Ganti File
                                        <input type="file" name="dokumen_wajib[]" accept=".jpg,.jpeg,.jfif,.jpe,.png" data-label="<?= esc($label_berkas) ?>">
                                    </label>
                                    <div class="file-preview"><span class="file-name">Belum ada file baru dipilih</span></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endforeach; ?>

                        <!-- Dokumen yang sudah ada -->
                        <?php if (!empty($dokumen_data)): ?>
                        <div class="document-list" id="existing-documents">
                            <h4 style="color: #374151; margin-bottom: 15px; font-size: 16px;">Dokumen yang Sudah Ada:</h4>
                            <?php foreach ($dokumen_data as $index => $doc): ?>
                                <div class="document-item" data-index="<?= $index ?>" data-tipe="<?= esc($doc['type'] ?? '') ?>">
                                    <div class="doc-info">
                                        <?php 
                                        $badge_class = 'badge-' . $doc['type'];
                                        $type_label = getDocTypeLabel($doc['type']);
                                        ?>
                                        <span class="doc-type-badge <?= esc($badge_class) ?>"><?= esc($type_label) ?></span>
                                        <span class="doc-name"><?= esc($doc['original_name']) ?></span>
                                    </div>
                                    <div class="doc-actions">
                                        <input type="checkbox" name="existing_docs[]" value="<?= $index ?>" checked style="margin-right: 10px;">
                                        <?php if (isset($doc['path'])): ?>
                                        <button type="button" class="btn-preview" onclick="previewDocument('<?= esc(siprima_document_token_url(__DIR__ . '/../user', (string)$doc['path']) ?? '') ?>')">
                                            <i class="fas fa-eye"></i> Lihat
                                        </button>
                                        <?php endif; ?>
                                        <button type="button" class="btn-remove-dokumen" onclick="removeExistingDocument(this, <?= $index ?>)">
                                            <i class="fas fa-trash"></i> Hapus
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Dokumen Tambahan -->
                        <div id="dokumen-tambahan-container">
                            <h4 style="color: #374151; margin-bottom: 15px; font-size: 16px;">Tambah Dokumen Baru (Opsional):</h4>
                            <div id="dokumen-tambahan-list">
                                <!-- Dokumen tambahan akan ditambahkan di sini -->
                            </div>
                            <button type="button" class="btn-add" onclick="addDokumenTambahan()">
                                <i class="fas fa-plus"></i> Tambah Dokumen Baru
                            </button>
                        </div>
                    </div>

                    <!-- Alasan Penolakan -->
                    <?php if (!empty($laporan['alasan'])): ?>
                    <div class="form-section">
                        <h3 class="section-title" style="color: #dc2626;">Alasan Penolakan Sebelumnya</h3>
                        <div class="form-group">
                            <div style="background: #fee2e2; padding: 15px; border-radius: 6px; border: 1px solid #fecaca;">
                                <strong>Catatan dari Admin:</strong><br>
                                <?= nl2br(esc($laporan['alasan'])) ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="form-actions">
                        <a href="dasawisma_status_laporan.php" class="btn-cancel">Batal</a>
                        <button type="submit" class="btn-submit">Perbarui dan Ajukan Kembali</button>
                    </div>
                </form>
            </div>
        </section>
    </main>
</div>

<!-- Modal untuk preview dokumen -->
<div id="previewModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 2000; justify-content: center; align-items: center;">
    <div style="background: white; border-radius: 8px; padding: 20px; max-width: 90%; max-height: 90%; overflow: auto;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
            <h3 style="margin: 0;">Preview Dokumen</h3>
            <button onclick="closePreview()" style="background: none; border: none; font-size: 24px; cursor: pointer; color: #666;">×</button>
        </div>
        <div id="previewContent"></div>
    </div>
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
// Toggle Sidebar Menu on Mobile
document.addEventListener('DOMContentLoaded', function() {
    const menuToggle = document.querySelector('.menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    
    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', function() {
            sidebar.classList.toggle('open');
        });
        
        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(event) {
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(event.target) && 
                    !menuToggle.contains(event.target) && 
                    sidebar.classList.contains('open')) {
                    sidebar.classList.remove('open');
                }
            }
        });
    }
    
    // Logout Modal
    const logoutBtn = document.getElementById('logoutBtn');
    const logoutBtn2 = document.getElementById('logoutBtn2');
    const logoutModal = document.getElementById('logoutModal');
    const confirmLogout = document.getElementById('confirmLogout');
    const cancelLogout = document.getElementById('cancelLogout');
    
    function showLogoutModal() {
        logoutModal.classList.add('show');
        document.body.style.overflow = 'hidden';
    }
    
    function hideLogoutModal() {
        logoutModal.classList.remove('show');
        document.body.style.overflow = '';
    }
    
    if (logoutBtn) {
        logoutBtn.addEventListener('click', showLogoutModal);
    }
    
    if (logoutBtn2) {
        logoutBtn2.addEventListener('click', showLogoutModal);
    }
    
    if (confirmLogout) {
        confirmLogout.addEventListener('click', function() {
            window.location.href = '../logout.php';
        });
    }
    
    if (cancelLogout) {
        cancelLogout.addEventListener('click', hideLogoutModal);
    }
    
    // Close modal when clicking outside
    if (logoutModal) {
        logoutModal.addEventListener('click', function(event) {
            if (event.target === logoutModal) {
                hideLogoutModal();
            }
        });
    }
    
    // Close modal with ESC key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape' && logoutModal.classList.contains('show')) {
            hideLogoutModal();
        }
    });
    
    // Tampilkan info berdasarkan jenis peristiwa yang sudah dipilih
    showPeristiwaInfo();

    document.querySelectorAll('.slot-wajib input[type="file"]').forEach(function(input) {
        input.addEventListener('change', function() {
            const preview = this.closest('.slot-wajib').querySelector('.file-preview');
            if (this.files.length > 0) {
                const file = this.files[0];
                const fileSizeMB = (file.size / 1024 / 1024).toFixed(2);
                if (file.size > 1 * 1024 * 1024) {
                    alert(`File ${file.name} terlalu besar (${fileSizeMB} MB). Maksimal 1MB.`);
                    this.value = '';
                    preview.innerHTML = '<span class="file-name">Belum ada file baru dipilih</span>';
                    return;
                }
                preview.innerHTML = `<span class="file-name">${file.name}</span><br><small>Ukuran: ${fileSizeMB} MB</small>`;
            }
        });
    });
});

// Fungsi untuk menampilkan informasi berdasarkan jenis peristiwa
function showPeristiwaInfo() {
    const jenisSelect = document.querySelector('select[name="jenis_peristiwa"]');
    const infoBox = document.getElementById('peristiwaInfo');
    const infoContent = document.getElementById('infoContent');
    
    // Update label berdasarkan jenis peristiwa
    const labelNamaSubjek = document.getElementById('labelNamaSubjek');
    const labelNikSubjek = document.getElementById('labelNikSubjek');
    const labelTempat = document.getElementById('labelTempat');
    const labelTanggal = document.getElementById('labelTanggal');
    const labelAyah = document.getElementById('labelAyah');
    const labelIbu = document.getElementById('labelIbu');
    const namaSubjekInput = document.getElementById('namaSubjekInput');
    
    const jenis = jenisSelect?.value || '<?= $laporan['jenis_peristiwa'] ?? '' ?>';

    // Isian Buku Pokok Pemakaman hanya untuk kematian; required ikut tampil/sembunyi.
    // Bagian yang disembunyikan juga dinonaktifkan agar tidak ikut terkirim (jenis_kelamin ada di lahir & kematian).
    const aturBagian = (el, tampil) => {
        el.hidden = !tampil;
        el.querySelectorAll('input, select, textarea').forEach((x) => {
            x.disabled = !tampil;
            if (x.hasAttribute('data-wajib')) x.required = tampil;
        });
    };
    aturBagian(document.getElementById('dataPemakaman'), jenis === 'mati');
    document.querySelectorAll('[data-isian-untuk]').forEach((el) => aturBagian(el, el.dataset.isianUntuk.split(' ').includes(jenis)));
    document.querySelectorAll('[data-berkas-untuk]').forEach((el) => aturBagian(el, el.dataset.berkasUntuk === jenis));
    document.getElementById('nikSubjekInput').required = jenis === 'pindah_datang';
    
    if (jenis === 'lahir') {
        labelNamaSubjek.innerHTML = 'Nama Bayi <span class="required">*</span>';
        labelNikSubjek.innerHTML = 'NIK Bayi (Opsional)';
        labelTempat.innerHTML = 'Tempat Lahir <span class="required">*</span>';
        labelTanggal.innerHTML = 'Tanggal Lahir <span class="required">*</span>';
        labelAyah.innerHTML = 'Nama Ayah <span class="required">*</span>';
        labelIbu.innerHTML = 'Nama Ibu <span class="required">*</span>';
        namaSubjekInput.placeholder = 'Nama lengkap bayi';
        
        infoContent.innerHTML = `
            <ul>
                <li><strong>Untuk melaporkan kelahiran bayi</strong></li>
                <li>Isi data bayi yang baru lahir</li>
                <li>Isi jenis kelamin, anak ke-, serta nama dan NIK ayah dan ibu</li>
                <li>Dokumen wajib: foto Surat Keterangan Lahir, KK / Surat Keterangan Hilang KK, dan foto warga memegang Surat Keterangan Lahir</li>
                <li>NIK bayi dapat diisi nanti setelah terdaftar di Dukcapil</li>
            </ul>
        `;
        infoBox.style.display = 'block';
        
    } else if (jenis === 'mati') {
        labelNamaSubjek.innerHTML = 'Nama Meninggal <span class="required">*</span>';
        labelNikSubjek.innerHTML = 'NIK Meninggal (Opsional)';
        labelTempat.innerHTML = 'Tempat Meninggal <span class="required">*</span>';
        labelTanggal.innerHTML = 'Tanggal Meninggal <span class="required">*</span>';
        labelAyah.innerHTML = 'Nama Ayah <span class="required">*</span>';
        labelIbu.innerHTML = 'Nama Ibu <span class="required">*</span>';
        namaSubjekInput.placeholder = 'Nama lengkap yang meninggal';
        
        infoContent.innerHTML = `
            <ul>
                <li><strong>Untuk melaporkan kematian seseorang</strong></li>
                <li>Isi data orang yang meninggal dunia</li>
                <li>Dokumen wajib: identitas yang meninggal (KK/KTP) dan foto bersama salah satu keluarga yang meninggal</li>
                <li>Jika NIK tidak diketahui, bisa dikosongkan</li>
            </ul>
        `;
        infoBox.style.display = 'block';
        
    } else if (jenis === 'rentan_adminduk') {
        labelNamaSubjek.innerHTML = 'Nama <span class="required">*</span>';
        labelNikSubjek.innerHTML = 'NIK (Opsional)';
        labelTempat.innerHTML = 'Tempat Lahir <span class="required">*</span>';
        labelTanggal.innerHTML = 'Tanggal Lahir <span class="required">*</span>';
        labelAyah.innerHTML = 'Nama Ayah <span class="required">*</span>';
        labelIbu.innerHTML = 'Nama Ibu <span class="required">*</span>';
        namaSubjekInput.placeholder = 'Nama lengkap';
        
        infoContent.innerHTML = `
            <ul>
                <li><strong>Untuk melaporkan peristiwa rentan administrasi kependudukan</strong></li>
                <li>Untuk warga ODGJ, disabilitas, lansia, atau lainnya yang belum rekam KTP-el atau belum punya data sama sekali</li>
                <li>Isi data lengkap orang yang mengalami kendala administrasi</li>
                <li>Dokumen wajib: foto petugas dasawisma bersama warga tersebut</li>
            </ul>
        `;
        infoBox.style.display = 'block';
        
    } else if (jenis === 'pindah_datang') {
        labelNamaSubjek.innerHTML = 'Nama Kepala Keluarga <span class="required">*</span>';
        labelNikSubjek.innerHTML = 'NIK Kepala Keluarga <span class="required">*</span>';
        namaSubjekInput.placeholder = 'Nama lengkap kepala keluarga';

        infoContent.innerHTML = `
            <ul>
                <li><strong>Untuk warga yang sudah tinggal di desa ini tetapi domisilinya masih di luar desa</strong></li>
                <li>Isi data kepala keluarga, alamat asal, dan alamat tujuan di desa ini</li>
                <li>Dokumen wajib: foto kepala keluarga/warga memegang KTP/KK, KK / Surat Keterangan Hilang KK, dan KTP-el / Surat Keterangan Hilang KTP-el</li>
            </ul>
        `;
        infoBox.style.display = 'block';

    } else {
        infoBox.style.display = 'none';
    }
}


// Validasi NIK
function validateNik(input) {
    const nikError = document.getElementById('nikError');
    const nikValue = input.value.trim();
    
    if (nikValue === '') {
        nikError.style.display = 'none';
        return;
    }
    
    if (!/^[0-9]{16}$/.test(nikValue)) {
        nikError.style.display = 'block';
    } else {
        nikError.style.display = 'none';
    }
}

// Dokumen Tambahan Functions
let dokumenCounter = 0;

// Stabilkan file upload lintas device/browser (terutama mobile/cloud picker)
// dengan mengkloning file ke memori saat dipilih.
async function stabilizeSelectedFile(input) {
    if (!input || !input.files || input.files.length === 0) {
        if (input) input.dataset.fileStable = '1';
        return;
    }

    const original = input.files[0];
    try {
        const buffer = await original.arrayBuffer();
        if (typeof DataTransfer === 'undefined') {
            input.dataset.fileStable = '0';
            return;
        }

        const stableFile = new File(
            [buffer],
            original.name,
            {
                type: original.type || 'application/octet-stream',
                lastModified: Date.now()
            }
        );
        const dataTransfer = new DataTransfer();
        dataTransfer.items.add(stableFile);
        input.files = dataTransfer.files;
        input.dataset.fileStable = '1';
    } catch (err) {
        input.dataset.fileStable = '0';
        console.warn('Gagal menstabilkan file input:', err);
    }
}
function addDokumenTambahan() {
    const container = document.getElementById('dokumen-tambahan-list');
    const newItem = document.createElement('div');
    newItem.className = 'dokumen-tambahan-item';
    newItem.innerHTML = `
        <div class="dokumen-tambahan-header">
            <h4>Dokumen Tambahan #${dokumenCounter + 1}</h4>
            <button type="button" class="btn-remove-dokumen" onclick="removeDokumenTambahan(this)">
                <i class="fas fa-times"></i> Hapus
            </button>
        </div>
        <select name="dokumen_type[]" class="dokumen-type-select">
            <option value="">Pilih Jenis Dokumen</option>
            <option value="surat_keterangan_lahir">Surat Keterangan Lahir</option>
            <option value="kk">Kartu Keluarga</option>
            <option value="ktp">KTP</option>
            <option value="akta_lahir">Akta Lahir</option>
            <option value="akta_kematian">Akta Kematian</option>
            <option value="ijazah">Ijazah</option>
            <option value="buku_nikah">Buku Nikah</option>
            <option value="lainnya">Dokumen Lainnya</option>
        </select>
        <div class="file-upload">
            <label class="file-upload-label">
                <i class="fas fa-upload"></i> Unggah File (Opsional)
                <input type="file" name="dokumen_tambahan[]" accept=".jpg,.jpeg,.jfif,.jpe,.png">
            </label>
            <div class="file-preview">
                <span class="file-name">Belum ada file dipilih</span>
            </div>
        </div>
    `;
    
    container.appendChild(newItem);
    dokumenCounter++;
    
    // Add file change event to the new input
    const fileInput = newItem.querySelector('input[type="file"]');
    const filePreview = newItem.querySelector('.file-preview');
    
    fileInput.addEventListener('change', function() {
        if (this.files.length > 0) {
            const file = this.files[0];
            
            // Validasi ukuran file (1MB)
            if (file.size > 1 * 1024 * 1024) {
                alert(`File ${file.name} terlalu besar. Maksimal 1MB.`);
                this.value = '';
                filePreview.innerHTML = '<span class="file-name">Belum ada file dipilih</span>';
                return;
            }
            
            const fileSizeMB = (file.size / 1024 / 1024).toFixed(2);
            
            filePreview.innerHTML = `
                <span class="file-name">${file.name}</span><br>
                <small>Ukuran: ${fileSizeMB} MB</small>
            `;
        } else {
            filePreview.innerHTML = '<span class="file-name">Belum ada file dipilih</span>';
        }
    });
}

function removeDokumenTambahan(button) {
    const item = button.closest('.dokumen-tambahan-item');
    item.remove();
    dokumenCounter--;
}

function removeExistingDocument(button, index) {
    if (confirm('Apakah Anda yakin ingin menghapus dokumen ini?')) {
        const checkbox = button.closest('.document-item').querySelector('input[type="checkbox"]');
        checkbox.checked = false;
        button.closest('.document-item').style.display = 'none';
    }
}

// Preview Functions
function previewDocument(path) {
    // Pastikan path memiliki /user/ di depannya
    let correctedPath = path;
    
    // Koreksi path jika tidak ada /user/
    if (path.startsWith('uploads/')) {
        correctedPath = 'user/' + path;
    } else if (path.startsWith('/uploads/')) {
        correctedPath = '/user' + path;
    }
    
    // Bangun full URL
    const baseUrl = window.location.origin;
    let fullPath;
    
    if (!correctedPath.startsWith('http') && !correctedPath.startsWith('/')) {
        fullPath = baseUrl + '/' + correctedPath;
    } else if (correctedPath.startsWith('/')) {
        fullPath = baseUrl + correctedPath;
    } else {
        fullPath = correctedPath;
    }
    
    const extension = path.split('.').pop().toLowerCase();
    
    if (['jpg', 'jpeg', 'png', 'gif'].includes(extension)) {
        previewImage(fullPath);
    } else {
        alert('Format file tidak didukung untuk preview. Hanya gambar yang dapat dipreview.');
    }
}

function previewImage(src) {
    const modal = document.getElementById('previewModal');
    const content = document.getElementById('previewContent');
    
    // Tampilkan loading
    content.innerHTML = `
        <div style="text-align: center; padding: 50px;">
            <i class="fas fa-spinner fa-spin" style="font-size: 48px; color: #3b82f6;"></i>
            <p style="margin-top: 20px;">Memuat gambar...</p>
        </div>
    `;
    
    modal.style.display = 'flex';
    
    // Buat elemen gambar
    const img = document.createElement('img');
    img.src = src;
    img.style.maxWidth = '100%';
    img.style.maxHeight = '70vh';
    img.style.display = 'block';
    img.style.margin = '0 auto';
    
    // Handle jika gambar gagal dimuat
    img.onerror = function() {
        content.innerHTML = `
            <div style="text-align: center; padding: 50px;">
                <i class="fas fa-exclamation-triangle" style="font-size: 48px; color: #f59e0b; margin-bottom: 20px;"></i>
                <h4>Gagal memuat gambar</h4>
                <p>Dokumen tidak ditemukan atau tidak dapat diakses.</p>
                <button onclick="window.open('${src}', '_blank')" style="background: #3b82f6; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; margin-top: 15px;">
                    <i class="fas fa-external-link-alt"></i> Buka di Tab Baru
                </button>
            </div>
        `;
    };
    
    // Tambahkan tombol download
    const downloadBtn = document.createElement('button');
    downloadBtn.innerHTML = '<i class="fas fa-download"></i> Download';
    downloadBtn.style.background = '#10b981';
    downloadBtn.style.color = 'white';
    downloadBtn.style.border = 'none';
    downloadBtn.style.padding = '8px 16px';
    downloadBtn.style.borderRadius = '6px';
    downloadBtn.style.cursor = 'pointer';
    downloadBtn.style.marginTop = '15px';
    downloadBtn.onclick = function() {
        window.open(src, '_blank');
    };
    
    content.innerHTML = '';
    content.appendChild(img);
    content.appendChild(document.createElement('br'));
    content.appendChild(downloadBtn);
}

function closePreview() {
    document.getElementById('previewModal').style.display = 'none';
    document.getElementById('previewContent').innerHTML = '';
}

// Delegasi global untuk menstabilkan setiap file yang dipilih.
document.addEventListener('change', function(event) {
    const target = event.target;
    if (!(target instanceof HTMLInputElement)) return;
    if (target.type !== 'file') return;
    stabilizeSelectedFile(target);
});
// Form Validation
document.getElementById('editPeristiwaForm').addEventListener('submit', function(e) {
    let isValid = true;
    
    // Clear previous error states
    document.querySelectorAll('.form-control').forEach(input => {
        input.classList.remove('is-invalid');
    });
    
    // Validate required fields
    const requiredFields = this.querySelectorAll('[required]');
    requiredFields.forEach(field => {
        if (!field.value.trim()) {
            field.classList.add('is-invalid');
            isValid = false;
        }
    });
    
    // Validate NIK jika diisi
    const nikSubjek = document.getElementById('nikSubjekInput').value;
    if (nikSubjek && !/^[0-9]{16}$/.test(nikSubjek)) {
        alert('NIK subjek harus 16 digit angka atau dikosongkan');
        isValid = false;
    }
    
    // Validate tanggal tidak lebih dari hari ini
    const tanggalInput = document.querySelector('input[name="tanggal_lahir_mati"]');
    if (tanggalInput.value) {
        const today = new Date().toISOString().split('T')[0];
        if (tanggalInput.value > today) {
            alert('Tanggal peristiwa tidak boleh lebih dari hari ini');
            isValid = false;
        }
    }
    
    // Validate file sizes for new uploads (1MB)
    const fileInputs = this.querySelectorAll('input[type="file"]');
    for (let input of fileInputs) {
        if (input.files.length > 0) {
            if (input.dataset.fileStable === '0') {
                // Fallback mode: jangan blok submit, karena beberapa browser mobile
                // gagal clone file meski file lokal tetap valid untuk upload normal.
                console.warn(`File "${input.files[0].name}" tidak bisa distabilkan, lanjut upload mode normal.`);
            }            const file = input.files[0];
            if (file.size > 1 * 1024 * 1024) {
                alert(`File ${file.name} terlalu besar (maksimal 1MB)`);
                isValid = false;
                break;
            }
        }
    }

    // Berkas wajib jenis aktif: diunggah baru atau berkas lama bertipe sama dipertahankan.
    const tipeDipertahankan = Array.from(this.querySelectorAll('input[name="existing_docs[]"]:checked'))
        .map((cb) => cb.closest('.document-item')?.dataset.tipe || '');
    this.querySelectorAll('.slot-wajib input[type="file"]:not(:disabled)').forEach((input) => {
        const tipe = input.closest('.slot-wajib').dataset.tipe;
        if (input.files.length === 0 && !tipeDipertahankan.includes(tipe)) {
            alert((input.dataset.label || 'Dokumen wajib') + ' harus diunggah atau dipertahankan.');
            isValid = false;
        }
    });

    if (!isValid) {
        e.preventDefault();
        alert('Harap lengkapi semua bidang yang wajib diisi dan periksa data yang dimasukkan!');
    } else {
        // Konfirmasi sebelum submit
        const confirmSubmit = confirm('Apakah Anda yakin data sudah benar dan siap mengajukan kembali laporan peristiwa?');
        if (!confirmSubmit) {
            e.preventDefault();
        }
    }
});
</script>
<script src="../assets/js/stable-upload.js?v=20261025-1"></script>
<?php include __DIR__ . '/dasawisma_mobile_bottom_nav.php'; ?>
</body>
</html>


