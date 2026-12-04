<?php
// register_petugas_desa.php
require_once 'error_handler.php';
session_start();

// Inisialisasi variabel
$errors = [];
$duplicateAlertMessage = '';
$success = false;
$pendaftaran_id = null;
$formData = [
    'nama' => '',
    'nik' => '',
    'email' => '',
    'no_hp' => '',
    'alamat' => '',
    'id_kecamatan' => '',
    'id_desa' => '',
    'jabatan' => '',
    'keterangan_jabatan' => ''
];

function uploadErrorMessage(int $errorCode): string {
    return match ($errorCode) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas yang diizinkan.',
        UPLOAD_ERR_PARTIAL => 'File terupload sebagian. Silakan coba lagi.',
        UPLOAD_ERR_NO_FILE => 'Tidak ada file yang dipilih.',
        UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary server tidak tersedia.',
        UPLOAD_ERR_CANT_WRITE => 'Server gagal menyimpan file upload.',
        UPLOAD_ERR_EXTENSION => 'Upload dihentikan oleh ekstensi PHP/server.',
        default => 'Terjadi kesalahan upload yang tidak diketahui.'
    };
}

// Bagian pengambilan kecamatan di atas file
include '../app/config/koneksi.php';
require_once __DIR__ . '/../app/security/legal_consent.php';

// Pastikan koneksi tidak null
if (isset($koneksi) && $koneksi instanceof mysqli) {
    $kecamatan_result = $koneksi->query("SELECT id, nama_kecamatan FROM tb_kecamatan ORDER BY nama_kecamatan");
} else {
    $kecamatan_result = false;
    error_log("Gagal mengambil data kecamatan: Objek koneksi tidak valid.");
}

