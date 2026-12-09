<?php

declare(strict_types=1);

// Uji logika murni layanan Konsultasi Data (validasi isian, transisi status, wilayah operator, validasi berkas,
// whitelist tautan notifikasi) serta pemeriksaan statis guard/menu. Tidak menyentuh database.
// Alur database (simpan, jawab, ubah status, unduh berkas) HARUS diuji manual setelah migrasi dijalankan.
// Jalankan: php tests/konsultasi_data_test.php

// error_handler.php (pemilik upload_security_*) tidak dimuat di CLI; stub ini meniru perilaku aslinya untuk
// berkas yang bukan hasil upload HTTP (selalu ditolak), sehingga hanya jalur penolakan yang diuji.
function upload_security_validate_uploaded_file(array $file, &$message = null) {
    if (!is_uploaded_file($file['tmp_name'])) { $message = 'File upload tidak valid.'; return false; }
    return true;
}
function upload_security_detect_mime($tmpFile) { return ''; }

require_once __DIR__ . '/../public/functions/konsultasi_data.php';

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

// Satu orang yang dicek; $nama/$nik ditaruh sebagai array seperti POST nama_dicek[] / nik_dicek[].
function satu(string $nama, string $nik): array
{
    return ['nama_dicek' => [$nama], 'nik_dicek' => [$nik], 'keterangan' => 'Mohon cek data KK.'];
}
$valid = satu("  Budi   Santoso ", '7501010101010001');

echo "Validasi isian\n";
$hasil = kd_validate_input($valid, 1);
cek('isian valid lolos dan nama dirapikan', $hasil['errors'] === [] && $hasil['data']['dicek'] === [['nama' => 'Budi Santoso', 'nik' => '7501010101010001']]);
cek('NIK 15 digit ditolak', kd_validate_input(satu('Budi', '750101010101000'), 1)['errors'] !== []);
cek('NIK 17 digit ditolak', kd_validate_input(satu('Budi', '75010101010100012'), 1)['errors'] !== []);
cek('NIK berhuruf ditolak', kd_validate_input(satu('Budi', '750101010101000A'), 1)['errors'] !== []);
cek('NIK dengan baris baru di tengah ditolak', kd_validate_input(satu('Budi', "75010101\n01010001"), 1)['errors'] !== []);
cek('nama kosong ditolak', kd_validate_input(satu('  ', '7501010101010001'), 1)['errors'] !== []);
cek('nama berisi angka/simbol ditolak', kd_validate_input(satu('Budi<script>1', '7501010101010001'), 1)['errors'] !== []);
cek('nama dengan apostrof dan titik diterima', kd_validate_input(satu("Ma'ruf A. Rahman", '7501010101010001'), 1)['errors'] === []);
cek('nama 101 karakter ditolak', kd_validate_input(satu(str_repeat('a', 101), '7501010101010001'), 1)['errors'] !== []);

