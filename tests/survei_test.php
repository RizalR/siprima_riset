<?php
// Uji survei kepuasan setelah permohonan Selesai: daftar pertanyaan, validasi wajib, rumus IKM & mutu.
// Dengan --integration: alur endpoint (cek/trigger/skip/submit, sekali sehari, kepemilikan, transaksi) pada database
// uji acak terpisah di server lokal yang dihapus lagi di akhir. Data asli tidak disentuh.
// Jalankan: php tests/survei_test.php [--integration]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../public/user/functions/permohonan_survei.php';
$count = 0;
function sv(bool $ok, string $label): void { global $count; if (!$ok) throw new RuntimeException('GAGAL: '.$label); $count++; }
function svDitolak(array $data): bool {
    try { permohonan_survei_validasi($data); return false; } catch (InvalidArgumentException $e) { return true; }
}

sv(count(permohonan_survei_skm()) === 9 && count(permohonan_survei_spkp()) === 8 && count(permohonan_survei_spak()) === 5, 'Jumlah pertanyaan 9/8/5');
sv(array_reduce(permohonan_survei_skm(), fn($ok, $u) => $ok && count($u[2]) === 4, true) && count(permohonan_survei_likert()) === 6, 'Skala SKM 4, SPKP/SPAK 6');
$lengkap = array_map(fn($maks) => (string)$maks, permohonan_survei_kolom_nilai());
$v = permohonan_survei_validasi($lengkap);
sv($v['u1'] === 4 && $v['p1'] === 6 && $v['a5'] === 6 && $v['jenis_kelamin'] === null && $v['usia'] === null, 'Jawaban lengkap tanpa profil diterima');
foreach (array_keys(permohonan_survei_kolom_nilai()) as $kode) {
    $kurang = $lengkap; unset($kurang[$kode]);
    sv(svDitolak($kurang), "Pertanyaan $kode wajib");
}
foreach (['u1' => '5', 'p1' => '7', 'a1' => '0', 'u2' => '2.5', 'p2' => [], 'a2' => '1a'] as $kode => $buruk) {
    sv(svDitolak(array_replace($lengkap, [$kode => $buruk])), "Nilai $kode di luar skala ditolak");
}
$profil = permohonan_survei_validasi($lengkap + ['jenis_kelamin' => 'P', 'usia' => ' 34 ', 'pendidikan' => 's1', 'pekerjaan' => 'irt']);
sv($profil['jenis_kelamin'] === 'P' && $profil['usia'] === 34 && $profil['pendidikan'] === 's1' && $profil['pekerjaan'] === 'irt', 'Profil opsional tersimpan');
foreach ([['jenis_kelamin', 'X'], ['usia', '14'], ['usia', '121'], ['usia', 'tiga puluh'], ['pendidikan', 's9'], ['pekerjaan', '<b>']] as [$kode, $buruk]) {
    sv(svDitolak($lengkap + [$kode => $buruk]), "Profil $kode tidak valid ditolak");
}

// IKM = Σ(NRR × 1/9) × 25 dan batas mutu Permenpan-RB 14/2017.
$nrr = static fn(float $n): array => array_fill_keys(array_keys(permohonan_survei_skm()), $n);
sv(permohonan_survei_ikm($nrr(4)) === 100.0 && permohonan_survei_ikm($nrr(1)) === 25.0, 'IKM batas 25-100');
sv(permohonan_survei_ikm(['u1' => 4]) === null, 'IKM butuh 9 unsur');
$campur = ['u1' => 3.5, 'u2' => 3.2, 'u3' => 3.0, 'u4' => 4.0, 'u5' => 3.4, 'u6' => 3.6, 'u7' => 3.8, 'u8' => 2.9, 'u9' => 3.1];
sv(permohonan_survei_ikm($campur) === round(array_sum($campur) / 9 * 25, 2), 'IKM rata-rata tertimbang NRR');
foreach ([[88.31, 'A'], [88.30, 'B'], [76.61, 'B'], [76.60, 'C'], [65.00, 'C'], [64.99, 'D']] as [$nilai, $huruf]) {
    sv(permohonan_survei_mutu($nilai)[0] === $huruf, "Mutu $nilai = $huruf");
}
sv(permohonan_survei_tanggal(new DateTimeImmutable('2026-12-04 16:30:00', new DateTimeZone('UTC'))) === '2026-12-05', 'Tanggal survei memakai WITA');