// Proses form jika method POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Ambil data dari form
    $formData = [
        'nama' => isset($_POST['nama']) ? trim($_POST['nama']) : '',
        'nik' => isset($_POST['nik']) ? preg_replace('/[^0-9]/', '', trim($_POST['nik'])) : '',
        'email' => isset($_POST['email']) ? trim($_POST['email']) : '',
        'no_hp' => isset($_POST['no_hp']) ? preg_replace('/[^0-9]/', '', trim($_POST['no_hp'])) : '',
        'alamat' => isset($_POST['alamat']) ? trim($_POST['alamat']) : '',
        'id_kecamatan' => isset($_POST['id_kecamatan']) ? trim($_POST['id_kecamatan']) : '',
        'id_desa' => isset($_POST['id_desa']) ? trim($_POST['id_desa']) : '',
        'jabatan' => isset($_POST['jabatan']) ? trim($_POST['jabatan']) : '',
        'keterangan_jabatan' => isset($_POST['keterangan_jabatan']) ? trim($_POST['keterangan_jabatan']) : ''
    ];

    // Validasi
    if (empty($formData['nama'])) {
        $errors[] = 'Nama lengkap harus diisi';
    } elseif (strlen($formData['nama']) < 3) {
        $errors[] = 'Nama minimal 3 karakter';
    }
    
    if (empty($formData['nik'])) {
        $errors[] = 'NIK harus diisi';
    } elseif (!preg_match("/^[0-9]{16}$/", $formData['nik'])) {
        $errors[] = 'NIK harus 16 digit angka';
    }
    
    if (empty($formData['email'])) {
        $errors[] = 'Email harus diisi';
    } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid';
    }
    
    if (empty($formData['no_hp'])) {
        $errors[] = 'Nomor HP harus diisi';
    } elseif (!preg_match("/^[0-9]{10,13}$/", $formData['no_hp'])) {
        $errors[] = 'Nomor HP harus 10-13 digit angka';
    }
    
    if (empty($formData['alamat'])) {
        $errors[] = 'Alamat harus diisi';
    }
    
    if (empty($formData['id_kecamatan'])) {
        $errors[] = 'Kecamatan harus dipilih';
    }
    
    if (empty($formData['id_desa'])) {
        $errors[] = 'Desa harus dipilih';
    }
    
    if (empty($formData['jabatan'])) {
        $errors[] = 'Jabatan harus dipilih';
    }
    
    if ($formData['jabatan'] === 'lainnya' && empty($formData['keterangan_jabatan'])) {
        $errors[] = 'Silakan sebutkan jabatan Anda';
    }

    // Upload surat tugas
    $surat_tugas = null;
    $file_uploaded = false;
    if (isset($_FILES['surat_tugas']) && $_FILES['surat_tugas']['error'] !== UPLOAD_ERR_NO_FILE) {
        
        if ($_FILES['surat_tugas']['error'] === UPLOAD_ERR_OK) {
            $max_size = 1 * 1024 * 1024; // 1MB
            $allowed_types = [
                'application/pdf',
                'application/x-pdf',
                'application/acrobat',
                'applications/vnd.pdf',
                'text/pdf',
                'application/octet-stream'
            ];
            $tmp_file = $_FILES['surat_tugas']['tmp_name'] ?? '';
            $file_ext = strtolower(pathinfo($_FILES['surat_tugas']['name'], PATHINFO_EXTENSION));
            $file_size = $_FILES['surat_tugas']['size'];

            if ($file_ext !== 'pdf') {
                $errors[] = 'Format file harus PDF (ekstensi .pdf)';
            } elseif (!is_uploaded_file($tmp_file) || !is_readable($tmp_file)) {
                $errors[] = 'File Anda tidak dapat diakses. Pilih ulang file PDF lalu coba lagi.';
            } elseif ($file_size > $max_size) {
                $errors[] = 'Ukuran file maksimal 1MB';
            } else {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $detected_type = $finfo ? (string)finfo_file($finfo, $tmp_file) : '';
                if ($finfo) {
                    finfo_close($finfo);
                }

                $file_header = @file_get_contents($tmp_file, false, null, 0, 5);
                $is_pdf_signature = ($file_header === '%PDF-');
                if (!in_array($detected_type, $allowed_types, true) && !$is_pdf_signature) {
                    $errors[] = 'File harus berupa PDF yang valid';
                } else {
                    $file_uploaded = true;
                }
            }
        } else {
            $errors[] = 'Gagal upload surat tugas: ' . uploadErrorMessage((int)$_FILES['surat_tugas']['error']);
        }
    } else {
        $errors[] = 'Surat tugas wajib diupload';
    }
    
    // Validasi persetujuan
    if (!isset($_POST['agree_terms']) || $_POST['agree_terms'] !== 'on') {
        $errors[] = 'Anda harus menyetujui persyaratan pendaftaran';
    }
    if (!siprima_terms_accepted($_POST)) {
        $errors[] = 'Anda harus menyetujui Syarat & Ketentuan dan Kebijakan Privasi';
    }
    
    // Jika tidak ada error, proses ke database
    if (empty($errors)) {
        
        // Cek apakah NIK/Email sudah terdaftar sebagai user aktif
        $check_user = $koneksi->prepare("SELECT MAX(LOWER(email) = LOWER(?)) AS email_used, MAX(nik = ?) AS nik_used FROM tb_users WHERE LOWER(email) = LOWER(?) OR nik = ?");
        if ($check_user) {
            $check_user->bind_param("ssss", $formData['email'], $formData['nik'], $formData['email'], $formData['nik']);
            $check_user->execute();
            $user_result = $check_user->get_result();
            
            $existing_user = $user_result ? $user_result->fetch_assoc() : null;
            $isEmailUsed = !empty($existing_user['email_used']);
            $isNikUsed = !empty($existing_user['nik_used']);

            if ($isEmailUsed || $isNikUsed) {

                if ($isEmailUsed && $isNikUsed) {
                    $duplicateAlertMessage = 'Email dan NIK sudah terpakai pada akun pengguna.';
                    $errors[] = 'Email dan NIK sudah terpakai pada akun pengguna.';
                } elseif ($isEmailUsed) {
                    $duplicateAlertMessage = 'Email sudah terpakai pada akun pengguna.';
                    $errors[] = 'Email sudah terpakai pada akun pengguna.';
                } elseif ($isNikUsed) {
                    $duplicateAlertMessage = 'NIK sudah terpakai pada akun pengguna.';
                    $errors[] = 'NIK sudah terpakai pada akun pengguna.';
                } else {
                    $duplicateAlertMessage = 'Email atau NIK sudah terpakai pada akun pengguna.';
                    $errors[] = 'Email atau NIK sudah terpakai pada akun pengguna.';
                }
            } else {
                // Cek apakah sudah ada pendaftaran pending dengan NIK/email yang sama
                $check_pending = $koneksi->prepare("SELECT MAX(LOWER(email) = LOWER(?)) AS email_used, MAX(nik = ?) AS nik_used FROM tb_pendaftaran_petugas WHERE (LOWER(email) = LOWER(?) OR nik = ?) AND status = 'pending'");
                if ($check_pending) {
                    $check_pending->bind_param("ssss", $formData['email'], $formData['nik'], $formData['email'], $formData['nik']);
                    $check_pending->execute();
                    $pending_result = $check_pending->get_result();
                    
                    $existing_pending = $pending_result ? $pending_result->fetch_assoc() : null;
                    $isEmailUsed = !empty($existing_pending['email_used']);
                    $isNikUsed = !empty($existing_pending['nik_used']);

                    if ($isEmailUsed || $isNikUsed) {

                        if ($isEmailUsed && $isNikUsed) {
                            $duplicateAlertMessage = 'Email dan NIK sudah terpakai untuk pendaftaran yang masih menunggu verifikasi.';
                            $errors[] = 'Email dan NIK sudah terpakai untuk pendaftaran yang masih menunggu verifikasi.';
                        } elseif ($isEmailUsed) {
                            $duplicateAlertMessage = 'Email sudah terpakai untuk pendaftaran yang masih menunggu verifikasi.';
                            $errors[] = 'Email sudah terpakai untuk pendaftaran yang masih menunggu verifikasi.';
                        } elseif ($isNikUsed) {
                            $duplicateAlertMessage = 'NIK sudah terpakai untuk pendaftaran yang masih menunggu verifikasi.';
                            $errors[] = 'NIK sudah terpakai untuk pendaftaran yang masih menunggu verifikasi.';
                        } else {
                            $duplicateAlertMessage = 'Anda sudah mengajukan pendaftaran sebelumnya. Silakan tunggu verifikasi admin.';
                            $errors[] = 'Anda sudah mengajukan pendaftaran sebelumnya. Silakan tunggu verifikasi admin.';
                        }
                    } else {
                        // Ambil nama kecamatan dan desa
                        $nama_kecamatan = '';
                        $nama_desa = '';
                        
                        $kecamatan_query = $koneksi->prepare("SELECT nama_kecamatan FROM tb_kecamatan WHERE id = ?");
                        if ($kecamatan_query) {
                            $kecamatan_query->bind_param('i', $formData['id_kecamatan']);
                            $kecamatan_query->execute();
                            $kecamatan_result = $kecamatan_query->get_result();
                            if ($kecamatan_row = $kecamatan_result->fetch_assoc()) {
                                $nama_kecamatan = $kecamatan_row['nama_kecamatan'];
                            }
                            $kecamatan_query->close();
                        }
                        
                        $desa_query = $koneksi->prepare("SELECT nama_desa FROM tb_desa WHERE id = ?");
                        if ($desa_query) {
                            $desa_query->bind_param('i', $formData['id_desa']);
                            $desa_query->execute();
                            $desa_result = $desa_query->get_result();
                            if ($desa_row = $desa_result->fetch_assoc()) {
                                $nama_desa = $desa_row['nama_desa'];
                            }
                            $desa_query->close();
                        }
                        
                        // Tentukan jabatan lengkap
                        $jabatan_lengkap = ($formData['jabatan'] === 'lainnya') 
                            ? $formData['keterangan_jabatan'] 
                            : $formData['jabatan'];
                        
                        // **PERBAIKAN: SIMPAN DATA TANPA SURAT_TUGAS DULU**
                        $stmt = $koneksi->prepare("INSERT INTO tb_pendaftaran_petugas 
                            (nama, nik, email, no_hp, alamat, kecamatan_id, nama_kecamatan, desa_id, nama_desa, jabatan, status, terms_accepted_at, terms_version, created_at) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW(), ?, NOW())");
                        
                        if ($stmt) {
                            // **PERBAIKAN: bind_param dengan 10 parameter, bukan 12**
                            $termsVersion = SIPRIMA_TERMS_VERSION;
                            $stmt->bind_param("sssssisisss", 
                                $formData['nama'],
                                $formData['nik'],
                                $formData['email'],
                                $formData['no_hp'],
                                $formData['alamat'],
                                $formData['id_kecamatan'],
                                $nama_kecamatan,
                                $formData['id_desa'],
                                $nama_desa,
                                $jabatan_lengkap,
                                $termsVersion
                            );
                            
                            if ($stmt->execute()) {
                                $pendaftaran_id = $stmt->insert_id;
                                
                                // Handle file upload jika ada
                                if ($file_uploaded && isset($_FILES['surat_tugas'])) {
                                    // Buat nama file sementara
                                    $temp_filename = 'temp_surat_tugas_' . time() . '_' . bin2hex(random_bytes(8)) . '.pdf';
                                    $temp_upload_dir = 'uploads/temp/';
                                    
                                    if (!is_dir($temp_upload_dir)) {
                                        mkdir($temp_upload_dir, 0755, true);
                                    }
                                    
                                    if (move_uploaded_file($_FILES['surat_tugas']['tmp_name'], $temp_upload_dir . $temp_filename)) {
                                        $surat_tugas = [
                                            'temp_path' => $temp_upload_dir . $temp_filename,
                                            'original_name' => $_FILES['surat_tugas']['name']
                                        ];
                                        
                                        // Format nama folder: [nik]_[nama]
                                        $nama_user_clean = preg_replace('/[^a-zA-Z0-9]/', '_', $formData['nama']);
                                        $nik_clean = $formData['nik'];
                                        
                                        $folder_name = $nik_clean . '_' . $nama_user_clean;
                                        
                                        // Buat path folder
                                        $base_upload_dir = 'uploads/petugas_desa/';
                                        $user_folder = $base_upload_dir . $folder_name . '/';
                                        
                                        // Buat folder jika belum ada
                                        if (!is_dir($base_upload_dir)) {
                                            mkdir($base_upload_dir, 0755, true);
                                            
                                            // Tambahkan pengaman otomatis jika file .htaccess belum ada
                                            $htaccess_path = $base_upload_dir . '.htaccess';
                                            if (!file_exists($htaccess_path)) {
                                                $content = "Options -Indexes\n";
                                                $content .= "<FilesMatch \"\\.(?i:php|php3|php4|php5|phtml|pl|py|jsp|asp|sh|cgi)$\">\n";
                                                $content .= "    Order Allow,Deny\n";
                                                $content .= "    Deny from all\n";
                                                $content .= "</FilesMatch>\n";
                                                $content .= "php_flag engine off";
                                                file_put_contents($htaccess_path, $content);
                                            }
                                        }
                                        
                                        if (!is_dir($user_folder)) {
                                            mkdir($user_folder, 0755, true);
                                        }
                                        
                                        // Generate nama file baru
                                        $new_filename = 'surat_tugas_' . $pendaftaran_id . '_' . time() . '.pdf';
                                        $new_filepath = $user_folder . $new_filename;
                                        
                                        // Pindahkan file
                                        if (rename($surat_tugas['temp_path'], $new_filepath)) {
                                            // Update database dengan path file
                                            $update_file = $koneksi->prepare("UPDATE tb_pendaftaran_petugas SET surat_tugas = ? WHERE id = ?");
                                            $update_file->bind_param("si", $new_filepath, $pendaftaran_id);
                                            if (!$update_file->execute()) {
                                                error_log("Error updating file path: " . $update_file->error);
                                            }
                                            $update_file->close();
                                        } else {
                                            error_log("Error moving file from temp to permanent location");
                                        }
                                    } else {
                                        error_log("Error moving uploaded file to temp location");
                                    }
                                }
                                
                                // Generate kode verifikasi
                                $kode_verifikasi = strtoupper(bin2hex(random_bytes(4)));
                                
                                // Simpan kode verifikasi
                                $update_kode = $koneksi->prepare("UPDATE tb_pendaftaran_petugas SET kode_verifikasi = ? WHERE id = ?");
                                $update_kode->bind_param("si", $kode_verifikasi, $pendaftaran_id);
                                $update_kode->execute();
                                $update_kode->close();
                                
                                // Set success
                                $success = true;
                                $_SESSION['pendaftaran_id'] = $pendaftaran_id;
                                $_SESSION['kode_verifikasi'] = $kode_verifikasi;
                                $_SESSION['email_pendaftar'] = $formData['email'];
                                
                            } else {
                                $errors[] = 'Terjadi kesalahan saat menyimpan data: ' . $stmt->error;
                                error_log("Database error: " . $stmt->error);
                            }
                            $stmt->close();
                        } else {
                            $errors[] = 'Terjadi kesalahan dalam persiapan query: ' . $koneksi->error;
                            error_log("Prepare error: " . $koneksi->error);
                        }
                    }
                    $check_pending->close();
                } else {
                    $errors[] = 'Error dalam query pendaftaran pending';
                    error_log("Prepare check_pending error: " . $koneksi->error);
                }
            }
            $check_user->close();
        } else {
            $errors[] = 'Error dalam query cek user';
            error_log("Prepare check_user error: " . $koneksi->error);
        }
    }
}

