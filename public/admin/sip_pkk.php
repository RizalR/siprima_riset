<?php
// Admin SIP PKK: pantau Laporan Peristiwa dan Buku Pokok Pemakaman semua desa (hanya baca).
// Verifikasi laporan tetap dilakukan petugas desa. Tab Petugas Dasawisma menampilkan pendaftar beserta SK-nya.
require_once __DIR__ . '/../error_handler.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include __DIR__ . '/../../app/middleware/admin_only.php';
include __DIR__ . '/../../app/config/koneksi.php';
require_once __DIR__ . '/../functions/sip_pkk.php';
require_once __DIR__ . '/../functions/document_token.php';
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function e_pkk($v): string
{
    return htmlspecialchars(($v === null || $v === '') ? '-' : (string)$v, ENT_QUOTES, 'UTF-8');
}

$tab = in_array($_GET['tab'] ?? '', ['pemakaman', 'dasawisma'], true) ? $_GET['tab'] : 'laporan';
$kecamatanId = max(0, (int)($_GET['kecamatan'] ?? 0));
$desaId = max(0, (int)($_GET['desa'] ?? 0));
$tahun = (int)($_GET['tahun'] ?? date('Y'));
$q = trim((string)($_GET['q'] ?? ''));
$jenis = array_key_exists($_GET['jenis'] ?? '', SIPRIMA_LAPORAN_TUJUAN) ? $_GET['jenis'] : '';
$status = in_array($_GET['status'] ?? '', ['diajukan', 'diproses', 'selesai', 'ditolak'], true) ? $_GET['status'] : '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;

$kecamatanList = $koneksi->query('SELECT id, nama_kecamatan FROM tb_kecamatan ORDER BY nama_kecamatan')->fetch_all(MYSQLI_ASSOC);
$desaList = [];
if ($kecamatanId) {
    $st = $koneksi->prepare('SELECT id, nama_desa FROM tb_desa WHERE kecamatan_id = ? ORDER BY nama_desa');
    $st->bind_param('i', $kecamatanId);
    $st->execute();
    $desaList = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
}
$namaKecamatan = array_column($kecamatanList, 'nama_kecamatan', 'id')[$kecamatanId] ?? 'Semua Kecamatan';
$namaDesa = array_column($desaList, 'nama_desa', 'id')[$desaId] ?? 'Semua Desa';
$jenisLabel = ['lahir' => 'Kelahiran', 'mati' => 'Kematian', 'rentan_adminduk' => 'Rentan Adminduk', 'pindah_datang' => 'Pindah Datang'];

// ---------------------------------------------------------------- Buku Pokok Pemakaman
if ($tab === 'pemakaman') {
    $rows = siprima_buku_pemakaman($koneksi, ['tahun' => $tahun, 'q' => $q, 'id_kecamatan' => $kecamatanId, 'id_desa' => $desaId]);
    $judul = "BUKU POKOK PEMAKAMAN - DESA {$namaDesa} - KEC. {$namaKecamatan} - TAHUN {$tahun}";
    if (($_GET['export'] ?? '') === 'xls') {
        siprima_buku_pemakaman_xls($rows, $judul, "buku_pemakaman_{$namaKecamatan}_{$namaDesa}_{$tahun}", true);
    }
    // Layar dipaginasi; mode cetak menampilkan semua baris sesuai filter.
    $cetakSemua = ($_GET['cetak'] ?? '') === '1';
    $total = count($rows);
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;
    $rowsTampil = $cetakSemua ? $rows : array_slice($rows, $offset, $perPage);
}

