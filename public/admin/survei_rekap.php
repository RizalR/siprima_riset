<?php
declare(strict_types=1);

// Rekap "Hasil Survei" untuk tanggapan_pemohon.php (tab survei): IKM SKM (Permenpan-RB 14/2017), SPKP, SPAK,
// rating bintang, per layanan, profil responden (dengan IKM per kelompok), saran terbaru, dan ekspor Excel
// (ringkasan + per responden tanpa identitas). Bukan entry point; guard admin di pemanggil.
if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../user/functions/permohonan_survei.php';

/** Periode cepat: kode => label. */
function survei_rekap_periode_cepat(): array
{
    return ['hari_ini' => 'Hari ini', '7_hari' => '7 hari', 'bulan_ini' => 'Bulan ini', 'bulan_lalu' => 'Bulan lalu'];
}

/** Warna seri tetap per instrumen (teal, biru, ungu: tetap terbedakan bagi buta warna); teks tetap memakai warna teks. */
function survei_rekap_warna(): array
{
    return ['skm' => '#0b6e75', 'spkp' => '#0284c7', 'spak' => '#7c3aed'];
}

/** Dimensi profil responden: kode => judul. */
function survei_rekap_dimensi(): array
{
    return ['jenis_kelamin' => 'Jenis kelamin', 'pendidikan' => 'Pendidikan', 'pekerjaan' => 'Pekerjaan', 'usia' => 'Usia'];
}

/** Bagian (sub-tab) Hasil Survei: kode => label. */
function survei_rekap_bagian(): array
{
    return ['ringkasan' => 'Ringkasan', 'skm' => 'SKM', 'spkp' => 'SPKP', 'spak' => 'SPAK', 'responden' => 'Responden', 'unduh' => 'Unduh Excel'];
}

/**
 * Filter dari GET: periode cepat atau rentang tanggal WITA (bawaan: bulan ini), layanan, peran responden, bagian,
 * pencarian & halaman daftar responden, serta instrumen & dimensi perbandingan skor. Periode cepat menimpa tanggal manual.
 */
function survei_rekap_filter(array $get): array
{
    $hariIni = permohonan_survei_tanggal();
    $h = new DateTimeImmutable($hariIni);
    $preset = [
        'hari_ini' => [$hariIni, $hariIni],
        '7_hari' => [$h->modify('-6 days')->format('Y-m-d'), $hariIni],
        'bulan_ini' => [$h->format('Y-m-01'), $hariIni],
        'bulan_lalu' => [$h->modify('first day of last month')->format('Y-m-d'), $h->modify('last day of last month')->format('Y-m-d')],
    ];
    $tanggal = static function ($v): ?string {
        $d = is_string($v) ? DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;
        return $d && $d->format('Y-m-d') === $v ? $v : null;
    };
    $periode = is_string($get['periode'] ?? null) && isset($preset[$get['periode']]) ? $get['periode'] : '';
    $dari = $tanggal($get['dari'] ?? null);
    $sampai = $tanggal($get['sampai'] ?? null);
    if ($periode === '' && $dari === null && $sampai === null) $periode = 'bulan_ini';
    if ($periode !== '') {
        [$dari, $sampai] = $preset[$periode];
    } else {
        $dari ??= $preset['bulan_ini'][0];
        $sampai ??= $hariIni;
        if ($dari > $sampai) [$dari, $sampai] = [$sampai, $dari];
    }
    $layanan = is_string($get['layanan'] ?? null) ? mb_substr(trim($get['layanan']), 0, 100) : '';
    $peran = in_array($get['peran'] ?? '', ['pemohon', 'petugas_registrasi'], true) ? $get['peran'] : '';
    $bagian = is_string($get['bagian'] ?? null) && isset(survei_rekap_bagian()[$get['bagian']]) ? $get['bagian'] : 'ringkasan';
    $cari = is_string($get['cari'] ?? null) ? mb_substr(trim($get['cari']), 0, 100) : '';
    $hal = max(1, min(10000, (int)(is_string($get['hal'] ?? null) ? $get['hal'] : 1)));
    $banding = in_array($get['banding'] ?? '', ['spkp', 'spak'], true) ? $get['banding'] : 'skm';
    $dimensi = is_string($get['dimensi'] ?? null) && isset(survei_rekap_dimensi()[$get['dimensi']]) ? $get['dimensi'] : 'jenis_kelamin';
    return ['dari' => $dari, 'sampai' => $sampai, 'layanan' => $layanan, 'peran' => $peran, 'periode' => $periode, 'bagian' => $bagian,
        'cari' => $cari, 'hal' => $hal, 'banding' => $banding, 'dimensi' => $dimensi];
}

/**
 * Tautan halaman Hasil Survei yang membawa filter aktif; $ubah menimpa (mis. bagian, periode, hal). Pencarian hanya dibawa
 * di sub-tab Responden; instrumen & dimensi perbandingan (bila bukan bawaan) hanya di Ringkasan.
 */
function survei_rekap_url(array $f, array $ubah = []): string
{
    $q = ['tab' => 'survei'];
    if (isset($ubah['periode'])) {
        $q['periode'] = $ubah['periode'];
    } elseif ($f['periode'] !== '') {
        $q['periode'] = $f['periode'];
    } else {
        $q['dari'] = $f['dari'];
        $q['sampai'] = $f['sampai'];
    }
    foreach (['layanan', 'peran'] as $k) if ($f[$k] !== '') $q[$k] = $f[$k];
    $q['bagian'] = $ubah['bagian'] ?? $f['bagian'];
    if ($q['bagian'] === 'responden' && !isset($ubah['export']) && $f['cari'] !== '') $q['cari'] = $f['cari'];
    if ($q['bagian'] === 'ringkasan' && !isset($ubah['export'])) {
        if (($b = $ubah['banding'] ?? $f['banding'] ?? 'skm') !== 'skm') $q['banding'] = $b;
        if (($d = $ubah['dimensi'] ?? $f['dimensi'] ?? 'jenis_kelamin') !== 'jenis_kelamin') $q['dimensi'] = $d;
    }
    if (isset($ubah['hal']) && $ubah['hal'] > 1) $q['hal'] = $ubah['hal'];
    if (isset($ubah['export'])) $q['export'] = $ubah['export'];
    return '?' . http_build_query($q);
}

/**
 * Klausa FROM/WHERE bersama (tabel survei + tanggapan) dan parameternya. $denganAkun menambah akun responden (u) untuk
 * nama/HP/email beserta pencariannya.
 */
function survei_rekap_where(array $f, bool $denganAkun = false, string $cari = ''): array
{
    $where = ' FROM tb_permohonan_survei s JOIN tb_permohonan_feedback f ON f.id = s.feedback_id'
        . ($denganAkun ? ' LEFT JOIN tb_users u ON u.id = f.respondent_user_id' : '') . ' WHERE s.tanggal_wita BETWEEN ? AND ?';
    $params = [$f['dari'], $f['sampai']];
    if ($f['layanan'] !== '') { $where .= ' AND f.jenis_layanan = ?'; $params[] = $f['layanan']; }
    if ($f['peran'] !== '') { $where .= ' AND f.respondent_role = ?'; $params[] = $f['peran']; }
    if ($denganAkun && $cari !== '') {
        $where .= ' AND (u.nama LIKE ? OR u.no_hp LIKE ? OR u.email LIKE ? OR f.nama_pemohon LIKE ?)';
        array_push($params, ...array_fill(0, 4, '%' . addcslashes($cari, '%_\\') . '%'));
    }
    return [$where, $params];
}

