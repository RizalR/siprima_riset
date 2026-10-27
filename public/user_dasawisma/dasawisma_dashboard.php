<?php
require_once '../error_handler.php';
include '../../app/middleware/petugas_dasawisma_only.php';
include '../../app/config/koneksi.php';

$user_id = (int)$_SESSION['id_user'];

$stmt = $koneksi->prepare("SELECT k.nama_kecamatan, d.nama_desa
    FROM tb_users u
    LEFT JOIN tb_kecamatan k ON k.id = u.id_kecamatan
    LEFT JOIN tb_desa d ON d.id = u.id_desa
    WHERE u.id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$wilayah = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

$stmt = $koneksi->prepare("SELECT COUNT(*) AS total,
    COALESCE(SUM(status = 'diajukan'), 0) AS diajukan,
    COALESCE(SUM(status = 'diproses'), 0) AS diproses,
    COALESCE(SUM(status = 'selesai'), 0) AS selesai,
    COALESCE(SUM(status = 'ditolak'), 0) AS ditolak
    FROM tb_laporan_peristiwa WHERE id_user = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$stat = $stmt->get_result()->fetch_assoc();
$stmt->close();

$stmt = $koneksi->prepare("SELECT jenis_peristiwa, nama_subjek, status, created_at
    FROM tb_laporan_peristiwa WHERE id_user = ? ORDER BY created_at DESC, id_lapor DESC LIMIT 5");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$terbaru = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$jenis_label = ['lahir' => 'Kelahiran', 'mati' => 'Kematian', 'rentan_adminduk' => 'Rentan Adminduk', 'pindah_datang' => 'Pindah Datang'];
function esc($s) { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Petugas Dasawisma - SIP PKK</title>
    <link rel="stylesheet" href="../user/css/dashboard_user.css?v=20261004-1">
    <link rel="stylesheet" href="../user/css/mobile_bottom_nav.css?v=20260903-1">
    <link rel="stylesheet" href="../user/css/user_sidebar.css?v=20260824-1">
    <link rel="stylesheet" href="css/dasawisma.css?v=20261026-1">
</head>
<body>
<div class="layout">
    <?php include __DIR__ . '/dasawisma_sidebar.php'; ?>
    <div class="menu-toggle">☰</div>

    <main class="main">
        <header class="header user-general-header">
            <?php
            require_once __DIR__ . '/dasawisma_header_brand.php';
            render_dasawisma_header_brand('Dashboard Petugas Dasawisma');
            ?>
            <div class="user-info">
                <span>Hai, <?= esc($_SESSION['nama']) ?></span>
                <button class="logout" id="logoutBtn2">Logout</button>
            </div>
        </header>

        <section class="content">
            <div class="welcome-box">
                <h1>Selamat datang, <?= esc($_SESSION['nama']) ?></h1>
                <p>Wilayah tugas: Desa <?= esc($wilayah['nama_desa'] ?? '-') ?>, Kecamatan <?= esc($wilayah['nama_kecamatan'] ?? '-') ?></p>
            </div>

            <div class="cards">
                <div class="card"><h3><?= (int)$stat['total'] ?></h3><p>Total Laporan</p></div>
                <div class="card"><h3><?= (int)$stat['diajukan'] ?></h3><p>Diajukan</p></div>
                <div class="card"><h3><?= (int)$stat['diproses'] ?></h3><p>Diproses</p></div>
                <div class="card"><h3><?= (int)$stat['selesai'] ?></h3><p>Selesai</p></div>
                <div class="card card-ditolak"><h3><?= (int)$stat['ditolak'] ?></h3><p>Ditolak</p></div>
            </div>

            <div class="quick-actions">
                <div class="action-card">
                    <h3>Laporkan Peristiwa</h3>
                    <p>Laporkan peristiwa kelahiran, kematian, atau penduduk rentan adminduk di wilayah Anda.</p>
                    <a href="dasawisma_lapor_peristiwa.php" class="btn-success">Buat Laporan</a>
                </div>
                <div class="action-card">
                    <h3>Status Laporan</h3>
                    <p>Pantau tindak lanjut laporan oleh petugas desa.</p>
                    <a href="dasawisma_status_laporan.php" class="btn-primary">Lihat Status</a>
                </div>
            </div>

            <div class="dw-panel">
                <h2>Laporan Terbaru</h2>
                <?php if (!$terbaru): ?>
                    <p>Belum ada laporan. Mulai dengan menekan tombol "Buat Laporan".</p>
                <?php else: ?>
                    <div class="dw-table-wrap">
                        <table class="dw-table">
                            <thead><tr><th>Tanggal</th><th>Jenis</th><th>Nama Subjek</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach ($terbaru as $row): ?>
                                <tr>
                                    <td><?= esc(date('d-m-Y H:i', strtotime($row['created_at']))) ?></td>
                                    <td><?= esc($jenis_label[$row['jenis_peristiwa']] ?? $row['jenis_peristiwa']) ?></td>
                                    <td><?= esc($row['nama_subjek']) ?></td>
                                    <td><span class="dw-badge dw-badge--<?= esc($row['status']) ?>"><?= esc(ucfirst($row['status'])) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </main>
</div>
<?php include __DIR__ . '/dasawisma_page_end.php'; ?>
</body>
</html>