// ---------------------------------------------------------------- Laporan Peristiwa
$detail = null;
if ($tab === 'laporan') {
    if (!empty($_GET['detail'])) {
        $st = $koneksi->prepare('SELECT * FROM tb_laporan_peristiwa WHERE id_lapor = ?');
        $detailId = (int)$_GET['detail'];
        $st->bind_param('i', $detailId);
        $st->execute();
        $detail = $st->get_result()->fetch_assoc();
        $st->close();
    }
    $where = ['YEAR(created_at) = ?'];
    $types = 'i';
    $params = [$tahun];
    if ($kecamatanId) { $where[] = 'id_kecamatan = ?'; $types .= 'i'; $params[] = $kecamatanId; }
    if ($desaId) { $where[] = 'id_desa = ?'; $types .= 'i'; $params[] = $desaId; }
    if ($jenis !== '') { $where[] = 'jenis_peristiwa = ?'; $types .= 's'; $params[] = $jenis; }
    if ($status !== '') { $where[] = 'status = ?'; $types .= 's'; $params[] = $status; }
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(nama_subjek LIKE ? OR nik_subjek LIKE ? OR nama_pelapor LIKE ?)';
        $types .= 'sss';
        array_push($params, $like, $like, $like);
    }
    $sqlWhere = ' FROM tb_laporan_peristiwa WHERE ' . implode(' AND ', $where);
    $kolom = 'SELECT id_lapor, created_at, jenis_peristiwa, nama_subjek, nik_subjek, tempat_lahir_mati, tanggal_lahir_mati,
        nama_pelapor, nama_desa, nama_kecamatan, status, alasan, permohonan_tabel, permohonan_id';

    if (($_GET['export'] ?? '') === 'xls') {
        $st = $koneksi->prepare($kolom . $sqlWhere . ' ORDER BY created_at DESC, id_lapor DESC');
        $st->bind_param($types, ...$params);
        $st->execute();
        $semua = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="laporan_peristiwa_' . $tahun . '_' . date('Ymd_His') . '.xls"');
        echo "\xEF\xBB\xBF<html><head><meta charset=\"utf-8\"></head><body><h3>LAPORAN PERISTIWA SIP PKK - "
            . e_pkk("{$namaDesa} / {$namaKecamatan} - TAHUN {$tahun}") . '</h3><table border="1"><tr><th>No</th><th>Tgl Lapor</th>'
            . '<th>Jenis</th><th>Nama Subjek</th><th>NIK Subjek</th><th>Tempat / Tgl Peristiwa</th><th>Pelapor</th>'
            . '<th>Desa / Kecamatan</th><th>Status</th><th>Permohonan Tertaut</th><th>Alasan Penolakan</th></tr>';
        foreach ($semua as $i => $r) {
            echo '<tr><td>' . ($i + 1) . '</td><td>' . e_pkk($r['created_at']) . '</td><td>' . e_pkk($jenisLabel[$r['jenis_peristiwa']] ?? $r['jenis_peristiwa'])
                . '</td><td>' . e_pkk($r['nama_subjek']) . '</td><td style="mso-number-format:\'\@\'">' . e_pkk($r['nik_subjek']) . '</td><td>'
                . e_pkk($r['tempat_lahir_mati'] . ', ' . $r['tanggal_lahir_mati']) . '</td><td>' . e_pkk($r['nama_pelapor']) . '</td><td>'
                . e_pkk($r['nama_desa'] . ' / ' . $r['nama_kecamatan']) . '</td><td>' . e_pkk(ucfirst((string)$r['status'])) . '</td><td>'
                . e_pkk($r['permohonan_id'] ? siprima_laporan_layanan_label((string)$r['permohonan_tabel']) . ' #' . $r['permohonan_id'] : '')
                . '</td><td>' . e_pkk($r['alasan']) . '</td></tr>';
        }
        echo '</table></body></html>';
        exit;
    }

    $st = $koneksi->prepare('SELECT COUNT(*) AS n' . $sqlWhere);
    $st->bind_param($types, ...$params);
    $st->execute();
    $total = (int)$st->get_result()->fetch_assoc()['n'];
    $st->close();
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;
    $st = $koneksi->prepare($kolom . $sqlWhere . " ORDER BY created_at DESC, id_lapor DESC LIMIT {$perPage} OFFSET {$offset}");
    $st->bind_param($types, ...$params);
    $st->execute();
    $items = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
}

