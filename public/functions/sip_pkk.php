<?php
// SIP PKK (Sistem Informasi Pelaporan Peristiwa Kependudukan Kolaboratif):
// - data pemakaman pada laporan kematian dan Buku Pokok Pemakaman (dibaca langsung dari
//   tb_laporan_peristiwa, tanpa tabel salinan, sehingga ikut berubah dari mana pun status diubah);
// - tautan laporan peristiwa ke permohonan baru yang dibuat petugas desa.
// Butuh kolom dari sql/20261015_sip_pkk_pemakaman_tautan.sql.

// Laporan kematian tercatat di buku sejak dikirim; yang ditolak desa keluar dari buku.
const SIPRIMA_PEMAKAMAN_STATUS = ['diajukan', 'diproses', 'selesai'];

// Tabel permohonan tujuan tindak lanjut per jenis laporan.
// pindah_datang (sql/20261027_laporan_peristiwa_dasawisma.sql): warga sudah tinggal di desa, domisili masih di luar desa.
const SIPRIMA_LAPORAN_TUJUAN = [
    'lahir' => 'tb_akta_kelahiran',
    'mati' => 'tb_akta_kematian',
    'rentan_adminduk' => 'tb_kartukeluarga',
    'pindah_datang' => 'tb_pindah_online',
];

function siprima_laporan_jenis_options(): array
{
    return ['lahir' => 'Kelahiran', 'mati' => 'Kematian', 'rentan_adminduk' => 'Rentan Administrasi', 'pindah_datang' => 'Pindah Datang'];
}

function siprima_laporan_jenis_label(string $jenis): string
{
    return siprima_laporan_jenis_options()[$jenis] ?? 'Peristiwa';
}

// Berkas wajib per jenis laporan (tipe => label). Rentan adminduk (ODGJ/disabilitas/lansia/belum rekam/tanpa data)
// memakai tipe lama foto_selfie, sehingga laporan lama tetap terbaca.
function siprima_laporan_berkas_wajib(string $jenis): array
{
    return [
        'lahir' => [
            'surat_keterangan_lahir' => 'Foto Surat Keterangan Lahir',
            'kk_suket_hilang' => 'Foto KK / Surat Keterangan Hilang KK',
            'foto_pegang_suket_lahir' => 'Foto Warga Memegang Surat Keterangan Lahir',
        ],
        'mati' => [
            'identitas_meninggal' => 'Foto Identitas yang Meninggal (KK/KTP)',
            'foto_bersama_keluarga' => 'Foto Bersama Salah Satu Keluarga yang Meninggal',
        ],
        'rentan_adminduk' => [
            'foto_selfie' => 'Foto Petugas Dasawisma Bersama Warga',
        ],
        'pindah_datang' => [
            'foto_pegang_ktp_kk' => 'Foto Kepala Keluarga/Warga Memegang KTP/KK',
            'kk_suket_hilang' => 'Foto KK / Surat Keterangan Hilang KK',
            'ktp_suket_hilang' => 'Foto KTP-el / Surat Keterangan Hilang KTP-el',
        ],
    ][$jenis] ?? [];
}

// Label semua tipe berkas laporan (wajib per jenis, opsional, dan tipe lama).
function siprima_laporan_dokumen_label(string $type): string
{
    $wajib = [];
    foreach (array_keys(siprima_laporan_jenis_options()) as $jenis) $wajib += siprima_laporan_berkas_wajib($jenis);
    $wajib['foto_selfie'] = 'Foto Petugas Bersama Warga / Foto Selfie';
    return $wajib[$type] ?? ([
        'kk' => 'Kartu Keluarga', 'ktp' => 'KTP', 'akta_lahir' => 'Akta Lahir', 'akta_kematian' => 'Akta Kematian',
        'ijazah' => 'Ijazah', 'buku_nikah' => 'Buku Nikah', 'lainnya' => 'Dokumen Lainnya',
    ][$type] ?? ucwords(str_replace('_', ' ', $type)));
}

