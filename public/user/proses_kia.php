<?php
// Menu operator KIA (Kartu Identitas Anak): daftar, detail, konfirmasi hadir + nomor antrian loket KIA, ubah status,
// tahap pengambilan, riwayat, dan komentar untuk tb_kia. Pola sama dengan proses_cetak_ktp.php.
require_once __DIR__ . '/service_tracking.php';
require_once '../error_handler.php';
include '../../app/middleware/operator_only.php';
include '../../app/config/koneksi.php';
require_once __DIR__ . '/status_history_helper.php';
require_once __DIR__ . '/upload_compat.php';
require_once __DIR__ . '/../functions/komentar_permohonan.php';
require_once __DIR__ . '/../functions/document_token.php';
require_once __DIR__ . '/../functions/kia.php';
require_once __DIR__ . '/../functions/sumber_pemohon.php';
require_once __DIR__ . '/../functions/notifikasi.php';
require_once __DIR__ . '/../functions/kiosk_qsystem.php';

$csrf_token_value = csrf_token();
// Bahan cetak KIA habis (diatur admin di Pengaturan Layanan): konfirmasi hadir & nomor antrian ditahan, PDF tetap jalan.
$bahan_cetak = siprima_kia_bahan_cetak();
$pesan_tahan_kia = 'Bahan cetak KIA (' . implode(' dan ', $bahan_cetak['kurang']) . ') sedang habis: Konfirmasi Hadir dan nomor antrian KIA ditahan sampai admin menandai bahan tersedia di Pengaturan Layanan. Unggah PDF, ubah status, dan tahap pengambilan tetap bisa.';

