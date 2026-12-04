<?php
declare(strict_types=1);

// Uji aturan layanan KIA (validasi anak, dokumen wajib, syarat sebelum diproses) dan pendaftaran tb_kia
// di daftar layanan bersama, tanpa menyentuh database maupun sesi.
// Jalankan: php tests/kia_test.php

require_once __DIR__ . '/../public/functions/kia.php';
require_once __DIR__ . '/../public/user/service_tracking.php';
require_once __DIR__ . '/../public/functions/komentar_permohonan.php';
require_once __DIR__ . '/../public/functions/notifikasi.php';
require_once __DIR__ . '/../public/functions/email_delivery.php';
require_once __DIR__ . '/../public/functions/kiosk_qsystem.php';
require_once __DIR__ . '/../public/functions/antrian_permohonan.php';

$failures = 0;

function cek(string $judul, bool $lulus, string $catatan = ''): void
{
    global $failures;
    if (!$lulus) $failures++;
    printf("  [%s] %s%s\n", $lulus ? ' OK ' : 'GAGAL', $judul, $catatan === '' ? '' : ' — ' . $catatan);
}
function sumber(string $path): string
{
    return (string)file_get_contents(__DIR__ . '/../' . $path);
}

$tgl = static fn(string $selisih): string => (new DateTimeImmutable('today', new DateTimeZone('Asia/Makassar')))->modify($selisih)->format('Y-m-d');
$post = static fn(array $nama, array $nik, array $lahir): array => ['anak_nama' => $nama, 'anak_nik' => $nik, 'anak_tgl' => $lahir];

echo "Validasi data anak\n";
cek('dua anak sah diterima dan dibersihkan',
    siprima_kia_validasi_anak($post([' Ani ', 'Budi'], ['7501000000000001', '7501000000000002'], [$tgl('-3 years'), $tgl('-8 years')]), $daftar) === []
    && $daftar[0] === ['nama' => 'Ani', 'nik' => '7501000000000001', 'tanggal_lahir' => $tgl('-3 years')] && count($daftar) === 2);
cek('tanpa anak ditolak', count(siprima_kia_validasi_anak([], $daftar)) === 1);
cek('jumlah nama/NIK/tanggal tidak sama ditolak', count(siprima_kia_validasi_anak($post(['A', 'B'], ['7501000000000001'], [$tgl('-1 year')]), $daftar)) === 1);
cek('NIK 15 digit / berhuruf ditolak',
    count(siprima_kia_validasi_anak($post(['A'], ['750100000000001'], [$tgl('-1 year')]), $daftar)) === 1
    && count(siprima_kia_validasi_anak($post(['A'], ['75010000000000a1'], [$tgl('-1 year')]), $daftar)) === 1);
cek('NIK kembar ditolak', count(siprima_kia_validasi_anak($post(['A', 'B'], ['7501000000000001', '7501000000000001'], [$tgl('-1 year'), $tgl('-2 years')]), $daftar)) === 1);
cek('tanggal lahir di masa depan ditolak', count(siprima_kia_validasi_anak($post(['A'], ['7501000000000001'], [$tgl('+1 day')]), $daftar)) === 1);
cek('tanggal tidak valid ditolak', count(siprima_kia_validasi_anak($post(['A'], ['7501000000000001'], ['2020-02-30']), $daftar)) === 1);
cek('usia 17 tahun ditolak, 16 tahun diterima',
    count(siprima_kia_validasi_anak($post(['A'], ['7501000000000001'], [$tgl('-17 years')]), $daftar)) === 1
    && siprima_kia_validasi_anak($post(['A'], ['7501000000000001'], [$tgl('-17 years +1 day')]), $daftar) === []);
cek('nama kosong ditolak', count(siprima_kia_validasi_anak($post([' '], ['7501000000000001'], [$tgl('-1 year')]), $daftar)) === 1);
$banyak = array_map(static fn($i) => '75010000000001' . str_pad((string)$i, 2, '0', STR_PAD_LEFT), range(1, KIA_MAKS_ANAK + 1));
cek('lebih dari ' . KIA_MAKS_ANAK . ' anak ditolak',
    count(siprima_kia_validasi_anak($post(array_fill(0, KIA_MAKS_ANAK + 1, 'A'), $banyak, array_fill(0, KIA_MAKS_ANAK + 1, $tgl('-1 year'))), $daftar)) === 1);
