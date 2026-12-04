<?php
declare(strict_types=1);

// Survei kepuasan setelah permohonan Selesai (tabel tb_permohonan_survei; migrasi sql/20261204_permohonan_survei.sql).
// SKM 9 unsur Permenpan-RB 14/2017 (skala 1–4), SPKP 8 dan SPAK 5 pernyataan (skala 1–6), profil responden opsional.
// Satu sumber pertanyaan, validasi, dan rumus IKM untuk popup, endpoint, dan rekap admin.
// Wajib diisi, cukup sekali sehari (tanggal WITA) per pengguna: dijaga UNIQUE (respondent_user_id, tanggal_wita).

/** Unsur SKM: kode => [judul singkat, pertanyaan, label jawaban 1–4]. */
function permohonan_survei_skm(): array
{
    return [
        'u1' => ['Persyaratan', 'Bagaimana kesesuaian persyaratan pelayanan dengan jenis layanan yang Anda ajukan?', ['Tidak sesuai', 'Kurang sesuai', 'Sesuai', 'Sangat sesuai']],
        'u2' => ['Prosedur', 'Bagaimana kemudahan prosedur pelayanan?', ['Tidak mudah', 'Kurang mudah', 'Mudah', 'Sangat mudah']],
        'u3' => ['Waktu pelayanan', 'Bagaimana kecepatan waktu penyelesaian pelayanan?', ['Tidak cepat', 'Kurang cepat', 'Cepat', 'Sangat cepat']],
        'u4' => ['Biaya/tarif', 'Bagaimana kewajaran biaya pelayanan? (Layanan administrasi kependudukan gratis)', ['Sangat mahal', 'Cukup mahal', 'Murah', 'Gratis']],
        'u5' => ['Produk layanan', 'Bagaimana kesesuaian dokumen hasil pelayanan dengan yang Anda ajukan?', ['Tidak sesuai', 'Kurang sesuai', 'Sesuai', 'Sangat sesuai']],
        'u6' => ['Kompetensi petugas', 'Bagaimana kemampuan petugas dalam memberikan pelayanan?', ['Tidak kompeten', 'Kurang kompeten', 'Kompeten', 'Sangat kompeten']],
        'u7' => ['Perilaku petugas', 'Bagaimana kesopanan dan keramahan petugas?', ['Tidak sopan dan ramah', 'Kurang sopan dan ramah', 'Sopan dan ramah', 'Sangat sopan dan ramah']],
        'u8' => ['Penanganan pengaduan', 'Bagaimana penanganan pengaduan, saran, dan masukan?', ['Tidak ada', 'Ada tetapi tidak berfungsi', 'Berfungsi kurang maksimal', 'Dikelola dengan baik']],
        'u9' => ['Sarana dan prasarana', 'Bagaimana kualitas sarana dan prasarana, termasuk aplikasi ST PRIMA?', ['Buruk', 'Cukup', 'Baik', 'Sangat baik']],
    ];
}

/** Pernyataan SPKP (persepsi kualitas pelayanan): kode => [judul singkat, pernyataan]. */
function permohonan_survei_spkp(): array
{
    return [
        'p1' => ['Informasi layanan', 'Informasi pelayanan (persyaratan, prosedur, waktu) tersedia dan mudah didapat.'],
        'p2' => ['Kemudahan persyaratan', 'Persyaratan pelayanan mudah dipenuhi.'],
        'p3' => ['Kejelasan prosedur', 'Prosedur pelayanan jelas dan mudah diikuti.'],
        'p4' => ['Ketepatan waktu', 'Pelayanan selesai tepat waktu.'],
        'p5' => ['Kesesuaian biaya (gratis)', 'Pelayanan tidak dipungut biaya sesuai ketentuan.'],
        'p6' => ['Kualitas hasil', 'Dokumen hasil pelayanan benar dan tanpa kesalahan.'],
        'p7' => ['Sikap & keramahan petugas', 'Petugas bersikap sopan, ramah, dan membantu.'],
        'p8' => ['Fasilitas & sistem online', 'Fasilitas pelayanan dan aplikasi ST PRIMA memadai dan mudah digunakan.'],
    ];
}

