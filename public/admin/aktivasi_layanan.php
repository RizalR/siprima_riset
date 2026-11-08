<?php
require_once '../error_handler.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../../app/middleware/admin_only.php';
require_once __DIR__ . '/../../app/config/layanan_aktif.php';
function la_escape($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
// Ringkasan riwayat: hanya sakelar yang berubah antara payload sebelum dan sesudah.
function la_history_summary(string $before, string $after): string {
    $b = json_decode($before, true);
    $a = json_decode($after, true);
    if (!is_array($b) || !is_array($a)) return '<p>Riwayat tidak dapat dibaca.</p>';
    $b = layanan_aktif_lengkapi($b);
    $a = layanan_aktif_lengkapi($a);
    $labels = layanan_aktif_keys();
    $changes = ['Dinonaktifkan' => [], 'Diaktifkan' => []];
    foreach ($a as $key => $value) {
        if ($value !== $b[$key]) $changes[$value ? 'Diaktifkan' : 'Dinonaktifkan'][] = $labels[$key];
    }
    $html = '';
    foreach ($changes as $title => $items) {
        if ($items) $html .= '<p><strong>' . $title . ':</strong> ' . la_escape(implode('; ', $items)) . '</p>';
    }
    return $html !== '' ? $html : '<p>Tidak ada perubahan sakelar.</p>';
}
$catalog = layanan_aktif_catalog();
$pintu = (string)($_GET['pintu'] ?? 'umum');
if (!isset($catalog[$pintu])) $pintu = 'umum';
$error = '';
$row = null;
$settings = layanan_aktif_lengkapi([]);
$audit = [];
$loaded = false;
try {
    $db = layanan_aktif_db();
    $result = $db->query('SELECT payload, revision FROM tb_layanan_aktif WHERE id=1');
    if (!$result || !($row = $result->fetch_assoc())) throw new RuntimeException('Pengaturan belum tersedia. Jalankan migrasi sql/20261024_layanan_aktif.sql.');
    $raw = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
    $settings = layanan_aktif_lengkapi(is_array($raw) ? $raw : []);
    $loaded = true;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!csrf_validate()) throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');
        if ((string)($_POST['action'] ?? '') !== 'simpan') throw new RuntimeException('Aksi tidak valid.');
        $postPintu = $_POST['pintu'] ?? '';
        if (!is_string($postPintu) || !isset($catalog[$postPintu])) throw new RuntimeException('Pintu layanan tidak dikenal.');
        $pintu = $postPintu;
        // Hanya kunci pintu ini yang ditulis; pintu lain dipertahankan dari payload tersimpan.
        $keysPintu = array_values(array_filter(array_keys($settings), static fn(string $key): bool => strpos($key, $pintu . '.') === 0));
        $posted = $_POST['aktif'] ?? [];
        if (!is_array($posted)) throw new RuntimeException('Layanan tidak dikenal.');
        $selected = array_filter($posted, 'is_string');
        if (count($selected) !== count($posted) || array_diff($selected, $keysPintu)) throw new RuntimeException('Layanan tidak dikenal.');
        if (!$db->begin_transaction()) throw new RuntimeException('Tidak dapat memulai penyimpanan.');
        try {
            $lockedResult = $db->query('SELECT payload, revision FROM tb_layanan_aktif WHERE id=1 FOR UPDATE');
            if (!$lockedResult || !($locked = $lockedResult->fetch_assoc())) throw new RuntimeException('Pengaturan tidak dapat dibaca.');
            if ((int)$locked['revision'] !== (int)($_POST['revision'] ?? 0)) {
                throw new RuntimeException('Pengaturan telah diubah admin lain. Muat ulang halaman sebelum menyimpan.');
            }
            $lockedRaw = json_decode($locked['payload'], true, 512, JSON_THROW_ON_ERROR);
            $next = layanan_aktif_lengkapi(is_array($lockedRaw) ? $lockedRaw : []);
            foreach ($keysPintu as $key) $next[$key] = in_array($key, $selected, true);
            $payload = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $stmt = $db->prepare('UPDATE tb_layanan_aktif SET payload=?, revision=revision+1 WHERE id=1');
            if (!$stmt) throw new RuntimeException('Penyimpanan gagal.');
            $stmt->bind_param('s', $payload);
            if (!$stmt->execute()) throw new RuntimeException('Penyimpanan gagal.');
            $stmt->close();
            $adminId = (int)$_SESSION['id_user'];
            $at = (new DateTimeImmutable('now', new DateTimeZone('Asia/Makassar')))->format('Y-m-d H:i:s');
            $stmt = $db->prepare('INSERT INTO tb_layanan_aktif_audit (admin_id,changed_at,action,before_payload,after_payload) VALUES (?,?,?,?,?)');
            if (!$stmt) throw new RuntimeException('Riwayat tidak dapat disimpan.');
            $action = 'pintu:' . $pintu;
            $before = $locked['payload'];
            $stmt->bind_param('issss', $adminId, $at, $action, $before, $payload);
            if (!$stmt->execute()) throw new RuntimeException('Riwayat tidak dapat disimpan.');
            $stmt->close();
            if (!$db->commit()) throw new RuntimeException('Penyimpanan gagal.');
            $_SESSION['layanan_aktif_saved'] = true;
            header('Location: aktivasi_layanan.php?pintu=' . $pintu);
            exit;
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }
    $history = $db->query('SELECT id,admin_id,changed_at,action,before_payload,after_payload FROM tb_layanan_aktif_audit ORDER BY id DESC LIMIT 30');
    if ($history) $audit = $history->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    $error = $e instanceof mysqli_sql_exception || $e instanceof JsonException ? 'Database pengaturan tidak dapat diproses. Pastikan migrasi sql/20261024_layanan_aktif.sql sudah dijalankan.' : $e->getMessage();
}
if (!$loaded) { $settings = layanan_aktif_lengkapi([]); $row = null; }
$saved = !empty($_SESSION['layanan_aktif_saved']);
unset($_SESSION['layanan_aktif_saved']);
$revision = (int)($row['revision'] ?? 0);
$nonaktif = [];
foreach ($catalog as $kode => $meta) {
    $nonaktif[$kode] = count(array_filter($settings, static fn(bool $on, string $key): bool => !$on && strpos($key, $kode . '.') === 0, ARRAY_FILTER_USE_BOTH));
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Aktivasi Layanan - Admin ST PRIMA</title>
<link rel="icon" href="../assets/prima1.png">
<link rel="stylesheet" href="common.css">
<link rel="stylesheet" href="css/pengaturan_layanan.css?v=20260907-1">
<link rel="stylesheet" href="css/aktivasi_layanan.css?v=20261024-1">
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
                <li class="active"><a href="aktivasi_layanan.php" aria-current="page">Aktivasi Layanan</a></li>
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
            <h1 class="title">Aktivasi Layanan</h1>
            <p class="settings-subtitle">Aktifkan atau nonaktifkan pengajuan baru per pintu layanan</p>
        </div>
        <div class="user-info">
            <span>Hai, <?= la_escape($_SESSION['nama'] ?? 'Admin') ?></span>
            <button type="button" class="logout" id="logoutBtn2">Logout</button>
        </div>
    </header>
    <div class="content service-settings">
<?php if ($saved): ?><p class="notice success" role="status">Pengaturan berhasil disimpan. Perubahan berlaku pada halaman yang dibuka berikutnya.</p><?php endif; ?>
<?php if ($error): ?><p class="notice error" role="alert"><?=la_escape($error)?></p><?php endif; ?>
<nav class="tabs la-tabs" aria-label="Pintu layanan">
<?php foreach ($catalog as $kode => $meta): ?>
    <a href="aktivasi_layanan.php?pintu=<?=la_escape($kode)?>"<?=$kode === $pintu ? ' aria-current="page"' : ''?>><?=la_escape($meta['label'])?><?php if ($nonaktif[$kode]): ?> <span class="badge closed"><?=$nonaktif[$kode]?> nonaktif</span><?php endif; ?></a>
<?php endforeach; ?>
</nav>
<section class="panel">
<h2><?=la_escape($catalog[$pintu]['label'])?></h2>
<p>Layanan yang dinonaktifkan tampil abu-abu bertuliskan "Sementara tidak tersedia" dan tidak dapat dibuka untuk pengajuan baru. Melihat, mengedit, dan mengajukan ulang permohonan lama serta pemrosesan operator tetap berjalan.</p>
<p class="muted">Bila sebuah layanan dinonaktifkan, semua jenisnya ikut tidak tersedia. Bila semua jenis dinonaktifkan, kartu layanan juga tampil abu-abu.</p>
<?php if (!$loaded): ?><p class="muted">Semua layanan saat ini dianggap aktif karena pengaturan belum dapat dibaca. Penyimpanan dinonaktifkan sampai migrasi dijalankan.</p><?php endif; ?>
<form method="post" action="aktivasi_layanan.php?pintu=<?=la_escape($pintu)?>">
<?=csrf_input()?><input type="hidden" name="revision" value="<?=$revision?>"><input type="hidden" name="action" value="simpan"><input type="hidden" name="pintu" value="<?=la_escape($pintu)?>">
<?php foreach ($catalog[$pintu]['layanan'] as $layanan => $meta): $key = $pintu . '.' . $layanan; $efektif = layanan_aktif_is($pintu, $layanan, null, $settings); ?>
<fieldset class="la-item">
    <legend><?=la_escape($meta['label'])?> <span class="badge <?=$efektif ? 'open' : 'closed'?>"><?=$efektif ? 'Tersedia' : 'Tidak tersedia'?></span></legend>
    <label class="check"><input type="checkbox" name="aktif[]" value="<?=la_escape($key)?>" <?=$settings[$key] ? 'checked' : ''?>> Terima pengajuan baru <?=la_escape($meta['label'])?></label>
    <?php if (!empty($meta['sub'])): ?>
    <div class="la-sub" role="group" aria-label="Jenis <?=la_escape($meta['label'])?>">
        <?php foreach ($meta['sub'] as $sub => $label): ?>
        <label class="check"><input type="checkbox" name="aktif[]" value="<?=la_escape($key . '.' . $sub)?>" <?=$settings[$key . '.' . $sub] ? 'checked' : ''?>> <?=la_escape($label)?></label>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</fieldset>
<?php endforeach; ?>
<div class="actions"><button <?=$loaded ? '' : 'disabled'?>>Simpan pengaturan <?=la_escape($catalog[$pintu]['label'])?></button></div>
</form>
</section>
<section class="panel"><h2>Riwayat perubahan</h2><p class="muted">30 perubahan terakhir dari semua pintu. Riwayat lengkap tetap tersimpan.</p>
<?php if (!$audit): ?><p>Belum ada perubahan.</p><?php endif; ?>
<?php foreach ($audit as $item): ?><details><summary><?=la_escape($item['changed_at'])?> WITA • Admin #<?=(int)$item['admin_id']?></summary><div class="history-snapshot"><?=la_history_summary($item['before_payload'], $item['after_payload'])?></div></details><?php endforeach; ?>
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
