<?php

declare(strict_types=1);

// Layanan Konsultasi Data: pemohon umum (LINE) dan petugas desa (ADD) meminta pengecekan data
// kependudukan; operator kecamatan mengubah status (dengan catatan) dan berkomentar dua arah dengan pemohon.
// Upload memakai helper gambar whistleblowing.php (validasi + re-encode GD) dan disimpan di
// storage/konsultasi_data/ (privat). Riwayat status dicatat di tb_permohonan_status_history.

require_once __DIR__.'/whistleblowing.php';
require_once __DIR__.'/notifikasi.php';
require_once __DIR__.'/../user/status_history_helper.php';

const KD_MAX_KETERANGAN = 1000;
const KD_MAX_JAWABAN = 1000;
const KD_MAX_CATATAN = 1000;
const KD_MAX_DOKUMEN = 3;
const KD_MAX_DOKUMEN_PEMOHON = 5;
const KD_MAX_DICEK = 10;
const KD_MAX_BYTES = 5 * 1024 * 1024;

function kd_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function kd_statuses(): array
{
    return ['diajukan' => 'Diajukan', 'proses_cek' => 'Proses Cek', 'selesai' => 'Selesai'];
}

function kd_status_label(string $status): string
{
    return kd_statuses()[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function kd_format_datetime(?string $value): string
{
    $time = $value ? strtotime($value) : false;

    return $time ? date('d-m-Y H:i', $time).' WITA' : '-';
}

// Status hanya boleh maju satu langkah: diajukan -> proses_cek -> selesai.
function kd_next_status(string $from): ?string
{
    return ['diajukan' => 'proses_cek', 'proses_cek' => 'selesai'][$from] ?? null;
}

function kd_allowed_transition(string $from, string $to): bool
{
    return kd_next_status($from) === $to;
}

// Catatan status: wajib 3-1000 karakter saat Selesai (hasil konsultasi), opsional saat Proses Cek.
// \r\n dinormalisasi agar hitungan sama dengan maxlength di browser (baris baru = 1 karakter).
function kd_normalize_catatan(string $catatan, string $to): string
{
    $catatan = trim(str_replace("\r\n", "\n", $catatan));
    $panjang = mb_strlen($catatan);
    if ($to === 'selesai' && ($panjang < 3 || $panjang > KD_MAX_CATATAN)) {
        throw new InvalidArgumentException('Catatan hasil konsultasi wajib diisi 3-'.KD_MAX_CATATAN.' karakter sebelum status diubah ke Selesai.');
    }
    if ($panjang > KD_MAX_CATATAN) {
        throw new InvalidArgumentException('Catatan maksimal '.KD_MAX_CATATAN.' karakter.');
    }

    return $catatan;
}

// Isi komentar (operator maupun pemohon): 3-1000 karakter.
function kd_normalize_pesan(string $pesan): string
{
    $pesan = trim(str_replace("\r\n", "\n", $pesan));
    if (mb_strlen($pesan) < 3 || mb_strlen($pesan) > KD_MAX_JAWABAN) {
        throw new InvalidArgumentException('Komentar harus terdiri dari 3-'.KD_MAX_JAWABAN.' karakter.');
    }

    return $pesan;
}

// Label penulis komentar untuk tampilan.
function kd_penulis_label(string $role): string
{
    return ['operator' => 'Operator', 'user' => 'Pemohon', 'petugas_desa' => 'Petugas Desa'][$role] ?? 'Pemohon';
}

// Pasangan nama + NIK yang dicek dari POST (nama_dicek[] / nik_dicek[]); baris yang kosong keduanya dibuang.
function kd_dicek_from_post(array $post): array
{
    $names = is_array($post['nama_dicek'] ?? null) ? array_values($post['nama_dicek']) : [];
    $niks = is_array($post['nik_dicek'] ?? null) ? array_values($post['nik_dicek']) : [];
    $rows = [];
    for ($i = 0, $n = max(count($names), count($niks)); $i < $n; $i++) {
        $nama = trim((string) preg_replace('/\s+/u', ' ', is_scalar($names[$i] ?? null) ? (string) $names[$i] : ''));
        $nik = trim(is_scalar($niks[$i] ?? null) ? (string) $niks[$i] : '');
        if ($nama !== '' || $nik !== '') {
            $rows[] = ['nama' => $nama, 'nik' => $nik];
        }
    }

    return $rows;
}

// Validasi isian teks. $fotoCount = jumlah berkas foto pemohon + KTP yang terkirim (wajib tepat satu).
function kd_validate_input(array $post, int $fotoCount): array
{
    $errors = [];
    $dicek = kd_dicek_from_post($post);
    // \r\n dinormalisasi agar hitungan sama dengan maxlength di browser (baris baru = 1 karakter).
    $keterangan = trim(str_replace("\r\n", "\n", (string) ($post['keterangan'] ?? '')));

    if (! $dicek) {
        $errors[] = 'Isi minimal satu data (nama dan NIK) yang dicek.';
    } elseif (count($dicek) > KD_MAX_DICEK) {
        $errors[] = 'Maksimal '.KD_MAX_DICEK.' data yang dicek dalam satu konsultasi.';
    }
    $seen = [];
    foreach (array_slice($dicek, 0, KD_MAX_DICEK) as $i => $row) {
        $label = 'Data ke-'.($i + 1).': ';
        if (mb_strlen($row['nama']) < 3 || mb_strlen($row['nama']) > 100 || ! preg_match('/^[\p{L}\p{M}\s.\',-]+$/u', $row['nama'])) {
            $errors[] = $label.'nama harus 3-100 karakter dan hanya berisi huruf.';
        }
        if (! preg_match('/\A[0-9]{16}\z/', $row['nik'])) {
            $errors[] = $label.'NIK harus 16 digit angka.';
        } elseif (isset($seen[$row['nik']])) {
            $errors[] = $label.'NIK sama dengan data ke-'.$seen[$row['nik']].'.';
        } else {
            $seen[$row['nik']] = $i + 1;
        }
    }
    if ($keterangan === '' || mb_strlen($keterangan) > KD_MAX_KETERANGAN) {
        $errors[] = 'Keterangan wajib diisi dan maksimal '.KD_MAX_KETERANGAN.' karakter.';
    }
    if ($fotoCount !== 1) {
        $errors[] = 'Foto pemohon memegang KTP wajib diunggah (satu foto).';
    }

    return ['errors' => $errors, 'data' => ['dicek' => $dicek, 'keterangan' => $keterangan]];
}

// Validasi berkas unggahan: gambar JPG/PNG (re-encode saat simpan), PDF hanya bila $allowPdf.
function kd_validate_files(array $files, bool $allowPdf, int $max): ?string
{
    if (count($files) > $max) {
        return 'Maksimal '.$max.' berkas untuk setiap kiriman.';
    }
    foreach ($files as $file) {
        $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if ($allowPdf && $extension === 'pdf') {
            $message = null;
            if (! upload_security_validate_uploaded_file($file, $message)) {
                return $message ?: 'Berkas PDF tidak valid.';
            }
            $size = @filesize((string) $file['tmp_name']);
            if (! is_int($size) || $size <= 0 || $size > KD_MAX_BYTES) {
                return 'Ukuran setiap berkas maksimal 5 MB.';
            }
            if (upload_security_detect_mime((string) $file['tmp_name']) !== 'application/pdf') {
                return 'Berkas PDF tidak valid.';
            }
            continue;
        }
        if (! in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            return $allowPdf ? 'Berkas hanya boleh berupa JPG, PNG, atau PDF.' : 'Berkas hanya boleh berupa gambar JPG atau PNG.';
        }
        if ($error = wbs_validate_files([$file])) {
            return $error;
        }
    }

    return null;
}

function kd_generate_code(mysqli $db): string
{
    for ($attempt = 0; $attempt < 6; $attempt++) {
        $code = 'KD-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
        $stmt = $db->prepare('SELECT 1 FROM tb_konsultasi_data WHERE kode_konsultasi=? LIMIT 1');
        if (! $stmt) {
            throw new RuntimeException('Gagal memeriksa kode konsultasi.');
        }
        $stmt->bind_param('s', $code);
        $stmt->execute();
        $exists = (bool) $stmt->get_result()->fetch_row();
        $stmt->close();
        if (! $exists) {
            return $code;
        }
    }
    throw new RuntimeException('Gagal membuat kode konsultasi unik.');
}

// Desa harus berada di kecamatan yang dipilih; mengembalikan nama keduanya atau null.
function kd_resolve_wilayah(mysqli $db, int $kecamatanId, int $desaId): ?array
{
    if ($kecamatanId <= 0 || $desaId <= 0) {
        return null;
    }
    $stmt = $db->prepare('SELECT k.nama_kecamatan,d.nama_desa FROM tb_desa d JOIN tb_kecamatan k ON d.kecamatan_id=k.id WHERE d.id=? AND k.id=?');
    if (! $stmt) {
        return null;
    }
    $stmt->bind_param('ii', $desaId, $kecamatanId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? ['id_kecamatan' => $kecamatanId, 'id_desa' => $desaId, 'nama_kecamatan' => (string) $row['nama_kecamatan'], 'nama_desa' => (string) $row['nama_desa']] : null;
}

// Wilayah petugas desa terkunci pada penugasannya (tb_users), bukan dari form.
function kd_wilayah_petugas_desa(mysqli $db, int $userId): ?array
{
    $stmt = $db->prepare('SELECT id_kecamatan,id_desa FROM tb_users WHERE id=? LIMIT 1');
    if (! $stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? kd_resolve_wilayah($db, (int) $row['id_kecamatan'], (int) $row['id_desa']) : null;
}

function kd_storage_root(): string
{
    return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'konsultasi_data';
}

function kd_cleanup_files(array $paths): void
{
    wbs_cleanup_files($paths);
    foreach (array_unique(array_map('dirname', array_filter($paths, 'is_string'))) as $directory) {
        @rmdir($directory); // hanya berhasil bila folder sudah kosong
    }
}

// Simpan berkas (sudah divalidasi kd_validate_files): gambar di-re-encode GD, PDF dipindahkan.
// Mengembalikan path absolut yang tersimpan agar pemanggil dapat membersihkannya bila transaksi gagal.
function kd_store_files(mysqli $db, int $konsultasiId, ?int $jawabanId, string $jenis, string $code, array $files): array
{
    $directory = kd_storage_root().DIRECTORY_SEPARATOR.preg_replace('/[^A-Z0-9-]/', '', strtoupper($code));
    if ($files && ! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan berkas tidak dapat dibuat.');
    }

    $storedPaths = [];
    try {
        foreach ($files as $file) {
            $tmp = (string) $file['tmp_name'];
            $details = wbs_image_upload_details($tmp);
            $extension = $details['extension'] ?? 'pdf';
            $storedName = bin2hex(random_bytes(16)).'.'.$extension;
            $absolutePath = $directory.DIRECTORY_SEPARATOR.$storedName;
            $storedPaths[] = $absolutePath;
            if ($details !== null) {
                if (! wbs_reencode_image($tmp, $absolutePath, (int) $details['type'])) {
                    throw new RuntimeException('Salah satu berkas gagal melewati pemeriksaan keamanan gambar.');
                }
            } elseif (! move_uploaded_file($tmp, $absolutePath)) {
                throw new RuntimeException('Berkas PDF gagal disimpan.');
            }
            @chmod($absolutePath, 0640);
            clearstatcache(true, $absolutePath);
            $mime = upload_security_detect_mime($absolutePath);
            if (! in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true) || ($details !== null && $mime !== $details['mime'])) {
                throw new RuntimeException('Hasil pemrosesan berkas tidak valid.');
            }
            $relativePath = 'storage/konsultasi_data/'.basename($directory).'/'.$storedName;
            $originalName = mb_substr(basename(str_replace(["\0", "\r", "\n"], '', (string) $file['name'])), 0, 255);
            $size = (int) filesize($absolutePath);
            $stmt = $db->prepare('INSERT INTO tb_konsultasi_lampiran (konsultasi_id,jawaban_id,jenis,original_name,stored_name,file_path,file_size,mime_type) VALUES (?,?,?,?,?,?,?,?)');
            if (! $stmt) {
                throw new RuntimeException('Metadata berkas gagal disiapkan.');
            }
            $stmt->bind_param('iissssis', $konsultasiId, $jawabanId, $jenis, $originalName, $storedName, $relativePath, $size, $mime);
            if (! $stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('Metadata berkas gagal disimpan.');
            }
            $stmt->close();
        }
    } catch (Throwable $exception) {
        kd_cleanup_files($storedPaths);
        throw $exception;
    }

    return $storedPaths;
}

// Simpan pengajuan + berkas dalam satu transaksi. Berkas yang sudah tersimpan dihapus bila gagal.
function kd_create(mysqli $db, int $userId, array $data, array $wilayah, array $fotoFiles, array $docFiles): array
{
    $code = kd_generate_code($db);
    $stored = [];
    $db->begin_transaction();
    try {
        $stmt = $db->prepare('INSERT INTO tb_konsultasi_data (kode_konsultasi,id_user,id_kecamatan,id_desa,nama_kecamatan,nama_desa,nama_dicek,nik_dicek,keterangan) VALUES (?,?,?,?,?,?,?,?,?)');
        if (! $stmt) {
            throw new RuntimeException('Tabel konsultasi data belum tersedia.');
        }
        // Kolom nama_dicek/nik_dicek tabel utama = orang pertama (ringkasan daftar); semua orang di tb_konsultasi_data_dicek.
        $first = $data['dicek'][0];
        $stmt->bind_param('siiisssss', $code, $userId, $wilayah['id_kecamatan'], $wilayah['id_desa'], $wilayah['nama_kecamatan'], $wilayah['nama_desa'], $first['nama'], $first['nik'], $data['keterangan']);
        if (! $stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Konsultasi gagal disimpan.');
        }
        $id = (int) $stmt->insert_id;
        $stmt->close();

        $stmt = $db->prepare('INSERT INTO tb_konsultasi_data_dicek (konsultasi_id,urutan,nama_dicek,nik_dicek) VALUES (?,?,?,?)');
        if (! $stmt) {
            throw new RuntimeException('Tabel data yang dicek belum tersedia.');
        }
        foreach ($data['dicek'] as $i => $row) {
            $urutan = $i + 1;
            $stmt->bind_param('iiss', $id, $urutan, $row['nama'], $row['nik']);
            if (! $stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('Data yang dicek gagal disimpan.');
            }
        }
        $stmt->close();

        $stored = kd_store_files($db, $id, null, 'foto_ktp', $code, $fotoFiles);
        $stored = array_merge($stored, kd_store_files($db, $id, null, 'dokumen', $code, $docFiles));
        if (! $db->commit()) {
            throw new RuntimeException('Konsultasi gagal disimpan.');
        }
    } catch (Throwable $exception) {
        try {
            $db->rollback();
        } catch (Throwable $ignored) {
        }
        kd_cleanup_files($stored);
        throw $exception;
    }
    kd_notify_operators($db, $id, $code, (int) $wilayah['id_kecamatan']);

    return ['id' => $id, 'kode' => $code];
}

function kd_page(string $variant): string
{
    return $variant === 'add' ? 'petugas_desa_konsultasi_data.php' : 'konsultasi_data.php';
}

// Halaman form pengajuan (dibuka dari menu Ajukan Permohonan); kd_page() adalah daftar + detail.
function kd_form_page(string $variant): string
{
    return $variant === 'add' ? 'petugas_desa_konsultasi_data_ajukan.php' : 'konsultasi_data_ajukan.php';
}

function kd_set_flash(string $type, string $message, array $old = []): void
{
    $_SESSION['kd_flash'] = ['type' => $type, 'message' => $message, 'old' => $old];
}

function kd_take_flash(): ?array
{
    $flash = $_SESSION['kd_flash'] ?? null;
    unset($_SESSION['kd_flash']);

    return is_array($flash) ? $flash : null;
}

// Penanganan POST pengajuan untuk kedua pintu ($variant 'line' = pemohon umum, 'add' = petugas desa).
// Pemanggil sudah memeriksa session, role, dan CSRF. Selalu berakhir dengan redirect.
function kd_handle_create_request(mysqli $db, int $userId, string $variant): void
{
    $page = kd_page($variant);
    $old = [];
    try {
        service_hours_guard_submission();
        $fotoFiles = wbs_uploaded_files('foto_ktp');
        $docFiles = wbs_uploaded_files('dokumen');
        $old = ['dicek' => array_slice(kd_dicek_from_post($_POST), 0, KD_MAX_DICEK), 'keterangan' => (string) ($_POST['keterangan'] ?? ''), 'id_kecamatan' => (int) ($_POST['id_kecamatan'] ?? 0), 'id_desa' => (int) ($_POST['id_desa'] ?? 0)];

        $validation = kd_validate_input($_POST, count($fotoFiles));
        if ($validation['errors']) {
            throw new InvalidArgumentException(implode(' ', $validation['errors']));
        }
        $wilayah = $variant === 'add' ? kd_wilayah_petugas_desa($db, $userId) : kd_resolve_wilayah($db, $old['id_kecamatan'], $old['id_desa']);
        if (! $wilayah) {
            throw new InvalidArgumentException($variant === 'add' ? 'Akun Anda belum memiliki penugasan kecamatan dan desa.' : 'Pilih kecamatan dan desa yang sesuai.');
        }
        if ($error = kd_validate_files($fotoFiles, false, 1) ?: kd_validate_files($docFiles, true, KD_MAX_DOKUMEN_PEMOHON)) {
            throw new InvalidArgumentException($error);
        }

        $created = kd_create($db, $userId, $validation['data'], $wilayah, $fotoFiles, $docFiles);
        kd_set_flash('success', 'Konsultasi berhasil dikirim dengan kode '.$created['kode'].'.');
        header('Location: '.$page.'?kode='.rawurlencode($created['kode']));
    } catch (Throwable $exception) {
        error_log('KONSULTASI_CREATE_FAILED user_id='.$userId.' reason='.$exception->getMessage());
        kd_set_flash('error', $exception instanceof InvalidArgumentException ? $exception->getMessage() : 'Konsultasi belum dapat diproses. Silakan coba lagi.', $old);
        header('Location: '.kd_form_page($variant));
    }
    exit;
}

// Penanganan POST komentar pemohon (action=komentar) untuk kedua pintu. Pemanggil sudah memeriksa session,
// role, dan CSRF. Tidak memakai guard jam layanan/aktivasi (sama seperti komentar permohonan lain). Selalu redirect.
function kd_handle_komentar_request(mysqli $db, int $userId, string $variant): void
{
    $code = is_string($_POST['kode'] ?? null) ? trim($_POST['kode']) : '';
    try {
        kd_pemohon_komentar($db, $code, $userId, $variant === 'add' ? 'petugas_desa' : 'user', is_string($_POST['pesan'] ?? null) ? $_POST['pesan'] : '');
        kd_set_flash('success', 'Komentar berhasil dikirim.');
    } catch (Throwable $exception) {
        error_log('KONSULTASI_KOMENTAR_FAILED user_id='.$userId.' reason='.$exception->getMessage());
        kd_set_flash('error', $exception instanceof InvalidArgumentException ? $exception->getMessage() : 'Komentar belum dapat dikirim. Silakan coba lagi.');
    }
    header('Location: '.kd_page($variant).($code !== '' ? '?kode='.rawurlencode($code) : ''));
    exit;
}

// ---- Akses data ----------------------------------------------------------------------------

function kd_get_for_owner(mysqli $db, string $code, int $userId): ?array
{
    $stmt = $db->prepare('SELECT * FROM tb_konsultasi_data WHERE kode_konsultasi=? AND id_user=? LIMIT 1');
    if (! $stmt) {
        return null;
    }
    $stmt->bind_param('si', $code, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    return $row;
}

function kd_list_for_owner(mysqli $db, int $userId): array
{
    $stmt = $db->prepare('SELECT k.kode_konsultasi,k.nama_dicek,k.status,k.created_at,k.updated_at,(SELECT COUNT(*) FROM tb_konsultasi_data_dicek d WHERE d.konsultasi_id=k.id) AS jumlah_dicek FROM tb_konsultasi_data k WHERE k.id_user=? ORDER BY k.updated_at DESC,k.id DESC');
    if (! $stmt) {
        return [];
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

// Semua orang yang dicek pada satu konsultasi (pemanggil sudah memeriksa kepemilikan/wilayah).
function kd_dicek(mysqli $db, int $konsultasiId): array
{
    $stmt = $db->prepare('SELECT nama_dicek,nik_dicek FROM tb_konsultasi_data_dicek WHERE konsultasi_id=? ORDER BY urutan,id');
    if (! $stmt) {
        return [];
    }
    $stmt->bind_param('i', $konsultasiId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

// Label ringkas daftar: nama pertama + jumlah orang lain.
function kd_dicek_ringkas(array $row): string
{
    $lain = max(0, (int) ($row['jumlah_dicek'] ?? 1) - 1);

    return (string) $row['nama_dicek'].($lain > 0 ? ' +'.$lain.' data lainnya' : '');
}

// Data akun pemohon (pemohon umum / petugas desa) untuk blok Data Pemohon dan detail operator.
function kd_akun_pemohon(mysqli $db, int $userId): array
{
    $stmt = $db->prepare('SELECT nama,nik,no_hp,email FROM tb_users WHERE id=? LIMIT 1');
    if (! $stmt) {
        return [];
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();

    return $row;
}

// Komentar dua arah (operator, pemohon umum, petugas desa); operator_id = id penulis.
function kd_jawaban(mysqli $db, int $konsultasiId): array
{
    $stmt = $db->prepare('SELECT j.id,j.pesan,j.penulis_role,j.created_at,u.nama AS nama_penulis FROM tb_konsultasi_jawaban j LEFT JOIN tb_users u ON u.id=j.operator_id WHERE j.konsultasi_id=? ORDER BY j.created_at ASC,j.id ASC');
    if (! $stmt) {
        // Biasanya karena migrasi 20261025_konsultasi_data_catatan_komentar.sql belum dijalankan.
        error_log('Komentar konsultasi gagal dibaca: '.$db->error);

        return [];
    }
    $stmt->bind_param('i', $konsultasiId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

function kd_lampiran(mysqli $db, int $konsultasiId): array
{
    $stmt = $db->prepare('SELECT id,jawaban_id,jenis,original_name,file_size,mime_type FROM tb_konsultasi_lampiran WHERE konsultasi_id=? ORDER BY id');
    if (! $stmt) {
        return [];
    }
    $stmt->bind_param('i', $konsultasiId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

// Tautan berkas: gambar tampil sebagai pratinjau (unduhan tetap lewat konsultasi_file.php yang memeriksa hak akses).
function kd_render_files(array $files, string $fileUrl = '../konsultasi_file.php'): string
{
    if (! $files) {
        return '';
    }
    $html = '<ul class="kd-files">';
    foreach ($files as $file) {
        $url = kd_h($fileUrl.'?id='.(int) $file['id']);
        $label = kd_h($file['original_name']).' <small>('.kd_h(number_format(((int) $file['file_size']) / 1024, 0, ',', '.')).' KB)</small>';
        $preview = str_starts_with((string) $file['mime_type'], 'image/')
            ? '<img src="'.$url.'" alt="Pratinjau '.kd_h($file['original_name']).'" loading="lazy">' : '';
        $html .= '<li><a href="'.$url.'" rel="noopener">'.$preview.'<span>Unduh '.$label.'</span></a></li>';
    }

    return $html.'</ul>';
}

// Kartu berkas operator (pola proses_cetak_ktp): Preview di modal #previewModal lewat ?inline=1, Download tanpa inline.
// Hak akses tetap diperiksa per request oleh konsultasi_file.php. $jenisLabel dipakai SIP MANTAP (sip_mantap_file.php).
function kd_dokumen_kartu(array $file, string $fileUrl = '../konsultasi_file.php', ?string $jenisLabel = null): string
{
    $url = $fileUrl.'?id='.(int) $file['id'];
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'][(string) $file['mime_type']] ?? '';
    $jenis = $jenisLabel ?? ['foto_ktp' => 'Foto memegang KTP', 'dokumen' => 'Dokumen pendukung', 'bukti_operator' => 'Bukti operator'][(string) ($file['jenis'] ?? '')] ?? 'Berkas';
    $nama = (string) $file['original_name'];
    $tampil = mb_strlen($nama) > 25 ? mb_substr($nama, 0, 22).'...' : $nama;
    $preview = $ext !== '' ? 'previewDokumen('.kd_h(json_encode($url.'&inline=1')).', \''.$ext.'\')' : '';

    return '<div class="dokumen-card"'.($preview !== '' ? ' onclick="'.$preview.'"' : '').'>'
        .($ext === 'jpg' || $ext === 'png'
            ? '<div class="dokumen-icon dokumen-icon--gambar"><img class="dokumen-thumbnail" src="'.kd_h($url.'&inline=1').'" alt="Pratinjau '.kd_h($jenis).'" loading="lazy" decoding="async"></div>'
            : '<div class="dokumen-icon">'.($ext === 'pdf' ? '📄' : '🖼️').'</div>')
        .'<div class="dokumen-name" title="'.kd_h($nama).'">'.kd_h($tampil).'</div>'
        .'<div class="dokumen-type">'.kd_h($jenis).' ('.kd_h(number_format(((int) $file['file_size']) / 1024, 0, ',', '.')).' KB)</div>'
        .'<div class="dokumen-actions">'
        .($preview !== '' ? '<button type="button" class="btn-preview" onclick="event.stopPropagation(); '.$preview.'">Preview</button>' : '')
        .'<a href="'.kd_h($url).'" class="btn-download" onclick="event.stopPropagation()">Download</a>'
        .'</div></div>';
}

// ---- Sisi operator kecamatan ---------------------------------------------------------------

// ID kecamatan tugas operator; kosong bila bukan operator kecamatan (menu hanya untuk tipe ini).
function kd_operator_kecamatan_ids(): array
{
    if (($_SESSION['operator_type'] ?? '') !== 'kecamatan' || ! is_array($_SESSION['kecamatan_tugas'] ?? null)) {
        return [];
    }

    return array_values(array_unique(array_filter(array_map('intval', $_SESSION['kecamatan_tugas']), static fn (int $id): bool => $id > 0)));
}

function kd_in_placeholders(array $values): string
{
    return implode(',', array_fill(0, count($values), '?'));
}

function kd_operator_get(mysqli $db, int $id, array $kecIds, bool $lock = false): ?array
{
    if ($id <= 0 || ! $kecIds) {
        return null;
    }
    $sql = 'SELECT * FROM tb_konsultasi_data WHERE id=? AND id_kecamatan IN ('.kd_in_placeholders($kecIds).') LIMIT 1'.($lock ? ' FOR UPDATE' : '');
    $stmt = $db->prepare($sql);
    if (! $stmt) {
        return null;
    }
    $params = array_merge([$id], $kecIds);
    $stmt->bind_param(str_repeat('i', count($params)), ...$params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    return $row;
}

// Daftar + statistik untuk operator, dibatasi kecamatan tugas.
function kd_operator_list(mysqli $db, array $kecIds, string $status, string $search, int $page, int $perPage): array
{
    $result = ['rows' => [], 'total' => 0, 'stats' => ['total' => 0, 'diajukan' => 0, 'proses_cek' => 0, 'selesai' => 0]];
    if (! $kecIds) {
        return $result;
    }
    $in = kd_in_placeholders($kecIds);
    $types = str_repeat('i', count($kecIds));

    $stmt = $db->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(status='diajukan'),0) AS diajukan, COALESCE(SUM(status='proses_cek'),0) AS proses_cek, COALESCE(SUM(status='selesai'),0) AS selesai FROM tb_konsultasi_data WHERE id_kecamatan IN ($in)");
    if ($stmt) {
        $stmt->bind_param($types, ...$kecIds);
        $stmt->execute();
        $result['stats'] = array_map('intval', $stmt->get_result()->fetch_assoc() ?: $result['stats']);
        $stmt->close();
    }

    $where = "k.id_kecamatan IN ($in)";
    $params = $kecIds;
    if (isset(kd_statuses()[$status])) {
        $where .= ' AND k.status=?';
        $params[] = $status;
        $types .= 's';
    }
    if ($search !== '') {
        $where .= ' AND (k.nama_dicek LIKE ? OR k.nik_dicek LIKE ? OR k.kode_konsultasi LIKE ? OR EXISTS (SELECT 1 FROM tb_konsultasi_data_dicek d WHERE d.konsultasi_id=k.id AND (d.nama_dicek LIKE ? OR d.nik_dicek LIKE ?)))';
        $like = '%'.addcslashes($search, '%_\\').'%';
        array_push($params, $like, $like, $like, $like, $like);
        $types .= 'sssss';
    }

    $stmt = $db->prepare("SELECT COUNT(*) AS n FROM tb_konsultasi_data k WHERE $where");
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result['total'] = (int) ($stmt->get_result()->fetch_assoc()['n'] ?? 0);
        $stmt->close();
    }

    $offset = max(0, ($page - 1) * $perPage);
    $stmt = $db->prepare("SELECT k.id,k.kode_konsultasi,k.nama_dicek,k.nik_dicek,k.nama_kecamatan,k.nama_desa,k.status,k.created_at,k.updated_at,u.nama AS nama_pemohon,u.role AS role_pemohon,(SELECT COUNT(*) FROM tb_konsultasi_data_dicek d WHERE d.konsultasi_id=k.id) AS jumlah_dicek FROM tb_konsultasi_data k LEFT JOIN tb_users u ON u.id=k.id_user WHERE $where ORDER BY (k.status='selesai') ASC,k.created_at DESC,k.id DESC LIMIT ? OFFSET ?");
    if ($stmt) {
        $listParams = array_merge($params, [$perPage, $offset]);
        $stmt->bind_param($types.'ii', ...$listParams);
        $stmt->execute();
        $result['rows'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }

    return $result;
}

// Riwayat konsultasi masih kosong: catat dulu waktu pengajuan asli (created_at) agar tracking tetap dimulai
// dari "Diajukan" walau event pertama adalah komentar/pembaruan (pola service_tracking.php serviceTrackingUpdate).
// Dipanggil di dalam transaksi, setelah baris konsultasi dikunci. $table juga dipakai SIP MANTAP ('tb_sip_mantap').
function kd_riwayat_awal(mysqli $db, array $row, string $table = 'tb_konsultasi_data'): void
{
    $id = (int) $row['id'];
    $stmt = $db->prepare("SELECT 1 FROM tb_permohonan_status_history WHERE source_table=? AND permohonan_id=? LIMIT 1");
    if (! $stmt) {
        throw new RuntimeException('Riwayat pelayanan gagal dibaca.');
    }
    $stmt->bind_param('si', $table, $id);
    $stmt->execute();
    $ada = (bool) $stmt->get_result()->fetch_row();
    $stmt->close();
    if ($ada || empty($row['created_at'])) {
        return;
    }
    $userId = (int) $row['id_user'];
    $createdAt = (string) $row['created_at'];
    $stmt = $db->prepare("INSERT INTO tb_permohonan_status_history (source_table, permohonan_id, status, actor_id, actor_role, event_type, created_at) VALUES (?, ?, 'diajukan', ?, 'pemohon', 'submission', ?)");
    if (! $stmt) {
        throw new RuntimeException('Riwayat pelayanan gagal dicatat.');
    }
    $stmt->bind_param('siis', $table, $id, $userId, $createdAt);
    $ok = $stmt->execute();
    $stmt->close();
    if (! $ok) {
        throw new RuntimeException('Gagal mencatat waktu pengajuan.');
    }
}

// Komentar operator + screenshot opsional (maks 3). Status tidak berubah; tetap terbuka walau Selesai.
// Riwayat pelayanan hanya mencatat bahwa komentar dikirim (tanpa isi).
function kd_operator_answer(mysqli $db, array $kecIds, int $id, int $operatorId, string $pesan, array $files): array
{
    $pesan = kd_normalize_pesan($pesan);
    if ($error = kd_validate_files($files, false, KD_MAX_DOKUMEN)) {
        throw new InvalidArgumentException($error);
    }
    // DDL (CREATE TABLE IF NOT EXISTS) memicu implicit commit, jadi dipastikan sebelum transaksi dimulai.
    if (! ensurePermohonanStatusHistoryTable($db)) {
        throw new RuntimeException('Riwayat pelayanan belum tersedia.');
    }

    $stored = [];
    $db->begin_transaction();
    try {
        $row = kd_operator_get($db, $id, $kecIds, true);
        if (! $row) {
            throw new InvalidArgumentException('Konsultasi tidak ditemukan atau bukan dari wilayah tugas Anda.');
        }
        $stmt = $db->prepare("INSERT INTO tb_konsultasi_jawaban (konsultasi_id,operator_id,penulis_role,pesan) VALUES (?,?,'operator',?)");
        if (! $stmt) {
            throw new RuntimeException('Komentar gagal disiapkan.');
        }
        $stmt->bind_param('iis', $id, $operatorId, $pesan);
        if (! $stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Komentar gagal disimpan.');
        }
        $jawabanId = (int) $stmt->insert_id;
        $stmt->close();
        $stored = kd_store_files($db, $id, $jawabanId, 'bukti_operator', (string) $row['kode_konsultasi'], $files);
        kd_riwayat_awal($db, $row);
        if (! logPermohonanStatusHistory($db, 'tb_konsultasi_data', $id, (string) $row['status'], 'Komentar operator dikirim', $operatorId, 'operator', 'progress_update', ['actor_name' => (string) ($_SESSION['nama'] ?? '')])) {
            throw new RuntimeException('Riwayat pelayanan gagal dicatat.');
        }
        if (! $db->commit()) {
            throw new RuntimeException('Komentar gagal disimpan.');
        }
    } catch (Throwable $exception) {
        try {
            $db->rollback();
        } catch (Throwable $ignored) {
        }
        kd_cleanup_files($stored);
        throw $exception;
    }
    kd_notify_user($db, $row, 'Komentar Konsultasi Data', 'Operator mengirim komentar pada konsultasi '.$row['kode_konsultasi'].'.');

    return $row;
}

// Komentar pemohon (pemilik konsultasi: pemohon umum atau petugas desa) - teks saja, tetap terbuka walau Selesai.
// Kepemilikan dicek lewat kd_get_for_owner (kode_konsultasi + id_user), bukan dari role/desa.
function kd_pemohon_komentar(mysqli $db, string $code, int $userId, string $role, string $pesan): array
{
    if (! in_array($role, ['user', 'petugas_desa'], true)) {
        throw new InvalidArgumentException('Peran pengirim komentar tidak valid.');
    }
    $pesan = kd_normalize_pesan($pesan);
    $row = kd_get_for_owner($db, $code, $userId);
    if (! $row) {
        throw new InvalidArgumentException('Konsultasi tidak ditemukan atau bukan milik Anda.');
    }
    $id = (int) $row['id'];
    $stmt = $db->prepare('INSERT INTO tb_konsultasi_jawaban (konsultasi_id,operator_id,penulis_role,pesan) VALUES (?,?,?,?)');
    if (! $stmt) {
        throw new RuntimeException('Komentar gagal disiapkan.');
    }
    $stmt->bind_param('iiss', $id, $userId, $role, $pesan);
    $ok = $stmt->execute();
    $stmt->close();
    if (! $ok) {
        throw new RuntimeException('Komentar gagal disimpan.');
    }
    kd_notify_operators($db, $id, (string) $row['kode_konsultasi'], (int) $row['id_kecamatan'], 'Komentar Konsultasi Data', 'Pemohon mengirim komentar pada konsultasi '.$row['kode_konsultasi'].'.');

    return $row;
}

// Ubah status satu langkah ke depan + catatan (wajib saat Selesai). $expectedFrom mencegah penimpaan bila
// status sudah diubah operator lain. Catatan lama dipertahankan bila catatan baru kosong.
function kd_operator_change_status(mysqli $db, array $kecIds, int $id, int $operatorId, string $expectedFrom, string $to, string $catatan = ''): array
{
    $catatan = kd_normalize_catatan($catatan, $to);
    // DDL (CREATE TABLE IF NOT EXISTS) memicu implicit commit, jadi dipastikan sebelum transaksi dimulai.
    if (! ensurePermohonanStatusHistoryTable($db)) {
        throw new RuntimeException('Riwayat pelayanan belum tersedia.');
    }
    $db->begin_transaction();
    try {
        $row = kd_operator_get($db, $id, $kecIds, true);
        if (! $row) {
            throw new InvalidArgumentException('Konsultasi tidak ditemukan atau bukan dari wilayah tugas Anda.');
        }
        if ((string) $row['status'] !== $expectedFrom) {
            throw new InvalidArgumentException('Status konsultasi telah berubah. Muat ulang halaman.');
        }
        if (! kd_allowed_transition($expectedFrom, $to)) {
            throw new InvalidArgumentException('Status hanya dapat diubah berurutan: Diajukan, Proses Cek, lalu Selesai.');
        }
        $stmt = $db->prepare("UPDATE tb_konsultasi_data SET status=?,catatan=COALESCE(NULLIF(?,''),catatan),selesai_at=IF(?='selesai',NOW(),selesai_at) WHERE id=? AND status=?");
        if (! $stmt) {
            throw new RuntimeException('Status gagal disiapkan.');
        }
        $stmt->bind_param('sssis', $to, $catatan, $to, $id, $expectedFrom);
        $stmt->execute();
        $changed = $stmt->affected_rows === 1;
        $stmt->close();
        if (! $changed) {
            throw new InvalidArgumentException('Status konsultasi telah berubah. Muat ulang halaman.');
        }
        kd_riwayat_awal($db, $row);
        if (! logPermohonanStatusHistory($db, 'tb_konsultasi_data', $id, $to, $catatan !== '' ? $catatan : null, $operatorId, 'operator', 'status_update', ['status_from' => $expectedFrom, 'actor_name' => (string) ($_SESSION['nama'] ?? '')])) {
            throw new RuntimeException('Riwayat status gagal dicatat.');
        }
        if (! $db->commit()) {
            throw new RuntimeException('Status gagal disimpan.');
        }
    } catch (Throwable $exception) {
        try {
            $db->rollback();
        } catch (Throwable $ignored) {
        }
        throw $exception;
    }
    $row['status'] = $to;
    $pesan = $to === 'selesai' ? 'Konsultasi '.$row['kode_konsultasi'].' selesai. Lihat catatan hasil.' : 'Status konsultasi '.$row['kode_konsultasi'].' menjadi '.kd_status_label($to).'.';
    kd_notify_user($db, $row, 'Konsultasi Data: '.kd_status_label($to), $pesan, $to === 'selesai' ? 'success' : 'info');

    return $row;
}

// ---- Notifikasi (tanpa NIK/nama; hanya kode dan status) ------------------------------------

function kd_notify_user(mysqli $db, array $row, string $judul, string $pesan, string $tipe = 'info'): void
{
    try {
        $userId = (int) $row['id_user'];
        $stmt = $db->prepare('SELECT role FROM tb_users WHERE id=? LIMIT 1');
        if (! $stmt) {
            return;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $role = (string) ($stmt->get_result()->fetch_assoc()['role'] ?? '');
        $stmt->close();
        $page = $role === 'petugas_desa' ? 'petugas_desa_konsultasi_data.php' : 'konsultasi_data.php';
        buatNotifikasi($db, $userId, $judul, $pesan, $tipe, $page.'?kode='.rawurlencode((string) $row['kode_konsultasi']));
    } catch (Throwable $exception) {
        error_log('KONSULTASI_NOTIF_USER_FAILED '.$exception->getMessage());
    }
}

// Operator kecamatan yang bertugas di kecamatan terkait (operator bertipe puskesmas tidak punya menu ini).
// $judul/$pesan diisi untuk komentar pemohon; bawaan = pengajuan baru.
function kd_notify_operators(mysqli $db, int $id, string $code, int $kecamatanId, string $judul = 'Konsultasi Data Baru', string $pesan = ''): int
{
    $sent = 0;
    try {
        $stmt = $db->prepare(
            "SELECT DISTINCT u.id FROM tb_users u
             INNER JOIN tb_operator_kecamatan ok ON ok.operator_id=u.id
             WHERE u.role='operator' AND u.is_active=1 AND ok.kecamatan_id=?
               AND NOT EXISTS (SELECT 1 FROM tb_operator_kecamatan p WHERE p.operator_id=u.id AND p.puskes_id IS NOT NULL)"
        );
        if (! $stmt) {
            return 0;
        }
        $stmt->bind_param('i', $kecamatanId);
        $stmt->execute();
        $operators = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($operators as $operator) {
            if (buatNotifikasi($db, (int) $operator['id'], $judul, $pesan !== '' ? $pesan : 'Konsultasi '.$code.' menunggu pengecekan data.', 'info', 'proses_konsultasi_data.php?detail_id='.$id)) {
                $sent++;
            }
        }
    } catch (Throwable $exception) {
        error_log('KONSULTASI_NOTIF_OPERATOR_FAILED '.$exception->getMessage());
    }

    return $sent;
}