// Rekap admin: filter periode cepat, bagian, tautan, dan sel Excel (tanpa database).
require_once __DIR__.'/../public/admin/survei_rekap.php';
$hari = permohonan_survei_tanggal();
[$th, $bl] = [(int)substr($hari, 0, 4), (int)substr($hari, 5, 2) - 1];
if ($bl === 0) [$th, $bl] = [$th - 1, 12];
$lalu = survei_rekap_filter(['periode' => 'bulan_lalu']);
sv($lalu['dari'] === sprintf('%04d-%02d-01', $th, $bl) && $lalu['sampai'] === sprintf('%04d-%02d-%02d', $th, $bl, (int)date('t', mktime(0, 0, 0, $bl, 1, $th))), 'Periode bulan lalu');
$tujuh = survei_rekap_filter(['periode' => '7_hari', 'dari' => '2000-01-01']);
sv($tujuh['sampai'] === $hari && (new DateTimeImmutable($tujuh['dari']))->diff(new DateTimeImmutable($hari))->days === 6, 'Periode 7 hari (menimpa tanggal manual)');
$f = survei_rekap_filter(['periode' => 'hari_ini']);
sv($f['dari'] === $hari && $f['sampai'] === $hari, 'Periode hari ini');
$f = survei_rekap_filter([]);
sv($f['periode'] === 'bulan_ini' && $f['dari'] === substr($hari, 0, 8).'01' && $f['sampai'] === $hari && $f['bagian'] === 'ringkasan', 'Bawaan bulan ini, bagian ringkasan');
$f = survei_rekap_filter(['dari' => '2026-03-10', 'sampai' => '2026-03-01', 'bagian' => 'skm', 'periode' => 'tahun']);
sv($f['periode'] === '' && $f['dari'] === '2026-03-01' && $f['sampai'] === '2026-03-10' && $f['bagian'] === 'skm', 'Tanggal manual (terbalik ditukar), periode tak dikenal diabaikan');
$f = survei_rekap_filter(['dari' => '2026-02-30', 'bagian' => '<x>']);
sv($f['dari'] === substr($hari, 0, 8).'01' && $f['bagian'] === 'ringkasan', 'Tanggal & bagian tidak valid jatuh ke bawaan');
$u = survei_rekap_url(survei_rekap_filter(['periode' => 'bulan_lalu', 'layanan' => 'Kartu Keluarga', 'peran' => 'pemohon']), ['bagian' => 'spak']);
sv($u === '?tab=survei&periode=bulan_lalu&layanan=Kartu+Keluarga&peran=pemohon&bagian=spak', 'Tautan sub-tab membawa filter');
sv(str_contains(survei_rekap_url(survei_rekap_filter(['dari' => '2026-03-01', 'sampai' => '2026-03-10']), ['export' => 'skm']), 'dari=2026-03-01&sampai=2026-03-10&bagian=ringkasan&export=skm'), 'Tautan unduh membawa tanggal manual');
sv(survei_rekap_sel('=SUM(1,1)') === '&#039;=SUM(1,1)' && survei_rekap_sel('@x') === '&#039;@x' && survei_rekap_sel('-') === '-' && survei_rekap_sel('-5') === '-5'
    && survei_rekap_sel('<b>') === '&lt;b&gt;', 'Sel Excel: rumus dinetralkan, HTML di-escape');
sv(survei_rekap_kategori(6.0)[0] === 'A' && survei_rekap_kategori(4.0)[0] === 'C' && survei_rekap_kategori(null) === null, 'Kategori SPKP/SPAK dari persen');
$f = survei_rekap_filter(['bagian' => 'responden', 'cari' => ' Budi ', 'hal' => '3', 'periode' => 'bulan_ini']);
sv($f['cari'] === 'Budi' && $f['hal'] === 3 && survei_rekap_filter(['hal' => '-2'])['hal'] === 1 && survei_rekap_filter(['hal' => ['x']])['hal'] === 1, 'Filter pencarian & halaman responden');
sv(str_contains(survei_rekap_url($f, ['hal' => 2]), 'bagian=responden&cari=Budi&hal=2') && !str_contains(survei_rekap_url($f, ['bagian' => 'skm']), 'cari')
    && !str_contains(survei_rekap_url($f, ['export' => 'skm']), 'cari'), 'Pencarian hanya dibawa di sub-tab Responden');
$f = survei_rekap_filter(['banding' => 'spkp', 'dimensi' => 'usia']);
sv($f['banding'] === 'spkp' && $f['dimensi'] === 'usia' && survei_rekap_filter(['banding' => 'x'])['banding'] === 'skm'
    && survei_rekap_filter(['dimensi' => ['y']])['dimensi'] === 'jenis_kelamin' && survei_rekap_filter(['dimensi' => '<x>'])['dimensi'] === 'jenis_kelamin', 'Filter instrumen & dimensi perbandingan');
sv(str_contains(survei_rekap_url($f), 'bagian=ringkasan&banding=spkp&dimensi=usia') && !str_contains(survei_rekap_url($f, ['bagian' => 'skm']), 'banding')
    && !str_contains(survei_rekap_url($f, ['export' => 'xls']), 'dimensi') && !str_contains(survei_rekap_url(survei_rekap_filter([])), 'banding'), 'Perbandingan hanya dibawa di Ringkasan, nilai bawaan tidak ditulis');
[$w, $p] = survei_rekap_where(survei_rekap_filter([]), true, '5%_');
sv(str_contains($w, 'LEFT JOIN tb_users u') && end($p) === '%5\\%\\_%' && count($p) === 6 && !str_contains(survei_rekap_where(survei_rekap_filter([]))[0], 'tb_users'), 'Pencarian LIKE di-escape, akun hanya bila diminta');
echo "Aturan survei lulus: $count\n";

if (!in_array('--integration', $argv, true)) exit;

