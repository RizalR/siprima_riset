<?php
require_once '../error_handler.php';
// **CEK JIKA USER ADALAH OPERATOR KUA, REDIRECT KE KUA DASHBOARD**
if (isset($_SESSION['id_kua']) && !empty($_SESSION['id_kua']) && 
    isset($_SESSION['role']) && $_SESSION['role'] === 'operator') {
    
    error_log("⚠️ Operator KUA trying to access general dashboard, redirecting to KUA dashboard...");
    error_log("   User ID: " . $_SESSION['id_user']);
    error_log("   KUA ID: " . $_SESSION['id_kua']);
    
    // Redirect ke dashboard operator KUA
    header('Location: ../user_kua/kua_dashboard_operator.php');
    exit;
}

// Lanjutkan dengan kode existing Anda
error_log('Request: ' . siprima_request_id());

include '../../app/middleware/operator_only.php';
include '../../app/config/koneksi.php';

// === Tentukan kecamatan tugas operator berdasarkan session array ===
$allowed_kecamatan_ids = $_SESSION['kecamatan_tugas'] ?? []; // Array ID kecamatan
$allowed_kecamatan_names = $_SESSION['kecamatan_nama'] ?? []; // Array nama kecamatan

// Ambil semua kecamatan dari database untuk operator yang bertugas di semua kecamatan
$all_kecamatan_names = [];
$all_kecamatan_ids = [];

if (empty($allowed_kecamatan_ids) || in_array('semua', $allowed_kecamatan_ids) || strtolower(trim($_SESSION['kecamatan_tugas_str'] ?? '')) === 'semua') {
    // Operator dengan semua kecamatan - ambil semua kecamatan dari database
    $kec_query = $koneksi->query("SELECT id, nama_kecamatan FROM tb_kecamatan ORDER BY nama_kecamatan");
    if ($kec_query) {
        while ($row = $kec_query->fetch_assoc()) {
            $all_kecamatan_ids[] = $row['id'];
            $all_kecamatan_names[] = $row['nama_kecamatan'];
        }
    }
    $allowed_kecamatan_ids = $all_kecamatan_ids;
    $allowed_kecamatan_names = $all_kecamatan_names;
}

// Fungsi helper untuk escape output
function esc($string) {
    return htmlspecialchars($string ?? '-', ENT_QUOTES, 'UTF-8');
}

// Flash messages
$flash_success = $_SESSION['success_message'] ?? null;
$flash_error = $_SESSION['error_message'] ?? null;

// Clear flash messages
unset($_SESSION['success_message'], $_SESSION['error_message']);

// === Hitung statistik berdasarkan kecamatan tugas ===
$stats = [
    'total' => 0,
    'diajukan' => 0,
    'diproses' => 0,
    'selesai' => 0,
    'ditolak' => 0
];
// Cetak KTP-el dan KIA dihitung di blok sendiri, tidak masuk kartu utama permohonan dokumen
// (daftar "Pengajuan Terbaru" tetap memuatnya).
$stats_ktp = $stats;
$stats_kia = $stats;


// Daftar tabel dan field yang akan diproses - DITAMBAHKAN TABEL LAPORAN PERISTIWA
$tables = [
    'tb_kartukeluarga' => [
        'nama_field' => 'nama_kepalaKeluarga', 
        'jenis' => 'Kartu Keluarga',
        'nama_field_display' => 'nama_kepalaKeluarga',
        'exclude_rs_puskes' => false
    ],
    'tb_akta_kelahiran' => [
        'nama_field' => 'nama_bayi', 
        'jenis' => 'Akta Kelahiran',
        'nama_field_display' => 'nama_bayi',
        'exclude_rs_puskes' => true
    ],
    'tb_akta_kematian' => [
        'nama_field' => 'Nama_meninggal', 
        'jenis' => 'Akta Kematian',
        'nama_field_display' => 'Nama_meninggal',
        'exclude_rs_puskes' => true
    ],
    'tb_pindah_alamat' => [
        'nama_field' => 'nama_kepalaKeluarga', 
        'jenis' => 'Pindah Alamat',
        'nama_field_display' => 'nama_kepalaKeluarga',
        'exclude_rs_puskes' => false
    ],
    'tb_pindah_online' => [
        'nama_field' => 'nama_kepalaKeluarga', 
        'jenis' => 'Pindah Masuk',
        'nama_field_display' => 'nama_kepalaKeluarga',
        'exclude_rs_puskes' => false
    ],
    'tb_cetak_ktp' => [
        'nama_field' => 'nama_pemilik',
        'jenis' => 'Cetak KTP-el',
        'nama_field_display' => 'nama_pemilik',
        'exclude_rs_puskes' => false
    ],
    'tb_kia' => [
        'nama_field' => 'nama_pemohon',
        'jenis' => 'KIA',
        'nama_field_display' => 'nama_pemohon',
        'exclude_rs_puskes' => false
    ]
];

