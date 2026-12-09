<?php

declare(strict_types=1);

// Uji logika murni SIP MANTAP (validasi laporan, transisi status, isian perubahan status, whitelist tautan
// notifikasi) serta pemeriksaan statis guard/CSRF/IDOR/menu. Tidak menyentuh database.
// Alur database (simpan laporan, ubah status, unduh berkas) HARUS diuji manual setelah migrasi dijalankan.
// Jalankan: php tests/sip_mantap_test.php

// Stub CLI seperti tests/konsultasi_data_test.php: berkas yang bukan hasil upload HTTP selalu ditolak.
function upload_security_validate_uploaded_file(array $file, &$message = null) {
    if (!is_uploaded_file($file['tmp_name'])) { $message = 'File upload tidak valid.'; return false; }
    return true;
}
function upload_security_detect_mime($tmpFile) { return ''; }

require_once __DIR__ . '/../public/functions/sip_mantap.php';

$failures = 0;
function cek(string $judul, bool $lulus, string $catatan = ''): void
{
    global $failures;
    if (!$lulus) $failures++;
    printf("  [%s] %s%s\n", $lulus ? ' OK ' : 'GAGAL', $judul, $catatan === '' ? '' : ' - ' . $catatan);
}
function sumber(string $path): string
{
    return (string)file_get_contents(__DIR__ . '/../' . $path);
}

$hariIni = new DateTimeImmutable('2026-12-09');
$valid = [
    'nama' => '  Siti   Aminah ', 'nik' => '', 'tempat_lahir' => 'Limboto', 'tanggal_lahir' => '1950-05-17',
    'kategori' => 'lansia', 'alamat' => 'Dusun II, RT 01/RW 02', 'nama_wali' => "Ma'ruf A. Rahman",
    'hp_wali' => '0812-3456 7890', 'keterangan' => 'Tidak bisa bangun dari tempat tidur, belum punya KTP-el.',
];
$berkasWajib = ['foto_ybs' => 1, 'selfie_wali' => 1];
$uji = static fn(array $ubah, array $berkas = []) => sm_validate_input(array_merge($GLOBALS['valid'], $ubah), $berkas + $GLOBALS['berkasWajib'], $GLOBALS['hariIni'])['errors'];

echo "Validasi laporan\n";
$hasil = sm_validate_input($valid, $berkasWajib, $hariIni);
cek('isian valid lolos, nama dan HP dirapikan', $hasil['errors'] === [] && $hasil['data']['nama'] === 'Siti Aminah' && $hasil['data']['hp_wali'] === '081234567890');
cek('NIK boleh kosong', $uji(['nik' => '']) === []);
cek('NIK 16 digit diterima', $uji(['nik' => '7501010101010001']) === []);
cek('NIK 15 digit ditolak', $uji(['nik' => '750101010101000']) !== []);
cek('NIK berhuruf ditolak', $uji(['nik' => '750101010101000A']) !== []);
cek('nama kosong ditolak', $uji(['nama' => '  ']) !== []);
cek('nama berisi tag/angka ditolak', $uji(['nama' => 'Siti<script>1']) !== []);
cek('tempat lahir kosong ditolak', $uji(['tempat_lahir' => '']) !== []);
cek('tanggal lahir di masa depan ditolak', $uji(['tanggal_lahir' => '2026-12-10']) !== []);
cek('tanggal lahir hari ini diterima', $uji(['tanggal_lahir' => '2026-12-09']) === []);
cek('tanggal lahir tidak ada (31 Feb) ditolak', $uji(['tanggal_lahir' => '1990-02-31']) !== []);
cek('tanggal lahir sebelum 1900 ditolak', $uji(['tanggal_lahir' => '1899-12-31']) !== []);
cek('kategori wajib', $uji(['kategori' => '']) !== []);
cek('kategori di luar daftar ditolak', $uji(['kategori' => 'umum']) !== []);
foreach (array_keys(sm_kategori()) as $kategori) {
    cek("kategori $kategori diterima", $uji(['kategori' => $kategori]) === []);
}
cek('alamat kosong ditolak', $uji(['alamat' => '']) !== []);
cek('alamat 256 karakter ditolak', $uji(['alamat' => str_repeat('a', 256)]) !== []);
cek('nama wali kosong ditolak', $uji(['nama_wali' => '']) !== []);
cek('HP wali +62 diterima', $uji(['hp_wali' => '+6281234567890']) === []);
cek('HP wali bukan 08 ditolak', $uji(['hp_wali' => '0211234567']) !== []);
cek('HP wali dengan huruf ditolak', $uji(['hp_wali' => '08123abc890']) !== []);
cek('keterangan wajib', $uji(['keterangan' => ' ']) !== []);
cek('keterangan 1001 karakter ditolak', $uji(['keterangan' => str_repeat('x', 1001)]) !== []);
cek('isian bukan teks (array) dianggap kosong', $uji(['nama' => ['x']]) !== []);

