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
$database = kapasitas_database($koneksi);
$cache = kapasitas_baca();
$kuota = kapasitas_kuota($cache, $database);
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
<link rel="stylesheet" href="css/kapasitas.css?v=20261118-1">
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
            <p class="settings-subtitle">Pemakaian kuota hosting, database, dan berkas unggahan</p>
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
        <h2>Kuota hosting</h2>
        <?php if ($kuota):
            $fmt_persen = static function (float $bytes) use ($kuota): string { return number_format($bytes / $kuota['kuota'] * 100, 1, ',', '.') . '%'; };
            // Lebar segmen dibatasi 100% total agar bilah tidak meluap bila kuota terlampaui.
            $lebar = static function (float $bytes) use ($kuota): float { return round(min(100, $bytes / $kuota['kuota'] * 100), 2); };
            $rincian = [
                ['berkas', 'Berkas ST PRIMA (unggahan, backup, log)', $kuota['berkas']],
                ['db', 'Database', $kuota['database']],
                ['lain', 'Lainnya di folder situs (kode aplikasi, dll.)', $kuota['lainnya']],
            ];
        ?>
            <p class="kp-angka"><?= kp_escape(kapasitas_format_bytes($kuota['terpakai'])) ?> <span>dari <?= kp_escape(kapasitas_format_bytes($kuota['kuota'])) ?></span></p>
            <div class="kp-meter" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= kp_escape(min(100, $kuota['persen'])) ?>" aria-label="Kuota hosting terpakai">
                <?php foreach ($rincian as [$kelas, , $bytes]): ?><span class="kp-seg-<?= kp_escape($kelas) ?>" style="width: <?= kp_escape($lebar($bytes)) ?>%"></span><?php endforeach; ?>
            </div>
            <ul class="kp-legend">
                <?php foreach ($rincian as [$kelas, $label, $bytes]): ?>
                    <li><i class="kp-dot kp-dot-<?= kp_escape($kelas) ?>" aria-hidden="true"></i><span><?= kp_escape($label) ?></span>
                        <strong><?= kp_escape(kapasitas_format_bytes($bytes) . ' · ' . $fmt_persen($bytes)) ?></strong></li>
                <?php endforeach; ?>
                <li><i class="kp-dot kp-dot-sisa" aria-hidden="true"></i><span>Sisa kuota</span>
                    <strong><?= kp_escape(kapasitas_format_bytes($kuota['sisa']) . ' · ' . $fmt_persen($kuota['sisa'])) ?></strong></li>
            </ul>
            <p><strong><?= kp_escape(number_format($kuota['persen'], 1, ',', '.')) ?>% terpakai</strong>
                <span class="badge kp-badge-<?= kp_escape($kuota['level']) ?>"><?= kp_escape($level_label[$kuota['level']]) ?></span></p>
            <p class="muted">Database ikut dijumlahkan agar peringatan tidak terlambat, walau hosting mungkin menghitungnya terpisah.</p>
        <?php else: ?>
            <p class="muted">Pemakaian kuota belum dihitung. Tekan <strong>Hitung ulang</strong> di bawah.</p>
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