/** Semua angka rekap. ['tersedia' => false] bila tabel survei belum dimigrasi. */
function survei_rekap_data(mysqli $db, array $f): array
{
    $cek = $db->query("SHOW TABLES LIKE 'tb_permohonan_survei'");
    if (!$cek || $cek->num_rows === 0) return ['tersedia' => false];

    [$where, $params] = survei_rekap_where($f);
    $ambil = static function (string $sql) use ($db, $params): array {
        $stmt = $db->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    };
    $kode = array_keys(permohonan_survei_kolom_nilai());
    $rata = implode(',', array_map(static fn($k) => "AVG(s.$k) AS $k", $kode));
    $total = $ambil("SELECT COUNT(*) AS n, AVG(f.rating) AS rating, AVG(f.service_rating) AS service_rating, $rata" . $where)[0] ?? ['n' => 0];
    $n = (int)$total['n'];
    $skm = array_keys(permohonan_survei_skm());
    $nrr = $n > 0 ? array_map('floatval', array_intersect_key($total, array_flip($skm))) : [];
    $ikm = $n > 0 ? permohonan_survei_ikm($nrr) : null;
    $skor = static function (array $kodeKelompok) use ($total, $n): ?float {
        if ($n === 0) return null;
        return round(array_sum(array_map(static fn($k) => (float)$total[$k], $kodeKelompok)) / count($kodeKelompok), 2);
    };
    // IKM sebuah kelompok dari rata-rata u1..u9 pada baris hasil GROUP BY.
    $ikmBaris = static fn(array $r): ?float => permohonan_survei_ikm(array_map('floatval', array_intersect_key($r, array_flip($skm))));

    $perLayanan = [];
    $rataSkm = implode(',', array_map(static fn($k) => "AVG(s.$k) AS $k", $skm));
    foreach ($ambil("SELECT f.jenis_layanan AS layanan, COUNT(*) AS n, $rataSkm" . $where . ' GROUP BY f.jenis_layanan ORDER BY n DESC, layanan') as $r) {
        $nilai = $ikmBaris($r);
        $perLayanan[] = ['layanan' => (string)$r['layanan'], 'n' => (int)$r['n'], 'ikm' => $nilai, 'mutu' => permohonan_survei_mutu((float)$nilai)];
    }

    // Profil responden: [label, jumlah, IKM kelompok, rata-rata SPKP kelompok, rata-rata SPAK kelompok].
    $label = permohonan_survei_profil();
    $rataKel = static fn(array $r, array $daftar): float => array_sum(array_map(static fn($k) => (float)$r[$k], array_keys($daftar))) / count($daftar);
    $barisProfil = static fn(array $r, string $nama): array => [$nama, (int)$r['n'], $ikmBaris($r),
        $rataKel($r, permohonan_survei_spkp()), $rataKel($r, permohonan_survei_spak())];
    $profil = [];
    foreach (array_slice(survei_rekap_dimensi(), 0, 3, true) as $kolom => $judul) {
        $baris = [];
        foreach ($ambil("SELECT s.$kolom AS k, COUNT(*) AS n, $rata" . $where . " GROUP BY s.$kolom ORDER BY n DESC") as $r) {
            $baris[] = $barisProfil($r, $r['k'] === null ? 'Tidak diisi' : ($label[$kolom][$r['k']] ?? (string)$r['k']));
        }
        $profil[$judul] = $baris;
    }
    $usia = "CASE WHEN s.usia IS NULL THEN 'Tidak diisi' WHEN s.usia <= 25 THEN '15–25' WHEN s.usia <= 35 THEN '26–35'
        WHEN s.usia <= 45 THEN '36–45' WHEN s.usia <= 55 THEN '46–55' ELSE '56 ke atas' END";
    $profil['Usia'] = array_map(static fn($r) => $barisProfil($r, (string)$r['k']),
        $ambil("SELECT $usia AS k, COUNT(*) AS n, $rata" . $where . ' GROUP BY k ORDER BY k'));

    // Saran terbaru dari pengisi survei pada filter ini (tanpa nama).
    $saran = array_map(static fn($r) => ['tanggal' => (string)$r['tanggal'], 'layanan' => (string)$r['layanan'], 'pesan' => (string)$r['pesan']],
        $ambil("SELECT s.tanggal_wita AS tanggal, f.jenis_layanan AS layanan, f.pesan" . $where
            . " AND TRIM(COALESCE(f.pesan, '')) <> '' ORDER BY s.tanggal_wita DESC, s.id DESC LIMIT 6"));

    $opsi = $db->query('SELECT DISTINCT f.jenis_layanan FROM tb_permohonan_survei s JOIN tb_permohonan_feedback f ON f.id = s.feedback_id ORDER BY 1');
    return [
        'tersedia' => true, 'n' => $n, 'nrr' => $nrr, 'ikm' => $ikm, 'mutu' => $ikm === null ? null : permohonan_survei_mutu($ikm),
        'spkp' => $skor(array_keys(permohonan_survei_spkp())), 'spak' => $skor(array_keys(permohonan_survei_spak())),
        'per_kode' => $n > 0 ? array_map('floatval', array_intersect_key($total, array_flip($kode))) : [],
        'rating' => $n > 0 && $total['rating'] !== null ? round((float)$total['rating'], 2) : null,
        'service_rating' => $n > 0 && $total['service_rating'] !== null ? round((float)$total['service_rating'], 2) : null,
        'per_layanan' => $perLayanan, 'profil' => $profil, 'saran' => $saran,
        'opsi_layanan' => $opsi ? array_column($opsi->fetch_all(), 0) : [],
        'responden' => $f['bagian'] === 'responden' ? survei_rekap_responden($db, $f) : null,
    ];
}

/** Skor satu responden: [IKM 25–100, rata-rata SPKP 1–6, rata-rata SPAK 1–6]. */
function survei_rekap_skor_responden(array $r): array
{
    $rata = static fn(array $daftar): float => array_sum(array_map(static fn($k) => (float)$r[$k], array_keys($daftar))) / count($daftar);
    return [permohonan_survei_ikm(array_intersect_key($r, permohonan_survei_skm())), $rata(permohonan_survei_spkp()), $rata(permohonan_survei_spak())];
}

/**
 * Daftar responden (data pribadi: nama, HP, email akun pengisi) untuk sub-tab Responden, berhalaman. NIK tidak diambil.
 * Pencarian pada nama akun, HP, email, dan nama pemohon permohonan.
 */
function survei_rekap_responden(mysqli $db, array $f, int $perHalaman = 20): array
{
    [$where, $params] = survei_rekap_where($f, true, $f['cari']);
    $tipe = str_repeat('s', count($params));
    $hasil = ['galat' => true, 'baris' => [], 'total' => 0, 'hal' => 1, 'halaman' => 1];
    $stmt = $db->prepare('SELECT COUNT(*)' . $where);
    if (!$stmt) return $hasil;
    $stmt->bind_param($tipe, ...$params);
    $total = $stmt->execute() ? (int)$stmt->get_result()->fetch_row()[0] : 0;
    $stmt->close();
    $halaman = max(1, (int)ceil($total / $perHalaman));
    $hal = min($f['hal'], $halaman);
    $offset = ($hal - 1) * $perHalaman;
    $nilai = implode(', ', array_map(static fn($k) => "s.$k", array_keys(permohonan_survei_kolom_nilai())));
    $stmt = $db->prepare("SELECT s.tanggal_wita, COALESCE(u.nama, f.nama_pemohon) AS nama, u.no_hp, u.email, f.jenis_layanan, f.respondent_role,
            s.jenis_kelamin, s.usia, s.pendidikan, s.pekerjaan, f.pesan, $nilai" . $where . ' ORDER BY s.tanggal_wita DESC, s.id DESC LIMIT ? OFFSET ?');
    if (!$stmt) return $hasil;
    $stmt->bind_param($tipe . 'ii', ...[...$params, $perHalaman, $offset]);
    $baris = $stmt->execute() ? $stmt->get_result()->fetch_all(MYSQLI_ASSOC) : null;
    $stmt->close();
    if ($baris === null) return $hasil;
    return ['galat' => false, 'baris' => $baris, 'total' => $total, 'hal' => $hal, 'halaman' => $halaman];
}

/** Profil singkat responden: "Laki-laki · 41 th · S1 · Pegawai swasta" (hanya yang diisi). */
function survei_rekap_profil_singkat(array $r): string
{
    $label = permohonan_survei_profil();
    $bagian = [$label['jenis_kelamin'][(string)$r['jenis_kelamin']] ?? null, $r['usia'] !== null ? (int)$r['usia'] . ' th' : null,
        $label['pendidikan'][(string)$r['pendidikan']] ?? null, $label['pekerjaan'][(string)$r['pekerjaan']] ?? null];
    $isi = array_filter($bagian, static fn($v) => $v !== null);
    return $isi ? implode(' · ', $isi) : '-';
}

function survei_rekap_angka(?float $v, int $desimal = 2): string
{
    return $v === null ? '-' : number_format($v, $desimal, ',', '.');
}

/** Kategori SPKP/SPAK: batas mutu SKM diterapkan pada nilai persen (rata-rata / 6 × 100). */
function survei_rekap_kategori(?float $rata): ?array
{
    return $rata === null ? null : permohonan_survei_mutu($rata / 6 * 100);
}

/** Baris tabel nilai per pertanyaan: [kode, judul, rata-rata, maks]. */
function survei_rekap_baris(array $data): array
{
    $baris = ['skm' => [], 'spkp' => [], 'spak' => []];
    foreach (permohonan_survei_skm() as $k => [$judul]) $baris['skm'][] = [strtoupper($k), $judul, $data['per_kode'][$k] ?? null, 4];
    foreach (permohonan_survei_spkp() as $k => [$judul]) $baris['spkp'][] = [strtoupper($k), $judul, $data['per_kode'][$k] ?? null, 6];
    foreach (permohonan_survei_spak() as $k => [$judul]) $baris['spak'][] = [strtoupper($k), $judul, $data['per_kode'][$k] ?? null, 6];
    return $baris;
}

/** Header unduhan .xls (tabel HTML, pola export_laporan.php). */
function survei_rekap_header_xls(string $nama): void
{
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $nama) . '"');
    header('Cache-Control: no-store, private');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
}

