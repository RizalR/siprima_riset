<?php

declare(strict_types=1);

// SIP MANTAP (Sistem Pelayanan Masyarakat Rentan Administrasi Kependudukan): pemohon umum (LINE) dan petugas desa
// (ADD) melaporkan warga rentan yang belum memiliki dokumen adminduk; operator kecamatan memverifikasi,
// menjadwalkan kunjungan (jemput bola), lalu menyelesaikan atau menolak laporan.
// Memakai helper Konsultasi Data (wilayah, validasi gambar, kecamatan tugas operator). Berkas disimpan di
// storage/sip_mantap/ (privat) dan diunduh lewat ../sip_mantap_file.php. Riwayat di tb_permohonan_status_history.

require_once __DIR__.'/konsultasi_data.php';

const SM_TABEL = 'tb_sip_mantap';
const SM_MAX_KETERANGAN = 1000;
const SM_MAX_CATATAN = 1000;
const SM_MAX_ALASAN = 255;
const SM_MAX_ALAMAT = 255;
const SM_MAX_HASIL = 3;

function sm_kategori(): array
{
    return ['disabilitas' => 'Disabilitas', 'lansia' => 'Lansia', 'odgj' => 'ODGJ', 'sakit_keras' => 'Sakit keras / tidak bisa bangun', 'lainnya' => 'Lainnya'];
}

