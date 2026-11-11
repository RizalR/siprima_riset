<?php
// Buku Pokok Pemakaman desa (SIP PKK): dibaca langsung dari laporan kematian warga/Dasawisma.
require_once '../error_handler.php';
include '../../app/middleware/petugas_desa_only.php';
include '../../app/config/koneksi.php';
require_once __DIR__ . '/../functions/sip_pkk.php';

$stmt = $koneksi->prepare('SELECT u.id_desa, d.nama_desa, k.nama_kecamatan FROM tb_users u
    LEFT JOIN tb_desa d ON u.id_desa = d.id LEFT JOIN tb_kecamatan k ON u.id_kecamatan = k.id WHERE u.id = ?');
$user_id = (int)$_SESSION['id_user'];
$stmt->bind_param('i', $user_id);
$stmt->execute();
$wilayah = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

$tahun = (int)($_GET['tahun'] ?? date('Y'));
$q = trim((string)($_GET['q'] ?? ''));
$rows = siprima_buku_pemakaman($koneksi, [
    'tahun' => $tahun,
    'q' => $q,
    'desa_petugas' => [(int)($wilayah['id_desa'] ?? 0), (string)($wilayah['nama_desa'] ?? '')],
]);
$judul = 'BUKU POKOK PEMAKAMAN DESA ' . ($wilayah['nama_desa'] ?? '-') . ' KECAMATAN ' . ($wilayah['nama_kecamatan'] ?? '-') . " TAHUN {$tahun}";

if (($_GET['export'] ?? '') === 'xls') {
    siprima_buku_pemakaman_xls($rows, $judul, 'buku_pemakaman_' . ($wilayah['nama_desa'] ?? 'desa') . "_{$tahun}");
}
// Layar dipaginasi 20 data; mode cetak menampilkan semua baris sesuai filter.
$perPage = 20;
$page = max(1, (int)($_GET['page'] ?? 1));
$cetakSemua = ($_GET['cetak'] ?? '') === '1';
$total = count($rows);
$totalPages = max(1, (int)ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$rowsTampil = $cetakSemua ? $rows : array_slice($rows, $offset, $perPage);
$urlBuku = static fn(array $ubah = []): string => '?' . http_build_query(array_merge(['tahun' => $tahun, 'q' => $q], $ubah));
$esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Buku Pokok Pemakaman</title>
  <!-- Tata letak dasar (sidebar, header, modal) sama dengan halaman Laporan Peristiwa -->
  <link rel="stylesheet" href="css/petugas_desa_lapor_peristiwa.css?v=20261023-1">
  <link rel="stylesheet" href="css/petugas_desa_shell.css?v=20260825-1">
  <link rel="stylesheet" href="css/petugas_desa_buku_pemakaman.css?v=20261111-1">
</head>
<body class="petugas-desa-ui">
  <div class="layout">
    <?php include __DIR__ . '/petugas_desa_sidebar.php'; ?>
    <div class="menu-toggle">☰</div>
    <main class="main">
      <header class="header petugas-desa-header">
        <?php
        require_once __DIR__ . '/petugas_desa_header_brand.php';
        render_petugas_desa_header_brand('Buku Pokok Pemakaman', 'Adminduk Dari Desa (ADD)');
        ?>
        <div class="user-info">
          Hai, <?= $esc($_SESSION['nama'] ?? '') ?>
          <button class="logout" id="logoutBtn2">Logout</button>
        </div>
      </header>

      <section class="content buku-pemakaman">
        <h2 class="buku-judul"><?= $esc($judul) ?></h2>
        <p class="buku-info">Laporan kematian dari warga/Dasawisma dan akta kematian yang diajukan petugas desa langsung tercatat di sini.
          <strong>Belum diverifikasi</strong> = laporan belum ditindaklanjuti desa, atau akta belum diproses Dukcapil. Data yang ditolak tidak ditampilkan.</p>

        <form class="buku-filter" method="get">
          <label>Tahun Meninggal
            <select name="tahun">
              <?php for ($t = (int)date('Y'); $t >= 2024; $t--): ?>
              <option value="<?= $t ?>" <?= $tahun === $t ? 'selected' : '' ?>><?= $t ?></option>
              <?php endfor; ?>
            </select>
          </label>
          <label>Cari Nama / NIK
            <input type="search" name="q" value="<?= $esc($q) ?>" placeholder="Nama atau NIK">
          </label>
          <button type="submit" class="buku-btn">Cari</button>
          <a class="buku-btn buku-btn--hijau" href="<?= $esc($urlBuku(['export' => 'xls'])) ?>">Unduh Excel</a>
          <a class="buku-btn buku-btn--abu" href="<?= $esc($urlBuku(['cetak' => 1])) ?>" target="_blank" rel="noopener">Cetak</a>
        </form>

        <p class="buku-jumlah"><?= count($rows) ?> data</p>
        <div class="buku-tabel-wrap"><?= siprima_buku_pemakaman_tabel($rowsTampil, false, $cetakSemua ? 1 : $offset + 1) ?></div>
        <?php if ($cetakSemua): ?>
        <script>window.addEventListener('load', () => window.print());</script>
        <?php else: ?>
        <nav class="buku-pagination" aria-label="Halaman buku pemakaman">
          <span>Menampilkan <?= count($rowsTampil) ?> dari <?= $total ?> data · Halaman <?= $page ?> dari <?= $totalPages ?></span>
          <div class="buku-pages">
            <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
            <a class="<?= $p === $page ? 'aktif' : '' ?>" href="<?= $esc($urlBuku(['page' => $p])) ?>"<?= $p === $page ? ' aria-current="page"' : '' ?>><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </nav>
        <?php endif; ?>
      </section>
    </main>
  </div>

  <div class="modal-overlay" id="logoutModal">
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
  document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.querySelector('.sidebar');
    document.querySelector('.menu-toggle')?.addEventListener('click', () => sidebar?.classList.toggle('open'));
    const modal = document.getElementById('logoutModal');
    const show = () => modal?.classList.add('show');
    const hide = () => modal?.classList.remove('show');
    document.getElementById('logoutBtn')?.addEventListener('click', show);
    document.getElementById('logoutBtn2')?.addEventListener('click', show);
    document.getElementById('cancelLogout')?.addEventListener('click', hide);
    document.getElementById('confirmLogout')?.addEventListener('click', () => { location.href = '../logout.php'; });
  });
  </script>
<?php include __DIR__ . '/petugas_desa_mobile_bottom_nav.php'; ?>
</body>
</html>
