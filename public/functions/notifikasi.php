<?php
function buatNotifikasi($koneksi, $user_id, $judul, $pesan, $tipe = 'info', $targetUrl = null, $sourceTable = null, $permohonanId = null) {
    $user_id = (int)$user_id;
    if ($user_id <= 0) {
        return false;
    }

    $allowedTypes = ['info', 'success', 'warning', 'danger'];
    if (!in_array($tipe, $allowedTypes, true)) {
        $tipe = 'info';
    }

    $stmt = $koneksi->prepare("INSERT INTO tb_notifikasi (user_id, judul, pesan, tipe, target_url, source_table, permohonan_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('isssssi', $user_id, $judul, $pesan, $tipe, $targetUrl, $sourceTable, $permohonanId);
    $success = $stmt->execute();
    $stmt->close();
    return $success;
}

function daftarNotifikasi($koneksi, int $userId, int $limit = 10): array {
    $limit = max(1, min($limit, 50));
    $stmt = $koneksi->prepare(
        "SELECT id, judul, pesan, tipe, dibaca, target_url, source_table, permohonan_id, created_at
         FROM tb_notifikasi
         WHERE user_id = ?
         ORDER BY created_at DESC, id DESC
         LIMIT ?"
    );
    if (!$stmt) return [];

    $stmt->bind_param('ii', $userId, $limit);
    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }

    $items = [];
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row['id'] = (int)$row['id'];
        $row['dibaca'] = (bool)$row['dibaca'];
        $targetUrl = (string)($row['target_url'] ?? '');
        if ($targetUrl !== '' && !preg_match('/^(?:proses_pengajuan|status_permohonan|petugas_desa_status_permohonan|dokumen_email_belum_masuk|whistleblowing)\.php\?[a-z0-9_=&%.-]+$/i', $targetUrl)) {
            $row['target_url'] = null;
        }
        $items[] = $row;
    }
    $stmt->close();
    return $items;
}

function notifikasiPermohonanContext($koneksi, string $sourceTable, int $permohonanId): ?array {
    $map = [
        'tb_kartukeluarga' => ['layanan' => 'Kartu Keluarga', 'jenis' => 'kk', 'subjek' => 'nama_kepalaKeluarga'],
        'tb_akta_kelahiran' => ['layanan' => 'Akta Kelahiran', 'jenis' => 'kelahiran', 'subjek' => 'nama_bayi'],
        'tb_akta_kematian' => ['layanan' => 'Akta Kematian', 'jenis' => 'kematian', 'subjek' => 'nama_meninggal'],
        'tb_pindah_alamat' => ['layanan' => 'Pindah Alamat', 'jenis' => 'pindah', 'subjek' => 'nama_kepalaKeluarga'],
        'tb_pindah_online' => ['layanan' => 'Pindah Masuk', 'jenis' => 'pindah_online', 'subjek' => 'nama_kepalaKeluarga'],
        'tb_kartukeluarga_kua' => ['layanan' => 'Kartu Keluarga KUA', 'jenis' => 'kua_kk', 'subjek' => 'nama_kepalakeluarga'],
        'tb_akta_kelahiran_rs' => ['layanan' => 'Akta Kelahiran RS', 'jenis' => 'rs_kelahiran', 'subjek' => 'nama_bayi'],
        'tb_akta_kematian_rs' => ['layanan' => 'Akta Kematian RS', 'jenis' => 'rs_kematian', 'subjek' => 'nama_meninggal'],
        'tb_akta_kelahiran_ahlak' => ['layanan' => 'Akta Kelahiran AHLAK', 'jenis' => 'ahlak_kelahiran', 'subjek' => 'nama_bayi'],
    ];
    if ($permohonanId <= 0 || !isset($map[$sourceTable])) return null;

    $stmt = $koneksi->prepare("SELECT * FROM `$sourceTable` WHERE id = ? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param('i', $permohonanId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) return null;

    $config = $map[$sourceTable];
    return [
        'id_user' => (int)($row['id_user'] ?? 0),
        'id_kecamatan' => (int)($row['id_kecamatan'] ?? 0),
        'nama_kecamatan' => trim((string)($row['nama_kecamatan'] ?? '')),
        'layanan' => $config['layanan'],
        'jenis' => $config['jenis'],
        'nama_pemohon' => trim((string)($row['nama_pemohon'] ?? '-')),
        'nama_subjek' => trim((string)($row[$config['subjek']] ?? '-')),
        'id_desa' => (int)($row['id_desa'] ?? 0),
        'id_kua' => (int)($row['id_kua'] ?? 0),
        'id_rs' => (int)($row['id_rs'] ?? 0),
        'id_puskes' => (int)($row['id_puskes'] ?? 0),
    ];
}

function notifikasiTargetDetailPemohon($koneksi, int $userId, int $permohonanId, string $jenis): string {
    $stmtRole = $koneksi->prepare("SELECT role FROM tb_users WHERE id = ? LIMIT 1");
    $role = 'user';
    if ($stmtRole) {
        $stmtRole->bind_param('i', $userId);
        $stmtRole->execute();
        $roleRow = $stmtRole->get_result()->fetch_assoc();
        $stmtRole->close();
        $role = (string)($roleRow['role'] ?? 'user');
    }

    $page = $role === 'petugas_desa' ? 'petugas_desa_status_permohonan.php' : 'status_permohonan.php';
    return $page . '?detail_id=' . $permohonanId . '&jenis=' . rawurlencode($jenis);
}

function buatNotifikasiBalasanKomentarOperator($koneksi, int $userId, string $sourceTable, int $permohonanId): bool {
    $context = notifikasiPermohonanContext($koneksi, $sourceTable, $permohonanId);
    if (!$context) return false;

    $targetUrl = notifikasiTargetDetailPemohon($koneksi, $userId, $permohonanId, $context['jenis']);
    $pesan = 'Jenis: ' . $context['layanan']
        . ' | Pemohon: ' . $context['nama_pemohon']
        . ' | Subjek: ' . $context['nama_subjek']
        . '. Operator telah membalas komentar Anda.';

    return buatNotifikasi(
        $koneksi,
        $userId,
        'Balasan Komentar ' . $context['layanan'],
        $pesan,
        'info',
        $targetUrl,
        $sourceTable,
        $permohonanId
    );
}

function buatNotifikasiStatusPermohonan($koneksi, int $userId, string $sourceTable, int $permohonanId, string $status, string $alasan = ''): bool {
    $context = notifikasiPermohonanContext($koneksi, $sourceTable, $permohonanId);
    if (!$context) return false;

    $targetUrl = notifikasiTargetDetailPemohon($koneksi, $userId, $permohonanId, $context['jenis']);
    $statusLabel = ucfirst($status);
    $pesan = 'Jenis: ' . $context['layanan'] . ' | Pemohon: ' . $context['nama_pemohon'] . ' | Subjek: ' . $context['nama_subjek'] . '. Status menjadi ' . $statusLabel . '.';
    if ($alasan !== '') $pesan .= ' Catatan: ' . $alasan;
    $tipe = $status === 'ditolak' ? 'danger' : ($status === 'selesai' ? 'success' : 'info');

    return buatNotifikasi($koneksi, $userId, 'Update ' . $context['layanan'] . ': ' . $statusLabel, $pesan, $tipe, $targetUrl, $sourceTable, $permohonanId);
}

function jumlahNotifikasiBelumDibaca($koneksi, int $userId): int {
    $stmt = $koneksi->prepare("SELECT COUNT(*) AS total FROM tb_notifikasi WHERE user_id = ? AND dibaca = 0");
    if (!$stmt) return 0;
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['total'] ?? 0);
}

