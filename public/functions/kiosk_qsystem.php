<?php
declare(strict_types=1);

// Kiosk kantor + nomor antrian loket (migrasi 20261027_kiosk_qsystem.sql). Kiosk hanya membuat baris
// tb_qsystem_tugas; agen di PC server kantor mengambil nomor di server antrian kantor (antrian_lan) lalu melaporkannya
// (public/api/qsystem_agent.php). Nama tabel dan endpoint tetap memakai "qsystem" karena sudah terpasang.
// Akun kiosk dipakai bergantian oleh banyak warga, jadi kiosk tidak punya daftar riwayat: layar nomor hanya
// membuka tugas terakhir yang tercatat di sesi kiosk itu sendiri.

const KIOSK_TUGAS_MAKS_MENIT = 15;
const KIOSK_JEDA_DETIK = 5;
// Batas umur tugas (TIMESTAMPDIFF detik sejak dibuat) untuk nomor: layar kiosk menyatakan gagal, laporan "berhasil"
// ditolak, dan tugas "diproses" kedaluwarsa pada batas yang sama. Agen yang laporannya ditolak membatalkan tiketnya
// di server antrian, sehingga tidak ada nomor terbit setelah layar menyatakan gagal.
const KIOSK_NOMOR_TUNGGU_DETIK = 20;
// Tugas "menunggu" yang belum diambil agen selama ini dinyatakan gagal.
const KIOSK_TUGAS_AGEN_DETIK = 15;
// Samakan dengan jam reset di Admin server antrian kantor: pada jam ini nomor kembali ke 1, sehingga nomor sebelum
// jam ini tidak berlaku lagi.
const KIOSK_QSYSTEM_JAM_MULAI = '08:00';

// Awal "hari antrian" yang sedang berjalan (epoch): hari ini pukul jam mulai WITA, atau kemarin bila belum sampai jam itu.
function kiosk_awal_hari_antrian(?int $sekarang = null): int
{
    $zona = new DateTimeZone('Asia/Makassar');
    $kini = (new DateTimeImmutable('@' . ($sekarang ?? time())))->setTimezone($zona);
    [$jam, $menit] = array_map('intval', explode(':', KIOSK_QSYSTEM_JAM_MULAI));
    $awal = $kini->setTime($jam, $menit);
    return ($kini < $awal ? $awal->modify('-1 day') : $awal)->getTimestamp();
}

function kiosk_layanan(): array
{
    return require __DIR__ . '/../../app/config/kiosk_layanan.php';
}

// NIK tersamar untuk layar kiosk: 4 digit awal dan 4 digit akhir.
function kiosk_nik_samar(string $nik): string
{
    return strlen($nik) === 16 ? substr($nik, 0, 4) . str_repeat('*', 8) . substr($nik, -4) : '****';
}

/**
 * Data pemohon yang datang ke kiosk (pengganti data akun pada form web). No HP opsional.
 * Hasil bersih ditulis ke $pemohon = ['nama','nik','no_hp'].
 */
function kiosk_validasi_pemohon(array $post, ?array &$pemohon): array
{
    $nama = siprima_cetak_ktp_bersihkan(is_string($post['pemohon_nama'] ?? null) ? $post['pemohon_nama'] : '', 100);
    $nik = is_string($post['pemohon_nik'] ?? null) ? trim($post['pemohon_nik']) : '';
    $noHp = preg_replace('/[\s.\-]/u', '', is_string($post['pemohon_hp'] ?? null) ? $post['pemohon_hp'] : '') ?? '';
    $errors = [];
    if ($nama === '') $errors[] = 'Nama pemohon wajib diisi.';
    if (preg_match('/^[0-9]{16}$/D', $nik) !== 1) $errors[] = 'NIK pemohon harus 16 digit angka.';
    if ($noHp !== '' && preg_match('/^(?:\+62|62|0)8[0-9]{7,12}$/D', $noHp) !== 1) $errors[] = 'Nomor HP tidak valid. Contoh: 081234567890.';
    $pemohon = $errors ? null : ['nama' => $nama, 'nik' => $nik, 'no_hp' => $noHp];
    return $errors;
}

function kiosk_buat_tugas(mysqli $db, string $layanan, int $idUser, ?int $idPermohonan = null): int
{
    $stmt = $db->prepare("INSERT INTO tb_qsystem_tugas (aksi, layanan, id_permohonan, id_user, status) VALUES ('tiket', ?, ?, ?, 'menunggu')");
    if (!$stmt) throw new RuntimeException('Tugas antrian tidak dapat disiapkan.');
    $stmt->bind_param('sii', $layanan, $idPermohonan, $idUser);
    if (!$stmt->execute()) throw new RuntimeException('Tugas antrian tidak dapat disimpan.');
    $id = (int)$stmt->insert_id;
    $stmt->close();
    return $id;
}