cek('isian bukan string tidak memicu error PHP', count(siprima_kia_validasi_anak($post([['x']], [['y']], [['z']]), $daftar)) >= 1);

echo "Dokumen wajib\n";
cek('anak < 5 tahun: hanya akta', array_keys(siprima_kia_dokumen_per_anak($tgl('-4 years'))) === ['akta_kelahiran']);
cek('anak >= 5 tahun: akta + pasfoto', array_keys(siprima_kia_dokumen_per_anak($tgl('-5 years'))) === ['akta_kelahiran', 'pasfoto']);
cek('pemohon umum: selfie wajib, KK opsional', array_keys(siprima_kia_dokumen_bersama('line')) === ['foto_selfie']
    && isset(siprima_kia_dokumen_opsional('line')['kk_terbaru']));
cek('petugas desa: selfie + KK wajib', array_keys(siprima_kia_dokumen_bersama('add')) === ['foto_selfie', 'kk_terbaru']
    && !isset(siprima_kia_dokumen_opsional('add')['kk_terbaru']));
$anak = [['tanggal_lahir' => $tgl('-2 years')], ['tanggal_lahir' => $tgl('-7 years')]];
$d = static fn(string $t, ?int $o = null): array => ['type' => $t] + ($o === null ? [] : ['owner' => $o]);
cek('lengkap: tidak ada yang kurang', siprima_kia_dokumen_kurang('line', $anak, [$d('akta_kelahiran', 0), $d('akta_kelahiran', 1), $d('pasfoto', 1), $d('foto_selfie')]) === []);
$kurang = siprima_kia_dokumen_kurang('line', $anak, [$d('akta_kelahiran', 0), $d('akta_kelahiran', 1), $d('pasfoto', 0), $d('foto_selfie')]);
cek('pasfoto anak 1 tidak menggantikan pasfoto anak 2', count($kurang) === 1 && str_contains($kurang[0], 'anak ke-2'));
cek('petugas desa tanpa KK ditolak', siprima_kia_dokumen_kurang('add', [$anak[0]], [$d('akta_kelahiran', 0), $d('foto_selfie')]) === ['Foto Kartu Keluarga Terbaru']);
cek('nama anak dari JSON', siprima_kia_nama_anak(['data_anak' => json_encode([['nama' => 'Ani'], ['nama' => 'Budi']])]) === 'Ani, Budi'
    && siprima_kia_nama_anak(['data_anak' => 'rusak']) === '-');

echo "Syarat serah kartu fisik & label\n";
cek('ambil kantor belum hadir: ditahan', siprima_kia_syarat_kurang(['metode_pengambilan' => 'ambil_kantor']) !== null);
cek('ambil kantor sudah hadir: boleh', siprima_kia_syarat_kurang(['metode_pengambilan' => 'ambil_kantor', 'hadir_dikonfirmasi_at' => '2026-12-03 09:00:00']) === null);
cek('COD tanpa bukti kurir: ditahan', siprima_kia_syarat_kurang(['metode_pengambilan' => 'cod', 'kurir' => 'gojek']) !== null);
$cod = ['metode_pengambilan' => 'cod', 'kurir' => 'gojek', 'bukti_kurir' => 'x.jpg', 'kurir_dikonfirmasi_at' => '2026-12-03 09:00:00'];
cek('COD kurir belum hadir: ditahan', str_contains((string)siprima_kia_syarat_kurang($cod), 'kehadiran kurir'));
cek('COD kurir hadir: boleh', siprima_kia_syarat_kurang($cod + ['hadir_dikonfirmasi_at' => '2026-12-03 10:00:00']) === null);
cek('label selesai mengikuti tahap', siprima_kia_status_label('selesai') === 'Selesai – PDF tersedia, kartu belum diambil'
    && siprima_kia_status_label('selesai', 'sudah_diambil') === 'Selesai – KIA sudah diterima'
    && siprima_kia_status_label('diproses') === 'Diproses');