echo "Banyak data yang dicek\n";
$banyak = static function (int $n): array {
    $post = ['nama_dicek' => [], 'nik_dicek' => [], 'keterangan' => 'Cek data keluarga.'];
    for ($i = 1; $i <= $n; $i++) {
        $post['nama_dicek'][] = 'Warga';
        $post['nik_dicek'][] = sprintf('75010101010100%02d', $i);
    }
    return $post;
};
cek('3 data lolos dan urutan terjaga', ($h = kd_validate_input($banyak(3), 1))['errors'] === [] && count($h['data']['dicek']) === 3 && $h['data']['dicek'][2]['nik'] === '7501010101010003');
cek('tepat ' . KD_MAX_DICEK . ' data lolos', kd_validate_input($banyak(KD_MAX_DICEK), 1)['errors'] === []);
cek('lebih dari ' . KD_MAX_DICEK . ' data ditolak', kd_validate_input($banyak(KD_MAX_DICEK + 1), 1)['errors'] !== []);
$kosongTengah = $banyak(2);
array_splice($kosongTengah['nama_dicek'], 1, 0, ['  ']);
array_splice($kosongTengah['nik_dicek'], 1, 0, ['']);
cek('baris kosong (nama dan NIK) diabaikan', ($h = kd_validate_input($kosongTengah, 1))['errors'] === [] && count($h['data']['dicek']) === 2);
$ganda = $banyak(2);
$ganda['nik_dicek'][1] = $ganda['nik_dicek'][0];
cek('NIK ganda dalam satu pengajuan ditolak', in_array('Data ke-2: NIK sama dengan data ke-1.', kd_validate_input($ganda, 1)['errors'], true));
$salahKedua = $banyak(2);
$salahKedua['nik_dicek'][1] = '123';
cek('pesan galat menyebut nomor baris', in_array('Data ke-2: NIK harus 16 digit angka.', kd_validate_input($salahKedua, 1)['errors'], true));
cek('tanpa data yang dicek ditolak', kd_validate_input(['keterangan' => 'x'], 1)['errors'] !== []);
cek('nama_dicek bukan array (bentuk lama) ditolak tanpa error fatal', kd_validate_input(['nama_dicek' => 'Budi', 'nik_dicek' => '7501010101010001', 'keterangan' => 'x'], 1)['errors'] !== []);
cek('ringkasan daftar: nama pertama + jumlah lain', kd_dicek_ringkas(['nama_dicek' => 'Budi', 'jumlah_dicek' => 3]) === 'Budi +2 data lainnya' && kd_dicek_ringkas(['nama_dicek' => 'Budi', 'jumlah_dicek' => 1]) === 'Budi');
cek('keterangan kosong ditolak', kd_validate_input(array_merge($valid, ['keterangan' => ' ']), 1)['errors'] !== []);
cek('keterangan tepat 1000 karakter diterima', kd_validate_input(array_merge($valid, ['keterangan' => str_repeat('x', 1000)]), 1)['errors'] === []);
cek('keterangan 1001 karakter ditolak', kd_validate_input(array_merge($valid, ['keterangan' => str_repeat('x', 1001)]), 1)['errors'] !== []);
cek('keterangan 1000 karakter multibyte diterima (hitung karakter, bukan byte)', kd_validate_input(array_merge($valid, ['keterangan' => str_repeat('é', 1000)]), 1)['errors'] === []);
cek('foto KTP wajib: nol berkas ditolak', kd_validate_input($valid, 0)['errors'] !== []);
cek('foto KTP hanya satu: dua berkas ditolak', kd_validate_input($valid, 2)['errors'] !== []);
cek('elemen array bersarang di POST tidak menimbulkan error fatal', kd_validate_input(['nama_dicek' => [['x']], 'nik_dicek' => [['1']], 'keterangan' => 'x'], 1)['errors'] !== []);

echo "Transisi status\n";
cek('tiga status berurutan', array_keys(kd_statuses()) === ['diajukan', 'proses_cek', 'selesai']);
cek('diajukan -> proses_cek boleh', kd_allowed_transition('diajukan', 'proses_cek'));
cek('proses_cek -> selesai boleh', kd_allowed_transition('proses_cek', 'selesai'));
cek('diajukan -> selesai (loncat) ditolak', !kd_allowed_transition('diajukan', 'selesai'));
cek('mundur ditolak', !kd_allowed_transition('proses_cek', 'diajukan') && !kd_allowed_transition('selesai', 'proses_cek'));
cek('selesai tidak punya status berikutnya', kd_next_status('selesai') === null);
cek('status sama / tidak dikenal ditolak', !kd_allowed_transition('diajukan', 'diajukan') && !kd_allowed_transition('diajukan', 'admin') && !kd_allowed_transition('x', 'selesai'));
cek('label status', kd_status_label('proses_cek') === 'Proses Cek' && kd_status_label('selesai') === 'Selesai');

