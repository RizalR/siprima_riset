<?php
declare(strict_types=1);

// Penanda "Loket" (migrasi 20261025_permohonan_loket.sql). Pemohon yang hadir di kantor dilayani di tempat,
// sehingga tidak ikut hitungan antrean online. Status 'klaim' = pemohon mengaku hadir (antrean tidak berubah);
// 'loket' = operator sudah mengonfirmasi/menandai (keluar dari antrean online). Tanpa migrasi, semua fungsi diam.

const PERMOHONAN_LOKET_TABEL = [
    'tb_kartukeluarga', 'tb_akta_kelahiran', 'tb_akta_kematian', 'tb_pindah_alamat', 'tb_pindah_online', 'tb_cetak_ktp',
];

function permohonanLoketAktif(mysqli $db): bool
{
    static $aktif = null;
    if ($aktif === null) {
        $res = $db->query("SHOW TABLES LIKE 'tb_permohonan_loket'");
        $aktif = $res && $res->num_rows > 0;
    }
    return $aktif;
}

/** @param string[] $keys daftar "tabel:id"; mengembalikan "tabel:id" => 'klaim'|'loket' (yang tidak bertanda tidak ada). */
function permohonanLoketSet(mysqli $db, array $keys): array
{
    if (!permohonanLoketAktif($db)) return [];
    $perTabel = [];
    foreach ($keys as $key) {
        [$tabel, $id] = array_pad(explode(':', (string)$key, 2), 2, '');
        if (in_array($tabel, PERMOHONAN_LOKET_TABEL, true) && ctype_digit($id) && (int)$id > 0) $perTabel[$tabel][] = (int)$id;
    }
    $hasil = [];
    foreach ($perTabel as $tabel => $ids) {
        $ids = array_values(array_unique($ids));
        $stmt = $db->prepare('SELECT l.id_permohonan, l.status FROM tb_permohonan_loket l JOIN `' . $tabel . '` ON `' . $tabel . '`.id = l.id_permohonan WHERE l.tabel = ? AND l.id_permohonan IN (' . implode(',', array_fill(0, count($ids), '?')) . ') AND ' . permohonanLoketTandaBaru($db, $tabel));
        if (!$stmt) continue;
        $stmt->bind_param('s' . str_repeat('i', count($ids)), $tabel, ...$ids);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $hasil[$tabel . ':' . (int)$r['id_permohonan']] = (string)$r['status'];
        $stmt->close();
    }
    return $hasil;
}

/** Tanda hanya berlaku untuk pengajuan yang sekarang: tanda lama (sebelum diajukan ulang) diabaikan. */
function permohonanLoketTandaBaru(mysqli $db, string $tabel, ?string $alias = null): string
{
    $ref = $alias ?? "`$tabel`";
    $col = $db->query("SHOW COLUMNS FROM `$tabel` LIKE 'resubmitted_at'");
    $sejak = ($col && $col->num_rows > 0) ? "COALESCE($ref.resubmitted_at, $ref.created_at)" : "$ref.created_at";
    return "COALESCE(l.ditandai_at, l.diklaim_at) >= $sejak";
}

function loketBadge(?string $status): string
{
    if ($status === 'loket') return '<span class="loket-badge loket-ya">LOKET</span>';
    if ($status === 'klaim') return '<span class="loket-badge loket-klaim">Klaim loket</span>';
    return '';
}

/**
 * Tombol aksi operator pada detail permohonan (POST ke halaman yang sama, action=ubah_loket).
 * Tanpa tanda: "Tandai Loket"; klaim: "Konfirmasi Loket" + "Tolak Klaim"; loket: "Batalkan Tanda Loket".
 */
function loketAksiOperator(string $tabel, int $id, ?string $status, bool $bisaTandai): string
{
    $aksi = match ($status) {
        'klaim' => $bisaTandai ? ['tandai' => 'Konfirmasi Loket', 'tolak' => 'Tolak Klaim'] : ['tolak' => 'Tolak Klaim'],
        'loket' => ['batal' => 'Batalkan Tanda Loket'],
        default => $bisaTandai ? ['tandai' => 'Tandai Loket'] : [],
    };
    $html = '';
    foreach ($aksi as $kode => $label) {
        $html .= '<form method="POST" class="loket-form" onsubmit="return confirm(\'' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '?\');">' . csrf_input()
            . '<input type="hidden" name="action" value="ubah_loket">'
            . '<input type="hidden" name="permohonan_id" value="' . $id . '">'
            . '<input type="hidden" name="table" value="' . htmlspecialchars($tabel, ENT_QUOTES, 'UTF-8') . '">'
            . '<input type="hidden" name="aksi" value="' . $kode . '">'
            . '<button type="submit" class="loket-btn loket-btn--' . $kode . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</button></form>';
    }
    return $html;
}

/** Tabel permohonan untuk jenis pada halaman status pemohon (kelahiran, kematian, kk, pindah, pindah_online, ktp). */
function permohonanLoketTabelDariJenis(string $jenis): ?string
{
    foreach (antrianPermohonanSources() as $items) {
        if (isset($items[$jenis])) return $items[$jenis][0];
    }
    return null;
}

/**
 * Pemohon mengklaim/membatalkan klaim "saya sedang di kantor". Hanya permohonan miliknya dan berstatus diajukan.
 * Klaim belum mengubah antrean; operator yang mengonfirmasi. @return array{0: bool, 1: string}
 */
