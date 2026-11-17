<?php
require_once '../error_handler.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../../app/config/koneksi.php';
require_once __DIR__ . '/../../app/middleware/admin_only.php';
require_once __DIR__ . '/../../app/Monitoring/kapasitas.php';

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function kp_escape($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

// Tombol "Hitung ulang": menelusuri folder (bisa lama di produksi), lalu kembali ke halaman (Post-Redirect-Get).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate() || ($_POST['action'] ?? '') !== 'hitung') {
        $_SESSION['kapasitas_pesan'] = ['error', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.'];
    } else {
        set_time_limit(300);
        ignore_user_abort(true);
        session_write_close(); // jangan kunci sesi admin selama penelusuran berjalan
        $hasil = kapasitas_hitung();
        session_start();
        $_SESSION['kapasitas_pesan'] = $hasil['status'] === 'ok'
            ? ['success', 'Ukuran folder berhasil dihitung ulang dalam ' . $hasil['data']['durasi_detik'] . ' detik.']
            : ['error', 'Perhitungan lain sedang berjalan. Tunggu sebentar lalu muat ulang halaman.'];
    }
    header('Location: kapasitas.php', true, 303);
    exit;
}

$pesan = $_SESSION['kapasitas_pesan'] ?? null;
unset($_SESSION['kapasitas_pesan']);
$disk = kapasitas_disk();
$database = kapasitas_database($koneksi);
$cache = kapasitas_baca();
$app = kapasitas_pemakaian_app($cache, $database, $disk);
$level_label = ['aman' => 'Aman', 'waspada' => 'Waspada (≥80%)', 'kritis' => 'Kritis (≥90%)'];
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Kapasitas Penyimpanan - Admin ST PRIMA</title>
<link rel="icon" href="../assets/prima1.png">
<link rel="stylesheet" href="common.css">
<link rel="stylesheet" href="css/pengaturan_layanan.css?v=20260907-1">
<link rel="stylesheet" href="css/kapasitas.css?v=20261117-2">
</head>
<body>
<div class="layout">
<aside class="sidebar">
        <div class="logo">Pelayanan Kependudukan</div>
        <nav>
            <ul>
                <li><a href="dashboard_admin.php">Dashboard</a></li>
                <li><a href="manajemen_operator.php">Manajemen Pengguna</a></li>
                <li><a href="reset_password.php">Reset Password Pengguna</a></li>
                <li><a href="verifikasi_pendaftaran.php">Verifikasi Pendaftaran</a></li>
                <li><a href="laporan_admin.php">Laporan & Analisis</a></li><li><a href="kinerja_operator.php">Kinerja Operator</a></li>
                <li><a href="dokumen_belum_diterima.php">Dokumen Belum Diterima</a></li><li><a href="sip_pkk.php">SIP PKK</a></li>
                <li><a href="tanggapan_pemohon.php">Tanggapan Pemohon</a></li>
                <li><a href="whistleblowing.php">Whistleblowing</a></li>
                <li><a href="formulir.php">Formulir Kependudukan</a></li>
                <li><a href="manajemen_formulir_digital.php">Manajemen Formulir Digital</a></li>
                <li><a href="pengaturan_layanan.php">Pengaturan Layanan</a></li>
                <li><a href="aktivasi_layanan.php">Aktivasi Layanan</a></li>
                <li class="logout-item">
                    <button id="logoutBtn" class="sidebar-btn">Logout</button>
                </li>
            </ul>
        </nav>
    </aside>
<button type="button" class="menu-toggle" aria-label="Buka atau tutup menu admin">☰</button>
<main class="main">
    <header class="header">
        <div class="left-header">
            <h1 class="title">Kapasitas Penyimpanan</h1>
            <p class="settings-subtitle">Pemakaian disk server, database, dan berkas unggahan</p>
        </div>
        <div class="user-info">
            <span>Hai, <?= kp_escape($_SESSION['nama'] ?? 'Admin') ?></span>
            <button type="button" class="logout" id="logoutBtn2">Logout</button>
        </div>
    </header>
    <div class="content service-settings">
<?php if ($pesan): ?><p class="notice <?= $pesan[0] === 'success' ? 'success' : 'error' ?>" role="<?= $pesan[0] === 'success' ? 'status' : 'alert' ?>"><?= kp_escape($pesan[1]) ?></p><?php endif; ?>