/** Pernyataan SPAK (persepsi anti korupsi): kode => [judul singkat, pernyataan]. */
function permohonan_survei_spak(): array
{
    return [
        'a1' => ['Tanpa diskriminasi', 'Pelayanan diberikan tanpa membeda-bedakan (tidak diskriminatif).'],
        'a2' => ['Sesuai prosedur resmi', 'Pelayanan diberikan sesuai prosedur resmi, tanpa jalur tidak resmi.'],
        'a3' => ['Bebas gratifikasi', 'Petugas tidak meminta atau menerima imbalan/hadiah.'],
        'a4' => ['Bebas pungli', 'Tidak ada pungutan liar di luar ketentuan.'],
        'a5' => ['Bebas percaloan', 'Tidak ada praktik percaloan dalam pelayanan.'],
    ];
}

/** Label skala 1–6 untuk SPKP dan SPAK. */
function permohonan_survei_likert(): array
{
    return [1 => 'Sangat tidak setuju', 2 => 'Tidak setuju', 3 => 'Kurang setuju', 4 => 'Cukup setuju', 5 => 'Setuju', 6 => 'Sangat setuju'];
}

/** Pilihan profil responden (semua opsional). */
function permohonan_survei_profil(): array
{
    return [
        'jenis_kelamin' => ['L' => 'Laki-laki', 'P' => 'Perempuan'],
        'pendidikan' => ['tidak_sekolah' => 'Tidak/belum sekolah', 'sd' => 'SD/sederajat', 'smp' => 'SMP/sederajat', 'sma' => 'SMA/SMK/sederajat',
            'diploma' => 'Diploma (D1–D4)', 's1' => 'S1', 's2' => 'S2/S3'],
        'pekerjaan' => ['pns' => 'PNS/ASN', 'tni_polri' => 'TNI/Polri', 'swasta' => 'Pegawai swasta', 'wirausaha' => 'Wirausaha',
            'petani_nelayan' => 'Petani/Nelayan', 'pelajar' => 'Pelajar/Mahasiswa', 'irt' => 'Ibu rumah tangga', 'lainnya' => 'Lainnya'],
    ];
}

/** Semua kode jawaban wajib => nilai maksimum. */
function permohonan_survei_kolom_nilai(): array
{
    return array_fill_keys(array_keys(permohonan_survei_skm()), 4)
        + array_fill_keys(array_keys(permohonan_survei_spkp()), 6)
        + array_fill_keys(array_keys(permohonan_survei_spak()), 6);
}

/**
 * Validasi jawaban survei dari POST. Semua pertanyaan SKM/SPKP/SPAK wajib; profil opsional (kosong = null).
 * Tidak ada nilai bawaan dari server.
 */
function permohonan_survei_validasi(array $input): array
{
    $hasil = [];
    foreach (permohonan_survei_kolom_nilai() as $kode => $maks) {
        $nilai = $input[$kode] ?? null;
        if ((!is_string($nilai) && !is_int($nilai)) || preg_match('/^[1-9]$/D', (string)$nilai) !== 1 || (int)$nilai > $maks) {
            throw new InvalidArgumentException('Mohon jawab semua pertanyaan survei.');
        }
        $hasil[$kode] = (int)$nilai;
    }
    $profil = permohonan_survei_profil();
    foreach (['jenis_kelamin', 'pendidikan', 'pekerjaan'] as $kode) {
        $nilai = $input[$kode] ?? '';
        if (!is_string($nilai) || ($nilai !== '' && !isset($profil[$kode][$nilai]))) {
            throw new InvalidArgumentException('Pilihan profil responden tidak valid.');
        }
        $hasil[$kode] = $nilai === '' ? null : $nilai;
    }
    $usia = $input['usia'] ?? '';
    if (!is_string($usia) && !is_int($usia)) throw new InvalidArgumentException('Usia tidak valid.');
    $usia = trim((string)$usia);
    if ($usia !== '' && (preg_match('/^[0-9]{2,3}$/D', $usia) !== 1 || (int)$usia < 15 || (int)$usia > 120)) {
        throw new InvalidArgumentException('Usia diisi angka 15 sampai 120, atau dikosongkan.');
    }
    $hasil['usia'] = $usia === '' ? null : (int)$usia;
    return $hasil;
}