/**
 * Isian khusus per jenis dari form lapor/edit: lahir (jenis kelamin, anak ke-, NIK ayah/ibu) dan
 * pindah datang (NIK kepala keluarga wajib, alamat asal & tujuan). Mengembalikan [data, errors];
 * kolom yang tidak berlaku untuk jenisnya bernilai null.
 */
function siprima_laporan_isian_jenis(array $post, string $jenis): array
{
    $v = static fn(string $k): string => is_string($post[$k] ?? null) ? trim($post[$k]) : '';
    $data = ['anak_ke' => null, 'nik_ayah' => null, 'nik_ibu' => null, 'alamat_asal' => null, 'alamat_tujuan' => null, 'jenis_kelamin' => null];
    $errors = [];
    if ($jenis === 'lahir') {
        if (!in_array($v('jenis_kelamin'), ['L', 'P'], true)) $errors[] = 'Jenis kelamin bayi wajib dipilih.';
        else $data['jenis_kelamin'] = $v('jenis_kelamin');
        if (!ctype_digit($v('anak_ke')) || (int)$v('anak_ke') < 1 || (int)$v('anak_ke') > 20) $errors[] = 'Anak ke- wajib diisi angka 1–20.';
        else $data['anak_ke'] = (int)$v('anak_ke');
        foreach (['nik_ayah' => 'NIK ayah', 'nik_ibu' => 'NIK ibu'] as $k => $label) {
            if (preg_match('/^[0-9]{16}$/D', $v($k)) !== 1) $errors[] = "{$label} wajib 16 digit angka.";
            else $data[$k] = $v($k);
        }
    } elseif ($jenis === 'pindah_datang') {
        foreach (['alamat_asal' => 'Alamat asal', 'alamat_tujuan' => 'Alamat tujuan'] as $k => $label) {
            $panjang = mb_strlen($v($k), 'UTF-8');
            if ($panjang < 5 || $panjang > 255) $errors[] = "{$label} wajib diisi (5–255 karakter).";
            else $data[$k] = $v($k);
        }
    }
    return [$data, $errors];
}

/**
 * Dokumen laporan yang dilampirkan otomatis ke permohonan tindak lanjut (tanpa upload ulang): path sama,
 * tipe dipetakan ke tipe form tujuan, sisanya 'lainnya'. Hanya path di uploads/laporan_peristiwa/.
 */
function siprima_laporan_dokumen_terlampir(array $laporan, string $tabelTujuan): array
{
    $peta = [
        'tb_akta_kelahiran' => ['surat_keterangan_lahir' => 'surat_keterangan_lahir', 'kk_suket_hilang' => 'kk', 'kk' => 'kk', 'buku_nikah' => 'buku_nikah'],
        'tb_akta_kematian' => ['identitas_meninggal' => 'kk_ktp_meninggal'],
        'tb_pindah_online' => ['foto_pegang_ktp_kk' => 'foto_pemohon', 'kk_suket_hilang' => 'kk_ktp', 'buku_nikah' => 'buku_nikah'],
    ][$tabelTujuan] ?? null;
    if ($peta === null) return [];
    $dokumen = json_decode((string)($laporan['dokumen'] ?? ''), true);
    $hasil = [];
    foreach (is_array($dokumen) ? $dokumen : [] as $d) {
        $path = is_array($d) && is_string($d['path'] ?? null) ? $d['path'] : '';
        if (!str_starts_with($path, 'uploads/laporan_peristiwa/') || str_contains($path, '..') || str_contains($path, '\\')) continue;
        $asal = (string)($d['type'] ?? 'lainnya');
        $hasil[] = [
            'path' => $path,
            'type' => $peta[$asal] ?? 'lainnya',
            'original_name' => siprima_laporan_dokumen_label($asal) . ' (dari laporan)',
            'size' => (int)($d['size'] ?? 0),
            'uploaded_at' => (string)($d['uploaded_at'] ?? date('Y-m-d H:i:s')),
            'dari_laporan' => (int)($laporan['id_lapor'] ?? 0),
        ];
    }
    return $hasil;
}