// Tugas yang tercatat di sesi kiosk ini, milik akun ini, dan belum kedaluwarsa; null bila bukan.
function kiosk_tugas_sesi(mysqli $db, array $session, int $idUser): ?array
{
    $id = (int)($session['kiosk_tugas'] ?? 0);
    if ($id <= 0 || $idUser <= 0) return null;
    $stmt = $db->prepare('SELECT id, layanan, id_permohonan, status, nomor_tiket, created_at,
            TIMESTAMPDIFF(SECOND, created_at, NOW()) AS umur_detik
        FROM tb_qsystem_tugas WHERE id = ? AND id_user = ? AND created_at >= NOW() - INTERVAL ' . KIOSK_TUGAS_MAKS_MENIT . ' MINUTE LIMIT 1');
    if (!$stmt) return null;
    $stmt->bind_param('ii', $id, $idUser);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

// Tugas yang tidak diambil agen tepat waktu, atau belum dilaporkan berhasil sampai batas layar kiosk, dinyatakan gagal.
// Dipanggil juga saat membaca status agar layar operator tidak menunggu tugas yang agennya sedang mati.
function kiosk_tugas_kedaluwarsa(mysqli $db): void
{
    $db->query("UPDATE tb_qsystem_tugas SET status = 'gagal', pesan = 'Kedaluwarsa sebelum diproses agen'
        WHERE (status = 'menunggu' AND created_at < NOW() - INTERVAL " . KIOSK_TUGAS_AGEN_DETIK . " SECOND)
           OR (status = 'diproses' AND TIMESTAMPDIFF(SECOND, created_at, NOW()) > " . KIOSK_NOMOR_TUNGGU_DETIK . ')');
    try {
        kiosk_batalkan_ktp_gagal($db);
    } catch (Throwable $e) {
        error_log('KIOSK batal KTP gagal: ' . $e->getMessage());
    }
}

// Permohonan Cetak KTP-el dari kiosk hanya sah bila nomor antriannya terbit. Tugas nomor pengajuan kiosk (dibuat akun
// kiosk itu sendiri) yang gagal bersifat final, jadi permohonannya dihapus dan warga mengisi ulang formulir. Dibatasi
// 15 menit terakhir agar data lama tidak tersentuh; tugas antrian dibiarkan sebagai jejak.
function kiosk_batalkan_ktp_gagal(mysqli $db): void
{
    $db->query("DELETE k FROM tb_cetak_ktp k
        JOIN tb_qsystem_tugas t ON t.id_permohonan = k.id AND t.layanan = 'ktp' AND t.id_user = k.id_user
        JOIN tb_users u ON u.id = k.id_user AND u.role = 'kiosk'
        WHERE t.status = 'gagal' AND t.created_at >= NOW() - INTERVAL " . KIOSK_TUGAS_MAKS_MENIT . " MINUTE
          AND k.status = 'diajukan' AND k.hadir_dikonfirmasi_at IS NULL
          AND NOT EXISTS (SELECT 1 FROM tb_qsystem_tugas t2 WHERE t2.id_permohonan = k.id AND t2.layanan = 'ktp' AND t2.status = 'berhasil')");
}

// Nomor antrian pengajuan kiosk terbit = pemohon ada di kantor: kehadiran dikonfirmasi otomatis (sistem, tanpa operator).
function kiosk_hadir_otomatis(mysqli $db, int $idTugas, string $nomor): void
{
    $stmt = $db->prepare("SELECT k.id, k.status FROM tb_cetak_ktp k
        JOIN tb_qsystem_tugas t ON t.id_permohonan = k.id AND t.layanan = 'ktp' AND t.id_user = k.id_user
        JOIN tb_users u ON u.id = k.id_user AND u.role = 'kiosk'
        WHERE t.id = ? AND k.status IN ('diajukan', 'diproses') AND k.hadir_dikonfirmasi_at IS NULL
          AND k.metode_pengambilan = 'ambil_kantor' LIMIT 1");
    if (!$stmt) throw new RuntimeException('prepare: ' . $db->error);
    $stmt->bind_param('i', $idTugas);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) return;

    $id = (int)$row['id'];
    $up = $db->prepare("UPDATE tb_cetak_ktp SET hadir_dikonfirmasi_at = NOW(), hadir_dikonfirmasi_oleh = NULL, updated_at = updated_at
        WHERE id = ? AND hadir_dikonfirmasi_at IS NULL");
    if (!$up) throw new RuntimeException('prepare: ' . $db->error);
    $up->bind_param('i', $id);
    $up->execute();
    $diubah = $up->affected_rows;
    $up->close();
    if ($diubah !== 1) return;

    require_once __DIR__ . '/../user/status_history_helper.php';
    logPermohonanStatusHistory($db, 'tb_cetak_ktp', $id, (string)$row['status'],
        'Nomor antrian ' . $nomor . ' terbit dari kiosk, kehadiran pemohon dikonfirmasi otomatis',
        null, 'sistem', 'hadir_konfirmasi');
}

/**
 * Agen: tugas yang siap dikerjakan, langsung ditandai 'diproses'. sisa_detik = waktu (jam server) sebelum batas
 * KIOSK_NOMOR_TUNGGU_DETIK; agen tidak mengambil nomor bila sisanya terlalu sedikit.
 * @return array [{id, aksi, layanan, sisa_detik}]
 */
function kiosk_agen_ambil(mysqli $db, int $batas = 10): array
{
    kiosk_tugas_kedaluwarsa($db);
    $db->begin_transaction();
    try {
        $stmt = $db->prepare("SELECT id, aksi, layanan, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS umur FROM tb_qsystem_tugas
            WHERE status = 'menunggu' ORDER BY id LIMIT ? FOR UPDATE");
        $stmt->bind_param('i', $batas);
        $stmt->execute();
        $tugas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if ($tugas) {
            $ids = array_map('intval', array_column($tugas, 'id'));
            $up = $db->prepare("UPDATE tb_qsystem_tugas SET status = 'diproses', dikunci_at = NOW() WHERE id IN ("
                . implode(',', array_fill(0, count($ids), '?')) . ')');
            $up->bind_param(str_repeat('i', count($ids)), ...$ids);
            $up->execute();
            $up->close();
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    return array_map(static fn($t) => ['id' => (int)$t['id'], 'aksi' => (string)$t['aksi'], 'layanan' => (string)$t['layanan'],
        'sisa_detik' => KIOSK_NOMOR_TUNGGU_DETIK - (int)$t['umur']], $tugas);
}

// Agen: hasil satu tugas. Hanya tugas 'diproses' yang dapat dilaporkan, dan "berhasil" hanya sampai batas layar kiosk;
// false = ditolak, agen wajib membatalkan tiketnya di server antrian.
function kiosk_agen_lapor(mysqli $db, int $id, string $status, string $nomor, string $pesan): bool
{
    if ($id <= 0 || !in_array($status, ['berhasil', 'gagal'], true)) return false;
    if ($status === 'berhasil' && preg_match('/^[A-Za-z0-9-]{1,20}$/D', $nomor) !== 1) return false;
    $nomor = $status === 'berhasil' ? strtoupper($nomor) : null;
    $pesan = mb_substr($pesan, 0, 255, 'UTF-8');
    $batas = $status === 'berhasil' ? ' AND TIMESTAMPDIFF(SECOND, created_at, NOW()) <= ' . KIOSK_NOMOR_TUNGGU_DETIK : '';
    $stmt = $db->prepare("UPDATE tb_qsystem_tugas SET status = ?, nomor_tiket = ?, pesan = ? WHERE id = ? AND status = 'diproses'" . $batas);
    $stmt->bind_param('sssi', $status, $nomor, $pesan, $id);
    $stmt->execute();
    $ok = $stmt->affected_rows === 1;
    $stmt->close();
    // Efek pada permohonan KTP kiosk tidak boleh mengubah jawaban ke agen: jawaban false membatalkan tiket warga.
    if ($ok) {
        try {
            if ($status === 'berhasil') kiosk_hadir_otomatis($db, $id, (string)$nomor);
            else kiosk_batalkan_ktp_gagal($db);
        } catch (Throwable $e) {
            error_log('KIOSK efek laporan agen gagal: ' . $e->getMessage());
        }
    }
    if ($ok || $status !== 'berhasil') return $ok;
    // Laporan ulang (balasan pertama tidak sampai ke agen): nomor yang sama yang sudah tercatat tetap dijawab berhasil,
    // agar agen tidak membatalkan tiket yang sudah dipegang warga.
    $cek = $db->prepare("SELECT 1 FROM tb_qsystem_tugas WHERE id = ? AND status = 'berhasil' AND nomor_tiket = ?");
    $cek->bind_param('is', $id, $nomor);
    $cek->execute();
    $ok = $cek->get_result()->num_rows === 1;
    $cek->close();
    return $ok;
}

/**
 * Tugas nomor antrian terakhir per permohonan pada hari antrian berjalan (dari kiosk maupun Konfirmasi Hadir front
 * office). Nomor hari sebelumnya sudah direset server antrian, jadi diabaikan. UNIX_TIMESTAMP pada kolom TIMESTAMP tidak
 * bergantung zona waktu sesi MySQL.
 * @return array id_permohonan => ['status' => menunggu|diproses|berhasil|gagal, 'nomor' => 'E62' atau '']
 */
function kiosk_nomor_permohonan(mysqli $db, string $layanan, array $idPermohonan): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $idPermohonan))));
    if (!$ids) return [];
    kiosk_tugas_kedaluwarsa($db);
    $stmt = $db->prepare('SELECT id_permohonan, status, nomor_tiket FROM tb_qsystem_tugas WHERE layanan = ? AND UNIX_TIMESTAMP(created_at) >= ? AND id_permohonan IN ('
        . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id');
    if (!$stmt) return [];
    $awal = kiosk_awal_hari_antrian();
    $stmt->bind_param('si' . str_repeat('i', count($ids)), $layanan, $awal, ...$ids);
    $stmt->execute();
    $peta = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $peta[(int)$r['id_permohonan']] = ['status' => (string)$r['status'], 'nomor' => (string)($r['nomor_tiket'] ?? '')];
    }
    $stmt->close();
    return $peta;
}

/**
 * Nomor antrian untuk permohonan yang pemohonnya sudah di kantor (Konfirmasi Hadir front office). Tidak membuat
 * tugas baru bila permohonan sudah punya nomor atau masih menunggu agen; tugas yang gagal boleh diulang.
 * @return int|null id tugas baru, null bila sudah ada
 */
function kiosk_tiket_permohonan(mysqli $db, string $layanan, int $idPermohonan, int $idUser): ?int
{
    $terakhir = kiosk_nomor_permohonan($db, $layanan, [$idPermohonan])[$idPermohonan]['status'] ?? null;
    if (in_array($terakhir, ['menunggu', 'diproses', 'berhasil'], true)) return null;
    return kiosk_buat_tugas($db, $layanan, $idUser, $idPermohonan);
}

// Loket tujuan nomor antrian permohonan: KIA ke loket KIA, Cetak KTP-el ke loket EKTP.
function kiosk_label_loket(array $row): string
{
    return ($row['jenis'] ?? 'ktp') === 'kia' ? 'loket KIA' : 'loket EKTP';
}

// Permohonan yang masih memakai nomor loket: Cetak KTP-el selama Diajukan/Diproses; KIA selama Diajukan/Diproses/Selesai sampai
// kartu diserahkan (pemohon boleh hadir sebelum PDF selesai; kartu dicetak saat pemohon/kurir hadir). Baris KIA wajib membawa tahap_pengambilan.
function kiosk_permohonan_aktif(array $row, string $jenisBawaan = ''): bool
{
    $jenis = $row['jenis'] ?? $jenisBawaan;
    $status = strtolower((string)($row['status'] ?? ''));
    if ($jenis === 'kia') return in_array($status, ['diajukan', 'diproses', 'selesai'], true) && (string)($row['tahap_pengambilan'] ?? '') === '';
    return $jenis === 'ktp' && in_array($status, ['diajukan', 'diproses'], true);
}

// Nomor antrian loket (EKTP/KIA) yang sudah terbit untuk kartu Status Permohonan; kosong bila belum terbit atau sudah tidak aktif.
function kiosk_nomor_terbit(array $peta, array $row): string
{
    if (!kiosk_permohonan_aktif($row)) return '';
    $info = $peta[(int)($row['id'] ?? 0)] ?? null;
    return ($info !== null && $info['status'] === 'berhasil') ? $info['nomor'] : '';
}

// Kotak nomor antrian loket EKTP pada kartu Status Permohonan.
function kiosk_pesan_nomor_antrian(array $peta, array $row, string $kelas): string
{
    $nomor = kiosk_nomor_terbit($peta, $row);
    if ($nomor === '') return '';
    return '<div class="' . htmlspecialchars($kelas, ENT_QUOTES, 'UTF-8') . '" style="background:#e0f2fe;border-left-color:#0369a1;color:#0c4a6e">'
        . '<strong>Nomor antrian ' . kiosk_label_loket($row) . ': ' . htmlspecialchars($nomor, ENT_QUOTES, 'UTF-8') . '</strong>'
        . ' &ndash; tunggu nomor Anda dipanggil di loket.</div>';
}

/**
 * Nomor terakhir yang terbit sebelum hari antrian berjalan (sudah direset server antrian), per permohonan.
 * @return array id_permohonan => ['nomor' => 'E10', 'waktu' => epoch saat nomor dibuat]
 */
function kiosk_nomor_sebelumnya(mysqli $db, string $layanan, array $idPermohonan): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $idPermohonan))));
    if (!$ids) return [];
    $stmt = $db->prepare("SELECT id_permohonan, nomor_tiket, UNIX_TIMESTAMP(created_at) AS waktu FROM tb_qsystem_tugas
        WHERE layanan = ? AND status = 'berhasil' AND UNIX_TIMESTAMP(created_at) < ? AND id_permohonan IN ("
        . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id');
    if (!$stmt) return [];
    $awal = kiosk_awal_hari_antrian();
    $stmt->bind_param('si' . str_repeat('i', count($ids)), $layanan, $awal, ...$ids);
    $stmt->execute();
    $peta = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $peta[(int)$r['id_permohonan']] = ['nomor' => (string)$r['nomor_tiket'], 'waktu' => (int)$r['waktu']];
    }
    $stmt->close();
    return $peta;
}