<div class="kp-grid">
    <section class="panel">
        <h2>Disk server <small class="muted">(seluruh server)</small></h2>
        <?php if ($disk):
            $persen_app = min((float)$app['persen'], $disk['persen']);
            $bytes_lain = max(0, $disk['terpakai'] - $app['bytes']);
            $fmt_persen = static function (float $persen): string { return number_format($persen, 1, ',', '.') . '%'; };
        ?>
            <p class="kp-angka"><?= kp_escape(kapasitas_format_bytes($disk['terpakai'])) ?> <span>dari <?= kp_escape(kapasitas_format_bytes($disk['total'])) ?></span></p>
            <div class="kp-meter kp-<?= kp_escape($disk['level']) ?>" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= kp_escape($disk['persen']) ?>" aria-label="Disk server terpakai">
                <span class="kp-seg-app" style="width: <?= kp_escape($persen_app) ?>%"></span><span class="kp-seg-lain" style="width: <?= kp_escape(max(0, min(100, $disk['persen']) - $persen_app)) ?>%"></span>
            </div>
            <ul class="kp-legend">
                <li><i class="kp-dot kp-dot-app" aria-hidden="true"></i><span>ST PRIMA (berkas + database)</span>
                    <strong><?= $app['lengkap'] ? kp_escape(kapasitas_format_bytes($app['bytes']) . ' · ' . $fmt_persen($persen_app)) : 'belum dihitung' ?></strong></li>
                <li><i class="kp-dot kp-dot-lain kp-<?= kp_escape($disk['level']) ?>" aria-hidden="true"></i><span>Lainnya di server (sistem, aplikasi/situs lain)</span>
                    <strong><?= kp_escape(kapasitas_format_bytes($bytes_lain) . ' · ' . $fmt_persen(max(0, $disk['persen'] - $persen_app))) ?></strong></li>
                <li><i class="kp-dot kp-dot-sisa" aria-hidden="true"></i><span>Sisa ruang</span>
                    <strong><?= kp_escape(kapasitas_format_bytes($disk['sisa']) . ' · ' . $fmt_persen(100 - $disk['persen'])) ?></strong></li>
            </ul>
            <p><strong><?= kp_escape($fmt_persen($disk['persen'])) ?> terpakai</strong>
                <span class="badge kp-badge-<?= kp_escape($disk['level']) ?>"><?= kp_escape($level_label[$disk['level']]) ?></span></p>
        <?php else: ?>
            <p class="muted">Kapasitas disk tidak dapat dibaca di server ini (fungsi disk dinonaktifkan hosting).</p>
        <?php endif; ?>
    </section>
    <section class="panel">
        <h2>Database</h2>
        <?php if ($database): ?>
            <p class="kp-angka"><?= kp_escape(kapasitas_format_bytes($database['total'])) ?></p>
            <p class="muted">Tabel terbesar:</p>
            <ul class="kp-list">
                <?php foreach ($database['tabel'] as $tabel): ?>
                    <li><span><?= kp_escape($tabel['nama']) ?></span><span><?= kp_escape(kapasitas_format_bytes($tabel['bytes'])) ?></span></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted">Ukuran database tidak dapat dibaca.</p>
        <?php endif; ?>
    </section>
</div>

<section class="panel">
    <div class="kp-head">
        <div>
            <h2>Berkas unggahan, backup &amp; log</h2>
            <?php if ($cache): ?>
                <p class="muted">Terakhir dihitung <?= kp_escape((new DateTimeImmutable((string)$cache['waktu']))->setTimezone(new DateTimeZone('Asia/Makassar'))->format('d-m-Y H:i')) ?> WITA (proses <?= kp_escape($cache['durasi_detik']) ?> detik). Diperbarui otomatis tiap malam.</p>
            <?php else: ?>
                <p class="muted">Belum pernah dihitung. Tekan <strong>Hitung ulang</strong> untuk menghitung sekarang.</p>
            <?php endif; ?>
        </div>
        <form method="post" action="kapasitas.php" class="actions">
            <?= csrf_input() ?><input type="hidden" name="action" value="hitung">
            <button type="submit">Hitung ulang</button>
        </form>
    </div>
    <?php if ($cache): ?>
        <p class="kp-angka"><?= kp_escape(kapasitas_format_bytes($cache['total_bytes'])) ?> <span><?= kp_escape(number_format($cache['total_files'], 0, ',', '.')) ?> file</span></p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Folder</th><th>Ukuran</th><th>Jumlah file</th><th>Porsi</th></tr></thead>
                <tbody>
                <?php foreach ($cache['folders'] as $folder): $porsi = $cache['total_bytes'] > 0 ? $folder['bytes'] / $cache['total_bytes'] * 100 : 0; ?>
                    <tr>
                        <td><strong><?= kp_escape($folder['label']) ?></strong><br><small class="muted"><?= kp_escape($folder['path']) ?><?= $folder['ada'] ? '' : ' (tidak ada)' ?></small></td>
                        <td><?= kp_escape(kapasitas_format_bytes($folder['bytes'])) ?></td>
                        <td><?= kp_escape(number_format($folder['files'], 0, ',', '.')) ?></td>
                        <td><div class="kp-porsi"><span style="width: <?= kp_escape(round($porsi, 1)) ?>%"></span></div><?= kp_escape(number_format($porsi, 1, ',', '.')) ?>%</td>
                    </tr>
                    <?php if (!empty($folder['sub'])): ?>
                        <tr class="kp-sub"><td colspan="4">
                            <details><summary>Rincian per subfolder (<?= count($folder['sub']) ?>)</summary>
                                <ul class="kp-list">
                                    <?php foreach ($folder['sub'] as $nama => $sub): ?>
                                        <li><span><?= kp_escape($nama) ?></span><span><?= kp_escape(kapasitas_format_bytes($sub['bytes'])) ?> · <?= kp_escape(number_format($sub['files'], 0, ',', '.')) ?> file</span></li>
                                    <?php endforeach; ?>
                                </ul>
                            </details>
                        </td></tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
    </div>
</main>
</div>
<div class="modal-overlay" id="logoutModal" role="dialog" aria-modal="true" aria-labelledby="logoutTitle">
    <div class="modal-box">
        <h3 id="logoutTitle">Konfirmasi Logout</h3>
        <p>Apakah Anda yakin ingin logout?</p>
        <div class="modal-actions">
            <button type="button" id="confirmLogout" class="btn-danger">Ya, Logout</button>
            <button type="button" id="cancelLogout" class="btn-cancel">Batal</button>
        </div>
    </div>
</div>
<script src="common.js"></script>
</body>
</html>