function permohonanLoketKlaim(mysqli $db, string $tabel, int $id, int $userId, bool $klaim): array
{
    if (!permohonanLoketAktif($db)) return [false, 'Fitur loket belum aktif.'];
    if (!in_array($tabel, PERMOHONAN_LOKET_TABEL, true) || $id <= 0 || $userId <= 0) return [false, 'Permohonan tidak valid.'];

    $stmt = $db->prepare("SELECT status FROM `$tabel` WHERE id = ? AND id_user = ? LIMIT 1");
    $stmt->bind_param('ii', $id, $userId);
    $stmt->execute();
    $baris = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$baris) return [false, 'Permohonan tidak ditemukan.'];

    $stmt = $db->prepare('SELECT status, diklaim_oleh FROM tb_permohonan_loket WHERE tabel = ? AND id_permohonan = ? LIMIT 1');
    $stmt->bind_param('si', $tabel, $id);
    $stmt->execute();
    $ada = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($klaim) {
        if (strtolower((string)$baris['status']) !== 'diajukan') return [false, 'Klaim loket hanya untuk permohonan berstatus Diajukan.'];
        if ($ada) return [true, $ada['status'] === 'loket' ? 'Permohonan Anda sudah ditandai dilayani di loket.' : 'Klaim Anda sudah tercatat. Silakan menuju loket.'];
        $stmt = $db->prepare("INSERT IGNORE INTO tb_permohonan_loket (tabel, id_permohonan, status, diklaim_oleh, diklaim_at) VALUES (?, ?, 'klaim', ?, NOW())");
        $stmt->bind_param('sii', $tabel, $id, $userId);
        $stmt->execute();
        $stmt->close();
        return [true, 'Klaim tercatat. Segera lapor ke petugas front office agar klaim dikonfirmasi, lalu Anda dilayani di loket.'];
    }

    // Batal klaim: hanya klaim milik sendiri yang belum dikonfirmasi petugas.
    if (!$ada || $ada['status'] !== 'klaim' || (int)$ada['diklaim_oleh'] !== $userId) return [false, 'Tidak ada klaim yang dapat dibatalkan.'];
    $stmt = $db->prepare("DELETE FROM tb_permohonan_loket WHERE tabel = ? AND id_permohonan = ? AND status = 'klaim' AND diklaim_oleh = ?");
    $stmt->bind_param('sii', $tabel, $id, $userId);
    $stmt->execute();
    $stmt->close();
    return [true, 'Klaim loket dibatalkan. Permohonan Anda kembali mengikuti antrean online.'];
}

/**
 * Operator: 'tandai' (konfirmasi klaim atau tandai langsung), 'tolak' (hapus klaim), 'batal' (hapus tanda loket).
 * Hanya kecamatan tugas operator; 'tandai' hanya untuk status diajukan/diproses. @return array{0: bool, 1: string}
 */
function permohonanLoketKonfirmasi(mysqli $db, string $tabel, int $id, string $aksi, int $operatorId, array $kecamatanNama): array
{
    if (!permohonanLoketAktif($db)) return [false, 'Fitur loket belum aktif. Jalankan migrasi database terlebih dahulu.'];
    if (!in_array($tabel, PERMOHONAN_LOKET_TABEL, true) || $id <= 0 || $operatorId <= 0 || !in_array($aksi, ['tandai', 'tolak', 'batal'], true)) {
        return [false, 'Permintaan tidak valid.'];
    }
    $stmt = $db->prepare("SELECT status, nama_kecamatan FROM `$tabel` WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $baris = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $wilayah = array_map(static fn($k): string => mb_strtolower(trim((string)$k)), $kecamatanNama);
    if (!$baris || !in_array(mb_strtolower(trim((string)$baris['nama_kecamatan'])), $wilayah, true)) {
        return [false, 'Anda tidak memiliki akses ke permohonan ini.'];
    }

    if ($aksi === 'tandai') {
        if (!in_array(strtolower((string)$baris['status']), ['diajukan', 'diproses'], true)) return [false, 'Penanda loket hanya untuk permohonan berstatus Diajukan atau Diproses.'];
        $stmt = $db->prepare("INSERT INTO tb_permohonan_loket (tabel, id_permohonan, status, ditandai_oleh, ditandai_at) VALUES (?, ?, 'loket', ?, NOW())
            ON DUPLICATE KEY UPDATE status = 'loket', ditandai_oleh = VALUES(ditandai_oleh), ditandai_at = VALUES(ditandai_at)");
        $stmt->bind_param('sii', $tabel, $id, $operatorId);
        $stmt->execute();
        $stmt->close();
        return [true, 'Permohonan ditandai dilayani di loket dan dikeluarkan dari antrean online.'];
    }

    $status = $aksi === 'tolak' ? 'klaim' : 'loket';
    $stmt = $db->prepare('DELETE FROM tb_permohonan_loket WHERE tabel = ? AND id_permohonan = ? AND status = ?');
    $stmt->bind_param('sis', $tabel, $id, $status);
    $stmt->execute();
    $dihapus = $stmt->affected_rows;
    $stmt->close();
    if ($dihapus < 1) return [false, 'Tidak ada ' . ($aksi === 'tolak' ? 'klaim' : 'tanda loket') . ' yang dapat dibatalkan.'];
    return [true, $aksi === 'tolak' ? 'Klaim loket ditolak. Permohonan tetap mengikuti antrean online.' : 'Tanda loket dibatalkan. Permohonan kembali ke antrean online.'];
}