// Nomor hari sebelumnya yang sudah hangus: permohonan KTP/KIA masih aktif dan hari ini belum punya nomor (tugas gagal tidak dihitung).
function kiosk_nomor_hangus(array $petaHariIni, array $petaLama, array $row): ?array
{
    if (!kiosk_permohonan_aktif($row, 'ktp')) return null;
    $id = (int)($row['id'] ?? 0);
    if (in_array($petaHariIni[$id]['status'] ?? null, ['menunggu', 'diproses', 'berhasil'], true)) return null;
    $lama = $petaLama[$id] ?? null;
    return ($lama !== null && $lama['nomor'] !== '') ? $lama : null;
}

// "kemarin" bila nomor dari hari antrian sebelumnya, selain itu tanggalnya (WITA).
function kiosk_label_hari_nomor(int $waktu, ?int $sekarang = null): string
{
    $awalNomor = kiosk_awal_hari_antrian($waktu);
    $awalKemarin = (new DateTimeImmutable('@' . kiosk_awal_hari_antrian($sekarang)))->modify('-1 day')->getTimestamp();
    if ($awalNomor === $awalKemarin) return 'kemarin';
    return (new DateTimeImmutable('@' . $waktu))->setTimezone(new DateTimeZone('Asia/Makassar'))->format('d/m/Y');
}