/** Teks sel Excel: di-escape HTML, dan diawali apostrof bila tampak seperti rumus (=, +, -, @) agar tidak dijalankan; "-" tunggal (nilai kosong) dibiarkan. */
function survei_rekap_sel($v): string
{
    $v = (string)$v;
    if (strlen($v) > 1 && !is_numeric($v) && in_array($v[0], ['=', '+', '-', '@'], true)) $v = "'" . $v;
    return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

/** Ekspor Excel ringkasan (angka agregat). */
function survei_rekap_export(array $data, array $f): never
{
    survei_rekap_header_xls('hasil_survei_' . $f['dari'] . '_' . $f['sampai'] . '.xls');
    $e = static fn($v): string => survei_rekap_sel($v);
    $tabel = static function (array $kepala, array $isi) use ($e): string {
        $html = '<table><tr>' . implode('', array_map(static fn($k) => '<th>' . $e($k) . '</th>', $kepala)) . '</tr>';
        foreach ($isi as $r) $html .= '<tr>' . implode('', array_map(static fn($v) => '<td>' . $e($v) . '</td>', $r)) . '</tr>';
        return $html . '</table><br>';
    };
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Hasil Survei ST PRIMA</title>'
        . '<style>table{border-collapse:collapse}th,td{border:1px solid #777;padding:6px}th{background:#e8eef5}</style></head><body>';
    echo '<h3>Hasil Survei Kepuasan ST PRIMA</h3><p>Periode ' . $e($f['dari']) . ' s.d. ' . $e($f['sampai']) . ' WITA'
        . ($f['layanan'] !== '' ? ' · Layanan: ' . $e($f['layanan']) : '') . ($f['peran'] !== '' ? ' · Responden: ' . $e($f['peran']) : '') . '</p>';
    echo $tabel(['Ringkasan', 'Nilai'], [
        ['Jumlah responden', $data['n']], ['IKM', survei_rekap_angka($data['ikm'])],
        ['Mutu pelayanan', $data['mutu'] ? $data['mutu'][0] . ' (' . $data['mutu'][1] . ')' : '-'],
        ['Indeks SPKP (1–6)', survei_rekap_angka($data['spkp'])], ['Indeks SPAK (1–6)', survei_rekap_angka($data['spak'])],
        ['Rating aplikasi (1–5)', survei_rekap_angka($data['rating'])], ['Rating pelayanan petugas (1–5)', survei_rekap_angka($data['service_rating'])],
    ]);
    $baris = survei_rekap_baris($data);
    echo $tabel(['Kode', 'Unsur SKM', 'NRR (1–4)', 'NRR × 1/9', 'Nilai konversi (×25)', 'Mutu'], array_map(static fn($r) => [
        $r[0], $r[1], survei_rekap_angka($r[2]), $r[2] === null ? '-' : survei_rekap_angka($r[2] / 9, 3), $r[2] === null ? '-' : survei_rekap_angka($r[2] * 25),
        $r[2] === null ? '-' : implode(' · ', permohonan_survei_mutu($r[2] * 25))], $baris['skm']));
    foreach (['spkp' => 'Pernyataan SPKP', 'spak' => 'Pernyataan SPAK'] as $kel => $judul) {
        echo $tabel(['Kode', $judul, 'Rata-rata (1–6)', 'Persen', 'Kategori'], array_map(static fn($r) => [
            $r[0], $r[1], survei_rekap_angka($r[2]), $r[2] === null ? '-' : survei_rekap_angka($r[2] / 6 * 100) . '%',
            $r[2] === null ? '-' : implode(' · ', survei_rekap_kategori($r[2]))], $baris[$kel]));
    }
    echo $tabel(['Layanan', 'Responden', 'IKM', 'Mutu'], array_map(static fn($r) => [
        $r['layanan'], $r['n'], survei_rekap_angka($r['ikm']), $r['mutu'][0] . ' (' . $r['mutu'][1] . ')'], $data['per_layanan']));
    foreach ($data['profil'] as $judul => $isi) {
        echo $tabel([$judul, 'Responden', 'IKM kelompok'], array_map(static fn($r) => [$r[0], $r[1], survei_rekap_angka($r[2])], $isi));
    }
    echo '</body></html>';
    exit;
}

/**
 * Ekspor Excel per responden: SKM, SPKP, SPAK, atau gabungan (+ saran). Memuat data pribadi akun pengisi (nama, HP,
 * email; tanpa NIK); profil hanya yang diisi responden. Baris terakhir: rata-rata tiap kolom (SKM ditambah IKM).
 */
function survei_rekap_export_responden(mysqli $db, string $jenis, array $f): never
{
    $instrumen = ['skm' => permohonan_survei_skm(), 'spkp' => permohonan_survei_spkp(), 'spak' => permohonan_survei_spak()];
    $pilih = $jenis === 'gabungan' ? $instrumen : [$jenis => $instrumen[$jenis]];
    $kode = array_merge(...array_map('array_keys', array_values($pilih)));
    [$where, $params] = survei_rekap_where($f, true);
    $stmt = $db->prepare('SELECT s.tanggal_wita, COALESCE(u.nama, f.nama_pemohon) AS nama, u.no_hp, u.email, f.jenis_layanan, f.respondent_role, s.jenis_kelamin, s.usia, s.pendidikan, s.pekerjaan, '
        . implode(', ', array_map(static fn($k) => "s.$k", $kode)) . ($jenis === 'gabungan' ? ', f.pesan' : '')
        . $where . ' ORDER BY s.tanggal_wita, s.id');
    if ($stmt) $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    $hasil = $stmt && $stmt->execute() ? $stmt->get_result() : false;
    if (!$hasil) {
        http_response_code(503);
        exit('Data survei belum dapat diunduh.');
    }
    $label = permohonan_survei_profil();
    $e = static fn($v): string => survei_rekap_sel($v);
    $judulInstrumen = ['skm' => 'SKM (1–4)', 'spkp' => 'SPKP (1–6)', 'spak' => 'SPAK (1–6)'];

    survei_rekap_header_xls('survei_' . $jenis . '_' . $f['dari'] . '_' . $f['sampai'] . '.xls');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Survei ' . $e(strtoupper($jenis)) . ' ST PRIMA</title>'
        . '<style>table{border-collapse:collapse}th,td{border:1px solid #777;padding:5px}th{background:#e8eef5}.t{mso-number-format:"\@"}</style></head><body>';
    echo '<h3>Data Survei ' . $e($jenis === 'gabungan' ? 'SKM, SPKP & SPAK' : strtoupper($jenis)) . ' per Responden – ST PRIMA</h3><p>Periode '
        . $e($f['dari']) . ' s.d. ' . $e($f['sampai']) . ' WITA' . ($f['layanan'] !== '' ? ' · Layanan: ' . $e($f['layanan']) : '')
        . ($f['peran'] !== '' ? ' · Responden: ' . $e($f['peran']) : '') . '. Memuat data pribadi responden: simpan dan bagikan hanya untuk keperluan dinas.</p>';
    $kepala = ['No', 'Tanggal (WITA)', 'Nama', 'No HP', 'Email', 'Layanan', 'Responden', 'Jenis kelamin', 'Usia', 'Pendidikan', 'Pekerjaan'];
    foreach ($pilih as $kel => $daftar) {
        foreach ($daftar as $k => [$judul]) $kepala[] = strtoupper($k) . ' ' . $judul;
        $kepala[] = 'Rata-rata ' . $judulInstrumen[$kel];
    }
    if ($jenis === 'gabungan') $kepala[] = 'Saran';
    echo '<table><tr>' . implode('', array_map(static fn($k) => '<th>' . $e($k) . '</th>', $kepala)) . '</tr>';
    $jumlah = array_fill_keys($kode, 0);
    $no = 0;
    while ($r = $hasil->fetch_assoc()) {
        $no++;
        $sel = [$no, $r['tanggal_wita'], $r['nama'] ?? '', $r['no_hp'] ?? '', $r['email'] ?? '', $r['jenis_layanan'], $r['respondent_role'] === 'petugas_registrasi' ? 'Petugas' : 'Pemohon',
            $label['jenis_kelamin'][(string)$r['jenis_kelamin']] ?? '', $r['usia'] ?? '', $label['pendidikan'][(string)$r['pendidikan']] ?? '', $label['pekerjaan'][(string)$r['pekerjaan']] ?? ''];
        foreach ($pilih as $daftar) {
            $nilai = array_map(static fn($k) => (int)$r[$k], array_keys($daftar));
            foreach (array_keys($daftar) as $k) { $sel[] = (int)$r[$k]; $jumlah[$k] += (int)$r[$k]; }
            $sel[] = survei_rekap_angka(array_sum($nilai) / count($nilai));
        }
        if ($jenis === 'gabungan') $sel[] = trim((string)($r['pesan'] ?? ''));
        // No HP (kolom ke-4) dipaksa teks agar angka 0 di depan tidak hilang.
        echo '<tr>' . implode('', array_map(static fn($v, $i) => '<td' . ($i === 3 ? ' class="t"' : '') . '>' . $e($v) . '</td>', $sel, array_keys($sel))) . '</tr>';
    }
    $stmt->close();
    $nrrSkm = [];
    if ($no > 0) {
        $kaki = ['', 'Rata-rata', '', '', '', '', '', '', '', '', ''];
        foreach ($pilih as $kel => $daftar) {
            $rataKel = [];
            foreach (array_keys($daftar) as $k) {
                $rataKel[$k] = $jumlah[$k] / $no;
                $kaki[] = survei_rekap_angka($rataKel[$k]);
            }
            $kaki[] = survei_rekap_angka(array_sum($rataKel) / count($rataKel));
            if ($kel === 'skm') $nrrSkm = $rataKel;
        }
        if ($jenis === 'gabungan') $kaki[] = '';
        echo '<tr>' . implode('', array_map(static fn($v) => '<th>' . $e($v) . '</th>', $kaki)) . '</tr>';
    }
    echo '</table>';
    if ($nrrSkm) {
        $ikm = permohonan_survei_ikm($nrrSkm);
        $mutu = permohonan_survei_mutu((float)$ikm);
        echo '<p>IKM = Σ(NRR × 1/9) × 25 = <b>' . $e(survei_rekap_angka($ikm)) . '</b> · Mutu ' . $e($mutu[0] . ' (' . $mutu[1] . ')') . ' · ' . $no . ' responden</p>';
    }
    echo '</body></html>';
    exit;
}

/** Unduhan tab Hasil Survei: xls = ringkasan; skm/spkp/spak/gabungan = per responden. Kode lain diabaikan. */
function survei_rekap_unduh(string $jenis, mysqli $db, array $data, array $f): void
{
    if ($jenis === 'xls') survei_rekap_export($data, $f);
    if (in_array($jenis, ['skm', 'spkp', 'spak', 'gabungan'], true)) survei_rekap_export_responden($db, $jenis, $f);
}

/**
 * Tampilan tab Hasil Survei. Grafik memakai Chart.js dari CDN jsDelivr (versi dikunci + SRI) lewat atribut data-grafik
 * dan assets/js/survei_grafik.js; angka selalu juga tampil di tabel, jadi halaman tetap terbaca bila CDN/skrip gagal.
 */
function survei_rekap_render(array $data, array $f): void
{
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $adaGrafik = false;
    $warna = survei_rekap_warna();
    // Wadah grafik tersembunyi sampai Chart.js berhasil menggambar. $opsi (dibaca survei_grafik.js): maks (tanpa = skala
    // otomatis), mendatar, responsif, satuan, warna, labelPenuh, tipe 'donat', porsi.
    $grafik = static function (string $judul, array $label, array $nilai, array $opsi = []) use ($e, &$adaGrafik): string {
        $adaGrafik = true;
        $tinggi = ($opsi['tipe'] ?? '') === 'donat' ? 300 : (!empty($opsi['mendatar']) ? 40 + 34 * count($label) : 260);
        $isi = ['label' => array_values($label), 'nilai' => array_map(static fn($v) => $v === null ? null : round((float)$v, 2), array_values($nilai))] + $opsi;
        return '<div class="sv-grafik" style="height:' . $tinggi . 'px" hidden><canvas role="img" aria-label="' . $e($judul) . '" data-grafik="'
            . $e(json_encode($isi, JSON_UNESCAPED_UNICODE)) . '"></canvas></div>';
    };
    // Grafik per unsur/pernyataan: label pendek (U1, P1, A1) dengan nama lengkap di tooltip, batang tegak (mendatar di layar sempit).
    $grafikUnsur = static fn(string $judul, array $baris, callable $konversi, string $warnaSeri, string $satuan = ''): string => $grafik($judul,
        array_column($baris, 0), array_map(static fn($r) => $r[2] === null ? null : $konversi($r[2]), $baris),
        ['maks' => 100, 'responsif' => true, 'warna' => $warnaSeri, 'satuan' => $satuan, 'labelPenuh' => array_map(static fn($r) => $r[0] . ' ' . $r[1], $baris)]);
    $mutuLencana = static fn(?array $m): string => $m === null ? '-'
        : '<span class="sv-mutu sv-mutu--' . $e(strtolower($m[0])) . '">' . $e($m[0]) . ' · ' . $e($m[1]) . '</span>';
    $url = static fn(array $ubah = []): string => $e(survei_rekap_url($f, $ubah));
    // Ikon bulat Font Awesome di kartu ringkasan (nama & warna dari kode ini, bukan dari data).
    $ikon = static fn(string $nama, string $warna): string => '<span class="sv-ikon sv-ikon--' . $warna . '" aria-hidden="true"><i class="fa-solid fa-' . $nama . '"></i></span>';
    // Banner per instrumen (sub-tab SKM/SPKP/SPAK): label, angka utama, mutu, responden, dan unduhan instrumen itu.
    $banner = static fn(string $kode, string $label, string $angka, string $mutuHtml, string $tambahan = ''): string => '<div class="sv-banner sv-banner--' . $kode . '"><div>'
        . '<span class="sv-banner-label">' . $e($label) . '</span><strong class="sv-banner-angka">' . $e($angka) . '</strong><p>' . $mutuHtml
        . ($tambahan !== '' ? '<span>' . $e($tambahan) . '</span>' : '') . '<span>' . (int)$data['n'] . ' responden</span></p></div>'
        . '<a class="sv-banner-unduh" href="' . $url(['export' => $kode]) . '"><i class="fa-solid fa-file-excel" aria-hidden="true"></i> Unduh data ' . strtoupper($kode) . ' (.xls)</a></div>';
    $tgl = static fn(string $d): string => date('d-m-Y', strtotime($d));
    $bagian = $f['bagian'];
    ?>
<div class="sv-chip" role="group" aria-label="Periode cepat">
<?php foreach (survei_rekap_periode_cepat() as $k => $l): ?><a href="<?= $url(['periode' => $k]) ?>"<?= $f['periode'] === $k ? ' aria-current="true"' : '' ?>><?= $e($l) ?></a><?php endforeach; ?>
</div>
<form class="filters" method="get">
<input type="hidden" name="tab" value="survei"><input type="hidden" name="bagian" value="<?= $e($bagian) ?>">
<label>Dari tanggal<input type="date" name="dari" value="<?= $e($f['dari']) ?>"></label>
<label>Sampai tanggal<input type="date" name="sampai" value="<?= $e($f['sampai']) ?>"></label>
<label>Layanan<select name="layanan"><option value="">Semua layanan</option><?php foreach (($data['opsi_layanan'] ?? []) as $l): ?><option value="<?= $e($l) ?>" <?= $f['layanan'] === $l ? 'selected' : '' ?>><?= $e($l) ?></option><?php endforeach; ?></select></label>
<label>Responden<select name="peran"><option value="">Semua</option><option value="pemohon" <?= $f['peran'] === 'pemohon' ? 'selected' : '' ?>>Pemohon</option><option value="petugas_registrasi" <?= $f['peran'] === 'petugas_registrasi' ? 'selected' : '' ?>>Petugas Registrasi</option></select></label>
<?php if ($bagian === 'responden'): ?><label>Cari nama / HP / email<input type="search" name="cari" maxlength="100" value="<?= $e($f['cari']) ?>" autocomplete="off"></label><?php endif; ?>
<button class="btn">Tampilkan</button>
</form>
<nav class="sv-sub" aria-label="Bagian hasil survei">
<?php foreach (survei_rekap_bagian() as $k => $l): ?><a href="<?= $url(['bagian' => $k]) ?>"<?= $bagian === $k ? ' aria-current="page"' : '' ?>><?= $e($l) ?></a><?php endforeach; ?>
</nav>
<p class="sv-catatan">Periode <?= $e($tgl($f['dari'])) ?> s.d. <?= $e($tgl($f['sampai'])) ?> WITA<?= $f['layanan'] !== '' ? ' · ' . $e($f['layanan']) : '' ?><?= $f['peran'] !== '' ? ' · ' . ($f['peran'] === 'pemohon' ? 'Pemohon' : 'Petugas Registrasi') : '' ?></p>
<?php if (!$data['tersedia']): ?>
<p class="sv-info" role="status">Tabel survei belum tersedia. Jalankan migrasi <code>sql/20261204_permohonan_survei.sql</code>.</p>
<?php return; endif; ?>
<?php if ($bagian === 'responden'): $d = $data['responden']; $awal = ($d['hal'] - 1) * 20; ?>
<p class="sv-info sv-pribadi" role="note">Daftar ini memuat data pribadi (nama, nomor HP, email). Gunakan hanya untuk tindak lanjut pelayanan dan jangan disebarkan.</p>
<?php if ($d['galat']): ?><p class="sv-info" role="status">Daftar responden belum dapat dimuat.</p>
<?php elseif (!$d['baris']): ?><p class="sv-info" role="status"><?= $f['cari'] !== '' ? 'Tidak ada responden yang cocok dengan pencarian “' . $e($f['cari']) . '”.' : 'Belum ada survei pada periode dan filter ini.' ?></p>
<?php else: ?>
<p class="sv-catatan"><?= (int)$d['total'] ?> pengisian survei<?= $f['cari'] !== '' ? ' cocok dengan “' . $e($f['cari']) . '”' : '' ?> · halaman <?= (int)$d['hal'] ?> dari <?= (int)$d['halaman'] ?></p>
<div class="sv-grid"><div class="table-wrap sv-panel"><table class="sv-tabel sv-responden"><thead><tr><th>No</th><th>Tanggal</th><th>Nama</th><th>No HP</th><th>Email</th><th>Layanan</th><th>Responden</th><th>Profil</th><th>IKM</th><th>SPKP</th><th>SPAK</th><th>Saran</th></tr></thead><tbody>
<?php foreach ($d['baris'] as $i => $r): [$ikmR, $spkpR, $spakR] = survei_rekap_skor_responden($r); $pesan = trim((string)($r['pesan'] ?? '')); ?>
<tr><td><?= $awal + $i + 1 ?></td><td><?= $e($tgl($r['tanggal_wita'])) ?></td><td><b><?= $e($r['nama'] ?? '-') ?></b></td><td><?= $e($r['no_hp'] ?: '-') ?></td><td><?= $e($r['email'] ?: '-') ?></td><td><?= $e($r['jenis_layanan']) ?></td><td><?= $r['respondent_role'] === 'petugas_registrasi' ? 'Petugas' : 'Pemohon' ?></td><td><?= $e(survei_rekap_profil_singkat($r)) ?></td><td><?= survei_rekap_angka($ikmR) ?></td><td><?= survei_rekap_angka($spkpR) ?></td><td><?= survei_rekap_angka($spakR) ?></td><td class="sv-sel-saran"><?= $pesan === '' ? '-' : $e(mb_strimwidth($pesan, 0, 160, '…', 'UTF-8')) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php if ($d['halaman'] > 1): ?>
<nav class="sv-halaman" aria-label="Halaman daftar responden">
<?php if ($d['hal'] > 1): ?><a href="<?= $url(['hal' => $d['hal'] - 1]) ?>">‹ Sebelumnya</a><?php endif; ?>
<span>Halaman <?= (int)$d['hal'] ?> dari <?= (int)$d['halaman'] ?></span>
<?php if ($d['hal'] < $d['halaman']): ?><a href="<?= $url(['hal' => $d['hal'] + 1]) ?>">Berikutnya ›</a><?php endif; ?>
</nav>
<?php endif; ?>
<p class="sv-catatan">IKM per responden = Σ(nilai unsur × 1/9) × 25; SPKP dan SPAK = rata-rata (1–6). Unduh data lengkap di <a href="<?= $url(['bagian' => 'unduh']) ?>">Unduh Excel</a>.</p>
<?php endif; ?>
<?php return; endif; ?>
<?php if ($bagian === 'unduh'): ?>
<?php if ($data['n'] === 0): ?><p class="sv-info" role="status">Belum ada survei pada periode dan filter ini; file yang diunduh akan kosong.</p><?php endif; ?>
<div class="sv-unduh">
<?php foreach ([
    'xls' => ['Ringkasan hasil survei', 'IKM, mutu, NRR per unsur, SPKP, SPAK, per layanan, dan profil responden (angka agregat, tanpa identitas).'],
    'skm' => ['Data SKM per responden', 'Identitas responden, jawaban U1–U9, rata-rata, dan IKM.'],
    'spkp' => ['Data SPKP per responden', 'Identitas responden, jawaban P1–P8, dan rata-ratanya.'],
    'spak' => ['Data SPAK per responden', 'Identitas responden, jawaban A1–A5, dan rata-ratanya.'],
    'gabungan' => ['Data gabungan per responden', 'Identitas responden, SKM, SPKP, SPAK, dan saran dalam satu tabel.'],
] as $k => [$judul, $isi]): ?>
<div class="card sv-unduh-kartu"><h3><?= $e($judul) ?></h3><p><?= $e($isi) ?></p><a class="btn" href="<?= $url(['export' => $k]) ?>">Unduh .xls</a></div>
<?php endforeach; ?>
</div>
<p class="sv-catatan">File per responden memuat nama, nomor HP, dan email akun pengisi (tanpa NIK). Simpan dan bagikan hanya untuk keperluan dinas.</p>
<?php return; endif; ?>
<?php if ($data['n'] === 0): ?>
<p class="sv-info" role="status">Belum ada survei pada periode dan filter ini.</p>
<?php return; endif; ?>
<?php $mutu = $data['mutu']; $baris = survei_rekap_baris($data); ?>
<?php if ($bagian === 'ringkasan'): ?>
<div class="summary sv-kartu-grid">
<div class="card sv-kartu sv-ikm"><?= $ikon('face-smile', 'teal') ?>IKM (indeks kepuasan)<strong><?= survei_rekap_angka($data['ikm']) ?></strong><span class="sv-mutu sv-mutu--<?= $e(strtolower($mutu[0])) ?>">Mutu <?= $e($mutu[0]) ?> · <?= $e($mutu[1]) ?></span></div>
<div class="card sv-kartu"><?= $ikon('users', 'biru') ?>Responden<strong><?= (int)$data['n'] ?></strong><small><?= $e($f['dari']) ?> s.d. <?= $e($f['sampai']) ?></small></div>
<div class="card sv-kartu"><?= $ikon('star', 'hijau') ?>Kualitas pelayanan (SPKP)<strong><?= survei_rekap_angka($data['spkp']) ?> / 6</strong><small><?= survei_rekap_angka($data['spkp'] / 6 * 100, 1) ?>%</small></div>
<div class="card sv-kartu"><?= $ikon('shield-halved', 'ungu') ?>Bebas korupsi (SPAK)<strong><?= survei_rekap_angka($data['spak']) ?> / 6</strong><small><?= survei_rekap_angka($data['spak'] / 6 * 100, 1) ?>%</small></div>
<div class="card sv-kartu"><?= $ikon('mobile-screen', 'amber') ?>Rating aplikasi<strong><?= survei_rekap_angka($data['rating'], 1) ?> / 5</strong></div>
<div class="card sv-kartu"><?= $ikon('user-tie', 'indigo') ?>Rating pelayanan<strong><?= survei_rekap_angka($data['service_rating'], 1) ?> / 5</strong></div>
</div>
<p class="sv-catatan">IKM = Σ(NRR tiap unsur × 1/9) × 25, sesuai Permenpan-RB 14/2017. Mutu: A ≥ 88,31 (Sangat Baik) · B ≥ 76,61 (Baik) · C ≥ 65,00 (Kurang Baik) · D (Tidak Baik).</p>
<?php $capaian = ['SKM (IKM)' => $data['ikm'], 'SPKP' => $data['spkp'] / 6 * 100, 'SPAK' => $data['spak'] / 6 * 100]; ?>
<div class="sv-grid">
<section class="table-wrap sv-panel"><h3>Capaian tiga instrumen (skala 0–100)</h3>
<?= $grafik('Capaian SKM, SPKP, dan SPAK pada skala 0 sampai 100', array_keys($capaian), array_values($capaian), ['maks' => 100, 'warna' => array_values($warna)]) ?>
<table class="sv-tabel"><thead><tr><th>Instrumen</th><th>Nilai</th><th>Kategori</th></tr></thead><tbody>
<?php foreach ($capaian as $nama => $nilai): ?><tr><td><b><?= $e($nama) ?></b></td><td><?= survei_rekap_angka($nilai) ?></td><td><?= $mutuLencana(permohonan_survei_mutu((float)$nilai)) ?></td></tr><?php endforeach; ?>
</tbody></table><p class="sv-catatan">SPKP dan SPAK dikonversi: rata-rata (1–6) ÷ 6 × 100.</p></section>
<section class="table-wrap sv-panel"><h3>Responden per layanan</h3>
<?php // Donat: paling banyak 6 irisan (5 layanan teratas + "Lainnya" abu-abu bila lebih dari 6 layanan).
    $donatLabel = array_column($data['per_layanan'], 'layanan');
    $donatNilai = array_column($data['per_layanan'], 'n');
    $warnaDonat = ['#0284c7', '#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#ec4899'];
    if (count($donatNilai) > 6) {
        $donatLabel = [...array_slice($donatLabel, 0, 5), 'Layanan lainnya'];
        $donatNilai = [...array_slice($donatNilai, 0, 5), array_sum(array_slice($donatNilai, 5))];
        $warnaDonat[5] = '#94a3b8';
    } ?>
<?= $grafik('Sebaran responden per layanan', $donatLabel, $donatNilai, ['tipe' => 'donat', 'warna' => array_slice($warnaDonat, 0, count($donatNilai)), 'satuan' => ' responden', 'porsi' => true]) ?>
<table class="sv-tabel"><thead><tr><th>Layanan</th><th>Responden</th><th>Porsi</th></tr></thead><tbody>
<?php foreach ($data['per_layanan'] as $r): ?><tr><td><?= $e($r['layanan']) ?></td><td><?= (int)$r['n'] ?></td><td><?= survei_rekap_angka($r['n'] / max(1, $data['n']) * 100, 0) ?>%</td></tr><?php endforeach; ?>
</tbody></table></section>
<section class="table-wrap sv-panel"><h3>IKM per layanan</h3>
<?= $grafik('IKM per layanan pada skala 0 sampai 100', array_column($data['per_layanan'], 'layanan'), array_column($data['per_layanan'], 'ikm'), ['maks' => 100, 'mendatar' => true, 'warna' => $warna['skm']]) ?>
<table class="sv-tabel"><thead><tr><th>Layanan</th><th>Resp.</th><th>IKM</th><th>Mutu</th></tr></thead><tbody>
<?php foreach ($data['per_layanan'] as $r): ?><tr><td><?= $e($r['layanan']) ?></td><td><?= (int)$r['n'] ?></td><td><?= survei_rekap_angka($r['ikm']) ?></td><td><?= $mutuLencana($r['mutu']) ?></td></tr><?php endforeach; ?>
</tbody></table></section>
<section class="table-wrap sv-panel"><h3>Saran terbaru</h3>
<?php if (!$data['saran']): ?><p class="sv-catatan">Belum ada saran pada periode ini.</p><?php else: ?>
<ul class="sv-saran"><?php foreach ($data['saran'] as $s): ?><li><span><?= $e($s['layanan']) ?> · <?= $e($tgl($s['tanggal'])) ?></span><?= $e(mb_strimwidth($s['pesan'], 0, 220, '…', 'UTF-8')) ?></li><?php endforeach; ?></ul>
<?php endif; ?>
<p class="sv-catatan"><a href="<?= $url(['bagian' => 'responden']) ?>">Daftar responden</a> · <a href="tanggapan_pemohon.php">Semua tanggapan</a></p></section>
<section class="table-wrap sv-panel sv-panel--penuh"><h3>Profil responden dan IKM per kelompok</h3><div class="sv-profil">
<?php foreach ($data['profil'] as $judul => $isi): $labelP = array_column($isi, 0); $jumlahP = array_column($isi, 1); ?>
<div><h4><?= $e($judul) ?></h4>
<?php if ($judul === 'Jenis kelamin'): ?>
<?= $grafik('Sebaran responden menurut jenis kelamin', $labelP, $jumlahP, ['tipe' => 'donat', 'satuan' => ' responden', 'porsi' => true,
    'warna' => array_map(static fn($l) => ['Laki-laki' => '#0b6e75', 'Perempuan' => '#0284c7'][$l] ?? '#94a3b8', $labelP)]) ?>
<?php else: ?>
<?= $grafik('Sebaran responden menurut ' . mb_strtolower($judul), $labelP, $jumlahP, ['mendatar' => $judul === 'Pekerjaan', 'responsif' => true,
    'warna' => ['Pendidikan' => '#0b6e75', 'Usia' => '#0284c7'][$judul] ?? '#059669', 'satuan' => ' responden', 'porsi' => true]) ?>
<?php endif; ?>
<table class="sv-tabel"><thead><tr><th><?= $e($judul) ?></th><th>Jumlah</th><th>IKM</th></tr></thead><tbody>
<?php foreach ($isi as [$label, $jumlah, $ikmKelompok]): ?><tr><td><?= $e($label) ?></td><td><?= (int)$jumlah ?> <small>(<?= survei_rekap_angka($jumlah / max(1, $data['n']) * 100, 0) ?>%)</small></td><td><?= survei_rekap_angka($ikmKelompok) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endforeach; ?>
</div><p class="sv-catatan">IKM kelompok dihitung dengan rumus yang sama dari responden kelompok itu; kelompok dengan sedikit responden belum mewakili.</p></section>
<?php // Perbandingan skor antarkelompok (instrumen × dimensi dipilih lewat tautan; nilai 0–100 agar seragam).
    $instrumen = ['skm' => 'SKM (IKM)', 'spkp' => 'SPKP', 'spak' => 'SPAK'];
    $judulDimensi = survei_rekap_dimensi()[$f['dimensi']];
    $kelompok = $data['profil'][$judulDimensi] ?? [];
    $nilaiKel = array_map(static fn($r) => match ($f['banding']) { 'spkp' => $r[3] / 6 * 100, 'spak' => $r[4] / 6 * 100, default => $r[2] }, $kelompok);
    $ada = array_filter($nilaiKel, static fn($v) => $v !== null);
    $maksKel = $ada ? max($ada) : null;
    $minKel = $ada ? min($ada) : null;
    $beda = $maksKel !== null && $maksKel > $minKel;
    $kecil = $data['n'] < 30 || array_filter(array_column($kelompok, 1), static fn($n) => $n < 5); ?>
<section class="table-wrap sv-panel sv-panel--penuh" id="sv-banding"><h3>Perbandingan skor per kelompok</h3>
<div class="sv-chip" role="group" aria-label="Instrumen yang dibandingkan">
<?php foreach ($instrumen as $k => $l): ?><a href="<?= $url(['banding' => $k]) ?>#sv-banding"<?= $f['banding'] === $k ? ' aria-current="true"' : '' ?>><?= $e($l) ?></a><?php endforeach; ?>
</div>
<div class="sv-chip" role="group" aria-label="Kelompok responden">
<?php foreach (survei_rekap_dimensi() as $k => $l): ?><a href="<?= $url(['dimensi' => $k]) ?>#sv-banding"<?= $f['dimensi'] === $k ? ' aria-current="true"' : '' ?>><?= $e($l) ?></a><?php endforeach; ?>
</div>
<?php if ($kecil): ?><p class="sv-info sv-pribadi" role="note">Sampel kecil (total <?= (int)$data['n'] ?> responden; ada kelompok di bawah 5 responden atau total di bawah 30). Perbedaan antarkelompok belum tentu mewakili.</p><?php endif; ?>
<?php if ($beda): ?>
<p class="sv-catatan"><?= $e($instrumen[$f['banding']]) ?> tertinggi: <b><?= $e($kelompok[array_search($maksKel, $nilaiKel, true)][0]) ?></b> (<?= survei_rekap_angka($maksKel) ?>) · terendah: <b><?= $e($kelompok[array_search($minKel, $nilaiKel, true)][0]) ?></b> (<?= survei_rekap_angka($minKel) ?>) · selisih <?= survei_rekap_angka($maksKel - $minKel) ?> poin.</p>
<?php endif; ?>
<?= $grafik($instrumen[$f['banding']] . ' per kelompok ' . mb_strtolower($judulDimensi) . ' pada skala 0 sampai 100', array_column($kelompok, 0), $nilaiKel,
    ['maks' => 100, 'responsif' => true, 'mendatar' => $f['dimensi'] === 'pekerjaan', 'warna' => $warna[$f['banding']]]) ?>
<table class="sv-tabel"><thead><tr><th><?= $e($judulDimensi) ?></th><th>Responden</th><th><?= $e($instrumen[$f['banding']]) ?> (0–100)</th><th>Kategori</th></tr></thead><tbody>
<?php foreach ($kelompok as $i => $r): ?><tr><td><?= $e($r[0]) ?><?= $beda && $nilaiKel[$i] === $maksKel ? ' <span class="sv-mutu sv-mutu--a">Tertinggi</span>' : '' ?></td><td><?= (int)$r[1] ?></td><td><?= survei_rekap_angka($nilaiKel[$i]) ?></td><td><?= $mutuLencana($nilaiKel[$i] === null ? null : permohonan_survei_mutu((float)$nilaiKel[$i])) ?></td></tr><?php endforeach; ?>
</tbody></table>
<p class="sv-catatan">SKM memakai IKM kelompok (25–100); SPKP dan SPAK memakai rata-rata kelompok (1–6) ÷ 6 × 100. Kategori memakai batas mutu SKM.</p></section>
</div>
<?php elseif ($bagian === 'skm'): ?>
<?= $banner('skm', 'Survei Kepuasan Masyarakat · 9 unsur', 'IKM ' . survei_rekap_angka($data['ikm']), $mutuLencana($mutu)) ?>
<div class="sv-grid"><section class="table-wrap sv-panel"><h3>Nilai 9 unsur SKM (skala 1–4)</h3>
<?= $grafikUnsur('Nilai konversi 9 unsur SKM pada skala 0 sampai 100', $baris['skm'], static fn(float $v) => $v * 25, $warna['skm']) ?>
<table class="sv-tabel"><thead><tr><th>Unsur</th><th>NRR</th><th>NRR × 1/9</th><th>Konversi (×25)</th><th>Mutu unsur</th></tr></thead><tbody>
<?php foreach ($baris['skm'] as [$kode, $judul, $nilai]): ?><tr><td><b><?= $e($kode) ?></b> <?= $e($judul) ?></td><td><?= survei_rekap_angka($nilai) ?></td><td><?= survei_rekap_angka($nilai === null ? null : $nilai / 9, 3) ?></td><td><?= survei_rekap_angka($nilai === null ? null : $nilai * 25) ?></td><td><?= $mutuLencana($nilai === null ? null : permohonan_survei_mutu($nilai * 25)) ?></td></tr><?php endforeach; ?>
</tbody><tfoot><tr><th>IKM</th><th></th><th><?= survei_rekap_angka($data['ikm'] / 25, 3) ?></th><th><?= survei_rekap_angka($data['ikm']) ?></th><th><?= $mutuLencana($mutu) ?></th></tr></tfoot></table>
<p class="sv-catatan">NRR = rata-rata nilai unsur. IKM = jumlah (NRR × 1/9) × 25. Grafik dan mutu unsur memakai nilai konversi (NRR × 25).</p></section></div>
<?php else: $judulKel = $bagian === 'spkp' ? 'Kualitas pelayanan (SPKP), 8 pernyataan' : 'Bebas korupsi (SPAK), 5 pernyataan'; $indeks = $data[$bagian]; ?>
<?= $banner($bagian, $bagian === 'spkp' ? 'Survei Persepsi Kualitas Pelayanan · 8 pernyataan' : 'Survei Persepsi Anti Korupsi · 5 pernyataan',
    'Indeks ' . strtoupper($bagian) . ' ' . survei_rekap_angka($indeks) . ' / 6', $mutuLencana(survei_rekap_kategori($indeks)), 'Capaian ' . survei_rekap_angka($indeks / 6 * 100, 1) . '%') ?>
<div class="sv-grid"><section class="table-wrap sv-panel"><h3><?= $e($judulKel) ?> (skala 1–6)</h3>
<?= $grafikUnsur('Capaian tiap pernyataan ' . strtoupper($bagian) . ' dalam persen', $baris[$bagian], static fn(float $v) => $v / 6 * 100, $warna[$bagian], '%') ?>
<table class="sv-tabel"><thead><tr><th>Pernyataan</th><th>Rata-rata</th><th>Persen</th><th>Kategori</th></tr></thead><tbody>
<?php foreach ($baris[$bagian] as [$kode, $judul, $nilai]): ?><tr><td><b><?= $e($kode) ?></b> <?= $e($judul) ?></td><td><?= survei_rekap_angka($nilai) ?></td><td><?= survei_rekap_angka($nilai === null ? null : $nilai / 6 * 100, 1) ?>%</td><td><?= $mutuLencana(survei_rekap_kategori($nilai)) ?></td></tr><?php endforeach; ?>
</tbody></table>
<p class="sv-catatan">Persen = rata-rata ÷ 6 × 100. Kategori memakai batas mutu SKM pada nilai persen (A ≥ 88,31 · B ≥ 76,61 · C ≥ 65,00 · D) agar seragam; bukan predikat resmi tersendiri.</p></section></div>
<?php endif; ?>
<?php if ($adaGrafik): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.6.2/dist/chart.umd.min.js" integrity="sha384-wFIO1nJgUOP2XDesMi2Xqyej8+jLnzOfBrJbdvz7Pp+UI88xOiL08fKFupi2KqR0" crossorigin="anonymous" referrerpolicy="no-referrer" defer></script>
<script src="../assets/js/survei_grafik.js" defer></script>
<?php endif; ?>
<?php
}

/**
 * Ringkasan untuk Dashboard Admin (bulan ini, WITA): IKM, SPKP, SPAK dari survei_rekap_data(), bintang aplikasi/pelayanan
 * dari semua tanggapan terkirim (termasuk API mobile dan tanggapan tanpa survei), dan 5 tanggapan terbaru tanpa nama.
 */
function survei_rekap_dashboard(mysqli $db): array
{
    $f = survei_rekap_filter([]);
    $survei = survei_rekap_data($db, $f);
    $mulai = $f['dari'] . ' 00:00:00';
    $akhir = (new DateTimeImmutable($f['sampai']))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    $ringkas = static function (bool $denganPelayanan) use ($db, $mulai, $akhir): ?array {
        $pelayanan = $denganPelayanan ? "AVG(CASE WHEN jenis_feedback = 'tanggapan' THEN service_rating END)" : 'NULL';
        $stmt = $db->prepare("SELECT AVG(CASE WHEN jenis_feedback = 'tanggapan' THEN rating END) AS rating, $pelayanan AS service_rating
            FROM tb_permohonan_feedback WHERE status = 'submitted' AND submitted_at >= ? AND submitted_at < ?");
        if (!$stmt) return null;
        $stmt->bind_param('ss', $mulai, $akhir);
        $baris = $stmt->execute() ? $stmt->get_result()->fetch_assoc() : null;
        $stmt->close();
        return $baris;
    };
    // Kolom service_rating datang dari migrasi terpisah; bila belum ada, nilai pelayanan dikosongkan.
    $tanggapan = $ringkas(true) ?? $ringkas(false) ?? [];
    $terbaru = [];
    foreach (['service_rating', 'NULL AS service_rating'] as $kolomPelayanan) {
        $hasil = $db->query("SELECT jenis_layanan, respondent_role, jenis_feedback, rating, $kolomPelayanan, pesan, submitted_at
            FROM tb_permohonan_feedback WHERE status = 'submitted' ORDER BY submitted_at DESC, id DESC LIMIT 5");
        if ($hasil) { $terbaru = $hasil->fetch_all(MYSQLI_ASSOC); break; }
    }
    $angka = static fn($v): ?float => $v === null ? null : round((float)$v, 2);
    return [
        'dari' => $f['dari'], 'sampai' => $f['sampai'],
        'survei_tersedia' => !empty($survei['tersedia']),
        'ikm' => $survei['ikm'] ?? null, 'mutu' => $survei['mutu'] ?? null, 'spkp' => $survei['spkp'] ?? null, 'spak' => $survei['spak'] ?? null,
        'rating' => $angka($tanggapan['rating'] ?? null), 'service_rating' => $angka($tanggapan['service_rating'] ?? null),
        'terbaru' => $terbaru,
    ];
}

/** Seksi Dashboard Admin: kartu ringkas survei & tanggapan bulan ini, lalu 5 tanggapan terbaru. */
function survei_rekap_dashboard_render(array $d): void
{
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $bintang = static fn(?float $v): string => $v === null ? '–' : '★ ' . survei_rekap_angka($v, 1) . ' / 5';
    // Meter capaian 0–100 (dekoratif; angkanya sudah tertulis di kartu). Tidak tampil bila nilai kosong.
    $meter = static fn(?float $persen): string => $persen === null ? ''
        : '<span class="sv-dash-meter" aria-hidden="true"><span style="--p:' . sprintf('%.1f', max(0, min(100, $persen))) . '%"></span></span>';
    $periode = date('d-m-Y', strtotime($d['dari'])) . ' s.d. ' . date('d-m-Y', strtotime($d['sampai']));
    $mutu = $d['mutu'];
    ?>
<section class="sv-dash" aria-labelledby="svDashJudul">
    <div class="sv-dash-kepala">
        <h2 id="svDashJudul"><i class="fas fa-square-poll-vertical" aria-hidden="true"></i> Survei &amp; Tanggapan Bulan Ini</h2>
        <span class="sv-dash-periode"><?= $e($periode) ?> WITA</span>
    </div>
    <div class="cards sv-dash-cards">
        <div class="card sv-dash-ikm">
            <h3>IKM (kepuasan)</h3>
            <p><?= $d['ikm'] === null ? '–' : $e(survei_rekap_angka($d['ikm'])) ?></p>
            <span class="sv-dash-info"><?= $mutu ? 'Mutu ' . $e($mutu[0]) . ' · ' . $e($mutu[1]) : ($d['survei_tersedia'] ? 'Belum ada survei bulan ini' : 'Tabel survei belum dimigrasi') ?></span>
            <?= $meter($d['ikm']) ?>
        </div>
        <?php foreach (['spkp' => 'Kualitas Pelayanan (SPKP)', 'spak' => 'Bebas Korupsi (SPAK)'] as $kode => $judul): $nilai = $d[$kode]; $kategori = survei_rekap_kategori($nilai); ?>
        <div class="card sv-dash-<?= $kode ?>">
            <h3><?= $e($judul) ?></h3>
            <p><?= $nilai === null ? '–' : $e(survei_rekap_angka($nilai) . ' / 6') ?></p>
            <span class="sv-dash-info"><?= $kategori ? $e(survei_rekap_angka($nilai / 6 * 100, 1) . '% · ' . $kategori[0] . ' · ' . $kategori[1]) : 'Skala 1–6' ?></span>
            <?= $meter($nilai === null ? null : $nilai / 6 * 100) ?>
        </div>
        <?php endforeach; ?>
        <div class="card sv-dash-app">
            <h3>Rating Aplikasi</h3>
            <p><?= $e($bintang($d['rating'])) ?></p>
            <span class="sv-dash-info">Kemudahan aplikasi</span>
        </div>
        <div class="card sv-dash-layan">
            <h3>Rating Pelayanan</h3>
            <p><?= $e($bintang($d['service_rating'])) ?></p>
            <span class="sv-dash-info">Pelayanan petugas</span>
        </div>
    </div>
    <div class="sv-dash-daftar">
        <h3>5 tanggapan terbaru</h3>
        <?php if (!$d['terbaru']): ?>
            <p class="sv-dash-kosong">Belum ada tanggapan yang dikirim.</p>
        <?php else: ?>
        <ul>
            <?php foreach ($d['terbaru'] as $t):
                $pesan = trim((string)($t['pesan'] ?? '')); ?>
            <li>
                <div class="sv-dash-meta">
                    <strong><?= $e($t['jenis_layanan'] ?? '-') ?></strong>
                    <span><?= ($t['respondent_role'] ?? '') === 'petugas_registrasi' ? 'Petugas' : 'Pemohon' ?></span>
                    <?php if (($t['jenis_feedback'] ?? '') === 'aduan'): ?><span class="sv-dash-aduan">Aduan</span><?php endif; ?>
                    <time><?= $e($t['submitted_at'] ? date('d-m-Y H:i', strtotime((string)$t['submitted_at'])) : '-') ?></time>
                </div>
                <div class="sv-dash-nilai">Aplikasi <?= $e($t['rating'] === null ? '–' : '★ ' . (int)$t['rating']) ?> · Pelayanan <?= $e($t['service_rating'] === null ? '–' : '★ ' . (int)$t['service_rating']) ?></div>
                <?php if ($pesan !== ''): ?><p><?= $e(mb_strimwidth($pesan, 0, 140, '…', 'UTF-8')) ?></p><?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <div class="sv-dash-tautan">
            <a href="tanggapan_pemohon.php?tab=survei">Lihat Hasil Survei</a>
            <a href="tanggapan_pemohon.php">Semua tanggapan</a>
        </div>
    </div>
</section>
<?php
}
