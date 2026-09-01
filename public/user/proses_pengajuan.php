<?php
require_once '../error_handler.php';
error_log("=== START PROSES PENGAJUAN ===");
error_log("Session ID: " . session_id());
error_log("Role: " . ($_SESSION['role'] ?? 'NOT SET'));
error_log("User ID: " . ($_SESSION['id_user'] ?? 'NOT SET'));
error_log("Kecamatan tugas IDs: " . print_r($_SESSION['kecamatan_tugas'] ?? [], true));
error_log("Kecamatan nama: " . print_r($_SESSION['kecamatan_nama'] ?? [], true));

include '../../app/middleware/operator_only.php';
include '../../app/config/koneksi.php';
require_once __DIR__ . '/status_history_helper.php';
require_once __DIR__ . '/../functions/dokumen_hasil.php';
require_once __DIR__ . '/../functions/komentar_permohonan.php';
require_once __DIR__ . '/../functions/document_token.php';
$notifikasi_candidates = [
    __DIR__ . '/../functions/notifikasi.php',
    dirname(__DIR__) . '/functions/notifikasi.php',
    dirname(__DIR__, 2) . '/functions/notifikasi.php'
];
$notifikasi_loaded = false;
foreach ($notifikasi_candidates as $notifikasi_file) {
    if (is_file($notifikasi_file)) {
        require_once $notifikasi_file;
        $notifikasi_loaded = true;
        break;
    }
}
if (!$notifikasi_loaded) {
    error_log('notifikasi.php tidak ditemukan. Pencarian: ' . implode(' | ', $notifikasi_candidates));
}
if (!function_exists('buatNotifikasi')) {
    function buatNotifikasi($koneksi, $id_user, $judul, $pesan, $tipe = 'info') {
        return false;
    }
}

$csrf_token_value = csrf_token();

$table_has_resubmitted_at = [];
$table_created_expr = [];
$resubmitted_tables = ['tb_kartukeluarga', 'tb_akta_kelahiran', 'tb_akta_kematian', 'tb_pindah_alamat', 'tb_pindah_online'];
foreach ($resubmitted_tables as $tbl) {
    $table_has_resubmitted_at[$tbl] = false;
    $col_check = $koneksi->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'resubmitted_at'");
    if ($col_check && $col_check->num_rows > 0) {
        $table_has_resubmitted_at[$tbl] = true;
    }
    $table_created_expr[$tbl] = $table_has_resubmitted_at[$tbl]
        ? "COALESCE(resubmitted_at, created_at)"
        : "created_at";
}

if (isset($_GET['csrf_refresh']) && $_GET['csrf_refresh'] === '1') {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'csrf_token' => csrf_token()
    ]);
    exit;
}

// Fungsi untuk mendapatkan nama folder dari data permohonan
function getFolderNameFromPermohonan($koneksi, $table, $id) {
    $query = "";
    
    switch ($table) {
        case 'tb_kartukeluarga':
            $query = "SELECT nama_kecamatan, nama_desa, id_user, nik_pemohon, nama_pemohon, 
                             nama_kepalaKeluarga, nama_folder 
                     FROM tb_kartukeluarga WHERE id = ?";
            break;
        case 'tb_akta_kelahiran':
            $query = "SELECT nama_kecamatan, nama_desa, id_user, nik_pemohon, nama_pemohon, 
                             nama_bayi, nama_folder 
                     FROM tb_akta_kelahiran WHERE id = ?";
            break;
        case 'tb_akta_kematian':
            $query = "SELECT nama_kecamatan, nama_desa, id_user, nik_pemohon, nama_pemohon, 
                             Nama_meninggal, nama_folder 
                     FROM tb_akta_kematian WHERE id = ?";
            break;
        case 'tb_pindah_alamat':
            $query = "SELECT nama_kecamatan, nama_desa, id_user, nik_pemohon, nama_pemohon, 
                             nama_kepalaKeluarga, nama_folder 
                     FROM tb_pindah_alamat WHERE id = ?";
            break;
        case 'tb_pindah_online':
            $query = "SELECT nama_kecamatan, nama_desa, id_user, nik_pemohon, nama_pemohon, 
                             nama_kepalaKeluarga, nama_folder 
                     FROM tb_pindah_online WHERE id = ?";
            break;
        default:
            return null;
    }
    
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return null;
    
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    if (!$data) return null;
    
    // Prioritas 1: Gunakan nama_folder jika ada
    if (!empty($data['nama_folder'])) {
        return $data['nama_folder'];
    }
    
    // Prioritas 2: Format lama untuk backward compatibility
    function cleanFolderName($string) {
        if (empty($string)) return '';
        $string = preg_replace('/[^A-Za-z0-9\s\-]/', '', $string);
        $string = preg_replace('/\s+/', '_', $string);
        return $string;
    }
    
    $folder_name = cleanFolderName($data['nama_kecamatan'] ?? '') . ',' . 
                   cleanFolderName($data['nama_desa'] ?? '') . ',' . 
                   $data['id_user'] . ',' . 
                   $data['nik_pemohon'] . cleanFolderName($data['nama_pemohon'] ?? '');
    
    return $folder_name;
}

// Fungsi helper untuk format ukuran file
function formatFileSize($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } elseif ($bytes > 1) {
        return $bytes . ' bytes';
    } elseif ($bytes == 1) {
        return $bytes . ' byte';
    } else {
        return '0 bytes';
    }
}

// === Tentukan kecamatan tugas operator ===
$allowed_kecamatan_ids = $_SESSION['kecamatan_tugas'] ?? [];
$allowed_kecamatan_names = $_SESSION['kecamatan_nama'] ?? [];

if (empty($allowed_kecamatan_ids)) {
    error_log("Operator has no kecamatan assigned! Loading all kecamatan...");
    $all_kecamatan_names = [];
    $all_kecamatan_ids = [];
    
    $kec_query = $koneksi->query("SELECT id, nama_kecamatan FROM tb_kecamatan ORDER BY nama_kecamatan");
    if ($kec_query) {
        while ($row = $kec_query->fetch_assoc()) {
            $all_kecamatan_ids[] = $row['id'];
            $all_kecamatan_names[] = $row['nama_kecamatan'];
        }
        error_log("Loaded all kecamatan: " . count($all_kecamatan_names));
    }
    $allowed_kecamatan_ids = $all_kecamatan_ids;
    $allowed_kecamatan_names = $all_kecamatan_names;
} else {
    error_log("Operator has kecamatan assigned: " . count($allowed_kecamatan_names));
}

