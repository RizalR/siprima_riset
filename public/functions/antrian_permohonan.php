<?php
// Nomor antrian permohonan untuk pemohon. Antrian dihitung per operator (gabungan semua kecamatan
// yang ditugaskan padanya di tb_operator_kecamatan), hanya status 'diajukan', diurutkan menurut
// COALESCE(resubmitted_at, created_at). Ada dua antrian terpisah: dokumen (per operator) dan KTP-el
// (satu antrian bersama untuk seluruh kecamatan).
// Kecamatan yang dipegang >1 operator mengikuti operator dengan wilayah paling sedikit, lalu id terkecil.

function antrianPermohonanSources(): array
{
    return [
        'dokumen' => [
            'kelahiran' => ['tb_akta_kelahiran', true],
            'kematian' => ['tb_akta_kematian', true],
            'kk' => ['tb_kartukeluarga', false],
            'pindah' => ['tb_pindah_alamat', false],
            'pindah_online' => ['tb_pindah_online', false],
        ],
        'ktp' => [
            'ktp' => ['tb_cetak_ktp', false],
        ],
    ];
}

function antrianPermohonanOperatorId(mysqli $db, string $namaKecamatan): int
{
    static $cache = [];
    $key = mb_strtolower(trim($namaKecamatan));
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $cache[$key] = 0;
    $stmt = $db->prepare(
        "SELECT ok.operator_id
         FROM tb_operator_kecamatan ok
         JOIN tb_users u ON u.id = ok.operator_id AND u.role = 'operator' AND u.is_active = 1
         JOIN tb_kecamatan k ON k.id = ok.kecamatan_id
         WHERE LOWER(TRIM(k.nama_kecamatan)) = ?
         ORDER BY (SELECT COUNT(*) FROM tb_operator_kecamatan x
                   WHERE x.operator_id = ok.operator_id AND x.kecamatan_id > 0) ASC,
                  ok.operator_id ASC
         LIMIT 1"
    );
    if ($stmt) {
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $cache[$key] = (int)($row['operator_id'] ?? 0);
    }
    return $cache[$key];
}

function antrianPermohonanKecamatanOperator(mysqli $db, int $operatorId): array
{
    $names = [];
    $stmt = $db->prepare(
        "SELECT LOWER(TRIM(k.nama_kecamatan)) AS nama
         FROM tb_operator_kecamatan ok JOIN tb_kecamatan k ON k.id = ok.kecamatan_id
         WHERE ok.operator_id = ?"
    );
    if ($stmt) {
        $stmt->bind_param('i', $operatorId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $names[] = (string)$r['nama'];
        }
        $stmt->close();
    }
    // Kecamatan bersama hanya masuk antrian operator pemiliknya, agar tidak dihitung di dua antrian.
    return array_values(array_filter($names, static fn(string $nama): bool => antrianPermohonanOperatorId($db, $nama) === $operatorId));
}