// Nama berkas + tautan pratinjau bertoken ($baseDir = folder public/user, akar path uploads/...).
function siprima_laporan_dokumen_tautan_html(array $d, string $baseDir): string
{
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $url = function_exists('siprima_document_token_url') ? siprima_document_token_url($baseDir, (string)$d['path']) : null;
    return $e($d['original_name']) . ($url ? ' — <a href="' . $e($url) . '" target="_blank" rel="noopener noreferrer">Lihat</a>' : '');
}

/**
 * Kotak "Dokumen pendukung lain dari laporan" pada form tindak lanjut: hanya berkas laporan yang tidak punya
 * slot unggah sendiri (tipe 'lainnya'); berkas yang cocok dengan slot ditampilkan di slotnya.
 */
function siprima_laporan_dokumen_terlampir_html(array $dokumen, string $baseDir): string
{
    $lain = array_filter($dokumen, static fn(array $d): bool => ($d['type'] ?? '') === 'lainnya');
    if (!$lain) return '';
    $html = '<div class="f-doc-group" style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:8px;padding:12px;margin-bottom:12px">'
        . '<h4 class="f-doc-group__judul">Dokumen pendukung lain dari laporan dasawisma (terlampir otomatis)</h4><ul style="margin:6px 0 0 18px">';
    foreach ($lain as $d) $html .= '<li>' . siprima_laporan_dokumen_tautan_html($d, $baseDir) . '</li>';
    return $html . '</ul></div>';
}

// Isi slot unggah yang sudah terpenuhi berkas laporan bertipe $tipe; string kosong bila tidak ada.
function siprima_laporan_dokumen_slot_html(array $dokumen, string $tipe, string $baseDir): string
{
    $cocok = array_filter($dokumen, static fn(array $d): bool => ($d['type'] ?? '') === $tipe);
    if (!$cocok) return '';
    $html = '<div class="dokumen-dari-laporan" style="margin-top:8px;padding:8px 10px;border-radius:8px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:14px">'
        . '<strong>&#10004; Terlampir dari laporan dasawisma:</strong> ';
    $html .= implode('; ', array_map(static fn(array $d): string => siprima_laporan_dokumen_tautan_html($d, $baseDir), $cocok));
    return $html . '<br><small>Unggah file hanya bila ingin mengganti berkas ini.</small></div>';
}

// Berkas laporan yang tidak diganti unggahan baru bertipe sama (unggahan petugas desa menggantikan berkas laporan).
function siprima_laporan_dokumen_tanpa_tipe(array $dokumen, array $tipeBaru): array
{
    return array_values(array_filter($dokumen, static fn(array $d): bool => ($d['type'] ?? '') === 'lainnya' || !in_array($d['type'] ?? '', $tipeBaru, true)));
}