if (isset($_GET['komentar_poll']) && $_GET['komentar_poll'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    $poll_id = (int)($_GET['permohonan_id'] ?? 0);
    $poll_table = trim((string)($_GET['table'] ?? ''));
    $poll_valid_tables = ['tb_kartukeluarga', 'tb_akta_kelahiran', 'tb_akta_kematian', 'tb_pindah_alamat', 'tb_pindah_online'];
    if ($poll_id <= 0 || !in_array($poll_table, $poll_valid_tables, true)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Data permohonan tidak valid.']);
        exit;
    }

    $stmtPoll = $koneksi->prepare("SELECT nama_kecamatan FROM `$poll_table` WHERE id = ? LIMIT 1");
    if (!$stmtPoll) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Gagal memeriksa permohonan.']);
        exit;
    }
    $stmtPoll->bind_param('i', $poll_id);
    $stmtPoll->execute();
    $pollPermohonan = $stmtPoll->get_result()->fetch_assoc();
    $stmtPoll->close();

    $pollKecamatan = trim((string)($pollPermohonan['nama_kecamatan'] ?? ''));
    if ($pollPermohonan === null || !in_array($pollKecamatan, $allowed_kecamatan_names, true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Anda tidak memiliki akses ke permohonan ini.']);
        exit;
    }

    $pollComments = komentar_permohonan_list($koneksi, $poll_table, $poll_id);
    $pollLastComment = !empty($pollComments) ? end($pollComments) : null;
    echo json_encode([
        'success' => true,
        'komentar' => $pollComments,
        'last_comment_id' => (int)($pollLastComment['id'] ?? 0),
    ]);
    exit;
}

// === PROSES UPDATE STATUS ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'reply_komentar_permohonan') {
        $permohonan_id = (int)($_POST['permohonan_id'] ?? 0);
        $table = trim((string)($_POST['table'] ?? ''));
        $komentar = (string)($_POST['komentar'] ?? '');
        $parent_id = (int)($_POST['parent_id'] ?? 0);
        $valid_tables = ['tb_kartukeluarga', 'tb_akta_kelahiran', 'tb_akta_kematian', 'tb_pindah_alamat', 'tb_pindah_online'];
        $redirect_detail = 'proses_pengajuan.php';

        if ($permohonan_id > 0 && in_array($table, $valid_tables, true)) {
            $redirect_detail .= '?detail_id=' . rawurlencode((string)$permohonan_id) . '&table=' . rawurlencode($table);
        }

        if ($permohonan_id <= 0 || !in_array($table, $valid_tables, true)) {
            $_SESSION['error_message'] = 'Data permohonan untuk balasan komentar tidak valid.';
            header('Location: ' . $redirect_detail);
            exit;
        }

        // Pastikan permohonan masih berada dalam wilayah tugas operator.
        $stmtPermohonan = $koneksi->prepare("SELECT id_user, nama_kecamatan FROM `$table` WHERE id = ? LIMIT 1");
        if (!$stmtPermohonan) {
            $_SESSION['error_message'] = 'Gagal memeriksa data permohonan.';
            header('Location: ' . $redirect_detail);
            exit;
        }
        $stmtPermohonan->bind_param('i', $permohonan_id);
        $stmtPermohonan->execute();
        $permohonan = $stmtPermohonan->get_result()->fetch_assoc();
        $stmtPermohonan->close();

        $nama_kecamatan_permohonan = trim((string)($permohonan['nama_kecamatan'] ?? ''));
        $operator_boleh_mengakses = $permohonan !== null
            && !empty($allowed_kecamatan_names)
            && in_array($nama_kecamatan_permohonan, $allowed_kecamatan_names, true);

        if (!$operator_boleh_mengakses) {
            $_SESSION['error_message'] = 'Anda tidak memiliki akses ke permohonan ini.';
            header('Location: proses_pengajuan.php');
            exit;
        }

        $reply_error = null;
        $reply_id = komentar_permohonan_create(
            $koneksi,
            $table,
            $permohonan_id,
            (int)($_SESSION['id_user'] ?? 0),
            'operator',
            $komentar,
            $reply_error,
            $parent_id > 0 ? $parent_id : null
        );

        if ($reply_id === null) {
            $_SESSION['error_message'] = $reply_error ?: 'Balasan komentar gagal dikirim.';
            header('Location: ' . $redirect_detail);
            exit;
        }

        $user_id_pemohon = (int)($permohonan['id_user'] ?? 0);
        if ($user_id_pemohon > 0 && function_exists('buatNotifikasiBalasanKomentarOperator')) {
            buatNotifikasiBalasanKomentarOperator($koneksi, $user_id_pemohon, $table, $permohonan_id);
        }

        $_SESSION['success_message'] = 'Balasan komentar berhasil dikirim.';
        header('Location: ' . $redirect_detail);
        exit;
    }

    if ($_POST['action'] === 'delete_dokumen_hasil') {
        if (!dokumen_hasil_is_enabled()) {
            $_SESSION['error_message'] = 'Fitur dokumen hasil sedang dinonaktifkan.';
            header('Location: proses_pengajuan.php');
            exit;
        }

        $dokumen_id = (int)($_POST['dokumen_id'] ?? 0);
        $permohonan_id = (int)($_POST['permohonan_id'] ?? 0);
        $table = trim($_POST['table'] ?? '');

        $valid_tables = ['tb_kartukeluarga', 'tb_akta_kelahiran', 'tb_akta_kematian', 'tb_pindah_alamat', 'tb_pindah_online'];
        if ($dokumen_id <= 0 || $permohonan_id <= 0 || !in_array($table, $valid_tables, true)) {
            $_SESSION['error_message'] = 'Data dokumen hasil tidak valid.';
            header('Location: proses_pengajuan.php');
            exit;
        }

        $document = dokumen_hasil_get_by_id($koneksi, $dokumen_id);
        if (
            $document === null ||
            (string)($document['source_table'] ?? '') !== $table ||
            (int)($document['permohonan_id'] ?? 0) !== $permohonan_id
        ) {
            $_SESSION['error_message'] = 'Dokumen hasil tidak ditemukan untuk permohonan ini.';
            header('Location: proses_pengajuan.php?detail_id=' . rawurlencode((string)$permohonan_id) . '&table=' . rawurlencode($table));
            exit;
        }

        $delete_error = null;
        if (dokumen_hasil_delete_by_id($koneksi, $dokumen_id, $delete_error)) {
            $_SESSION['success_message'] = 'Dokumen hasil berhasil dihapus.';
        } else {
            $_SESSION['error_message'] = $delete_error ?: 'Dokumen hasil gagal dihapus.';
        }

        header('Location: proses_pengajuan.php?detail_id=' . rawurlencode((string)$permohonan_id) . '&table=' . rawurlencode($table));
        exit;
    }

    if ($_POST['action'] === 'update_status') {
        $id = (int)($_POST['id'] ?? 0);
        $status_baru = trim($_POST['status'] ?? '');
        $alasan = trim($_POST['alasan'] ?? '');
        $table = trim($_POST['table'] ?? '');
        $has_dokumen_hasil = dokumen_hasil_has_uploaded_files();

        $valid_tables = ['tb_kartukeluarga', 'tb_akta_kelahiran', 'tb_akta_kematian', 'tb_pindah_alamat', 'tb_pindah_online'];
        if ($id <= 0 || !in_array($table, $valid_tables) || !in_array($status_baru, ['diajukan', 'diproses', 'selesai', 'ditolak'])) {
            $_SESSION['error_message'] = 'Data tidak valid.';
            header('Location: proses_pengajuan.php');
            exit;
        }

        $status_wajib_alasan = ['diproses', 'selesai', 'ditolak'];
        if (in_array($status_baru, $status_wajib_alasan, true) && $alasan === '') {
            $_SESSION['error_message'] = 'Alasan wajib diisi untuk status Diproses, Selesai, atau Ditolak.';
            header('Location: proses_pengajuan.php');
            exit;
        }

        if ($has_dokumen_hasil && !in_array($status_baru, ['diproses', 'selesai'], true)) {
            $_SESSION['error_message'] = 'Dokumen hasil hanya dapat diupload saat status Diproses atau Selesai.';
            header('Location: proses_pengajuan.php');
            exit;
        }

        $stmt = $koneksi->prepare("UPDATE `$table` SET status = ?, alasan = ? WHERE id = ?");
        $stmt->bind_param('ssi', $status_baru, $alasan, $id);
        $stmt->execute();
        $status_updated = $stmt->affected_rows > 0;

        if (!$status_updated && !$has_dokumen_hasil) {
            $_SESSION['error_message'] = 'Tidak ada perubahan atau data sudah diproses.';
        } else {
            if ($status_updated) {
                // Setiap perubahan status menutup siklus konfirmasi email sebelumnya.
                // Jika kembali Selesai, pemohon akan mendapat periode tunggu 30 menit yang baru.
                $cancel_email_delivery = $koneksi->prepare(
                    "UPDATE tb_konfirmasi_dokumen_email
                     SET status_konfirmasi = 'dibatalkan', operator_id = NULL, operator_confirmed_at = NULL
                     WHERE source_table = ? AND permohonan_id = ?"
                );
                if ($cancel_email_delivery) {
                    $cancel_email_delivery->bind_param('si', $table, $id);
                    $cancel_email_delivery->execute();
                    $cancel_email_delivery->close();
                }

                logPermohonanStatusHistory(
                    $koneksi,
                    $table,
                    $id,
                    $status_baru,
                    $alasan !== '' ? $alasan : null,
                    (int)($_SESSION['id_user'] ?? 0),
                    (string)($_SESSION['role'] ?? 'operator'),
                    'status_update'
                );

                $operator_id = (int)($_SESSION['id_user'] ?? 0);
                if ($operator_id > 0 && function_exists('buatNotifikasi')) {
                    $notif_context = notifikasiPermohonanContext($koneksi, $table, $id);
                    if ($notif_context) {
                        $notif_operator_message = 'Jenis: ' . $notif_context['layanan']
                            . ' | Pemohon: ' . $notif_context['nama_pemohon']
                            . ' | Subjek: ' . $notif_context['nama_subjek']
                            . '. Status berhasil diubah menjadi ' . ucfirst($status_baru) . '.';
                        buatNotifikasi(
                            $koneksi,
                            $operator_id,
                            'Status ' . $notif_context['layanan'] . ' Diperbarui',
                            $notif_operator_message,
                            'success',
                            'proses_pengajuan.php?detail_id=' . $id . '&table=' . rawurlencode($table),
                            $table,
                            $id
                        );
                    }
                }
            }

            $stmt_user = $koneksi->prepare("SELECT id_user FROM `$table` WHERE id = ?");
            $stmt_user->bind_param('i', $id);
            $stmt_user->execute();
            $user_result = $stmt_user->get_result()->fetch_assoc();
            $user_id_pemohon = $user_result['id_user'] ?? null;

            if ($user_id_pemohon) {
                $can_send_notification = function_exists('buatNotifikasi');
                $layanan = match ($table) {
                    'tb_kartukeluarga' => 'Kartu Keluarga',
                    'tb_akta_kelahiran' => 'Akta Kelahiran',
                    'tb_akta_kematian' => 'Akta Kematian',
                    'tb_pindah_alamat' => 'Pindah Alamat',
                    'tb_pindah_online' => 'Pindah Masuk',
                    default => 'Permohonan',
                };
                $dokumen_hasil_count = 0;

                if ($has_dokumen_hasil) {
                    $upload_error = null;
                    $uploaded_dokumen_hasil = dokumen_hasil_upload_from_request(
                        $koneksi,
                        $table,
                        $id,
                        (int)$user_id_pemohon,
                        (int)($_SESSION['id_user'] ?? 0),
                        $upload_error
                    );

                    if ($uploaded_dokumen_hasil === false) {
                        $_SESSION['error_message'] = ($status_updated ? 'Status berhasil diubah, tetapi ' : '') . ($upload_error ?: 'dokumen hasil gagal diupload.');
                        header('Location: proses_pengajuan.php?detail_id=' . rawurlencode((string)$id) . '&table=' . rawurlencode($table));
                        exit;
                    }

                    $dokumen_hasil_count = count($uploaded_dokumen_hasil);
                }

                $dokumen_hasil_info = $dokumen_hasil_count > 0
                    ? " {$dokumen_hasil_count} dokumen hasil berhasil diupload."
                    : '';

                if (!$status_updated && $dokumen_hasil_count > 0) {
                    if ($can_send_notification) {
                        buatNotifikasi($koneksi, $user_id_pemohon,
                            "Dokumen Hasil $layanan Tersedia",
                            "Dokumen hasil $layanan Anda telah tersedia dan dapat diunduh pada halaman Status Permohonan.",
                            'success'
                        );
                    }
                    $_SESSION['success_message'] = trim($dokumen_hasil_info);
                    header('Location: proses_pengajuan.php?detail_id=' . rawurlencode((string)$id) . '&table=' . rawurlencode($table));
                    exit;
                }

                if ($status_baru === 'ditolak') {
                    if ($can_send_notification) {
                        buatNotifikasiStatusPermohonan($koneksi, (int)$user_id_pemohon, $table, $id, 'ditolak', $alasan);
                        $_SESSION['success_message'] = 'Status diubah ke Ditolak & notifikasi dikirim.' . $dokumen_hasil_info;
                    } else {
                        $_SESSION['success_message'] = 'Status diubah ke Ditolak (notifikasi tidak tersedia).' . $dokumen_hasil_info;
                    }
                } elseif ($status_baru === 'diproses') {
                    if ($can_send_notification) {
                        $pesan_diproses = "Permohonan $layanan Anda sedang diproses oleh operator. Alasan: $alasan";
                        if ($dokumen_hasil_count > 0) {
                            $pesan_diproses .= " Dokumen hasil/pendukung dapat diunduh pada halaman Status Permohonan.";
                        }
                        buatNotifikasiStatusPermohonan($koneksi, (int)$user_id_pemohon, $table, $id, 'diproses', $alasan);
                        $_SESSION['success_message'] = 'Status diubah ke Diproses & notifikasi dikirim.' . $dokumen_hasil_info;
                    } else {
                        $_SESSION['success_message'] = 'Status diubah ke Diproses (notifikasi tidak tersedia).' . $dokumen_hasil_info;
                    }
                } elseif ($status_baru === 'selesai') {
                    if ($can_send_notification) {
                        $pesan_selesai = $dokumen_hasil_count > 0
                            ? "Permohonan $layanan Anda telah selesai. Dokumen hasil dapat diunduh pada halaman Status Permohonan. Alasan: $alasan"
                            : "Permohonan $layanan Anda telah selesai. Silakan ambil dokumen di kantor. Alasan: $alasan";
                        buatNotifikasiStatusPermohonan($koneksi, (int)$user_id_pemohon, $table, $id, 'selesai', $alasan);
                        $_SESSION['success_message'] = 'Status diubah ke Selesai & notifikasi dikirim.' . $dokumen_hasil_info;
                    } else {
                        $_SESSION['success_message'] = 'Status diubah ke Selesai (notifikasi tidak tersedia).' . $dokumen_hasil_info;
                    }
                } else {
                    $_SESSION['success_message'] = 'Status berhasil diubah.';
                }
            } else {
                $_SESSION[$status_updated ? 'success_message' : 'error_message'] = $status_updated
                    ? 'Status diubah (user tidak ditemukan).'
                    : 'Data permohonan tidak ditemukan, dokumen hasil tidak diupload.';
            }
        }

        header('Location: proses_pengajuan.php');
        exit;
    }
}