echo "PDF hasil KIA per anak\n";
$duaAnak = json_encode([['nama' => 'Ani', 'nik' => '7501000000000001', 'tanggal_lahir' => '2020-01-01'], ['nama' => 'Budi', 'nik' => '7501000000000002', 'tanggal_lahir' => '2018-01-01']]);
$pdf = static fn(string $path): array => ['path' => $path, 'nama_asli' => 'kia.pdf', 'ukuran' => 100, 'diunggah_at' => '2026-12-03 10:00:00', 'diunggah_oleh' => 29];
$satuPdf = ['data_anak' => $duaAnak, 'hasil_kia' => json_encode(['7501000000000001' => $pdf('uploads/kia/uji/hasil_kia_1.pdf')])];
$hasil = siprima_kia_hasil($satuPdf);
cek('satu slot per anak, urut data anak', count($hasil) === 2 && $hasil[0]['nama'] === 'Ani' && $hasil[0]['pdf'] !== null && $hasil[1]['pdf'] === null);
cek('PDF kurang menahan Selesai dan menyebut anaknya', str_contains((string)siprima_kia_hasil_kurang($satuPdf), 'anak ke-2 (Budi)')
    && !str_contains((string)siprima_kia_hasil_kurang($satuPdf), 'Ani'));
cek('semua anak ber-PDF: Selesai boleh', siprima_kia_hasil_kurang(['data_anak' => $duaAnak, 'hasil_kia' => json_encode([
    '7501000000000001' => $pdf('uploads/kia/uji/a.pdf'), '7501000000000002' => $pdf('uploads/kia/uji/b.pdf')])]) === null);
cek('PDF milik NIK yang sudah tidak ada diabaikan', siprima_kia_hasil(['data_anak' => $duaAnak, 'hasil_kia' => json_encode(['7501000000009999' => $pdf('uploads/kia/uji/x.pdf')])])[0]['pdf'] === null);
cek('path di luar uploads/kia diabaikan', siprima_kia_hasil(['data_anak' => $duaAnak, 'hasil_kia' => json_encode(['7501000000000001' => $pdf('../../app/config/.env')])])[0]['pdf'] === null
    && siprima_kia_hasil(['data_anak' => $duaAnak, 'hasil_kia' => json_encode(['7501000000000001' => $pdf('uploads/kia/../../x.pdf')])])[0]['pdf'] === null);
cek('JSON rusak/kosong: semua anak belum ber-PDF', count(array_filter(siprima_kia_hasil(['data_anak' => $duaAnak, 'hasil_kia' => '{rusak']), static fn($a) => $a['pdf'] !== null)) === 0);
cek('tautan unduh pemohon hanya setelah Selesai', siprima_kia_hasil_unduh($satuPdf + ['status' => 'diproses'], __DIR__) === []);
cek('label dokumen PDF hasil', siprima_kia_dokumen_label('hasil_kia') === 'PDF Hasil KIA');
$prosesKia = sumber('public/user/proses_kia.php');
$aksiPdf = substr($prosesKia, (int)strpos($prosesKia, "if (\$_POST['action'] === 'upload_hasil_kia')"), 5000);
cek('operator: unggah PDF dikunci FOR UPDATE, cek wilayah, status Diproses/Selesai, validasi PDF',
    str_contains($aksiPdf, 'FOR UPDATE') && str_contains($aksiPdf, '!$boleh_akses($baris)') && str_contains($aksiPdf, "['diproses', 'selesai']")
    && str_contains($aksiPdf, 'upload_security_validate_pdf_only_file($pdf') && str_contains($aksiPdf, 'siprima_kia_daftar_dari_baris($baris)[$anak_ke]'));