function sm_statuses(): array
{
    return ['diajukan' => 'Diajukan', 'diverifikasi' => 'Diverifikasi', 'dijadwalkan' => 'Dijadwalkan', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak'];
}

function sm_status_label(string $status): string
{
    return sm_statuses()[$status] ?? ucfirst($status);
}

// Berkas pelapor per kolom form (name="<field>[]"): [label, wajib, maksimal]. Semuanya gambar JPG/PNG.
function sm_slot_berkas(): array
{
    return [
        'foto_ybs' => ['Foto warga yang dilaporkan', true, 1],
        'selfie_wali' => ['Foto selfie wali', true, 1],
        'kk' => ['Kartu Keluarga', false, 1],
        'suket_desa' => ['Surat keterangan dari kantor desa', false, 1],
        'lainnya' => ['Dokumen tambahan', false, 5],
    ];
}

function sm_jenis_label(string $jenis): string
{
    return $jenis === 'hasil_operator' ? 'Hasil pelayanan (operator)' : (sm_slot_berkas()[$jenis][0] ?? 'Berkas');
}

// Langkah berikutnya: maju satu tahap, atau Ditolak dari tahap mana pun yang belum final.
function sm_next_statuses(string $from): array
{
    return ['diajukan' => ['diverifikasi', 'ditolak'], 'diverifikasi' => ['dijadwalkan', 'ditolak'], 'dijadwalkan' => ['selesai', 'ditolak']][$from] ?? [];
}

function sm_allowed_transition(string $from, string $to): bool
{
    return in_array($to, sm_next_statuses($from), true);
}

function sm_teks(array $post, string $key): string
{
    $value = $post[$key] ?? '';

    return is_scalar($value) ? trim((string) preg_replace('/[ \t]+/u', ' ', str_replace("\r\n", "\n", (string) $value))) : '';
}

// Isian teks laporan (tanpa berkas); dipakai juga untuk mengisi ulang form bila validasi gagal.
function sm_input_from_post(array $post): array
{
    $data = [];
    foreach (['nama', 'nik', 'tempat_lahir', 'tanggal_lahir', 'kategori', 'alamat', 'nama_wali', 'hp_wali', 'keterangan'] as $key) {
        $data[$key] = sm_teks($post, $key);
    }
    $data['hp_wali'] = (string) preg_replace('/[\s.-]+/', '', $data['hp_wali']);

    return $data;
}

// $jumlahBerkas = [field => jumlah file terkirim] untuk memeriksa berkas wajib.
function sm_validate_input(array $post, array $jumlahBerkas, ?DateTimeImmutable $hariIni = null): array
{
    $data = sm_input_from_post($post);
    $errors = [];
    $polaNama = '/^[\p{L}\p{M}\s.\',-]+$/u';
    if (mb_strlen($data['nama']) < 3 || mb_strlen($data['nama']) > 100 || ! preg_match($polaNama, $data['nama'])) {
        $errors[] = 'Nama warga harus 3-100 karakter dan hanya berisi huruf.';
    }
    if ($data['nik'] !== '' && ! preg_match('/\A[0-9]{16}\z/', $data['nik'])) {
        $errors[] = 'NIK harus 16 digit angka (kosongkan bila belum punya).';
    }
    if (mb_strlen($data['tempat_lahir']) < 2 || mb_strlen($data['tempat_lahir']) > 100 || ! preg_match($polaNama, $data['tempat_lahir'])) {
        $errors[] = 'Tempat lahir wajib diisi (2-100 karakter, huruf).';
    }
    $hariIni = ($hariIni ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Makassar')))->format('Y-m-d');
    $lahir = DateTimeImmutable::createFromFormat('!Y-m-d', $data['tanggal_lahir']);
    if (! $lahir || $lahir->format('Y-m-d') !== $data['tanggal_lahir'] || $data['tanggal_lahir'] < '1900-01-01' || $data['tanggal_lahir'] > $hariIni) {
        $errors[] = 'Tanggal lahir tidak valid.';
    }
    if (! isset(sm_kategori()[$data['kategori']])) {
        $errors[] = 'Pilih kategori kerentanan.';
    }
    if (mb_strlen($data['alamat']) < 5 || mb_strlen($data['alamat']) > SM_MAX_ALAMAT) {
        $errors[] = 'Alamat lengkap wajib diisi (5-'.SM_MAX_ALAMAT.' karakter).';
    }
    if (mb_strlen($data['nama_wali']) < 3 || mb_strlen($data['nama_wali']) > 100 || ! preg_match($polaNama, $data['nama_wali'])) {
        $errors[] = 'Nama wali harus 3-100 karakter dan hanya berisi huruf.';
    }
    if (! preg_match('/\A(?:\+62|62|0)8[0-9]{7,12}\z/', $data['hp_wali'])) {
        $errors[] = 'No HP wali tidak valid (contoh: 081234567890).';
    }
    if ($data['keterangan'] === '' || mb_strlen($data['keterangan']) > SM_MAX_KETERANGAN) {
        $errors[] = 'Keterangan wajib diisi dan maksimal '.SM_MAX_KETERANGAN.' karakter.';
    }
    foreach (sm_slot_berkas() as $field => [$label, $wajib, $maks]) {
        $jumlah = (int) ($jumlahBerkas[$field] ?? 0);
        if ($wajib && $jumlah < 1) {
            $errors[] = $label.' wajib diunggah.';
        } elseif ($jumlah > $maks) {
            $errors[] = $label.' maksimal '.$maks.' foto.';
        }
    }

    return ['errors' => $errors, 'data' => $data];
}

// Semua berkas pelapor hanya gambar JPG/PNG (validasi + re-encode memakai helper Konsultasi Data / WBS).
function sm_validate_berkas(array $berkas): ?string
{
    foreach (sm_slot_berkas() as $field => [$label, , $maks]) {
        if ($error = kd_validate_files($berkas[$field] ?? [], false, $maks)) {
            return $label.': '.$error;
        }
    }

    return null;
}

function sm_generate_code(mysqli $db): string
{
    for ($attempt = 0; $attempt < 6; $attempt++) {
        $code = 'SM-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
        $stmt = $db->prepare('SELECT 1 FROM tb_sip_mantap WHERE kode=? LIMIT 1');
        if (! $stmt) {
            throw new RuntimeException('Tabel SIP MANTAP belum tersedia.');
        }
        $stmt->bind_param('s', $code);
        $stmt->execute();
        $exists = (bool) $stmt->get_result()->fetch_row();
        $stmt->close();
        if (! $exists) {
            return $code;
        }
    }
    throw new RuntimeException('Gagal membuat kode laporan unik.');
}

function sm_storage_root(): string
{
    return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'sip_mantap';
}

// Simpan berkas yang sudah divalidasi: gambar di-re-encode GD, PDF (hanya hasil operator) dipindahkan.
// Mengembalikan path absolut agar pemanggil dapat membersihkannya bila transaksi gagal.
function sm_store_files(mysqli $db, int $laporanId, string $jenis, string $code, array $files): array
{
    $directory = sm_storage_root().DIRECTORY_SEPARATOR.preg_replace('/[^A-Z0-9-]/', '', strtoupper($code));
    if ($files && ! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan berkas tidak dapat dibuat.');
    }
    $storedPaths = [];
    try {
        foreach ($files as $file) {
            $tmp = (string) $file['tmp_name'];
            $details = wbs_image_upload_details($tmp);
            if ($details === null && $jenis !== 'hasil_operator') {
                throw new RuntimeException('Berkas pelapor harus berupa gambar.');
            }
            $storedName = bin2hex(random_bytes(16)).'.'.($details['extension'] ?? 'pdf');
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
            $relativePath = 'storage/sip_mantap/'.basename($directory).'/'.$storedName;
            $originalName = mb_substr(basename(str_replace(["\0", "\r", "\n"], '', (string) $file['name'])), 0, 255);
            $size = (int) filesize($absolutePath);
            $stmt = $db->prepare('INSERT INTO tb_sip_mantap_lampiran (sip_mantap_id,jenis,original_name,stored_name,file_path,file_size,mime_type) VALUES (?,?,?,?,?,?,?)');
            if (! $stmt) {
                throw new RuntimeException('Metadata berkas gagal disiapkan.');
            }
            $stmt->bind_param('issssis', $laporanId, $jenis, $originalName, $storedName, $relativePath, $size, $mime);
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

// Simpan laporan + berkas dalam satu transaksi; berkas yang sudah tersimpan dihapus bila gagal.
function sm_create(mysqli $db, int $userId, array $data, array $wilayah, array $berkas): array
{
    $code = sm_generate_code($db);
    $nik = $data['nik'] !== '' ? $data['nik'] : null;
    $stored = [];
    $db->begin_transaction();
    try {
        $stmt = $db->prepare('INSERT INTO tb_sip_mantap (kode,id_user,id_kecamatan,id_desa,nama_kecamatan,nama_desa,nama,nik,tempat_lahir,tanggal_lahir,kategori,alamat,nama_wali,hp_wali,keterangan) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        if (! $stmt) {
            throw new RuntimeException('Tabel SIP MANTAP belum tersedia.');
        }
        $stmt->bind_param('siiisssssssssss', $code, $userId, $wilayah['id_kecamatan'], $wilayah['id_desa'], $wilayah['nama_kecamatan'], $wilayah['nama_desa'],
            $data['nama'], $nik, $data['tempat_lahir'], $data['tanggal_lahir'], $data['kategori'], $data['alamat'], $data['nama_wali'], $data['hp_wali'], $data['keterangan']);
        if (! $stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Laporan gagal disimpan.');
        }
        $id = (int) $stmt->insert_id;
        $stmt->close();
        foreach (array_keys(sm_slot_berkas()) as $jenis) {
            $stored = array_merge($stored, sm_store_files($db, $id, $jenis, $code, $berkas[$jenis] ?? []));
        }
        if (! $db->commit()) {
            throw new RuntimeException('Laporan gagal disimpan.');
        }
    } catch (Throwable $exception) {
        try {
            $db->rollback();
        } catch (Throwable $ignored) {
        }
        kd_cleanup_files($stored);
        throw $exception;
    }
    sm_notify_operators($db, $id, $code, (int) $wilayah['id_kecamatan']);

    return ['id' => $id, 'kode' => $code];
}

function sm_page(string $variant): string
{
    return $variant === 'add' ? 'petugas_desa_sip_mantap.php' : 'sip_mantap.php';
}

function sm_form_page(string $variant): string
{
    return $variant === 'add' ? 'petugas_desa_sip_mantap_ajukan.php' : 'sip_mantap_ajukan.php';
}

function sm_set_flash(string $type, string $message, array $old = []): void
{
    $_SESSION['sm_flash'] = ['type' => $type, 'message' => $message, 'old' => $old];
}

function sm_take_flash(): ?array
{
    $flash = $_SESSION['sm_flash'] ?? null;
    unset($_SESSION['sm_flash']);

    return is_array($flash) ? $flash : null;
}

// POST laporan baru untuk kedua pintu ('line' = pemohon umum, 'add' = petugas desa). Pemanggil sudah
// memeriksa session, role, CSRF, dan aktivasi layanan. Selalu berakhir dengan redirect.
function sm_handle_create_request(mysqli $db, int $userId, string $variant): void
{
    $old = [];
    try {
        // Buka 24 jam seperti KIA/Cetak KTP-el; event penutupan dari admin tetap berlaku.
        service_hours_guard_submission(false);
        $old = sm_input_from_post($_POST) + ['id_kecamatan' => (int) ($_POST['id_kecamatan'] ?? 0), 'id_desa' => (int) ($_POST['id_desa'] ?? 0)];
        $berkas = [];
        foreach (array_keys(sm_slot_berkas()) as $field) {
            $berkas[$field] = wbs_uploaded_files($field);
        }
        $validation = sm_validate_input($_POST, array_map('count', $berkas));
        if ($validation['errors']) {
            throw new InvalidArgumentException(implode(' ', $validation['errors']));
        }
        $wilayah = $variant === 'add' ? kd_wilayah_petugas_desa($db, $userId) : kd_resolve_wilayah($db, $old['id_kecamatan'], $old['id_desa']);
        if (! $wilayah) {
            throw new InvalidArgumentException($variant === 'add' ? 'Akun Anda belum memiliki penugasan kecamatan dan desa.' : 'Pilih kecamatan dan desa yang sesuai.');
        }
        if ($error = sm_validate_berkas($berkas)) {
            throw new InvalidArgumentException($error);
        }
        $created = sm_create($db, $userId, $validation['data'], $wilayah, $berkas);
        sm_set_flash('success', 'Laporan SIP MANTAP berhasil dikirim dengan kode '.$created['kode'].'.');
        header('Location: '.sm_page($variant).'?kode='.rawurlencode($created['kode']));
    } catch (Throwable $exception) {
        error_log('SIP_MANTAP_CREATE_FAILED user_id='.$userId.' reason='.$exception->getMessage());
        sm_set_flash('error', $exception instanceof InvalidArgumentException ? $exception->getMessage() : 'Laporan belum dapat diproses. Silakan coba lagi.', $old);
        header('Location: '.sm_form_page($variant));
    }
    exit;
}

// ---- Akses data ----------------------------------------------------------------------------

function sm_get_for_owner(mysqli $db, string $code, int $userId): ?array
{
    $stmt = $db->prepare('SELECT * FROM tb_sip_mantap WHERE kode=? AND id_user=? LIMIT 1');
    if (! $stmt) {
        return null;
    }
    $stmt->bind_param('si', $code, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    return $row;
}

function sm_list_for_owner(mysqli $db, int $userId): array
{
    $stmt = $db->prepare('SELECT id,kode,nama,kategori,nama_kecamatan,nama_desa,keterangan,status,jadwal_kunjungan,catatan,alasan,created_at,updated_at FROM tb_sip_mantap WHERE id_user=? ORDER BY updated_at DESC,id DESC');
    if (! $stmt) {
        return [];
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

// Ringkasan jumlah laporan pelapor: total + per status (kartu ringkasan halaman daftar).
function sm_owner_stats(array $rows): array
{
    $stats = array_fill_keys(array_merge(['total'], array_keys(sm_statuses())), 0);
    foreach ($rows as $row) {
        $stats['total']++;
        if (isset($stats[$row['status'] ?? ''])) {
            $stats[$row['status']]++;
        }
    }

    return $stats;
}

// Saring daftar milik pelapor di PHP (data per akun kecil). Status/kategori di luar daftar diabaikan.
function sm_owner_filter(array $rows, string $status, string $kategori, string $cari): array
{
    $status = isset(sm_statuses()[$status]) ? $status : '';
    $kategori = isset(sm_kategori()[$kategori]) ? $kategori : '';
    $cari = trim($cari);

    return array_values(array_filter($rows, static function (array $row) use ($status, $kategori, $cari): bool {
        if (($status !== '' && $row['status'] !== $status) || ($kategori !== '' && $row['kategori'] !== $kategori)) {
            return false;
        }
        if ($cari === '') {
            return true;
        }
        foreach (['nama', 'kode', 'nama_desa', 'nama_kecamatan'] as $kolom) {
            if (mb_stripos((string) ($row[$kolom] ?? ''), $cari) !== false) {
                return true;
            }
        }

        return false;
    }));
}

// Metadata berkas satu laporan (pemanggil sudah memeriksa kepemilikan/wilayah).
function sm_lampiran(mysqli $db, int $laporanId): array
{
    $stmt = $db->prepare('SELECT id,jenis,original_name,file_size,mime_type FROM tb_sip_mantap_lampiran WHERE sip_mantap_id=? ORDER BY id');
    if (! $stmt) {
        return [];
    }
    $stmt->bind_param('i', $laporanId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

// Komentar satu laporan, terlama dulu (pemanggil sudah memeriksa kepemilikan/wilayah).
function sm_komentar(mysqli $db, int $laporanId): array
{
    $stmt = $db->prepare('SELECT k.id,k.pesan,k.penulis_role,k.created_at,u.nama AS nama_penulis FROM tb_sip_mantap_komentar k LEFT JOIN tb_users u ON u.id=k.penulis_id WHERE k.sip_mantap_id=? ORDER BY k.created_at ASC,k.id ASC');
    if (! $stmt) {
        // Biasanya karena migrasi 20261209_sip_mantap_komentar.sql belum dijalankan.
        error_log('Komentar SIP MANTAP gagal dibaca: '.$db->error);

        return [];
    }
    $stmt->bind_param('i', $laporanId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

function sm_simpan_komentar(mysqli $db, int $laporanId, int $penulisId, string $role, string $pesan): void
{
    $stmt = $db->prepare('INSERT INTO tb_sip_mantap_komentar (sip_mantap_id,penulis_id,penulis_role,pesan) VALUES (?,?,?,?)');
    if (! $stmt) {
        throw new RuntimeException('Komentar gagal disiapkan.');
    }
    $stmt->bind_param('iiss', $laporanId, $penulisId, $role, $pesan);
    $ok = $stmt->execute();
    $stmt->close();
    if (! $ok) {
        throw new RuntimeException('Komentar gagal disimpan.');
    }
}

// Komentar teks dari pelapor; hanya pada laporan miliknya. Terbuka di semua status.
function sm_pemohon_komentar(mysqli $db, string $code, int $userId, string $role, string $pesan): array
{
    if (! in_array($role, ['user', 'petugas_desa'], true)) {
        throw new InvalidArgumentException('Peran pengirim komentar tidak valid.');
    }
    $pesan = kd_normalize_pesan($pesan);
    $row = sm_get_for_owner($db, $code, $userId);
    if (! $row) {
        throw new InvalidArgumentException('Laporan tidak ditemukan atau bukan milik Anda.');
    }
    sm_simpan_komentar($db, (int) $row['id'], $userId, $role, $pesan);
    sm_notify_operators($db, (int) $row['id'], (string) $row['kode'], (int) $row['id_kecamatan'], 'Komentar SIP MANTAP', 'Pelapor mengirim komentar pada laporan '.$row['kode'].'.');

    return $row;
}

// Komentar teks dari operator; hanya laporan di kecamatan tugasnya. Terbuka di semua status.
function sm_operator_komentar(mysqli $db, array $kecIds, int $id, int $operatorId, string $pesan): array
{
    $pesan = kd_normalize_pesan($pesan);
    $row = sm_operator_get($db, $id, $kecIds);
    if (! $row) {
        throw new InvalidArgumentException('Laporan tidak ditemukan di kecamatan tugas Anda.');
    }
    sm_simpan_komentar($db, (int) $row['id'], $operatorId, 'operator', $pesan);
    sm_notify_user($db, $row, 'Komentar SIP MANTAP', 'Operator mengirim komentar pada laporan '.$row['kode'].'.');

    return $row;
}

// POST komentar pelapor untuk kedua pintu. Pemanggil sudah memeriksa session, role, dan CSRF.
function sm_handle_komentar_request(mysqli $db, int $userId, string $variant): void
{
    $code = is_string($_POST['kode'] ?? null) ? trim($_POST['kode']) : '';
    try {
        sm_pemohon_komentar($db, $code, $userId, $variant === 'add' ? 'petugas_desa' : 'user', is_string($_POST['pesan'] ?? null) ? $_POST['pesan'] : '');
        sm_set_flash('success', 'Komentar berhasil dikirim.');
    } catch (Throwable $exception) {
        error_log('SIP_MANTAP_KOMENTAR_FAILED user_id='.$userId.' reason='.$exception->getMessage());
        sm_set_flash('error', $exception instanceof InvalidArgumentException ? $exception->getMessage() : 'Komentar belum dapat dikirim. Silakan coba lagi.');
    }
    header('Location: '.sm_page($variant).($code !== '' ? '?kode='.rawurlencode($code) : ''));
    exit;
}

function sm_format_tanggal(?string $value): string
{
    $time = $value ? strtotime($value) : false;

    return $time ? date('d-m-Y', $time) : '-';
}

// ---- Sisi operator kecamatan (kecamatan tugas dari kd_operator_kecamatan_ids) ------------------

function sm_operator_get(mysqli $db, int $id, array $kecIds, bool $lock = false): ?array
{
    if ($id <= 0 || ! $kecIds) {
        return null;
    }
    $stmt = $db->prepare('SELECT * FROM tb_sip_mantap WHERE id=? AND id_kecamatan IN ('.kd_in_placeholders($kecIds).') LIMIT 1'.($lock ? ' FOR UPDATE' : ''));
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

function sm_operator_list(mysqli $db, array $kecIds, string $status, string $kategori, string $search, int $page, int $perPage): array
{
    $result = ['rows' => [], 'total' => 0, 'stats' => array_fill_keys(array_merge(['total'], array_keys(sm_statuses())), 0)];
    if (! $kecIds) {
        return $result;
    }
    $in = kd_in_placeholders($kecIds);
    $types = str_repeat('i', count($kecIds));

    $stmt = $db->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(status='diajukan'),0) AS diajukan, COALESCE(SUM(status='diverifikasi'),0) AS diverifikasi, COALESCE(SUM(status='dijadwalkan'),0) AS dijadwalkan, COALESCE(SUM(status='selesai'),0) AS selesai, COALESCE(SUM(status='ditolak'),0) AS ditolak FROM tb_sip_mantap WHERE id_kecamatan IN ($in)");
    if ($stmt) {
        $stmt->bind_param($types, ...$kecIds);
        $stmt->execute();
        $result['stats'] = array_map('intval', $stmt->get_result()->fetch_assoc() ?: $result['stats']);
        $stmt->close();
    }

    $where = "s.id_kecamatan IN ($in)";
    $params = $kecIds;
    if (isset(sm_statuses()[$status])) {
        $where .= ' AND s.status=?';
        $params[] = $status;
        $types .= 's';
    }
    if (isset(sm_kategori()[$kategori])) {
        $where .= ' AND s.kategori=?';
        $params[] = $kategori;
        $types .= 's';
    }
    if ($search !== '') {
        $where .= ' AND (s.nama LIKE ? OR s.nik LIKE ? OR s.kode LIKE ? OR s.nama_wali LIKE ?)';
        $like = '%'.addcslashes($search, '%_\\').'%';
        array_push($params, $like, $like, $like, $like);
        $types .= 'ssss';
    }

    $stmt = $db->prepare("SELECT COUNT(*) AS n FROM tb_sip_mantap s WHERE $where");
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result['total'] = (int) ($stmt->get_result()->fetch_assoc()['n'] ?? 0);
        $stmt->close();
    }

    $offset = max(0, ($page - 1) * $perPage);
    $stmt = $db->prepare("SELECT s.id,s.kode,s.nama,s.nik,s.kategori,s.nama_kecamatan,s.nama_desa,s.status,s.jadwal_kunjungan,s.created_at,u.nama AS nama_pelapor,u.role AS role_pelapor FROM tb_sip_mantap s LEFT JOIN tb_users u ON u.id=s.id_user WHERE $where ORDER BY (s.status IN ('selesai','ditolak')) ASC,s.created_at DESC,s.id DESC LIMIT ? OFFSET ?");
    if ($stmt) {
        $listParams = array_merge($params, [$perPage, $offset]);
        $stmt->bind_param($types.'ii', ...$listParams);
        $stmt->execute();
        $result['rows'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }

    return $result;
}

// Isian perubahan status yang sudah dinormalisasi: Dijadwalkan wajib jadwal + catatan, Selesai wajib catatan
// hasil, Ditolak wajib alasan; Diverifikasi catatan opsional. Jadwal 'Y-m-d\TH:i' (input datetime-local, WITA).
function sm_normalize_perubahan(string $to, array $input): array
{
    $catatan = sm_teks($input, 'catatan');
    $alasan = sm_teks($input, 'alasan');
    $jadwal = null;
    if (mb_strlen($catatan) > SM_MAX_CATATAN) {
        throw new InvalidArgumentException('Catatan maksimal '.SM_MAX_CATATAN.' karakter.');
    }
    if ($to === 'dijadwalkan') {
        $waktu = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', sm_teks($input, 'jadwal_kunjungan'), new DateTimeZone('Asia/Makassar'));
        if (! $waktu || $waktu->format('Y-m-d\TH:i') !== sm_teks($input, 'jadwal_kunjungan') || $waktu->format('Y') < '2020' || $waktu > new DateTimeImmutable('+1 year')) {
            throw new InvalidArgumentException('Isi tanggal dan jam kunjungan yang valid.');
        }
        $jadwal = $waktu->format('Y-m-d H:i:s');
    }
    if (in_array($to, ['dijadwalkan', 'selesai'], true) && mb_strlen($catatan) < 3) {
        throw new InvalidArgumentException($to === 'selesai' ? 'Catatan hasil pelayanan wajib diisi (minimal 3 karakter).' : 'Catatan kunjungan wajib diisi (minimal 3 karakter).');
    }
    if ($to === 'ditolak' && (mb_strlen($alasan) < 3 || mb_strlen($alasan) > SM_MAX_ALASAN)) {
        throw new InvalidArgumentException('Alasan penolakan wajib diisi 3-'.SM_MAX_ALASAN.' karakter.');
    }

    return ['catatan' => $to === 'ditolak' ? '' : $catatan, 'alasan' => $to === 'ditolak' ? $alasan : '', 'jadwal' => $jadwal];
}

// Ubah status (lihat sm_next_statuses). $expectedFrom mencegah penimpaan bila status sudah diubah operator lain.
// $files = unggahan hasil (opsional, hanya saat Selesai; gambar/PDF, maksimal SM_MAX_HASIL).
function sm_operator_change_status(mysqli $db, array $kecIds, int $id, int $operatorId, string $expectedFrom, string $to, array $input, array $files = []): array
{
    if (! sm_allowed_transition($expectedFrom, $to)) {
        throw new InvalidArgumentException('Perubahan status tidak diizinkan dari tahap saat ini.');
    }
    $ubah = sm_normalize_perubahan($to, $input);
    if ($files && $to !== 'selesai') {
        throw new InvalidArgumentException('Berkas hasil hanya dapat diunggah saat menyelesaikan laporan.');
    }
    if ($error = kd_validate_files($files, true, SM_MAX_HASIL)) {
        throw new InvalidArgumentException($error);
    }
    // DDL (CREATE TABLE IF NOT EXISTS) memicu implicit commit, jadi dipastikan sebelum transaksi dimulai.
    if (! ensurePermohonanStatusHistoryTable($db)) {
        throw new RuntimeException('Riwayat pelayanan belum tersedia.');
    }
    $stored = [];
    $db->begin_transaction();
    try {
        $row = sm_operator_get($db, $id, $kecIds, true);
        if (! $row) {
            throw new InvalidArgumentException('Laporan tidak ditemukan atau bukan dari wilayah tugas Anda.');
        }
        if ((string) $row['status'] !== $expectedFrom) {
            throw new InvalidArgumentException('Status laporan telah berubah. Muat ulang halaman.');
        }
        $stmt = $db->prepare("UPDATE tb_sip_mantap SET status=?,catatan=COALESCE(NULLIF(?,''),catatan),alasan=NULLIF(?,''),jadwal_kunjungan=COALESCE(?,jadwal_kunjungan),selesai_at=IF(?='selesai',NOW(),selesai_at) WHERE id=? AND status=?");
        if (! $stmt) {
            throw new RuntimeException('Status gagal disiapkan.');
        }
        $stmt->bind_param('sssssis', $to, $ubah['catatan'], $ubah['alasan'], $ubah['jadwal'], $to, $id, $expectedFrom);
        $stmt->execute();
        $changed = $stmt->affected_rows === 1;
        $stmt->close();
        if (! $changed) {
            throw new InvalidArgumentException('Status laporan telah berubah. Muat ulang halaman.');
        }
        $stored = sm_store_files($db, $id, 'hasil_operator', (string) $row['kode'], $files);
        kd_riwayat_awal($db, $row, SM_TABEL);
        $riwayat = $to === 'ditolak' ? $ubah['alasan'] : trim(($ubah['jadwal'] ? 'Jadwal kunjungan: '.date('d-m-Y H:i', (int) strtotime($ubah['jadwal'])).' WITA. ' : '').$ubah['catatan']);
        if (! logPermohonanStatusHistory($db, SM_TABEL, $id, $to, $riwayat !== '' ? $riwayat : null, $operatorId, 'operator', 'status_update', ['status_from' => $expectedFrom, 'actor_name' => (string) ($_SESSION['nama'] ?? '')])) {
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
        kd_cleanup_files($stored);
        throw $exception;
    }
    $row['status'] = $to;
    $pesan = [
        'diverifikasi' => 'Laporan '.$row['kode'].' sudah diverifikasi operator kecamatan.',
        'dijadwalkan' => 'Kunjungan untuk laporan '.$row['kode'].' dijadwalkan pada '.($ubah['jadwal'] ? date('d-m-Y H:i', (int) strtotime($ubah['jadwal'])) : '-').' WITA.',
        'selesai' => 'Laporan '.$row['kode'].' selesai dilayani. Lihat catatan hasil.',
        'ditolak' => 'Laporan '.$row['kode'].' ditolak. Lihat alasan penolakan.',
    ][$to];
    sm_notify_user($db, $row, 'SIP MANTAP: '.sm_status_label($to), $pesan, ['selesai' => 'success', 'ditolak' => 'danger'][$to] ?? 'info');

    return $row;
}

// ---- Notifikasi (tanpa NIK/nama warga; hanya kode dan status) ---------------------------------

function sm_notify_user(mysqli $db, array $row, string $judul, string $pesan, string $tipe = 'info'): void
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
        buatNotifikasi($db, $userId, $judul, $pesan, $tipe, sm_page($role === 'petugas_desa' ? 'add' : 'line').'?kode='.rawurlencode((string) $row['kode']));
    } catch (Throwable $exception) {
        error_log('SIP_MANTAP_NOTIF_USER_FAILED '.$exception->getMessage());
    }
}

// Operator kecamatan yang bertugas di kecamatan laporan (operator puskesmas tidak punya menu ini).
function sm_notify_operators(mysqli $db, int $id, string $code, int $kecamatanId, string $judul = 'Laporan SIP MANTAP Baru', string $pesan = ''): int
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
            if (buatNotifikasi($db, (int) $operator['id'], $judul, $pesan !== '' ? $pesan : 'Laporan '.$code.' menunggu verifikasi.', 'info', 'proses_sip_mantap.php?detail_id='.$id)) {
                $sent++;
            }
        }
    } catch (Throwable $exception) {
        error_log('SIP_MANTAP_NOTIF_OPERATOR_FAILED '.$exception->getMessage());
    }

    return $sent;
}