// ---------------------------------------------------------------- Pendaftaran Petugas Dasawisma
if ($tab === 'dasawisma') {
    $where = ["u.role = 'petugas_dasawisma'"];
    $types = '';
    $params = [];
    if ($kecamatanId) { $where[] = 'u.id_kecamatan = ?'; $types .= 'i'; $params[] = $kecamatanId; }
    if ($desaId) { $where[] = 'u.id_desa = ?'; $types .= 'i'; $params[] = $desaId; }
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(u.nama LIKE ? OR u.nik LIKE ? OR u.email LIKE ?)';
        $types .= 'sss';
        array_push($params, $like, $like, $like);
    }
    $sqlWhere = ' FROM tb_users u LEFT JOIN tb_kecamatan k ON k.id = u.id_kecamatan LEFT JOIN tb_desa d ON d.id = u.id_desa'
        . ' LEFT JOIN tb_petugas_dasawisma p ON p.id_user = u.id WHERE ' . implode(' AND ', $where);
    $st = $koneksi->prepare('SELECT COUNT(*) AS n' . $sqlWhere);
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $total = (int)$st->get_result()->fetch_assoc()['n'];
    $st->close();
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;
    $st = $koneksi->prepare('SELECT u.nama, u.nik, u.email, u.no_hp, u.alamat, u.is_active, u.created_at, k.nama_kecamatan, d.nama_desa, p.sk_path'
        . $sqlWhere . " ORDER BY u.created_at DESC, u.id DESC LIMIT {$perPage} OFFSET {$offset}");
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $items = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    foreach ($items as &$item) {
        $item['sk_url'] = !empty($item['sk_path']) ? siprima_document_token_url(__DIR__ . '/..', (string)$item['sk_path']) : null;
    }
    unset($item);
}