cek('operator: Selesai ditahan bila PDF belum lengkap', str_contains($prosesKia, 'siprima_kia_hasil_kurang($row)') && str_contains($prosesKia, 'siprima_kia_hasil_kurang($detail_data)'));
foreach (['get_detail_permohonan_user.php', 'get_detail_permohonan_petugas_desa.php'] as $endpoint) {
    cek("$endpoint: kirim tautan token, bukan path PDF", str_contains(sumber('public/user/' . $endpoint), "\$data['hasil_kia_unduh'] = siprima_kia_hasil_unduh(\$data, __DIR__);")
        && str_contains(sumber('public/user/' . $endpoint), "\$data['hasil_kia']);"));
    cek("$endpoint: kirim usia anak dan wajib pasfoto", str_contains(sumber('public/user/' . $endpoint), "'usia' =>")
        && str_contains(sumber('public/user/' . $endpoint), "'wajib_pasfoto' =>"));
}

echo "Tampilan Status Permohonan\n";
$petaKia = [7 => $satuPdf];
cek('kartu: PDF tidak tampil sebelum Selesai', siprima_kia_kartu_pdf($petaKia, ['id' => 7, 'jenis' => 'kia', 'status' => 'diproses'], __DIR__) === '');
cek('kartu: PDF tidak tampil untuk layanan lain', siprima_kia_kartu_pdf($petaKia, ['id' => 7, 'jenis' => 'ktp', 'status' => 'selesai'], __DIR__) === '');
cek('kartu: baris bukan milik akun (tidak ada di peta) kosong', siprima_kia_kartu_pdf($petaKia, ['id' => 8, 'jenis' => 'kia', 'status' => 'selesai'], __DIR__) === '');
$kiaSumber = sumber('public/functions/kia.php');
cek('kartu: kotak "Dokumen Hasil KIA", unduhan bernama KIA_<nama anak>', str_contains($kiaSumber, '>Dokumen Hasil KIA</div>')
    && str_contains($kiaSumber, "(string)\$anak['pdf']['path'], 'KIA_' . \$anak['nama'])"));
$statusUser = sumber('public/user/status_permohonan.php');
$statusPetugas = sumber('public/user/petugas_desa_status_permohonan.php');
$tombolPdf = '(string)$row[\'jenis\']) . siprima_kia_kartu_pdf($kia_ambil_map, $row, __DIR__);';
cek('halaman status pemohon: tombol PDF di panel Dokumen (HP & desktop)', substr_count($statusUser, $tombolPdf) === 2
    && substr_count($statusUser, 'siprima_kia_kartu_pdf(') === 2);
cek('halaman status petugas: tombol PDF di panel Dokumen + memuat document_token', str_contains($statusPetugas, $tombolPdf)
    && substr_count($statusPetugas, 'siprima_kia_kartu_pdf(') === 1
    && str_contains($statusPetugas, "functions/document_token.php'"));
foreach (['status_permohonan.php' => $statusUser, 'petugas_desa_status_permohonan.php' => $statusPetugas] as $file => $src) {
    cek("$file: detail COD menampilkan alamat dan no HP penerima (di-escape)", str_contains($src, 'escapeHtml(data.alamat_pengiriman')
        && str_contains($src, 'escapeHtml(data.no_hp_penerima'));
}

echo "Alur kerjakan dulu, ambil belakangan\n";
$prosesAlur = sumber('public/user/proses_kia.php');
$aksiStatus = substr($prosesAlur, (int)strpos($prosesAlur, "if (\$_POST['action'] === 'update_status')"), 1500);
$aksiAmbil = substr($prosesAlur, (int)strpos($prosesAlur, "if (\$_POST['action'] === 'update_pengambilan')"), 2000);
cek('operator: Diproses/Selesai tidak menunggu pemohon hadir', !str_contains($aksiStatus, 'siprima_kia_syarat_kurang') && str_contains($aksiStatus, 'siprima_kia_hasil_kurang($row)'));
cek('operator: kartu diserahkan hanya setelah hadir dikonfirmasi', str_contains($aksiAmbil, 'siprima_kia_syarat_kurang($baris)'));
cek('operator: konfirmasi hadir/tolak kurir di Diajukan/Diproses/Selesai (tidak menunggu PDF), bukan Ditolak',
    substr_count($prosesAlur, "WHERE id = ? AND status IN ('diajukan', 'diproses', 'selesai') AND tahap_pengambilan IS NULL") === 2
    && !str_contains($prosesAlur, "WHERE id = ? AND status = 'selesai' AND tahap_pengambilan IS NULL"));