// === AMBIL DETAIL JIKA ADA PARAMETER ID ===
$detail_data = null;
$detail_files = [];
$detail_table = '';
$detail_folder_name = '';
$detail_alasan_history = [];
$detail_dokumen_hasil = [];
$detail_komentar_permohonan = [];
$table_upload_folders = [
    'tb_kartukeluarga' => 'kk',
    'tb_akta_kelahiran' => 'akta_kelahiran',
    'tb_akta_kematian' => 'akta_kematian',
    'tb_pindah_alamat' => 'pindah',
    'tb_pindah_online' => 'pindah_online'
];

if (isset($_GET['detail_id']) && isset($_GET['table'])) {
    $detail_id = (int)$_GET['detail_id'];
    $detail_table = $_GET['table'];
    
    $valid_tables = ['tb_kartukeluarga', 'tb_akta_kelahiran', 'tb_akta_kematian', 'tb_pindah_alamat', 'tb_pindah_online'];
    
    if (in_array($detail_table, $valid_tables)) {
        $exclude_rs_puskes = in_array($detail_table, ['tb_akta_kelahiran', 'tb_akta_kematian']);
        $created_expr = $table_created_expr[$detail_table] ?? 'created_at';
        $query = "SELECT *, {$created_expr} AS effective_created_at FROM `$detail_table` WHERE id = ?";
        
        if (!empty($allowed_kecamatan_names) && count($allowed_kecamatan_names) < 14) {
            $query .= " AND nama_kecamatan IN ('" . implode("','", $allowed_kecamatan_names) . "')";
        }
        
        $stmt = $koneksi->prepare($query);
        if ($stmt) {
            $stmt->bind_param('i', $detail_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $detail_data = $result->fetch_assoc();
            
            if ($detail_data) {
                $detail_alasan_history = getPermohonanRejectionHistory($koneksi, $detail_table, $detail_id, 15);
                $detail_dokumen_hasil = dokumen_hasil_list_for_permohonan($koneksi, $detail_table, $detail_id);
                $detail_komentar_permohonan = komentar_permohonan_list($koneksi, $detail_table, $detail_id);

                // Dapatkan nama folder untuk pembuatan path dokumen
                $detail_folder_name = getFolderNameFromPermohonan($koneksi, $detail_table, $detail_id);
                
                // Ambil data dokumen dengan format JSON
                if (!empty($detail_data['dokumen'])) {
                    $dokumen_data = json_decode($detail_data['dokumen'], true);
                    
                    if (json_last_error() === JSON_ERROR_NONE && is_array($dokumen_data)) {
                        $detail_files = [];
                        
                        foreach ($dokumen_data as $file) {
                            if (isset($file['path'])) {
                                $file_path = (string)$file['path'];
                                $found_path = '';
                                $upload_subfolder = $table_upload_folders[$detail_table] ?? str_replace('tb_', '', $detail_table);

                                // Normalisasi format path dari DB (supports uploads/... dan user/uploads/...)
                                $normalized_path = str_replace('\\', '/', trim($file_path));
                                $normalized_path = preg_replace('#^(\./)+#', '', $normalized_path);
                                $normalized_path = ltrim($normalized_path, '/');

                                $possible_paths = [$normalized_path];
                                if (strpos($normalized_path, 'user/') === 0) {
                                    $possible_paths[] = substr($normalized_path, 5);
                                }
                                if (strpos($normalized_path, 'public/user/') === 0) {
                                    $possible_paths[] = substr($normalized_path, 12);
                                }
                                if (strpos($normalized_path, 'public/') === 0) {
                                    $possible_paths[] = substr($normalized_path, 7);
                                }

                                // Fallback jika path di DB hanya nama file
                                if ($detail_folder_name) {
                                    $filename = basename($normalized_path);
                                    $possible_paths[] = "uploads/{$upload_subfolder}/{$detail_folder_name}/{$filename}";
                                    $possible_paths[] = "uploads/{$upload_subfolder}/{$detail_folder_name}/dokumen_pendukung/{$filename}";
                                }

                                $possible_paths = array_values(array_unique(array_filter($possible_paths)));
                                $search_roots = [__DIR__, dirname(__DIR__), dirname(__DIR__, 2)];

                                foreach ($possible_paths as $possible_path) {
                                    foreach ($search_roots as $root) {
                                        $full_path = rtrim($root, '/\\') . '/' . ltrim($possible_path, '/');
                                        if (is_file($full_path)) {
                                            $found_path = $possible_path;
                                            break 2;
                                        }
                                    }
                                }

                                $browser_path = $found_path !== '' ? $found_path : $normalized_path;
                                if (strpos($browser_path, 'user/uploads/') === 0) {
                                    $browser_path = substr($browser_path, 5);
                                } elseif (strpos($browser_path, 'public/user/uploads/') === 0) {
                                    $browser_path = substr($browser_path, 12);
                                } elseif (strpos($browser_path, 'public/uploads/') === 0) {
                                    $browser_path = substr($browser_path, 7);
                                }

                                $document_url = siprima_document_token_url(__DIR__, $browser_path)
                                    ?? siprima_document_token_url(dirname(__DIR__), $browser_path);
                                $detail_files[] = [
                                    'path' => $document_url ?? '',
                                    'download_url' => $document_url === null ? '' : $document_url . '&download=1',
                                    'type' => $file['type'] ?? 'lainnya',
                                    'original_name' => $file['original_name'] ?? basename($file_path),
                                    'size' => $file['size'] ?? null
                                ];
                            }
                        }
                    } else {
                        // Jika bukan JSON, anggap sebagai single file path
                        $document_url = siprima_document_token_url(__DIR__, (string)$detail_data['dokumen'])
                            ?? siprima_document_token_url(dirname(__DIR__), (string)$detail_data['dokumen']);
                        $detail_files = [[
                            'path' => $document_url ?? '',
                            'download_url' => $document_url === null ? '' : $document_url . '&download=1',
                            'type' => 'dokumen',
                            'original_name' => basename($detail_data['dokumen'])
                        ]];
                    }
                }
                
                // Ambil data user pemohon
                $user_id = $detail_data['id_user'] ?? 0;
                $user_query = $koneksi->prepare("SELECT nama, nik, no_hp, email FROM tb_users WHERE id = ?");
                if ($user_query) {
                    $user_query->bind_param('i', $user_id);
                    $user_query->execute();
                    $user_result = $user_query->get_result();
                    $detail_data['user_info'] = $user_result->fetch_assoc();
                }
            }
            $stmt->close();
        }
    }
}

// === PAGINATION SETTINGS ===
$per_page = 10;
$current_page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($current_page - 1) * $per_page;

// === TAMPILKAN DATA PENGAJUAN ===
$submissions = [];
$total_submissions = 0;
$total_pages = 0;

if (!isset($_GET['detail_id'])) {
    $filter_type = $_GET['type'] ?? '';
    $filter_status = $_GET['status'] ?? '';
    $filter_kecamatan = trim($_GET['kecamatan'] ?? '');
    $search_nama = trim($_GET['search_nama'] ?? '');

    if ($filter_kecamatan !== '' && !in_array($filter_kecamatan, $allowed_kecamatan_names, true)) {
        $filter_kecamatan = '';
    }

    $tables_config = [
        'tb_kartukeluarga' => [
            'nama_field' => 'nama_kepalaKeluarga',
            'jenis' => 'Kartu Keluarga',
            'title_field' => 'nama_kepalaKeluarga',
            'exclude_rs_puskes' => false
        ],
        'tb_akta_kelahiran' => [
            'nama_field' => 'nama_bayi',
            'jenis' => 'Akta Kelahiran',
            'title_field' => 'nama_bayi',
            'exclude_rs_puskes' => true
        ],
        'tb_akta_kematian' => [
            'nama_field' => 'Nama_meninggal',
            'jenis' => 'Akta Kematian',
            'title_field' => 'Nama_meninggal',
            'exclude_rs_puskes' => true
        ],
        'tb_pindah_alamat' => [
            'nama_field' => 'nama_kepalaKeluarga',
            'jenis' => 'Pindah Alamat',
            'title_field' => 'nama_kepalaKeluarga',
            'exclude_rs_puskes' => false
        ],
        'tb_pindah_online' => [
            'nama_field' => 'nama_kepalaKeluarga',
            'jenis' => 'Pindah Masuk',
            'title_field' => 'nama_kepalaKeluarga',
            'exclude_rs_puskes' => false
        ]
    ];
    
    $all_submissions = [];
    
    foreach ($tables_config as $table => $config) {
        if (!$filter_type || $filter_type === $config['jenis']) {
            $created_expr = $table_created_expr[$table] ?? 't.created_at';
            $has_updated_at = false;
            $column_stmt = $koneksi->prepare("SHOW COLUMNS FROM `{$table}` LIKE 'updated_at'");
            if ($column_stmt) {
                $column_stmt->execute();
                $column_result = $column_stmt->get_result();
                $has_updated_at = $column_result && $column_result->num_rows > 0;
                $column_stmt->close();
            }
            $last_update_select = $has_updated_at ? "t.updated_at" : $created_expr;

            $query = "SELECT t.id, {$created_expr} AS created_at, {$last_update_select} AS updated_at, t.status, t.nama_kecamatan, t.nama_desa, 
                             t.{$config['title_field']} AS title, t.id_user,
                             '{$table}' AS table_name,
                             '{$config['jenis']}' AS jenis
                      FROM `{$table}` t
                      WHERE 1=1";
            
            $where_conditions = [];
            $params = [];
            $types = '';
            
            if ($filter_kecamatan !== '') {
                $where_conditions[] = "t.nama_kecamatan = ?";
                $params[] = $filter_kecamatan;
                $types .= 's';
            } elseif (!empty($allowed_kecamatan_names)) {
                if (count($allowed_kecamatan_names) < 14) {
                    $placeholders = implode(',', array_fill(0, count($allowed_kecamatan_names), '?'));
                    $where_conditions[] = "t.nama_kecamatan IN ($placeholders)";
                    $params = $allowed_kecamatan_names;
                    $types = str_repeat('s', count($allowed_kecamatan_names));
                }
            } else {
                $where_conditions[] = "1 = 0";
            }
            
            if ($filter_status && in_array($filter_status, ['diajukan', 'diproses', 'selesai', 'ditolak'])) {
                $where_conditions[] = "t.status = ?";
                $params[] = $filter_status;
                $types .= 's';
            }

            if ($search_nama !== '') {
                $where_conditions[] = "(
                    t.{$config['title_field']} LIKE ?
                    OR EXISTS (
                        SELECT 1
                        FROM tb_users u
                        WHERE u.id = t.id_user
                          AND u.nama LIKE ?
                    )
                )";
                $like_search_nama = '%' . $search_nama . '%';
                $params[] = $like_search_nama;
                $params[] = $like_search_nama;
                $types .= 'ss';
            }
            
            if ($config['exclude_rs_puskes']) {
                $where_conditions[] = "(t.id_rs IS NULL OR t.id_rs = 0 OR t.id_rs = '') 
                                       AND (t.id_puskes IS NULL OR t.id_puskes = 0 OR t.id_puskes = '')";
            }
            
            if (!empty($where_conditions)) {
                $query .= " AND " . implode(" AND ", $where_conditions);
            }
            
            $stmt = $koneksi->prepare($query);
            if ($stmt) {
                if (!empty($params)) {
                    $stmt->bind_param($types, ...$params);
                }
                $stmt->execute();
                $result = $stmt->get_result();
                
                while ($row = $result->fetch_assoc()) {
                    $all_submissions[] = $row;
                }
                $stmt->close();
            }
        }
    }
    
    usort($all_submissions, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });
    
    $total_submissions = count($all_submissions);
    $total_pages = ceil($total_submissions / $per_page);
    
    if ($current_page > $total_pages && $total_pages > 0) {
        $current_page = $total_pages;
        $offset = ($current_page - 1) * $per_page;
    }
    
    $submissions = array_slice($all_submissions, $offset, $per_page);
    
    if (!empty($submissions)) {
        foreach ($submissions as &$submission) {
            $user_id = $submission['id_user'];
            $user_query = $koneksi->prepare("SELECT nama FROM tb_users WHERE id = ?");
            if ($user_query) {
                $user_query->bind_param('i', $user_id);
                $user_query->execute();
                $user_result = $user_query->get_result();
                $user_data = $user_result->fetch_assoc();
                $submission['nama_user'] = $user_data['nama'] ?? '-';
                $user_query->close();
            } else {
                $submission['nama_user'] = '-';
            }
        }
    }
    
    error_log("Total submissions: $total_submissions");
}

