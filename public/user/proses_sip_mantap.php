<?php

declare(strict_types=1);

// Menu operator SIP MANTAP: daftar laporan warga rentan per kecamatan tugas, detail (data warga, wali, berkas,
// riwayat), dan ubah status diajukan -> diverifikasi -> dijadwalkan (jadwal kunjungan) -> selesai, atau ditolak.
// Hanya untuk operator bertipe kecamatan.
require_once __DIR__.'/../error_handler.php';
require_once __DIR__.'/../../app/middleware/operator_only.php';
require_once __DIR__.'/../functions/sip_mantap.php';
require_once __DIR__.'/service_tracking.php';
require_once __DIR__.'/../functions/sumber_pemohon.php';

$kecIds = kd_operator_kecamatan_ids();
if (! $kecIds) {
    http_response_code(403);
    exit('Menu SIP MANTAP hanya untuk operator kecamatan.');
}
$operatorId = (int) ($_SESSION['id_user'] ?? 0);
$wilayahTugas = implode(', ', array_map('strval', (array) ($_SESSION['kecamatan_nama'] ?? [])));
if (count($kecIds) >= 14) {
    $wilayahTugas = 'Semua Kecamatan';
}

// === Aksi POST: ubah status / komentar (PRG) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (! csrf_validate()) {
        http_response_code(403);
        exit('Permintaan tidak valid.');
    }
    $postId = (int) ($_POST['id'] ?? 0);
    try {
        $aksi = (string) ($_POST['action'] ?? '');
        if ($aksi === 'komentar') {
            sm_operator_komentar($koneksi, $kecIds, $postId, $operatorId, is_string($_POST['pesan'] ?? null) ? $_POST['pesan'] : '');
            $_SESSION['success_message'] = 'Komentar berhasil dikirim.';
        } elseif ($aksi === 'change_status') {
            $updated = sm_operator_change_status($koneksi, $kecIds, $postId, $operatorId, (string) ($_POST['expected_status'] ?? ''), (string) ($_POST['status'] ?? ''), $_POST, wbs_uploaded_files('hasil'));
            $_SESSION['success_message'] = 'Status diubah menjadi '.sm_status_label((string) $updated['status']).'.';
        } else {
            throw new InvalidArgumentException('Aksi tidak dikenali.');
        }
    } catch (Throwable $exception) {
        error_log('SIP_MANTAP_OPERATOR_ACTION_FAILED operator_id='.$operatorId.' reason='.$exception->getMessage());
        $_SESSION['error_message'] = $exception instanceof InvalidArgumentException ? $exception->getMessage() : 'Permintaan belum dapat diproses. Silakan coba lagi.';
    }
    header('Location: proses_sip_mantap.php'.($postId > 0 ? '?detail_id='.$postId : ''));
    exit;
}

$flashSuccess = $_SESSION['success_message'] ?? null;
$flashError = $_SESSION['error_message'] ?? null;
unset($_SESSION['success_message'], $_SESSION['error_message']);

// === Detail ===
$detail = null;
$notFound = false;
if (isset($_GET['detail_id'])) {
    $detail = sm_operator_get($koneksi, (int) $_GET['detail_id'], $kecIds);
    if ($detail === null) {
        $notFound = true;
    } else {
        $lampiran = sm_lampiran($koneksi, (int) $detail['id']);
        $akun = kd_akun_pemohon($koneksi, (int) $detail['id_user']);
        $stmt = $koneksi->prepare('SELECT role FROM tb_users WHERE id=? LIMIT 1');
        if ($stmt) {
            $ownerId = (int) $detail['id_user'];
            $stmt->bind_param('i', $ownerId);
            $stmt->execute();
            $akun['role'] = (string) ($stmt->get_result()->fetch_assoc()['role'] ?? '');
            $stmt->close();
        }
        $nextStatuses = sm_next_statuses((string) $detail['status']);
        $riwayat = serviceTrackingHistory($koneksi, SM_TABEL, (int) $detail['id'], true);
        $komentarList = sm_komentar($koneksi, (int) $detail['id']);
    }
}