$aksiNomor = substr($prosesAlur, (int)strpos($prosesAlur, "if (\$_POST['action'] === 'buat_nomor_antrian')"), 1200);
cek('operator: buat nomor antrian tidak menunggu Selesai', str_contains($aksiNomor, "['diajukan', 'diproses', 'selesai']") && !str_contains($aksiNomor, "!== 'selesai'"));
cek('operator: penyerahan kartu tetap hanya setelah Selesai', str_contains($aksiAmbil, "(\$baris['status'] ?? '') !== 'selesai'"));
cek('operator: daftar memakai nomor antrian & urutan hadir sejak Diajukan',
    substr_count($prosesAlur, "t.status IN ('diajukan', 'diproses', 'selesai') AND t.tahap_pengambilan IS NULL") === 2);
$ambilHalaman = sumber('public/user/kia_pengambilan_halaman.php');
cek('pemohon: pesanan kurir COD sejak Diajukan sampai kartu diterima',
    str_contains($ambilHalaman, "AND status IN ('diajukan', 'diproses', 'selesai') AND tahap_pengambilan IS NULL AND metode_pengambilan = 'cod'")
    && !str_contains($ambilHalaman, "AND status = 'selesai' AND tahap_pengambilan IS NULL AND metode_pengambilan = 'cod'"));
$formKia = sumber('public/user/kia_form_halaman.php');
cek('pemohon: ubah permohonan dikunci setelah hadir dikonfirmasi (kecuali Ditolak)',
    str_contains($formKia, "AND (status = 'ditolak' OR (status = 'diajukan' AND hadir_dikonfirmasi_at IS NULL))")
    && str_contains($formKia, "=== 'diajukan' && !empty(\$permohonan['hadir_dikonfirmasi_at'])"));
$fo = ['jenis' => 'kia', 'id' => 7];
$petaFo = [7 => ['metode_pengambilan' => 'ambil_kantor', 'hadir_dikonfirmasi_at' => null, 'tahap_pengambilan' => null]];
cek('kartu: ajakan datang ke kantor sejak Diajukan (tanpa menunggu PDF), tidak saat Ditolak/sudah diambil',
    str_contains(siprima_kia_pesan_front_office($petaFo, $fo + ['status' => 'diajukan'], 'x'), 'tidak perlu menunggu PDF')
    && siprima_kia_pesan_front_office($petaFo, $fo + ['status' => 'diproses'], 'x') !== ''
    && !str_contains(siprima_kia_pesan_front_office($petaFo, $fo + ['status' => 'selesai'], 'x'), 'menunggu PDF')
    && siprima_kia_pesan_front_office($petaFo, $fo + ['status' => 'selesai'], 'x') !== ''
    && siprima_kia_pesan_front_office($petaFo, $fo + ['status' => 'ditolak'], 'x') === ''
    && siprima_kia_pesan_front_office([7 => ['metode_pengambilan' => null] + $petaFo[7]], $fo + ['status' => 'diajukan'], 'x') === ''
    && siprima_kia_pesan_front_office([7 => ['hadir_dikonfirmasi_at' => '2026-12-04 09:00:00'] + $petaFo[7]], $fo + ['status' => 'diproses'], 'x') === ''
    && siprima_kia_pesan_front_office([7 => ['tahap_pengambilan' => 'sudah_diambil'] + $petaFo[7]], $fo + ['status' => 'selesai'], 'x') === '');
$nomorKia = [7 => ['nomor' => 'K3', 'status' => 'berhasil']];
cek('nomor loket KIA tampil sejak Diajukan sampai kartu diambil', kiosk_nomor_terbit($nomorKia, $fo + ['status' => 'selesai', 'tahap_pengambilan' => null]) === 'K3'
    && kiosk_nomor_terbit($nomorKia, $fo + ['status' => 'diproses', 'tahap_pengambilan' => null]) === 'K3'
    && kiosk_nomor_terbit($nomorKia, $fo + ['status' => 'diajukan', 'tahap_pengambilan' => null]) === 'K3'
    && kiosk_nomor_terbit($nomorKia, $fo + ['status' => 'ditolak', 'tahap_pengambilan' => null]) === ''
    && kiosk_nomor_terbit($nomorKia, $fo + ['status' => 'selesai', 'tahap_pengambilan' => 'sudah_diambil']) === '');