foreach ($tables as $tbl => $info) {
    try {
        $check = $koneksi->query("SHOW TABLES LIKE '" . $koneksi->real_escape_string($tbl) . "'");
        
        if ($check && $check->num_rows > 0) {
            // Query dengan filter kecamatan jika ada
            $query = "SELECT 
                        COUNT(*) AS total,
                        SUM(CASE WHEN status = 'diajukan' THEN 1 ELSE 0 END) AS diajukan,
                        SUM(CASE WHEN status = 'diproses' THEN 1 ELSE 0 END) AS diproses,
                        SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) AS selesai,
                        SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) AS ditolak
                      FROM `$tbl` WHERE 1=1";
            
            // Tambahkan kondisi untuk mengecualikan data yang memiliki id_rs atau id_puskes
            if ($info['exclude_rs_puskes']) {
                $query .= " AND (id_rs IS NULL OR id_rs = 0 OR id_rs = '') 
                           AND (id_puskes IS NULL OR id_puskes = 0 OR id_puskes = '')";
            }
            
            // Tambahkan filter kecamatan jika operator tidak memiliki semua kecamatan
            if (!empty($allowed_kecamatan_names)) {
                if (count($allowed_kecamatan_names) < 20) {
                    $placeholders = implode(',', array_fill(0, count($allowed_kecamatan_names), '?'));
                    $query .= " AND nama_kecamatan IN ($placeholders)";
                    
                    $stmt = $koneksi->prepare($query);
                    if ($stmt) {
                        $types = str_repeat('s', count($allowed_kecamatan_names));
                        $values = $allowed_kecamatan_names;
                        $stmt->bind_param($types, ...$values);
                        $stmt->execute();
                        $result = $stmt->get_result();
                    }
                } else {
                    $stmt = $koneksi->prepare($query);
                    if ($stmt) {
                        $stmt->execute();
                        $result = $stmt->get_result();
                    }
                }
            } else {
                $query .= " AND 1=0";
                $stmt = $koneksi->prepare($query);
                if ($stmt) {
                    $stmt->execute();
                    $result = $stmt->get_result();
                }
            }
            
            if (isset($stmt) && $stmt) {
                if ($row = $result->fetch_assoc()) {
                    $total_jenis = (int)($row['total'] ?? 0);
                    
                    $hitung = array_map('intval', array_intersect_key($row, $stats));
                    if ($tbl === 'tb_cetak_ktp') {
                        $stats_ktp = array_merge($stats_ktp, $hitung);
                    } elseif ($tbl === 'tb_kia') {
                        $stats_kia = array_merge($stats_kia, $hitung);
                    } else {
                        foreach ($hitung as $kunci => $jumlah) $stats[$kunci] += $jumlah;
                    }
                    
                    $per_jenis[$info['jenis']] = $total_jenis;
                    // Update statistik per jenis
                    if (isset($jenis_stats[$info['jenis']])) {
                        $jenis_stats[$info['jenis']]['total'] = $total_jenis;
                    }
                }
                $stmt->close();
            }
        }
        if (isset($check)) $check->close();
    } catch (Exception $e) {
        error_log("Error counting stats for table $tbl: " . $e->getMessage());
    }
}

// Konsultasi Data (menu khusus operator kecamatan): statistik dari helper yang sama dengan menu Konsultasi Data.
$stats_konsultasi = null;
if (($_SESSION['operator_type'] ?? '') === 'kecamatan') {
    require_once __DIR__ . '/../functions/konsultasi_data.php';
    $stats_konsultasi = kd_operator_list($koneksi, kd_operator_kecamatan_ids(), '', '', 1, 1)['stats'];
    // SIP MANTAP (laporan warga rentan), juga khusus operator kecamatan.
    require_once __DIR__ . '/../functions/sip_mantap.php';
    $stats_sip_mantap = sm_operator_list($koneksi, kd_operator_kecamatan_ids(), '', '', '', 1, 1)['stats'];
}

// === Data grafik: tren pengajuan 6 bulan terakhir (query agregat kecil per tabel) ===
// Filter wilayah dan pengecualian RS/Puskesmas sama persis dengan query statistik di atas.
$tren = [];
$bulan_label = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime(date('Y-m-01') . " -$i month");
    $tren[date('Y-m', $ts)] = ['label' => $bulan_label[(int)date('n', $ts) - 1], 'jumlah' => 0];
}
$tren_mulai = array_key_first($tren) . '-01 00:00:00';
foreach ($tables as $tbl => $info) {
    $query = "SELECT DATE_FORMAT(created_at, '%Y-%m') AS bulan, COUNT(*) AS jumlah FROM `$tbl` WHERE created_at >= ?";
    $types = 's';
    $params = [$tren_mulai];
    if ($info['exclude_rs_puskes']) {
        $query .= " AND (id_rs IS NULL OR id_rs = 0 OR id_rs = '') AND (id_puskes IS NULL OR id_puskes = 0 OR id_puskes = '')";
    }
    if (empty($allowed_kecamatan_names)) {
        $query .= ' AND 1=0';
    } elseif (count($allowed_kecamatan_names) < 20) {
        $query .= ' AND nama_kecamatan IN (' . implode(',', array_fill(0, count($allowed_kecamatan_names), '?')) . ')';
        $types .= str_repeat('s', count($allowed_kecamatan_names));
        array_push($params, ...$allowed_kecamatan_names);
    }
    $stmt = $koneksi->prepare($query . ' GROUP BY bulan');
    if (!$stmt) continue; // tabel belum ada: dilewati seperti pada statistik
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if (isset($tren[$row['bulan']])) $tren[$row['bulan']]['jumlah'] += (int)$row['jumlah'];
    }
    $stmt->close();
}
$per_jenis = $per_jenis ?? [];
arsort($per_jenis);
// === Pagination Configuration ===
$limit = 10; // Jumlah data per halaman
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

// === Ambil SEMUA data terlebih dahulu untuk sorting dan pagination ===
$all_submissions = [];