// === Daftar ===
$perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));
$filterStatus = (string) ($_GET['status'] ?? '');
if (! isset(sm_statuses()[$filterStatus])) {
    $filterStatus = '';
}
$filterKategori = (string) ($_GET['kategori'] ?? '');
if (! isset(sm_kategori()[$filterKategori])) {
    $filterKategori = '';
}
$search = trim((string) ($_GET['search'] ?? ''));
$list = ['rows' => [], 'total' => 0, 'stats' => []];
$totalPages = 0;
if (! isset($_GET['detail_id'])) {
    $list = sm_operator_list($koneksi, $kecIds, $filterStatus, $filterKategori, $search, $page, $perPage);
    $totalPages = (int) ceil($list['total'] / $perPage);
    if ($totalPages > 0 && $page > $totalPages) {
        $page = $totalPages;
        $list = sm_operator_list($koneksi, $kecIds, $filterStatus, $filterKategori, $search, $page, $perPage);
    }
}
$stats = $list['stats'];
$kembaliQuery = http_build_query(['page' => $page, 'status' => $filterStatus, 'kategori' => $filterKategori, 'search' => $search]);
$telWali = static fn (string $hp): string => 'tel:'.preg_replace('/[^0-9+]/', '', $hp);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIP MANTAP - Operator</title>
    <link rel="icon" type="image/png" href="../assets/sip-mantap-192.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/proses_pengajuan.css?v=20261204-1">
    <link rel="stylesheet" href="css/konsultasi_data.css?v=20261025-1">
    <link rel="stylesheet" href="css/sip_mantap.css?v=20261209-1">
    <link rel="stylesheet" href="../assets/css/operator_document_preview.css?v=20260824-1">
    <link rel="stylesheet" href="../assets/css/service-timeline.css?v=20260908-2">
    <style>
        .main { min-width: 0; }
        .table-section table { min-width: 760px; }
        .filter-group input[type="text"], .filter-group select, .status-select, .sm-status-form input, .sm-status-form textarea {
            min-height: 44px; font-size: 16px; padding: 10px 12px; box-sizing: border-box;
            border: 1px solid #d1d5db; border-radius: 6px; background: #fff; width: 100%; min-width: 0; max-width: 100%;
        }
        .btn-filter, .btn-reset, .btn-detail, .update-btn { min-height: 44px; display: inline-flex; align-items: center; justify-content: center; }
        .dokumen-actions .btn-preview, .dokumen-actions .btn-download { min-height: 44px; display: inline-flex; align-items: center; }
        @media (max-width: 768px) { .header .left-header { padding-left: 56px; text-align: left; } }
    </style>
    <link rel="stylesheet" href="css/operator_bersama.css?v=20261203-2">