cek('nomor loket KTP-el tetap Diajukan/Diproses', kiosk_nomor_terbit($nomorKia, ['jenis' => 'ktp', 'id' => 7, 'status' => 'diproses']) === 'K3'
    && kiosk_nomor_terbit($nomorKia, ['jenis' => 'ktp', 'id' => 7, 'status' => 'selesai']) === '');
foreach (['status_permohonan.php', 'petugas_desa_status_permohonan.php'] as $file) {
    $src = sumber('public/user/' . $file);
    $peta = substr($src, (int)strpos($src, '$delivery_table_map = ['), 400);
    cek("$file: kartu KIA tanpa konfirmasi email, nomor loket membawa tahap", !str_contains(substr($peta, 0, (int)strpos($peta, '];')), "'kia'")
        && str_contains($src, "\$row + ['tahap_pengambilan' => \$tahap_ambil(\$row)]"));
}

echo "Pendaftaran di layanan bersama\n";
cek('service tracking', in_array('tb_kia', serviceTrackingTables(), true) && serviceTrackingTableForKind('kia') === 'tb_kia'
    && serviceTrackingTransitionAllowed('diajukan', 'ditolak', 'tb_kia'));
cek('komentar', komentar_permohonan_is_allowed_source_table('tb_kia') && komentar_permohonan_map_jenis('kia') === 'tb_kia');
cek('notifikasi', (notifikasiLayananMap()['tb_kia']['jenis'] ?? '') === 'kia');
cek('KIA tidak memakai konfirmasi email (PDF diunggah operator)', !in_array('tb_kia', email_delivery_tables(), true));
cek('label loket KIA', kiosk_label_loket(['jenis' => 'kia']) === 'loket KIA' && kiosk_label_loket(['jenis' => 'ktp']) === 'loket EKTP');
$sumberAntrian = json_encode(antrianPermohonanSources());
cek('KIA tidak masuk antrian permohonan dokumen (memakai nomor loket sendiri)', !str_contains((string)$sumberAntrian, 'tb_kia'));
require_once __DIR__ . '/../app/Laporan/KinerjaOperator.php';
require_once __DIR__ . '/../app/Laporan/LaporanFilter.php';
cek('kinerja operator: KIA terdaftar, subjek = nama anak', (kinerjaServices()['tb_kia'][0] ?? '') === 'KIA'
    && kinerjaNamaAnak('[{"nama":"Anak Satu"},{"nama":"Anak Dua"}]') === 'Anak Satu, Anak Dua' && kinerjaNamaAnak('bukan json') === ''
    && str_contains(sumber('app/Laporan/KinerjaOperator.php'), "'tb_kia' => 'data_anak',"));
$sumberLaporan = sumber('app/Laporan/LaporanRepository.php');
$sumberDataLaporan = sumber('app/Laporan/laporan_admin_data.php');
cek('laporan admin: filter, union, detail, kartu & tab lokasi KIA', in_array('KIA', LaporanFilter::LAYANAN, true)
    && str_contains($sumberLaporan, 'FROM tb_kia k LEFT JOIN tb_users u ON k.id_user = u.id') && str_contains($sumberLaporan, 'JSON_VALID(k.data_anak)')
    && str_contains($sumberDataLaporan, "'KIA' => ['table' => 'tb_kia'") && str_contains($sumberDataLaporan, "\$stats_ringkas['kia'][\$key]")
    && str_contains($sumberDataLaporan, "'KIA' => 'kia'") && str_contains(sumber('public/admin/laporan_admin.php'), "isset(\$pengambilan_jenis[\$key])"));