// Saksi 1 otomatis pada akta: petugas dasawisma yang melapor. Null bila pelapor bukan dasawisma (laporan lama warga).
function siprima_laporan_saksi_dasawisma(mysqli $db, array $laporan): ?array
{
    $id = (int)($laporan['id_user'] ?? 0);
    if ($id < 1) return null;
    $stmt = $db->prepare("SELECT nama, nik FROM tb_users WHERE id = ? AND role = 'petugas_dasawisma' LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? ['nama' => (string)$row['nama'], 'nik' => (string)$row['nik']] : null;
}

// Isian pemakaman di form lapor/edit: name => [label, tipe, wajib, maxlength].
function siprima_pemakaman_isian(): array
{
    return [
        'jenis_kelamin' => ['Jenis Kelamin', 'select', true, 0],
        'umur' => ['Umur Saat Meninggal (tahun)', 'number', true, 0],
        'dusun' => ['Dusun / Lingkungan', 'text', true, 100],
        'rt' => ['RT', 'text', false, 3],
        'rw' => ['RW', 'text', false, 3],
        'sebab_kematian' => ['Sebab Kematian', 'text', true, 150],
        'tanggal_dimakamkan' => ['Tanggal Dimakamkan', 'date', true, 0],
        'lokasi_makam' => ['Lokasi Pemakaman (TPU)', 'text', true, 150],
        'nomor_makam' => ['Blok / No. Makam', 'text', false, 50],
        'nama_ahli_waris' => ['Nama Ahli Waris', 'text', false, 100],
        'no_hp_ahli_waris' => ['No. HP Ahli Waris', 'tel', false, 16],
    ];
}

function siprima_pemakaman_kosong(): array
{
    return array_fill_keys(array_keys(siprima_pemakaman_isian()), null);
}

// Kolom pemakaman di tb_akta_kematian (sql/20261023_akta_kematian_pemakaman.sql); dusun sudah ada di form akta.
function siprima_pemakaman_kolom_akta(): array
{
    return array_values(array_diff(array_keys(siprima_pemakaman_isian()), ['dusun']));
}

/**
 * HTML satu input pemakaman. Atribut required dipasang lewat JS (data-wajib) hanya saat jenis
 * peristiwa = kematian, sehingga laporan lahir/rentan tidak terhalang.
 */
function siprima_pemakaman_input(string $name, $nilai, string $kelas): string
{
    [, $tipe, $wajib, $max] = siprima_pemakaman_isian()[$name];
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $attr = ' name="' . $name . '" class="' . $e($kelas) . '"' . ($wajib ? ' data-wajib' : '');
    if ($tipe === 'select') {
        $html = '<select' . $attr . '><option value="">-- Pilih --</option>';
        foreach (['L' => 'Laki-laki', 'P' => 'Perempuan'] as $v => $label) {
            $html .= '<option value="' . $v . '"' . ((string)$nilai === $v ? ' selected' : '') . '>' . $label . '</option>';
        }
        return $html . '</select>';
    }
    $extra = match ($tipe) {
        'number' => ' min="0" max="150" inputmode="numeric"',
        'date' => ' max="' . date('Y-m-d') . '"',
        'tel' => ' inputmode="tel" placeholder="08xxxxxxxxxx"',
        default => in_array($name, ['rt', 'rw'], true) ? ' inputmode="numeric" placeholder="001"' : '',
    };
    return '<input type="' . $tipe . '"' . $attr . ' value="' . $e($nilai) . '"' . ($max ? ' maxlength="' . $max . '"' : '') . $extra . '>';
}

/**
 * Validasi isian pemakaman dari form lapor/edit laporan kematian.
 * Mengembalikan [data, errors]; isian opsional yang kosong menjadi null.
 */
function siprima_pemakaman_dari_post(array $post, string $tanggalMeninggal): array
{
    $data = siprima_pemakaman_kosong();
    foreach ($data as $k => $_) {
        $v = trim((string)($post[$k] ?? ''));
        $data[$k] = $v === '' ? null : $v;
    }
    $errors = [];
    $batas = ['dusun' => [100, 'Dusun'], 'sebab_kematian' => [150, 'Sebab kematian'], 'lokasi_makam' => [150, 'Lokasi pemakaman'],
        'nomor_makam' => [50, 'Nomor makam'], 'nama_ahli_waris' => [100, 'Nama ahli waris']];
    foreach ($batas as $k => [$max, $label]) {
        if ($data[$k] !== null && mb_strlen($data[$k], 'UTF-8') > $max) $errors[] = "{$label} maksimal {$max} karakter.";
    }

    if (!in_array($data['jenis_kelamin'], ['L', 'P'], true)) $errors[] = 'Jenis kelamin yang meninggal wajib dipilih.';
    if ($data['umur'] === null || !ctype_digit($data['umur']) || (int)$data['umur'] > 150) {
        $errors[] = 'Umur saat meninggal wajib diisi angka 0–150.';
    } else {
        $data['umur'] = (int)$data['umur'];
    }
    if ($data['dusun'] === null) $errors[] = 'Dusun/alamat yang meninggal wajib diisi.';
    foreach (['rt' => 'RT', 'rw' => 'RW'] as $k => $label) {
        if ($data[$k] !== null && !preg_match('/^[0-9]{1,3}$/', $data[$k])) $errors[] = "{$label} harus angka (maksimal 3 digit).";
    }
    if ($data['sebab_kematian'] === null) $errors[] = 'Sebab kematian wajib diisi.';
    if ($data['lokasi_makam'] === null) $errors[] = 'Lokasi pemakaman wajib diisi.';

    $tgl = $data['tanggal_dimakamkan'];
    $d = $tgl === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d', $tgl);
    if (!$d || $d->format('Y-m-d') !== $tgl) {
        $errors[] = 'Tanggal dimakamkan wajib diisi dengan tanggal yang benar.';
    } elseif ($tgl > date('Y-m-d')) {
        $errors[] = 'Tanggal dimakamkan tidak boleh lebih dari hari ini.';
    } elseif ($tanggalMeninggal !== '' && $tgl < $tanggalMeninggal) {
        $errors[] = 'Tanggal dimakamkan tidak boleh sebelum tanggal meninggal.';
    }

    if ($data['no_hp_ahli_waris'] !== null) {
        // Buang semua selain angka dan '+': nomor tempelan dari kontak/WA Android sering membawa karakter tak terlihat.
        $data['no_hp_ahli_waris'] = preg_replace('/[^0-9+]/', '', $data['no_hp_ahli_waris']);
        if (!preg_match('/^(?:\+62|0)8[0-9]{8,11}$/', $data['no_hp_ahli_waris'])) {
            $errors[] = 'No. HP ahli waris harus diawali 08 atau +628, berisi 10–14 digit.';
        }
    }
    return [$data, $errors];
}

function siprima_pemakaman_status_label(string $status): string
{
    return $status === 'diajukan' ? 'Belum diverifikasi' : 'Terverifikasi';
}

/**
 * Baris Buku Pokok Pemakaman dari laporan kematian warga/Dasawisma dan akta kematian yang diinput
 * langsung petugas desa (lokasi_makam terisi). Akta hasil tindak lanjut laporan tidak mengisi
 * kolom pemakaman, jadi tidak tercatat ganda. Filter: tahun (int, tahun meninggal), q (nama/NIK),
 * desa_petugas ([id_desa, nama_desa] untuk petugas desa), id_kecamatan & id_desa (admin).
 */
function siprima_buku_pemakaman(mysqli $db, array $f): array
{
    $rows = array_merge(siprima_buku_pemakaman_sumber($db, $f, false), siprima_buku_pemakaman_sumber($db, $f, true));
    // usort stabil (PHP 8): urutan tiap sumber pada tanggal yang sama tetap terjaga.
    usort($rows, static fn($a, $b): int => strcmp((string)$a['tanggal_lahir_mati'], (string)$b['tanggal_lahir_mati']));
    return $rows;
}

/** Satu sumber buku: tb_laporan_peristiwa ($akta = false) atau tb_akta_kematian ($akta = true). */
function siprima_buku_pemakaman_sumber(mysqli $db, array $f, bool $akta): array
{
    [$nama, $nik, $tglMati] = $akta ? ['Nama_meninggal', 'Nik_meninggal', 'tanggal_kematian'] : ['nama_subjek', 'nik_subjek', 'tanggal_lahir_mati'];
    $where = [$akta ? 'lokasi_makam IS NOT NULL' : "jenis_peristiwa = 'mati'", "status IN ('" . implode("','", SIPRIMA_PEMAKAMAN_STATUS) . "')"];
    $types = '';
    $params = [];
    if (!empty($f['tahun'])) { $where[] = "YEAR({$tglMati}) = ?"; $types .= 'i'; $params[] = (int)$f['tahun']; }
    if (isset($f['desa_petugas'])) {
        $where[] = '(id_desa = ? OR nama_desa = ?)';
        $types .= 'is';
        array_push($params, (int)$f['desa_petugas'][0], (string)$f['desa_petugas'][1]);
    }
    if (!empty($f['id_kecamatan'])) { $where[] = 'id_kecamatan = ?'; $types .= 'i'; $params[] = (int)$f['id_kecamatan']; }
    if (!empty($f['id_desa'])) { $where[] = 'id_desa = ?'; $types .= 'i'; $params[] = (int)$f['id_desa']; }
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = "({$nama} LIKE ? OR {$nik} LIKE ?)";
        $types .= 'ss';
        array_push($params, $like, $like);
    }
    $sql = $akta
        ? 'SELECT NULL AS id_lapor, Nama_meninggal AS nama_subjek, Nik_meninggal AS nik_subjek, jenis_kelamin, umur, dusun, rt, rw,
            nama_desa, nama_kecamatan, Tempat AS tempat_lahir_mati, tanggal_kematian AS tanggal_lahir_mati, sebab_kematian,
            tanggal_dimakamkan, lokasi_makam, nomor_makam, nama_ahli_waris, no_hp_ahli_waris, nama_pemohon AS nama_pelapor,
            LOWER(status) AS status
        FROM tb_akta_kematian WHERE ' . implode(' AND ', $where) . ' ORDER BY tanggal_kematian, id'
        : 'SELECT id_lapor, nama_subjek, nik_subjek, jenis_kelamin, umur, dusun, rt, rw, nama_desa, nama_kecamatan,
            tempat_lahir_mati, tanggal_lahir_mati, sebab_kematian, tanggal_dimakamkan, lokasi_makam, nomor_makam,
            nama_ahli_waris, no_hp_ahli_waris, nama_pelapor, status
        FROM tb_laporan_peristiwa WHERE ' . implode(' AND ', $where) . ' ORDER BY tanggal_lahir_mati, id_lapor';
    try {
        $stmt = $db->prepare($sql);
    } catch (mysqli_sql_exception $e) {
        $stmt = false; // kolom migrasi belum ada: sumber lain tetap tampil
    }
    if (!$stmt) {
        error_log('Buku pemakaman: query ' . ($akta ? 'tb_akta_kematian' : 'tb_laporan_peristiwa')
            . ' gagal (migrasi SIP PKK / 20261023_akta_kematian_pemakaman sudah dijalankan?) ' . $db->error);
        return [];
    }
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** Tabel buku (dipakai halaman desa, halaman admin, dan ekspor Excel). $nomorAwal untuk nomor urut halaman berpaginasi. */
function siprima_buku_pemakaman_tabel(array $rows, bool $tampilWilayah = false, int $nomorAwal = 1): string
{
    $e = static fn($v): string => htmlspecialchars(($v === null || $v === '') ? '-' : (string)$v, ENT_QUOTES, 'UTF-8');
    $tgl = static fn($v): string => $v ? date('d-m-Y', strtotime((string)$v)) : '-';
    $kepala = ['No', 'Nama', 'NIK', 'L/P', 'Umur', 'Alamat'];
    if ($tampilWilayah) $kepala[] = 'Desa / Kecamatan';
    array_push($kepala, 'Tgl Meninggal', 'Tempat Meninggal', 'Sebab Kematian', 'Tgl Dimakamkan', 'Lokasi / No. Makam',
        'Ahli Waris', 'No. HP Ahli Waris', 'Pelapor', 'Status');
    $html = '<table class="tabel-pemakaman"><thead><tr>';
    foreach ($kepala as $k) $html .= '<th>' . $k . '</th>';
    $html .= '</tr></thead><tbody>';
    if (!$rows) {
        return $html . '<tr><td colspan="' . count($kepala) . '" class="kosong">Belum ada data pemakaman.</td></tr></tbody></table>';
    }
    foreach (array_values($rows) as $i => $r) {
        $alamat = trim(($r['dusun'] ?? '') . ($r['rt'] ? ' RT ' . $r['rt'] : '') . ($r['rw'] ? ' / RW ' . $r['rw'] : ''));
        $makam = trim(($r['lokasi_makam'] ?? '') . ($r['nomor_makam'] ? ' (No. ' . $r['nomor_makam'] . ')' : ''));
        $html .= '<tr><td>' . ($nomorAwal + $i) . '</td><td>' . $e($r['nama_subjek']) . '</td>'
            . '<td style="mso-number-format:\'\@\'">' . $e($r['nik_subjek']) . '</td><td>' . $e($r['jenis_kelamin']) . '</td>'
            . '<td>' . $e($r['umur']) . '</td><td>' . $e($alamat) . '</td>';
        if ($tampilWilayah) $html .= '<td>' . $e(trim(($r['nama_desa'] ?? '') . ' / ' . ($r['nama_kecamatan'] ?? ''), ' /')) . '</td>';
        $html .= '<td>' . $tgl($r['tanggal_lahir_mati']) . '</td><td>' . $e($r['tempat_lahir_mati']) . '</td>'
            . '<td>' . $e($r['sebab_kematian']) . '</td><td>' . $tgl($r['tanggal_dimakamkan']) . '</td><td>' . $e($makam) . '</td>'
            . '<td>' . $e($r['nama_ahli_waris']) . '</td><td style="mso-number-format:\'\@\'">' . $e($r['no_hp_ahli_waris']) . '</td>'
            . '<td>' . $e($r['nama_pelapor']) . '</td>'
            . '<td><span class="status-buku status-buku--' . ($r['status'] === 'diajukan' ? 'belum' : 'sudah') . '">'
            . $e(siprima_pemakaman_status_label((string)$r['status'])) . '</span></td></tr>';
    }
    return $html . '</tbody></table>';
}

/** Mengirim buku sebagai file .xls (tabel HTML, pola sama dengan admin/export_laporan.php). */
function siprima_buku_pemakaman_xls(array $rows, string $judul, string $namaFile, bool $tampilWilayah = false): void
{
    $namaFile = preg_replace('/[^A-Za-z0-9_-]+/', '_', $namaFile) . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $namaFile . '"');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    echo "\xEF\xBB\xBF<html><head><meta charset=\"utf-8\"></head><body><h3>"
        . htmlspecialchars($judul, ENT_QUOTES, 'UTF-8') . '</h3>'
        . siprima_buku_pemakaman_tabel($rows, $tampilWilayah) . '</body></html>';
    exit;
}