// Fungsi helper untuk escape output
function esc($string) {
    return htmlspecialchars($string ?? '-', ENT_QUOTES, 'UTF-8');
}

function pickDetailValue(array $data, array $keys, $default = '-') {
    foreach ($keys as $key) {
        if (array_key_exists($key, $data)) {
            $value = $data[$key];
            if ($value !== null && trim((string)$value) !== '') {
                return $value;
            }
        }
    }
    return $default;
}

// Fungsi untuk menentukan jenis layanan berdasarkan table
function getJenisLayanan($table) {
    return match($table) {
        'tb_kartukeluarga' => 'Kartu Keluarga',
        'tb_akta_kelahiran' => 'Akta Kelahiran',
        'tb_akta_kematian' => 'Akta Kematian',
        'tb_pindah_alamat' => 'Pindah Alamat',
        'tb_pindah_online' => 'Pindah Masuk',
        default => 'Tidak Diketahui'
    };
}

// Fungsi untuk format tanggal
function formatDate($date) {
    if (empty($date)) return '-';
    return date('d M Y H:i', strtotime($date));
}

// Fungsi untuk menampilkan alasan pindah
function displayAlasanPindah($kode) {
    $alasanList = [
        'kerja' => 'Pekerjaan',
        'pendidikan' => 'Pendidikan',
        'keluarga' => 'Keluarga',
        'rumah' => 'Pindah Rumah',
        'kembali' => 'Kembali ke Kampung Halaman',
        'lainnya' => 'Lainnya'
    ];
    return $alasanList[$kode] ?? $kode;
}

// Flash messages
$flash_success = $_SESSION['success_message'] ?? null;
$flash_error = $_SESSION['error_message'] ?? null;
unset($_SESSION['success_message'], $_SESSION['error_message']);

// Hitung statistik
$stats = [
    'total' => 0,
    'diajukan' => 0,
    'diproses' => 0,
    'selesai' => 0,
    'ditolak' => 0
];

if (!isset($_GET['detail_id'])) {
    $tables_to_count = [
        'tb_kartukeluarga' => ['exclude_rs_puskes' => false],
        'tb_akta_kelahiran' => ['exclude_rs_puskes' => true],
        'tb_akta_kematian' => ['exclude_rs_puskes' => true],
        'tb_pindah_alamat' => ['exclude_rs_puskes' => false],
        'tb_pindah_online' => ['exclude_rs_puskes' => false]
    ];
    
    foreach ($tables_to_count as $tbl => $config) {
        try {
            $check = $koneksi->query("SHOW TABLES LIKE '" . $koneksi->real_escape_string($tbl) . "'");
            
            if ($check && $check->num_rows > 0) {
                $query = "SELECT 
                            COUNT(*) AS total,
                            SUM(CASE WHEN status = 'diajukan' THEN 1 ELSE 0 END) AS diajukan,
                            SUM(CASE WHEN status = 'diproses' THEN 1 ELSE 0 END) AS diproses,
                            SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) AS selesai,
                            SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) AS ditolak
                          FROM `$tbl` WHERE 1=1";
                
                $where_conditions = [];
                $params = [];
                $types = '';
                
                if (!empty($allowed_kecamatan_names) && count($allowed_kecamatan_names) < 14) {
                    $placeholders = implode(',', array_fill(0, count($allowed_kecamatan_names), '?'));
                    $where_conditions[] = "nama_kecamatan IN ($placeholders)";
                    $params = $allowed_kecamatan_names;
                    $types = str_repeat('s', count($allowed_kecamatan_names));
                } elseif (empty($allowed_kecamatan_names)) {
                    $where_conditions[] = "1 = 0";
                }
                
                if ($config['exclude_rs_puskes']) {
                    $where_conditions[] = "(id_rs IS NULL OR id_rs = 0 OR id_rs = '') 
                                           AND (id_puskes IS NULL OR id_puskes = 0 OR id_puskes = '')";
                }
                
                if (!empty($where_conditions)) {
                    $query .= " AND " . implode(" AND ", $where_conditions);
                }
                
                $stmt = $koneksi->prepare($query);
                if ($stmt) {
                    if (!empty($params)) {
                        $stmt->bind_param($types, ...$params);
                    }
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    if ($row = $result->fetch_assoc()) {
                        $stats['total'] += (int)($row['total'] ?? 0);
                        $stats['diajukan'] += (int)($row['diajukan'] ?? 0);
                        $stats['diproses'] += (int)($row['diproses'] ?? 0);
                        $stats['selesai'] += (int)($row['selesai'] ?? 0);
                        $stats['ditolak'] += (int)($row['ditolak'] ?? 0);
                    }
                    $stmt->close();
                }
            }
            $check->close();
        } catch (Exception $e) {
            error_log("Error counting stats for table $tbl: " . $e->getMessage());
        }
    }
}