</head>
<body>
<div class="layout">
    <?php $operatorHalamanAktif = 'sip_mantap'; include __DIR__ . '/operator_sidebar.php'; ?>

    <div class="menu-toggle">☰</div>

    <main class="main">
        <header class="header">
            <div class="left-header">
                <div class="title sm-judul"><img class="sm-logo sm-logo--kecil" src="../assets/sip-mantap-192.png" alt="" width="36" height="36">SIP MANTAP - Operator</div>
                <div class="subtitle">Wilayah Tugas: <?= kd_h($wilayahTugas) ?></div>
            </div>
            <div class="user-info">
                Hai, <?= kd_h($_SESSION['nama'] ?? '') ?>
                <?php include __DIR__.'/notification_widget.php'; ?>
                <button class="logout" id="logoutBtn2">Logout</button>
            </div>
        </header>

        <section class="content">
            <?php if ($flashSuccess): ?><div class="toast toast-success"><?= kd_h($flashSuccess) ?></div><?php endif; ?>
            <?php if ($flashError): ?><div class="toast toast-error"><?= kd_h($flashError) ?></div><?php endif; ?>

            <?php if ($notFound): ?>
                <a href="proses_sip_mantap.php" class="btn-back"><i>←</i> Kembali ke Daftar Laporan</a>
                <div class="empty-state">
                    <i>🔒</i>
                    <h4>Laporan tidak ditemukan</h4>
                    <p>Laporan tidak ada atau bukan dari wilayah tugas Anda.</p>
                </div>

            <?php elseif ($detail): ?>
                <a href="proses_sip_mantap.php?<?= kd_h($kembaliQuery) ?>" class="btn-back"><i>←</i> Kembali ke Daftar Laporan</a>
                <div class="kd-head">
                    <h1>Laporan <?= kd_h($detail['kode']) ?></h1>
                    <span class="kd-status <?= kd_h($detail['status']) ?>"><?= kd_h(sm_status_label((string) $detail['status'])) ?></span>
                </div>

                <div class="kd-card">
                    <h2>Data Warga yang Dilaporkan</h2>
                    <dl class="kd-dl">
                        <dt>Nama</dt><dd><?= kd_h($detail['nama']) ?></dd>
                        <dt>NIK</dt><dd><?= kd_h($detail['nik'] ?: '-') ?></dd>
                        <dt>Tempat, tanggal lahir</dt><dd><?= kd_h($detail['tempat_lahir']) ?>, <?= kd_h(sm_format_tanggal($detail['tanggal_lahir'])) ?></dd>
                        <dt>Kategori</dt><dd><?= kd_h(sm_kategori()[$detail['kategori']] ?? $detail['kategori']) ?></dd>
                        <dt>Kecamatan / Desa</dt><dd><?= kd_h($detail['nama_kecamatan']) ?> / <?= kd_h($detail['nama_desa']) ?></dd>
                        <dt>Alamat</dt><dd class="kd-prewrap"><?= kd_h($detail['alamat']) ?></dd>
                        <dt>Wali</dt><dd><?= kd_h($detail['nama_wali']) ?> · <a href="<?= kd_h($telWali((string) $detail['hp_wali'])) ?>" class="sm-tel"><?= kd_h($detail['hp_wali']) ?></a></dd>
                        <dt>Keterangan</dt><dd class="kd-prewrap"><?= kd_h($detail['keterangan']) ?></dd>
                        <dt>Dilaporkan oleh</dt><dd><?= kd_h($akun['nama'] ?? '-') ?><?= ! empty($akun['no_hp']) ? ' · '.kd_h($akun['no_hp']) : '' ?><?= sumberPemohonBadge($akun['role'] ?? null) ?></dd>
                        <dt>Tanggal laporan</dt><dd><?= kd_h(kd_format_datetime($detail['created_at'])) ?></dd>
                        <?php if (! empty($detail['jadwal_kunjungan'])): ?><dt>Jadwal kunjungan</dt><dd><?= kd_h(kd_format_datetime($detail['jadwal_kunjungan'])) ?></dd><?php endif; ?>
                    </dl>
                </div>

                <div class="dokumen-section">
                    <h3><i class="fa-solid fa-images" aria-hidden="true"></i> Foto &amp; Dokumen</h3>
                    <?php if (! $lampiran): ?>
                        <p class="kd-empty">Tidak ada berkas.</p>
                    <?php else: ?>
                        <div class="dokumen-grid"><?php foreach ($lampiran as $berkas) echo kd_dokumen_kartu($berkas, '../sip_mantap_file.php', sm_jenis_label((string) $berkas['jenis'])); ?></div>
                    <?php endif; ?>
                </div>

                <?php if ($detail['status'] === 'ditolak' && trim((string) ($detail['alasan'] ?? '')) !== ''): ?>
                <div class="kd-card sm-ditolak" style="margin-top:20px">
                    <h2>Alasan Penolakan</h2>
                    <div class="kd-prewrap"><?= kd_h($detail['alasan']) ?></div>
                </div>
                <?php elseif (trim((string) ($detail['catatan'] ?? '')) !== ''): ?>
                <div class="kd-card<?= $detail['status'] === 'selesai' ? ' kd-catatan' : '' ?>" style="margin-top:20px">
                    <h2><?= $detail['status'] === 'selesai' ? 'Hasil Pelayanan' : 'Catatan Status Terakhir' ?></h2>
                    <div class="kd-prewrap"><?= kd_h($detail['catatan']) ?></div>
                </div>
                <?php endif; ?>

                <div class="status-form-container">
                    <h3><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> Ubah Status Laporan</h3>
                    <?php if ($nextStatuses): ?>
                        <p class="kd-privasi">Status saat ini <strong><?= kd_h(sm_status_label((string) $detail['status'])) ?></strong>. Alur: Diajukan, Diverifikasi, Dijadwalkan (kunjungan), lalu Selesai. Laporan dapat Ditolak sebelum Selesai. Catatan dan alasan terlihat oleh pelapor.</p>
                        <form method="POST" enctype="multipart/form-data" class="sm-status-form" id="smStatusForm">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="change_status">
                            <input type="hidden" name="id" value="<?= (int) $detail['id'] ?>">
                            <input type="hidden" name="expected_status" value="<?= kd_h($detail['status']) ?>">
                            <label for="smStatus">Status berikutnya</label>
                            <select name="status" id="smStatus" class="status-select" required>
                                <?php foreach ($nextStatuses as $i => $status): ?>
                                    <option value="<?= kd_h($status) ?>"<?= $i === 0 ? ' selected' : '' ?>><?= kd_h(sm_status_label($status)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div data-untuk="dijadwalkan">
                                <label for="smJadwal">Tanggal &amp; jam kunjungan <span style="color:#dc2626">*</span></label>
                                <input type="datetime-local" id="smJadwal" name="jadwal_kunjungan">
                            </div>
                            <div data-untuk="diverifikasi dijadwalkan selesai">
                                <label for="smCatatan">Catatan <span data-wajib-untuk="dijadwalkan selesai" style="color:#dc2626">*</span></label>
                                <textarea id="smCatatan" name="catatan" rows="4" maxlength="<?= SM_MAX_CATATAN ?>" placeholder="Verifikasi: catatan opsional. Dijadwalkan: petugas yang berkunjung / hal yang perlu disiapkan. Selesai: dokumen yang diproses / hasil pelayanan."></textarea>
                            </div>
                            <div data-untuk="selesai">
                                <label for="smHasil">Unggah hasil (opsional)</label>
                                <?php for ($i = 1; $i <= SM_MAX_HASIL; $i++): ?>
                                    <input type="file"<?= $i === 1 ? ' id="smHasil"' : '' ?> name="hasil[]" accept="image/jpeg,image/png,application/pdf,.jpg,.jpeg,.png,.pdf" aria-label="Berkas hasil <?= $i ?>" style="margin-bottom:6px;">
                                <?php endfor; ?>
                                <small>Maksimal <?= SM_MAX_HASIL ?> berkas JPG, PNG, atau PDF (5 MB per berkas), misalnya foto kegiatan atau dokumen yang terbit.</small>
                            </div>
                            <div data-untuk="ditolak">
                                <label for="smAlasan">Alasan penolakan <span style="color:#dc2626">*</span></label>
                                <textarea id="smAlasan" name="alasan" rows="3" maxlength="<?= SM_MAX_ALASAN ?>"></textarea>
                            </div>
                            <button type="submit" class="update-btn">Simpan Status</button>
                        </form>
                    <?php else: ?>
                        <p class="kd-empty">Laporan sudah <?= kd_h(strtolower(sm_status_label((string) $detail['status']))) ?><?= $detail['status'] === 'selesai' && ! empty($detail['selesai_at']) ? ' pada '.kd_h(kd_format_datetime($detail['selesai_at'])) : '' ?>.</p>
                    <?php endif; ?>
                </div>

                <section class="operator-service-activity" aria-label="Riwayat pelayanan">
                    <div class="operator-service-history">
                        <?= serviceTrackingHtml($riwayat, true, (string) $detail['status']) ?>
                    </div>
                    <div class="dokumen-section operator-service-comments">
                        <h3><i class="fa-regular fa-comments" aria-hidden="true"></i> Komentar Pelapor &amp; Operator</h3>
                        <?php if (! $komentarList): ?>
                            <p class="kd-empty">Belum ada komentar.</p>
                        <?php else: ?>
                            <div class="kd-thread">
                                <?php foreach ($komentarList as $komentar): ?>
                                    <?php $peran = (string) ($komentar['penulis_role'] ?? 'operator'); ?>
                                    <article class="kd-bubble<?= $peran !== 'operator' ? ' dari-pemohon' : '' ?>">
                                        <div class="kd-bubble-meta"><span><strong><?= kd_h($komentar['nama_penulis'] ?: kd_penulis_label($peran)) ?></strong> (<?= kd_h(kd_penulis_label($peran)) ?>)</span><span><?= kd_h(kd_format_datetime($komentar['created_at'])) ?></span></div>
                                        <div class="kd-prewrap"><?= kd_h($komentar['pesan']) ?></div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="proses_sip_mantap.php" class="kd-form-ops" style="margin-top:16px;padding-top:16px;border-top:1px solid #e5e7eb;">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="komentar">
                            <input type="hidden" name="id" value="<?= (int) $detail['id'] ?>">
                            <label for="smKomentar">Tulis komentar untuk pelapor</label>
                            <textarea id="smKomentar" name="pesan" rows="4" minlength="3" maxlength="<?= KD_MAX_JAWABAN ?>" required placeholder="Tuliskan klarifikasi atau petunjuk untuk pelapor..."></textarea>
                            <small style="display:block;color:#6b7280;margin:5px 0 12px;">3-<?= KD_MAX_JAWABAN ?> karakter, hanya teks. Komentar tetap dapat dikirim setelah laporan Selesai atau Ditolak.</small>
                            <button type="submit" class="kd-btn">Kirim Komentar</button>
                        </form>
                    </div>
                </section>

            <?php else: ?>
                <div class="wilayah-info">
                    <div class="wilayah-icon">📍</div>
                    <div class="wilayah-text"><h4>Wilayah Tugas Anda</h4><p><?= kd_h($wilayahTugas) ?></p></div>
                </div>

                <div class="stats-cards">
                    <div class="stat-card total"><h3>Total Laporan</h3><div class="count"><?= (int) ($stats['total'] ?? 0) ?></div></div>
                    <div class="stat-card diajukan"><h3>Diajukan</h3><div class="count"><?= (int) ($stats['diajukan'] ?? 0) ?></div></div>
                    <div class="stat-card diproses"><h3>Diverifikasi</h3><div class="count"><?= (int) ($stats['diverifikasi'] ?? 0) ?></div></div>
                    <div class="stat-card diproses"><h3>Dijadwalkan</h3><div class="count"><?= (int) ($stats['dijadwalkan'] ?? 0) ?></div></div>
                    <div class="stat-card selesai"><h3>Selesai</h3><div class="count"><?= (int) ($stats['selesai'] ?? 0) ?></div></div>
                    <div class="stat-card ditolak"><h3>Ditolak</h3><div class="count"><?= (int) ($stats['ditolak'] ?? 0) ?></div></div>
                </div>

                <div class="filter-section">
                    <h3>Filter Laporan</h3>
                    <form method="GET" class="filters">
                        <div class="filter-group">
                            <label for="search">Cari Nama / NIK / Kode / Wali</label>
                            <input type="text" name="search" id="search" value="<?= kd_h($search) ?>" placeholder="Nama, NIK, kode, atau nama wali">
                        </div>
                        <div class="filter-group">
                            <label for="status">Status</label>
                            <select name="status" id="status">
                                <option value="">Semua Status</option>
                                <?php foreach (sm_statuses() as $value => $label): ?>
                                    <option value="<?= kd_h($value) ?>"<?= $filterStatus === $value ? ' selected' : '' ?>><?= kd_h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label for="kategori">Kategori</label>
                            <select name="kategori" id="kategori">
                                <option value="">Semua Kategori</option>
                                <?php foreach (sm_kategori() as $value => $label): ?>
                                    <option value="<?= kd_h($value) ?>"<?= $filterKategori === $value ? ' selected' : '' ?>><?= kd_h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn-filter">Terapkan Filter</button>
                        <a href="proses_sip_mantap.php" class="btn-reset">Reset Filter</a>
                    </form>
                </div>

                <div class="table-section">
                    <h2>Daftar Laporan SIP MANTAP <span class="table-count">Total: <?= (int) $list['total'] ?> data | Halaman <?= $page ?> dari <?= max(1, $totalPages) ?></span></h2>
                    <?php if (! $list['rows']): ?>
                        <div class="empty-state"><i>📭</i><h4>Tidak ada laporan ditemukan</h4><p>Tidak ada laporan dari wilayah tugas Anda dengan filter yang dipilih.</p></div>
                    <?php else: ?>
                        <div class="kd-table-scroll">
                        <table>
                            <thead><tr><th>No</th><th>Tanggal</th><th>Warga</th><th>Kategori</th><th>Kecamatan / Desa</th><th>Pelapor</th><th>Status</th><th>Aksi</th></tr></thead>
                            <tbody>
                                <?php $no = ($page - 1) * $perPage + 1; ?>
                                <?php foreach ($list['rows'] as $row): ?>
                                    <tr>
                                        <td><?= $no++ ?></td>
                                        <td><?= kd_h(kd_format_datetime($row['created_at'])) ?><br><small><?= kd_h($row['kode']) ?></small></td>
                                        <td><?= kd_h($row['nama']) ?><?php if ($row['nik']): ?><br><small><?= kd_h($row['nik']) ?></small><?php endif; ?></td>
                                        <td><?= kd_h(sm_kategori()[$row['kategori']] ?? $row['kategori']) ?></td>
                                        <td><?= kd_h($row['nama_kecamatan']) ?> / <?= kd_h($row['nama_desa']) ?></td>
                                        <td><?= kd_h($row['nama_pelapor'] ?? '-') ?><?= sumberPemohonBadge($row['role_pelapor'] ?? null) ?></td>
                                        <td><span class="kd-status <?= kd_h($row['status']) ?>"><?= kd_h(sm_status_label((string) $row['status'])) ?></span><?php if ($row['status'] === 'dijadwalkan' && $row['jadwal_kunjungan']): ?><br><small><?= kd_h(kd_format_datetime($row['jadwal_kunjungan'])) ?></small><?php endif; ?></td>
                                        <td><a href="?detail_id=<?= (int) $row['id'] ?>&amp;<?= kd_h($kembaliQuery) ?>" class="btn-detail">Detail</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>

                        <?php if ($totalPages > 1): ?>
                        <div class="pagination">
                            <div class="pagination-info">Halaman <?= $page ?> dari <?= $totalPages ?></div>
                            <div class="pagination-links">
                                <?php if ($page > 1): ?><a href="?<?= kd_h(http_build_query(array_merge($_GET, ['page' => $page - 1]))) ?>" class="pagination-link">← Prev</a><?php else: ?><span class="pagination-link disabled">← Prev</span><?php endif; ?>
                                <?php if ($page < $totalPages): ?><a href="?<?= kd_h(http_build_query(array_merge($_GET, ['page' => $page + 1]))) ?>" class="pagination-link">Next →</a><?php else: ?><span class="pagination-link disabled">Next →</span><?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>
</div>

<!-- Modal Preview Dokumen (kontrol gambar diisi operator_document_preview.js) -->
<div class="modal-overlay" id="previewModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Preview Dokumen</h3>
            <button type="button" class="btn-cancel" onclick="closePreviewModal()">Tutup</button>
        </div>
        <div class="preview-toolbar" id="imagePreviewToolbar" hidden aria-label="Kontrol tampilan gambar"></div>
        <div class="modal-body" id="previewContent">Memuat preview...</div>
    </div>
</div>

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
document.addEventListener('DOMContentLoaded', function () {
    const menuToggle = document.querySelector('.menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', function () { sidebar.classList.toggle('open'); });
        document.addEventListener('click', function (event) {
            if (window.innerWidth <= 768 && !sidebar.contains(event.target) && !menuToggle.contains(event.target) && sidebar.classList.contains('open')) sidebar.classList.remove('open');
        });
    }
    const logoutModal = document.getElementById('logoutModal');
    const showLogout = function () { logoutModal.classList.add('show'); document.body.style.overflow = 'hidden'; };
    const hideLogout = function () { logoutModal.classList.remove('show'); document.body.style.overflow = ''; };
    document.getElementById('logoutBtn').addEventListener('click', showLogout);
    document.getElementById('logoutBtn2').addEventListener('click', showLogout);
    document.getElementById('confirmLogout').addEventListener('click', function () { window.location.href = '../logout.php'; });
    document.getElementById('cancelLogout').addEventListener('click', hideLogout);
    logoutModal.addEventListener('click', function (event) { if (event.target === logoutModal) hideLogout(); });
    document.querySelectorAll('.toast').forEach(function (toast) { setTimeout(function () { toast.remove(); }, 5000); });

    // Form status: tampilkan isian sesuai status yang dipilih; isian yang tersembunyi dinonaktifkan agar tidak terkirim.
    const form = document.getElementById('smStatusForm');
    if (!form) return;
    const pilih = document.getElementById('smStatus');
    const sesuaikan = function () {
        const status = pilih.value;
        form.querySelectorAll('[data-untuk]').forEach(function (blok) {
            const tampil = blok.dataset.untuk.split(' ').includes(status);
            blok.hidden = !tampil;
            blok.querySelectorAll('input, textarea').forEach(function (el) { el.disabled = !tampil; });
        });
        document.getElementById('smJadwal').required = status === 'dijadwalkan';
        document.getElementById('smAlasan').required = status === 'ditolak';
        const catatanWajib = ['dijadwalkan', 'selesai'].includes(status);
        document.getElementById('smCatatan').required = catatanWajib;
        document.getElementById('smCatatan').minLength = catatanWajib ? 3 : 0;
        form.querySelector('[data-wajib-untuk]').hidden = !catatanWajib;
    };
    pilih.addEventListener('change', sesuaikan);
    sesuaikan();
    form.addEventListener('submit', function (event) {
        if (!confirm('Ubah status menjadi ' + pilih.options[pilih.selectedIndex].text + '?')) event.preventDefault();
    });
});
</script>
<script src="../assets/js/stable-upload.js?v=20261025-1"></script>
<script src="../assets/js/operator_document_preview.js?v=20260913-1"></script>
</body>
</html>