/** IKM = Σ(NRR unsur × 1/9) × 25, dari NRR (rata-rata nilai 1–4) kesembilan unsur. Null bila unsur tidak lengkap. */
function permohonan_survei_ikm(array $nrr): ?float
{
    $nilai = [];
    foreach (array_keys(permohonan_survei_skm()) as $kode) {
        if (!isset($nrr[$kode]) || !is_numeric($nrr[$kode])) return null;
        $nilai[] = (float)$nrr[$kode] * (1 / 9);
    }
    return round(array_sum($nilai) * 25, 2);
}

/** Mutu pelayanan dari nilai IKM (Permenpan-RB 14/2017): [huruf, keterangan]. */
function permohonan_survei_mutu(float $ikm): array
{
    if ($ikm >= 88.31) return ['A', 'Sangat Baik'];
    if ($ikm >= 76.61) return ['B', 'Baik'];
    if ($ikm >= 65.00) return ['C', 'Kurang Baik'];
    return ['D', 'Tidak Baik'];
}

function permohonan_survei_tanggal(?DateTimeImmutable $kini = null): string
{
    return ($kini ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('Asia/Makassar'))->format('Y-m-d');
}

/**
 * Popup survei boleh tampil untuk pengguna ini: tabel survei tersedia dan belum mengisi hari ini (WITA).
 * Bila tabel belum dimigrasi, popup tidak dipaksakan agar pengguna tidak terkunci popup yang tidak bisa dikirim.
 */
function permohonan_survei_boleh_tampil(mysqli $db, int $userId, ?string $tanggal = null): bool
{
    if ($userId <= 0) return false;
    $tanggal ??= permohonan_survei_tanggal();
    try {
        $stmt = $db->prepare('SELECT 1 FROM tb_permohonan_survei WHERE respondent_user_id=? AND tanggal_wita=? LIMIT 1');
        if (!$stmt) return false;
        $stmt->bind_param('is', $userId, $tanggal);
        $stmt->execute();
        $sudah = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return !$sudah;
    } catch (Throwable) {
        return false;
    }
}

/**
 * Simpan jawaban survei (dipanggil di dalam transaksi yang sama dengan UPDATE feedback).
 * Gagal = RuntimeException dengan kode errno MySQL (1062 = sudah mengisi survei hari ini).
 */
function permohonan_survei_simpan(mysqli $db, int $feedbackId, int $userId, string $tanggal, array $jawaban): void
{
    $kolomNilai = array_keys(permohonan_survei_kolom_nilai());
    $kolom = array_merge(['feedback_id', 'respondent_user_id', 'tanggal_wita', 'jenis_kelamin', 'usia', 'pendidikan', 'pekerjaan'], $kolomNilai);
    $stmt = $db->prepare('INSERT INTO tb_permohonan_survei (' . implode(',', $kolom) . ') VALUES (' . implode(',', array_fill(0, count($kolom), '?')) . ')');
    if (!$stmt) throw new RuntimeException('Penyimpanan survei tidak tersedia.', (int)$db->errno);
    $nilai = [$feedbackId, $userId, $tanggal, $jawaban['jenis_kelamin'], $jawaban['usia'], $jawaban['pendidikan'], $jawaban['pekerjaan']];
    foreach ($kolomNilai as $kode) $nilai[] = $jawaban[$kode];
    $stmt->bind_param('iississ' . str_repeat('i', count($kolomNilai)), ...$nilai);
    $ok = $stmt->execute();
    $errno = (int)$stmt->errno;
    $stmt->close();
    if (!$ok) throw new RuntimeException('Survei gagal disimpan.', $errno);
}