// Tutup koneksi
if (isset($koneksi)) {
    $koneksi->close();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#114F57">
    <title>Daftar Sebagai Petugas Register Adminduk - ST PRIMA</title>
    <link rel="icon" type="image/png" href="assets/prima1.png">
    <link rel="stylesheet" href="assets/css/daftar_akun.css?v=20261203-3">
</head>
<body class="daftar">

<div class="latar-blob" aria-hidden="true">
    <span class="blob blob-1"></span>
    <span class="blob blob-2"></span>
</div>

<header class="daftar-kepala">
    <a href="index.php" class="pil-beranda" aria-label="Kembali ke halaman utama ST PRIMA">
        <span class="ikon ikon-home" aria-hidden="true"></span>
        <span>Beranda</span>
    </a>
</header>

<main class="daftar-utama">
    <div class="daftar-merek">
        <div class="logo-melayang">
            <img src="assets/prima1.png" alt="Logo ST PRIMA" width="96" height="96">
            <span class="logo-titik" aria-hidden="true"></span>
        </div>
        <h1>ST PRIMA</h1>
        <p>Disdukcapil Kabupaten Gorontalo</p>
    </div>

    <section class="kartu-kaca kartu-kaca--lebar" aria-labelledby="judulDaftar">
        <?php if ($success): ?>
            <!-- Halaman Sukses -->
            <div class="sukses">
                <span class="sukses-ikon"><span class="ikon ikon-cek" aria-hidden="true"></span></span>
                <h2 id="judulDaftar">Pendaftaran Berhasil!</h2>
                <p>Terima kasih telah mendaftar sebagai Petugas Register Adminduk.</p>
                <p><strong>Kode Pendaftaran Anda:</strong></p>
                <span class="kode-daftar"><?= htmlspecialchars((string) ($pendaftaran_id ?? ''), ENT_QUOTES, 'UTF-8') ?></span>

                <p>Data Anda akan diverifikasi oleh admin dalam waktu 1-3 hari kerja.</p>
                <p>Anda akan menerima notifikasi via email ke: <strong><?= htmlspecialchars($formData['email'], ENT_QUOTES, 'UTF-8') ?></strong></p>
                <p>Silakan simpan kode pendaftaran untuk pengecekan status.</p>

                <div class="kotak-info">
                    <h3>Jika ada kendala, hubungi:</h3>
                    <p><strong>WhatsApp:</strong> 0812-4342-5557</p>
                    <p><strong>Email:</strong> dkpskabgor@gmail.com</p>
                </div>

                <a href="login_add.php" class="tombol-kedua">
                    <span class="ikon ikon-masuk" aria-hidden="true"></span>
                    <span>Kembali ke Halaman Login</span>
                </a>
            </div>

        <?php else: ?>
            <!-- Form Pendaftaran -->
            <div class="kartu-kepala">
                <h2 id="judulDaftar"><span aria-hidden="true">📝</span> Pendaftaran Petugas Register Adminduk</h2>
                <p>Daftar sebagai Petugas Register Adminduk untuk mengelola data kependudukan.</p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="kotak-error" role="alert">
                    <strong>Perhatian:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" id="petugasForm" class="form-daftar" onsubmit="return validateForm()">
                <?php echo csrf_input(); ?>
                <h3 class="judul-seksi"><span class="ikon ikon-user" aria-hidden="true"></span>Data Pribadi</h3>

                <div class="grid-2">
                    <div class="grup">
                        <label for="nama">Nama Lengkap</label>
                        <div class="kolom">
                            <span class="ikon ikon-user" aria-hidden="true"></span>
                            <input type="text" name="nama" id="nama"
                                   value="<?= htmlspecialchars($formData['nama'], ENT_QUOTES, 'UTF-8') ?>"
                                   required placeholder="Nama lengkap sesuai KTP" autocomplete="name">
                        </div>
                    </div>

                    <div class="grup">
                        <label for="nik">NIK (Nomor Induk Kependudukan)</label>
                        <div class="kolom kolom--lencana kolom--lencana-lebar">
                            <span class="ikon ikon-kartu" aria-hidden="true"></span>
                            <input type="text" name="nik" id="nik"
                                   value="<?= htmlspecialchars($formData['nik'], ENT_QUOTES, 'UTF-8') ?>"
                                   required placeholder="16 digit NIK" inputmode="numeric" autocomplete="off"
                                   maxlength="16" aria-describedby="nikHint" oninput="validateNikInput()">
                            <div class="counter" id="nikCounter" aria-hidden="true">0/16 digit</div>
                        </div>
                        <div class="input-hint" id="nikHint" aria-live="polite"></div>
                    </div>

                    <div class="grup">
                        <label for="email">Email</label>
                        <div class="kolom">
                            <span class="ikon ikon-mail" aria-hidden="true"></span>
                            <input type="email" name="email" id="email"
                                   value="<?= htmlspecialchars($formData['email'], ENT_QUOTES, 'UTF-8') ?>"
                                   required placeholder="email@contoh.com" autocomplete="email"
                                   aria-describedby="emailHint" oninput="validateEmail(this)">
                        </div>
                        <div class="input-hint" id="emailHint" aria-live="polite"></div>
                    </div>

                    <div class="grup">
                        <label for="no_hp">Nomor HP/WhatsApp</label>
                        <div class="kolom kolom--lencana kolom--lencana-lebar">
                            <span class="ikon ikon-telepon" aria-hidden="true"></span>
                            <input type="tel" name="no_hp" id="no_hp"
                                   value="<?= htmlspecialchars($formData['no_hp'], ENT_QUOTES, 'UTF-8') ?>"
                                   required placeholder="081234567890" inputmode="numeric" autocomplete="tel"
                                   maxlength="13" aria-describedby="noHPHint" oninput="validateNoHPInput()">
                            <div class="counter" id="noHPCounter" aria-hidden="true">0/13 digit</div>
                        </div>
                        <div class="input-hint" id="noHPHint" aria-live="polite"></div>
                    </div>

                    <div class="grup grup--penuh">
                        <label for="alamat">Alamat Lengkap</label>
                        <div class="kolom">
                            <span class="ikon ikon-pin" aria-hidden="true"></span>
                            <textarea name="alamat" id="alamat" rows="3" required placeholder="Alamat tempat tinggal saat ini" autocomplete="street-address"><?= htmlspecialchars($formData['alamat'], ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>
                    </div>
                </div>

                <h3 class="judul-seksi"><span class="ikon ikon-peta" aria-hidden="true"></span>Data Lokasi &amp; Jabatan</h3>

                <div class="grid-2">
                    <div class="grup">
                        <label for="kecamatan">Kecamatan</label>
                        <div class="kolom kolom--pilih">
                            <span class="ikon ikon-peta" aria-hidden="true"></span>
                            <select name="id_kecamatan" id="kecamatan" required onchange="loadDesa()">
                                <option value="">-- Pilih Kecamatan --</option>
                                <?php
                                if (isset($kecamatan_result) && $kecamatan_result && $kecamatan_result->num_rows > 0):
                                    $kecamatan_result->data_seek(0);
                                    while ($kecamatan = $kecamatan_result->fetch_assoc()):
                                ?>
                                    <option value="<?= (int) $kecamatan['id'] ?>"
                                        <?= $formData['id_kecamatan'] == $kecamatan['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($kecamatan['nama_kecamatan'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endwhile; ?>
                                <?php else: ?>
                                    <option value="">Data kecamatan tidak tersedia</option>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>

                    <div class="grup">
                        <label for="desa">Desa</label>
                        <div class="kolom kolom--pilih">
                            <span class="ikon ikon-home" aria-hidden="true"></span>
                            <select name="id_desa" id="desa" required disabled aria-describedby="desaHint">
                                <option value="">-- Pilih Desa --</option>
                                <?php if (!empty($formData['id_desa']) && !empty($formData['id_kecamatan'])): ?>
                                    <option value="<?= htmlspecialchars($formData['id_desa'], ENT_QUOTES, 'UTF-8') ?>" selected>Loading...</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="input-hint" id="desaHint" aria-live="polite">Pilih kecamatan terlebih dahulu</div>
                    </div>

                    <div class="grup">
                        <label for="jabatanSelect">Jabatan di Desa</label>
                        <div class="kolom kolom--pilih">
                            <span class="ikon ikon-tas" aria-hidden="true"></span>
                            <select name="jabatan" id="jabatanSelect" required onchange="toggleJabatanLainnya()">
                                <option value="">-- Pilih Jabatan --</option>
                                <option value="kepala_desa" <?= $formData['jabatan'] == 'kepala_desa' ? 'selected' : '' ?>>Kepala Desa</option>
                                <option value="sekretaris_desa" <?= $formData['jabatan'] == 'sekretaris_desa' ? 'selected' : '' ?>>Sekretaris Desa</option>
                                <option value="kasi_pemerintahan" <?= $formData['jabatan'] == 'kasi_pemerintahan' ? 'selected' : '' ?>>Kasi Pemerintahan</option>
                                <option value="petugas_adminduk" <?= $formData['jabatan'] == 'petugas_adminduk' ? 'selected' : '' ?>>Petugas Admin Kependudukan</option>
                                <option value="ketua_rt" <?= $formData['jabatan'] == 'ketua_rt' ? 'selected' : '' ?>>Ketua RT</option>
                                <option value="sekretaris_rt" <?= $formData['jabatan'] == 'sekretaris_rt' ? 'selected' : '' ?>>Sekretaris RT</option>
                                <option value="lainnya" <?= $formData['jabatan'] == 'lainnya' ? 'selected' : '' ?>>Lainnya</option>
                            </select>
                        </div>
                    </div>

                    <div class="grup" id="keteranganJabatanGroup" style="display: <?= $formData['jabatan'] == 'lainnya' ? 'grid' : 'none' ?>;">
                        <label for="keterangan_jabatan">Jabatan Lainnya</label>
                        <div class="kolom">
                            <span class="ikon ikon-tas" aria-hidden="true"></span>
                            <input type="text" name="keterangan_jabatan" id="keterangan_jabatan"
                                   value="<?= htmlspecialchars($formData['keterangan_jabatan'], ENT_QUOTES, 'UTF-8') ?>"
                                   placeholder="Tuliskan jabatan Anda di desa">
                        </div>
                    </div>
                </div>

                <h3 class="judul-seksi"><span class="ikon ikon-berkas" aria-hidden="true"></span>Dokumen Pendukung</h3>

                <div class="grup">
                    <span class="label" id="labelSuratTugas">Surat Tugas / Surat Pengangkatan</span>
                    <label class="unggah">
                        <span class="ikon ikon-berkas" aria-hidden="true"></span>
                        <span class="unggah-teks">
                            <strong>Pilih File Surat Tugas</strong>
                            <small>Format: PDF (maks. 1MB)</small>
                        </span>
                        <input type="file" name="surat_tugas" id="surat_tugas" accept=".pdf" required aria-labelledby="labelSuratTugas" onchange="displayFileName(this)">
                    </label>
                    <div class="file-name" id="fileName" aria-live="polite">Belum ada file dipilih</div>
                </div>

                <div class="kotak-setuju">
                    <label class="persetujuan">
                        <input type="checkbox" name="agree_terms" id="agree_terms" required>
                        <span>Saya menyetujui bahwa data yang saya berikan adalah benar dan siap menerima konsekuensi hukum jika data yang diberikan ternyata tidak benar.</span>
                    </label>
                    <label class="persetujuan">
                        <input type="checkbox" name="agree_privacy" id="agree_privacy" required>
                        <span>Saya telah membaca dan menyetujui <a href="syarat_ketentuan.php" target="_blank" rel="noopener">Syarat &amp; Ketentuan</a> serta <a href="kebijakan_privasi.php" target="_blank" rel="noopener">Kebijakan Privasi</a> ST PRIMA.</span>
                    </label>
                </div>

                <div class="kotak-info">
                    <h4>Informasi Admin</h4>
                    <p>Jika ada kendala dalam pendaftaran, silakan hubungi:</p>
                    <p><strong>Telepon/WhatsApp:</strong> 0812-4342-5557</p>
                    <p><strong>Email:</strong> dkpskabgor@gmail.com</p>
                </div>

                <div class="aksi aksi--dua">
                    <a href="login_add.php" class="tombol-kedua">
                        <span class="ikon ikon-kembali" aria-hidden="true"></span>
                        <span>Batal</span>
                    </a>
                    <button type="submit" class="tombol-utama btn-submit ikon-kirim">Kirim Pendaftaran</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
</main>

<?php if (!empty($duplicateAlertMessage)): ?>
<script>
window.addEventListener('DOMContentLoaded', function() {
    alert(<?= json_encode($duplicateAlertMessage) ?>);
});
</script>
<?php endif; ?>

<script>
// Fungsi untuk mendapatkan hanya angka dari string
function getNumbersOnly(str) {
    return str.replace(/\D/g, '');
}

// Validasi NIK input
function validateNikInput() {
    const input = document.getElementById('nik');
    const hint = document.getElementById('nikHint');
    const counter = document.getElementById('nikCounter');
    
    // Hanya angka yang diperbolehkan
    const numbers = getNumbersOnly(input.value);
    const numbersLength = numbers.length;
    
    // Update nilai input dengan angka saja
    input.value = numbers.substring(0, 16);
    
    // Update counter
    counter.textContent = `${numbersLength}/16 digit`;
    counter.className = numbersLength === 16 ? 'counter valid' : 'counter invalid';
    
    if (numbersLength === 0) {
        hint.innerHTML = 'Masukkan 16 digit NIK';
        hint.style.color = '#6c757d';
        return false;
    }
    
    if (numbersLength !== 16) {
        hint.innerHTML = `❌ ${numbersLength} digit - Harus tepat 16 digit`;
        hint.style.color = '#dc3545';
        return false;
    }
    
    hint.innerHTML = '✅ NIK valid (16 digit angka)';
    hint.style.color = '#198754';
    return true;
}

// Validasi No HP input
function validateNoHPInput() {
    const input = document.getElementById('no_hp');
    const hint = document.getElementById('noHPHint');
    const counter = document.getElementById('noHPCounter');
    
    // Hanya angka yang diperbolehkan
    const numbers = getNumbersOnly(input.value);
    const numbersLength = numbers.length;
    
    // Update nilai input dengan angka saja
    input.value = numbers.substring(0, 13);
    
    // Update counter
    counter.textContent = `${numbersLength}/13 digit`;
    counter.className = (numbersLength >= 10 && numbersLength <= 13) ? 'counter valid' : 'counter invalid';
    
    if (numbersLength === 0) {
        hint.innerHTML = 'Masukkan 10-13 digit nomor HP';
        hint.style.color = '#6c757d';
        return false;
    }
    
    if (numbersLength < 10 || numbersLength > 13) {
        hint.innerHTML = `❌ ${numbersLength} digit - Harus 10-13 digit`;
        hint.style.color = '#dc3545';
        return false;
    }
    
    hint.innerHTML = '✅ Nomor HP valid';
    hint.style.color = '#198754';
    return true;
}

// Validasi Email
function validateEmail(input) {
    const hint = document.getElementById('emailHint');
    const email = input.value;
    
    if (email.length === 0) {
        hint.innerHTML = 'Masukkan alamat email';
        hint.style.color = '#6c757d';
        return false;
    }
    
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(email)) {
        hint.innerHTML = '❌ Format email tidak valid';
        hint.style.color = '#dc3545';
        return false;
    }
    
    hint.innerHTML = '✅ Format email valid';
    hint.style.color = '#198754';
    return true;
}

// Load desa berdasarkan kecamatan yang dipilih
function loadDesa() {
    const kecamatanSelect = document.getElementById('kecamatan');
    const desaSelect = document.getElementById('desa');
    const desaHint = document.getElementById('desaHint');
    
    const kecamatanId = kecamatanSelect.value;
    
    // Reset desa
    desaSelect.innerHTML = '<option value="">-- Pilih Desa --</option>';
    desaSelect.disabled = true;
    
    if (kecamatanId) {
        desaHint.innerHTML = '<span class="select-loading">Memuat data desa...</span>';
        
        // AJAX request untuk mendapatkan desa
        fetch(`user/get_desa.php?kecamatan_id=${kecamatanId}`)
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.text();
            })
            .then(data => {
                if (data.trim() === '') {
                    throw new Error('Empty response');
                }
                desaSelect.innerHTML = data;
                desaSelect.disabled = false;
                desaHint.innerHTML = `Pilih desa di Kecamatan ${kecamatanSelect.options[kecamatanSelect.selectedIndex].text}`;
                desaHint.style.color = '#198754';
            })
            .catch(error => {
                console.error('Error:', error);
                desaSelect.innerHTML = '<option value="">Gagal memuat data</option>';
                desaHint.innerHTML = '❌ Gagal memuat data desa';
                desaHint.style.color = '#dc3545';
            });
    } else {
        desaHint.innerHTML = 'Pilih kecamatan terlebih dahulu';
        desaHint.style.color = '#6c757d';
    }
}