require_once __DIR__.'/../app/config/env_loader.php';
loadEnv(__DIR__.'/../app/config/.env');
if (!in_array((string)env('DB_HOST', 'localhost'), ['localhost', '127.0.0.1', '::1'], true)) throw new RuntimeException('Uji integrasi hanya untuk database lokal.');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli((string)env('DB_HOST', 'localhost'), (string)env('DB_USER', 'root'), (string)env('DB_PASS', ''), (string)env('DB_NAME'));
$original = (string)env('DB_NAME');
$testDb = 'siprima_survei_test_'.bin2hex(random_bytes(4));

function svRequest(array $post, int $user = 501, string $role = 'user'): array {
    global $testDb;
    $post += ['csrf_token' => 'fixture-csrf'];
    $proc = proc_open([PHP_BINARY, __DIR__.'/survei_request_fixture.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fwrite($pipes[0], json_encode(['database' => $testDb, 'post' => $post, 'user' => $user, 'role' => $role]));
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($proc) !== 0) throw new RuntimeException('Fixture gagal: '.substr($err, 0, 300));
    $res = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
    $start = strpos($res['body'], '{');
    return ['code' => $res['code'], 'json' => $start === false ? [] : (json_decode(substr($res['body'], $start), true) ?? [])];
}
function svSatu(string $sql): ?array { global $db; return $db->query($sql)->fetch_assoc(); }
// $extra di kiri agar menimpa nilai bawaan.
$jawab = static fn(array $extra = []): array => $extra + array_map('strval', permohonan_survei_kolom_nilai()) + ['rating' => '5', 'service_rating' => '4', 'pesan' => ''];

try {
    $db->query("CREATE DATABASE $testDb CHARACTER SET utf8mb4");
    $db->select_db($testDb);
    foreach (['2026-08-21_create_permohonan_feedback.sql', '20260910_feedback_service_rating.sql', '20261204_permohonan_survei.sql'] as $file) {
        $db->multi_query(file_get_contents(__DIR__.'/../sql/'.$file));
        do { if ($r = $db->store_result()) $r->free(); } while ($db->more_results() && $db->next_result());
    }
    // Tabel layanan minimal (kolom yang dibaca identitas survei). Data fiktif, tanpa NIK.
    $db->query("CREATE TABLE tb_users (id INT PRIMARY KEY, role VARCHAR(30), id_desa INT)");
    $db->query("CREATE TABLE tb_kartukeluarga (id INT PRIMARY KEY, id_user INT, id_desa INT, status VARCHAR(20), nama_pemohon VARCHAR(100), nama_kepalaKeluarga VARCHAR(100), updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP)");
    $db->query("CREATE TABLE tb_kia (id INT PRIMARY KEY, id_user INT, id_desa INT, status VARCHAR(20), nama_pemohon VARCHAR(100), data_anak TEXT, updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP)");
    $db->query("CREATE TABLE tb_cetak_ktp (id INT PRIMARY KEY, id_user INT, id_desa INT, status VARCHAR(20), nama_pemohon VARCHAR(100), nama_pemilik VARCHAR(100), updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP)");
    $db->query("INSERT INTO tb_users VALUES (501,'user',0),(502,'user',0),(601,'petugas_desa',9),(602,'petugas_desa',9)");
    $db->query("INSERT INTO tb_kartukeluarga (id,id_user,id_desa,status,nama_pemohon,nama_kepalaKeluarga) VALUES
        (1,501,3,'selesai','Pemohon Uji','Kepala Uji'),(2,501,3,'selesai','Pemohon Uji','Kepala Dua'),(3,501,3,'diproses','Pemohon Uji','Kepala Tiga')");
    $db->query("INSERT INTO tb_kia (id,id_user,id_desa,status,nama_pemohon,data_anak) VALUES
        (1,501,3,'selesai','Pemohon Uji','[{\"nama\":\"Anak Satu\"},{\"nama\":\"Anak Dua\"}]'),(2,601,9,'selesai','Warga Uji','[{\"nama\":\"Anak Desa\"}]')");
    $db->query("INSERT INTO tb_cetak_ktp (id,id_user,id_desa,status,nama_pemohon,nama_pemilik,updated_at) VALUES (1,501,3,'selesai','Pemohon Uji','Pemilik Lama',NOW() - INTERVAL 40 DAY)");

    $r = svRequest(['action' => 'cek', 'csrf_token' => 'salah']);
    sv($r['code'] === 403, 'CSRF salah ditolak');
    $r = svRequest(['action' => 'trigger', 'source_table' => 'tb_kartukeluarga', 'permohonan_id' => 3, 'trigger_type' => 'konfirmasi']);
    sv($r['json']['should_prompt'] === false && !svSatu("SELECT id FROM tb_permohonan_feedback WHERE permohonan_id=3"), 'Permohonan belum Selesai tidak memicu survei');
    $r = svRequest(['action' => 'trigger', 'source_table' => 'tb_kia', 'permohonan_id' => 1, 'trigger_type' => 'download'], 502);
    sv($r['code'] === 403, 'KIA milik orang lain ditolak');

    $r = svRequest(['action' => 'cek']);
    sv($r['json']['should_prompt'] === true && $r['json']['source_table'] === 'tb_kia' && $r['json']['permohonan_id'] === 1
        && $r['json']['nama_subjek'] === 'Anak Satu, Anak Dua', 'Cek membuka survei KIA Selesai');
    sv(svSatu("SELECT status FROM tb_permohonan_feedback WHERE source_table='tb_kia' AND permohonan_id=1")['status'] === 'pending', 'Catatan pending dibuat');
    sv(!svSatu("SELECT id FROM tb_permohonan_feedback WHERE source_table='tb_cetak_ktp'"), 'KTP-el Selesai lebih dari 30 hari tidak ditagih');
    $kia = ['source_table' => 'tb_kia', 'permohonan_id' => 1];
    $r = svRequest(['action' => 'skip'] + $kia);
    sv($r['code'] === 422 && svSatu("SELECT status FROM tb_permohonan_feedback WHERE source_table='tb_kia' AND permohonan_id=1")['status'] === 'pending', 'Lewati ditolak');
    $kurang = $jawab(); unset($kurang['a3']);
    $r = svRequest(['action' => 'submit'] + $kia + $kurang);
    sv($r['code'] === 422 && !svSatu('SELECT id FROM tb_permohonan_survei'), 'Survei belum lengkap ditolak');
    $r = svRequest(['action' => 'submit'] + $kia + $jawab(['rating' => '3']));
    sv($r['code'] === 422, 'Rating rendah tanpa pesan ditolak');
    $r = svRequest(['action' => 'submit'] + $kia + $jawab(['jenis_feedback' => 'aduan', 'rating' => '', 'service_rating' => '']));
    sv($r['code'] === 422, 'Aduan tanpa bintang tidak bisa melewati survei');
    $r = svRequest(['action' => 'submit'] + $kia + $jawab(['pesan' => ' Terima kasih ', 'jenis_kelamin' => 'L', 'usia' => '41']));
    sv($r['json']['saved'] === true, 'Survei lengkap tersimpan');
    $fb = svSatu("SELECT * FROM tb_permohonan_feedback WHERE source_table='tb_kia' AND permohonan_id=1");
    $sv = svSatu('SELECT * FROM tb_permohonan_survei');
    sv($fb['status'] === 'submitted' && $fb['jenis_feedback'] === 'tanggapan' && (int)$fb['rating'] === 5 && (int)$fb['service_rating'] === 4 && $fb['pesan'] === 'Terima kasih', 'Tanggapan bintang tersimpan');
    sv((int)$sv['feedback_id'] === (int)$fb['id'] && (int)$sv['respondent_user_id'] === 501 && $sv['tanggal_wita'] === permohonan_survei_tanggal()
        && (int)$sv['u9'] === 4 && (int)$sv['p8'] === 6 && $sv['jenis_kelamin'] === 'L' && (int)$sv['usia'] === 41 && $sv['pendidikan'] === null, 'Jawaban survei tersimpan');
    $r = svRequest(['action' => 'submit'] + $kia + $jawab());
    sv($r['json']['saved'] === false && (int)svSatu('SELECT COUNT(*) n FROM tb_permohonan_survei')['n'] === 1, 'Kirim ulang tidak menimpa');

    $kk1 = ['source_table' => 'tb_kartukeluarga', 'permohonan_id' => 1];
    $r = svRequest(['action' => 'trigger', 'trigger_type' => 'konfirmasi'] + $kk1);
    sv($r['json']['should_prompt'] === false && !svSatu("SELECT id FROM tb_permohonan_feedback WHERE source_table='tb_kartukeluarga'"), 'Sudah mengisi hari ini: tidak ada popup/catatan baru');
    sv(svRequest(['action' => 'cek'])['json']['should_prompt'] === false, 'Sudah mengisi hari ini: cek tidak membuka popup');

    // Esok hari: survei kemarin tidak menghalangi permohonan Selesai berikutnya.
    $db->query('UPDATE tb_permohonan_survei SET tanggal_wita = tanggal_wita - INTERVAL 1 DAY');
    $r = svRequest(['action' => 'trigger', 'trigger_type' => 'konfirmasi'] + $kk1);
    sv($r['json']['should_prompt'] === true && $r['json']['layanan'] === 'Kartu Keluarga', 'Hari berikutnya popup muncul lagi');
    // Dua tab: survei lain tersimpan lebih dulu hari ini -> kiriman ini dibatalkan utuh (transaksi), tetap pending.
    $db->query("INSERT INTO tb_permohonan_feedback (source_table,permohonan_id,respondent_user_id,respondent_role,jenis_layanan,nama_pemohon,nama_subjek,trigger_type,status)
        VALUES ('tb_kartukeluarga',2,501,'pemohon','Kartu Keluarga','Pemohon Uji','Kepala Dua','konfirmasi','submitted')");
    $lain = (int)$db->insert_id;
    $nilai = implode(',', array_map('strval', permohonan_survei_kolom_nilai()));
    $db->query("INSERT INTO tb_permohonan_survei (feedback_id,respondent_user_id,tanggal_wita,".implode(',', array_keys(permohonan_survei_kolom_nilai())).")
        VALUES ($lain,501,'".permohonan_survei_tanggal()."',$nilai)");
    $r = svRequest(['action' => 'submit'] + $kk1 + $jawab());
    sv($r['json']['saved'] === false && str_contains($r['json']['message'], 'sudah mengisi survei hari ini')
        && svSatu("SELECT status FROM tb_permohonan_feedback WHERE source_table='tb_kartukeluarga' AND permohonan_id=1")['status'] === 'pending', 'Batas sekali sehari dijaga database, transaksi dibatalkan');

    // Petugas desa: hanya catatan miliknya sendiri.
    $kia2 = ['source_table' => 'tb_kia', 'permohonan_id' => 2];
    $r = svRequest(['action' => 'trigger', 'trigger_type' => 'download'] + $kia2, 601, 'petugas_desa');
    sv($r['json']['should_prompt'] === true && svSatu("SELECT respondent_role FROM tb_permohonan_feedback WHERE source_table='tb_kia' AND permohonan_id=2")['respondent_role'] === 'petugas_registrasi', 'Petugas desa disurvei sebagai petugas registrasi');
    $r = svRequest(['action' => 'submit'] + $kia2 + $jawab(), 602, 'petugas_desa');
    sv($r['code'] === 403, 'Petugas desa lain tidak bisa mengisi survei rekannya');
    $r = svRequest(['action' => 'submit'] + $kia2 + $jawab(), 601, 'petugas_desa');
    sv($r['json']['saved'] === true, 'Petugas desa mengisi survei');
    $r = svRequest(['action' => 'cek'], 1, 'operator');
    sv($r['json']['should_prompt'] === false, 'Peran lain tidak disurvei');

    // Rekap admin: IKM dari 3 survei tersimpan (semua unsur SKM bernilai 4 -> IKM 100, mutu A).
    $admin = static function (array $get, string $role = 'admin') use ($testDb): string {
        $proc = proc_open([PHP_BINARY, __DIR__.'/survei_request_fixture.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        fwrite($pipes[0], json_encode(['database' => $testDb, 'target' => 'admin', 'get' => $get, 'user' => 9, 'role' => $role]));
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
        return (string)(json_decode($out, true)['body'] ?? '');
    };
    $db->query("UPDATE tb_permohonan_feedback SET nama_pemohon='<b>xss</b>' WHERE source_table='tb_kia' AND permohonan_id=2");
    $db->query("INSERT INTO tb_permohonan_feedback (source_table,permohonan_id,respondent_user_id,respondent_role,jenis_layanan,nama_pemohon,nama_subjek,trigger_type,status)
        VALUES ('tb_kartukeluarga',9,501,'pemohon','<script>x</script>','Uji','Uji','konfirmasi','submitted')");
    $xssId = (int)$db->insert_id;
    $db->query("INSERT INTO tb_permohonan_survei (feedback_id,respondent_user_id,tanggal_wita,".implode(',', array_keys(permohonan_survei_kolom_nilai())).")
        VALUES ($xssId,777,'".permohonan_survei_tanggal()."',$nilai)");
    $html = $admin(['tab' => 'survei', 'dari' => '2000-01-01', 'sampai' => '2099-12-31']);
    sv(str_contains($html, 'Hasil Survei') && str_contains($html, 'Mutu A') && str_contains($html, '100,00'), 'Rekap admin menampilkan IKM dan mutu');
    sv(str_contains($html, '&lt;script&gt;x&lt;/script&gt;') && !str_contains($html, '<script>x</script>'), 'Nama layanan di rekap di-escape');
    sv(preg_match('/Responden<strong>(\d+)</', $html, $m) === 1 && (int)$m[1] === 4, 'Jumlah responden rekap');
    $html = $admin(['tab' => 'survei', 'dari' => '2000-01-01', 'sampai' => '2099-12-31', 'peran' => 'petugas_registrasi']);
    sv(preg_match('/Responden<strong>(\d+)</', $html, $m) === 1 && (int)$m[1] === 1, 'Filter peran pada rekap');
    $html = $admin(['tab' => 'survei', 'dari' => '2000-01-01', 'sampai' => '2000-01-02']);
    sv(str_contains($html, 'Belum ada survei pada periode'), 'Rekap kosong di luar periode');
    $html = $admin([]);
    sv(str_contains($html, 'Belum ada tanggapan') === false && str_contains($html, 'Rating Aplikasi'), 'Tab Tanggapan lama tetap tampil');
    $html = $admin(['tab' => 'survei'], 'user');
    sv(!str_contains($html, 'Hasil Survei'), 'Non-admin tidak bisa membuka rekap');

    // Sub-tab, periode cepat, saran, dan unduhan per responden. Akun fiktif (tanpa data asli); NIK tidak boleh tampil.
    $db->query("ALTER TABLE tb_users ADD nama VARCHAR(100), ADD email VARCHAR(100), ADD no_hp VARCHAR(20), ADD nik VARCHAR(16)");
    $db->query("UPDATE tb_users SET nama='Budi Uji', email='budi@contoh.test', no_hp='081200000501', nik='9999000000000501' WHERE id=501");
    $db->query("UPDATE tb_users SET nama='<i>Petugas</i> Desa', email='desa@contoh.test', no_hp='081200000601', nik='9999000000000601' WHERE id=601");
    $db->query("UPDATE tb_permohonan_feedback SET pesan='<img src=x onerror=alert(1)>' WHERE id=$xssId");
    $db->query("UPDATE tb_permohonan_feedback SET pesan='=SUM(1,1)' WHERE source_table='tb_kia' AND permohonan_id=2");
    $semua = ['tab' => 'survei', 'dari' => '2000-01-01', 'sampai' => '2099-12-31'];
    $html = $admin($semua);
    sv(str_contains($html, 'Capaian tiga instrumen') && str_contains($html, 'Responden per layanan') && preg_match('#<a href="[^"]*bagian=ringkasan"[^>]*aria-current="page">Ringkasan#', $html) === 1, 'Ringkasan: grafik & sub-tab aktif');
    $grafikDari = static fn(string $h): array => array_map(static fn($x) => json_decode(html_entity_decode($x, ENT_QUOTES, 'UTF-8'), true),
        preg_match_all('/data-grafik="([^"]+)"/', $h, $mm) ? $mm[1] : []);
    $g = $grafikDari($html);
    $g1 = $g[0] ?? [];
    sv(count($g) === 8 && $g1['label'] === ['SKM (IKM)', 'SPKP', 'SPAK'] && $g1['nilai'] === [100, 100, 100] && $g1['maks'] === 100 && $g1['warna'] === array_values(survei_rekap_warna())
        && preg_match('#<script src="https://cdn\.jsdelivr\.net/npm/chart\.js@4\.6\.2/dist/chart\.umd\.min\.js" integrity="sha384-[A-Za-z0-9+/]{64}" crossorigin="anonymous" referrerpolicy="no-referrer" defer>#', $html) === 1
        && str_contains($html, '<script src="../assets/js/survei_grafik.js" defer>') && !str_contains($html, 'assets/vendor/chart.js'), 'Ringkasan: data grafik, Chart.js CDN terkunci versi + SRI');
    sv(substr_count($html, 'class="card sv-kartu') === 6 && str_contains($html, 'fa-solid fa-face-smile') && !str_contains($html, 'class="sv-banner'),'Ringkasan: 6 kartu berikon, tanpa banner instrumen');
    sv(!str_contains($html, 'Budi Uji') && !str_contains($html, '081200000501'), 'Ringkasan: tanpa identitas responden');
    sv(str_contains($html, 'Saran terbaru') && str_contains($html, 'Terima kasih') && str_contains($html, '&lt;img src=x onerror=alert(1)&gt;')
        && !str_contains($html, '<img src=x') && !str_contains($html, 'Pemohon Uji') && !str_contains($html, 'Warga Uji') && !str_contains($html, 'xss&lt;'), 'Ringkasan: saran di-escape, tanpa nama');
    sv(preg_match('#<td>Laki-laki</td><td>1 <small>\(25%\)</small></td><td>100,00</td>#', $html) === 1, 'Ringkasan: IKM per kelompok profil');
    sv($g[1]['tipe'] === 'donat' && $g[1]['porsi'] === true && array_sum($g[1]['nilai']) === 4 && count($g[1]['warna']) === count($g[1]['label'])
        && $g[3]['tipe'] === 'donat' && $g[3]['label'] === ['Tidak diisi', 'Laki-laki'] && $g[3]['warna'] === ['#94a3b8', '#0b6e75']
        && $g[4]['responsif'] === true && $g[5]['mendatar'] === true && str_contains($html, '<h4>Pekerjaan</h4>'), 'Ringkasan: donat layanan & jenis kelamin, grafik demografi');
    sv(str_contains($html, 'id="sv-banding"') && str_contains($html, 'Sampel kecil') && !str_contains($html, '>Tertinggi</span>') && $g[7]['warna'] === survei_rekap_warna()['skm']
        && $g[7]['label'] === ['Tidak diisi', 'Laki-laki'] && str_contains($html, 'dimensi=usia#sv-banding') && str_contains($html, 'aria-current="true">SKM (IKM)'), 'Ringkasan: perbandingan bawaan SKM per jenis kelamin');
    $html = $admin($semua + ['bagian' => 'skm']);
    sv(str_contains($html, 'Mutu unsur') && str_contains($html, '0,444') && substr_count($html, 'sv-mutu--a') >= 10 && !str_contains($html, 'Capaian tiga'), 'SKM: NRR tertimbang & mutu per unsur');
    sv(str_contains($html, 'class="sv-banner sv-banner--skm"') && str_contains($html, 'IKM 100,00') && str_contains($html, '4 responden</span>')
        && preg_match('#class="sv-banner-unduh" href="[^"]*export=skm"#', $html) === 1, 'SKM: banner instrumen + unduh data SKM');
    $g = $grafikDari($html);
    sv(count($g) === 1 && $g[0]['label'] === ['U1', 'U2', 'U3', 'U4', 'U5', 'U6', 'U7', 'U8', 'U9'] && str_starts_with($g[0]['labelPenuh'][0], 'U1 ')
        && $g[0]['responsif'] === true && empty($g[0]['mendatar']) && $g[0]['warna'] === survei_rekap_warna()['skm'], 'SKM: batang tegak berlabel pendek, nama unsur di tooltip');
    $html = $admin($semua + ['bagian' => 'spkp']);
    sv(str_contains($html, 'SPKP), 8 pernyataan') && str_contains($html, '<b>P8</b>') && str_contains($html, '100,0%'), 'SPKP: rata-rata, persen, kategori');
    $html = $admin($semua + ['bagian' => 'spak']);
    sv(str_contains($html, 'SPAK), 5 pernyataan') && str_contains($html, '<b>A5</b>') && !str_contains($html, '<b>P1</b>')
        && str_contains($html, 'sv-banner--spak') && str_contains($html, 'Indeks SPAK 6,00 / 6') && str_contains($html, 'export=spak'), 'SPAK: pernyataan sendiri, banner + unduh');
    $html = $admin($semua + ['bagian' => 'responden']);
    sv(str_contains($html, '<b>Budi Uji</b>') && str_contains($html, '081200000501') && str_contains($html, 'budi@contoh.test') && str_contains($html, '&lt;i&gt;Petugas&lt;/i&gt; Desa')
        && !str_contains($html, '<i>Petugas') && substr_count($html, '<b>Budi Uji</b>') === 3 && !str_contains($html, '9999000000000') && str_contains($html, '4 pengisian survei')
        && str_contains($html, 'Laki-laki · 41 th') && str_contains($html, 'data pribadi') && !str_contains($html, 'data-grafik'), 'Responden: identitas tampil ter-escape, tanpa NIK');
    $html = $admin($semua + ['bagian' => 'responden', 'cari' => '0812000005']);
    sv(str_contains($html, '3 pengisian survei cocok') && !str_contains($html, 'Desa</') && !str_contains($html, 'Petugas&lt;'), 'Responden: cari nomor HP');
    $html = $admin($semua + ['bagian' => 'responden', 'cari' => '%']);
    sv(str_contains($html, 'Tidak ada responden yang cocok'), 'Responden: wildcard % dicari sebagai teks');
    sv(!str_contains($admin($semua + ['bagian' => 'responden'], 'user'), 'Budi Uji'), 'Non-admin tidak bisa melihat daftar responden');
    mysqli_report(MYSQLI_REPORT_OFF);
    $hal = survei_rekap_responden($db, survei_rekap_filter($semua + ['hal' => '9']), 3);
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    sv(!$hal['galat'] && $hal['total'] === 4 && $hal['halaman'] === 2 && $hal['hal'] === 2 && count($hal['baris']) === 1, 'Responden: halaman dibatasi ke halaman terakhir');
    $html = $admin($semua + ['bagian' => 'unduh']);
    sv(substr_count($html, 'Unduh .xls') === 5 && str_contains($html, 'export=gabungan'), 'Unduh: 5 pilihan file');
    $html = $admin(['tab' => 'survei', 'periode' => 'hari_ini']);
    sv(preg_match('/Responden<strong>(\d+)</', $html, $m) === 1 && (int)$m[1] === 3 && str_contains($html, 'aria-current="true">Hari ini'), 'Periode cepat hari ini');
    $xls = $admin($semua + ['export' => 'skm']);
    sv(str_starts_with($xls, '<!DOCTYPE html>') && str_contains($xls, 'Data Survei SKM per Responden') && substr_count($xls, '<tr>') === 6
        && str_contains($xls, '<b>100,00</b>') && !str_contains($xls, 'P1 ') && !str_contains($xls, '<nav'), 'Unduh SKM per responden');
    $xls = $admin($semua + ['export' => 'gabungan']);
    sv(str_contains($xls, '<th>Saran</th>') && str_contains($xls, '<td>Terima kasih</td>') && str_contains($xls, '&#039;=SUM(1,1)') && str_contains($xls, '&lt;img src=x')
        && str_contains($xls, '<th>Nama</th><th>No HP</th><th>Email</th>') && str_contains($xls, '<td>Budi Uji</td><td class="t">081200000501</td><td>budi@contoh.test</td>')
        && str_contains($xls, '&lt;i&gt;Petugas') && !str_contains($xls, '9999000000000'), 'Unduh gabungan: identitas responden, saran aman, tanpa NIK');
    sv(str_contains($admin($semua + ['export' => 'xls']), 'IKM kelompok') && str_contains($admin($semua + ['export' => 'lain']), 'Hasil Survei'), 'Unduh ringkasan & kode tak dikenal');
    sv(!str_contains($admin($semua + ['export' => 'gabungan'], 'user'), 'Data Survei'), 'Non-admin tidak bisa mengunduh');
    // Perbandingan per kelompok: SPKP responden laki-laki diturunkan ke 3 (50%), kelompok lain tetap 6 (100%).
    $db->query('UPDATE tb_permohonan_survei SET ' . implode(', ', array_map(static fn($k) => "$k = 3", array_keys(permohonan_survei_spkp()))) . " WHERE jenis_kelamin = 'L'");
    $html = $admin($semua + ['banding' => 'spkp']);
    $g = $grafikDari($html);
    sv(str_contains($html, 'SPKP tertinggi: <b>Tidak diisi</b> (100,00) · terendah: <b>Laki-laki</b> (50,00) · selisih 50,00 poin') && substr_count($html, '>Tertinggi</span>') === 1
        && end($g)['nilai'] === [100, 50] && end($g)['warna'] === survei_rekap_warna()['spkp'] && str_contains($html, 'banding=spkp&amp;dimensi=usia#sv-banding'), 'Perbandingan SPKP per jenis kelamin: tertinggi & selisih');

    // Dashboard Admin: ringkasan bulan ini. Mode laporan mysqli sama dengan aplikasi (OFF, koneksi.php).
    require_once __DIR__.'/../public/admin/survei_rekap.php';
    mysqli_report(MYSQLI_REPORT_OFF);
    $bulanLalu = (new DateTimeImmutable(survei_rekap_filter([])['dari']))->modify('-1 day')->format('Y-m-d 12:00:00');
    $db->query("INSERT INTO tb_permohonan_feedback (source_table,permohonan_id,respondent_user_id,respondent_role,jenis_layanan,nama_pemohon,nama_subjek,trigger_type,status,jenis_feedback,rating,service_rating,pesan,submitted_at) VALUES
        ('tb_kartukeluarga',21,501,'pemohon','Kartu Keluarga','Nama Rahasia','Subjek Rahasia','konfirmasi','submitted','tanggapan',1,1,'lama','$bulanLalu'),
        ('tb_kartukeluarga',22,501,'pemohon','Kartu Keluarga','Nama Rahasia','Subjek Rahasia','konfirmasi','submitted','aduan',NULL,NULL,'aduan uji',NOW()),
        ('tb_kartukeluarga',23,501,'pemohon','Kartu Keluarga','Nama Rahasia','Subjek Rahasia','konfirmasi','submitted','tanggapan',2,3,'<script>alert(1)</script>',NOW() + INTERVAL 1 SECOND)");
    $dash = survei_rekap_dashboard($db);
    sv($dash['rating'] === 4.0 && $dash['service_rating'] === 3.67, 'Dashboard: rata-rata bintang aplikasi & pelayanan bulan ini (bulan lalu & aduan tidak dihitung)');
    sv($dash['survei_tersedia'] && $dash['ikm'] !== null && $dash['mutu'][0] === 'A' && $dash['spkp'] >= 1 && $dash['spkp'] <= 6 && $dash['spak'] >= 1 && $dash['spak'] <= 6
        && !array_key_exists('responden', $dash) && !array_key_exists('tanggapan', $dash), 'Dashboard: IKM, mutu, SPKP & SPAK bulan ini; tanpa jumlah responden/tanggapan');
    sv(count($dash['terbaru']) === 5 && $dash['terbaru'][0]['pesan'] === '<script>alert(1)</script>'
        && !array_key_exists('nama_pemohon', $dash['terbaru'][0]) && !array_key_exists('nama_subjek', $dash['terbaru'][0]), 'Dashboard: 5 terbaru urut, tanpa nama');
    ob_start(); survei_rekap_dashboard_render($dash); $html = (string)ob_get_clean();
    sv(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($html, '<script>alert(1)') && !str_contains($html, 'Nama Rahasia')
        && str_contains($html, '★ 4,0 / 5') && str_contains($html, 'Mutu A') && str_contains($html, 'Kualitas Pelayanan (SPKP)') && str_contains($html, 'Bebas Korupsi (SPAK)')
        && preg_match('#sv-dash-spak">\s*<h3>[^<]+</h3>\s*<p>\d,\d\d / 6</p>#', $html) === 1 && !str_contains($html, 'Responden Survei') && !str_contains($html, 'Tanggapan Masuk'), 'Dashboard: tampilan di-escape, berisi IKM/SPKP/SPAK & bintang');
    ob_start();
    survei_rekap_dashboard_render(['dari' => '2026-12-01', 'sampai' => '2026-12-04', 'survei_tersedia' => false, 'ikm' => null, 'mutu' => null,
        'spkp' => null, 'spak' => null, 'rating' => null, 'service_rating' => null, 'terbaru' => []]);
    $html = (string)ob_get_clean();
    sv(str_contains($html, 'Tabel survei belum dimigrasi') && substr_count($html, '<p>–</p>') === 5 && str_contains($html, 'Belum ada tanggapan'), 'Dashboard: tanpa data menampilkan tanda kosong');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    echo "Semua aturan & integrasi survei lulus: $count\n";
} finally {
    // Hanya database uji acak buatan tes ini yang boleh dihapus.
    if (preg_match('/^siprima_survei_test_[a-f0-9]{8}$/D', $testDb) && $testDb !== $original) {
        $db->select_db($original);
        $db->query("DROP DATABASE IF EXISTS $testDb");
    }
}