echo "Catatan status & komentar\n";
$ditolak = static function (callable $fn): bool {
    try { $fn(); return false; } catch (InvalidArgumentException $e) { return true; }
};
cek('Selesai tanpa catatan ditolak', $ditolak(fn () => kd_normalize_catatan("  \r\n ", 'selesai')));
cek('Selesai dengan catatan 2 karakter ditolak', $ditolak(fn () => kd_normalize_catatan('ok', 'selesai')));
cek('Selesai dengan catatan 1001 karakter ditolak', $ditolak(fn () => kd_normalize_catatan(str_repeat('x', 1001), 'selesai')));
$catatanCrlf = str_repeat("abc\r\n", 249) . 'abcd'; // 1249 byte mentah; setelah \r\n -> \n tepat 1000 karakter
cek('Selesai dengan catatan 1000 karakter (baris baru CRLF) diterima', mb_strlen(kd_normalize_catatan($catatanCrlf, 'selesai')) === 1000);
cek('Selesai dengan catatan 1000 karakter multibyte diterima', mb_strlen(kd_normalize_catatan(str_repeat('é', 1000), 'selesai')) === 1000);
cek('Proses Cek tanpa catatan diterima', kd_normalize_catatan('', 'proses_cek') === '');
cek('Proses Cek catatan dirapikan', kd_normalize_catatan("  sedang dicek\r\n", 'proses_cek') === 'sedang dicek');
cek('Proses Cek catatan 1001 karakter ditolak', $ditolak(fn () => kd_normalize_catatan(str_repeat('x', 1001), 'proses_cek')));
cek('komentar 2 karakter ditolak', $ditolak(fn () => kd_normalize_pesan(' ok ')));
cek('komentar 1001 karakter ditolak', $ditolak(fn () => kd_normalize_pesan(str_repeat('x', 1001))));
cek('komentar 1000 karakter (CRLF) diterima', mb_strlen(kd_normalize_pesan($catatanCrlf)) === 1000);
cek('label penulis komentar', kd_penulis_label('operator') === 'Operator' && kd_penulis_label('user') === 'Pemohon' && kd_penulis_label('petugas_desa') === 'Petugas Desa');
$kartu = kd_dokumen_kartu(['id' => 9, 'original_name' => '"><img src=x onerror=alert(1)>.png', 'file_size' => 2048, 'mime_type' => 'image/png', 'jenis' => 'dokumen']);
cek('kartu berkas meng-escape nama asli', !str_contains($kartu, '<img src=x') && str_contains($kartu, '&quot;&gt;&lt;img'));
cek('kartu berkas gambar menampilkan thumbnail', str_contains($kartu, '<img class="dokumen-thumbnail" src="../konsultasi_file.php?id=9&amp;inline=1"'));
cek('kartu berkas: Preview lewat inline=1, Download tanpa inline', str_contains($kartu, 'konsultasi_file.php?id=9&amp;inline=1') && str_contains($kartu, 'href="../konsultasi_file.php?id=9" class="btn-download"') && str_contains($kartu, 'class="btn-preview"'));
cek('kartu berkas PDF dapat dipreview', str_contains(kd_dokumen_kartu(['id' => 3, 'original_name' => 'a.pdf', 'file_size' => 10, 'mime_type' => 'application/pdf', 'jenis' => 'dokumen']), "'pdf')"));
cek('kartu berkas MIME tak dikenal hanya Download', !str_contains(kd_dokumen_kartu(['id' => 4, 'original_name' => 'a.bin', 'file_size' => 10, 'mime_type' => 'text/plain']), 'previewDokumen'));

echo "Wilayah operator (hanya operator_type kecamatan)\n";
$_SESSION = ['operator_type' => 'kecamatan', 'kecamatan_tugas' => ['3', 5, '5', 0, 'abc']];
cek('ID kecamatan dibersihkan dan unik', kd_operator_kecamatan_ids() === [3, 5]);
$_SESSION['operator_type'] = 'puskesmas';
cek('operator puskesmas tidak punya akses', kd_operator_kecamatan_ids() === []);
$_SESSION['operator_type'] = 'kua_only';
cek('operator KUA tidak punya akses', kd_operator_kecamatan_ids() === []);
$_SESSION = ['operator_type' => 'kecamatan'];
cek('kecamatan_tugas tidak ada -> tanpa akses', kd_operator_kecamatan_ids() === []);
$_SESSION = ['role' => 'user'];
cek('pemohon biasa tidak punya akses operator', kd_operator_kecamatan_ids() === []);
cek('placeholder IN sesuai jumlah ID', kd_in_placeholders([1, 2, 3]) === '?,?,?');