function siprima_laporan_layanan_label(string $tabel): string
{
    return ['tb_akta_kelahiran' => 'Akta Kelahiran', 'tb_akta_kematian' => 'Akta Kematian', 'tb_kartukeluarga' => 'KK Baru',
        'tb_pindah_online' => 'Pindah Masuk'][$tabel] ?? 'Permohonan';
}

/** Laporan belum ditindaklanjuti: belum tertaut dan belum ditolak/selesai (diproses = laporan lama). */
function siprima_laporan_bisa_ditindaklanjuti(array $laporan): bool
{
    return empty($laporan['permohonan_id']) && in_array($laporan['status'] ?? '', ['diajukan', 'diproses'], true);
}

/** Form permohonan petugas desa untuk menindaklanjuti laporan (dibuka dari tombol "Terima"). */
function siprima_laporan_url_permohonan(array $laporan): string
{
    $id = (int)$laporan['id_lapor'];
    return match ($laporan['jenis_peristiwa'] ?? '') {
        'lahir' => 'petugas_desa_akta_kelahiran.php?jenis='
            . (trim((string)($laporan['nik_subjek'] ?? '')) !== '' ? 'baru_sudah_nik' : 'baru_belum_nik') . '&lapor_id=' . $id,
        'mati' => 'petugas_desa_akta_kematian.php?lapor_id=' . $id,
        'pindah_datang' => 'petugas_desa_pindah_online.php?lapor_id=' . $id,
        default => 'petugas_desa_kk.php?lapor_id=' . $id,
    };
}