foreach ($tables as $tbl => $info) {
    $check = $koneksi->query("SHOW TABLES LIKE '" . $koneksi->real_escape_string($tbl) . "'");
    if ($check && $check->num_rows > 0) {
        $nama_field_clean = str_replace(['`', '"', "'"], '', $info['nama_field']);
        
        $query = "SELECT t.id, t.created_at, t.status, t.dokumen, t.nama_kecamatan, t.nama_desa, 
                         t.{$nama_field_clean} AS nama_utama, u.nama AS nama_user,
                         u.email AS email_user, u.no_hp AS telp_user,
                         t.keterangan, t.alasan,
                         DATE_FORMAT(t.created_at, '%d %M %Y %H:%i') as formatted_date,
                         '{$info['jenis']}' AS jenis_layanan,
                         '{$tbl}' AS table_name
                  FROM `$tbl` t 
                  LEFT JOIN tb_users u ON t.id_user = u.id
                  WHERE t.status = 'diajukan'";
        
        if ($info['exclude_rs_puskes']) {
            $query .= " AND (t.id_rs IS NULL OR t.id_rs = 0 OR t.id_rs = '') 
                       AND (t.id_puskes IS NULL OR t.id_puskes = 0 OR t.id_puskes = '')";
        }
        
        if (!empty($allowed_kecamatan_names) && count($allowed_kecamatan_names) < 20) {
            $placeholders = implode(',', array_fill(0, count($allowed_kecamatan_names), '?'));
            $query .= " AND t.nama_kecamatan IN ($placeholders)";
        }
        
        $stmt = $koneksi->prepare($query);
        if ($stmt) {
            if (!empty($allowed_kecamatan_names) && count($allowed_kecamatan_names) < 20) {
                $types = str_repeat('s', count($allowed_kecamatan_names));
                $stmt->bind_param($types, ...$allowed_kecamatan_names);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            
            while ($r = $res->fetch_assoc()) {
                $all_submissions[] = $r;
            }
            $stmt->close();
        }
        $check->close();
    }
}

// === Urutkan SEMUA data berdasarkan created_at DESC (terbaru) ===
usort($all_submissions, function($a, $b) {
    return strtotime($b['created_at']) - strtotime($a['created_at']);
});

// === Hitung total data untuk pagination ===
$total_data = count($all_submissions);

// === Hitung total halaman ===
$total_pages = ceil($total_data / $limit);

// === Ambil data untuk halaman saat ini ===
$submissions = array_slice($all_submissions, $offset, $limit);

// Tentukan wilayah tugas untuk ditampilkan di header
if (empty($allowed_kecamatan_names)) {
    $wilayah_tugas = 'Belum ditugaskan ke kecamatan manapun';
} elseif (count($allowed_kecamatan_names) >= 20) {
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
    <title>Dashboard Operator</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Layout Structure */
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        }

        button {
            font-family: inherit;
        }

        .layout {
            display: flex;
            min-height: 100vh;
            background: #f5f7fa;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 250px;
            background: linear-gradient(180deg, #2c3e50 0%, #1a252f 100%);
            color: white;
            padding: 0;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            z-index: 1000;
            transition: transform 0.3s ease;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
        }

        .sidebar .logo {
            padding: 25px 20px;
            font-size: 22px;
            font-weight: 700;
            background: rgba(255, 255, 255, 0.1);
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            letter-spacing: 1px;
            color: #3498db;
        }

        .sidebar nav ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .sidebar nav ul li {
            padding: 0;
            margin: 0;
        }

        .sidebar nav ul li a,
        .sidebar nav ul li {
            display: block;
            padding: 15px 20px;
            color: #bdc3c7;
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
            font-size: 15px;
            cursor: pointer;
        }

        .sidebar nav ul li a:hover,
        .sidebar nav ul li:hover {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            border-left-color: #3498db;
            padding-left: 25px;
        }

        .sidebar nav ul li.active {
            background: rgba(52, 152, 219, 0.2);
            color: white;
            border-left-color: #3498db;
            font-weight: 600;
        }

        .sidebar nav ul li.active a {
            color: white;
        }

        .sidebar nav ul li#logoutBtn {
            margin-top: 20px;
            background: rgba(231, 76, 60, 0.1);
            border-left-color: #e74c3c;
        }

        .sidebar nav ul li#logoutBtn:hover {
            background: rgba(231, 76, 60, 0.3);
        }

        /* Menu Toggle Button */
        .menu-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            background: #3498db;
            color: white;
            padding: 10px 15px;
            border-radius: 5px;
            cursor: pointer;
            z-index: 1100;
            font-size: 20px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
        }

        /* Main Content */
        .main {
            flex: 1;
            margin-left: 250px;
            padding: 0;
            transition: margin-left 0.3s ease;
        }

        /* Header */
        .header {
            background: white;
            padding: 20px 30px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .left-header .title {
            font-size: 24px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .left-header .subtitle {
            font-size: 14px;
            color: #7f8c8d;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
            font-weight: 500;
            color: #2c3e50;
        }

        .user-info .logout {
            background: #e74c3c;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s ease;
        }

        .user-info .logout:hover {
            background: #c0392b;
        }

        /* Content Area */
        .content {
            padding: 30px;
            max-width: 1200px;
            margin: 0 auto;
        }

        /* Panel dasar */
        .panel {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            padding: 18px 20px;
            margin-bottom: 16px;
        }

        .panel-head {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            justify-content: space-between;
            gap: 4px 12px;
            margin-bottom: 14px;
        }

        .panel-head h2 {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            color: #1e293b;
        }

        .panel-head .sub {
            font-size: 13px;
            color: #64748b;
        }

        .link-buka {
            display: inline-block;
            padding: 14px 6px;
            margin: -14px -6px;
            font-size: 14px;
            font-weight: 600;
            color: #2373b5;
            text-decoration: none;
        }

        .link-buka:hover {
            text-decoration: underline;
        }

        .panel-grid,
        .chart-grid {
            display: grid;
            gap: 16px;
            margin-bottom: 16px;
        }

        .panel-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .panel-grid.single { grid-template-columns: 1fr; }
        .chart-grid { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); }
        .panel-grid .panel,
        .chart-grid .panel { margin-bottom: 0; }

        /* Ringkasan angka: ubin pastel per status (kontras teks >= 4.5:1) */
        .metrics {
            display: grid;
            grid-template-columns: repeat(var(--kolom, 5), minmax(0, 1fr));
            gap: 10px;
        }

        .metric {
            box-sizing: border-box;
            min-width: 0;
            padding: 12px 14px;
            border-radius: 10px;
            background: #f1f5f9;
            color: #334155;
        }

        .metric.total { background: #eaf4fc; color: #1f5f8b; }
        .metric.diajukan { background: #fef6e0; color: #8a5a00; }
        .metric.diproses { background: #f3effe; color: #5b3fb0; }
        .metric.selesai { background: #e8f8ee; color: #1b7a43; }
        .metric.ditolak { background: #fdecec; color: #b42318; }

        .metric-label {
            font-size: 13px;
            font-weight: 600;
        }

        .metric-value {
            margin-top: 4px;
            font-size: 28px;
            font-weight: 700;
            line-height: 1.2;
        }

        .metric-note {
            font-size: 12px;
        }

        /* Titik warna: legenda donut */
        .dot {
            flex: none;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #94a3b8;
        }

        .panel-grid .metrics { gap: 8px; }
        .panel-grid .metric { padding: 10px; }
        .panel-grid .metric-value { font-size: 24px; }
        .panel-grid .metric-note { font-size: 11px; }

        /* Grafik */
        .chart-bar,
        .chart-donut {
            display: block;
            width: 100%;
            height: auto;
        }

        .chart-bar .grid { stroke: #e2e8f0; stroke-width: 1; }
        .chart-bar .axis { fill: #94a3b8; font-size: 13px; }
        .chart-bar .val { fill: #475569; font-size: 13px; font-weight: 600; }
        .chart-bar .bar { fill: #a9d1ee; }
        .chart-bar .bar.now { fill: #3498db; }
        .chart-note { margin: 8px 0 0; font-size: 12px; color: #94a3b8; }

        .donut-wrap {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 14px 20px;
        }

        .chart-donut {
            flex: none;
            width: 150px;
            max-width: 100%;
        }

        .chart-donut .donut-total { fill: #1e293b; font-size: 7px; font-weight: 700; text-anchor: middle; }
        .chart-donut .donut-cap { fill: #94a3b8; font-size: 3px; text-anchor: middle; }

        .legend {
            flex: 1 1 140px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .legend li {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 4px 0;
            font-size: 13px;
            color: #475569;
        }

        .legend .nama { flex: 1; min-width: 0; }
        .legend .angka { font-weight: 700; color: #1e293b; }
        .legend .persen { min-width: 36px; text-align: right; color: #94a3b8; }

        .chart-empty {
            padding: 28px 0;
            text-align: center;
            font-size: 14px;
            color: #94a3b8;
        }

        /* Pengajuan terbaru */
        .count-pill {
            display: inline-block;
            margin-left: 6px;
            padding: 1px 10px;
            border-radius: 999px;
            background: #fef3c7;
            color: #92400e;
            font-size: 13px;
            font-weight: 700;
        }

        .table-wrap {
            overflow-x: auto;
        }

        .tabel-terbaru {
            width: 100%;
            border-collapse: collapse;
        }

        .tabel-terbaru th {
            padding: 10px 12px;
            text-align: left;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #64748b;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            white-space: nowrap;
        }

        .tabel-terbaru td {
            padding: 12px;
            font-size: 14px;
            color: #334155;
            vertical-align: middle;
            border-bottom: 1px solid #f1f5f9;
        }

        .tabel-terbaru tbody tr:hover { background: #f8fafc; }
        .tabel-terbaru .nama-pemohon { font-weight: 600; color: #1e293b; }
        .tabel-terbaru .aksi { text-align: right; white-space: nowrap; }

        .btn-proses {
            box-sizing: border-box;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            padding: 0 16px;
            border: 1px solid #2373b5;
            border-radius: 8px;
            background: #fff;
            color: #2373b5;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
        }

        .btn-proses:hover {
            background: #eef6fc;
        }

        /* Jenis layanan: pil lembut */
        .jenis-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .jenis-kk { background: #e8f6f3; color: #12806a; }
        .jenis-akta-lahir { background: #f4ecf7; color: #7d3c98; }
        .jenis-akta-mati { background: #fdf0e0; color: #b9570a; }
        .jenis-pindah-alamat { background: #e3f0fa; color: #21618c; }
        .jenis-pindah-masuk { background: #e1f6ec; color: #1e8449; }
        .jenis-ktp { background: #ede9fe; color: #5b21b6; }

        /* Pagination */
        .pagination {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 10px 16px;
            margin-top: 16px;
        }

        .pagination-info {
            color: #64748b;
            font-size: 13px;
        }

        .page-controls {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .page-numbers {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .pagination-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 40px;
            height: 40px;
            padding: 0 12px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #fff;
            color: #475569;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
        }

        .pagination-button:hover:not(.disabled) {
            background: #eef6fc;
            border-color: #9cc9ea;
            color: #2373b5;
        }

        .pagination-button.active {
            background: #2373b5;
            border-color: #2373b5;
            color: #fff;
            font-weight: 600;
        }

        .pagination-button.disabled {
            color: #cbd5e1;
            background: #f8fafc;
            cursor: not-allowed;
        }
        /* Toast Notifications */
        .toast {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
            padding: 15px 20px;
            border-radius: 8px;
            color: white;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            display: flex;
            align-items: center;
            gap: 10px;
            max-width: 400px;
            opacity: 0;
            transform: translateX(100px);
            transition: all 0.3s ease;
        }
        
        .toast.show {
            opacity: 1;
            transform: translateX(0);
        }
        
        .toast.success {
            background: #2ecc71;
        }
        
        .toast.error {
            background: #e74c3c;
        }
        
        .toast-icon {
            font-size: 20px;
        }
        
        /* Logout Modal (admin.css kosong: overlay didefinisikan di sini, sama dengan riwayat_operator.css) */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.7);
            justify-content: center;
            align-items: center;
            z-index: 9999;
        }

        .modal-overlay.show {
            display: flex;
        }

        .modal-box {
            box-sizing: border-box;
            width: 90%;
            padding: 30px;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
        }

        .modal-box h3 {
            margin: 0 0 15px;
            color: #2c3e50;
            font-size: 20px;
        }

        .modal-box p {
            margin: 0 0 25px;
            color: #555;
            line-height: 1.5;
        }

        .modal-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
        }

        .logout-modal .modal-box {
            max-width: 400px;
        }

        .btn-yes {
            background: #e74c3c;
            color: white;
            border: none;
            padding: 10px 25px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s ease;
        }

        .btn-yes:hover {
            background: #c0392b;
        }

        .btn-no {
            background: #95a5a6;
            color: white;
            border: none;
            padding: 10px 25px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s ease;
        }

        .btn-no:hover {
            background: #7f8c8d;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #7f8c8d;
        }
        
        .empty-state i {
            font-size: 48px;
            margin-bottom: 20px;
            color: #bdc3c7;
        }
        
        .empty-state h4 {
            margin: 0 0 10px 0;
            color: #2c3e50;
        }
        
        .empty-state p {
            margin: 0;
        }

        /* Responsive Design */
        @media (max-width: 900px) {
            .panel-grid,
            .chart-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .menu-toggle {
                display: block;
            }

            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.open {
                transform: translateX(0);
            }

            .main {
                margin-left: 0;
            }

            .sidebar.open + .main {
                margin-left: 250px;
            }

            .content {
                padding: 20px 16px;
            }

            .metrics,
            .panel-grid .metrics {
                grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
                gap: 8px;
            }

            .metric,
            .panel-grid .metric {
                padding: 10px 12px;
            }
        }

        @media (max-width: 640px) {
            /* Tabel pengajuan menjadi daftar kartu */
            .tabel-terbaru thead {
                display: none;
            }

            .tabel-terbaru,
            .tabel-terbaru tbody,
            .tabel-terbaru tr,
            .tabel-terbaru td {
                display: block;
                width: 100%;
            }

            .tabel-terbaru tr {
                box-sizing: border-box;
                margin-bottom: 10px;
                padding: 12px 14px;
                border: 1px solid #e2e8f0;
                border-radius: 12px;
                background: #fff;
            }

            .tabel-terbaru tbody tr:hover {
                background: #fff;
            }

            .tabel-terbaru td {
                display: flex;
                gap: 12px;
                padding: 4px 0;
                border: 0;
            }

            .tabel-terbaru td::before {
                content: attr(data-label);
                flex: none;
                width: 84px;
                font-size: 12px;
                color: #94a3b8;
            }

            .tabel-terbaru td.aksi {
                display: block;
                margin-top: 8px;
            }

            .tabel-terbaru td.aksi::before {
                content: none;
            }

            .btn-proses {
                width: 100%;
                min-height: 44px;
            }

            .pagination {
                justify-content: center;
            }

            .pagination-info {
                width: 100%;
                text-align: center;
            }
        }

        @media (max-width: 480px) {
            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
                padding: 20px;
            }

            .user-info {
                flex-direction: column;
                gap: 10px;
            }

            .metric-value {
                font-size: 24px;
            }

            .pagination-button {
                min-width: 36px;
                height: 40px;
                padding: 0 8px;
            }
        }
    </style>
    <link rel="stylesheet" href="css/operator_bersama.css?v=20261203-2">
</head>
<body>

<div class="layout">
    <?php $operatorHalamanAktif = 'dashboard'; include __DIR__ . '/operator_sidebar.php'; ?>

    <div class="menu-toggle">☰</div>

    <main class="main">
        <header class="header">
            <div class="left-header">
                <div class="title">Dashboard Operator</div>
                <div class="subtitle">Wilayah Tugas: <?= esc($wilayah_tugas) ?></div>
            </div>
            <div class="user-info">
                Hai, <?= esc($_SESSION['nama']) ?>
                <?php include __DIR__ . '/notification_widget.php'; ?>
                <button class="logout" id="logoutBtn2">Logout</button>
            </div>
        </header>

        <section class="content">
            <!-- Flash Messages -->
            <?php if ($flash_success): ?>
                <div class="toast success" id="successToast">
                    <span class="toast-icon">✓</span>
                    <span><?= esc($flash_success) ?></span>
                </div>
                <script>
                    setTimeout(() => {
                        const toast = document.getElementById('successToast');
                        toast.classList.add('show');
                        setTimeout(() => toast.classList.remove('show'), 4000);
                    }, 100);
                </script>
            <?php endif; ?>

            <?php if ($flash_error): ?>
                <div class="toast error" id="errorToast">
                    <span class="toast-icon">!</span>
                    <span><?= esc($flash_error) ?></span>
                </div>
                <script>
                    setTimeout(() => {
                        const toast = document.getElementById('errorToast');
                        toast.classList.add('show');
                        setTimeout(() => toast.classList.remove('show'), 5000);
                    }, 100);
                </script>
            <?php endif; ?>

            <!-- Ringkasan permohonan dokumen (tanpa Cetak KTP-el & Konsultasi Data) -->
            <div class="panel">
                <div class="panel-head">
                    <h2>Permohonan Dokumen</h2>
                </div>
                <div class="metrics" style="--kolom:5">
                    <div class="metric total">
                        <div class="metric-label">Total</div>
                        <div class="metric-value"><?= $stats['total'] ?></div>
                        <div class="metric-note"><?= count(array_diff_key($tables, ['tb_cetak_ktp' => true, 'tb_kia' => true])) ?> jenis layanan</div>
                    </div>
                    <div class="metric diajukan">
                        <div class="metric-label">Diajukan</div>
                        <div class="metric-value"><?= $stats['diajukan'] ?></div>
                    </div>
                    <div class="metric diproses">
                        <div class="metric-label">Diproses</div>
                        <div class="metric-value"><?= $stats['diproses'] ?></div>
                    </div>
                    <div class="metric selesai">
                        <div class="metric-label">Selesai</div>
                        <div class="metric-value"><?= $stats['selesai'] ?></div>
                    </div>
                    <div class="metric ditolak">
                        <div class="metric-label">Ditolak</div>
                        <div class="metric-value"><?= $stats['ditolak'] ?></div>
                    </div>
                </div>
            </div>

            <!-- Cetak KTP-el dan KIA (dihitung terpisah) serta Konsultasi Data (hanya operator kecamatan) -->
            <div class="panel-grid">
                <div class="panel">
                    <div class="panel-head">
                        <h2>Cetak KTP-el</h2>
                        <a href="proses_cetak_ktp.php" class="link-buka">Buka &rarr;</a>
                    </div>
                    <div class="metrics" style="--kolom:5">
                        <div class="metric total"><div class="metric-label">Total</div><div class="metric-value"><?= (int)$stats_ktp['total'] ?></div></div>
                        <div class="metric diajukan"><div class="metric-label">Diajukan</div><div class="metric-value"><?= (int)$stats_ktp['diajukan'] ?></div></div>
                        <div class="metric diproses"><div class="metric-label">Diproses</div><div class="metric-value"><?= (int)$stats_ktp['diproses'] ?></div></div>
                        <div class="metric selesai"><div class="metric-label">Selesai</div><div class="metric-value"><?= (int)$stats_ktp['selesai'] ?></div><div class="metric-note">Siap diambil</div></div>
                        <div class="metric ditolak"><div class="metric-label">Ditolak</div><div class="metric-value"><?= (int)$stats_ktp['ditolak'] ?></div></div>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-head">
                        <h2>KIA</h2>
                        <a href="proses_kia.php" class="link-buka">Buka &rarr;</a>
                    </div>
                    <div class="metrics" style="--kolom:5">
                        <div class="metric total"><div class="metric-label">Total</div><div class="metric-value"><?= (int)$stats_kia['total'] ?></div></div>
                        <div class="metric diajukan"><div class="metric-label">Diajukan</div><div class="metric-value"><?= (int)$stats_kia['diajukan'] ?></div></div>
                        <div class="metric diproses"><div class="metric-label">Diproses</div><div class="metric-value"><?= (int)$stats_kia['diproses'] ?></div></div>
                        <div class="metric selesai"><div class="metric-label">Selesai</div><div class="metric-value"><?= (int)$stats_kia['selesai'] ?></div><div class="metric-note">Siap diambil</div></div>
                        <div class="metric ditolak"><div class="metric-label">Ditolak</div><div class="metric-value"><?= (int)$stats_kia['ditolak'] ?></div></div>
                    </div>
                </div>

                <?php if ($stats_konsultasi !== null): ?>
                <div class="panel">
                    <div class="panel-head">
                        <h2>Konsultasi Data</h2>
                        <a href="proses_konsultasi_data.php" class="link-buka">Buka &rarr;</a>
                    </div>
                    <div class="metrics" style="--kolom:4">
                        <div class="metric total"><div class="metric-label">Total</div><div class="metric-value"><?= (int)$stats_konsultasi['total'] ?></div></div>
                        <div class="metric diajukan"><div class="metric-label">Diajukan</div><div class="metric-value"><?= (int)$stats_konsultasi['diajukan'] ?></div></div>
                        <div class="metric diproses"><div class="metric-label">Proses Cek</div><div class="metric-value"><?= (int)$stats_konsultasi['proses_cek'] ?></div></div>
                        <div class="metric selesai"><div class="metric-label">Selesai</div><div class="metric-value"><?= (int)$stats_konsultasi['selesai'] ?></div></div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (isset($stats_sip_mantap)): ?>
                <div class="panel">
                    <div class="panel-head">
                        <h2>SIP MANTAP</h2>
                        <a href="proses_sip_mantap.php" class="link-buka">Buka &rarr;</a>
                    </div>
                    <div class="metrics" style="--kolom:4">
                        <div class="metric total"><div class="metric-label">Total</div><div class="metric-value"><?= (int)$stats_sip_mantap['total'] ?></div></div>
                        <div class="metric diajukan"><div class="metric-label">Diajukan</div><div class="metric-value"><?= (int)$stats_sip_mantap['diajukan'] ?></div></div>
                        <div class="metric diproses"><div class="metric-label">Dijadwalkan</div><div class="metric-value"><?= (int)$stats_sip_mantap['dijadwalkan'] ?></div></div>
                        <div class="metric selesai"><div class="metric-label">Selesai</div><div class="metric-value"><?= (int)$stats_sip_mantap['selesai'] ?></div></div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Grafik: tren 6 bulan dan komposisi jenis layanan -->
            <?php
            $donut_warna = ['Kartu Keluarga' => '#3b82f6', 'Akta Kelahiran' => '#8b5cf6', 'Akta Kematian' => '#f59e0b',
                'Pindah Alamat' => '#14b8a6', 'Pindah Masuk' => '#ec4899', 'Cetak KTP-el' => '#64748b', 'KIA' => '#0e7490'];
            $donut_total = array_sum($per_jenis);
            $tren_puncak = max(array_column($tren, 'jumlah'));
            $tren_atas = max(2, (int)(ceil($tren_puncak / 2) * 2));
            $g_x0 = 46; $g_lebar = 344; $g_y0 = 24; $g_tinggi = 128; $g_lebar_batang = 34;
            $g_slot = $g_lebar / count($tren);
            $tren_ringkas = array_map(fn($t) => $t['label'] . ' ' . $t['jumlah'], $tren);
            $donut_ringkas = [];
            foreach ($per_jenis as $nama_jenis => $jumlah_jenis) $donut_ringkas[] = $nama_jenis . ' ' . $jumlah_jenis;
            ?>
            <div class="chart-grid">
                <div class="panel">
                    <div class="panel-head">
                        <h2>Pengajuan per Bulan</h2>
                        <span class="sub">6 bulan terakhir</span>
                    </div>
                    <?php if ($tren_puncak === 0): ?>
                        <div class="chart-empty">Belum ada data pengajuan.</div>
                    <?php else: ?>
                    <svg class="chart-bar" viewBox="0 0 400 184" role="img" aria-label="Jumlah pengajuan per bulan, 6 bulan terakhir: <?= esc(implode(', ', $tren_ringkas)) ?>">
                        <?php foreach ([0, 1, 2] as $g): $gy = $g_y0 + $g_tinggi - ($g_tinggi * $g / 2); ?>
                        <line class="grid" x1="<?= $g_x0 ?>" x2="<?= $g_x0 + $g_lebar ?>" y1="<?= $gy ?>" y2="<?= $gy ?>"></line>
                        <text class="axis" x="<?= $g_x0 - 6 ?>" y="<?= $gy + 4 ?>" text-anchor="end"><?= (int)($tren_atas * $g / 2) ?></text>
                        <?php endforeach; ?>
                        <?php $urut = 0; foreach ($tren as $t):
                            $urut++;
                            $tinggi = $t['jumlah'] > 0 ? max(3, $g_tinggi * $t['jumlah'] / $tren_atas) : 0;
                            $bx = $g_x0 + $g_slot * ($urut - 1) + ($g_slot - $g_lebar_batang) / 2;
                            $by = $g_y0 + $g_tinggi - $tinggi;
                        ?>
                        <?php if ($tinggi > 0): ?><rect class="bar<?= $urut === count($tren) ? ' now' : '' ?>" x="<?= round($bx, 1) ?>" y="<?= round($by, 1) ?>" width="<?= $g_lebar_batang ?>" height="<?= round($tinggi, 1) ?>" rx="4"></rect><?php endif; ?>
                        <text class="val" x="<?= round($bx + $g_lebar_batang / 2, 1) ?>" y="<?= round($by - 6, 1) ?>" text-anchor="middle"><?= (int)$t['jumlah'] ?></text>
                        <text class="axis" x="<?= round($bx + $g_lebar_batang / 2, 1) ?>" y="176" text-anchor="middle"><?= esc($t['label']) ?></text>
                        <?php endforeach; ?>
                    </svg>
                    <p class="chart-note">Semua jenis layanan, termasuk Cetak KTP-el. Batang tua = bulan berjalan.</p>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <div class="panel-head">
                        <h2>Komposisi Layanan</h2>
                        <span class="sub">Seluruh pengajuan</span>
                    </div>
                    <?php if ($donut_total === 0): ?>
                        <div class="chart-empty">Belum ada data pengajuan.</div>
                    <?php else: ?>
                    <div class="donut-wrap">
                        <svg class="chart-donut" viewBox="0 0 42 42" role="img" aria-label="Komposisi pengajuan per jenis layanan: <?= esc(implode(', ', $donut_ringkas)) ?>">
                            <circle cx="21" cy="21" r="15.9155" fill="none" stroke="#eef2f7" stroke-width="5"></circle>
                            <?php $donut_pos = 0; foreach ($per_jenis as $nama_jenis => $jumlah_jenis): if ($jumlah_jenis <= 0) continue; $pct = $jumlah_jenis * 100 / $donut_total; ?>
                            <circle cx="21" cy="21" r="15.9155" fill="none" stroke="<?= esc($donut_warna[$nama_jenis] ?? '#94a3b8') ?>" stroke-width="5" stroke-dasharray="<?= round($pct, 3) ?> <?= round(100 - $pct, 3) ?>" stroke-dashoffset="<?= round(25 - $donut_pos, 3) ?>"></circle>
                            <?php $donut_pos += $pct; endforeach; ?>
                            <text class="donut-total" x="21" y="22.5"><?= (int)$donut_total ?></text>
                            <text class="donut-cap" x="21" y="27">pengajuan</text>
                        </svg>
                        <ul class="legend">
                            <?php foreach ($per_jenis as $nama_jenis => $jumlah_jenis): if ($jumlah_jenis <= 0) continue; ?>
                            <li>
                                <span class="dot" style="background:<?= esc($donut_warna[$nama_jenis] ?? '#94a3b8') ?>"></span>
                                <span class="nama"><?= esc($nama_jenis) ?></span>
                                <span class="angka"><?= (int)$jumlah_jenis ?></span>
                                <span class="persen"><?= round($jumlah_jenis * 100 / $donut_total) ?>%</span>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Pengajuan Terbaru (hanya status diajukan) dengan pagination -->
            <div class="panel">
                <div class="panel-head">
                    <h2>Menunggu Diproses<span class="count-pill"><?= (int)$total_data ?></span></h2>
                    <span class="sub">Pengajuan terbaru berstatus diajukan</span>
                </div>
                <?php if (empty($submissions)): ?>
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <h4>Tidak ada pengajuan</h4>
                        <p>Tidak ada pengajuan dengan status 'diajukan' dalam wilayah tugas Anda.</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                    <table class="tabel-terbaru">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Kecamatan</th>
                                <th>Jenis Layanan</th>
                                <th>Nama Pemohon</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($submissions as $r):
                                // Tentukan kelas CSS berdasarkan jenis layanan
                                $jenis_class = '';
                                switch($r['jenis_layanan']) {
                                    case 'Kartu Keluarga':
                                        $jenis_class = 'jenis-kk';
                                        break;
                                    case 'Akta Kelahiran':
                                        $jenis_class = 'jenis-akta-lahir';
                                        break;
                                    case 'Akta Kematian':
                                        $jenis_class = 'jenis-akta-mati';
                                        break;
                                    case 'Pindah Alamat':
                                        $jenis_class = 'jenis-pindah-alamat';
                                        break;
                                    case 'Pindah Masuk':
                                        $jenis_class = 'jenis-pindah-masuk';
                                        break;
                                    case 'Cetak KTP-el':
                                    case 'KIA':
                                        $jenis_class = 'jenis-ktp';
                                        break;
                                }
                            ?>
                                <tr>
                                    <td data-label="Tanggal"><?= esc($r['formatted_date']) ?: ($r['created_at'] ? date('d M Y H:i', strtotime($r['created_at'])) : '-') ?></td>
                                    <td data-label="Kecamatan"><?= esc($r['nama_kecamatan']) ?></td>
                                    <td data-label="Layanan">
                                        <span class="jenis-badge <?= $jenis_class ?>">
                                            <?= esc($r['jenis_layanan']) ?>
                                        </span>
                                    </td>
                                    <td data-label="Pemohon" class="nama-pemohon"><?= esc($r['nama_user'] ?? $r['nama_utama'] ?? '-') ?></td>
                                    <td class="aksi">
                                        <?php // Langsung ke detail permohonan; halaman detail memeriksa tabel dan kecamatan tugas operator.
                                        $url_detail = $r['table_name'] === 'tb_cetak_ktp'
                                            ? 'proses_cetak_ktp.php?' . http_build_query(['detail_id' => (int)$r['id']])
                                            : ($r['table_name'] === 'tb_kia' ? 'proses_kia.php?' . http_build_query(['detail_id' => (int)$r['id']])
                                            : 'proses_pengajuan.php?' . http_build_query(['detail_id' => (int)$r['id'], 'table' => $r['table_name']])); ?>
                                        <a href="<?= esc($url_detail) ?>"
                                           class="btn-proses">
                                            Proses
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <div class="pagination-info">
                            Menampilkan <?= count($submissions) ?> dari <?= $total_data ?> data
                            (Halaman <?= $page ?> dari <?= $total_pages ?>)
                        </div>

                        <div class="page-controls">
                            <!-- Previous Button -->
                            <a href="?page=<?= $page - 1 ?>" class="pagination-button <?= $page <= 1 ? 'disabled' : '' ?>">
                                <i class="fas fa-chevron-left"></i>
                            </a>

                            <!-- Page Numbers -->
                            <div class="page-numbers">
                                <?php
                                // Tampilkan maksimal 5 halaman di sekitar halaman aktif
                                $start_page = max(1, $page - 2);
                                $end_page = min($total_pages, $page + 2);

                                // Jika halaman awal bukan 1, tambahkan ellipsis
                                if ($start_page > 1) {
                                    echo '<a href="?page=1" class="pagination-button">1</a>';
                                    if ($start_page > 2) {
                                        echo '<span class="pagination-button disabled">...</span>';
                                    }
                                }

                                // Tampilkan halaman-halaman
                                for ($i = $start_page; $i <= $end_page; $i++) {
                                    $active_class = $i == $page ? 'active' : '';
                                    echo '<a href="?page=' . $i . '" class="pagination-button ' . $active_class . '">' . $i . '</a>';
                                }

                                // Jika halaman akhir bukan total halaman, tambahkan ellipsis
                                if ($end_page < $total_pages) {
                                    if ($end_page < $total_pages - 1) {
                                        echo '<span class="pagination-button disabled">...</span>';
                                    }
                                    echo '<a href="?page=' . $total_pages . '" class="pagination-button">' . $total_pages . '</a>';
                                }
                                ?>
                            </div>

                            <!-- Next Button -->
                            <a href="?page=<?= $page + 1 ?>" class="pagination-button <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>

                <?php endif; ?>
            </div>
            
            
        </section>
    </main>
</div>

<!-- Logout Modal -->
<div class="modal-overlay logout-modal" id="logoutModal">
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
        if (event.key === 'Escape') {
            hideLogoutModal();
        }
    });
});
</script>

</body>
</html>