function tandaiSemuaNotifikasiDibaca($koneksi, int $userId): bool {
    $stmt = $koneksi->prepare("UPDATE tb_notifikasi SET dibaca = 1 WHERE user_id = ? AND dibaca = 0");
    if (!$stmt) return false;
    $stmt->bind_param('i', $userId);
    $success = $stmt->execute();
    $stmt->close();
    return $success;
}

function buatNotifikasiOperatorPermohonan(
    $koneksi,
    string $sourceTable,
    int $permohonanId,
    string $judul,
    string $pesan,
    string $tipe = 'info'
): int {
    $allowedTables = ['tb_kartukeluarga', 'tb_akta_kelahiran', 'tb_akta_kematian', 'tb_pindah_alamat', 'tb_pindah_online'];
    if ($permohonanId <= 0 || !in_array($sourceTable, $allowedTables, true)) return 0;

    $context = notifikasiPermohonanContext($koneksi, $sourceTable, $permohonanId);
    if (!$context) return 0;
    $kecamatanId = (int)$context['id_kecamatan'];
    $namaKecamatan = trim((string)($context['nama_kecamatan'] ?? ''));
    if ($kecamatanId <= 0 && $namaKecamatan === '') return 0;

    $stmtOperator = $koneksi->prepare(
        "SELECT DISTINCT u.id
         FROM tb_users u
         INNER JOIN tb_operator_kecamatan ok ON ok.operator_id = u.id
         LEFT JOIN tb_kecamatan kec ON kec.id = ok.kecamatan_id
         WHERE u.role = 'operator'
           AND (
             (? > 0 AND ok.kecamatan_id = ?)
             OR (? <> '' AND LOWER(TRIM(kec.nama_kecamatan)) = LOWER(TRIM(?)))
           )"
    );
    if (!$stmtOperator) return 0;
    $stmtOperator->bind_param('iiss', $kecamatanId, $kecamatanId, $namaKecamatan, $namaKecamatan);
    $stmtOperator->execute();
    $result = $stmtOperator->get_result();
    $sent = 0;
    $richMessage = 'Jenis: ' . $context['layanan'] . ' | Pemohon: ' . $context['nama_pemohon'] . ' | Subjek: ' . $context['nama_subjek'] . '. ' . $pesan;
    $targetUrl = 'proses_pengajuan.php?detail_id=' . $permohonanId . '&table=' . rawurlencode($sourceTable);
    while ($operator = $result->fetch_assoc()) {
        if (buatNotifikasi($koneksi, (int)$operator['id'], $judul, $richMessage, $tipe, $targetUrl, $sourceTable, $permohonanId)) $sent++;
    }
    $stmtOperator->close();
    return $sent;
}
?>