/**
 * Laporan yang boleh ditindaklanjuti menjadi permohonan $tabelTujuan oleh petugas desa:
 * desa sama dan belum ditindaklanjuti. Null bila tidak memenuhi (termasuk IDOR).
 */
function siprima_laporan_tindak_lanjut(mysqli $db, int $laporId, string $tabelTujuan, int $idDesa, string $namaDesa): ?array
{
    $jenis = array_search($tabelTujuan, SIPRIMA_LAPORAN_TUJUAN, true);
    if ($laporId < 1 || $jenis === false) return null;
    $stmt = $db->prepare("SELECT * FROM tb_laporan_peristiwa WHERE id_lapor = ? AND jenis_peristiwa = ?
        AND status IN ('diajukan', 'diproses') AND permohonan_id IS NULL AND (id_desa = ? OR nama_desa = ?)");
    if (!$stmt) return null;
    $stmt->bind_param('isis', $laporId, $jenis, $idDesa, $namaDesa);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/**
 * Menautkan laporan ke permohonan yang baru di-INSERT dan menandainya Diproses.
 * Dipanggil di dalam transaksi INSERT; false (lalu rollback) bila laporan sudah ditindaklanjuti.
 */
function siprima_laporan_tautkan(mysqli $db, array $laporan, string $tabel, int $permohonanId): bool
{
    $id = (int)$laporan['id_lapor'];
    $stmt = $db->prepare("UPDATE tb_laporan_peristiwa SET status = 'diproses', alasan = NULL, permohonan_tabel = ?,
        permohonan_id = ?, updated_at = NOW() WHERE id_lapor = ? AND status IN ('diajukan', 'diproses') AND permohonan_id IS NULL");
    if (!$stmt || $permohonanId < 1) return false;
    $stmt->bind_param('sii', $tabel, $permohonanId, $id);
    $ok = $stmt->execute() && $stmt->affected_rows === 1;
    $stmt->close();
    return $ok;
}

/** Notifikasi ke pelapor setelah laporannya diajukan desa sebagai permohonan baru. */
function siprima_laporan_notif_diproses(mysqli $db, array $laporan, string $namaLayanan): void
{
    if (!function_exists('buatNotifikasi') || empty($laporan['id_user'])) return;
    $jenis = siprima_laporan_jenis_label((string)$laporan['jenis_peristiwa']);
    buatNotifikasi($db, (int)$laporan['id_user'], "Laporan $jenis Sedang Diproses",
        "Laporan $jenis untuk {$laporan['nama_subjek']} sudah diterima petugas desa dan diajukan sebagai permohonan $namaLayanan ke Dukcapil.",
        'info');
}

/**
 * Status laporan mengikuti permohonan: saat permohonan tertaut Selesai, laporan ikut Selesai.
 * Dipanggil di dalam transaksi perubahan status; mengembalikan laporan yang berubah (untuk notifikasi
 * setelah commit). Tanpa kolom migrasi SIP PKK, prepare gagal dan tidak ada yang diubah.
 */
function siprima_laporan_ikut_selesai(mysqli $db, string $tabel, int $permohonanId): array
{
    if (!in_array($tabel, SIPRIMA_LAPORAN_TUJUAN, true)) return [];
    try {
        $stmt = $db->prepare("SELECT id_lapor, id_user, jenis_peristiwa, nama_subjek FROM tb_laporan_peristiwa
            WHERE permohonan_tabel = ? AND permohonan_id = ? AND status = 'diproses' FOR UPDATE");
    } catch (mysqli_sql_exception $e) {
        $stmt = false; // kolom/tabel SIP PKK belum ada: perubahan status permohonan tetap berjalan
    }
    if (!$stmt) return [];
    $stmt->bind_param('si', $tabel, $permohonanId);
    $stmt->execute();
    $laporan = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    if (!$laporan) return [];
    $upd = $db->prepare("UPDATE tb_laporan_peristiwa SET status = 'selesai', updated_at = NOW()
        WHERE permohonan_tabel = ? AND permohonan_id = ? AND status = 'diproses'");
    $upd->bind_param('si', $tabel, $permohonanId);
    if (!$upd->execute()) throw new RuntimeException('Gagal memperbarui status laporan peristiwa.');
    $upd->close();
    return $laporan;
}