function toggleJabatanLainnya() {
    const jabatanSelect = document.getElementById('jabatanSelect');
    const keteranganGroup = document.getElementById('keteranganJabatanGroup');
    const keteranganInput = document.getElementById('keterangan_jabatan');
    
    if (jabatanSelect.value === 'lainnya') {
        keteranganGroup.style.display = 'grid';
        keteranganInput.required = true;
    } else {
        keteranganGroup.style.display = 'none';
        keteranganInput.required = false;
        keteranganInput.value = '';
    }
}

function displayFileName(input) {
    const fileName = document.getElementById('fileName');
    if (input.files.length > 0) {
        const file = input.files[0];
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        const mime = String(file.type || '').toLowerCase();
        const isPdfByMime = mime === 'application/pdf' || mime === 'application/x-pdf' || mime === 'application/octet-stream' || mime === '';
        const isPdfByExt = ext === 'pdf';

        fileName.textContent = file.name;
        fileName.style.color = '#198754';
        
        // Validasi ukuran file (client-side)
        const maxSize = 1 * 1024 * 1024; // 1MB
        if (file.size > maxSize) {
            fileName.textContent = 'File terlalu besar (maks 1MB)';
            fileName.style.color = '#dc3545';
            input.value = '';
            return;
        }
        
        // Validasi tipe file
        if (!isPdfByExt || !isPdfByMime) {
            fileName.textContent = 'Hanya file PDF yang diperbolehkan';
            fileName.style.color = '#dc3545';
            input.value = '';
        }
    } else {
        fileName.textContent = 'Belum ada file dipilih';
        fileName.style.color = '#6c757d';
    }
}