// Tentukan wilayah tugas
if (empty($allowed_kecamatan_names)) {
    $wilayah_tugas = 'Belum ditugaskan ke kecamatan manapun';
} elseif (count($allowed_kecamatan_names) >= 14) {
    $wilayah_tugas = 'Semua Kecamatan';
} else {
    $wilayah_tugas = implode(', ', $allowed_kecamatan_names);
    if (strlen($wilayah_tugas) > 100) {
        $wilayah_tugas = substr($wilayah_tugas, 0, 100) . '...';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrf_token_value, ENT_QUOTES, 'UTF-8') ?>">
    <title><?= isset($_GET['detail_id']) ? 'Detail Pengajuan' : 'Proses Pengajuan' ?> - Operator</title>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/proses_pengajuan.css">
    <link rel="stylesheet" href="../assets/css/operator_document_preview.css?v=20260824-1">
</head>
<body>

<div class="layout">
    <aside class="sidebar">
        <div class="logo">Operator Dukcapil</div>
        <nav>
            <ul>
                <li><a href="dashboard_operator.php">Dashboard</a></li>
                <li class="active">Proses Pengajuan</li>
                <li><a href="lapor_peristiwa_opr.php">Laporan Peristiwa</a></li>
                <li><a href="riwayat_operator.php">Riwayat</a></li>  
                <li><a href="dokumen_email_belum_masuk.php">Dokumen Belum Diterima</a></li>
                <li id="logoutBtn">Logout</li>
            </ul>
        </nav>
    </aside>

    <div class="menu-toggle">☰</div>

    <main class="main">
        <header class="header">
            <div class="left-header">
                <div class="title">
                    <?= isset($_GET['detail_id']) ? 'Detail Pengajuan' : 'Proses Pengajuan' ?> - Operator
                </div>
                <div class="subtitle">Wilayah Tugas: <?= esc($wilayah_tugas) ?></div>
            </div>
            <div class="user-info">
                Hai, <?= esc($_SESSION['nama']) ?>
                <?php include __DIR__ . '/notification_widget.php'; ?>
                <button class="logout" id="logoutBtn2">Logout</button>
            </div>
        </header>

        <section class="content">
            <!-- Flash Message Toast -->
            <?php if ($flash_success): ?>
                <div class="toast toast-success">
                    <?= esc($flash_success) ?>
                </div>
                <script>setTimeout(() => document.querySelector('.toast').remove(), 5000);</script>
            <?php endif; ?>

            <?php if ($flash_error): ?>
                <div class="toast toast-error">
                    <?= esc($flash_error) ?>
                </div>
                <script>setTimeout(() => document.querySelector('.toast').remove(), 6000);</script>
            <?php endif; ?>

            <?php if (isset($_GET['detail_id']) && $detail_data): ?>
                <!-- Halaman Detail Pengajuan -->
                <a href="proses_pengajuan.php?page=<?= $current_page ?>&type=<?= urlencode($_GET['type'] ?? '') ?>&status=<?= urlencode($_GET['status'] ?? '') ?>&kecamatan=<?= urlencode($_GET['kecamatan'] ?? '') ?>&search_nama=<?= urlencode($_GET['search_nama'] ?? '') ?>" class="btn-back">
                    <i>←</i> Kembali ke Daftar Pengajuan
                </a>
                
                <div class="detail-section">
                    <div class="detail-header">
                        <h1 class="detail-title">
                            Detail Pengajuan <?= getJenisLayanan($_GET['table']) ?>
                            <span class="jenis-badge <?= match($_GET['table']) {
                                'tb_kartukeluarga' => 'jenis-kk',
                                'tb_akta_kelahiran' => 'jenis-akta-lahir',
                                'tb_akta_kematian' => 'jenis-akta-mati',
                                'tb_pindah_alamat' => 'jenis-pindah-alamat',
                                'tb_pindah_online' => 'jenis-pindah-masuk',
                                default => ''
                            } ?>">
                                <?= getJenisLayanan($_GET['table']) ?>
                            </span>
                        </h1>
                        <div class="detail-status status-<?= strtolower($detail_data['status'] ?? '') ?>">
                            <?= strtoupper($detail_data['status'] ?? 'TIDAK DIKETAHUI') ?>
                        </div>
                    </div>
                    
                    <div class="detail-grid">
                        <!-- Informasi Pemohon -->
                        <div class="detail-card">
                            <h3>Informasi Pemohon</h3>
                            <div class="detail-row">
                                <div class="detail-label">Nama Pemohon</div>
                                <div class="detail-value"><?= esc($detail_data['nama_pemohon'] ?? ($detail_data['user_info']['nama'] ?? '-')) ?></div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">NIK Pemohon</div>
                                <div class="detail-value"><?= esc($detail_data['nik_pemohon'] ?? ($detail_data['user_info']['nik'] ?? '-')) ?></div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">No HP</div>
                                <div class="detail-value"><?= esc($detail_data['no_hp'] ?? ($detail_data['user_info']['no_hp'] ?? '-')) ?></div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Email</div>
                                <div class="detail-value"><?= esc($detail_data['email'] ?? ($detail_data['user_info']['email'] ?? '-')) ?></div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Tanggal Pengajuan</div>
                                <div class="detail-value"><?= formatDate($detail_data['effective_created_at'] ?? ($detail_data['created_at'] ?? '')) ?></div>
                            </div>
                        </div>
                        
                        <!-- Informasi Lokasi -->
                        <div class="detail-card">
                            <h3>Informasi Lokasi</h3>
                            <div class="detail-row">
                                <div class="detail-label">Kecamatan</div>
                                <div class="detail-value"><?= esc($detail_data['nama_kecamatan'] ?? '-') ?></div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Desa</div>
                                <div class="detail-value"><?= esc($detail_data['nama_desa'] ?? '-') ?></div>
                            </div>
                        </div>
                        
                        <!-- Informasi Layanan Spesifik -->
                        <div class="detail-card">
                            <h3>Informasi <?= getJenisLayanan($_GET['table']) ?></h3>
                            <?php if ($_GET['table'] === 'tb_kartukeluarga'): ?>
                                <div class="detail-row">
                                    <div class="detail-label">Nama Kepala Keluarga</div>
                                    <div class="detail-value"><?= esc($detail_data['nama_kepalaKeluarga'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Dusun/Alamat</div>
                                    <div class="detail-value"><?= esc($detail_data['dusun'] ?? '-') ?></div>
                                </div>
                                <?php if (!empty($detail_data['anggotaKeluarga'])): 
                                    $anggota = json_decode($detail_data['anggotaKeluarga'], true);
                                    if (is_array($anggota) && !empty($anggota)): ?>
                                    <div class="detail-row">
                                        <div class="detail-label">Anggota Keluarga</div>
                                        <div class="detail-value">
                                            <div style="max-height: 200px; overflow-y: auto; padding: 5px;">
                                                <?php foreach ($anggota as $index => $member): ?>
                                                    <div style="margin-bottom: 5px; padding-bottom: 5px; border-bottom: 1px dotted #ddd;">
                                                        <?= ($index + 1) ?>. <?= esc($member['nama'] ?? '') ?> 
                                                        (NIK: <?= esc($member['nik'] ?? '-') ?>)
                                                        - <?= esc($member['hubungan'] ?? '-') ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                            <?php elseif ($_GET['table'] === 'tb_akta_kelahiran'): ?>
                                <div class="detail-row">
                                    <div class="detail-label">Nama Bayi</div>
                                    <div class="detail-value"><?= esc($detail_data['nama_bayi'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Tanggal Lahir</div>
                                    <div class="detail-value"><?= formatDate($detail_data['tanggal_lahir'] ?? '') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Waktu Lahir</div>
                                    <div class="detail-value"><?= esc($detail_data['Waktu'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Tempat Lahir</div>
                                    <div class="detail-value"><?= esc($detail_data['tempat_lahir'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Jenis Kelamin</div>
                                    <div class="detail-value"><?= esc($detail_data['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Anak ke-</div>
                                    <div class="detail-value"><?= esc($detail_data['urutan_kelahiran'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Nama Ayah</div>
                                    <div class="detail-value"><?= esc($detail_data['nama_ayah'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">NIK Ayah</div>
                                    <div class="detail-value"><?= esc($detail_data['nik_ayah'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Nama Ibu</div>
                                    <div class="detail-value"><?= esc($detail_data['nama_ibu'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">NIK Ibu</div>
                                    <div class="detail-value"><?= esc($detail_data['nik_ibu'] ?? '-') ?></div>
                                </div>
                                
                                <!-- DATA SAKSI KELAHIRAN -->
                                <div class="detail-row">
                                    <div class="detail-label">Nama Saksi 1</div>
                                    <div class="detail-value"><?= esc($detail_data['nama_saksi1'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">NIK Saksi 1</div>
                                    <div class="detail-value"><?= esc($detail_data['nik_saksi1'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Nama Saksi 2</div>
                                    <div class="detail-value"><?= esc($detail_data['nama_saksi2'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">NIK Saksi 2</div>
                                    <div class="detail-value"><?= esc($detail_data['nik_saksi2'] ?? '-') ?></div>
                                </div>
                                
                            <?php elseif ($_GET['table'] === 'tb_akta_kematian'): ?>
                                <div class="detail-row">
                                    <div class="detail-label">Nama Yang Meninggal</div>
                                    <div class="detail-value"><?= esc(pickDetailValue($detail_data, ['Nama_meninggal', 'nama_meninggal'])) ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">NIK Yang Meninggal</div>
                                    <div class="detail-value"><?= esc(pickDetailValue($detail_data, ['Nik_meninggal', 'nik_meninggal'])) ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Tanggal Kematian</div>
                                    <div class="detail-value"><?= formatDate(pickDetailValue($detail_data, ['tanggal_kematian', 'Tanggal_kematian'], '')) ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Tempat Kematian</div>
                                    <div class="detail-value"><?= esc(pickDetailValue($detail_data, ['Tempat', 'tempat'])) ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Dusun</div>
                                    <div class="detail-value"><?= esc($detail_data['dusun'] ?? '-') ?></div>
                                </div>
                                
                                <!-- DATA ORANG TUA -->
                                <div class="detail-row">
                                    <div class="detail-label">Nama Ayah</div>
                                    <div class="detail-value"><?= esc(pickDetailValue($detail_data, ['Nama_Ayah', 'nama_ayah'])) ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">NIK Ayah</div>
                                    <div class="detail-value"><?= esc(pickDetailValue($detail_data, ['Nik_ayah', 'nik_ayah'])) ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Nama Ibu</div>
                                    <div class="detail-value"><?= esc(pickDetailValue($detail_data, ['Nama_Ibu', 'nama_ibu'])) ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">NIK Ibu</div>
                                    <div class="detail-value"><?= esc(pickDetailValue($detail_data, ['Nik_ibu', 'nik_ibu'])) ?></div>
                                </div>
                                
                                <!-- DATA SAKSI KEMATIAN -->
                                <div class="detail-row">
                                    <div class="detail-label">Nama Saksi 1</div>
                                    <div class="detail-value"><?= esc($detail_data['nama_saksi1'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">NIK Saksi 1</div>
                                    <div class="detail-value"><?= esc($detail_data['nik_saksi1'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Nama Saksi 2</div>
                                    <div class="detail-value"><?= esc($detail_data['nama_saksi2'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">NIK Saksi 2</div>
                                    <div class="detail-value"><?= esc($detail_data['nik_saksi2'] ?? '-') ?></div>
                                </div>
                                
                            <?php elseif ($_GET['table'] === 'tb_pindah_alamat'): ?>
                                <div class="detail-row">
                                    <div class="detail-label">Nama Kepala Keluarga</div>
                                    <div class="detail-value"><?= esc(pickDetailValue($detail_data, ['nama_kepalaKeluarga', 'nama_kepalakeluarga'])) ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Alamat Asal</div>
                                    <div class="detail-value"><?= esc($detail_data['alamat_asal'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Alamat Tujuan</div>
                                    <div class="detail-value"><?= esc($detail_data['alamat_tujuan'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Alasan Pindah</div>
                                    <div class="detail-value"><?= displayAlasanPindah($detail_data['alasan_pindah'] ?? '-') ?></div>
                                </div>
                                <?php if (!empty($detail_data['anggotaKeluarga'])): 
                                    $anggota_pindah_alamat = json_decode($detail_data['anggotaKeluarga'], true);
                                    if (is_array($anggota_pindah_alamat) && !empty($anggota_pindah_alamat)): ?>
                                    <div class="detail-row">
                                        <div class="detail-label">Anggota Keluarga yang Pindah</div>
                                        <div class="detail-value">
                                            <div style="max-height: 200px; overflow-y: auto; padding: 5px;">
                                                <?php foreach ($anggota_pindah_alamat as $index => $member): ?>
                                                    <div style="margin-bottom: 5px; padding-bottom: 5px; border-bottom: 1px dotted #ddd;">
                                                        <?= ($index + 1) ?>. <?= esc($member['nama'] ?? '') ?>
                                                        (NIK: <?= esc($member['nik'] ?? '-') ?>)
                                                        - <?= esc($member['hubungan'] ?? '-') ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                            <?php elseif ($_GET['table'] === 'tb_pindah_online'): ?>
                                <div class="detail-row">
                                    <div class="detail-label">Nama Kepala Keluarga</div>
                                    <div class="detail-value"><?= esc(pickDetailValue($detail_data, ['nama_kepalaKeluarga', 'nama_kepalakeluarga'])) ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Nomor KK</div>
                                    <div class="detail-value"><?= esc($detail_data['no_kk'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Alamat Asal (luar Gorontalo)</div>
                                    <div class="detail-value"><?= esc($detail_data['alamat_asal'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Alamat Tujuan</div>
                                    <div class="detail-value"><?= esc($detail_data['alamat_tujuan'] ?? '-') ?></div>
                                </div>
                                <div class="detail-row">
                                    <div class="detail-label">Alasan Pindah</div>
                                    <div class="detail-value"><?= displayAlasanPindah($detail_data['alasan_pindah'] ?? '-') ?></div>
                                </div>
                                <?php if (!empty($detail_data['anggotaKeluarga'])): 
                                    $anggota_pindah_online = json_decode($detail_data['anggotaKeluarga'], true);
                                    if (is_array($anggota_pindah_online) && !empty($anggota_pindah_online)): ?>
                                    <div class="detail-row">
                                        <div class="detail-label">Anggota Keluarga yang Pindah</div>
                                        <div class="detail-value">
                                            <div style="max-height: 200px; overflow-y: auto; padding: 5px;">
                                                <?php foreach ($anggota_pindah_online as $index => $member): ?>
                                                    <div style="margin-bottom: 5px; padding-bottom: 5px; border-bottom: 1px dotted #ddd;">
                                                        <?= ($index + 1) ?>. <?= esc($member['nama'] ?? '') ?>
                                                        (NIK: <?= esc($member['nik'] ?? '-') ?>)
                                                        - <?= esc($member['hubungan'] ?? '-') ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Keterangan -->
                        <?php if (!empty($detail_data['keterangan'])): ?>
                        <div class="detail-card">
                            <h3>Keterangan/Pesan dari Pemohon</h3>
                            <div class="detail-row">
                                <div class="detail-value"><?= nl2br(esc($detail_data['keterangan'])) ?></div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Alasan Penolakan -->
                        <?php if (!empty($detail_data['alasan'])): ?>
                        <div class="detail-card">
                            <h3>Alasan Penolakan</h3>
                            <div class="detail-row">
                                <div class="detail-value"><?= nl2br(esc($detail_data['alasan'])) ?></div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($detail_alasan_history)): ?>
                        <div class="detail-card">
                            <h3>Riwayat Alasan Penolakan</h3>
                            <?php foreach ($detail_alasan_history as $history_item): ?>
                            <div class="detail-row">
                                <div class="detail-value">
                                    <?= nl2br(esc($history_item['alasan'] ?? '-')) ?>
                                    <div style="margin-top:6px; font-size:12px; color:#6b7280;">
                                        <?= esc($history_item['created_at_formatted'] ?? '-') ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Dokumen yang Diupload -->
                    <?php if (!empty($detail_files)): ?>
                    <div class="dokumen-section">
                        <h3>Dokumen yang Diupload</h3>
                        <div class="dokumen-grid">
                            <?php 
                            $file_counter = 1;
                            foreach ($detail_files as $index => $file): 
                                $ext = strtolower(pathinfo($file['path'], PATHINFO_EXTENSION));
                                $is_previewable = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'gif']);
                                $icon = match($ext) {
                                    'pdf' => '',
                                    'jpg', 'jpeg', 'png', 'gif' => '🖼️',
                                    default => '📎'
                                };
                                
                                // Tentukan label berdasarkan tipe dokumen
                                $type_label = match($file['type'] ?? 'lainnya') {
                                    'formulir_f101' => 'Formulir F-1.01 Biodata Keluarga',
                                    'formulir_f103' => 'Formulir F-103 Pindah',
                                    'kk_lama_atau_surat_kehilangan' => 'KK Lama / Surat Kehilangan',
                                    'formulir' => 'Formulir F-2.01 Kelahiran',
                                    'surat_keterangan' => 'Surat Keterangan Lahir',
                                    'buku_nikah' => 'Buku Nikah/Akta Kawin',
                                    'kk_ktp_hilang' => 'KK/KTP/Surat Keterangan Hilang',
                                    'kk_ktp' => 'KK/KTP',
                                    'foto_pemohon' => 'Foto Pemohon Memegang Dokumen',
                                    'foto_pemohon_kk_ktp' => 'Foto Pemohon Memegang KK/KTP',
                                    'ktp' => 'KTP',
                                    'kk' => 'Kartu Keluarga',
                                    'surat_kematian' => 'Surat Kematian',
                                    'akta_kelahiran' => 'Surat Kelahiran',
                                    'saksi' => 'Surat Saksi',
                                    'formulir_f201' => 'Formulir F-2.01 Kematian',
                                    'identitas_meninggal' => 'KK/KTP/Surat Kehilangan',
                                    'lainnya' => 'Dokumen Pendukung',
                                    default => ucwords(str_replace('_', ' ', $file['type'] ?? 'Dokumen'))
                                };
                                
                                $display_name = $file['original_name'] ?? 'Dokumen ' . $file_counter;
                                if (strlen($display_name) > 25) {
                                    $display_name = substr($display_name, 0, 22) . '...';
                                }
                                
                                $file_info = '';
                                if (isset($file['size'])) {
                                    $file_size = formatFileSize($file['size']);
                                    $file_info = " ({$file_size})";
                                }
                            ?>
                            <div class="dokumen-card" onclick="previewDokumen('<?= esc($file['path']) ?>', '<?= $ext ?>')">
                                <div class="dokumen-icon"><?= $icon ?></div>
                                <div class="dokumen-name" title="<?= esc($file['original_name'] ?? $display_name) ?>">
                                    <?= esc($display_name) ?>
                                </div>
                                <div class="dokumen-type">
                                    <?= esc($type_label) ?><?= $file_info ?>
                                </div>
                                <div class="dokumen-actions">
                                    <?php if ($is_previewable): ?>
                                    <button class="btn-preview" onclick="event.stopPropagation(); previewDokumen('<?= esc($file['path']) ?>', '<?= $ext ?>')">
                                        Preview
                                    </button>
                                    <?php endif; ?>
                                    <a href="<?= esc($file['download_url'] ?? '') ?>" class="btn-download" onclick="event.stopPropagation()">
                                        Download
                                    </a>
                                </div>
                            </div>
                            <?php 
                            $file_counter++;
                            endforeach; ?>
                        </div>
                        
                        <!-- Info debug -->
                        <div style="margin-top: 15px; padding: 10px; background: #f8f9fa; border-radius: 5px; font-size: 12px; color: #666;">
                            <strong>Info:</strong> Total <?= count($detail_files) ?> dokumen ditemukan.
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="dokumen-section">
                        <h3>Dokumen yang Diupload</h3>
                        <p style="color: #666; font-style: italic;">Tidak ada dokumen yang ditemukan atau data dokumen kosong.</p>
                    </div>
                    <?php endif; ?>

                    <div class="dokumen-section">
                        <?php if (dokumen_hasil_is_enabled()): ?>
                        <h3>Dokumen Hasil Proses</h3>
                        <?php if (!empty($detail_dokumen_hasil)): ?>
                        <div class="dokumen-grid">
                            <?php foreach ($detail_dokumen_hasil as $hasil_index => $hasil): ?>
                            <div class="dokumen-card">
                                <div class="dokumen-icon">
                                    <i class="fas fa-file-pdf"></i>
                                </div>
                                <div class="dokumen-info">
                                    <h4><?= esc($hasil['original_name'] ?? ('Dokumen Hasil ' . ($hasil_index + 1))) ?></h4>
                                    <p>
                                        PDF
                                        <?php if (!empty($hasil['file_size'])): ?>
                                            - <?= number_format(((int)$hasil['file_size']) / 1024, 1) ?> KB
                                        <?php endif; ?>
                                    </p>
                                    <?php if (!empty($hasil['uploaded_at'])): ?>
                                        <p>Upload: <?= esc(formatDate($hasil['uploaded_at'])) ?></p>
                                    <?php endif; ?>
                                </div>
                                <div class="dokumen-actions">
                                    <a href="<?= esc($hasil['download_url'] ?? ('../download_dokumen_hasil.php?id=' . (int)($hasil['id'] ?? 0))) ?>" class="btn-download" onclick="event.stopPropagation()">
                                        <i class="fas fa-download"></i> Download
                                    </a>
                                    <form method="POST" class="delete-dokumen-hasil-form" style="display:inline;" onsubmit="return confirm('Hapus dokumen hasil ini?');">
                                        <?= csrf_input(); ?>
                                        <input type="hidden" name="action" value="delete_dokumen_hasil">
                                        <input type="hidden" name="dokumen_id" value="<?= (int)($hasil['id'] ?? 0) ?>">
                                        <input type="hidden" name="table" value="<?= esc($detail_table) ?>">
                                        <input type="hidden" name="permohonan_id" value="<?= (int)$detail_data['id'] ?>">
                                        <button type="submit" class="btn-download" style="background:#dc3545;" onclick="event.stopPropagation()">
                                            <i class="fas fa-trash"></i> Hapus
                                        </button>
                                    </form>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <p style="color: #666; font-style: italic;">Belum ada dokumen hasil proses yang diupload operator.</p>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    
                    <div class="dokumen-section">
                        <h3>Komentar / Klarifikasi Pemohon</h3>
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
                                <input type="hidden" name="table" value="<?= esc($detail_table) ?>">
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
                                pollUrl.searchParams.set('table', '<?= esc($detail_table) ?>');
                                let lastCommentId = <?= !empty($detail_komentar_permohonan) ? (int)($detail_komentar_permohonan[array_key_last($detail_komentar_permohonan)]['id'] ?? 0) : 0 ?>;

                                const escapeComment = (value) => String(value ?? '')
                                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                                    .replace(/"/g, '&quot;').replace(/'/g, '&#039;');

                                const pollComments = () => {
                                    if (document.hidden) return;
                                    fetch(pollUrl.toString(), {
                                        headers: { 'Accept': 'application/json' },
                                        credentials: 'same-origin',
                                        cache: 'no-store'
                                    })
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

                    <!-- Form Update Status -->
                    <div class="status-form-container">
                        <h3>Ubah Status Pengajuan</h3>
                        <form method="POST" class="status-form" enctype="multipart/form-data">
                            <?= csrf_input(); ?>
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="table" value="<?= esc($_GET['table']) ?>">
                            <input type="hidden" name="id" value="<?= $detail_data['id'] ?>">
                            <select name="status" class="status-select" onchange="toggleAlasan(this)">
                                <option value="diajukan" <?= ($detail_data['status'] ?? '') === 'diajukan' ? 'selected' : '' ?>>Diajukan</option>
                                <option value="diproses" <?= ($detail_data['status'] ?? '') === 'diproses' ? 'selected' : '' ?>>Diproses</option>
                                <option value="selesai" <?= ($detail_data['status'] ?? '') === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                                <option value="ditolak" <?= ($detail_data['status'] ?? '') === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                            </select>
                            <textarea name="alasan" placeholder="Tuliskan alasan/catatan status (wajib untuk Diproses, Selesai, atau Ditolak)..." rows="3"><?= esc($detail_data['alasan'] ?? '') ?></textarea>
                            <?php if (dokumen_hasil_is_enabled()): ?>
                            <div class="dokumen-hasil-upload" data-dokumen-hasil-upload style="display:none; margin-top: 12px;">
                                <label for="dokumen_hasil" style="display:block; font-weight:600; margin-bottom:6px;">Upload Dokumen Hasil (PDF)</label>
                                <input type="file" id="dokumen_hasil" name="dokumen_hasil[]" accept="application/pdf,.pdf" multiple>
                                <small style="display:block; color:#666; margin-top:6px;">Bisa upload lebih dari 1 file. Hanya PDF, maksimal 1MB per file.</small>
                            </div>
                            <?php endif; ?>
                            <button type="submit" class="update-btn">Update Status</button>
                        </form>
                    </div>
                </div>
                
            <?php else: ?>
                <!-- Halaman Utama (Daftar Pengajuan) -->
                <!-- Wilayah Tugas Info -->
                <div class="wilayah-info">
                    <div class="wilayah-icon">📍</div>
                    <div class="wilayah-text">
                        <h4>Wilayah Tugas Anda</h4>
                        <p><?= esc($wilayah_tugas) ?></p>
                    </div>
                </div>

                <!-- Statistik Cards -->
                <div class="stats-cards">
                    <div class="stat-card total">
                        <h3>Total Pengajuan</h3>
                        <div class="count"><?= $stats['total'] ?></div>
                    </div>
                    <div class="stat-card diajukan">
                        <h3>Diajukan</h3>
                        <div class="count"><?= $stats['diajukan'] ?></div>
                    </div>
                    <div class="stat-card diproses">
                        <h3>Sedang Diproses</h3>
                        <div class="count"><?= $stats['diproses'] ?></div>
                    </div>
                    <div class="stat-card selesai">
                        <h3>Selesai</h3>
                        <div class="count"><?= $stats['selesai'] ?></div>
                    </div>
                    <div class="stat-card ditolak">
                        <h3>Ditolak</h3>
                        <div class="count"><?= $stats['ditolak'] ?></div>
                    </div>
                </div>

                <!-- Filter Section -->
                <div class="filter-section">
                    <h3>Filter Pengajuan</h3>
                    <form method="GET" class="filters">
                            <input type="hidden" name="page" value="1">
                        <div class="filter-group">
                            <label for="search_nama">Cari Nama</label>
                            <input
                                type="text"
                                name="search_nama"
                                id="search_nama"
                                value="<?= esc($_GET['search_nama'] ?? '') ?>"
                                placeholder="Nama pemohon atau judul"
                            >
                        </div>
                        <div class="filter-group">
                            <label for="type">Jenis Layanan</label>
                            <select name="type" id="type">
                                <option value="">Semua Jenis</option>
                                <option value="Kartu Keluarga" <?= ($_GET['type'] ?? '') === 'Kartu Keluarga' ? 'selected' : '' ?>>Kartu Keluarga</option>
                                <option value="Akta Kelahiran" <?= ($_GET['type'] ?? '') === 'Akta Kelahiran' ? 'selected' : '' ?>>Akta Kelahiran</option>
                                <option value="Akta Kematian" <?= ($_GET['type'] ?? '') === 'Akta Kematian' ? 'selected' : '' ?>>Akta Kematian</option>
                                <option value="Pindah Alamat" <?= ($_GET['type'] ?? '') === 'Pindah Alamat' ? 'selected' : '' ?>>Pindah Alamat</option>
                                <option value="Pindah Masuk" <?= ($_GET['type'] ?? '') === 'Pindah Masuk' ? 'selected' : '' ?>>Pindah Masuk</option>
                            </select>
                        </div>

                        <div class="filter-group">
                            <label for="kecamatan">Kecamatan</label>
                            <select name="kecamatan" id="kecamatan">
                                <option value="">Semua Kecamatan</option>
                                <?php foreach (array_unique($allowed_kecamatan_names) as $nama_kecamatan): ?>
                                    <option value="<?= esc($nama_kecamatan) ?>" <?= ($_GET['kecamatan'] ?? '') === $nama_kecamatan ? 'selected' : '' ?>>
                                        <?= esc($nama_kecamatan) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label for="status">Status</label>
                            <select name="status" id="status">
                                <option value="">Semua Status</option>
                                <option value="diajukan" <?= ($_GET['status'] ?? '') === 'diajukan' ? 'selected' : '' ?>>Diajukan</option>
                                <option value="diproses" <?= ($_GET['status'] ?? '') === 'diproses' ? 'selected' : '' ?>>Diproses</option>
                                <option value="selesai" <?= ($_GET['status'] ?? '') === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                                <option value="ditolak" <?= ($_GET['status'] ?? '') === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                            </select>
                        </div>
                        
                        <button type="submit" class="btn-filter">Terapkan Filter</button>
                        <a href="proses_pengajuan.php" class="btn-reset">Reset Filter</a>
                    </form>
                </div>

                <!-- Tabel Pengajuan -->
                <div class="table-section">
                    <h2>
                        Daftar Pengajuan untuk Diproses
                        <span class="table-count">Total: <?= $total_submissions ?> data | Halaman <?= $current_page ?> dari <?= $total_pages ?></span>
                    </h2>
                    
                    <?php if (empty($submissions)): ?>
                        <div class="empty-state">
                            <i>📭</i>
                            <h4>Tidak ada pengajuan ditemukan</h4>
                            <p>Tidak ada permohonan dari wilayah tugas Anda dengan filter yang dipilih.</p>
                        </div>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Tanggal</th>
                                    <th>Jenis Layanan</th>
                                    <th>Nama Pemohon</th>
                                    <th>Judul</th>
                                    <th>Kecamatan</th>
                                    <th>Desa</th>
                                    <th>Status Saat Ini</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="tabel-permohonan-konten">
                                <?php 
                                $no = ($current_page - 1) * $per_page + 1;
                                foreach ($submissions as $row): 
                                    $jenis_class = match($row['jenis']) {
                                        'Kartu Keluarga' => 'jenis-kk',
                                        'Akta Kelahiran' => 'jenis-akta-lahir',
                                        'Akta Kematian' => 'jenis-akta-mati',
                                        'Pindah Alamat' => 'jenis-pindah-alamat',
                                        'Pindah Masuk' => 'jenis-pindah-masuk',
                                        default => ''
                                    };
                                ?>
                                    <tr>
                                        <td><?= $no++ ?></td>
                                        <td>
                                            <div>
                                                <small>Pengajuan:</small> <?= formatDate($row['created_at'] ?? '') ?><br>
                                                <small>Update:</small> <?= formatDate($row['updated_at'] ?? '') ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="jenis-badge <?= $jenis_class ?>">
                                                <?= esc($row['jenis']) ?>
                                            </span>
                                        </td>
                                        <td><?= esc($row['nama_user'] ?? '-') ?></td>
                                        <td><?= esc($row['title'] ?? '-') ?></td>
                                        <td><?= esc($row['nama_kecamatan'] ?? '-') ?></td>
                                        <td><?= esc($row['nama_desa'] ?? '-') ?></td>
                                        <td>
                                            <?php
                                            $status = strtolower($row['status']);
                                            $badge_class = match($status) {
                                                'selesai', 'disetujui' => 'status-selesai',
                                                'ditolak' => 'status-ditolak',
                                                'diproses' => 'status-diproses',
                                                default => 'status-diajukan'
                                            };
                                            ?>
                                            <span class="status-badge <?= $badge_class ?>">
                                                <?= ucfirst($row['status']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="?detail_id=<?= $row['id'] ?>&table=<?= $row['table_name'] ?>&page=<?= $current_page ?>&type=<?= urlencode($_GET['type'] ?? '') ?>&status=<?= urlencode($_GET['status'] ?? '') ?>&kecamatan=<?= urlencode($_GET['kecamatan'] ?? '') ?>&search_nama=<?= urlencode($_GET['search_nama'] ?? '') ?>" class="btn-detail">Detail</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <!-- Pagination -->
                        <?php if ($total_pages > 1): ?>
                        <div class="pagination">
                            <div class="pagination-info">
                                Menampilkan <?= count($submissions) ?> dari <?= $total_submissions ?> data
                                (Halaman <?= $current_page ?> dari <?= $total_pages ?>)
                            </div>
                            <div class="pagination-links">
                                <?php 
                                // Tombol Previous
                                if ($current_page > 1): 
                                    $prev_params = http_build_query(array_merge($_GET, ['page' => $current_page - 1]));
                                ?>
                                    <a href="?<?= $prev_params ?>" class="pagination-link">← Prev</a>
                                <?php else: ?>
                                    <span class="pagination-link disabled">← Prev</span>
                                <?php endif; ?>
                                
                                <?php 
                                // Tampilkan 5 halaman di sekitar current page
                                $start_page = max(1, $current_page - 2);
                                $end_page = min($total_pages, $current_page + 2);
                                
                                // Jika di awal, tambah halaman di akhir
                                if ($start_page == 1) {
                                    $end_page = min($total_pages, $start_page + 4);
                                }
                                
                                // Jika di akhir, tambah halaman di awal
                                if ($end_page == $total_pages) {
                                    $start_page = max(1, $end_page - 4);
                                }
                                
                                // Tampilkan halaman pertama jika tidak termasuk
                                if ($start_page > 1): 
                                    $first_params = http_build_query(array_merge($_GET, ['page' => 1]));
                                ?>
                                    <a href="?<?= $first_params ?>" class="pagination-link">1</a>
                                    <?php if ($start_page > 2): ?>
                                        <span class="pagination-link disabled">...</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                                <?php for ($i = $start_page; $i <= $end_page; $i++): 
                                    $page_params = http_build_query(array_merge($_GET, ['page' => $i]));
                                ?>
                                    <a href="?<?= $page_params ?>" class="pagination-link <?= $i == $current_page ? 'active' : '' ?>">
                                        <?= $i ?>
                                    </a>
                                <?php endfor; ?>
                                
                                <?php 
                                // Tampilkan halaman terakhir jika tidak termasuk
                                if ($end_page < $total_pages): 
                                    $last_params = http_build_query(array_merge($_GET, ['page' => $total_pages]));
                                ?>
                                    <?php if ($end_page < $total_pages - 1): ?>
                                        <span class="pagination-link disabled">...</span>
                                    <?php endif; ?>
                                    <a href="?<?= $last_params ?>" class="pagination-link"><?= $total_pages ?></a>
                                <?php endif; ?>
                                
                                <?php 
                                // Tombol Next
                                if ($current_page < $total_pages): 
                                    $next_params = http_build_query(array_merge($_GET, ['page' => $current_page + 1]));
                                ?>
                                    <a href="?<?= $next_params ?>" class="pagination-link">Next →</a>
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
    const form = select.closest('form');
    const textarea = form ? form.querySelector('textarea[name="alasan"]') : select.parentElement.querySelector('textarea[name="alasan"]');
    if (textarea) {
        const wajibAlasan = ['diproses', 'selesai', 'ditolak'].includes(select.value);
        textarea.style.display = wajibAlasan ? 'block' : 'none';
        textarea.required = wajibAlasan;
        if (!wajibAlasan) {
            textarea.value = '';
        }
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

    // Defensive fallback: pastikan csrf_token selalu ikut saat submit update status.
    const statusForms = document.querySelectorAll('form.status-form[method="POST"], form.status-form[method="post"]');
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    statusForms.forEach(form => {
        let csrfInput = form.querySelector('input[name="csrf_token"]');
        if (!csrfInput) {
            csrfInput = document.createElement('input');
            csrfInput.type = 'hidden';
            csrfInput.name = 'csrf_token';
            form.appendChild(csrfInput);
        }

        if (csrfToken) {
            csrfInput.value = csrfToken;
        }

        form.addEventListener('submit', async function(event) {
            event.preventDefault();

            try {
                const csrfUrl = new URL(window.location.href);
                csrfUrl.searchParams.set('csrf_refresh', '1');

                const response = await fetch(csrfUrl.toString(), {
                    method: 'GET',
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store'
                });
                const data = await response.json();

                if (data && data.success && data.csrf_token) {
                    csrfInput.value = data.csrf_token;
                }
            } catch (err) {
                // Fallback ke token yang sudah ada di form.
            }

            form.submit();
        });
    });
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
<script src="/assets/js/stable-upload.js?v=20260821-2"></script>
<script src="../assets/js/operator_document_preview.js?v=20260824-5"></script>
</body>
</html>