// Kotak pemberitahuan nomor hangus pada kartu Status Permohonan: pemohon datang lagi dan lapor ke front office.
function kiosk_pesan_nomor_hangus(array $petaHariIni, array $petaLama, array $row, string $kelas, bool $petugasDesa = false): string
{
    $lama = kiosk_nomor_hangus($petaHariIni, $petaLama, $row);
    if ($lama === null) return '';
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    return '<div class="' . $esc($kelas) . '" style="background:#fef3c7;border-left-color:#d97706;color:#78350f">'
        . '<strong>Nomor antrian ' . kiosk_label_loket($row) . ' ' . $esc($lama['nomor']) . '</strong> (' . $esc(kiosk_label_hari_nomor($lama['waktu'])) . ')'
        . ' sudah tidak berlaku karena antrian direset setiap hari pukul ' . $esc(str_replace(':', '.', KIOSK_QSYSTEM_JAM_MULAI)) . ' WITA. '
        . ($petugasDesa ? 'Minta pemohon datang lagi ke kantor dan lapor ke front office untuk mendapat nomor baru.'
            : 'Datang lagi ke kantor dan lapor ke front office untuk mendapat nomor baru.') . '</div>';
}

// Badge nomor antrian loket EKTP (dari server antrian) di samping jenis Cetak KTP-el.
function kiosk_badge_nomor_antrian(array $peta, array $row): string
{
    $nomor = kiosk_nomor_terbit($peta, $row);
    if ($nomor === '') return '';
    return '<span class="antrian-badge antrian-badge--ktp">&#128337; Antrian ' . htmlspecialchars($nomor, ENT_QUOTES, 'UTF-8') . '</span>';
}