function esc($string) {
    return htmlspecialchars((string)($string ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatDate($date) {
    if (empty($date)) return '-';
    return date('d M Y H:i', strtotime($date));
}

function formatFileSize($bytes) {
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return number_format($bytes / 1024, 2) . ' KB';
    return (int)$bytes . ' bytes';
}

// === Wilayah tugas operator (kosong = semua kecamatan, sama seperti Proses Pengajuan) ===
$allowed_kecamatan_ids = $_SESSION['kecamatan_tugas'] ?? [];
$allowed_kecamatan_names = $_SESSION['kecamatan_nama'] ?? [];
if (empty($allowed_kecamatan_ids)) {
    $allowed_kecamatan_names = [];
    $kec_query = $koneksi->query("SELECT nama_kecamatan FROM tb_kecamatan ORDER BY nama_kecamatan");
    while ($kec_query && ($row = $kec_query->fetch_assoc())) $allowed_kecamatan_names[] = $row['nama_kecamatan'];
}
$boleh_akses = static fn(array $row): bool => in_array(trim((string)($row['nama_kecamatan'] ?? '')), $allowed_kecamatan_names, true);

if (empty($allowed_kecamatan_names)) {
    $wilayah_tugas = 'Belum ditugaskan ke kecamatan manapun';
} elseif (count($allowed_kecamatan_names) >= 14) {
    $wilayah_tugas = 'Semua Kecamatan';
} else {
    $wilayah_tugas = implode(', ', $allowed_kecamatan_names);
    if (strlen($wilayah_tugas) > 100) $wilayah_tugas = substr($wilayah_tugas, 0, 100) . '...';
}

function kia_ambil_baris(mysqli $koneksi, int $id): ?array
{
    $stmt = $koneksi->prepare("SELECT *, COALESCE(resubmitted_at, created_at) AS effective_created_at,
        (SELECT u.role FROM tb_users u WHERE u.id = tb_kia.id_user) AS role_pemohon FROM `tb_kia` WHERE id = ? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

$kembali_detail = static fn(int $id): string => 'proses_kia.php' . ($id > 0 ? '?detail_id=' . $id : '');

// === Polling komentar ===
if (isset($_GET['komentar_poll']) && $_GET['komentar_poll'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $poll_id = (int)($_GET['permohonan_id'] ?? 0);
    $pollRow = $poll_id > 0 ? kia_ambil_baris($koneksi, $poll_id) : null;
    if ($pollRow === null) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Data permohonan tidak valid.']);
        exit;
    }
    if (!$boleh_akses($pollRow)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Anda tidak memiliki akses ke permohonan ini.']);
        exit;
    }
    $pollComments = komentar_permohonan_list($koneksi, KIA_TABEL, $poll_id);
    $pollLast = !empty($pollComments) ? end($pollComments) : null;
    echo json_encode(['success' => true, 'komentar' => $pollComments, 'last_comment_id' => (int)($pollLast['id'] ?? 0)]);
    exit;
}

// === Aksi POST (CSRF diperiksa global di error_handler.php) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'reply_komentar_permohonan') {
        $permohonan_id = (int)($_POST['permohonan_id'] ?? 0);
        $komentar = (string)($_POST['komentar'] ?? '');
        $parent_id = (int)($_POST['parent_id'] ?? 0);

        $permohonan = $permohonan_id > 0 ? kia_ambil_baris($koneksi, $permohonan_id) : null;
        if ($permohonan === null || !$boleh_akses($permohonan)) {
            $_SESSION['error_message'] = 'Anda tidak memiliki akses ke permohonan ini.';
            header('Location: proses_kia.php');
            exit;
        }

        $reply_error = null;
        $reply_id = komentar_permohonan_create($koneksi, KIA_TABEL, $permohonan_id, (int)($_SESSION['id_user'] ?? 0),
            'operator', $komentar, $reply_error, $parent_id > 0 ? $parent_id : null);
        if ($reply_id === null) {
            $_SESSION['error_message'] = $reply_error ?: 'Balasan komentar gagal dikirim.';
            header('Location: ' . $kembali_detail($permohonan_id));
            exit;
        }
        if ((int)($permohonan['id_user'] ?? 0) > 0 && function_exists('buatNotifikasiBalasanKomentarOperator')) {
            buatNotifikasiBalasanKomentarOperator($koneksi, (int)$permohonan['id_user'], KIA_TABEL, $permohonan_id);
        }
        $_SESSION['success_message'] = 'Balasan komentar berhasil dikirim.';
        header('Location: ' . $kembali_detail($permohonan_id));
        exit;
    }

    // Nomor antrian gagal terbit (agen/QSystem sempat mati): operator membuat ulang untuk pemohon yang sudah hadir.
    if ($_POST['action'] === 'buat_nomor_antrian') {
        $permohonan_id = (int)($_POST['permohonan_id'] ?? 0);
        $baris = $permohonan_id > 0 ? kia_ambil_baris($koneksi, $permohonan_id) : null;
        if ($baris === null || !$boleh_akses($baris)) {
            $_SESSION['error_message'] = 'Anda tidak memiliki akses ke permohonan ini.';
        } elseif (!in_array($baris['status'] ?? '', ['diajukan', 'diproses', 'selesai'], true) || (string)($baris['tahap_pengambilan'] ?? '') !== ''
            || ($baris['metode_pengambilan'] ?? '') !== 'ambil_kantor' || empty($baris['hadir_dikonfirmasi_at'])) {
            $_SESSION['error_message'] = 'Nomor antrian hanya untuk pemohon Ambil di Kantor yang sudah hadir, permohonannya tidak ditolak, dan kartunya belum diambil.';
        } elseif (!$bahan_cetak['tersedia']) {
            $_SESSION['error_message'] = $pesan_tahan_kia;
        } else {
            try {
                if (kiosk_tiket_permohonan($koneksi, 'kia', $permohonan_id, (int)($_SESSION['id_user'] ?? 0)) !== null) {
                    $_SESSION['success_message'] = 'Nomor antrian loket KIA sedang dibuat.';
                } else {
                    $_SESSION['error_message'] = 'Permohonan ini sudah punya nomor antrian atau nomornya masih dibuat.';
                }
            } catch (Throwable $e) {
                error_log('Buat ulang nomor antrian KIA: ' . $e->getMessage());
                $_SESSION['error_message'] = 'Nomor antrian belum dapat dibuat. Silakan coba lagi.';
            }
        }
        header('Location: ' . $kembali_detail($permohonan_id));
        exit;
    }

    // Fase hadir (Diajukan/Diproses/Selesai, kartu belum diserahkan; tidak menunggu PDF): front office mengonfirmasi pemohon
    // Ambil di Kantor atau kurir COD sudah hadir (kartu lalu dicetak), atau menolak
    // screenshot pesanan kurir yang tidak sah (pemohon diminta mengunggah ulang, konfirmasi kurir hadir ikut batal).
    if (in_array($_POST['action'], ['konfirmasi_hadir', 'tolak_kurir'], true)) {
        $permohonan_id = (int)($_POST['permohonan_id'] ?? 0);
        $operator_id = (int)($_SESSION['id_user'] ?? 0);
        $hadir = $_POST['action'] === 'konfirmasi_hadir';
        try {
            $baris = $permohonan_id > 0 ? kia_ambil_baris($koneksi, $permohonan_id) : null;
            if ($baris === null || !$boleh_akses($baris)) throw new DomainException('Anda tidak memiliki akses ke permohonan ini.');
            if ($hadir && !$bahan_cetak['tersedia']) throw new DomainException($pesan_tahan_kia);
            $cod = ($baris['metode_pengambilan'] ?? '') === 'cod';
            $stmt = $koneksi->prepare($hadir
                ? "UPDATE tb_kia SET hadir_dikonfirmasi_at = NOW(), hadir_dikonfirmasi_oleh = ?, updated_at = updated_at
                    WHERE id = ? AND status IN ('diajukan', 'diproses', 'selesai') AND tahap_pengambilan IS NULL AND hadir_dikonfirmasi_at IS NULL
                    AND (metode_pengambilan = 'ambil_kantor' OR (metode_pengambilan = 'cod' AND kurir_dikonfirmasi_at IS NOT NULL))"
                : "UPDATE tb_kia SET kurir = NULL, bukti_kurir = NULL, kurir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_oleh = NULL, updated_at = updated_at
                    WHERE id = ? AND status IN ('diajukan', 'diproses', 'selesai') AND tahap_pengambilan IS NULL AND metode_pengambilan = 'cod' AND kurir_dikonfirmasi_at IS NOT NULL");
            if ($hadir) $stmt->bind_param('ii', $operator_id, $permohonan_id);
            else $stmt->bind_param('i', $permohonan_id);
            $stmt->execute();
            $diubah = $stmt->affected_rows;
            $stmt->close();
            if ($diubah !== 1) {
                throw new DomainException($hadir
                    ? 'Konfirmasi hadir hanya untuk permohonan yang tidak ditolak, kartunya belum diserahkan, dan belum dikonfirmasi. COD menunggu screenshot pesanan kurir dari pemohon.'
                    : 'Tidak ada konfirmasi kurir yang dapat ditolak.');
            }
            if (!$hadir && !empty($baris['bukti_kurir']) && is_file(__DIR__ . '/' . $baris['bukti_kurir'])) @unlink(__DIR__ . '/' . $baris['bukti_kurir']);
            logPermohonanStatusHistory($koneksi, KIA_TABEL, $permohonan_id, (string)$baris['status'],
                $hadir ? ($cod ? 'Kurir' : 'Pemohon') . ' hadir di kantor, dikonfirmasi petugas front office' : 'Bukti kurir ditolak petugas',
                $operator_id, (string)($_SESSION['role'] ?? ''), $hadir ? 'hadir_konfirmasi' : 'kurir_tolak', ['actor_name' => (string)($_SESSION['nama'] ?? '')]);
            $_SESSION['success_message'] = $hadir ? 'Kehadiran ' . ($cod ? 'kurir' : 'pemohon') . ' dikonfirmasi. Cetak kartu KIA lalu serahkan.' : 'Konfirmasi kurir ditolak. Pemohon diminta mengunggah ulang buktinya.';
            // Pemohon yang sudah hadir antri ke loket KIA: nomor QSystem layanan 'kia' dibuat lewat agen. Kurir COD
            // dilayani langsung front office, tanpa nomor. Gagal membuat nomor tidak membatalkan konfirmasi hadir.
            $nomor_dibuat = false;
            if ($hadir && !$cod) {
                try {
                    $nomor_dibuat = kiosk_tiket_permohonan($koneksi, 'kia', $permohonan_id, $operator_id) !== null;
                } catch (Throwable $e) {
                    error_log('Nomor antrian konfirmasi hadir KIA gagal: ' . $e->getMessage());
                }
                if ($nomor_dibuat) $_SESSION['success_message'] .= ' Nomor antrian loket KIA sedang dibuat.';
            }
            try {
                buatNotifikasi($koneksi, (int)$baris['id_user'],
                    $hadir ? ($cod ? 'Kehadiran Kurir Dikonfirmasi' : 'Kehadiran di Kantor Dikonfirmasi') : 'Konfirmasi Kurir Ditolak',
                    $hadir ? ($cod ? 'Petugas sudah mengonfirmasi kurir Anda hadir di kantor.' : 'Petugas sudah mengonfirmasi kehadiran Anda di kantor.')
                        . (($baris['status'] ?? '') === 'selesai' ? ' Kartu KIA segera dicetak.' : ' Kartu KIA dicetak dan diserahkan setelah data KIA selesai diproses.')
                        . ($nomor_dibuat ? ' Nomor antrian loket KIA Anda tampil di menu Status Permohonan.' : '')
                        : 'Bukti kurir tidak dapat diterima. Pesan kurir resmi (Gojek/Grab/Maxim/InDrive) lalu unggah ulang screenshot pesanan di halaman Pengambilan KIA.',
                    $hadir ? 'success' : 'warning',
                    notifikasiTargetDetailPemohon($koneksi, (int)$baris['id_user'], $permohonan_id, 'kia', KIA_TABEL), KIA_TABEL, $permohonan_id);
            } catch (Throwable $e) {
                error_log('Notifikasi syarat KIA gagal: ' . $e->getMessage());
            }
        } catch (Throwable $e) {
            if (!$e instanceof DomainException) error_log('Syarat KIA: ' . $e->getMessage());
            $_SESSION['error_message'] = $e instanceof DomainException ? $e->getMessage() : 'Perubahan gagal disimpan. Silakan coba lagi.';
        }
        header('Location: ' . $kembali_detail($permohonan_id));
        exit;
    }

    // PDF hasil KIA satu anak (unggah baru atau ganti). Hanya saat Diproses/Selesai; disimpan per NIK anak di kolom hasil_kia.
    if ($_POST['action'] === 'upload_hasil_kia') {
        $permohonan_id = (int)($_POST['permohonan_id'] ?? 0);
        $anak_ke = is_string($_POST['anak'] ?? null) && preg_match('/^[0-9]{1,2}$/D', $_POST['anak']) === 1 ? (int)$_POST['anak'] : -1;
        $transaksi = false;
        $file_baru = '';
        $file_lama = '';
        try {
            if ($permohonan_id <= 0 || $anak_ke < 0) throw new DomainException('Data permohonan tidak valid.');
            $pdf = $_FILES['hasil_pdf'] ?? null;
            if (!is_array($pdf) || is_array($pdf['name'] ?? null) || (int)($pdf['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new DomainException('Pilih file PDF hasil KIA.');
            $pdf['error'] = (int)$pdf['error'];
            $pesan_pdf = null;
            if (!upload_security_validate_pdf_only_file($pdf, $pesan_pdf)) throw new DomainException((string)($pesan_pdf ?: 'File PDF tidak valid.'));
            if (!$koneksi->begin_transaction()) throw new RuntimeException('Gagal memulai transaksi.');
            $transaksi = true;
            $stmt = $koneksi->prepare("SELECT * FROM tb_kia WHERE id = ? FOR UPDATE");
            $stmt->bind_param('i', $permohonan_id);
            $stmt->execute();
            $baris = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$baris || !$boleh_akses($baris)) throw new DomainException('Anda tidak memiliki akses ke permohonan ini.');
            if (!in_array($baris['status'] ?? '', ['diproses', 'selesai'], true)) throw new DomainException('PDF hasil KIA hanya dapat diunggah saat permohonan Diproses atau Selesai.');
            $anak = siprima_kia_daftar_dari_baris($baris)[$anak_ke] ?? null;
            if ($anak === null || preg_match('/^[0-9]{16}$/D', $anak['nik']) !== 1) throw new DomainException('Anak tidak ditemukan pada permohonan ini.');
            $folder = (string)($baris['nama_folder'] ?? '');
            if ($folder === '' || basename($folder) !== $folder) throw new RuntimeException('Folder permohonan tidak valid.');
            $folder_rel = 'uploads/kia/' . $folder . '/';
            if (!is_dir(__DIR__ . '/' . $folder_rel) && !mkdir(__DIR__ . '/' . $folder_rel, 0755, true)) throw new RuntimeException('Gagal membuat folder permohonan.');
            $file_baru = $folder_rel . 'hasil_kia_' . ($anak_ke + 1) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.pdf';
            if (!move_uploaded_file($pdf['tmp_name'], __DIR__ . '/' . $file_baru)) throw new RuntimeException('Gagal menyimpan file PDF.');
            $simpan = json_decode((string)($baris['hasil_kia'] ?? ''), true);
            $simpan = is_array($simpan) ? $simpan : [];
            $file_lama = (string)($simpan[$anak['nik']]['path'] ?? '');
            $simpan[$anak['nik']] = [
                'path' => $file_baru,
                'nama_asli' => siprima_cetak_ktp_bersihkan(basename((string)$pdf['name']), 150),
                'ukuran' => (int)filesize(__DIR__ . '/' . $file_baru),
                'diunggah_at' => date('Y-m-d H:i:s'),
                'diunggah_oleh' => (int)($_SESSION['id_user'] ?? 0),
            ];
            $json = json_encode($simpan, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            // updated_at dipertahankan agar tanggal aktivitas permohonan (riwayat operator, laporan) tidak bergeser.
            $stmt = $koneksi->prepare("UPDATE tb_kia SET hasil_kia = ?, updated_at = updated_at WHERE id = ?");
            $stmt->bind_param('si', $json, $permohonan_id);
            if (!$stmt->execute()) throw new RuntimeException('Gagal menyimpan data PDF.');
            $stmt->close();
            if (!$koneksi->commit()) throw new RuntimeException('Gagal menyimpan transaksi.');
            $transaksi = false;
            $file_baru = '';
            // Berkas lama dihapus setelah data baru tersimpan; hanya bila memang di folder KIA permohonan ini.
            if ($file_lama !== '' && str_starts_with($file_lama, $folder_rel) && is_file(__DIR__ . '/' . $file_lama)) @unlink(__DIR__ . '/' . $file_lama);
            $_SESSION['success_message'] = 'PDF hasil KIA ' . ($anak['nama'] !== '' ? $anak['nama'] : 'anak ke-' . ($anak_ke + 1)) . ($file_lama !== '' ? ' diganti.' : ' diunggah.');
        } catch (Throwable $e) {
            if ($transaksi) $koneksi->rollback();
            if ($file_baru !== '') @unlink(__DIR__ . '/' . $file_baru);
            if (!$e instanceof DomainException) error_log('Unggah PDF hasil KIA: ' . $e->getMessage());
            $_SESSION['error_message'] = $e instanceof DomainException ? $e->getMessage() : 'PDF hasil KIA gagal disimpan. Silakan coba lagi.';
        }
        header('Location: ' . $kembali_detail($permohonan_id));
        exit;
    }

    if ($_POST['action'] === 'update_status') {
        // KIA boleh diproses tanpa menunggu pemohon hadir (kartu fisik dicetak saat hadir, setelah Selesai).
        // Ditolak tetap boleh, langsung dari Diajukan (serviceTrackingTransitionAllowed).
        serviceTrackingUpdate($koneksi, [KIA_TABEL], static function (array $row) use ($allowed_kecamatan_names): bool {
            if (!in_array(trim((string)($row['nama_kecamatan'] ?? '')), $allowed_kecamatan_names, true)) return false;
            // Selesai: PDF hasil KIA setiap anak wajib sudah diunggah (diperiksa pada baris terkunci).
            if (($_POST['status'] ?? '') === 'selesai' && ($row['status'] ?? '') !== 'selesai'
                && ($kurang_pdf = siprima_kia_hasil_kurang($row)) !== null) {
                throw new DomainException($kurang_pdf);
            }
            // Koreksi Selesai -> Ditolak hanya sebelum KIA masuk tahap pengambilan.
            if (($_POST['status'] ?? '') === 'ditolak' && ($row['status'] ?? '') === 'selesai' && (string)($row['tahap_pengambilan'] ?? '') !== '') {
                throw new DomainException('KIA sudah masuk tahap pengambilan, status tidak dapat dikoreksi menjadi Ditolak.');
            }
            return true;
        });
    }

    // Tahap pengambilan (terpisah dari status permohonan): satu langkah sesuai pilihan pemohon.
    if ($_POST['action'] === 'update_pengambilan') {
        $permohonan_id = (int)($_POST['id'] ?? 0);
        $tahap_diminta = is_string($_POST['tahap'] ?? null) ? $_POST['tahap'] : '';
        $transaksi = false;
        $file_bukti = '';
        try {
            if ($permohonan_id <= 0) throw new DomainException('Data permohonan tidak valid.');
            if (!ensurePermohonanStatusHistoryTable($koneksi) || !$koneksi->begin_transaction()) throw new RuntimeException('Gagal memulai transaksi.');
            $transaksi = true;
            $stmt = $koneksi->prepare("SELECT * FROM tb_kia WHERE id = ? FOR UPDATE");
            $stmt->bind_param('i', $permohonan_id);
            $stmt->execute();
            $baris = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$baris || !$boleh_akses($baris)) throw new DomainException('Anda tidak memiliki akses ke permohonan ini.');
            if (($baris['status'] ?? '') !== 'selesai') throw new DomainException('Pengambilan hanya dapat ditandai setelah permohonan selesai.');
            // Kartu diserahkan hanya kepada pemohon/kurir yang kehadirannya sudah dikonfirmasi front office.
            if (($kurang = siprima_kia_syarat_kurang($baris)) !== null) throw new DomainException($kurang);
            $tahap_lama = ($baris['tahap_pengambilan'] ?? '') === '' ? null : (string)$baris['tahap_pengambilan'];
            $tahap_baru = siprima_cetak_ktp_tahap_berikutnya($baris['metode_pengambilan'] ?? null, $tahap_lama);
            $versi_diminta = is_string($_POST['versi_pengambilan'] ?? null) ? $_POST['versi_pengambilan'] : '';
            if ($tahap_baru === null || $tahap_baru !== $tahap_diminta || !hash_equals(siprima_cetak_ktp_versi_pengambilan($baris), $versi_diminta)) {
                throw new DomainException('Tahap pengambilan sudah berubah. Periksa detail terbaru lalu ulangi.');
            }
            // Bukti tahap terakhir: nama pengambil/penerima (juga tampil ke pemohon), ditambah foto untuk COD (hanya operator).
            $wajib_nama = siprima_cetak_ktp_tahap_wajib_nama($tahap_baru);
            $nama_pengambil = '';
            if ($wajib_nama) {
                $nama_pengambil = siprima_cetak_ktp_bersihkan(is_string($_POST['nama_pengambil'] ?? null) ? $_POST['nama_pengambil'] : '', 100);
                if ($nama_pengambil === '') throw new DomainException(siprima_cetak_ktp_label_pengambil($baris['metode_pengambilan'] ?? null) . ' wajib diisi.');
            }
            if (siprima_cetak_ktp_tahap_wajib_foto($tahap_baru)) {
                $foto = $_FILES['bukti_pengambilan'] ?? null;
                $foto_mime = '';
                $foto_ext = '';
                if (!is_array($foto) || is_array($foto['name'] ?? null) || (int)($foto['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new DomainException('Unggah foto bukti terima.');
                if ((int)$foto['error'] !== UPLOAD_ERR_OK) throw new DomainException('Foto bukti terima: ' . siprima_upload_error_message((int)$foto['error']));
                $pesan_foto = siprima_validate_uploaded_image($foto['tmp_name'], (string)$foto['name'], (int)$foto['size'], 1024 * 1024, $foto_mime, $foto_ext);
                if ($pesan_foto !== '') throw new DomainException($pesan_foto);
                $folder = (string)($baris['nama_folder'] ?? '');
                if ($folder === '' || basename($folder) !== $folder) throw new RuntimeException('Folder permohonan tidak valid.');
                $folder_rel = 'uploads/kia/' . $folder . '/';
                if (!is_dir(__DIR__ . '/' . $folder_rel) && !mkdir(__DIR__ . '/' . $folder_rel, 0755, true)) throw new RuntimeException('Gagal membuat folder permohonan.');
                $file_baru = $folder_rel . 'bukti_pengambilan_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $foto_ext;
                if (!move_uploaded_file($foto['tmp_name'], __DIR__ . '/' . $file_baru)) throw new RuntimeException('Gagal menyimpan foto bukti terima.');
                $file_bukti = $file_baru;
            }
            // updated_at dipertahankan: tanggal aktivitas permohonan (riwayat operator, laporan) tidak ikut bergeser.
            $bukti_simpan = $file_bukti === '' ? null : $file_bukti;
            $nama_simpan = $wajib_nama ? $nama_pengambil : null;
            $stmt = $koneksi->prepare("UPDATE tb_kia SET tahap_pengambilan = ?, pengambilan_updated_at = NOW(),
                nama_pengambil = COALESCE(?, nama_pengambil), bukti_pengambilan = COALESCE(?, bukti_pengambilan), updated_at = updated_at
                WHERE id = ? AND status = 'selesai' AND tahap_pengambilan <=> ?");
            $stmt->bind_param('sssis', $tahap_baru, $nama_simpan, $bukti_simpan, $permohonan_id, $tahap_lama);
            $stmt->execute();
            $diubah = $stmt->affected_rows;
            $stmt->close();
            if ($diubah !== 1) throw new RuntimeException('Tahap pengambilan tidak tersimpan.');
            if (!logPermohonanStatusHistory($koneksi, KIA_TABEL, $permohonan_id, 'selesai', 'Pengambilan KIA: ' . siprima_cetak_ktp_tahap_label($tahap_baru),
                (int)($_SESSION['id_user'] ?? 0), (string)($_SESSION['role'] ?? ''), 'pengambilan_update',
                ['tahap_from' => $tahap_lama, 'tahap' => $tahap_baru, 'actor_name' => (string)($_SESSION['nama'] ?? '')])) {
                throw new RuntimeException('Gagal mencatat riwayat pengambilan.');
            }
            if (!$koneksi->commit()) throw new RuntimeException('Gagal menyimpan transaksi.');
            $transaksi = false;
            $file_bukti = '';
            $_SESSION['success_message'] = 'Pengambilan KIA ditandai: ' . siprima_cetak_ktp_tahap_label($tahap_baru) . '.';
            try {
                $pesan_tahap = [
                    'sudah_diambil' => ['KIA sudah diambil', 'KIA sudah diambil di kantor oleh ' . $nama_pengambil . '.'],
                    'diterima' => ['KIA sudah diserahkan kepada kurir', 'KIA sudah diserahkan kepada kurir di kantor untuk diantar ke alamat pengiriman. Ongkos kirim dibayar langsung kepada kurir.'],
                ][$tahap_baru] ?? ['Pengambilan KIA diperbarui', siprima_cetak_ktp_tahap_label($tahap_baru) . '.'];
                buatNotifikasi($koneksi, (int)$baris['id_user'], 'Update KIA: ' . $pesan_tahap[0],
                    'Anak: ' . siprima_kia_nama_anak($baris) . '. ' . $pesan_tahap[1], 'success',
                    notifikasiTargetDetailPemohon($koneksi, (int)$baris['id_user'], $permohonan_id, 'kia', KIA_TABEL), KIA_TABEL, $permohonan_id);
            } catch (Throwable $e) {
                error_log('Notifikasi pengambilan KIA gagal: ' . $e->getMessage());
            }
        } catch (Throwable $e) {
            if ($transaksi) $koneksi->rollback();
            if ($file_bukti !== '') @unlink(__DIR__ . '/' . $file_bukti);
            if (!$e instanceof DomainException) error_log('Pengambilan KIA: ' . $e->getMessage());
            $_SESSION['error_message'] = $e instanceof DomainException ? $e->getMessage() : 'Tahap pengambilan gagal disimpan. Silakan coba lagi.';
        }
        header('Location: ' . $kembali_detail($permohonan_id));
        exit;
    }
}

$flash_success = $_SESSION['success_message'] ?? null;
$flash_error = $_SESSION['error_message'] ?? null;
unset($_SESSION['success_message'], $_SESSION['error_message']);

// === Detail ===
$detail_data = null;
$kiosk_nomor = null;
$kiosk_nomor_lama = null;
$daftar_anak = [];
$grup_dokumen = [];
$detail_komentar_permohonan = [];
$detail_alasan_history = [];
$tidak_ditemukan = false;
if (isset($_GET['detail_id'])) {
    $detail_data = kia_ambil_baris($koneksi, (int)$_GET['detail_id']);
    if ($detail_data !== null && !$boleh_akses($detail_data)) $detail_data = null;
    if ($detail_data === null) {
        $tidak_ditemukan = true;
    } else {
        $detail_id = (int)$detail_data['id'];
        $detail_alasan_history = getPermohonanRejectionHistory($koneksi, KIA_TABEL, $detail_id, 15);
        $detail_komentar_permohonan = komentar_permohonan_list($koneksi, KIA_TABEL, $detail_id);
        $daftar_anak = siprima_kia_daftar_dari_baris($detail_data);
        $dokumen = json_decode((string)($detail_data['dokumen'] ?? ''), true);
        $grup_dokumen = siprima_kia_dokumen_per_anak_grup(is_array($dokumen) ? $dokumen : []);
        // Nomor antrian loket KIA: dibuat saat Konfirmasi Hadir.
        $kiosk_nomor = kiosk_nomor_permohonan($koneksi, 'kia', [$detail_id])[$detail_id] ?? null;
        $kiosk_nomor_lama = kiosk_nomor_sebelumnya($koneksi, 'kia', [$detail_id])[$detail_id] ?? null;
    }
}

// === Daftar ===
$per_page = 10;
$current_page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$submissions = [];
$total_submissions = 0;
$total_pages = 0;
$stats = ['total' => 0, 'diajukan' => 0, 'diproses' => 0, 'selesai' => 0, 'ditolak' => 0];
$filter_status = (string)($_GET['status'] ?? '');
$filter_kecamatan = trim((string)($_GET['kecamatan'] ?? ''));
$search_nama = trim((string)($_GET['search_nama'] ?? ''));

if (!isset($_GET['detail_id'])) {
    if (!in_array($filter_status, ['diajukan', 'diproses', 'selesai', 'ditolak'], true)) $filter_status = '';
    if ($filter_kecamatan !== '' && !in_array($filter_kecamatan, $allowed_kecamatan_names, true)) $filter_kecamatan = '';

    // Lingkup wilayah: kecamatan pilihan filter, atau semua kecamatan tugas operator.
    $kec_dipakai = $filter_kecamatan !== '' ? [$filter_kecamatan] : $allowed_kecamatan_names;
    $where = ['1 = 0'];
    $params = [];
    $types = '';
    if ($kec_dipakai) {
        $where = ['t.nama_kecamatan IN (' . implode(',', array_fill(0, count($kec_dipakai), '?')) . ')'];
        $params = array_values($kec_dipakai);
        $types = str_repeat('s', count($kec_dipakai));
    }

    // Statistik mengikuti wilayah (bukan filter status/cari) seperti halaman Proses Pengajuan.
    $stmtStat = $koneksi->prepare("SELECT COUNT(*) AS total,
        COALESCE(SUM(t.status='diajukan'),0) AS diajukan, COALESCE(SUM(t.status='diproses'),0) AS diproses,
        COALESCE(SUM(t.status='selesai'),0) AS selesai, COALESCE(SUM(t.status='ditolak'),0) AS ditolak
        FROM tb_kia t WHERE " . implode(' AND ', $where));
    if ($stmtStat) {
        if ($types !== '') $stmtStat->bind_param($types, ...$params);
        $stmtStat->execute();
        $stats = array_map('intval', $stmtStat->get_result()->fetch_assoc() ?: $stats);
        $stmtStat->close();
    }

    if ($filter_status !== '') { $where[] = 't.status = ?'; $params[] = $filter_status; $types .= 's'; }
    if ($search_nama !== '') {
        // data_anak berisi JSON nama & NIK anak, jadi pencarian nama/NIK anak cukup LIKE pada kolom itu.
        $where[] = '(t.nama_pemohon LIKE ? OR t.data_anak LIKE ?)';
        $like = '%' . $search_nama . '%';
        array_push($params, $like, $like);
        $types .= 'ss';
    }
    $sqlWhere = implode(' AND ', $where);

    $stmtCount = $koneksi->prepare("SELECT COUNT(*) AS n FROM tb_kia t WHERE $sqlWhere");
    if ($stmtCount) {
        if ($types !== '') $stmtCount->bind_param($types, ...$params);
        $stmtCount->execute();
        $total_submissions = (int)($stmtCount->get_result()->fetch_assoc()['n'] ?? 0);
        $stmtCount->close();
    }
    $total_pages = (int)ceil($total_submissions / $per_page);
    if ($total_pages > 0 && $current_page > $total_pages) $current_page = $total_pages;
    $offset = ($current_page - 1) * $per_page;

    // Antrean kerja: yang masih perlu ditangani (Diajukan, Diproses, Selesai yang pengambilannya belum tuntas) di atas;
    // yang pemohon/kurirnya sudah hadir untuk mengambil kartu didahulukan, lalu nomor antrian loket KIA hari ini (K1, K2, ... K10: panjang lalu
    // teks = urutan angka), lalu paling lama pertama. Di bawah: Ditolak dan Selesai yang pengambilannya tuntas.
    $stmtList = $koneksi->prepare("SELECT t.id, t.status, t.nama_kecamatan, t.nama_desa, t.nama_pemohon, t.data_anak,
            t.metode_pengambilan, t.tahap_pengambilan, t.kurir, t.bukti_kurir, t.kurir_dikonfirmasi_at, t.hadir_dikonfirmasi_at,
            COALESCE(t.resubmitted_at, t.created_at) AS created_at, t.updated_at,
            (SELECT u.role FROM tb_users u WHERE u.id = t.id_user) AS role_pemohon,
            CASE WHEN t.status IN ('diajukan', 'diproses', 'selesai') AND t.tahap_pengambilan IS NULL THEN (SELECT q.nomor_tiket FROM tb_qsystem_tugas q
                WHERE q.layanan = 'kia' AND q.id_permohonan = t.id AND q.status = 'berhasil' AND UNIX_TIMESTAMP(q.created_at) >= ?
                ORDER BY q.id DESC LIMIT 1) END AS nomor_antrian
        FROM tb_kia t WHERE $sqlWhere
        ORDER BY (t.status = 'ditolak' OR (t.status = 'selesai' AND COALESCE(t.tahap_pengambilan, '') IN ('sudah_diambil', 'diterima'))),
            NOT (t.status IN ('diajukan', 'diproses', 'selesai') AND t.tahap_pengambilan IS NULL AND t.hadir_dikonfirmasi_at IS NOT NULL),
            nomor_antrian IS NULL, LENGTH(nomor_antrian), nomor_antrian,
            COALESCE(t.resubmitted_at, t.created_at) ASC, t.id ASC LIMIT ? OFFSET ?");
    if ($stmtList) {
        $paramsList = array_merge([kiosk_awal_hari_antrian()], $params, [$per_page, $offset]);
        $stmtList->bind_param('i' . $types . 'ii', ...$paramsList);
        $stmtList->execute();
        $submissions = $stmtList->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtList->close();
        $kiosk_nomor_daftar = kiosk_nomor_permohonan($koneksi, 'kia', array_column($submissions, 'id'));
        $kiosk_nomor_lama_daftar = kiosk_nomor_sebelumnya($koneksi, 'kia', array_column($submissions, 'id'));
    } else {
        // Biasanya karena migrasi sql/20261203_kia.sql belum dijalankan.
        error_log('Daftar KIA gagal disiapkan: ' . $koneksi->error);
    }
}

$dokumen_kartu = static function (array $file): void {
    $url = siprima_document_token_url(__DIR__, (string)($file['path'] ?? ''));
    $ext = strtolower(pathinfo((string)($file['uploaded_name'] ?? $file['original_name'] ?? ''), PATHINFO_EXTENSION));
    $dapat_preview = in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true) && $url !== null;
    $nama = (string)($file['original_name'] ?? 'Dokumen');
    $tampil = strlen($nama) > 25 ? substr($nama, 0, 22) . '...' : $nama;
    ?>
    <div class="dokumen-card"<?= $dapat_preview ? ' onclick="previewDokumen(' . esc(json_encode($url)) . ', \'' . esc($ext) . '\')"' : '' ?>>
        <?php if ($dapat_preview): ?>
        <div class="dokumen-icon dokumen-icon--gambar"><img class="dokumen-thumbnail" src="<?= esc($url) ?>" alt="Pratinjau <?= esc($nama) ?>" loading="lazy" decoding="async"></div>
        <?php else: ?>
        <div class="dokumen-icon">🖼️</div>
        <?php endif; ?>
        <div class="dokumen-name" title="<?= esc($nama) ?>"><?= esc($tampil) ?></div>
        <div class="dokumen-type">
            <?= esc(siprima_kia_dokumen_label((string)($file['type'] ?? 'lainnya'))) ?><?= isset($file['size']) ? ' (' . esc(formatFileSize((int)$file['size'])) . ')' : '' ?>
        </div>
        <div class="dokumen-actions">
            <?php if ($dapat_preview): ?>
            <button type="button" class="btn-preview" onclick="event.stopPropagation(); previewDokumen(<?= esc(json_encode($url)) ?>, '<?= esc($ext) ?>')">Preview</button>
            <?php endif; ?>
            <?php if ($url !== null): ?>
            <a href="<?= esc($url . '&download=1') ?>" class="btn-download" onclick="event.stopPropagation()">Download</a>
            <?php endif; ?>
        </div>
    </div>
    <?php
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= esc($csrf_token_value) ?>">
    <title><?= $detail_data ? 'Detail KIA' : 'KIA (Kartu Identitas Anak)' ?> - Operator</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/proses_pengajuan.css?v=20261204-1">
    <link rel="stylesheet" href="../assets/css/operator_document_preview.css?v=20260824-1">
    <script src="../assets/js/service-tracking.js?v=20261101-1"></script>
    <link rel="stylesheet" href="../assets/css/service-timeline.css?v=20260908-2">
    <style>
        /* HP: kolom utama boleh menyusut agar tabel menggulir di dalam pembungkusnya, bukan melebarkan halaman. */
        .main { min-width: 0; }
        .table-section table { min-width: 720px; }
        /* Isian filter & status: teks 16px dan area sentuh minimal 44px di HP. */
        .filter-group input[type="text"], .filter-group select, .status-select {
            min-height: 44px; font-size: 16px; padding: 10px 12px; box-sizing: border-box;
            border: 1px solid #d1d5db; border-radius: 6px; background: #fff; width: 100%; min-width: 0; max-width: 100%;
        }
        .btn-filter, .btn-reset, .update-btn, .btn-detail { min-height: 44px; display: inline-flex; align-items: center; justify-content: center; }
        .update-btn:disabled { opacity: .55; cursor: not-allowed; }
        .bahan-kia-tahan { margin: 0 0 16px; padding: 12px 14px; border-left: 4px solid #ea580c; border-radius: 8px; background: #ffedd5; color: #7c2d12; line-height: 1.5; }
        .status-form > label { font-weight: 600; color: #374151; font-size: 14px; }
        @media (min-width: 769px) {
            /* Desktop: label Status & Catatan sebaris, lalu pilihan status sejajar kotak catatan. */
            .status-form > label[for="status_kia"] { grid-column: 1; grid-row: 1; }
            .status-form > label[for="service-status-note"] { grid-column: 2; grid-row: 1; }
            .status-form > .status-select { grid-column: 1; grid-row: 2; }
            .status-form > textarea { grid-column: 2; grid-row: 2; }
            .status-form > #service-status-note-help { grid-column: 2; grid-row: 3; }
            .status-form > .update-btn { grid-column: 1; grid-row: 3; }
        }
        @media (max-width: 768px) {
            /* Tombol menu mengambang tidak boleh menutupi judul halaman. */
            .header .left-header { padding-left: 56px; text-align: left; }
        }
        /* Warna baris menurut pengambilan KIA (dimuat setelah proses_pengajuan.css, menimpa tr:hover abu-abu). */
        tr.ambil-cod { background: #fef9c3; }
        tr.ambil-cod:hover { background: #fef08a; }
        tr.ambil-kantor { background: #ecfdf5; }
        tr.ambil-kantor:hover { background: #d1fae5; }
        tr.ambil-ditandai { background: #bbf7d0; box-shadow: inset 4px 0 0 #16a34a; }
        tr.ambil-ditandai:hover { background: #a7f3d0; }
        .ambil-legenda { display: flex; flex-wrap: wrap; gap: 8px 16px; margin: 8px 0 4px; font-size: 13px; color: #374151; }
        .ambil-legenda span { display: inline-flex; align-items: center; gap: 6px; }
        .ambil-legenda i { display: inline-block; width: 14px; height: 14px; border-radius: 3px; border: 1px solid #d1d5db; }
    </style>
    <link rel="stylesheet" href="css/operator_bersama.css?v=20261203-2">
</head>
<body>

<div class="layout">
    <?php $operatorHalamanAktif = 'kia'; include __DIR__ . '/operator_sidebar.php'; ?>

    <div class="menu-toggle">☰</div>

    <main class="main">
        <header class="header">
            <div class="left-header">
                <div class="title"><?= $detail_data ? 'Detail KIA' : 'KIA (Kartu Identitas Anak)' ?> - Operator</div>
                <div class="subtitle">Wilayah Tugas: <?= esc($wilayah_tugas) ?></div>
            </div>
            <div class="user-info">
                Hai, <?= esc($_SESSION['nama'] ?? '') ?>
                <?php include __DIR__ . '/notification_widget.php'; ?>
                <button class="logout" id="logoutBtn2">Logout</button>
            </div>
        </header>

        <section class="content">
            <?php if ($flash_success): ?>
                <div class="toast toast-success"><?= esc($flash_success) ?></div>
            <?php endif; ?>
            <?php if ($flash_error): ?>
                <div class="toast toast-error"><?= esc($flash_error) ?></div>
            <?php endif; ?>

            <?php if (!$bahan_cetak['tersedia']): ?>
                <div class="bahan-kia-tahan" id="bahanCetakKia" role="status"><strong>Kartu fisik KIA ditahan.</strong> <?= esc($pesan_tahan_kia) ?><?php if ($bahan_cetak['catatan'] !== ''): ?><br><em>Catatan admin:</em> <?= esc($bahan_cetak['catatan']) ?><?php endif; ?></div>
            <?php endif; ?>
            <?php if ($tidak_ditemukan): ?>
                <a href="proses_kia.php" class="btn-back"><i>←</i> Kembali ke Daftar KIA</a>
                <div class="empty-state">
                    <i>🔒</i>
                    <h4>Permohonan tidak ditemukan</h4>
                    <p>Permohonan tidak ada atau bukan dari wilayah tugas Anda.</p>
                </div>

            <?php elseif ($detail_data): ?>
                <a href="proses_kia.php?page=<?= (int)$current_page ?>&status=<?= urlencode($_GET['status'] ?? '') ?>&kecamatan=<?= urlencode($_GET['kecamatan'] ?? '') ?>&search_nama=<?= urlencode($_GET['search_nama'] ?? '') ?>" class="btn-back">
                    <i>←</i> Kembali ke Daftar KIA
                </a>

                <div class="detail-section">
                    <div class="detail-header">
                        <h1 class="detail-title">
                            Detail Pengajuan KIA
                            <span class="jenis-badge jenis-ktp">KIA</span>
                        </h1>
                        <div data-service-current-status class="detail-status status-<?= esc(strtolower($detail_data['status'] ?? '')) ?>">
                            <?= esc(mb_strtoupper(siprima_kia_status_label($detail_data['status'] ?? '', $detail_data['tahap_pengambilan'] ?? null), 'UTF-8')) ?>
                        </div>
                    </div>

                    <div class="detail-grid">
                        <div class="detail-card">
                            <h3><i class="fa-solid fa-user" aria-hidden="true"></i> Informasi Pemohon</h3>
                            <div class="detail-row"><div class="detail-label">Nama Pemohon</div><div class="detail-value"><?= esc($detail_data['nama_pemohon'] ?? '-') ?></div></div>
                            <?php if ($sumber_badge = sumberPemohonBadge($detail_data['role_pemohon'] ?? null)): ?>
                            <div class="detail-row"><div class="detail-label">Sumber Pengajuan</div><div class="detail-value"><?= $sumber_badge ?></div></div>
                            <?php endif; ?>
                            <?php
                            // Nomor hanya berlaku untuk hari antrian berjalan; pemohon Ambil di Kantor yang sudah hadir boleh dibuatkan nomor hari ini.
                            // Fase hadir tidak menunggu PDF (Diajukan/Diproses/Selesai); penyerahan kartu tetap setelah Selesai.
                            $fase_hadir = in_array($detail_data['status'] ?? '', ['diajukan', 'diproses', 'selesai'], true) && (string)($detail_data['tahap_pengambilan'] ?? '') === '';
                            $boleh_nomor = $fase_hadir &&($detail_data['metode_pengambilan'] ?? '') === 'ambil_kantor'
                                && !empty($detail_data['hadir_dikonfirmasi_at']);
                            ?>
                            <?php if ($kiosk_nomor !== null || $boleh_nomor): ?>
                            <div class="detail-row"><div class="detail-label">Nomor Antrian</div><div class="detail-value">
                                <?php if (($kiosk_nomor['status'] ?? '') === 'berhasil'): ?>
                                <strong><?= esc($kiosk_nomor['nomor']) ?></strong> <small>(loket KIA, hari ini)</small>
                                <?php elseif ($kiosk_nomor !== null && $kiosk_nomor['status'] !== 'gagal'): ?>
                                <strong>Sedang dibuat&hellip;</strong>
                                <script>setTimeout(function () { window.location.reload(); }, 4000);</script>
                                <?php else: ?>
                                <?php if ($kiosk_nomor !== null): ?>
                                <strong>Belum terbit</strong> <small>(server antrian sempat tidak terjangkau)</small>
                                <?php else: ?>
                                <strong>Belum ada nomor hari ini</strong> <small>(<?= $kiosk_nomor_lama !== null
                                    ? 'nomor sebelumnya ' . esc($kiosk_nomor_lama['nomor']) . ', ' . esc(kiosk_label_hari_nomor($kiosk_nomor_lama['waktu'])) . ', sudah direset QSystem'
                                    : 'nomor hari sebelumnya sudah direset QSystem' ?>)</small>
                                <?php endif; ?>
                                <?php if ($boleh_nomor): ?>
                                <form method="POST" style="margin-top:8px" onsubmit="return confirm('Pemohon sudah hadir di kantor hari ini?');">
                                    <?= csrf_input(); ?>
                                    <input type="hidden" name="action" value="buat_nomor_antrian">
                                    <input type="hidden" name="permohonan_id" value="<?= (int)$detail_data['id'] ?>">
                                    <button type="submit" class="update-btn"<?= $bahan_cetak['tersedia'] ? '' : ' disabled aria-describedby="bahanCetakKia"' ?>>Buat Nomor Antrian Hari Ini</button>
                                </form>
                                <?php endif; ?>
                                <?php endif; ?>
                            </div></div>
                            <?php endif; ?>
                            <div class="detail-row"><div class="detail-label">NIK Pemohon</div><div class="detail-value"><?= esc($detail_data['nik_pemohon'] ?? '-') ?></div></div>
                            <div class="detail-row"><div class="detail-label">No HP</div><div class="detail-value"><?= esc($detail_data['no_hp'] ?? '-') ?></div></div>
                            <div class="detail-row"><div class="detail-label">Email</div><div class="detail-value"><?= esc($detail_data['email'] ?? '-') ?></div></div>
                            <div class="detail-row"><div class="detail-label">Tanggal Pengajuan</div><div class="detail-value"><?= esc(formatDate($detail_data['effective_created_at'] ?? '')) ?></div></div>
                        </div>

                        <div class="detail-card">
                            <h3><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Informasi Lokasi</h3>
                            <div class="detail-row"><div class="detail-label">Kecamatan</div><div class="detail-value"><?= esc($detail_data['nama_kecamatan'] ?? '-') ?></div></div>
                            <div class="detail-row"><div class="detail-label">Desa</div><div class="detail-value"><?= esc($detail_data['nama_desa'] ?? '-') ?></div></div>
                        </div>

                        <div class="detail-card">
                            <h3><i class="fa-solid fa-child" aria-hidden="true"></i> Data Anak</h3>
                            <div class="detail-row">
                                <div class="detail-label">Jumlah KIA</div>
                                <div class="detail-value"><?= count($daftar_anak) ?> anak</div>
                            </div>
                            <?php foreach ($daftar_anak as $no_anak => $anak): ?>
                            <?php $usia_anak = siprima_kia_usia((string)($anak['tanggal_lahir'] ?? '')); ?>
                            <div class="detail-row">
                                <div class="detail-label">Anak <?= $no_anak + 1 ?></div>
                                <div class="detail-value">
                                    <?= esc(($anak['nama'] ?? '') !== '' ? $anak['nama'] : '-') ?> <small>(NIK: <?= esc(($anak['nik'] ?? '') !== '' ? $anak['nik'] : '-') ?>)</small>
                                    <div class="pemilik-info"><strong>Tanggal lahir:</strong> <?= esc(($anak['tanggal_lahir'] ?? '') !== '' ? date('d-m-Y', strtotime((string)$anak['tanggal_lahir'])) : '-') ?><?= $usia_anak !== null && $usia_anak >= 0 ? ' (' . (int)$usia_anak . ' tahun)' : '' ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <?php
                        $syarat_metode = (string)($detail_data['metode_pengambilan'] ?? '');
                        $syarat_tampil = $syarat_metode !== '' && $fase_hadir; // kehadiran untuk kartu fisik, boleh sebelum PDF selesai
                        ?>
                        <?php if ($syarat_tampil): ?>
                        <?php $syarat_kurang = siprima_kia_syarat_kurang($detail_data); ?>
                        <div class="detail-card">
                            <h3><i class="fa-solid fa-user-check" aria-hidden="true"></i> Konfirmasi Kehadiran</h3>
                            <div class="detail-row"><div class="detail-label">Cara Pengambilan</div><div class="detail-value"><?= esc(siprima_cetak_ktp_metode_label($syarat_metode)) ?></div></div>
                            <div class="detail-row"><div class="detail-label">Syarat</div><div class="detail-value"><span class="status-badge <?= $syarat_kurang === null ? 'status-selesai' : 'status-diajukan' ?>"><?= esc(siprima_kia_syarat_teks($detail_data)) ?></span></div></div>
                            <?php if ($syarat_metode === 'ambil_kantor'): ?>
                                <?php if (!empty($detail_data['hadir_dikonfirmasi_at'])): ?>
                                <div class="detail-row"><div class="detail-label">Dikonfirmasi</div><div class="detail-value"><?= esc(formatDate($detail_data['hadir_dikonfirmasi_at'])) ?></div></div>
                                <?php else: ?>
                                <form method="POST" style="margin-top:10px" onsubmit="return confirm('Pemohon sudah hadir di kantor dan identitasnya sesuai? Nomor antrian loket KIA akan dibuat.');">
                                    <?= csrf_input(); ?>
                                    <input type="hidden" name="action" value="konfirmasi_hadir">
                                    <input type="hidden" name="permohonan_id" value="<?= (int)$detail_data['id'] ?>">
                                    <button type="submit" class="update-btn"<?= $bahan_cetak['tersedia'] ? '' : ' disabled aria-describedby="bahanCetakKia"' ?>>Konfirmasi Hadir &amp; Buat Nomor Antrian</button>
                                </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="detail-row"><div class="detail-label">Alamat Pengiriman</div><div class="detail-value" style="white-space:pre-line"><?= esc($detail_data['alamat_pengiriman'] ?? '-') ?></div></div>
                                <div class="detail-row"><div class="detail-label">No HP Penerima</div><div class="detail-value"><?= esc($detail_data['no_hp_penerima'] ?? '-') ?></div></div>
                                <?php if (!empty($detail_data['kurir_dikonfirmasi_at'])): ?>
                                <div class="detail-row"><div class="detail-label">Kurir</div><div class="detail-value"><?= esc(siprima_cetak_ktp_kurir_label($detail_data['kurir'] ?? null)) ?> <small>(<?= esc(formatDate($detail_data['kurir_dikonfirmasi_at'])) ?>)</small></div></div>
                                <?php if (!empty($detail_data['bukti_kurir'])): ?>
                                <div class="dokumen-grid" style="margin-top:8px"><?php $dokumen_kartu(['path' => $detail_data['bukti_kurir'], 'uploaded_name' => basename((string)$detail_data['bukti_kurir']), 'original_name' => 'Screenshot pesanan kurir', 'type' => 'bukti_kurir']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($detail_data['hadir_dikonfirmasi_at'])): ?>
                                <div class="detail-row"><div class="detail-label">Kurir Hadir</div><div class="detail-value"><?= esc(formatDate($detail_data['hadir_dikonfirmasi_at'])) ?></div></div>
                                <?php else: ?>
                                <form method="POST" style="margin-top:10px" onsubmit="return confirm('Kurir sudah hadir di kantor dan sesuai pesanan pada screenshot?');">
                                    <?= csrf_input(); ?>
                                    <input type="hidden" name="action" value="konfirmasi_hadir">
                                    <input type="hidden" name="permohonan_id" value="<?= (int)$detail_data['id'] ?>">
                                    <button type="submit" class="update-btn"<?= $bahan_cetak['tersedia'] ? '' : ' disabled aria-describedby="bahanCetakKia"' ?>>Konfirmasi Kurir Hadir</button>
                                </form>
                                <?php endif; ?>
                                <form method="POST" style="margin-top:10px" onsubmit="return confirm('Tolak bukti kurir? Screenshot pesanan dihapus, pemohon diminta mengunggah ulang.');">
                                    <?= csrf_input(); ?>
                                    <input type="hidden" name="action" value="tolak_kurir">
                                    <input type="hidden" name="permohonan_id" value="<?= (int)$detail_data['id'] ?>">
                                    <button type="submit" class="update-btn" style="background:#b91c1c">Tolak Bukti Kurir</button>
                                </form>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($syarat_kurang !== null): ?>
                            <p style="color:#92400e; font-size:13px; margin-top:8px;">Kartu fisik KIA dicetak dan diserahkan setelah kehadiran dikonfirmasi.<?= ($detail_data['status'] ?? '') === 'selesai' ? ' PDF KIA sudah dapat diunduh pemohon.' : '' ?></p>
                            <?php endif; ?>
                            <?php if (($detail_data['status'] ?? '') !== 'selesai'): ?>
                            <p style="color:#6b7280; font-size:13px; margin-top:8px;">Kehadiran boleh dikonfirmasi sebelum PDF selesai. Kartu ditandai diserahkan setelah semua PDF diunggah dan status Selesai.</p>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if (($detail_data['status'] ?? '') === 'selesai'): ?>
                        <?php
                        $ambil_metode = $detail_data['metode_pengambilan'] ?? null;
                        $ambil_berikut = siprima_cetak_ktp_tahap_berikutnya($ambil_metode, $detail_data['tahap_pengambilan'] ?? null);
                        ?>
                        <div class="detail-card">
                            <h3><i class="fa-solid fa-hand-holding" aria-hidden="true"></i> Konfirmasi Pengambilan KIA</h3>
                            <div class="detail-row">
                                <div class="detail-label">Cara Pengambilan</div>
                                <div class="detail-value"><?= esc(siprima_cetak_ktp_metode_label($ambil_metode)) ?></div>
                            </div>
                            <?php if ($ambil_metode === 'cod'): ?>
                            <div class="detail-row"><div class="detail-label">Alamat Pengiriman</div><div class="detail-value" style="white-space:pre-line"><?= esc($detail_data['alamat_pengiriman'] ?? '-') ?></div></div>
                            <div class="detail-row"><div class="detail-label">No HP Penerima</div><div class="detail-value"><?= esc($detail_data['no_hp_penerima'] ?? '-') ?></div></div>
                            <?php endif; ?>
                            <div class="detail-row">
                                <div class="detail-label">Tahap</div>
                                <div class="detail-value"><?= esc(siprima_cetak_ktp_tahap_label($detail_data['tahap_pengambilan'] ?? null)) ?><?= !empty($detail_data['pengambilan_updated_at']) ? ' <small>(' . esc(formatDate($detail_data['pengambilan_updated_at'])) . ')</small>' : '' ?></div>
                            </div>
                            <?php if (!empty($detail_data['nama_pengambil'])): ?>
                            <div class="detail-row"><div class="detail-label"><?= esc(siprima_cetak_ktp_label_pengambil($ambil_metode)) ?></div><div class="detail-value"><?= esc($detail_data['nama_pengambil']) ?></div></div>
                            <?php endif; ?>
                            <?php if (!empty($detail_data['bukti_pengambilan'])): ?>
                            <div class="dokumen-grid" style="margin-top:8px"><?php $dokumen_kartu(['path' => $detail_data['bukti_pengambilan'], 'uploaded_name' => basename((string)$detail_data['bukti_pengambilan']), 'original_name' => 'Foto bukti terima', 'type' => 'bukti_pengambilan']); ?></div>
                            <?php endif; ?>
                            <?php if ($ambil_berikut !== null && siprima_kia_syarat_kurang($detail_data) !== null): ?>
                            <p style="color:#92400e; font-size:13px; margin-top:8px;">Konfirmasi kehadiran dulu sebelum menandai pengambilan.</p>
                            <?php elseif ($ambil_berikut !== null): ?>
                            <?php $ambil_wajib_foto = siprima_cetak_ktp_tahap_wajib_foto($ambil_berikut); ?>
                            <form method="POST" style="margin-top:10px"<?= $ambil_wajib_foto ? ' enctype="multipart/form-data"' : '' ?> onsubmit="return confirm('Tandai pengambilan KIA? Tahap ini tidak dapat dibatalkan.');">
                                <?= csrf_input(); ?>
                                <input type="hidden" name="action" value="update_pengambilan">
                                <input type="hidden" name="id" value="<?= (int)$detail_data['id'] ?>">
                                <input type="hidden" name="tahap" value="<?= esc($ambil_berikut) ?>">
                                <input type="hidden" name="versi_pengambilan" value="<?= esc(siprima_cetak_ktp_versi_pengambilan($detail_data)) ?>">
                                <?php if (siprima_cetak_ktp_tahap_wajib_nama($ambil_berikut)): ?>
                                <label for="namaPengambil" style="display:block;font-weight:600;color:#374151;font-size:14px;margin-bottom:4px"><?= esc(siprima_cetak_ktp_label_pengambil($ambil_metode)) ?> <span style="color:red">*</span></label>
                                <input type="text" id="namaPengambil" name="nama_pengambil" class="status-select" maxlength="100" required>
                                <?php endif; ?>
                                <?php if ($ambil_wajib_foto): ?>
                                <label for="buktiPengambilan" style="display:block;font-weight:600;color:#374151;font-size:14px;margin:10px 0 4px">Foto Bukti Terima <span style="color:red">*</span></label>
                                <input type="file" id="buktiPengambilan" name="bukti_pengambilan" class="status-select" accept="image/jpeg,image/png,.jpg,.jpeg,.png" required>
                                <p style="color:#6b7280; font-size:13px; margin:4px 0 0;">JPG/PNG, dikompres otomatis.</p>
                                <?php endif; ?>
                                <button type="submit" class="update-btn" style="margin-top:10px">Tandai <?= esc(siprima_cetak_ktp_tahap_label($ambil_berikut)) ?></button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($detail_data['keterangan'])): ?>
                        <div class="detail-card">
                            <h3><i class="fa-regular fa-message" aria-hidden="true"></i> Keterangan/Pesan dari Pemohon</h3>
                            <div class="detail-row"><div class="detail-value"><?= nl2br(esc($detail_data['keterangan'])) ?></div></div>
                        </div>
                        <?php endif; ?>

                        <div class="detail-card" data-service-current-note style="display:<?= empty($detail_data['alasan']) ? 'none' : 'block' ?>">
                            <h3><i class="fa-solid fa-note-sticky" aria-hidden="true"></i> Catatan Status</h3>
                            <div class="detail-row"><div class="detail-value" data-service-note-value style="white-space:pre-wrap"><?= esc($detail_data['alasan'] ?? '') ?></div></div>
                        </div>

                        <?php if (!empty($detail_alasan_history)): ?>
                        <div class="detail-card">
                            <h3><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> Riwayat Alasan Penolakan</h3>
                            <?php foreach ($detail_alasan_history as $history_item): ?>
                            <div class="detail-row">
                                <div class="detail-value">
                                    <?= nl2br(esc($history_item['alasan'] ?? '-')) ?>
                                    <div style="margin-top:6px; font-size:12px; color:#6b7280;"><?= esc($history_item['created_at_formatted'] ?? '-') ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Dokumen: bersama (selfie, KK, KTP orang tua) lalu per anak (akta kelahiran, pasfoto) -->
                    <?php if (!empty($grup_dokumen['bersama'])): ?>
                    <div class="dokumen-section">
                        <h3><i class="fa-solid fa-paperclip" aria-hidden="true"></i> Dokumen Bersama</h3>
                        <div class="dokumen-grid">
                            <?php foreach ($grup_dokumen['bersama'] as $file) $dokumen_kartu($file); ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php foreach ($daftar_anak as $i => $anak): ?>
                    <div class="dokumen-section">
                        <h3><i class="fa-solid fa-paperclip" aria-hidden="true"></i> Anak <?= $i + 1 ?>: <?= esc($anak['nama']) ?> <small style="font-weight:400">(NIK: <?= esc($anak['nik']) ?>)</small></h3>
                        <?php if (empty($grup_dokumen[$i])): ?>
                            <p style="color:#666; font-style:italic;">Tidak ada dokumen untuk anak ini.</p>
                        <?php else: ?>
                        <div class="dokumen-grid">
                            <?php foreach ($grup_dokumen[$i] as $file) $dokumen_kartu($file); ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>

                    <!-- PDF hasil KIA: satu PDF per anak, wajib lengkap sebelum Selesai; pemohon dapat mengunduhnya setelah Selesai -->
                    <?php $hasil_boleh_unggah = in_array($detail_data['status'] ?? '', ['diproses', 'selesai'], true); ?>
                    <div class="dokumen-section" id="pdf-hasil-kia">
                        <h3><i class="fa-solid fa-file-circle-check" aria-hidden="true"></i> PDF Hasil KIA</h3>
                        <?php if (!$hasil_boleh_unggah): ?>
                            <p style="color:#6b7280; font-size:14px;">PDF hasil KIA dapat diunggah setelah status permohonan <strong>Diproses</strong>.</p>
                        <?php endif; ?>
                        <?php foreach (siprima_kia_hasil($detail_data) as $i => $anak_hasil): ?>
                        <div class="detail-card" style="margin-bottom:10px">
                            <div class="detail-row">
                                <div class="detail-label">Anak <?= $i + 1 ?></div>
                                <div class="detail-value"><?= esc($anak_hasil['nama']) ?>
                                    <span class="status-badge <?= $anak_hasil['pdf'] ? 'status-selesai' : 'status-diajukan' ?>"><?= $anak_hasil['pdf'] ? 'PDF sudah diunggah' : 'Belum ada PDF' ?></span>
                                </div>
                            </div>
                            <?php if ($anak_hasil['pdf']): ?>
                            <div class="dokumen-grid" style="margin-top:8px"><?php $dokumen_kartu(['path' => $anak_hasil['pdf']['path'], 'uploaded_name' => basename((string)$anak_hasil['pdf']['path']),
                                'original_name' => (string)($anak_hasil['pdf']['nama_asli'] ?? 'PDF KIA'), 'type' => 'hasil_kia', 'size' => (int)($anak_hasil['pdf']['ukuran'] ?? 0)]); ?></div>
                            <p style="color:#6b7280; font-size:13px; margin:6px 0 0;">Diunggah <?= esc(formatDate($anak_hasil['pdf']['diunggah_at'] ?? null)) ?></p>
                            <?php endif; ?>
                            <?php if ($hasil_boleh_unggah): ?>
                            <form method="POST" enctype="multipart/form-data" style="margin-top:10px"<?= $anak_hasil['pdf'] ? " onsubmit=\"return confirm('Ganti PDF hasil KIA anak ini? File lama dihapus.');\"" : '' ?>>
                                <?= csrf_input(); ?>
                                <input type="hidden" name="action" value="upload_hasil_kia">
                                <input type="hidden" name="permohonan_id" value="<?= (int)$detail_data['id'] ?>">
                                <input type="hidden" name="anak" value="<?= (int)$i ?>">
                                <label for="hasilPdf<?= (int)$i ?>" style="display:block;font-weight:600;color:#374151;font-size:14px;margin-bottom:4px"><?= $anak_hasil['pdf'] ? 'Ganti' : 'Unggah' ?> PDF KIA <?= esc($anak_hasil['nama']) ?></label>
                                <input type="file" id="hasilPdf<?= (int)$i ?>" name="hasil_pdf" class="status-select" accept="application/pdf,.pdf" required>
                                <p style="color:#6b7280; font-size:13px; margin:4px 0 0;">File PDF, maksimal 1 MB.</p>
                                <button type="submit" class="update-btn" style="margin-top:8px"><?= $anak_hasil['pdf'] ? 'Ganti PDF' : 'Unggah PDF' ?></button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Ubah status -->
                    <div class="status-form-container">
                        <?php
                        $serviceTrackingTable = KIA_TABEL;
                        $trackingTransitions = serviceTrackingTransitions(KIA_TABEL);
                        // PDF hasil KIA belum lengkap: Selesai belum dapat dipilih.
                        $hasil_kurang = siprima_kia_hasil_kurang($detail_data);
                        if ($hasil_kurang !== null) {
                            $trackingTransitions['diproses'] = array_values(array_diff($trackingTransitions['diproses'], ['selesai']));
                        }
                        // Sudah masuk tahap pengambilan: Selesai tidak bisa dikoreksi menjadi Ditolak.
                        if ((string)($detail_data['tahap_pengambilan'] ?? '') !== '') {
                            $trackingTransitions['selesai'] = ['selesai'];
                        }
                        ob_start();
                        include __DIR__ . '/service_tracking_form.php';
                        $tracking_panel_html = ob_get_clean();
                        ?>
                        <h3><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> Ubah Status Pengajuan</h3>
                        <p class="status-ktp-info">KIA boleh dikerjakan tanpa menunggu pemohon datang. Pilih <strong>Selesai &ndash; PDF tersedia</strong> bila PDF hasil KIA setiap anak sudah diunggah di bagian <strong>PDF Hasil KIA</strong>: pemohon diberi tahu dan langsung dapat mengunduh PDF-nya. Kartu fisik dicetak saat pemohon (Ambil di Kantor) atau kurir resmi (COD) hadir dan dikonfirmasi front office, lalu ditandai di <strong>Konfirmasi Pengambilan KIA</strong>. Ditolak boleh langsung dari Diajukan.</p>
                        <?php if ($hasil_kurang !== null && ($detail_data['status'] ?? '') === 'diproses'): ?>
                        <p style="color:#92400e; font-size:13px; margin:0 0 8px;"><?= esc($hasil_kurang) ?> <a href="#pdf-hasil-kia">Ke bagian PDF Hasil KIA</a></p>
                        <?php endif; ?>
                        <form method="POST" class="status-form" data-konfirmasi-selesai="PDF KIA setiap anak sudah diunggah dan benar? Pemohon akan diberi tahu bahwa PDF KIA sudah dapat diunduh." data-muat-ulang-status="1">
                            <?= csrf_input(); ?>
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="expected_status" value="<?= esc($detail_data['status'] ?? '') ?>">
                            <input type="hidden" name="history_version" value="<?= (int)$trackingVersion ?>">
                            <input type="hidden" name="table" value="<?= esc(KIA_TABEL) ?>">
                            <input type="hidden" name="id" value="<?= (int)$detail_data['id'] ?>">
                            <label for="status_kia">Status</label>
                            <select name="status" id="status_kia" class="status-select" data-status="<?= esc($detail_data['status'] ?? '') ?>" onchange="toggleAlasan(this)">
                                <option value="diajukan" <?= ($detail_data['status'] ?? '') === 'diajukan' ? 'selected' : '' ?>>Diajukan</option>
                                <option value="diproses" <?= ($detail_data['status'] ?? '') === 'diproses' ? 'selected' : '' ?>>Diproses</option>
                                <option value="selesai" <?= ($detail_data['status'] ?? '') === 'selesai' ? 'selected' : '' ?>>Selesai – PDF tersedia</option>
                                <option value="ditolak" <?= ($detail_data['status'] ?? '') === 'ditolak' ? 'selected' : '' ?>>Ditolak (wajib isi alasan)</option>
                            </select>
                            <textarea name="alasan" rows="3" maxlength="255" placeholder="Tulis alasan penolakan (wajib bila Ditolak) atau catatan untuk pemohon" aria-label="Alasan atau catatan untuk pemohon"></textarea>
                            <button type="submit" class="update-btn">Update Status</button>
                        </form>
                    </div>

                    <section class="operator-service-activity" aria-label="Riwayat pelayanan dan komentar pemohon">
                    <div class="operator-service-history">
                        <?= $tracking_panel_html ?>
                    </div>
                    <div class="dokumen-section operator-service-comments">
                        <h3><i class="fa-regular fa-comments" aria-hidden="true"></i> Komentar / Klarifikasi Pemohon</h3>
                        <div id="operatorKomentarList" style="display:flex; flex-direction:column; gap:10px;">
                            <?php if (!empty($detail_komentar_permohonan)): ?>
                                <?php foreach ($detail_komentar_permohonan as $komentar): ?>
                                    <div style="border:1px solid #e5e7eb; border-radius:8px; padding:12px; background:#fff;">
                                        <div style="display:flex; justify-content:space-between; gap:12px; margin-bottom:6px; color:#6b7280; font-size:12px;">
                                            <span>
                                                <strong style="color:#374151;"><?= esc($komentar['nama_user'] ?? '-') ?></strong>
                                                (<?= esc(str_replace('_', ' ', $komentar['user_role'] ?? '-')) ?>)
                                            </span>
                                            <span><?= esc($komentar['created_at_formatted'] ?? '-') ?></span>
                                        </div>
                                        <div style="white-space:pre-wrap; color:#1f2937; font-size:14px;"><?= esc($komentar['komentar'] ?? '') ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p id="operatorKomentarEmpty" style="color: #666; font-style: italic;">Belum ada komentar atau klarifikasi dari pemohon.</p>
                            <?php endif; ?>
                        </div>

                        <?php
                        $komentar_parent_id = 0;
                        foreach (array_reverse($detail_komentar_permohonan) as $komentar_parent) {
                            if (($komentar_parent['user_role'] ?? '') !== 'operator') {
                                $komentar_parent_id = (int)($komentar_parent['id'] ?? 0);
                                break;
                            }
                        }
                        ?>
                        <form method="POST" id="operatorKomentarForm" style="margin-top:16px; padding-top:16px; border-top:1px solid #e5e7eb;">
                            <?= csrf_input(); ?>
                            <input type="hidden" name="action" value="reply_komentar_permohonan">
                            <input type="hidden" name="permohonan_id" value="<?= (int)$detail_data['id'] ?>">
                            <input type="hidden" name="parent_id" value="<?= $komentar_parent_id ?>">
                            <label for="balasan_komentar" style="display:block; font-weight:600; margin-bottom:6px;">Balas Komentar Pemohon</label>
                            <textarea id="balasan_komentar" name="komentar" rows="3" maxlength="1000" required
                                placeholder="Tuliskan balasan atau klarifikasi untuk pemohon..."
                                style="width:100%; box-sizing:border-box; padding:10px 12px; border:1px solid #d1d5db; border-radius:8px; resize:vertical;"></textarea>
                            <small style="display:block; color:#6b7280; margin-top:5px;">Maksimal 1000 karakter. Balasan hanya berupa teks.</small>
                            <button type="submit" class="update-btn" style="margin-top:10px;">
                                <i class="fas fa-reply"></i> Kirim Balasan
                            </button>
                        </form>
                        <script>
                        (() => {
                            const pollUrl = new URL(window.location.href);
                            pollUrl.searchParams.set('komentar_poll', '1');
                            pollUrl.searchParams.set('permohonan_id', '<?= (int)$detail_data['id'] ?>');
                            let lastCommentId = <?= !empty($detail_komentar_permohonan) ? (int)($detail_komentar_permohonan[array_key_last($detail_komentar_permohonan)]['id'] ?? 0) : 0 ?>;
                            const escapeComment = (value) => String(value ?? '')
                                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                                .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                            const pollComments = () => {
                                if (document.hidden) return;
                                fetch(pollUrl.toString(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
                                .then(response => response.ok ? response.json() : Promise.reject())
                                .then(data => {
                                    if (!data.success || !Array.isArray(data.komentar)) return;
                                    const newLastId = Number(data.last_comment_id || 0);
                                    if (newLastId === lastCommentId) return;
                                    const list = document.getElementById('operatorKomentarList');
                                    if (list) {
                                        list.innerHTML = data.komentar.map(item => `
                                            <div style="border:1px solid #e5e7eb; border-radius:8px; padding:12px; background:${item.user_role === 'operator' ? '#eff6ff' : '#fff'};">
                                                <div style="display:flex; justify-content:space-between; gap:12px; margin-bottom:6px; color:#6b7280; font-size:12px;">
                                                    <span><strong style="color:#374151;">${escapeComment(item.nama_user || '-')}</strong> (${escapeComment(String(item.user_role || '-').replace(/_/g, ' '))})</span>
                                                    <span>${escapeComment(item.created_at_formatted || '-')}</span>
                                                </div>
                                                <div style="white-space:pre-wrap; color:#1f2937; font-size:14px;">${escapeComment(item.komentar || '')}</div>
                                            </div>
                                        `).join('');
                                    }
                                    const latestPemohon = [...data.komentar].reverse().find(item => item.user_role !== 'operator');
                                    const parentInput = document.querySelector('#operatorKomentarForm input[name="parent_id"]');
                                    if (parentInput && latestPemohon) parentInput.value = String(latestPemohon.id || 0);
                                    lastCommentId = newLastId;
                                })
                                .catch(() => {});
                            };
                            window.setInterval(pollComments, 25000);
                        })();
                        </script>
                    </div>
                    </section>
                </div>

            <?php else: ?>
                <div class="wilayah-info">
                    <div class="wilayah-icon">📍</div>
                    <div class="wilayah-text">
                        <h4>Wilayah Tugas Anda</h4>
                        <p><?= esc($wilayah_tugas) ?></p>
                    </div>
                </div>

                <div class="stats-cards">
                    <div class="stat-card total"><h3>Total Pengajuan</h3><div class="count"><?= $stats['total'] ?></div></div>
                    <div class="stat-card diajukan"><h3>Diajukan</h3><div class="count"><?= $stats['diajukan'] ?></div></div>
                    <div class="stat-card diproses"><h3>Sedang Diproses</h3><div class="count"><?= $stats['diproses'] ?></div></div>
                    <div class="stat-card selesai"><h3>Selesai (PDF Tersedia)</h3><div class="count"><?= $stats['selesai'] ?></div></div>
                    <div class="stat-card ditolak"><h3>Ditolak</h3><div class="count"><?= $stats['ditolak'] ?></div></div>
                </div>

                <div class="filter-section">
                    <h3>Filter Pengajuan</h3>
                    <form method="GET" class="filters">
                        <input type="hidden" name="page" value="1">
                        <div class="filter-group">
                            <label for="search_nama">Cari Nama / NIK</label>
                            <input type="text" name="search_nama" id="search_nama" value="<?= esc($search_nama) ?>" placeholder="Nama pemohon, nama atau NIK anak">
                        </div>
                        <div class="filter-group">
                            <label for="kecamatan">Kecamatan</label>
                            <select name="kecamatan" id="kecamatan">
                                <option value="">Semua Kecamatan</option>
                                <?php foreach (array_unique($allowed_kecamatan_names) as $nama_kecamatan): ?>
                                    <option value="<?= esc($nama_kecamatan) ?>" <?= $filter_kecamatan === $nama_kecamatan ? 'selected' : '' ?>><?= esc($nama_kecamatan) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label for="status">Status</label>
                            <select name="status" id="status">
                                <option value="">Semua Status</option>
                                <option value="diajukan" <?= $filter_status === 'diajukan' ? 'selected' : '' ?>>Diajukan</option>
                                <option value="diproses" <?= $filter_status === 'diproses' ? 'selected' : '' ?>>Diproses</option>
                                <option value="selesai" <?= $filter_status === 'selesai' ? 'selected' : '' ?>>Selesai – PDF tersedia</option>
                                <option value="ditolak" <?= $filter_status === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                            </select>
                        </div>
                        <button type="submit" class="btn-filter">Terapkan Filter</button>
                        <a href="proses_kia.php" class="btn-reset">Reset Filter</a>
                    </form>
                </div>

                <div class="table-section">
                    <h2>
                        Daftar Pengajuan KIA
                        <span class="table-count">Total: <?= $total_submissions ?> data | Halaman <?= $current_page ?> dari <?= max(1, $total_pages) ?></span>
                    </h2>

                    <?php if (empty($submissions)): ?>
                        <div class="empty-state">
                            <i>📭</i>
                            <h4>Tidak ada pengajuan ditemukan</h4>
                            <p>Tidak ada permohonan KIA dari wilayah tugas Anda dengan filter yang dipilih.</p>
                        </div>
                    <?php else: ?>
                        <div class="ambil-legenda" aria-label="Keterangan warna baris pengambilan KIA">
                            <span><i style="background:#fef9c3"></i> Pemohon memilih COD</span>
                            <span><i style="background:#ecfdf5"></i> Pemohon memilih Ambil di Kantor</span>
                            <span><i style="background:#bbf7d0;box-shadow:inset 3px 0 0 #16a34a"></i> Pengambilan sudah ditandai operator</span>
                        </div>
                        <div style="overflow-x:auto">
                        <table>
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Tanggal</th>
                                    <th>Pemohon</th>
                                    <th>Anak</th>
                                    <th>Cara Pengambilan</th>
                                    <th>Kecamatan</th>
                                    <th>Desa</th>
                                    <th>Status Saat Ini</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="tabel-permohonan-konten">
                                <?php $no = ($current_page - 1) * $per_page + 1; ?>
                                <?php foreach ($submissions as $row): ?>
                                    <?php
                                    $anak_baris = siprima_kia_daftar_dari_baris($row);
                                    $status = strtolower((string)$row['status']);
                                    $badge_class = match($status) {
                                        'selesai' => 'status-selesai', 'ditolak' => 'status-ditolak', 'diproses' => 'status-diproses', default => 'status-diajukan'
                                    };
                                    // Warna baris pengambilan: sudah ditandai operator > COD > Ambil di Kantor; lainnya tanpa warna.
                                    $kelas_baris = '';
                                    if ($status === 'selesai') {
                                        if (!empty($row['tahap_pengambilan'])) $kelas_baris = 'ambil-ditandai';
                                        elseif (($row['metode_pengambilan'] ?? '') === 'cod') $kelas_baris = 'ambil-cod';
                                        elseif (($row['metode_pengambilan'] ?? '') === 'ambil_kantor') $kelas_baris = 'ambil-kantor';
                                    }
                                    ?>
                                    <tr<?= $kelas_baris !== '' ? ' class="' . $kelas_baris . '"' : '' ?>>
                                        <td><?= $no++ ?></td>
                                        <td>
                                            <small>Pengajuan:</small> <?= esc(formatDate($row['created_at'] ?? '')) ?><br>
                                            <small>Update:</small> <?= esc(formatDate($row['updated_at'] ?? '')) ?>
                                        </td>
                                        <td><?= esc($row['nama_pemohon'] ?? '-') ?><?= sumberPemohonBadge($row['role_pemohon'] ?? null) ?>
                                            <?php if (($kiosk_nomor_daftar[(int)$row['id']]['nomor'] ?? '') !== ''): ?><br><small>Antrian <strong><?= esc($kiosk_nomor_daftar[(int)$row['id']]['nomor']) ?></strong></small>
                                            <?php elseif ($nomor_lama = kiosk_nomor_hangus($kiosk_nomor_daftar ?? [], $kiosk_nomor_lama_daftar ?? [], ['jenis' => 'kia'] + $row)): // nomor hari sebelumnya, sudah direset ?><br><small style="color:#6b7280" title="Nomor sudah direset; buat nomor baru saat pemohon datang lagi">Antrian <s><?= esc($nomor_lama['nomor']) ?></s> (<?= esc(kiosk_label_hari_nomor($nomor_lama['waktu'])) ?>)</small><?php endif; ?></td>
                                        <td>
                                            <?= esc(($anak_baris[0]['nama'] ?? '') !== '' ? $anak_baris[0]['nama'] : '-') ?>
                                            <?php if (count($anak_baris) > 1): ?><br><small>dan <?= count($anak_baris) - 1 ?> anak lainnya</small><?php endif; ?>
                                        </td>
                                        <td><span class="jenis-badge jenis-ktp"><?= esc(siprima_cetak_ktp_metode_label($row['metode_pengambilan'] ?? null)) ?></span></td>
                                        <td><?= esc($row['nama_kecamatan'] ?? '-') ?></td>
                                        <td><?= esc($row['nama_desa'] ?? '-') ?></td>
                                        <td>
                                            <span class="status-badge <?= $badge_class ?>"><?= esc(ucfirst($row['status'])) ?></span>
                                            <?php if ($status === 'selesai' && (empty($row['metode_pengambilan']) || !empty($row['tahap_pengambilan']))): ?>
                                            <small style="display:inline-block;margin-top:6px;padding:2px 8px;border-radius:999px;background:#ecfdf5;color:#065f46;font-weight:600">
                                                <?= esc(empty($row['metode_pengambilan']) ? 'Menunggu pilihan pengambilan'
                                                    : siprima_cetak_ktp_metode_label($row['metode_pengambilan']) . (!empty($row['tahap_pengambilan']) ? ': ' . siprima_cetak_ktp_tahap_label($row['tahap_pengambilan']) : '')) ?>
                                            </small>
                                            <?php elseif (in_array($status, ['diajukan', 'diproses', 'selesai'], true) && !empty($row['metode_pengambilan']) && ($syarat_teks = siprima_kia_syarat_teks($row)) !== ''): // kartu fisik: menunggu/sudah hadir (boleh sebelum PDF selesai) ?>
                                            <small style="display:inline-block;margin-top:6px;padding:2px 8px;border-radius:999px;font-weight:600;<?= siprima_kia_syarat_kurang($row) === null ? 'background:#ecfdf5;color:#065f46' : 'background:#fef3c7;color:#92400e' ?>">
                                                <?= esc(siprima_cetak_ktp_metode_label($row['metode_pengambilan']) . ': ' . $syarat_teks) ?>
                                            </small>
                                            <?php endif; ?>
                                            <small style="display:block;margin-top:6px">Status diperbarui: <?= esc(serviceTrackingUpdatedLabel($koneksi, KIA_TABEL, (int)$row['id'])) ?></small>
                                        </td>
                                        <td>
                                            <a href="?detail_id=<?= (int)$row['id'] ?>&page=<?= $current_page ?>&status=<?= urlencode($filter_status) ?>&kecamatan=<?= urlencode($filter_kecamatan) ?>&search_nama=<?= urlencode($search_nama) ?>" class="btn-detail">Detail</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>

                        <?php if ($total_pages > 1): ?>
                        <div class="pagination">
                            <div class="pagination-info">Menampilkan <?= count($submissions) ?> dari <?= $total_submissions ?> data (Halaman <?= $current_page ?> dari <?= $total_pages ?>)</div>
                            <div class="pagination-links">
                                <?php if ($current_page > 1): ?>
                                    <a href="?<?= esc(http_build_query(array_merge($_GET, ['page' => $current_page - 1]))) ?>" class="pagination-link">← Prev</a>
                                <?php else: ?>
                                    <span class="pagination-link disabled">← Prev</span>
                                <?php endif; ?>
                                <?php
                                $start_page = max(1, $current_page - 2);
                                $end_page = min($total_pages, $current_page + 2);
                                if ($start_page == 1) $end_page = min($total_pages, $start_page + 4);
                                if ($end_page == $total_pages) $start_page = max(1, $end_page - 4);
                                for ($i = $start_page; $i <= $end_page; $i++):
                                ?>
                                    <a href="?<?= esc(http_build_query(array_merge($_GET, ['page' => $i]))) ?>" class="pagination-link <?= $i == $current_page ? 'active' : '' ?>"><?= $i ?></a>
                                <?php endfor; ?>
                                <?php if ($current_page < $total_pages): ?>
                                    <a href="?<?= esc(http_build_query(array_merge($_GET, ['page' => $current_page + 1]))) ?>" class="pagination-link">Next →</a>
                                <?php else: ?>
                                    <span class="pagination-link disabled">Next →</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>
</div>

<!-- Modal Preview Dokumen -->
<div class="modal-overlay" id="previewModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Preview Dokumen</h3>
            <button type="button" class="btn-cancel" onclick="closePreviewModal()">Tutup</button>
        </div>
        <div class="preview-toolbar" id="imagePreviewToolbar" hidden aria-label="Kontrol tampilan gambar">
            <button type="button" class="preview-tool-btn" onclick="rotatePreviewImage(-90)" title="Putar ke kiri" aria-label="Putar gambar ke kiri">
                <i class="fas fa-rotate-left" aria-hidden="true"></i>
            </button>
            <button type="button" class="preview-tool-btn" onclick="rotatePreviewImage(90)" title="Putar ke kanan" aria-label="Putar gambar ke kanan">
                <i class="fas fa-rotate-right" aria-hidden="true"></i>
            </button>
            <span class="preview-toolbar-separator" aria-hidden="true"></span>
            <button type="button" class="preview-tool-btn" id="previewZoomOutBtn" onclick="zoomPreviewImage(-0.25)" title="Perkecil" aria-label="Perkecil gambar">
                <i class="fas fa-magnifying-glass-minus" aria-hidden="true"></i>
            </button>
            <span class="preview-zoom-label" id="previewZoomLabel" aria-live="polite">100%</span>
            <button type="button" class="preview-tool-btn" id="previewZoomInBtn" onclick="zoomPreviewImage(0.25)" title="Perbesar" aria-label="Perbesar gambar">
                <i class="fas fa-magnifying-glass-plus" aria-hidden="true"></i>
            </button>
        </div>
        <div class="modal-body" id="previewContent">
            Memuat preview...
        </div>
    </div>
</div>

<!-- Modal Logout -->
<div class="modal-overlay" id="logoutModal">
    <div class="modal-box">
        <h3>Konfirmasi Logout</h3>
        <p>Apakah Anda yakin ingin logout?</p>
        <div class="modal-actions">
            <button id="confirmLogout" class="btn-yes">Ya, Logout</button>
            <button id="cancelLogout" class="btn-cancel">Batal</button>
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
    
    if (logoutBtn) logoutBtn.addEventListener('click', showLogoutModal);
    if (logoutBtn2) logoutBtn2.addEventListener('click', showLogoutModal);
    if (confirmLogout) confirmLogout.addEventListener('click', () => window.location.href = '../logout.php');
    if (cancelLogout) cancelLogout.addEventListener('click', hideLogoutModal);
    
    if (logoutModal) {
        logoutModal.addEventListener('click', function(event) {
            if (event.target === logoutModal) hideLogoutModal();
        });
    }
    
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape' && logoutModal.classList.contains('show')) {
            hideLogoutModal();
        }
    });
    
    // Reset to page 1 when changing filter
    const typeFilter = document.getElementById('type');
    if (typeFilter) {
        typeFilter.addEventListener('change', function() {
            document.querySelector('input[name="page"]').value = 1;
        });
    }

    const kecamatanFilter = document.getElementById('kecamatan');
    if (kecamatanFilter) {
        kecamatanFilter.addEventListener('change', function() {
            document.querySelector('input[name="page"]').value = 1;
        });
    }
    
                    const statusFilter = document.getElementById('status');
    if (statusFilter) {
        statusFilter.addEventListener('change', function() {
            document.querySelector('input[name="page"]').value = 1;
        });
    }

    const searchNamaInput = document.getElementById('search_nama');
    if (searchNamaInput) {
        searchNamaInput.addEventListener('input', function() {
            const pageInput = document.querySelector('input[name="page"]');
            if (pageInput) pageInput.value = 1;
        });
    }
});

let previewImageRotation = 0;
let previewImageScale = 1;
let previewImagePanX = 0;
let previewImagePanY = 0;
let previewImageDragStartX = 0;
let previewImageDragStartY = 0;
let previewImageActivePointer = null;
const previewImageMinScale = 0.5;
const previewImageMaxScale = 3;

function setImagePreviewToolbarVisible(visible) {
    const toolbar = document.getElementById('imagePreviewToolbar');
    if (toolbar) toolbar.hidden = !visible;
}

function updatePreviewImageTransform() {
    const image = document.getElementById('previewImage');
    const zoomLabel = document.getElementById('previewZoomLabel');
    const zoomOutButton = document.getElementById('previewZoomOutBtn');
    const zoomInButton = document.getElementById('previewZoomInBtn');

    if (image) {
        image.style.transform = `translate3d(${previewImagePanX}px, ${previewImagePanY}px, 0) rotate(${previewImageRotation}deg) scale(${previewImageScale})`;
    }
    if (zoomLabel) zoomLabel.textContent = `${Math.round(previewImageScale * 100)}%`;
    if (zoomOutButton) zoomOutButton.disabled = previewImageScale <= previewImageMinScale;
    if (zoomInButton) zoomInButton.disabled = previewImageScale >= previewImageMaxScale;
}

function resetPreviewImageTransform() {
    previewImageRotation = 0;
    previewImageScale = 1;
    previewImagePanX = 0;
    previewImagePanY = 0;
    previewImageActivePointer = null;
    updatePreviewImageTransform();
}

function startPreviewImageDrag(event) {
    if (event.button !== 0 || !document.getElementById('previewImage')) return;

    const stage = event.currentTarget;
    event.preventDefault();
    previewImageActivePointer = event.pointerId;
    previewImageDragStartX = event.clientX - previewImagePanX;
    previewImageDragStartY = event.clientY - previewImagePanY;
    stage.classList.add('is-dragging');
    if (stage.setPointerCapture) stage.setPointerCapture(event.pointerId);
}

function movePreviewImageDrag(event) {
    if (previewImageActivePointer !== event.pointerId) return;

    event.preventDefault();
    previewImagePanX = event.clientX - previewImageDragStartX;
    previewImagePanY = event.clientY - previewImageDragStartY;
    updatePreviewImageTransform();
}

function endPreviewImageDrag(event) {
    if (previewImageActivePointer !== event.pointerId) return;

    const stage = event.currentTarget;
    previewImageActivePointer = null;
    stage.classList.remove('is-dragging');
    if (stage.hasPointerCapture && stage.hasPointerCapture(event.pointerId)) {
        stage.releasePointerCapture(event.pointerId);
    }
}

function bindPreviewImageDragging() {
    const stage = document.getElementById('previewImageStage');
    if (!stage) return;

    stage.addEventListener('pointerdown', startPreviewImageDrag);
    stage.addEventListener('pointermove', movePreviewImageDrag);
    stage.addEventListener('pointerup', endPreviewImageDrag);
    stage.addEventListener('pointercancel', endPreviewImageDrag);
}

function rotatePreviewImage(degrees) {
    if (!document.getElementById('previewImage')) return;
    previewImageRotation = (previewImageRotation + degrees) % 360;
    updatePreviewImageTransform();
}

function zoomPreviewImage(delta) {
    if (!document.getElementById('previewImage')) return;
    previewImageScale = Math.min(
        previewImageMaxScale,
        Math.max(previewImageMinScale, Number((previewImageScale + delta).toFixed(2)))
    );
    updatePreviewImageTransform();
}

function closePreviewModal() {
    const modal = document.getElementById('previewModal');
    const content = document.getElementById('previewContent');
    if (modal) modal.classList.remove('show');
    if (content) content.innerHTML = 'Memuat preview...';
    setImagePreviewToolbarVisible(false);
    resetPreviewImageTransform();
}

// Preview Dokumen Function (SAMA DENGAN RS)
function previewDokumen(url, ext) {
    const content = document.getElementById('previewContent');
    content.innerHTML = '<p style="text-align:center; color:#666; padding:50px;">Memuat preview dokumen...</p>';

    let previewHTML = '';
    ext = String(ext || '').toLowerCase();
    setImagePreviewToolbarVisible(false);
    resetPreviewImageTransform();

    if (['jpg', 'jpeg', 'png', 'gif'].includes(ext)) {
        setImagePreviewToolbarVisible(true);
        previewHTML = `<div class="preview-image-stage" id="previewImageStage" title="Tahan klik kiri lalu geser untuk memindahkan gambar"><img id="previewImage" src="${url}" alt="Preview dokumen" draggable="false"></div>`;
    } else if (ext === 'pdf') {
        setImagePreviewToolbarVisible(false);
        // Gunakan Google Docs Viewer dengan URL lengkap
        const baseUrl = window.location.origin;
        const fullUrl = encodeURIComponent(baseUrl + '/' + url.replace(/^\.\.\//, ''));
        const googleViewer = `https://docs.google.com/viewer?url=${fullUrl}&embedded=true`;
        
        previewHTML = `<iframe src="${googleViewer}" style="width:100%; height:500px; border:none;" frameborder="0"></iframe>`;
    } else {
        // File lain: buka tab baru
        window.open(url, '_blank');
        return;
    }

    content.innerHTML = previewHTML;
    document.getElementById('previewModal').classList.add('show');
    if (document.getElementById('previewImage')) {
        bindPreviewImageDragging();
        requestAnimationFrame(updatePreviewImageTransform);
    }
}

// Toggle Alasan Function
function toggleAlasan(select) {
    select.dataset.status = select.value; // warna dropdown mengikuti status terpilih
    const form = select.closest('form');
    const textarea = form ? form.querySelector('textarea[name="alasan"]') : select.parentElement.querySelector('textarea[name="alasan"]');
    if (textarea) {
        const wajibAlasan = select.value === 'ditolak';
        textarea.style.display = 'block';
        textarea.required = wajibAlasan;
    }

    if (form) {
        const uploadSection = form.querySelector('[data-dokumen-hasil-upload]');
        const uploadInput = form.querySelector('input[name="dokumen_hasil[]"]');
        const canUploadHasil = ['diproses', 'selesai'].includes(select.value);

        if (uploadSection) {
            uploadSection.style.display = canUploadHasil ? 'block' : 'none';
        }
        if (uploadInput) {
            uploadInput.disabled = !canUploadHasil;
            if (!canUploadHasil) {
                uploadInput.value = '';
            }
        }
    }
}

// Auto-hide toast notifications
document.addEventListener('DOMContentLoaded', function() {
    const toasts = document.querySelectorAll('.toast');
    toasts.forEach(toast => {
        setTimeout(() => {
            toast.remove();
        }, 5000);
    });
    
    // Set textarea display berdasarkan status saat ini
    const statusSelect = document.querySelector('select[name="status"]');
    if (statusSelect) {
        toggleAlasan(statusSelect);
    }

});

// Tutup modal saat klik luar
document.querySelectorAll('.modal-overlay').forEach(modal => {
    modal.addEventListener('click', e => {
        if (e.target !== modal) return;
        if (modal.id === 'previewModal') {
            closePreviewModal();
        } else {
            modal.classList.remove('show');
        }
    });
});

// Tambahkan event listener untuk download button
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('btn-download') || 
        e.target.closest('.btn-download')) {
        // Biarkan default behavior (download file)
        // Tidak perlu melakukan apa-apa khusus
    }
});

// Suara untuk operator saat ada berkas baru masuk
const audioBaru = new Audio('https://siprima.gorontalokab.go.id/assets/new_task.mp3');

function refreshOperatorOtomatis() {
    const areaTabel = document.getElementById('tabel-permohonan-konten');
    if (!areaTabel) return;

    // Hitung berapa banyak status "Diajukan" yang ada saat ini
    const jumlahDiajukanLama = Array.from(areaTabel.querySelectorAll('span'))
                                    .filter(s => s.innerText.trim() === 'Diajukan').length;

    fetch(window.location.href)
        .then(response => response.text())
        .then(html => {
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const kontenBaru = doc.getElementById('tabel-permohonan-konten');

            if (kontenBaru) {
                // Hitung jumlah "Diajukan" di data terbaru
                const jumlahDiajukanBaru = Array.from(kontenBaru.querySelectorAll('span'))
                                                .filter(s => s.innerText.trim() === 'Diajukan').length;

                // Jika jumlah permohonan baru lebih banyak dari sebelumnya
                if (jumlahDiajukanBaru > jumlahDiajukanLama) {
                    audioBaru.play().catch(e => console.log("Izin audio diperlukan"));
                    const jumlahBaru = jumlahDiajukanBaru - jumlahDiajukanLama;
                    const body = new URLSearchParams({
                        count: String(jumlahBaru),
                        csrf_token: <?= json_encode($csrf_token_value) ?>
                    });
                    fetch('notify_operator_new_submission.php', {
                        method: 'POST',
                        headers: {'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},
                        credentials: 'same-origin',
                        body
                    }).then(response => response.ok ? response.json() : Promise.reject())
                      .then(data => {
                          if (data.success) window.dispatchEvent(new CustomEvent('siprima:notification-refresh'));
                      })
                      .catch(() => {});
                }

                areaTabel.innerHTML = kontenBaru.innerHTML;
            }
        });
}

// Untuk Operator, refresh setiap 1 menit (60000 ms) agar pelayanan lebih sigap
setInterval(refreshOperatorOtomatis, 60000);
</script>
<script src="../assets/js/stable-upload.js?v=20261025-1"></script>
<script src="../assets/js/operator_document_preview.js?v=20260913-1"></script>
</body>
</html>