// Validasi form sebelum submit
function validateForm() {
    let isValid = true;
    const errors = [];
    
    // Validasi NIK
    if (!validateNikInput()) {
        errors.push('NIK harus tepat 16 digit angka');
        isValid = false;
    }
    
    // Validasi Email
    const email = document.getElementById('email').value;
    if (!validateEmail(document.getElementById('email'))) {
        errors.push('Email tidak valid');
        isValid = false;
    }
    
    // Validasi No HP
    if (!validateNoHPInput()) {
        errors.push('Nomor HP harus 10-13 digit angka');
        isValid = false;
    }
    
    // Validasi Kecamatan
    const kecamatan = document.getElementById('kecamatan').value;
    if (!kecamatan) {
        errors.push('Kecamatan harus dipilih');
        isValid = false;
    }
    
    // Validasi Desa
    const desa = document.getElementById('desa');
    if (!desa.value || desa.value === '' || desa.disabled) {
        errors.push('Desa harus dipilih');
        isValid = false;
    }
    
    // Validasi file
    const fileInput = document.getElementById('surat_tugas');
    if (fileInput.files.length === 0) {
        errors.push('Surat tugas wajib diupload');
        isValid = false;
    } else {
        const maxSize = 1 * 1024 * 1024; // 1MB
        const file = fileInput.files[0];
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        const mime = String(file.type || '').toLowerCase();
        const isPdfByMime = mime === 'application/pdf' || mime === 'application/x-pdf' || mime === 'application/octet-stream' || mime === '';
        const isPdfByExt = ext === 'pdf';
        
        if (!isPdfByExt || !isPdfByMime) {
            errors.push('Format file harus PDF');
            isValid = false;
        }
        
        if (file.size > maxSize) {
            errors.push('Ukuran file terlalu besar (maks 1MB)');
            isValid = false;
        }
    }
    
    // Validasi jabatan
    const jabatan = document.getElementById('jabatanSelect').value;
    if (!jabatan) {
        errors.push('Jabatan harus dipilih');
        isValid = false;
    }
    
    if (jabatan === 'lainnya') {
        const keterangan = document.getElementById('keterangan_jabatan').value;
        if (!keterangan.trim()) {
            errors.push('Silakan sebutkan jabatan Anda');
            isValid = false;
        }
    }
    
    // Validasi checkbox persetujuan
    const agreeTerms = document.getElementById('agree_terms');
    if (!agreeTerms.checked) {
        errors.push('Anda harus menyetujui persyaratan pendaftaran');
        isValid = false;
    }
    if (!document.getElementById('agree_privacy').checked) {
        errors.push('Anda harus menyetujui Syarat & Ketentuan dan Kebijakan Privasi');
        isValid = false;
    }
    
    if (!isValid) {
        alert('Mohon perbaiki kesalahan berikut:\n\n• ' + errors.join('\n• '));
        return false;
    }
    
    // Tampilkan loading
    const submitBtn = document.querySelector('.btn-submit');
    const originalText = submitBtn.innerHTML;
    submitBtn.textContent = 'Mengirim...';
    submitBtn.disabled = true;
    
    return true;
}

// Inisialisasi
document.addEventListener('DOMContentLoaded', function() {
    // Validasi nilai awal jika ada
    if (document.getElementById('nik').value) {
        validateNikInput();
    }
    
    if (document.getElementById('no_hp').value) {
        validateNoHPInput();
    }
    
    // Validasi email awal jika ada
    if (document.getElementById('email').value) {
        validateEmail(document.getElementById('email'));
    }
    
    // Tampilkan/kembalikan nilai jika sudah ada
    toggleJabatanLainnya();
    
    // Load desa jika kecamatan sudah dipilih
    const kecamatanSelect = document.getElementById('kecamatan');
    if (kecamatanSelect.value) {
        loadDesa();
    }
});
</script>

<script src="assets/js/stable-upload.js?v=20261025-1"></script>
<script src="assets/js/cookie_consent.js?v=20261108-1" defer></script>
</body>
</html>