echo "Entry point\n";
foreach (['kia.php' => 'user_only', 'edit_kia.php' => 'user_only', 'kia_pengambilan.php' => 'user_only',
          'petugas_desa_kia.php' => 'petugas_desa_only', 'petugas_desa_edit_kia.php' => 'petugas_desa_only',
          'petugas_desa_kia_pengambilan.php' => 'petugas_desa_only', 'proses_kia.php' => 'operator_only'] as $file => $guard) {
    $src = sumber('public/user/' . $file);
    cek("$file memakai $guard dan error_handler", str_contains($src, "middleware/{$guard}.php") && str_contains($src, 'error_handler.php'));
}
$proses = sumber('public/user/proses_kia.php');
cek('operator: konfirmasi hadir menerbitkan nomor loket KIA', str_contains($proses, "kiosk_tiket_permohonan(\$koneksi, 'kia'"));
cek('operator: akses dibatasi kecamatan, pengambilan dikunci FOR UPDATE',
    str_contains($proses, '$boleh_akses') && str_contains($proses, 'FOR UPDATE') && str_contains($proses, 'siprima_kia_syarat_kurang'));
foreach (['kia_form_halaman.php', 'kia_pengambilan_halaman.php'] as $file) {
    cek("$file: data dibatasi id_user", str_contains(sumber('public/user/' . $file), 'id_user = ?') || str_contains(sumber('public/user/' . $file), 'id_user=?'));
}
cek('halaman pemohon tidak menulis nama lama aplikasi',
    !preg_match('/SI ?PRIMA/', sumber('public/user/kia_form_halaman.php') . sumber('public/user/kia_pengambilan_halaman.php') . $proses));

echo "Bahan cetak KIA\n";
$dasar = service_hours_defaults();
cek('tanpa kunci cetak_kia = tersedia', siprima_kia_bahan_cetak($dasar) === ['tersedia' => true, 'kurang' => [], 'catatan' => '', 'pesan' => '']);
$habis = siprima_kia_bahan_cetak($dasar + ['cetak_kia' => ['blangko' => false, 'tinta' => false, 'catatan' => ' Tiba Senin ']]);
cek('blangko & tinta habis', !$habis['tersedia'] && $habis['kurang'] === ['Blangko', 'Tinta'] && $habis['catatan'] === 'Tiba Senin'
    && str_contains($habis['pesan'], 'Blangko dan Tinta') && str_contains($habis['pesan'], 'PDF KIA tetap bisa diunduh'));
cek('catatan tidak tampil bila bahan tersedia', siprima_kia_bahan_cetak($dasar + ['cetak_kia' => ['blangko' => true, 'tinta' => true, 'catatan' => 'lama']])['catatan'] === '');
$peringatan = siprima_kia_peringatan_bahan(siprima_kia_bahan_cetak($dasar + ['cetak_kia' => ['blangko' => false, 'tinta' => true, 'catatan' => '<b>x</b>']]), 'k');
cek('peringatan di-escape', str_contains($peringatan, '&lt;b&gt;x&lt;/b&gt;') && !str_contains($peringatan, '<b>x'));
cek('peringatan kosong bila tersedia', siprima_kia_peringatan_bahan(siprima_kia_bahan_cetak($dasar), 'k') === '');
cek('operator: konfirmasi hadir & nomor antrian ditahan di server, tolak kurir tidak',
    str_contains($proses, "if (\$hadir && !\$bahan_cetak['tersedia']) throw new DomainException(\$pesan_tahan_kia);")
    && str_contains($proses, "} elseif (!\$bahan_cetak['tersedia']) {\n            \$_SESSION['error_message'] = \$pesan_tahan_kia;")
    && substr_count($proses, "\$bahan_cetak['tersedia'] ? '' : ' disabled") === 3);
$ambil = sumber('public/user/kia_pengambilan_halaman.php');
cek('pengambilan: pesanan kurir ditolak server & form disembunyikan saat bahan habis',
    str_contains($ambil, "if (! \$bahanPost['tersedia']) {\n        \$errors = [\$bahanPost['pesan']];") && substr_count($ambil, '<?php if ($tahanKartu): ?>') === 2);

echo $failures === 0 ? "\nSEMUA PEMERIKSAAN LULUS\n" : "\n{$failures} PEMERIKSAAN GAGAL\n";
exit($failures === 0 ? 0 : 1);
