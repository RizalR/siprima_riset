<?php
// Menu operator Cetak KTP-el: daftar, detail, ubah status, riwayat, dan komentar untuk tb_cetak_ktp.
// Hasil layanan berupa kartu fisik: status "selesai" berarti KTP-el sudah dicetak dan siap diambil.
require_once __DIR__ . '/service_tracking.php';
require_once '../error_handler.php';
include '../../app/middleware/operator_only.php';
include '../../app/config/koneksi.php';
require_once __DIR__ . '/status_history_helper.php';
require_once __DIR__ . '/upload_compat.php';
require_once __DIR__ . '/../functions/komentar_permohonan.php';
require_once __DIR__ . '/../functions/document_token.php';
require_once __DIR__ . '/../functions/cetak_ktp.php';
require_once __DIR__ . '/../functions/sumber_pemohon.php';
require_once __DIR__ . '/../functions/notifikasi.php';
require_once __DIR__ . '/../functions/kiosk_qsystem.php';

const KTP_TABEL = 'tb_cetak_ktp';
$csrf_token_value = csrf_token();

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

function ktp_ambil_baris(mysqli $koneksi, int $id): ?array
{
    $stmt = $koneksi->prepare("SELECT *, COALESCE(resubmitted_at, created_at) AS effective_created_at,
        (SELECT u.role FROM tb_users u WHERE u.id = tb_cetak_ktp.id_user) AS role_pemohon FROM `tb_cetak_ktp` WHERE id = ? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

// === Polling komentar ===
if (isset($_GET['komentar_poll']) && $_GET['komentar_poll'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $poll_id = (int)($_GET['permohonan_id'] ?? 0);
    $pollRow = $poll_id > 0 ? ktp_ambil_baris($koneksi, $poll_id) : null;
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
    $pollComments = komentar_permohonan_list($koneksi, KTP_TABEL, $poll_id);
    $pollLast = !empty($pollComments) ? end($pollComments) : null;
    echo json_encode(['success' => true, 'komentar' => $pollComments, 'last_comment_id' => (int)($pollLast['id'] ?? 0)]);
    exit;
}

// === Aksi POST: balas komentar & ubah status ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'reply_komentar_permohonan') {
        $permohonan_id = (int)($_POST['permohonan_id'] ?? 0);
        $komentar = (string)($_POST['komentar'] ?? '');
        $parent_id = (int)($_POST['parent_id'] ?? 0);
        $redirect_detail = 'proses_cetak_ktp.php' . ($permohonan_id > 0 ? '?detail_id=' . $permohonan_id : '');

        $permohonan = $permohonan_id > 0 ? ktp_ambil_baris($koneksi, $permohonan_id) : null;
        if ($permohonan === null || !$boleh_akses($permohonan)) {
            $_SESSION['error_message'] = 'Anda tidak memiliki akses ke permohonan ini.';
            header('Location: proses_cetak_ktp.php');
            exit;
        }

        $reply_error = null;
        $reply_id = komentar_permohonan_create($koneksi, KTP_TABEL, $permohonan_id, (int)($_SESSION['id_user'] ?? 0),
            'operator', $komentar, $reply_error, $parent_id > 0 ? $parent_id : null);
        if ($reply_id === null) {
            $_SESSION['error_message'] = $reply_error ?: 'Balasan komentar gagal dikirim.';
            header('Location: ' . $redirect_detail);
            exit;
        }
        if ((int)($permohonan['id_user'] ?? 0) > 0 && function_exists('buatNotifikasiBalasanKomentarOperator')) {
            buatNotifikasiBalasanKomentarOperator($koneksi, (int)$permohonan['id_user'], KTP_TABEL, $permohonan_id);
        }
        $_SESSION['success_message'] = 'Balasan komentar berhasil dikirim.';
        header('Location: ' . $redirect_detail);
        exit;
    }

    // Nomor antrian gagal terbit (agen/QSystem sempat mati): operator membuat ulang untuk pemohon yang sudah hadir.
    if ($_POST['action'] === 'buat_nomor_antrian') {
        $permohonan_id = (int)($_POST['permohonan_id'] ?? 0);
        $baris = $permohonan_id > 0 ? ktp_ambil_baris($koneksi, $permohonan_id) : null;
        if ($baris === null || !$boleh_akses($baris)) {
            $_SESSION['error_message'] = 'Anda tidak memiliki akses ke permohonan ini.';
        } elseif (!in_array($baris['status'] ?? '', ['diajukan', 'diproses'], true) || ($baris['metode_pengambilan'] ?? '') === 'cod'
            || (empty($baris['hadir_dikonfirmasi_at']) && ($baris['role_pemohon'] ?? '') !== 'kiosk')) {
            $_SESSION['error_message'] = 'Nomor antrian hanya untuk pemohon yang sudah hadir dan permohonannya belum selesai.';
        } else {
            try {
                if (kiosk_tiket_permohonan($koneksi, 'ktp', $permohonan_id, (int)($_SESSION['id_user'] ?? 0)) !== null) {
                    $_SESSION['success_message'] = 'Nomor antrian loket EKTP sedang dibuat.';
                } else {
                    $_SESSION['error_message'] = 'Permohonan ini sudah punya nomor antrian atau nomornya masih dibuat.';
                }
            } catch (Throwable $e) {
                error_log('Buat ulang nomor antrian: ' . $e->getMessage());
                $_SESSION['error_message'] = 'Nomor antrian belum dapat dibuat. Silakan coba lagi.';
            }
        }
        header('Location: proses_cetak_ktp.php' . ($permohonan_id > 0 ? '?detail_id=' . $permohonan_id : ''));
        exit;
    }

    // Syarat lanjut cetak: front office mengonfirmasi pemohon Ambil di Kantor atau kurir COD sudah hadir, atau menolak
    // screenshot pesanan kurir yang tidak sah (pemohon diminta mengunggah ulang, konfirmasi kurir hadir ikut batal).
    if (in_array($_POST['action'], ['konfirmasi_hadir', 'tolak_kurir'], true)) {
        $permohonan_id = (int)($_POST['permohonan_id'] ?? 0);
        $operator_id = (int)($_SESSION['id_user'] ?? 0);
        $hadir = $_POST['action'] === 'konfirmasi_hadir';
        try {
            if (!siprima_cetak_ktp_syarat_aktif($koneksi)) throw new DomainException('Fitur syarat cetak belum aktif (migrasi database belum dijalankan).');
            $baris = $permohonan_id > 0 ? ktp_ambil_baris($koneksi, $permohonan_id) : null;
            if ($baris === null || !$boleh_akses($baris)) throw new DomainException('Anda tidak memiliki akses ke permohonan ini.');
            $cod = ($baris['metode_pengambilan'] ?? '') === 'cod';
            if ($hadir && $cod && empty($baris['bukti_ktp_lama']) && siprima_cetak_ktp_wajib_bukti_ktp_lama($baris)) {
                throw new DomainException('COD menunggu foto KTP-el lama yang sudah digunting dari pemohon.');
            }
            $stmt = $koneksi->prepare($hadir
                ? "UPDATE tb_cetak_ktp SET hadir_dikonfirmasi_at = NOW(), hadir_dikonfirmasi_oleh = ?, updated_at = updated_at
                    WHERE id = ? AND status IN ('diajukan', 'diproses') AND hadir_dikonfirmasi_at IS NULL
                    AND (metode_pengambilan = 'ambil_kantor' OR (metode_pengambilan = 'cod' AND kurir_dikonfirmasi_at IS NOT NULL))"
                : "UPDATE tb_cetak_ktp SET kurir = NULL, bukti_kurir = NULL, bukti_ktp_lama = NULL, kurir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_at = NULL, hadir_dikonfirmasi_oleh = NULL, updated_at = updated_at
                    WHERE id = ? AND status IN ('diajukan', 'diproses') AND metode_pengambilan = 'cod' AND kurir_dikonfirmasi_at IS NOT NULL");
            if ($hadir) $stmt->bind_param('ii', $operator_id, $permohonan_id);
            else $stmt->bind_param('i', $permohonan_id);
            $stmt->execute();
            $diubah = $stmt->affected_rows;
            $stmt->close();
            if ($diubah !== 1) {
                throw new DomainException($hadir
                    ? 'Konfirmasi hadir hanya untuk permohonan yang belum selesai dan belum dikonfirmasi. COD menunggu screenshot pesanan kurir dari pemohon.'
                    : 'Tidak ada konfirmasi kurir yang dapat ditolak.');
            }
            if (!$hadir) {
                foreach (['bukti_kurir', 'bukti_ktp_lama'] as $kolom_bukti) {
                    if (!empty($baris[$kolom_bukti]) && is_file(__DIR__ . '/' . $baris[$kolom_bukti])) @unlink(__DIR__ . '/' . $baris[$kolom_bukti]);
                }
            }
            logPermohonanStatusHistory($koneksi, KTP_TABEL, $permohonan_id, (string)$baris['status'],
                $hadir ? ($cod ? 'Kurir' : 'Pemohon') . ' hadir di kantor, dikonfirmasi petugas front office' : 'Bukti kurir ditolak petugas',
                $operator_id, (string)($_SESSION['role'] ?? ''), $hadir ? 'hadir_konfirmasi' : 'kurir_tolak', ['actor_name' => (string)($_SESSION['nama'] ?? '')]);
            $_SESSION['success_message'] = $hadir ? 'Kehadiran ' . ($cod ? 'kurir' : 'pemohon') . ' dikonfirmasi. KTP-el dapat dicetak.' : 'Konfirmasi kurir ditolak. Pemohon diminta mengunggah ulang buktinya.';
            // Pemohon yang sudah hadir antri ke loket EKTP: nomor QSystem dibuat otomatis (permohonan kiosk yang sudah
            // bernomor dilewati). Kurir COD dilayani langsung front office, tanpa nomor. Gagal membuat nomor tidak
            // membatalkan konfirmasi hadir.
            $nomor_dibuat = false;
            if ($hadir && !$cod) {
                try {
                    $nomor_dibuat = kiosk_tiket_permohonan($koneksi, 'ktp', $permohonan_id, $operator_id) !== null;
                } catch (Throwable $e) {
                    error_log('Nomor antrian konfirmasi hadir gagal: ' . $e->getMessage());
                }
                if ($nomor_dibuat) $_SESSION['success_message'] .= ' Nomor antrian loket EKTP sedang dibuat.';
            }
            try {
                buatNotifikasi($koneksi, (int)$baris['id_user'],
                    $hadir ? ($cod ? 'Kehadiran Kurir Dikonfirmasi' : 'Kehadiran di Kantor Dikonfirmasi') : 'Konfirmasi Kurir Ditolak',
                    $hadir ? ($cod ? 'Petugas sudah mengonfirmasi kurir Anda hadir di kantor.' : 'Petugas sudah mengonfirmasi kehadiran Anda di kantor.') . ' KTP-el segera dicetak.'
                        . ($nomor_dibuat ? ' Nomor antrian loket EKTP Anda tampil di menu Status Permohonan.' : '')
                        : 'Bukti kurir tidak dapat diterima. Pesan kurir resmi (Gojek/Grab/Maxim/InDrive) lalu unggah ulang screenshot pesanan beserta foto KTP-el lama yang sudah digunting bila diminta.',
                    $hadir ? 'success' : 'warning',
                    notifikasiTargetDetailPemohon($koneksi, (int)$baris['id_user'], $permohonan_id, 'ktp', KTP_TABEL), KTP_TABEL, $permohonan_id);
            } catch (Throwable $e) {
                error_log('Notifikasi syarat cetak KTP-el gagal: ' . $e->getMessage());
            }
        } catch (Throwable $e) {
            if (!$e instanceof DomainException) error_log('Syarat cetak KTP-el: ' . $e->getMessage());
            $_SESSION['error_message'] = $e instanceof DomainException ? $e->getMessage() : 'Perubahan gagal disimpan. Silakan coba lagi.';
        }
        header('Location: proses_cetak_ktp.php' . ($permohonan_id > 0 ? '?detail_id=' . $permohonan_id : ''));
        exit;
    }

    if ($_POST['action'] === 'update_status') {
        // Permohonan tetap Diajukan sampai syarat cara pengambilan terpenuhi: Diproses dan Selesai ditahan (dicek pada
        // baris terkunci). Ditolak tetap boleh, langsung dari Diajukan (serviceTrackingTransitionAllowed).
        serviceTrackingUpdate($koneksi, [KTP_TABEL], static function (array $row) use ($allowed_kecamatan_names): bool {
            if (!in_array(trim((string)($row['nama_kecamatan'] ?? '')), $allowed_kecamatan_names, true)) return false;
            if (in_array($_POST['status'] ?? '', ['diproses', 'selesai'], true) && ($_POST['status'] ?? '') !== ($row['status'] ?? '')
                && ($kurang = siprima_cetak_ktp_syarat_cetak_kurang($row)) !== null) {
                throw new DomainException($kurang);
            }
            // Koreksi Selesai -> Ditolak hanya sebelum KTP-el masuk tahap pengambilan.
            if (($_POST['status'] ?? '') === 'ditolak' && ($row['status'] ?? '') === 'selesai' && (string)($row['tahap_pengambilan'] ?? '') !== '') {
                throw new DomainException('KTP-el sudah masuk tahap pengambilan, status tidak dapat dikoreksi menjadi Ditolak.');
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
            if (!siprima_cetak_ktp_pengambilan_aktif($koneksi)) throw new DomainException('Fitur pengambilan KTP-el belum aktif (migrasi database belum dijalankan).');
            if (!ensurePermohonanStatusHistoryTable($koneksi) || !$koneksi->begin_transaction()) throw new RuntimeException('Gagal memulai transaksi.');
            $transaksi = true;
            $stmt = $koneksi->prepare("SELECT * FROM tb_cetak_ktp WHERE id = ? FOR UPDATE");
            $stmt->bind_param('i', $permohonan_id);
            $stmt->execute();
            $baris = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$baris || !$boleh_akses($baris)) throw new DomainException('Anda tidak memiliki akses ke permohonan ini.');
            if (($baris['status'] ?? '') !== 'selesai') throw new DomainException('Pengambilan hanya dapat ditandai setelah permohonan selesai.');
            $tahap_lama = ($baris['tahap_pengambilan'] ?? '') === '' ? null : (string)$baris['tahap_pengambilan'];
            $tahap_baru = siprima_cetak_ktp_tahap_berikutnya($baris['metode_pengambilan'] ?? null, $tahap_lama);
            $versi_diminta = is_string($_POST['versi_pengambilan'] ?? null) ? $_POST['versi_pengambilan'] : '';
            if ($tahap_baru === null || $tahap_baru !== $tahap_diminta || !hash_equals(siprima_cetak_ktp_versi_pengambilan($baris), $versi_diminta)) {
                throw new DomainException('Tahap pengambilan sudah berubah atau pemohon mengganti pilihan/alamat. Periksa detail terbaru lalu ulangi.');
            }
            // Bukti tahap terakhir: nama pengambil/penerima (juga tampil ke pemohon), ditambah foto untuk COD (hanya operator). Tidak masuk riwayat.
            $wajib_nama = siprima_cetak_ktp_tahap_wajib_nama($tahap_baru);
            $nama_pengambil = '';
            if ($wajib_nama) {
                if (!siprima_cetak_ktp_bukti_pengambilan_aktif($koneksi)) throw new DomainException('Fitur bukti pengambilan belum aktif (migrasi database belum dijalankan).');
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
                $folder_rel = 'uploads/ktp_el/' . $folder . '/';
                if (!is_dir(__DIR__ . '/' . $folder_rel) && !mkdir(__DIR__ . '/' . $folder_rel, 0755, true)) throw new RuntimeException('Gagal membuat folder permohonan.');
                $file_baru = $folder_rel . 'bukti_pengambilan_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $foto_ext;
                if (!move_uploaded_file($foto['tmp_name'], __DIR__ . '/' . $file_baru)) throw new RuntimeException('Gagal menyimpan foto bukti terima.');
                $file_bukti = $file_baru;
            }
            // updated_at dipertahankan: tanggal aktivitas permohonan (riwayat operator, laporan) tidak ikut bergeser.
            $stmt = $koneksi->prepare("UPDATE tb_cetak_ktp SET tahap_pengambilan = ?, pengambilan_updated_at = NOW(), updated_at = updated_at WHERE id = ? AND status = 'selesai' AND tahap_pengambilan <=> ?");
            $stmt->bind_param('sis', $tahap_baru, $permohonan_id, $tahap_lama);
            $stmt->execute();
            $diubah = $stmt->affected_rows;
            $stmt->close();
            if ($diubah !== 1) throw new RuntimeException('Tahap pengambilan tidak tersimpan.');
            if ($wajib_nama) {
                $bukti_simpan = $file_bukti === '' ? null : $file_bukti;
                $stmt = $koneksi->prepare("UPDATE tb_cetak_ktp SET nama_pengambil = ?, bukti_pengambilan = ?, updated_at = updated_at WHERE id = ?");
                $stmt->bind_param('ssi', $nama_pengambil, $bukti_simpan, $permohonan_id);
                if (!$stmt->execute()) throw new RuntimeException('Bukti pengambilan tidak tersimpan.');
                $stmt->close();
            }
            if (!logPermohonanStatusHistory($koneksi, KTP_TABEL, $permohonan_id, 'selesai', 'Pengambilan KTP-el: ' . siprima_cetak_ktp_tahap_label($tahap_baru),
                (int)($_SESSION['id_user'] ?? 0), (string)($_SESSION['role'] ?? ''), 'pengambilan_update',
                ['tahap_from' => $tahap_lama, 'tahap' => $tahap_baru, 'actor_name' => (string)($_SESSION['nama'] ?? '')])) {
                throw new RuntimeException('Gagal mencatat riwayat pengambilan.');
            }
            if (!$koneksi->commit()) throw new RuntimeException('Gagal menyimpan transaksi.');
            $transaksi = false;
            $file_bukti = '';
            $_SESSION['success_message'] = 'Pengambilan KTP-el ditandai: ' . siprima_cetak_ktp_tahap_label($tahap_baru) . '.';
            try {
                $pesan_tahap = [
                    'sudah_diambil' => ['KTP-el sudah diambil', 'KTP-el sudah diambil di kantor.'],
                    'diterima' => ['KTP-el sudah diserahkan kepada kurir', 'KTP-el sudah diserahkan kepada kurir di kantor untuk diantar ke alamat pengiriman. Ongkos kirim dibayar langsung kepada kurir.'],
                ][$tahap_baru];
                buatNotifikasi($koneksi, (int)$baris['id_user'], 'Update Cetak KTP-el: ' . $pesan_tahap[0],
                    'Pemilik: ' . ($baris['nama_pemilik'] ?? '-') . '. ' . $pesan_tahap[1], 'success',
                    notifikasiTargetDetailPemohon($koneksi, (int)$baris['id_user'], $permohonan_id, 'ktp', KTP_TABEL), KTP_TABEL, $permohonan_id);
            } catch (Throwable $e) {
                error_log('Notifikasi pengambilan KTP-el gagal: ' . $e->getMessage());
            }
        } catch (Throwable $e) {
            if ($transaksi) $koneksi->rollback();
            if ($file_bukti !== '') @unlink(__DIR__ . '/' . $file_bukti);
            if (!$e instanceof DomainException) error_log('Pengambilan KTP-el: ' . $e->getMessage());
            $_SESSION['error_message'] = $e instanceof DomainException ? $e->getMessage() : 'Tahap pengambilan gagal disimpan. Silakan coba lagi.';
        }
        header('Location: proses_cetak_ktp.php' . ($permohonan_id > 0 ? '?detail_id=' . $permohonan_id : ''));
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
$daftar_pemilik = [];
$grup_dokumen = [];
$detail_komentar_permohonan = [];
$detail_alasan_history = [];
$tidak_ditemukan = false;
if (isset($_GET['detail_id'])) {
    $detail_data = ktp_ambil_baris($koneksi, (int)$_GET['detail_id']);
    if ($detail_data !== null && !$boleh_akses($detail_data)) $detail_data = null;
    if ($detail_data === null) {
        $tidak_ditemukan = true;
    } else {
        $detail_id = (int)$detail_data['id'];
        $detail_alasan_history = getPermohonanRejectionHistory($koneksi, KTP_TABEL, $detail_id, 15);
        $detail_komentar_permohonan = komentar_permohonan_list($koneksi, KTP_TABEL, $detail_id);
        $daftar_pemilik = siprima_cetak_ktp_daftar_dari_baris($detail_data);
        $dokumen = json_decode((string)($detail_data['dokumen'] ?? ''), true);
        $grup_dokumen = siprima_cetak_ktp_dokumen_per_pemilik(is_array($dokumen) ? $dokumen : []);
        // Nomor antrian loket EKTP: dari kiosk atau dibuat saat Konfirmasi Hadir.
        $kiosk_nomor = kiosk_nomor_permohonan($koneksi, 'ktp', [$detail_id])[$detail_id] ?? null;
        $kiosk_nomor_lama = kiosk_nomor_sebelumnya($koneksi, 'ktp', [$detail_id])[$detail_id] ?? null;
        // Pengajuan kiosk kantor tidak punya unggahan: operator memeriksa berkas asli di loket.
        if (($detail_data['role_pemohon'] ?? '') === 'kiosk') {
            $kiosk_berkas = siprima_cetak_ktp_berkas_fisik((string)($detail_data['jenis_permohonan'] ?? ''), !empty($detail_data['satu_kk']), $daftar_pemilik);
        }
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
        FROM tb_cetak_ktp t WHERE " . implode(' AND ', $where));
    if ($stmtStat) {
        $stmtStat->bind_param($types, ...$params);
        $stmtStat->execute();
        $stats = array_map('intval', $stmtStat->get_result()->fetch_assoc() ?: $stats);
        $stmtStat->close();
    }

    if ($filter_status !== '') { $where[] = 't.status = ?'; $params[] = $filter_status; $types .= 's'; }
    if ($search_nama !== '') {
        $where[] = '(t.nama_pemilik LIKE ? OR t.daftar_pemilik LIKE ? OR t.nama_pemohon LIKE ?)';
        $like = '%' . $search_nama . '%';
        array_push($params, $like, $like, $like);
        $types .= 'sss';
    }
    $sqlWhere = implode(' AND ', $where);

    $stmtCount = $koneksi->prepare("SELECT COUNT(*) AS n FROM tb_cetak_ktp t WHERE $sqlWhere");
    if ($stmtCount) {
        $stmtCount->bind_param($types, ...$params);
        $stmtCount->execute();
        $total_submissions = (int)($stmtCount->get_result()->fetch_assoc()['n'] ?? 0);
        $stmtCount->close();
    }
    $total_pages = (int)ceil($total_submissions / $per_page);
    if ($total_pages > 0 && $current_page > $total_pages) $current_page = $total_pages;
    $offset = ($current_page - 1) * $per_page;

    // Tanpa migrasi pengambilan, kolomnya diganti NULL agar daftar tetap tampil (hanya badge pengambilan yang hilang).
    $kolomAmbil = siprima_cetak_ktp_pengambilan_aktif($koneksi) ? 't.metode_pengambilan, t.tahap_pengambilan' : 'NULL AS metode_pengambilan, NULL AS tahap_pengambilan';
    $syaratAktif = siprima_cetak_ktp_syarat_aktif($koneksi);
    $kolomAmbil .= $syaratAktif ? ', t.kurir, t.bukti_kurir, t.bukti_ktp_lama, t.kurir_dikonfirmasi_at, t.hadir_dikonfirmasi_at' : '';
    // Antrean kerja: yang masih perlu ditangani operator dulu (Diajukan, Diproses, Selesai yang pengambilannya belum tuntas); yang siap dicetak lebih dulu;
    // lalu paling lama pertama (No 1 = yang pertama mengajukan). Di bawah: Ditolak, Selesai tanpa pilihan pengambilan, dan Selesai yang pengambilannya tuntas.
    $urutBawah = siprima_cetak_ktp_pengambilan_aktif($koneksi)
        ? "(t.status = 'ditolak' OR (t.status = 'selesai' AND (COALESCE(t.metode_pengambilan, '') = ''
            OR (t.metode_pengambilan = 'ambil_kantor' AND COALESCE(t.tahap_pengambilan, '') = 'sudah_diambil')
            OR (t.metode_pengambilan = 'cod' AND COALESCE(t.tahap_pengambilan, '') = 'diterima'))))"
        : "(t.status IN ('selesai', 'ditolak'))";
    // Siap dicetak (pemohon atau kurir sudah dikonfirmasi hadir) didahulukan karena sedang menunggu di kantor.
    $urutSiap = $syaratAktif
        ? "NOT (t.status IN ('diajukan', 'diproses') AND t.metode_pengambilan IN ('ambil_kantor', 'cod') AND t.hadir_dikonfirmasi_at IS NOT NULL), "
        : '';
    // Nomor antrian loket EKTP hari antrian berjalan (permohonan aktif saja): yang bernomor diurut E1, E2, ... E10
    // (panjang lalu teks = urutan angka), lalu yang belum bernomor menurut tanggal pengajuan.
    $stmtList = $koneksi->prepare("SELECT t.id, t.status, t.nama_kecamatan, t.nama_desa, t.nama_pemohon, t.nama_pemilik, t.nik_pemilik,
            t.daftar_pemilik, t.jenis_permohonan, t.satu_kk, $kolomAmbil, COALESCE(t.resubmitted_at, t.created_at) AS created_at, t.updated_at,
            (SELECT u.role FROM tb_users u WHERE u.id = t.id_user) AS role_pemohon,
            CASE WHEN t.status IN ('diajukan', 'diproses') THEN (SELECT q.nomor_tiket FROM tb_qsystem_tugas q
                WHERE q.layanan = 'ktp' AND q.id_permohonan = t.id AND q.status = 'berhasil' AND UNIX_TIMESTAMP(q.created_at) >= ?
                ORDER BY q.id DESC LIMIT 1) END AS nomor_antrian
        FROM tb_cetak_ktp t WHERE $sqlWhere ORDER BY $urutBawah, $urutSiap nomor_antrian IS NULL, LENGTH(nomor_antrian), nomor_antrian,
            COALESCE(t.resubmitted_at, t.created_at) ASC, t.id ASC LIMIT ? OFFSET ?");
    if ($stmtList) {
        $paramsList = array_merge([kiosk_awal_hari_antrian()], $params, [$per_page, $offset]);
        $stmtList->bind_param('i' . $types . 'ii', ...$paramsList);
        $stmtList->execute();
        $submissions = $stmtList->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtList->close();
        $kiosk_nomor_daftar = kiosk_nomor_permohonan($koneksi, 'ktp', array_column($submissions, 'id'));
        $kiosk_nomor_lama_daftar = kiosk_nomor_sebelumnya($koneksi, 'ktp', array_column($submissions, 'id'));
    } else {
        // Biasanya karena migrasi 20261023_cetak_ktp_pengambilan.sql belum dijalankan.
        error_log('Daftar Cetak KTP-el gagal disiapkan: ' . $koneksi->error);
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
            <?= esc(siprima_cetak_ktp_dokumen_label((string)($file['type'] ?? 'lainnya'))) ?><?= isset($file['size']) ? ' (' . esc(formatFileSize((int)$file['size'])) . ')' : '' ?>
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
    <title><?= $detail_data ? 'Detail Cetak KTP-el' : 'Cetak KTP-el' ?> - Operator</title>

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
        .status-form > label { font-weight: 600; color: #374151; font-size: 14px; }
        @media (min-width: 769px) {
            /* Desktop: label Status & Catatan sebaris, lalu pilihan status sejajar kotak catatan. */
            .status-form > label[for="status_ktp"] { grid-column: 1; grid-row: 1; }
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
        /* Warna baris menurut pengambilan KTP-el (dimuat setelah proses_pengajuan.css, menimpa tr:hover abu-abu). */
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
    <?php $operatorHalamanAktif = 'ktp'; include __DIR__ . '/operator_sidebar.php'; ?>

    <div class="menu-toggle">☰</div>

    <main class="main">
        <header class="header">
            <div class="left-header">
                <div class="title"><?= $detail_data ? 'Detail Cetak KTP-el' : 'Cetak KTP-el' ?> - Operator</div>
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

            <?php if ($tidak_ditemukan): ?>
                <a href="proses_cetak_ktp.php" class="btn-back"><i>←</i> Kembali ke Daftar Cetak KTP-el</a>
                <div class="empty-state">
                    <i>🔒</i>
                    <h4>Permohonan tidak ditemukan</h4>
                    <p>Permohonan tidak ada atau bukan dari wilayah tugas Anda.</p>
                </div>

            <?php elseif ($detail_data): ?>
                <a href="proses_cetak_ktp.php?page=<?= (int)$current_page ?>&status=<?= urlencode($_GET['status'] ?? '') ?>&kecamatan=<?= urlencode($_GET['kecamatan'] ?? '') ?>&search_nama=<?= urlencode($_GET['search_nama'] ?? '') ?>" class="btn-back">
                    <i>←</i> Kembali ke Daftar Cetak KTP-el
                </a>

                <div class="detail-section">
                    <div class="detail-header">
                        <h1 class="detail-title">
                            Detail Pengajuan Cetak KTP-el
                            <span class="jenis-badge jenis-ktp">Cetak KTP-el</span>
                        </h1>
                        <div data-service-current-status class="detail-status status-<?= esc(strtolower($detail_data['status'] ?? '')) ?>">
                            <?= esc(mb_strtoupper(siprima_cetak_ktp_status_label($detail_data['status'] ?? ''), 'UTF-8')) ?>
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
                            // Nomor hanya berlaku untuk hari antrian berjalan; pemohon yang sudah hadir (atau dari kiosk) boleh dibuatkan nomor hari ini.
                            $boleh_nomor = in_array($detail_data['status'] ?? '', ['diajukan', 'diproses'], true) && ($detail_data['metode_pengambilan'] ?? '') !== 'cod'
                                && (!empty($detail_data['hadir_dikonfirmasi_at']) || ($detail_data['role_pemohon'] ?? '') === 'kiosk');
                            ?>
                            <?php if ($kiosk_nomor !== null || $boleh_nomor): ?>
                            <div class="detail-row"><div class="detail-label">Nomor Antrian</div><div class="detail-value">
                                <?php if (($kiosk_nomor['status'] ?? '') === 'berhasil'): ?>
                                <strong><?= esc($kiosk_nomor['nomor']) ?></strong> <small>(loket EKTP, hari ini)</small>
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
                                    <button type="submit" class="update-btn">Buat Nomor Antrian Hari Ini</button>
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
                            <h3><i class="fa-solid fa-file-lines" aria-hidden="true"></i> Informasi Cetak KTP-el</h3>
                            <div class="detail-row">
                                <div class="detail-label">Jenis Permohonan</div>
                                <div class="detail-value"><?= esc(siprima_cetak_ktp_jenis_label($detail_data['jenis_permohonan'] ?? null, !empty($detail_data['satu_kk']))) ?></div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Jumlah KTP-el</div>
                                <div class="detail-value"><?= count($daftar_pemilik) ?> orang</div>
                            </div>
                            <?php if (siprima_cetak_ktp_wajib_datang_kantor($detail_data)): ?>
                            <div class="detail-row">
                                <div class="detail-label">Ganti Foto</div>
                                <div class="detail-value"><span class="ganti-foto-badge">Ganti foto &ndash; datang ke kantor</span> KTP-el diambil di kantor.</div>
                            </div>
                            <?php endif; ?>
                            <?php foreach (siprima_cetak_ktp_daftar_dari_baris($detail_data) as $no_pemilik => $pemilik_detail): ?>
                            <div class="detail-row">
                                <div class="detail-label">Pemilik <?= $no_pemilik + 1 ?></div>
                                <div class="detail-value">
                                    <?= esc(($pemilik_detail['nama'] ?? '') !== '' ? $pemilik_detail['nama'] : '-') ?> <small>(NIK: <?= esc(($pemilik_detail['nik'] ?? '') !== '' ? $pemilik_detail['nik'] : '-') ?>)</small>
                                    <?php if (($pemilik_detail['alasan'] ?? '') !== ''): ?>
                                    <div class="pemilik-info"><strong>Alasan cetak:</strong> <?= esc(siprima_cetak_ktp_alasan_label($pemilik_detail['alasan'])) ?></div>
                                    <div class="pemilik-info"><strong>Ganti foto:</strong> <?= !empty($pemilik_detail['ganti_foto']) ? '<span class="ganti-foto-badge">Ya &ndash; wajib datang ke kantor</span>' : 'Tidak' ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <?php
                        $syarat_metode = (string)($detail_data['metode_pengambilan'] ?? '');
                        $syarat_tampil = $syarat_metode !== '' && in_array($detail_data['status'] ?? '', ['diajukan', 'diproses'], true) && siprima_cetak_ktp_syarat_aktif($koneksi);
                        ?>
                        <?php if ($syarat_tampil): ?>
                        <?php $syarat_kurang = siprima_cetak_ktp_syarat_cetak_kurang($detail_data); ?>
                        <div class="detail-card">
                            <h3><i class="fa-solid fa-list-check" aria-hidden="true"></i> Syarat Cetak KTP-el</h3>
                            <div class="detail-row"><div class="detail-label">Cara Pengambilan</div><div class="detail-value"><?= esc(siprima_cetak_ktp_metode_label($syarat_metode)) ?></div></div>
                            <div class="detail-row"><div class="detail-label">Syarat</div><div class="detail-value"><span class="status-badge <?= $syarat_kurang === null ? 'status-selesai' : 'status-diajukan' ?>"><?= esc(siprima_cetak_ktp_syarat_teks($detail_data)) ?></span></div></div>
                            <?php if ($syarat_metode === 'ambil_kantor'): ?>
                                <?php if (!empty($detail_data['hadir_dikonfirmasi_at'])): ?>
                                <div class="detail-row"><div class="detail-label">Dikonfirmasi</div><div class="detail-value"><?= esc(formatDate($detail_data['hadir_dikonfirmasi_at'])) ?></div></div>
                                <?php else: ?>
                                <form method="POST" style="margin-top:10px" onsubmit="return confirm('Pemohon sudah hadir di kantor dan identitasnya sesuai?');">
                                    <?= csrf_input(); ?>
                                    <input type="hidden" name="action" value="konfirmasi_hadir">
                                    <input type="hidden" name="permohonan_id" value="<?= (int)$detail_data['id'] ?>">
                                    <button type="submit" class="update-btn">Konfirmasi Hadir</button>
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
                                <?php if (!empty($detail_data['bukti_ktp_lama'])): ?>
                                <div class="dokumen-grid" style="margin-top:8px"><?php $dokumen_kartu(['path' => $detail_data['bukti_ktp_lama'], 'uploaded_name' => basename((string)$detail_data['bukti_ktp_lama']), 'original_name' => 'KTP-el lama digunting', 'type' => 'bukti_ktp_lama']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($detail_data['hadir_dikonfirmasi_at'])): ?>
                                <div class="detail-row"><div class="detail-label">Kurir Hadir</div><div class="detail-value"><?= esc(formatDate($detail_data['hadir_dikonfirmasi_at'])) ?></div></div>
                                <?php elseif (!empty($detail_data['bukti_ktp_lama']) || !siprima_cetak_ktp_wajib_bukti_ktp_lama($detail_data)): ?>
                                <form method="POST" style="margin-top:10px" onsubmit="return confirm('Kurir sudah hadir di kantor dan sesuai pesanan pada screenshot?');">
                                    <?= csrf_input(); ?>
                                    <input type="hidden" name="action" value="konfirmasi_hadir">
                                    <input type="hidden" name="permohonan_id" value="<?= (int)$detail_data['id'] ?>">
                                    <button type="submit" class="update-btn">Konfirmasi Hadir</button>
                                </form>
                                <?php endif; ?>
                                <form method="POST" style="margin-top:10px" onsubmit="return confirm('Tolak bukti kurir? Screenshot pesanan dan foto KTP-el lama dihapus, pemohon diminta mengunggah ulang.');">
                                    <?= csrf_input(); ?>
                                    <input type="hidden" name="action" value="tolak_kurir">
                                    <input type="hidden" name="permohonan_id" value="<?= (int)$detail_data['id'] ?>">
                                    <button type="submit" class="update-btn" style="background:#b91c1c">Tolak Bukti Kurir</button>
                                </form>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($syarat_kurang !== null): ?>
                            <p style="color:#92400e; font-size:13px; margin-top:8px;">Jangan cetak KTP-el dulu. Status tetap Diajukan; Diproses dan Selesai baru dapat dipilih setelah syarat ini terpenuhi (berkas yang salah tetap bisa Ditolak).</p>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if (($detail_data['status'] ?? '') === 'selesai'): ?>
                        <?php
                        $ambil_metode = $detail_data['metode_pengambilan'] ?? null;
                        $ambil_berikut = siprima_cetak_ktp_tahap_berikutnya($ambil_metode, $detail_data['tahap_pengambilan'] ?? null);
                        ?>
                        <div class="detail-card">
                            <h3><i class="fa-solid fa-hand-holding" aria-hidden="true"></i> Pengambilan KTP-el</h3>
                            <div class="detail-row">
                                <div class="detail-label">Cara Pengambilan</div>
                                <div class="detail-value"><?= esc((string)$ambil_metode === '' ? 'Pemohon belum memilih' : siprima_cetak_ktp_metode_label($ambil_metode)) ?></div>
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
                            <?php if ($ambil_berikut !== null): ?>
                            <?php $ambil_wajib_foto = siprima_cetak_ktp_tahap_wajib_foto($ambil_berikut); ?>
                            <form method="POST" style="margin-top:10px"<?= $ambil_wajib_foto ? ' enctype="multipart/form-data"' : '' ?> onsubmit="return confirm('Tandai pengambilan KTP-el? Setelah ditandai, pemohon tidak dapat mengganti pilihan.');">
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
                            <?php elseif ((string)$ambil_metode === ''): ?>
                            <p style="color:#6b7280; font-size:13px; margin-top:8px;">Menunggu pemohon memilih Ambil di Kantor atau COD.</p>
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

                    <?php if (isset($kiosk_berkas)): ?>
                    <div class="dokumen-section">
                        <h3><i class="fa-solid fa-folder-open" aria-hidden="true"></i> Periksa Berkas Fisik di Loket</h3>
                        <p>Diajukan lewat kiosk kantor tanpa unggahan. Kehadiran pemohon kiosk dikonfirmasi otomatis saat nomor antrian terbit.
                            Cocokkan berkas asli sesuai jenis
                            <strong><?= esc(siprima_cetak_ktp_jenis_label($detail_data['jenis_permohonan'] ?? null, !empty($detail_data['satu_kk']))) ?></strong>
                            sebelum memproses.</p>
                        <?php if ($kiosk_berkas['bersama']): ?>
                        <p><strong>Sekali untuk semua:</strong> <?= esc(implode(', ', $kiosk_berkas['bersama'])) ?></p>
                        <?php endif; ?>
                        <ul>
                            <?php foreach ($daftar_pemilik as $i => $pemilik): ?>
                            <li>Pemilik <?= $i + 1 ?> &ndash; <?= esc($pemilik['nama']) ?> (NIK: <?= esc($pemilik['nik']) ?>):
                                <?= esc(implode(', ', $kiosk_berkas['per_pemilik'][$i] ?? [])) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <!-- Dokumen: bersama (F-1.07 / foto KK) lalu per pemilik -->
                    <?php if (!empty($grup_dokumen['bersama'])): ?>
                    <div class="dokumen-section">
                        <h3><i class="fa-solid fa-paperclip" aria-hidden="true"></i> Dokumen Bersama</h3>
                        <div class="dokumen-grid">
                            <?php foreach ($grup_dokumen['bersama'] as $file) $dokumen_kartu($file); ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php foreach ($daftar_pemilik as $i => $pemilik): ?>
                    <div class="dokumen-section">
                        <h3><i class="fa-solid fa-paperclip" aria-hidden="true"></i> Pemilik <?= $i + 1 ?>: <?= esc($pemilik['nama']) ?> <small style="font-weight:400">(NIK: <?= esc($pemilik['nik']) ?>)</small></h3>
                        <?php if (empty($grup_dokumen[$i])): ?>
                            <p style="color:#666; font-style:italic;">Tidak ada dokumen untuk pemilik ini.</p>
                        <?php else: ?>
                        <div class="dokumen-grid">
                            <?php foreach ($grup_dokumen[$i] as $file) $dokumen_kartu($file); ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>

                    <!-- Ubah status -->
                    <div class="status-form-container">
                        <?php
                        $serviceTrackingTable = KTP_TABEL;
                        // Syarat cetak belum terpenuhi: dari Diajukan hanya boleh tetap Diajukan atau Ditolak.
                        $trackingTransitions = serviceTrackingTransitions(KTP_TABEL);
                        if (siprima_cetak_ktp_syarat_cetak_kurang($detail_data) !== null) {
                            $trackingTransitions['diajukan'] = array_values(array_diff($trackingTransitions['diajukan'], ['diproses']));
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
                        <p class="status-ktp-info">Pilih <strong><?= esc(CETAK_KTP_LABEL_SELESAI) ?></strong> bila seluruh KTP-el dalam pengajuan ini sudah dicetak: pemohon akan diberi tahu bahwa KTP-el sudah bisa diambil. Pengajuan dengan cara pengambilan tetap Diajukan sampai syarat cetak terpenuhi (pemohon atau kurir resmi dikonfirmasi hadir di kantor); Ditolak boleh langsung dari Diajukan. Tulis lokasi/jadwal pengambilan di catatan bila perlu.</p>
                        <form method="POST" class="status-form" data-konfirmasi-selesai="Semua KTP-el pada pengajuan ini sudah dicetak? Pemohon akan diberi tahu bahwa KTP-el sudah bisa diambil." data-muat-ulang-status="1">
                            <?= csrf_input(); ?>
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="expected_status" value="<?= esc($detail_data['status'] ?? '') ?>">
                            <input type="hidden" name="history_version" value="<?= (int)$trackingVersion ?>">
                            <input type="hidden" name="table" value="<?= esc(KTP_TABEL) ?>">
                            <input type="hidden" name="id" value="<?= (int)$detail_data['id'] ?>">
                            <label for="status_ktp">Status</label>
                            <select name="status" id="status_ktp" class="status-select" data-status="<?= esc($detail_data['status'] ?? '') ?>" onchange="toggleAlasan(this)">
                                <option value="diajukan" <?= ($detail_data['status'] ?? '') === 'diajukan' ? 'selected' : '' ?>>Diajukan</option>
                                <option value="diproses" <?= ($detail_data['status'] ?? '') === 'diproses' ? 'selected' : '' ?>>Diproses</option>
                                <option value="selesai" <?= ($detail_data['status'] ?? '') === 'selesai' ? 'selected' : '' ?>><?= esc(CETAK_KTP_LABEL_SELESAI) ?></option>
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
                    <div class="stat-card selesai"><h3>Selesai (Siap Diambil)</h3><div class="count"><?= $stats['selesai'] ?></div></div>
                    <div class="stat-card ditolak"><h3>Ditolak</h3><div class="count"><?= $stats['ditolak'] ?></div></div>
                </div>

                <div class="filter-section">
                    <h3>Filter Pengajuan</h3>
                    <form method="GET" class="filters">
                        <input type="hidden" name="page" value="1">
                        <div class="filter-group">
                            <label for="search_nama">Cari Nama / NIK</label>
                            <input type="text" name="search_nama" id="search_nama" value="<?= esc($search_nama) ?>" placeholder="Nama pemohon, nama atau NIK pemilik">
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
                                <option value="selesai" <?= $filter_status === 'selesai' ? 'selected' : '' ?>>Selesai – KTP-el siap diambil</option>
                                <option value="ditolak" <?= $filter_status === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                            </select>
                        </div>
                        <button type="submit" class="btn-filter">Terapkan Filter</button>
                        <a href="proses_cetak_ktp.php" class="btn-reset">Reset Filter</a>
                    </form>
                </div>

                <div class="table-section">
                    <h2>
                        Daftar Pengajuan Cetak KTP-el
                        <span class="table-count">Total: <?= $total_submissions ?> data | Halaman <?= $current_page ?> dari <?= max(1, $total_pages) ?></span>
                    </h2>

                    <?php if (empty($submissions)): ?>
                        <div class="empty-state">
                            <i>📭</i>
                            <h4>Tidak ada pengajuan ditemukan</h4>
                            <p>Tidak ada permohonan Cetak KTP-el dari wilayah tugas Anda dengan filter yang dipilih.</p>
                        </div>
                    <?php else: ?>
                        <div class="ambil-legenda" aria-label="Keterangan warna baris pengambilan KTP-el">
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
                                    <th>Pemilik KTP-el</th>
                                    <th>Jenis</th>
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
                                    $pemilik = siprima_cetak_ktp_daftar_dari_baris($row);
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
                                            <?php elseif ($nomor_lama = kiosk_nomor_hangus($kiosk_nomor_daftar ?? [], $kiosk_nomor_lama_daftar ?? [], $row)): // nomor hari sebelumnya, sudah direset ?><br><small style="color:#6b7280" title="Nomor sudah direset; buat nomor baru saat pemohon datang lagi">Antrian <s><?= esc($nomor_lama['nomor']) ?></s> (<?= esc(kiosk_label_hari_nomor($nomor_lama['waktu'])) ?>)</small><?php endif; ?></td>
                                        <td>
                                            <?= esc($pemilik[0]['nama'] !== '' ? $pemilik[0]['nama'] : '-') ?>
                                            <?php if (count($pemilik) > 1): ?><br><small>dan <?= count($pemilik) - 1 ?> orang lainnya</small><?php endif; ?>
                                            <?php if (siprima_cetak_ktp_wajib_datang_kantor($row)): ?><br><span class="ganti-foto-badge">Ganti foto &ndash; datang ke kantor</span><?php endif; ?>
                                        </td>
                                        <td><span class="jenis-badge jenis-ktp"><?= esc(siprima_cetak_ktp_jenis_label($row['jenis_permohonan'] ?? null, !empty($row['satu_kk']))) ?></span></td>
                                        <td><?= esc($row['nama_kecamatan'] ?? '-') ?></td>
                                        <td><?= esc($row['nama_desa'] ?? '-') ?></td>
                                        <td>
                                            <span class="status-badge <?= $badge_class ?>"><?= esc(ucfirst($row['status'])) ?></span>
                                            <?php if ($status === 'selesai'): ?>
                                            <small style="display:inline-block;margin-top:6px;padding:2px 8px;border-radius:999px;background:#ecfdf5;color:#065f46;font-weight:600">
                                                <?= esc(empty($row['metode_pengambilan']) ? 'Menunggu pilihan pengambilan'
                                                    : siprima_cetak_ktp_metode_label($row['metode_pengambilan']) . (!empty($row['tahap_pengambilan']) ? ': ' . siprima_cetak_ktp_tahap_label($row['tahap_pengambilan']) : '')) ?>
                                            </small>
                                            <?php elseif (in_array($status, ['diajukan', 'diproses'], true) && ($syarat_teks = siprima_cetak_ktp_syarat_teks($row)) !== ''): ?>
                                            <small style="display:inline-block;margin-top:6px;padding:2px 8px;border-radius:999px;font-weight:600;<?= siprima_cetak_ktp_syarat_cetak_kurang($row) === null ? 'background:#ecfdf5;color:#065f46' : 'background:#fef3c7;color:#92400e' ?>">
                                                <?= esc(siprima_cetak_ktp_metode_label($row['metode_pengambilan']) . ': ' . $syarat_teks) ?>
                                            </small>
                                            <?php endif; ?>
                                            <small style="display:block;margin-top:6px">Status diperbarui: <?= esc(serviceTrackingUpdatedLabel($koneksi, KTP_TABEL, (int)$row['id'])) ?></small>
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