echo "Berkas laporan (hanya gambar)\n";
cek('foto warga wajib', $uji([], ['foto_ybs' => 0]) !== []);
cek('selfie wali wajib', $uji([], ['selfie_wali' => 0]) !== []);
cek('KK dan suket desa opsional', $uji([], ['kk' => 0, 'suket_desa' => 0, 'lainnya' => 0]) === []);
cek('KK lebih dari 1 foto ditolak', $uji([], ['kk' => 2]) !== []);
cek('dokumen tambahan maksimal 5', $uji([], ['lainnya' => 5]) === [] && $uji([], ['lainnya' => 6]) !== []);
$pdf = ['name' => 'kk.pdf', 'type' => 'application/pdf', 'tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK, 'size' => 100];
cek('PDF dari pelapor ditolak', sm_validate_berkas(['kk' => [$pdf]]) !== null);
cek('tanpa berkas opsional lolos validasi berkas', sm_validate_berkas([]) === null);
$fungsi = sumber('public/functions/sip_mantap.php');
cek('validasi berkas pelapor memakai mode gambar saja', str_contains($fungsi, 'kd_validate_files($berkas[$field] ?? [], false, $maks)'));
cek('penyimpanan menolak non-gambar kecuali hasil operator', str_contains($fungsi, "\$details === null && \$jenis !== 'hasil_operator'"));
$halaman = sumber('public/user/sip_mantap_halaman.php');
cek('input berkas pelapor hanya menerima JPG/PNG', str_contains($halaman, 'accept="image/jpeg,image/png,.jpg,.jpeg,.png"') && !preg_match('/name="<\?= kd_h\(\$field\) \?>\[\]" accept="[^"]*pdf/', $halaman));

echo "Transisi status\n";
cek('diajukan -> diverifikasi/ditolak', sm_next_statuses('diajukan') === ['diverifikasi', 'ditolak']);
cek('diverifikasi -> dijadwalkan/ditolak', sm_next_statuses('diverifikasi') === ['dijadwalkan', 'ditolak']);
cek('dijadwalkan -> selesai/ditolak', sm_next_statuses('dijadwalkan') === ['selesai', 'ditolak']);
cek('selesai dan ditolak final', sm_next_statuses('selesai') === [] && sm_next_statuses('ditolak') === []);
cek('tidak boleh lompat diajukan -> selesai', !sm_allowed_transition('diajukan', 'selesai'));
cek('tidak boleh mundur dijadwalkan -> diajukan', !sm_allowed_transition('dijadwalkan', 'diajukan'));
cek('status tak dikenal tidak punya langkah', sm_next_statuses('x') === []);

echo "Isian perubahan status\n";
$ditolak = static function (callable $fn): bool {
    try { $fn(); return false; } catch (InvalidArgumentException $e) { return true; }
};
$besok = (new DateTimeImmutable('+1 day', new DateTimeZone('Asia/Makassar')))->format('Y-m-d') . 'T09:30';
$jadwal = sm_normalize_perubahan('dijadwalkan', ['jadwal_kunjungan' => $besok, 'catatan' => 'Bawa alat perekaman']);
cek('dijadwalkan: jadwal dan catatan tersimpan', $jadwal['jadwal'] === str_replace('T', ' ', $besok) . ':00' && $jadwal['catatan'] === 'Bawa alat perekaman' && $jadwal['alasan'] === '');
cek('dijadwalkan tanpa jadwal ditolak', $ditolak(fn () => sm_normalize_perubahan('dijadwalkan', ['catatan' => 'abc'])));
cek('dijadwalkan dengan format jadwal salah ditolak', $ditolak(fn () => sm_normalize_perubahan('dijadwalkan', ['jadwal_kunjungan' => '2026-13-40T25:00', 'catatan' => 'abc'])));
cek('dijadwalkan lebih dari 1 tahun ke depan ditolak', $ditolak(fn () => sm_normalize_perubahan('dijadwalkan', ['jadwal_kunjungan' => (new DateTimeImmutable('+2 years'))->format('Y-m-d') . 'T09:00', 'catatan' => 'abc'])));
cek('dijadwalkan tanpa catatan ditolak', $ditolak(fn () => sm_normalize_perubahan('dijadwalkan', ['jadwal_kunjungan' => $besok])));
cek('selesai tanpa catatan hasil ditolak', $ditolak(fn () => sm_normalize_perubahan('selesai', ['catatan' => ' '])));
cek('selesai dengan catatan diterima', sm_normalize_perubahan('selesai', ['catatan' => 'KTP-el sudah direkam'])['catatan'] === 'KTP-el sudah direkam');
cek('catatan 1001 karakter ditolak', $ditolak(fn () => sm_normalize_perubahan('selesai', ['catatan' => str_repeat('x', 1001)])));
cek('ditolak tanpa alasan ditolak', $ditolak(fn () => sm_normalize_perubahan('ditolak', ['alasan' => ''])));
cek('ditolak alasan 256 karakter ditolak', $ditolak(fn () => sm_normalize_perubahan('ditolak', ['alasan' => str_repeat('x', 256)])));
$tolak = sm_normalize_perubahan('ditolak', ['alasan' => 'Data ganda', 'catatan' => 'abaikan']);
cek('ditolak: hanya alasan yang dipakai', $tolak['alasan'] === 'Data ganda' && $tolak['catatan'] === '' && $tolak['jadwal'] === null);
cek('diverifikasi tanpa catatan diterima', sm_normalize_perubahan('diverifikasi', [])['catatan'] === '');

echo "Label & halaman\n";
cek('sm_page per pintu', sm_page('add') === 'petugas_desa_sip_mantap.php' && sm_page('line') === 'sip_mantap.php');
cek('sm_form_page per pintu', sm_form_page('add') === 'petugas_desa_sip_mantap_ajukan.php' && sm_form_page('line') === 'sip_mantap_ajukan.php');
cek('label jenis berkas hasil operator', sm_jenis_label('hasil_operator') === 'Hasil pelayanan (operator)' && sm_jenis_label('foto_ybs') === 'Foto warga yang dilaporkan');
$kartu = kd_dokumen_kartu(['id' => 5, 'original_name' => '"><img src=x onerror=1>.png', 'file_size' => 10, 'mime_type' => 'image/png', 'jenis' => 'foto_ybs'], '../sip_mantap_file.php', sm_jenis_label('foto_ybs'));
cek('kartu berkas memakai endpoint SIP MANTAP dan meng-escape nama', str_contains($kartu, '../sip_mantap_file.php?id=5') && !str_contains($kartu, '<img src=x') && str_contains($kartu, 'Foto warga yang dilaporkan'));

echo "Daftar pelapor (ringkasan & filter)\n";
$daftar = [
    ['status' => 'diajukan', 'kategori' => 'lansia', 'nama' => 'Siti Aminah', 'kode' => 'SM-20261209-AAAA0001', 'nama_desa' => 'Hutabohu', 'nama_kecamatan' => 'Limboto'],
    ['status' => 'dijadwalkan', 'kategori' => 'odgj', 'nama' => 'Budi', 'kode' => 'SM-20261209-BBBB0002', 'nama_desa' => 'Kayubulan', 'nama_kecamatan' => 'Limboto'],
    ['status' => 'selesai', 'kategori' => 'lansia', 'nama' => 'Rahmat', 'kode' => 'SM-20261209-CCCC0003', 'nama_desa' => 'Tapa', 'nama_kecamatan' => 'Telaga'],
];
cek('ringkasan total dan per status', sm_owner_stats($daftar) === ['total' => 3, 'diajukan' => 1, 'diverifikasi' => 0, 'dijadwalkan' => 1, 'selesai' => 1, 'ditolak' => 0]);
cek('ringkasan daftar kosong', sm_owner_stats([])['total'] === 0);
cek('filter status', array_column(sm_owner_filter($daftar, 'dijadwalkan', '', ''), 'nama') === ['Budi']);
cek('filter kategori', array_column(sm_owner_filter($daftar, '', 'lansia', ''), 'nama') === ['Siti Aminah', 'Rahmat']);
cek('status/kategori tak dikenal diabaikan', count(sm_owner_filter($daftar, 'x', '<script>', '')) === 3);
cek('cari tanpa beda huruf besar/kecil (nama, kode, desa, kecamatan)', array_column(sm_owner_filter($daftar, '', '', 'telaga'), 'nama') === ['Rahmat']
    && array_column(sm_owner_filter($daftar, '', '', 'bbbb0002'), 'nama') === ['Budi'] && count(sm_owner_filter($daftar, '', '', 'SITI')) === 1);
cek('gabungan filter', sm_owner_filter($daftar, 'selesai', 'odgj', '') === []);
$statusView = sumber('public/user/sip_mantap_status_halaman.php');
cek('view daftar: detail lewat sm_get_for_owner (anti-IDOR)', str_contains($statusView, 'sm_get_for_owner($koneksi, $selectedCode, $smUserId)'));
cek('view daftar: kerangka Status Permohonan per pintu', str_contains($statusView, 'css/status_permohonan.css') && str_contains($statusView, 'css/petugas_desa_status_permohonan.css'));
cek('view daftar: data warga di-escape', str_contains($statusView, "kd_h(\$row['nama'])") && !preg_match('/<\?=\s*\$row\[/', $statusView));
cek('detail: dokumen hasil operator dipisah ke kartu Hasil Pelayanan', str_contains($statusView, "\$berkas['jenis'] === 'hasil_operator'")
    && ($hasil = strpos($statusView, 'foreach ($berkasHasil as $berkas)')) !== false && ($laporan = strpos($statusView, 'foreach ($berkasLaporan as $berkas)')) !== false && $hasil < $laporan);
cek('detail: kartu berkas lewat sip_mantap_file.php dan di-escape', str_contains($statusView, "'../sip_mantap_file.php?id='.(int) \$file['id']") && str_contains($statusView, 'kd_h($nama)') && !str_contains($statusView, 'kd_render_files('));
foreach (['sip_mantap', 'petugas_desa_sip_mantap'] as $berkas) {
    cek("$berkas.php memakai view daftar bergaya Status Permohonan", str_contains(sumber("public/user/$berkas.php"), "require __DIR__.'/sip_mantap_status_halaman.php';"));
}

echo "Whitelist tautan notifikasi (diambil dari notifikasi.php)\n";
preg_match("/preg_match\\('(#\\^.*?#i)', \\\$targetUrl\\)/", sumber('public/functions/notifikasi.php'), $m);
$regex = $m[1] ?? '';
cek('regex whitelist ditemukan', $regex !== '');
foreach (['sip_mantap.php?kode=SM-20261209-1A2B3C4D', 'petugas_desa_sip_mantap.php?kode=SM-20261209-1A2B3C4D', 'proses_sip_mantap.php?detail_id=12'] as $url) {
    cek('tautan diterima: ' . $url, $regex !== '' && preg_match($regex, $url) === 1);
}
foreach (['sip_mantap.php', 'sip_mantap.php?kode=<x>', 'https://evil.test/sip_mantap.php?kode=1', 'x_sip_mantap.php?kode=1'] as $url) {
    cek('tautan ditolak: ' . $url, $regex !== '' && preg_match($regex, $url) !== 1);
}

echo "Pemeriksaan statis (bukan uji perilaku)\n";
cek('pemilik dibatasi id_user di query (anti-IDOR)', str_contains($fungsi, 'WHERE kode=? AND id_user=?'));
cek('operator dibatasi id_kecamatan IN (...) dan dikunci FOR UPDATE', str_contains($fungsi, 'id_kecamatan IN (') && str_contains($fungsi, "' FOR UPDATE'"));
cek('perubahan status memakai UPDATE ... WHERE status=? (anti-race)', str_contains($fungsi, 'WHERE id=? AND status=?'));
cek('tidak ada NIK/nama warga di teks notifikasi', !preg_match("/buatNotifikasi\\([^;]*(\\['nik'\\]|\\['nama'\\])/s", $fungsi));
cek('tipe notifikasi hanya yang didukung buatNotifikasi (success/danger/info)', str_contains($fungsi, "['selesai' => 'success', 'ditolak' => 'danger'][\$to] ?? 'info'"));
$mulai = strpos($fungsi, 'function sm_operator_change_status(');
$ubahStatus = substr($fungsi, $mulai, strpos($fungsi, "\nfunction ", $mulai + 1) - $mulai);
$mulaiTx = strpos($ubahStatus, 'begin_transaction()');
cek('ubah status: tabel riwayat dipastikan sebelum transaksi', ($e = strpos($ubahStatus, 'ensurePermohonanStatusHistoryTable(')) !== false && $e < $mulaiTx);
cek('ubah status: waktu pengajuan asli dicatat sebelum event pertama', ($a = strpos($ubahStatus, 'kd_riwayat_awal($db, $row, SM_TABEL)')) !== false && $a > $mulaiTx
    && $a < strpos($ubahStatus, 'logPermohonanStatusHistory('));
cek('ubah status: riwayat dicatat di dalam transaksi', ($l = strpos($ubahStatus, 'logPermohonanStatusHistory($db, SM_TABEL')) !== false && $l > $mulaiTx && $l < strpos($ubahStatus, '->commit()'));
cek('ubah status: unggahan hasil hanya saat selesai', str_contains($ubahStatus, "\$files && \$to !== 'selesai'"));
cek('laporan baru buka 24 jam (guard jam rutin dimatikan)', str_contains($fungsi, 'service_hours_guard_submission(false);'));
cek('gagal kirim kembali ke halaman form', str_contains($fungsi, "header('Location: '.sm_form_page(\$variant))"));
foreach (['sip_mantap_ajukan' => 'wbs_require_regular_applicant', 'sip_mantap_action' => 'wbs_require_regular_applicant', 'sip_mantap' => 'user_only.php',
    'petugas_desa_sip_mantap_ajukan' => 'petugas_desa_only.php', 'petugas_desa_sip_mantap_action' => 'petugas_desa_only.php', 'petugas_desa_sip_mantap' => 'petugas_desa_only.php',
    'proses_sip_mantap' => 'operator_only.php'] as $berkas => $guard) {
    cek("$berkas.php memuat guard $guard", str_contains(sumber("public/user/$berkas.php"), $guard));
}
foreach (['sip_mantap_ajukan', 'petugas_desa_sip_mantap_ajukan'] as $berkas) {
    cek("$berkas.php buka 24 jam", str_contains(sumber("public/user/$berkas.php"), 'service_hours_guard_submission(false);'));
}
foreach (['sip_mantap_action', 'petugas_desa_sip_mantap_action', 'proses_sip_mantap'] as $berkas) {
    $isi = sumber("public/user/$berkas.php");
    cek("$berkas.php memvalidasi CSRF", str_contains($isi, 'csrf_validate()'));
}
foreach (['sip_mantap_action', 'petugas_desa_sip_mantap_action'] as $berkas) {
    $isi = sumber("public/user/$berkas.php");
    cek("$berkas.php: CSRF sebelum simpan", strpos($isi, 'csrf_validate()') < strpos($isi, 'sm_handle_create_request('));
}
foreach (['sip_mantap_halaman', 'proses_sip_mantap'] as $berkas) {
    cek("$berkas.php memakai csrf_input() pada form", str_contains(sumber("public/user/$berkas.php"), 'csrf_input()'));
}
$operator = sumber('public/user/proses_sip_mantap.php');
cek('menu operator menolak operator non-kecamatan (403)', str_contains($operator, 'kd_operator_kecamatan_ids()') && str_contains($operator, 'http_response_code(403)'));
$unduh = sumber('public/sip_mantap_file.php');
cek('unduhan berkas memeriksa kecamatan operator / pemilik, lalu realpath', str_contains($unduh, 'kd_operator_kecamatan_ids()') && str_contains($unduh, "(int) \$file['id_user'] === \$userId") && str_contains($unduh, 'str_starts_with($absolutePath'));
cek('unduhan berkas memeriksa akses sebelum mengirim', strpos($unduh, 'if (! $allowed)') < strpos($unduh, 'readfile('));
cek('unduhan berkas: nosniff + CSP', str_contains($unduh, 'X-Content-Type-Options: nosniff') && str_contains($unduh, "default-src 'none'; sandbox"));

echo "Menu & pendaftaran\n";
cek('sidebar operator: SIP MANTAP khusus operator kecamatan', str_contains(sumber('public/user/operator_sidebar.php'), "['proses_sip_mantap.php', 'SIP MANTAP', 'sip_mantap']"));
cek('sidebar pemohon umum', str_contains(sumber('public/user/user_sidebar.php'), "'sip_mantap' => ['SIP MANTAP', 'sip_mantap.php']"));
cek('sidebar petugas desa', str_contains(sumber('public/user/petugas_desa_sidebar.php'), "'sip_mantap' => ['SIP MANTAP', 'petugas_desa_sip_mantap.php']"));
cek('menu HP pemohon umum', str_contains(sumber('public/user/mobile_bottom_nav.php'), 'href="sip_mantap.php"'));
cek('menu HP petugas desa', str_contains(sumber('public/user/petugas_desa_mobile_bottom_nav.php'), 'href="petugas_desa_sip_mantap.php"'));
cek('kartu Ajukan Permohonan pemohon umum', str_contains(sumber('public/user/ajukan_permohonan.php'), "layanan_aktif_kartu_buka(\$aktif['sip_mantap'], 'sip_mantap_ajukan.php')"));
cek('kartu Ajukan Permohonan petugas desa', str_contains(sumber('public/user/petugas_desa_ajukan_permohonan.php'), "layanan_aktif_kartu_buka(\$aktif['sip_mantap'], 'petugas_desa_sip_mantap_ajukan.php')"));
cek('riwayat tb_sip_mantap boleh dibaca, tidak boleh lewat serviceTrackingUpdate', str_contains(sumber('public/user/service_tracking.php'), "['tb_konsultasi_data', 'tb_sip_mantap']"));
cek('laporan terbuka menahan hapus akun', str_contains(sumber('public/user/profil.php'), 'SELECT status FROM tb_sip_mantap WHERE id_user = ?'));
cek('storage/sip_mantap/ masuk .gitignore', str_contains(sumber('.gitignore'), '/storage/sip_mantap/'));
cek('JS jam layanan: form SIP MANTAP buka 24 jam', str_contains(sumber('public/assets/js/service-availability.js'), 'sip_mantap_ajukan'));
$sqlPath = __DIR__ . '/../sql/20261209_sip_mantap.sql';
if (is_file($sqlPath)) {
    $sql = (string)file_get_contents($sqlPath);
    cek('migrasi idempoten: dua tabel CREATE TABLE IF NOT EXISTS', substr_count($sql, 'CREATE TABLE IF NOT EXISTS') === 2);
    cek('migrasi tidak menghapus/mengubah apa pun', !preg_match('/\b(DROP|TRUNCATE|DELETE\s+FROM|ALTER\s+TABLE)\b|^\s*UPDATE\b/im', $sql));
} else {
    echo "  [LEWAT] sql/20261209_sip_mantap.sql tidak ada (folder sql/ tidak ikut git)\n";
}

echo "Komentar\n";
cek('komentar pelapor: peran dibatasi, teks dinormalisasi, cek pemilik lewat sm_get_for_owner', preg_match('/function sm_pemohon_komentar.*?in_array\(\$role, \[\'user\', \'petugas_desa\'\], true\).*?kd_normalize_pesan\(\$pesan\).*?sm_get_for_owner\(/s', $fungsi) === 1);
cek('komentar operator: dibatasi kecamatan tugas lewat sm_operator_get', preg_match('/function sm_operator_komentar.*?kd_normalize_pesan\(\$pesan\).*?sm_operator_get\(\$db, \$id, \$kecIds\)/s', $fungsi) === 1);
cek('komentar disimpan dengan prepared statement', str_contains($fungsi, "prepare('INSERT INTO tb_sip_mantap_komentar (sip_mantap_id,penulis_id,penulis_role,pesan) VALUES (?,?,?,?)')"));
cek('notifikasi laporan baru ke operator tetap sama', str_contains($fungsi, "string \$judul = 'Laporan SIP MANTAP Baru'") && str_contains($fungsi, "'Laporan '.\$code.' menunggu verifikasi.'"));
foreach (['sip_mantap_action' => 'line', 'petugas_desa_sip_mantap_action' => 'add'] as $berkas => $pintu) {
    $isi = sumber("public/user/$berkas.php");
    $pos = strpos($isi, "sm_handle_komentar_request(\$koneksi, \$userId, '$pintu')");
    cek("$berkas.php: komentar setelah CSRF, sebelum guard aktivasi dan simpan", $pos !== false && strpos($isi, 'csrf_validate()') < $pos && $pos < strpos($isi, 'layanan_aktif_guard(') && $pos < strpos($isi, 'sm_handle_create_request('));
}
cek('operator: aksi komentar memakai kecamatan tugas', str_contains($operator, "sm_operator_komentar(\$koneksi, \$kecIds, \$postId, \$operatorId,"));
cek('operator: form komentar + thread di-escape', str_contains($operator, "kd_h(\$komentar['pesan'])") && str_contains($operator, 'name="action" value="komentar"'));
cek('pelapor: form komentar ber-CSRF ke action pintunya, isi di-escape', str_contains($statusView, 'csrf_input()') && str_contains($statusView, "\$isAdd ? 'petugas_desa_sip_mantap_action.php' : 'sip_mantap_action.php'") && str_contains($statusView, "kd_h(\$komentar['pesan'])"));
cek('pelapor: nama operator tidak ditampilkan', !str_contains($statusView, 'nama_penulis'));
$sqlKomentar = __DIR__ . '/../sql/20261209_sip_mantap_komentar.sql';
if (is_file($sqlKomentar)) {
    $sql = (string)file_get_contents($sqlKomentar);
    cek('migrasi komentar idempoten: satu CREATE TABLE IF NOT EXISTS', substr_count($sql, 'CREATE TABLE IF NOT EXISTS') === 1 && substr_count($sql, 'CREATE TABLE') === 1);
    cek('migrasi komentar tidak menghapus/mengubah apa pun', !preg_match('/\b(DROP|TRUNCATE|DELETE\s+FROM|ALTER\s+TABLE)\b|^\s*UPDATE\b/im', $sql));
} else {
    echo "  [LEWAT] sql/20261209_sip_mantap_komentar.sql tidak ada (folder sql/ tidak ikut git)\n";
}

echo $failures === 0 ? "\nSemua pemeriksaan lulus.\n" : "\n$failures pemeriksaan GAGAL.\n";
exit($failures === 0 ? 0 : 1);