// Daftar "jenis:id" yang sedang antri (urut dari depan) untuk satu operator dan satu antrian; $names = null: semua kecamatan.
function antrianPermohonanDaftar(mysqli $db, ?array $names, array $sources): array
{
    if (($names !== null && !$names) || !$sources) {
        return [];
    }
    $names = $names ?? [];
    $in = implode(',', array_fill(0, count($names), '?'));
    $parts = [];
    $params = [];
    foreach ($sources as $jenis => [$table, $excludeInstansi]) {
        $col = $db->query("SHOW COLUMNS FROM `$table` LIKE 'resubmitted_at'");
        $expr = ($col && $col->num_rows > 0) ? 'COALESCE(resubmitted_at, created_at)' : 'created_at';
        $where = "status = 'diajukan'" . ($names ? " AND LOWER(TRIM(nama_kecamatan)) IN ($in)" : '');
        if ($excludeInstansi) {
            $where .= " AND (id_rs IS NULL OR id_rs = 0) AND (id_puskes IS NULL OR id_puskes = 0)";
        }
        $parts[] = "SELECT '$jenis' AS jenis, id, $expr AS t FROM `$table` WHERE $where";
        array_push($params, ...$names);
    }
    $stmt = $db->prepare('SELECT jenis, id FROM (' . implode(' UNION ALL ', $parts) . ') q ORDER BY t ASC, jenis ASC, id ASC');
    if (!$stmt) {
        return [];
    }
    if ($params) {
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($r = $res->fetch_assoc()) {
        $list[] = $r['jenis'] . ':' . (int)$r['id'];
    }
    $stmt->close();
    return $list;
}

/**
 * @param array $rows baris status_permohonan (butuh jenis, id, status, nama_kecamatan)
 * @return array "jenis:id" => ['antrian'=>'dokumen'|'ktp','posisi'=>int,'total'=>int]
 */
function antrianPermohonanMap(mysqli $db, array $rows): array
{
    $sources = antrianPermohonanSources();
    $jenisToAntrian = [];
    foreach ($sources as $antrian => $items) {
        foreach (array_keys($items) as $jenis) {
            $jenisToAntrian[$jenis] = $antrian;
        }
    }

    $daftarCache = [];
    $map = [];
    foreach ($rows as $row) {
        $jenis = (string)($row['jenis'] ?? '');
        if (!isset($jenisToAntrian[$jenis]) || strtolower((string)($row['status'] ?? '')) !== 'diajukan') {
            continue;
        }
        $antrian = $jenisToAntrian[$jenis];
        // KTP-el: satu antrian untuk semua kecamatan (tanpa operator); dokumen: per operator.
        $operatorId = $antrian === 'ktp' ? -1 : antrianPermohonanOperatorId($db, (string)($row['nama_kecamatan'] ?? ''));
        if ($operatorId === 0) {
            continue;
        }
        $cacheKey = $operatorId . '|' . $antrian;
        if (!isset($daftarCache[$cacheKey])) {
            $daftarCache[$cacheKey] = antrianPermohonanDaftar(
                $db,
                $antrian === 'ktp' ? null : antrianPermohonanKecamatanOperator($db, $operatorId),
                $sources[$antrian]
            );
        }
        $key = $jenis . ':' . (int)$row['id'];
        $pos = array_search($key, $daftarCache[$cacheKey], true);
        if ($pos !== false) {
            $map[$key] = ['antrian' => $antrian, 'posisi' => $pos + 1, 'total' => count($daftarCache[$cacheKey])];
        }
    }
    return $map;
}

function antrianPermohonanLabel(array $info): string
{
    $nama = $info['antrian'] === 'ktp' ? 'Antrian KTP' : 'Antrian Dokumen';
    return $nama . ' ke-' . (int)$info['posisi'] . ' dari ' . (int)$info['total'];
}

// Kunci jenis antrian dokumen untuk satu tabel (mis. tb_akta_kelahiran => kelahiran); null bila bukan antrian dokumen.
function antrianPermohonanJenisTabel(string $table): ?string
{
    foreach (antrianPermohonanSources()['dokumen'] as $jenis => [$tabel]) {
        if ($tabel === $table) return $jenis;
    }
    return null;
}

// Operator wajib memulai proses dari antrian ke-1. Mengembalikan pesan penolakan, atau '' bila boleh dimulai
// (termasuk permohonan di luar antrian dokumen: tanpa operator, dari RS/Puskesmas, atau bukan status diajukan).
function antrianPermohonanPenghalang(mysqli $db, string $table, array $row): string
{
    $jenis = antrianPermohonanJenisTabel($table);
    if ($jenis === null || strtolower((string)($row['status'] ?? '')) !== 'diajukan') return '';
    $info = antrianPermohonanMap($db, [['jenis' => $jenis] + $row])[$jenis . ':' . (int)($row['id'] ?? 0)] ?? null;
    if ($info === null || (int)$info['posisi'] <= 1) return '';
    return 'Permohonan ini ' . antrianPermohonanLabel($info) . '. Mulai proses dari antrian ke-1 terlebih dahulu.';
}

// Badge antrian untuk kartu status; string kosong bila permohonan tidak sedang antri.
function antrianPermohonanBadge(array $map, array $row): string
{
    $info = $map[(string)($row['jenis'] ?? '') . ':' . (int)($row['id'] ?? 0)] ?? null;
    if ($info === null) {
        return '';
    }
    return '<span class="antrian-badge antrian-badge--' . ($info['antrian'] === 'ktp' ? 'ktp' : 'dokumen') . '">&#128337; '
        . htmlspecialchars(antrianPermohonanLabel($info), ENT_QUOTES, 'UTF-8') . '</span>';
}

// Kalimat nomor antrian untuk pesan sukses setelah mengajukan; string kosong bila belum ada nomor (mis. tanpa operator).
function antrianPermohonanPesanNomor(mysqli $db, string $jenis, int $id): string
{
    $tabel = null;
    foreach (antrianPermohonanSources() as $items) {
        if (isset($items[$jenis])) $tabel = $items[$jenis][0];
    }
    if ($tabel === null || $id <= 0) return '';
    $stmt = $db->prepare("SELECT id, status, nama_kecamatan FROM `$tabel` WHERE id = ? LIMIT 1");
    if (!$stmt) return '';
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $baris = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$baris) return '';
    $info = antrianPermohonanMap($db, [['jenis' => $jenis] + $baris])[$jenis . ':' . $id] ?? null;
    return ($info !== null && isset($info['posisi'])) ? ' Nomor antrian Anda: ' . antrianPermohonanLabel($info) . '.' : '';
}