echo "Validasi berkas\n";
$bukanUpload = ['name' => 'ktp.jpg', 'type' => 'image/jpeg', 'tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK, 'size' => 100];
cek('berkas yang bukan hasil upload HTTP ditolak', kd_validate_files([$bukanUpload], false, 1) !== null);
cek('lebih dari batas berkas ditolak', kd_validate_files([$bukanUpload, $bukanUpload], false, 1) === 'Maksimal 1 berkas untuk setiap kiriman.');
$php = array_merge($bukanUpload, ['name' => 'shell.php']);
cek('ekstensi php ditolak', kd_validate_files([$php], true, 3) === 'Berkas hanya boleh berupa JPG, PNG, atau PDF.');
$ganda = array_merge($bukanUpload, ['name' => 'shell.php.jpg']);
cek('ekstensi ganda berbahaya ditolak', kd_validate_files([$ganda], false, 3) !== null);
$pdfFoto = array_merge($bukanUpload, ['name' => 'ktp.pdf']);
cek('foto KTP tidak boleh PDF', kd_validate_files([$pdfFoto], false, 1) === 'Berkas hanya boleh berupa gambar JPG atau PNG.');
cek('tanpa berkas -> lolos (validasi wajib ada di kd_validate_input)', kd_validate_files([], true, 3) === null);

echo "Format & escaping\n";
cek('kd_h meng-escape tanda kutip dan tag', kd_h('<a href="x">\'') === '&lt;a href=&quot;x&quot;&gt;&#039;');
cek('format tanggal kosong', kd_format_datetime(null) === '-');
cek('kd_page per pintu', kd_page('add') === 'petugas_desa_konsultasi_data.php' && kd_page('line') === 'konsultasi_data.php');
cek('kd_form_page per pintu', kd_form_page('add') === 'petugas_desa_konsultasi_data_ajukan.php' && kd_form_page('line') === 'konsultasi_data_ajukan.php');
$daftar = kd_render_files([['id' => 7, 'original_name' => '"><script>.png', 'file_size' => 2048, 'mime_type' => 'image/png']]);
cek('daftar berkas meng-escape nama asli', !str_contains($daftar, '<script>') && str_contains($daftar, 'konsultasi_file.php?id=7'));

echo "Whitelist tautan notifikasi (diambil dari notifikasi.php)\n";
$notif = sumber('public/functions/notifikasi.php');
preg_match("/preg_match\\('(#\\^.*?#i)', \\\$targetUrl\\)/", $notif, $m);
$regex = $m[1] ?? '';
cek('regex whitelist ditemukan', $regex !== '');
foreach (['konsultasi_data.php?kode=KD-20261021-1A2B3C4D', 'petugas_desa_konsultasi_data.php?kode=KD-20261021-1A2B3C4D', 'proses_konsultasi_data.php?detail_id=12'] as $url) {
    cek('tautan diterima: ' . $url, $regex !== '' && preg_match($regex, $url) === 1);
}
foreach (['konsultasi_data.php', 'konsultasi_data.php?kode=<x>', 'https://evil.test/konsultasi_data.php?kode=1', 'x_konsultasi_data.php?kode=1'] as $url) {
    cek('tautan ditolak: ' . $url, $regex !== '' && preg_match($regex, $url) !== 1);
}

echo "Pemeriksaan statis (bukan uji perilaku)\n";
$fungsi = sumber('public/functions/konsultasi_data.php');
cek('pemilik dibatasi id_user di query (anti-IDOR)', str_contains($fungsi, 'WHERE kode_konsultasi=? AND id_user=?'));
cek('operator dibatasi id_kecamatan IN (...) pada baca dan kunci', str_contains($fungsi, 'id_kecamatan IN (') && str_contains($fungsi, "' FOR UPDATE'"));
cek('perubahan status memakai UPDATE ... WHERE status=? (anti-race)', str_contains($fungsi, 'WHERE id=? AND status=?'));
cek('tidak ada NIK/nama di teks notifikasi', !preg_match("/buatNotifikasi\\([^;]*(nik_dicek|nama_dicek)/s", $fungsi));
foreach (['public/user/konsultasi_data_action.php' => 'wbs_require_regular_applicant', 'public/user/petugas_desa_konsultasi_data_action.php' => 'petugas_desa_only.php', 'public/user/konsultasi_data.php' => 'user_only.php', 'public/user/petugas_desa_konsultasi_data.php' => 'petugas_desa_only.php', 'public/user/konsultasi_data_ajukan.php' => 'wbs_require_regular_applicant', 'public/user/petugas_desa_konsultasi_data_ajukan.php' => 'petugas_desa_only.php', 'public/user/proses_konsultasi_data.php' => 'operator_only.php'] as $berkas => $guard) {
    cek("$berkas memuat guard $guard", str_contains(sumber($berkas), $guard));
}
foreach (['public/user/konsultasi_data_action.php', 'public/user/petugas_desa_konsultasi_data_action.php', 'public/user/proses_konsultasi_data.php'] as $berkas) {
    cek("$berkas memvalidasi CSRF", str_contains(sumber($berkas), 'csrf_validate()'));
}
foreach (['public/user/konsultasi_data_halaman.php', 'public/user/proses_konsultasi_data.php'] as $berkas) {
    cek("$berkas memakai csrf_input() pada form", str_contains(sumber($berkas), 'csrf_input()'));
}
cek('unduhan berkas memeriksa peran, kepemilikan/kecamatan, dan realpath', str_contains(sumber('public/konsultasi_file.php'), 'kd_operator_kecamatan_ids()') && str_contains(sumber('public/konsultasi_file.php'), 'str_starts_with($absolutePath'));
foreach (['dashboard_operator', 'proses_pengajuan', 'proses_cetak_ktp', 'riwayat_operator', 'dokumen_email_belum_masuk', 'formulir_operator', 'proses_konsultasi_data'] as $halaman) {
    cek("sidebar operator $halaman memuat menu Konsultasi Data", str_contains(sumber("public/user/$halaman.php"), 'proses_konsultasi_data.php'));
}
foreach (['user_sidebar', 'mobile_bottom_nav'] as $halaman) {
    cek("$halaman pemohon umum memuat menu", str_contains(sumber("public/user/$halaman.php"), "konsultasi_data.php"));
}
foreach (['petugas_desa_sidebar', 'petugas_desa_mobile_bottom_nav'] as $halaman) {
    cek("$halaman petugas desa memuat menu", str_contains(sumber("public/user/$halaman.php"), 'petugas_desa_konsultasi_data.php'));
}
// Kartu dirender lewat layanan_aktif_kartu_buka() (Admin -> Aktivasi Layanan) yang menghasilkan href yang sama.
cek('Ajukan Permohonan pemohon umum memuat kartu Konsultasi Data', str_contains(sumber('public/user/ajukan_permohonan.php'), "layanan_aktif_kartu_buka(\$aktif['konsultasi_data'], 'konsultasi_data_ajukan.php')"));
cek('Ajukan Permohonan petugas desa memuat kartu Konsultasi Data', str_contains(sumber('public/user/petugas_desa_ajukan_permohonan.php'), "layanan_aktif_kartu_buka(\$aktif['konsultasi_data'], 'petugas_desa_konsultasi_data_ajukan.php')"));
cek('gagal kirim kembali ke halaman form', str_contains($fungsi, "header('Location: '.kd_form_page(\$variant))"));
$halaman = sumber('public/user/konsultasi_data_halaman.php');
cek('form memuat Data Pemohon dari akun', str_contains($halaman, 'kd_akun_pemohon(') && str_contains($halaman, 'Data Pemohon'));
cek('form memuat template + tombol tambah data yang dicek', str_contains($halaman, 'id="kdDicekTemplate"') && str_contains($halaman, 'id="kdTambahDicek"'));
cek('form memuat template + tombol tambah dokumen satu per satu', str_contains($halaman, 'id="kdDokumenTemplate"') && str_contains($halaman, 'id="kdTambahDokumen"'));
$sql2 = sumber('sql/20261022_konsultasi_data_dicek.sql');
cek('migrasi data dicek idempoten (CREATE TABLE IF NOT EXISTS + backfill NOT EXISTS)', str_contains($sql2, 'CREATE TABLE IF NOT EXISTS `tb_konsultasi_data_dicek`') && str_contains($sql2, 'WHERE NOT EXISTS'));
cek('migrasi data dicek tidak mengubah/menghapus tabel lama', !preg_match('/\b(DROP|TRUNCATE|DELETE\s+FROM|ALTER\s+TABLE)\b/i', $sql2));
$sql = sumber('sql/20261021_konsultasi_data.sql');
cek('migrasi idempoten: tiga tabel CREATE TABLE IF NOT EXISTS', substr_count($sql, 'CREATE TABLE IF NOT EXISTS') === 3);
cek('migrasi tidak menghapus apa pun', !preg_match('/\b(DROP|TRUNCATE|DELETE\s+FROM)\b/i', $sql));
cek('storage/konsultasi_data/ masuk .gitignore', str_contains(sumber('.gitignore'), '/storage/konsultasi_data/'));

echo "Catatan, riwayat, dan komentar dua arah (statis)\n";
$badan = static function (string $nama) use ($fungsi): string {
    $mulai = strpos($fungsi, "function $nama(");
    $akhir = $mulai === false ? false : strpos($fungsi, "\nfunction ", $mulai + 1);
    return $mulai === false ? '' : substr($fungsi, $mulai, $akhir === false ? null : $akhir - $mulai);
};
$ubahStatus = $badan('kd_operator_change_status');
$jawabOperator = $badan('kd_operator_answer');
$komentarPemohon = $badan('kd_pemohon_komentar');
foreach (['kd_operator_change_status' => $ubahStatus, 'kd_operator_answer' => $jawabOperator] as $nama => $isi) {
    $ensure = strpos($isi, 'ensurePermohonanStatusHistoryTable(');
    $mulaiTx = strpos($isi, 'begin_transaction()');
    cek("$nama memastikan tabel riwayat SEBELUM transaksi (DDL implicit commit)", $ensure !== false && $mulaiTx !== false && $ensure < $mulaiTx);
    cek("$nama mencatat riwayat tb_konsultasi_data di dalam transaksi", ($log = strpos($isi, "logPermohonanStatusHistory(\$db, 'tb_konsultasi_data'")) !== false && $log > $mulaiTx && $log < strpos($isi, '->commit()'));
    // Komentar saat masih Diajukan tidak boleh menghapus waktu pengajuan dari tracking (temuan review).
    cek("$nama menyisipkan waktu pengajuan asli sebelum event pertama", ($awal = strpos($isi, 'kd_riwayat_awal($db, $row)')) !== false && $awal > $mulaiTx && $awal < $log);
}
$riwayatAwal = $badan('kd_riwayat_awal');
cek('riwayat awal: hanya bila riwayat kosong, memakai created_at asli, event submission berstatus diajukan',
    str_contains($riwayatAwal, "permohonan_id=? LIMIT 1") && str_contains($riwayatAwal, "'diajukan', ?, 'pemohon', 'submission', ?") && str_contains($riwayatAwal, "\$row['created_at']"));
cek('ubah status memvalidasi catatan sebelum transaksi', strpos($ubahStatus, 'kd_normalize_catatan(') < strpos($ubahStatus, 'begin_transaction()'));
cek('catatan disimpan lewat parameter (COALESCE/NULLIF, tidak menimpa dengan kosong)', str_contains($ubahStatus, "catatan=COALESCE(NULLIF(?,''),catatan)"));
cek('komentar operator diizinkan setelah Selesai (tidak ada penolakan status selesai)', $jawabOperator !== '' && !str_contains($jawabOperator, "'selesai'"));
cek('komentar operator ditandai penulis_role operator', str_contains($jawabOperator, "penulis_role,pesan) VALUES (?,?,'operator',?)"));
cek('riwayat komentar operator tanpa isi komentar', str_contains($jawabOperator, "'Komentar operator dikirim'") && !preg_match('/logPermohonanStatusHistory\([^;]*\$pesan/s', $jawabOperator));
cek('komentar pemohon: kepemilikan lewat kd_get_for_owner (kode_konsultasi + id_user)', str_contains($komentarPemohon, 'kd_get_for_owner($db, $code, $userId)'));
cek('komentar pemohon hanya teks (tanpa berkas)', $komentarPemohon !== '' && !str_contains($komentarPemohon, 'kd_store_files') && !str_contains($komentarPemohon, 'wbs_uploaded_files'));
cek('komentar pemohon tanpa penolakan status (terbuka walau Selesai)', !str_contains($komentarPemohon, "'selesai'"));
cek('komentar pemohon hanya role user/petugas_desa', str_contains($komentarPemohon, "in_array(\$role, ['user', 'petugas_desa'], true)"));
cek('notifikasi komentar pemohon ke operator kecamatan tanpa NIK/nama', str_contains($komentarPemohon, 'kd_notify_operators(') && !preg_match('/(nik|nama)_dicek/', $komentarPemohon));
foreach (['public/user/konsultasi_data_action.php', 'public/user/petugas_desa_konsultasi_data_action.php'] as $berkas) {
    $isi = sumber($berkas);
    $csrf = strpos($isi, 'csrf_validate()');
    $kom = strpos($isi, 'kd_handle_komentar_request(');
    cek("$berkas: komentar setelah CSRF dan sebelum guard aktivasi", $csrf !== false && $kom !== false && $csrf < $kom && $kom < strpos($isi, 'layanan_aktif_guard('));
}
$halamanOp = sumber('public/user/proses_konsultasi_data.php');
foreach (['id="previewModal"', 'operator_document_preview.js', 'operator_document_preview.css', 'service-timeline.css', 'name="catatan"', "serviceTrackingHistory(\$koneksi, 'tb_konsultasi_data'", 'kd_dokumen_kartu(', 'class="status-form"', 'operator-service-activity'] as $potongan) {
    cek("halaman operator memuat $potongan", str_contains($halamanOp, $potongan));
}
cek('halaman operator: catatan wajib (required) hanya saat status berikutnya Selesai', str_contains($halamanOp, "\$nextStatus === 'selesai' ? ' minlength=\"3\" required' : ''"));
cek('halaman operator: form komentar tidak dibatasi status selesai', !str_contains($halamanOp, "if (\$detail['status'] !== 'selesai')"));
cek('halaman pemohon: riwayat mode non-staf (tanpa nama petugas)', str_contains($halaman, "serviceTrackingHistory(\$koneksi, 'tb_konsultasi_data', (int) \$selected['id']);"));
cek('halaman pemohon: form komentar teks (action=komentar + kode)', str_contains($halaman, 'name="action" value="komentar"') && str_contains($halaman, 'name="kode"') && str_contains($halaman, 'service-timeline.css'));
$berkasUnduh = sumber('public/konsultasi_file.php');
cek('konsultasi_file inline: SAMEORIGIN + frame-ancestors self', str_contains($berkasUnduh, "X-Frame-Options: SAMEORIGIN") && str_contains($berkasUnduh, "frame-ancestors 'self'"));
cek('konsultasi_file tanpa inline tetap attachment + sandbox + DENY', str_contains($berkasUnduh, "default-src 'none'; sandbox") && str_contains($berkasUnduh, "X-Frame-Options: DENY") && str_contains($berkasUnduh, "'inline' : 'attachment'"));
cek('konsultasi_file memeriksa akses sebelum mengirim berkas', strpos($berkasUnduh, 'if (! $allowed)') < strpos($berkasUnduh, '$inline ='));
$sql3 = sumber('sql/20261025_konsultasi_data_catatan_komentar.sql');
cek('migrasi catatan/komentar idempoten (information_schema + PREPARE untuk 2 kolom)', substr_count($sql3, 'information_schema.COLUMNS') === 2 && substr_count($sql3, 'PREPARE pernyataan FROM @ddl') === 2);
cek('migrasi catatan/komentar menambah kolom yang benar', str_contains($sql3, 'ADD COLUMN catatan TEXT NULL') && str_contains($sql3, "ADD COLUMN penulis_role ENUM(''operator'',''user'',''petugas_desa'') NOT NULL DEFAULT ''operator''"));
cek('migrasi catatan/komentar tidak menghapus apa pun', !preg_match('/\b(DROP|TRUNCATE|DELETE\s+FROM|UPDATE)\b/i', $sql3));
$skema = sumber('sql/schema_siprima_lengkap.sql');
cek('schema lengkap memuat kolom baru (CREATE + add_column)', substr_count($skema, "`catatan` text COLLATE utf8mb4_unicode_ci COMMENT 'Catatan") === 1 && substr_count($skema, "siprima_tmp_add_column('tb_konsultasi_data', 'catatan'") === 1
    && substr_count($skema, "`penulis_role` enum('operator','user','petugas_desa') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'operator'") === 1 && substr_count($skema, "siprima_tmp_add_column('tb_konsultasi_jawaban', 'penulis_role'") === 1);
$dashboard = sumber('public/user/dashboard_operator.php');
cek('dashboard: Cetak KTP-el dikeluarkan dari $stats utama', str_contains($dashboard, "if (\$tbl === 'tb_cetak_ktp') {\n                        \$stats_ktp = array_merge(\$stats_ktp, \$hitung);"));
cek('dashboard: blok Konsultasi Data hanya operator kecamatan via kd_operator_list', str_contains($dashboard, "(\$_SESSION['operator_type'] ?? '') === 'kecamatan'") && str_contains($dashboard, 'kd_operator_list($koneksi, kd_operator_kecamatan_ids()'));

echo $failures === 0 ? "\nSemua pemeriksaan Konsultasi Data lulus.\n" : "\n$failures pemeriksaan GAGAL.\n";
exit($failures === 0 ? 0 : 1);