$filterDasar = ['tab' => $tab, 'kecamatan' => $kecamatanId, 'desa' => $desaId, 'tahun' => $tahun, 'q' => $q, 'jenis' => $jenis, 'status' => $status];
$url = static fn(array $ubah = []): string => '?' . http_build_query(array_merge($filterDasar, $ubah));
$dokumen = $detail ? (json_decode((string)$detail['dokumen'], true) ?: []) : [];
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>SIP PKK - Admin</title><link rel="icon" type="image/png" href="../assets/prima1.png"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"><link rel="stylesheet" href="dashboard_admin.css"><link rel="stylesheet" href="common.css"><style>
.monitor{padding:30px}.tabs{display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap}.tab{display:inline-flex;align-items:center;min-height:44px;padding:0 16px;border-radius:8px;background:#e2e8f0;color:#334155;text-decoration:none;font-weight:600}.tab.active{background:#3498db;color:#fff}
.filters{display:flex;gap:10px;align-items:end;flex-wrap:wrap;background:#fff;padding:16px;border-radius:12px;margin-bottom:18px}.filters label{display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:600}.filters input,.filters select{min-width:160px;min-height:44px;padding:9px 11px;border:1px solid #cbd5e1;border-radius:7px;font-size:16px}
.action-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:44px;border:0;border-radius:7px;padding:0 14px;background:#3498db;color:#fff;text-decoration:none;cursor:pointer;font-size:14px}.action-btn.secondary{background:#64748b}.action-btn.success{background:#16a34a}
.table-wrap{overflow-x:auto;background:#fff;border-radius:12px;box-shadow:0 4px 12px rgba(0,0,0,.06)}table{width:100%;min-width:1100px;border-collapse:collapse}th,td{padding:10px 12px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top;font-size:13px}th{background:#dbeafe;color:#1e3a8a}
.status-pill,.status-buku{display:inline-block;padding:4px 9px;border-radius:999px;font-weight:700;font-size:12px}.st-diajukan,.status-buku--belum{background:#fef3c7;color:#92400e}.st-diproses{background:#dbeafe;color:#1e40af}.st-selesai,.status-buku--sudah{background:#dcfce7;color:#166534}.st-ditolak{background:#fee2e2;color:#991b1b}
.detail{background:#fff;border-radius:12px;padding:18px;margin-bottom:18px;box-shadow:0 4px 12px rgba(0,0,0,.06)}.detail dl{display:grid;grid-template-columns:200px 1fr;gap:8px 14px;margin:0}.detail dt{font-weight:600;color:#475569}.detail dd{margin:0}.detail h3{margin:16px 0 8px;padding:8px 12px;background:#dbeafe;color:#1e3a8a;border-radius:6px;font-size:15px}
.pagination{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:18px}.pages{display:flex;gap:6px;flex-wrap:wrap}.page-link{display:inline-flex;align-items:center;min-height:44px;padding:0 12px;border:1px solid #cbd5e1;border-radius:7px;background:#fff;color:#334155;text-decoration:none}.page-link.active{background:#3498db;color:#fff;border-color:#3498db}.kosong{text-align:center;padding:28px}
@media(max-width:768px){.monitor{padding:18px 12px}.filters>*{width:100%}.filters input,.filters select{width:100%}.detail dl{grid-template-columns:1fr}.detail dt{margin-top:6px}}
@media print{.sidebar,.menu-toggle,.header,.tabs,.filters,.no-print{display:none!important}.main{margin:0!important}.monitor{padding:0}.table-wrap{box-shadow:none;overflow:visible}table{min-width:0}th,td{font-size:10px;padding:4px;border:1px solid #999}@page{size:A4 landscape;margin:10mm}}
</style></head><body><div class="layout"><aside class="sidebar"><div class="logo">Pelayanan Kependudukan</div><nav><ul><li><a href="dashboard_admin.php">Dashboard</a></li><li><a href="manajemen_operator.php">Manajemen Pengguna</a></li><li><a href="reset_password.php">Reset Password Pengguna</a></li><li><a href="verifikasi_pendaftaran.php">Verifikasi Pendaftaran</a></li><li><a href="laporan_admin.php">Laporan &amp; Analisis</a></li><li><a href="kinerja_operator.php">Kinerja Operator</a></li><li><a href="dokumen_belum_diterima.php">Dokumen Belum Diterima</a></li><li class="active"><a href="sip_pkk.php" aria-current="page">SIP PKK</a></li><li><a href="tanggapan_pemohon.php">Tanggapan Pemohon</a></li><li><a href="whistleblowing.php">Whistleblowing</a></li><li><a href="formulir.php">Formulir Kependudukan</a></li><li><a href="manajemen_formulir_digital.php">Manajemen Formulir Digital</a></li><li><a href="pengaturan_layanan.php">Pengaturan Layanan</a></li><li><a href="aktivasi_layanan.php">Aktivasi Layanan</a></li>
<li class="logout-item"><button id="logoutBtn" class="sidebar-btn">Logout</button></li></ul></nav></aside><div class="menu-toggle">☰</div><main class="main"><header class="header"><div class="left-header"><div class="title">SIP PKK</div><div style="color:#7f8c8d;font-size:14px"><i class="fas fa-people-roof"></i> Laporan peristiwa &amp; Buku Pokok Pemakaman semua desa</div></div><div class="user-info"><span>Hai, <?= e_pkk($_SESSION['nama'] ?? 'Admin') ?></span><button class="logout" id="logoutBtn2">Logout</button></div></header><section class="monitor">

<nav class="tabs" aria-label="Menu SIP PKK">
  <a class="tab <?= $tab === 'laporan' ? 'active' : '' ?>" href="?tab=laporan">Laporan Peristiwa</a>
  <a class="tab <?= $tab === 'pemakaman' ? 'active' : '' ?>" href="?tab=pemakaman">Buku Pokok Pemakaman</a>
  <a class="tab <?= $tab === 'dasawisma' ? 'active' : '' ?>" href="?tab=dasawisma">Petugas Dasawisma</a>
</nav>

<form class="filters" method="get">
  <input type="hidden" name="tab" value="<?= $tab ?>">
  <label>Kecamatan<select name="kecamatan" onchange="this.form.desa.value='0';this.form.submit()"><option value="0">Semua Kecamatan</option><?php foreach ($kecamatanList as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $kecamatanId === (int)$k['id'] ? 'selected' : '' ?>><?= e_pkk($k['nama_kecamatan']) ?></option><?php endforeach; ?></select></label>
  <label>Desa<select name="desa"><option value="0">Semua Desa</option><?php foreach ($desaList as $d): ?><option value="<?= (int)$d['id'] ?>" <?= $desaId === (int)$d['id'] ? 'selected' : '' ?>><?= e_pkk($d['nama_desa']) ?></option><?php endforeach; ?></select></label>
  <?php if ($tab !== 'dasawisma'): ?><label><?= $tab === 'pemakaman' ? 'Tahun Meninggal' : 'Tahun Lapor' ?><select name="tahun"><?php for ($t = (int)date('Y'); $t >= 2024; $t--): ?><option value="<?= $t ?>" <?= $tahun === $t ? 'selected' : '' ?>><?= $t ?></option><?php endfor; ?></select></label><?php endif; ?>
  <?php if ($tab === 'laporan'): ?>
  <label>Jenis<select name="jenis"><option value="">Semua Jenis</option><?php foreach ($jenisLabel as $v => $l): ?><option value="<?= $v ?>" <?= $jenis === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
  <label>Status<select name="status"><option value="">Semua Status</option><?php foreach (['diajukan', 'diproses', 'selesai', 'ditolak'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></label>
  <?php endif; ?>
  <label>Pencarian<input type="search" name="q" value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>" placeholder="Nama / NIK"></label>
  <button class="action-btn" type="submit"><i class="fas fa-search"></i> Cari</button>
  <a class="action-btn secondary" href="?tab=<?= $tab ?>">Reset</a>
  <?php if ($tab !== 'dasawisma'): ?><a class="action-btn success" href="<?= e_pkk($url(['export' => 'xls', 'detail' => null])) ?>"><i class="fas fa-file-excel"></i> Unduh Excel</a><?php endif; ?>
  <?php if ($tab === 'pemakaman'): ?><a class="action-btn secondary" href="<?= e_pkk($url(['cetak' => 1])) ?>" target="_blank" rel="noopener"><i class="fas fa-print"></i> Cetak</a><?php endif; ?>
</form>

<?php if ($tab === 'pemakaman'): ?>
  <h2 style="font-size:16px;margin:0 0 10px"><?= e_pkk($judul) ?></h2>
  <div class="table-wrap"><?= siprima_buku_pemakaman_tabel($rowsTampil, true, $cetakSemua ? 1 : $offset + 1) ?></div>
  <?php if ($cetakSemua): ?>
  <script>window.addEventListener('load', () => window.print());</script>
  <?php else: ?>
  <div class="pagination no-print"><span>Menampilkan <?= count($rowsTampil) ?> dari <?= $total ?> data · Halaman <?= $page ?> dari <?= $totalPages ?></span>
    <div class="pages"><?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?><a class="page-link <?= $p === $page ? 'active' : '' ?>" href="<?= e_pkk($url(['page' => $p])) ?>"><?= $p ?></a><?php endfor; ?></div>
  </div>
  <?php endif; ?>
  <p class="no-print" style="color:#64748b;font-size:13px">Laporan kematian tercatat sejak dikirim pelapor; laporan yang ditolak desa tidak ditampilkan.</p>
<?php elseif ($tab === 'dasawisma'): ?>
  <div class="table-wrap"><table>
    <thead><tr><th>No</th><th>Tgl Daftar</th><th>Nama</th><th>NIK</th><th>Email / HP</th><th>Wilayah Tugas</th><th>Status Akun</th><th>SK Ketua PKK</th></tr></thead>
    <tbody>
    <?php if (!$items): ?><tr><td colspan="8" class="kosong">Belum ada petugas dasawisma yang mendaftar.</td></tr><?php endif; ?>
    <?php foreach ($items as $i => $r): ?>
      <tr>
        <td><?= $offset + $i + 1 ?></td><td><?= e_pkk($r['created_at']) ?></td><td><?= e_pkk($r['nama']) ?></td><td><?= e_pkk($r['nik']) ?></td>
        <td><?= e_pkk($r['email']) ?><br><small><?= e_pkk($r['no_hp']) ?></small></td>
        <td><?= e_pkk($r['nama_desa'] . ' / ' . $r['nama_kecamatan']) ?></td>
        <td><span class="status-pill <?= $r['is_active'] ? 'st-selesai' : 'st-ditolak' ?>"><?= $r['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
        <td><?php if ($r['sk_url']): ?><a class="action-btn" href="<?= e_pkk($r['sk_url']) ?>" target="_blank" rel="noopener"><i class="fas fa-file-pdf"></i> Lihat SK</a><?php else: ?>-<?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="pagination"><span>Menampilkan <?= count($items) ?> dari <?= $total ?> petugas · Halaman <?= $page ?> dari <?= $totalPages ?></span>
    <div class="pages"><?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?><a class="page-link <?= $p === $page ? 'active' : '' ?>" href="<?= e_pkk($url(['page' => $p])) ?>"><?= $p ?></a><?php endfor; ?></div>
  </div>
  <p class="no-print" style="color:#64748b;font-size:13px">Pendaftaran petugas dasawisma langsung aktif tanpa verifikasi; periksa SK yang dilampirkan untuk memastikan kesesuaian wilayah tugas.</p>
<?php else: ?>
  <?php if ($detail): ?>
  <div class="detail">
    <a class="action-btn secondary" href="<?= e_pkk($url(['detail' => null, 'page' => $page])) ?>">← Kembali ke daftar</a>
    <h3>Laporan #<?= (int)$detail['id_lapor'] ?> · <?= e_pkk($jenisLabel[$detail['jenis_peristiwa']] ?? $detail['jenis_peristiwa']) ?> · <span class="status-pill st-<?= e_pkk($detail['status']) ?>"><?= e_pkk(ucfirst((string)$detail['status'])) ?></span></h3>
    <dl>
      <dt>Pelapor</dt><dd><?= e_pkk($detail['nama_pelapor']) ?> (<?= e_pkk($detail['no_hp']) ?>)</dd>
      <dt>Wilayah</dt><dd><?= e_pkk($detail['nama_desa'] . ' / ' . $detail['nama_kecamatan']) ?></dd>
      <dt>Tanggal Lapor</dt><dd><?= e_pkk($detail['created_at']) ?></dd>
      <dt>Nama Subjek</dt><dd><?= e_pkk($detail['nama_subjek']) ?></dd>
      <dt>NIK Subjek</dt><dd><?= e_pkk($detail['nik_subjek']) ?></dd>
      <dt>Tempat / Tgl Peristiwa</dt><dd><?= e_pkk($detail['tempat_lahir_mati'] . ', ' . $detail['tanggal_lahir_mati']) ?></dd>
      <dt>Nama Ayah / Ibu</dt><dd><?= e_pkk($detail['nama_ayah'] . ' / ' . $detail['nama_ibu']) ?></dd>
      <?php if ($detail['jenis_peristiwa'] === 'lahir'): ?>
      <dt>Jenis Kelamin / Anak Ke-</dt><dd><?= e_pkk((['L' => 'Laki-laki', 'P' => 'Perempuan'][$detail['jenis_kelamin'] ?? ''] ?? '-') . ' / ' . ($detail['anak_ke'] ?? '-')) ?></dd>
      <dt>NIK Ayah / Ibu</dt><dd><?= e_pkk(($detail['nik_ayah'] ?? '-') . ' / ' . ($detail['nik_ibu'] ?? '-')) ?></dd>
      <?php elseif ($detail['jenis_peristiwa'] === 'pindah_datang'): ?>
      <dt>Alamat Asal</dt><dd><?= e_pkk($detail['alamat_asal'] ?? null) ?></dd>
      <dt>Alamat Tujuan</dt><dd><?= e_pkk($detail['alamat_tujuan'] ?? null) ?></dd>
      <?php endif; ?>
      <dt>Keterangan</dt><dd><?= e_pkk($detail['keterangan']) ?></dd>
      <?php if ($detail['alasan']): ?><dt>Alasan Penolakan</dt><dd><?= e_pkk($detail['alasan']) ?></dd><?php endif; ?>
      <dt>Permohonan Tertaut</dt><dd><?= e_pkk($detail['permohonan_id'] ? siprima_laporan_layanan_label((string)$detail['permohonan_tabel']) . ' #' . $detail['permohonan_id'] : 'Belum ada') ?></dd>
    </dl>
    <?php if ($detail['jenis_peristiwa'] === 'mati'): ?>
    <h3>Data Buku Pokok Pemakaman</h3>
    <dl><?php foreach (siprima_pemakaman_isian() as $k => [$label]): ?><dt><?= e_pkk($label) ?></dt><dd><?= e_pkk($detail[$k] ?? null) ?></dd><?php endforeach; ?></dl>
    <?php endif; ?>
    <h3>Dokumen</h3>
    <?php if (!$dokumen): ?><p>-</p><?php endif; ?>
    <?php foreach ($dokumen as $doc): $path = (string)($doc['path'] ?? ''); $nama = (string)($doc['original_name'] ?? $doc['type'] ?? 'dokumen'); ?>
      <p><a href="view_dokumen.php?path=<?= rawurlencode($path) ?>&amp;name=<?= rawurlencode($nama) ?>" target="_blank" rel="noopener"><i class="fas fa-file"></i> <?= e_pkk($nama) ?></a></p>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="table-wrap"><table>
    <thead><tr><th>No</th><th>Tgl Lapor</th><th>Jenis</th><th>Subjek</th><th>Pelapor</th><th>Desa / Kecamatan</th><th>Status</th><th>Permohonan Tertaut</th><th>Aksi</th></tr></thead>
    <tbody>
    <?php if (!$items): ?><tr><td colspan="9" class="kosong">Tidak ada laporan yang sesuai.</td></tr><?php endif; ?>
    <?php foreach ($items as $i => $r): ?>
      <tr>
        <td><?= $offset + $i + 1 ?></td><td><?= e_pkk($r['created_at']) ?></td><td><?= e_pkk($jenisLabel[$r['jenis_peristiwa']] ?? $r['jenis_peristiwa']) ?></td>
        <td><?= e_pkk($r['nama_subjek']) ?><br><small><?= e_pkk($r['nik_subjek']) ?></small></td><td><?= e_pkk($r['nama_pelapor']) ?></td>
        <td><?= e_pkk($r['nama_desa'] . ' / ' . $r['nama_kecamatan']) ?></td>
        <td><span class="status-pill st-<?= e_pkk($r['status']) ?>"><?= e_pkk(ucfirst((string)$r['status'])) ?></span></td>
        <td><?= e_pkk($r['permohonan_id'] ? siprima_laporan_layanan_label((string)$r['permohonan_tabel']) . ' #' . $r['permohonan_id'] : '') ?></td>
        <td><a class="action-btn" href="<?= e_pkk($url(['detail' => $r['id_lapor'], 'page' => $page])) ?>">Detail</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="pagination"><span>Menampilkan <?= count($items) ?> dari <?= $total ?> laporan · Halaman <?= $page ?> dari <?= $totalPages ?></span>
    <div class="pages"><?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?><a class="page-link <?= $p === $page ? 'active' : '' ?>" href="<?= e_pkk($url(['page' => $p])) ?>"><?= $p ?></a><?php endfor; ?></div>
  </div>
<?php endif; ?>
</section></main></div><div class="modal-overlay" id="logoutModal"><div class="modal-box"><h3>Konfirmasi Logout</h3><p>Apakah Anda yakin ingin logout?</p><div class="modal-actions"><button id="confirmLogout" class="btn-yes">Ya, Logout</button><button id="cancelLogout" class="btn-no">Batal</button></div></div></div><script>document.addEventListener('DOMContentLoaded',()=>{const sidebar=document.querySelector('.sidebar');document.querySelector('.menu-toggle')?.addEventListener('click',()=>sidebar?.classList.toggle('open'));const modal=document.getElementById('logoutModal');const show=()=>{modal?.classList.add('show');document.body.style.overflow='hidden';};const hide=()=>{modal?.classList.remove('show');document.body.style.overflow='';};document.getElementById('logoutBtn')?.addEventListener('click',show);document.getElementById('logoutBtn2')?.addEventListener('click',show);document.getElementById('cancelLogout')?.addEventListener('click',hide);document.getElementById('confirmLogout')?.addEventListener('click',()=>location.href='../logout.php');modal?.addEventListener('click',e=>{if(e.target===modal)hide();});});</script></body></html>
