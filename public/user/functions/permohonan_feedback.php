<?php
declare(strict_types=1);

require_once __DIR__ . '/../../functions/email_delivery.php';

function permohonan_feedback_identity(mysqli $koneksi, string $sourceTable, int $permohonanId): ?array
{
    $role = (string)($_SESSION['role'] ?? '');
    $userId = (int)($_SESSION['id_user'] ?? 0);
    $context = permohonan_feedback_kartu($koneksi, $sourceTable, $permohonanId, $userId) ?? email_delivery_context($koneksi, $sourceTable, $permohonanId);
    if (!$context || $userId <= 0 || !in_array($role, ['user', 'petugas_desa'], true)) {
        return null;
    }

    if ($role === 'user' && !email_delivery_requester_can_access($koneksi, $context, $sourceTable, $userId)) {
        return null;
    }

    if ($role === 'petugas_desa') {
        $stmt = $koneksi->prepare("SELECT id_desa FROM tb_users WHERE id=? AND role='petugas_desa' LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$user || (int)$user['id_desa'] <= 0 || (int)$user['id_desa'] !== (int)$context['id_desa']) {
            return null;
        }
    }

    return [
        'user_id' => $userId,
        'role' => $role === 'user' ? 'pemohon' : 'petugas_registrasi',
        'layanan' => (string)$context['layanan'],
        'nama_pemohon' => (string)$context['nama_pemohon'],
        'nama_subjek' => (string)$context['nama_subjek'],
        'status' => strtolower((string)$context['status']),
    ];
}

/**
 * Cetak KTP-el dan KIA tidak memakai konfirmasi email, jadi konteksnya dibaca di sini. Pemiliknya pembuat
 * permohonan (id_user), termasuk petugas desa yang mengajukan untuk warganya. Null bila bukan tabel ini/bukan milik pengguna.
 */
function permohonan_feedback_kartu(mysqli $koneksi, string $sourceTable, int $permohonanId, int $userId): ?array
{
    $meta = ['tb_cetak_ktp' => ['Cetak KTP-el', 'nama_pemilik'], 'tb_kia' => ['Kartu Identitas Anak (KIA)', 'data_anak']][$sourceTable] ?? null;
    if ($meta === null || $permohonanId <= 0 || $userId <= 0) return null;
    $stmt = $koneksi->prepare("SELECT id_user, id_desa, status, nama_pemohon, `{$meta[1]}` AS subjek FROM `{$sourceTable}` WHERE id=? AND id_user=? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param('ii', $permohonanId, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) return null;
    $subjek = (string)($row['subjek'] ?? '');
    if ($sourceTable === 'tb_kia') {
        $anak = json_decode($subjek, true);
        $subjek = is_array($anak) ? implode(', ', array_filter(array_map(static fn($a) => is_array($a) ? trim((string)($a['nama'] ?? '')) : '', $anak))) : '';
    }
    return [
        'id_user' => (int)$row['id_user'], 'id_desa' => (int)$row['id_desa'], 'layanan' => $meta[0],
        'nama_pemohon' => mb_substr(trim((string)($row['nama_pemohon'] ?? '')) ?: '-', 0, 255),
        'nama_subjek' => mb_substr(trim($subjek) ?: '-', 0, 255),
        'status' => (string)$row['status'],
    ];
}

/**
 * Permohonan Selesai berikutnya yang survei-nya wajib diisi pengguna ini (untuk popup saat halaman status dimuat):
 * tanggapan pending miliknya, lalu Cetak KTP-el/KIA Selesai yang belum punya catatan tanggapan. Hanya 30 hari terakhir,
 * agar catatan lama tidak ditagih. Hasil [source_table, permohonan_id, identity] atau null.
 */
function permohonan_feedback_berikutnya(mysqli $koneksi, int $userId): ?array
{
    $role = ['user' => 'pemohon', 'petugas_desa' => 'petugas_registrasi'][(string)($_SESSION['role'] ?? '')] ?? null;
    if ($role === null || $userId <= 0) return null;
    $kandidat = [];
    $stmt = $koneksi->prepare("SELECT source_table, permohonan_id FROM tb_permohonan_feedback WHERE respondent_user_id=? AND respondent_role=? AND status='pending'
        AND triggered_at >= NOW() - INTERVAL 30 DAY ORDER BY triggered_at DESC LIMIT 5");
    if ($stmt) {
        $stmt->bind_param('is', $userId, $role);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $kandidat[] = [(string)$r['source_table'], (int)$r['permohonan_id']];
        $stmt->close();
    }
    foreach (['tb_kia', 'tb_cetak_ktp'] as $tabel) {
        $stmt = $koneksi->prepare("SELECT t.id FROM `{$tabel}` t LEFT JOIN tb_permohonan_feedback f ON f.source_table=? AND f.permohonan_id=t.id AND f.respondent_role=?
            WHERE t.id_user=? AND t.status='selesai' AND t.updated_at >= NOW() - INTERVAL 30 DAY AND f.id IS NULL ORDER BY t.updated_at DESC LIMIT 1");
        if (!$stmt) continue;
        $stmt->bind_param('ssi', $tabel, $role, $userId);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($r) $kandidat[] = [$tabel, (int)$r['id']];
    }
    foreach ($kandidat as [$tabel, $id]) {
        $identity = permohonan_feedback_identity($koneksi, $tabel, $id);
        if ($identity && $identity['status'] === 'selesai') return [$tabel, $id, $identity];
    }
    return null;
}

function permohonan_feedback_get(mysqli $koneksi, string $sourceTable, int $permohonanId, string $role): ?array
{
    $stmt = $koneksi->prepare('SELECT * FROM tb_permohonan_feedback WHERE source_table=? AND permohonan_id=? AND respondent_role=? LIMIT 1');
    if (!$stmt) return null;
    $stmt->bind_param('sis', $sourceTable, $permohonanId, $role);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}
