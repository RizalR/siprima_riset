<?php
declare(strict_types=1);

// Notifikasi WhatsApp untuk pemohon umum yang mengaktifkannya (tb_users.wa_notif_at; aktif otomatis saat daftar di
// register.php, bisa dimatikan di lonceng/Profil), lewat Cloud API resmi Meta
// atau Fonnte (tidak resmi, untuk percobaan) sesuai WA_PROVIDER. Konfigurasi di app/config/.env (lihat
// app/config/whatsapp.env.example). Fitur mati bila token/ID kosong atau WA_PROVIDER tidak dikenal.
// Nomor HP dan isi pesan tidak pernah ditulis ke log.

function wa_konfigurasi(): ?array
{
    $provider = strtolower(trim((string)getenv('WA_PROVIDER'))) ?: 'meta';
    if ($provider === 'fonnte') {
        // Tanpa spasi/baris baru agar tidak bisa menyisipkan header HTTP.
        $token = trim((string)getenv('FONNTE_TOKEN'));
        return preg_match('/^[\x21-\x7E]{8,200}$/D', $token) ? ['provider' => 'fonnte', 'token' => $token] : null;
    }
    if ($provider !== 'meta') return null;
    $cfg = [
        'provider' => 'meta',
        'id' => trim((string)getenv('WA_PHONE_NUMBER_ID')),
        'token' => trim((string)getenv('WA_ACCESS_TOKEN')),
        'versi' => trim((string)getenv('WA_API_VERSION')) ?: 'v23.0',
        'selesai' => trim((string)getenv('WA_TEMPLATE_SELESAI')),
        'ditolak' => trim((string)getenv('WA_TEMPLATE_DITOLAK')),
        'bahasa' => trim((string)getenv('WA_TEMPLATE_LANG')) ?: 'id',
    ];
    if (!preg_match('/^\d{5,20}$/D', $cfg['id']) || $cfg['token'] === '' || !preg_match('/^v\d+\.\d+$/D', $cfg['versi'])
        || !preg_match('/^[a-z0-9_]{1,512}$/D', $cfg['selesai']) || !preg_match('/^[a-z0-9_]{1,512}$/D', $cfg['ditolak'])) {
        return null;
    }
    return $cfg;
}

function wa_aktif(): bool
{
    return wa_konfigurasi() !== null && function_exists('curl_init');
}

/** 0812-xxx / +62812xxx / 812xxx -> 62812xxx; null bila bukan nomor seluler Indonesia. */
function wa_normalisasi_nomor(string $nomor): ?string
{
    $angka = preg_replace('/\D+/', '', $nomor) ?? '';
    if (strncmp($angka, '0', 1) === 0) $angka = '62' . substr($angka, 1);
    elseif (strncmp($angka, '8', 1) === 0) $angka = '62' . $angka;
    return preg_match('/^628\d{7,11}$/D', $angka) ? $angka : null;
}

/** 6281243425557 -> 0812****557 (untuk ditampilkan ke pemiliknya sendiri). */
function wa_samarkan_nomor(string $nomor62): string
{
    $lokal = '0' . substr($nomor62, 2);
    return substr($lokal, 0, 4) . str_repeat('*', max(0, strlen($lokal) - 7)) . substr($lokal, -3);
}

/** Status WA pemohon umum: ['nomor' => 62xxx|null, 'aktif' => bool] atau null bila bukan pemohon umum / kolom belum dimigrasi. */
function wa_status_pemohon(mysqli $db, int $userId): ?array
{
    try {
        $stmt = $db->prepare("SELECT no_hp, wa_notif_at FROM tb_users WHERE id = ? AND role = 'user'
            AND COALESCE(id_kua, 0) = 0 AND COALESCE(id_puskes, 0) = 0 AND COALESCE(id_rs, 0) = 0 LIMIT 1");
    } catch (mysqli_sql_exception $e) {
        $stmt = false; // mysqli_report mode exception: kolom wa_notif_at belum dimigrasi tidak boleh merusak halaman.
    }
    if (!$stmt) return null;
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) return null;
    return ['nomor' => wa_normalisasi_nomor((string)($row['no_hp'] ?? '')), 'aktif' => $row['wa_notif_at'] !== null];
}

/** Nyalakan/matikan WA milik akun $userId (dipakai pendaftaran, lonceng, dan Profil). Waktu nyala dipertahankan bila sudah aktif. */
function wa_atur_pemohon(mysqli $db, int $userId, bool $aktif): bool
{
    $stmt = $db->prepare($aktif
        ? 'UPDATE tb_users SET wa_notif_at = NOW() WHERE id = ? AND wa_notif_at IS NULL'
        : 'UPDATE tb_users SET wa_notif_at = NULL WHERE id = ?');
    if (!$stmt) return false;
    $stmt->bind_param('i', $userId);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/** Deretan >= 10 digit (NIK/KK/HP, boleh dipisah spasi/titik/strip) -> 4 digit awal + * + 4 digit akhir. */
function wa_samarkan_angka(string $teks): string
{
    return preg_replace_callback('/\d(?:[ .\-]?\d){9,}/', static function (array $m): string {
        $angka = preg_replace('/\D/', '', $m[0]) ?? '';
        return substr($angka, 0, 4) . str_repeat('*', strlen($angka) - 8) . substr($angka, -4);
    }, $teks) ?? '';
}

/** Teks pesan Fonnte: layanan, status, dan alasan tolak (NIK/KK/HP disamarkan); tanpa nama/NIK pemohon. */
function wa_pesan_status(string $status, string $layanan, string $alasan = ''): string
{
    $layanan = mb_substr(trim(preg_replace('/\s+/u', ' ', $layanan) ?? ''), 0, 80);
    $alasan = wa_samarkan_angka(trim(preg_replace('/\s+/u', ' ', $alasan) ?? ''));
    if (mb_strlen($alasan) > 300) $alasan = rtrim(mb_substr($alasan, 0, 300)) . "\u{2026}";
    $situs = 'https://siprima.gorontalokab.go.id';
    // Nama layanan sesuai notifikasiLayananMap(): KTP-el berupa kartu fisik, KIA berupa PDF; keduanya tidak lewat email.
    if ($status === 'selesai' && $layanan === 'Cetak KTP-el') {
        $isi = "Permohonan Cetak KTP-el Anda sudah SELESAI. KTP-el sudah dicetak dan dapat diambil. Lihat cara pengambilan (ambil di kantor atau COD) di {$situs} - Menu Status Permohonan";
    } elseif ($status === 'selesai' && $layanan === 'KIA') {
        $isi = "Permohonan KIA Anda sudah SELESAI. PDF KIA sudah dapat diunduh di halaman Pengambilan KIA (Menu Status Permohonan) di {$situs}. Kartu fisik dicetak saat Anda atau kurir datang ke kantor.";
    } elseif ($status === 'selesai') {
        $isi = "Permohonan {$layanan} Anda sudah SELESAI. Menunggu 30 menit untuk Verifikasi dan TTE Kepala Dinas. Silakan cek di email setelah 30 menit. Jika belum masuk, klik *belum masuk* di {$situs} - Menu Status Permohonan";
    } elseif ($alasan !== '') {
        $isi = "Permohonan {$layanan} Anda DITOLAK dan perlu diperbaiki.\nAlasan: {$alasan}\n\nPerbaiki dan ajukan ulang di {$situs} - Menu Status Permohonan";
    } else {
        $isi = "Permohonan {$layanan} Anda DITOLAK dan perlu diperbaiki. Lihat alasannya dan ajukan ulang di {$situs} - Menu Status Permohonan";
    }
    return "ST PRIMA - Disdukcapil Kab. Gorontalo\n{$isi}\n\nPesan otomatis, mohon tidak dibalas.";
}

/** Fonnte membalas HTTP 200 walau gagal; berhasil hanya bila JSON status === true. */
function wa_fonnte_berhasil(int $httpKode, ?string $body): bool
{
    if ($httpKode < 200 || $httpKode >= 300 || $body === null) return false;
    $json = json_decode($body, true);
    return is_array($json) && ($json['status'] ?? null) === true;
}

/** Kirim notifikasi Selesai/Ditolak (Meta: template, {{1}} = nama layanan; Fonnte: teks + alasan tolak). True bila diterima penyedia. */
function wa_kirim_status(mysqli $db, int $userId, string $status, string $layanan, string $alasan = ''): bool
{
    $cfg = wa_konfigurasi();
    if ($cfg === null || !in_array($status, ['selesai', 'ditolak'], true)) return false;
    if ($cfg['provider'] === 'meta' && !isset($cfg[$status])) return false;
    $pemohon = wa_status_pemohon($db, $userId);
    if (!$pemohon || !$pemohon['aktif'] || $pemohon['nomor'] === null) return false;

    if ($cfg['provider'] === 'fonnte') {
        $ch = curl_init('https://api.fonnte.com/send');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'target' => $pemohon['nomor'],
                'message' => wa_pesan_status($status, $layanan, $alasan),
                'countryCode' => '62',
            ]),
            CURLOPT_HTTPHEADER => ['Authorization: ' . $cfg['token']],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
        ]);
        $hasil = curl_exec($ch);
        $kode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $galat = curl_error($ch);
        curl_close($ch);

        if (wa_fonnte_berhasil($kode, is_string($hasil) ? $hasil : null)) return true;
        $json = is_string($hasil) ? json_decode($hasil, true) : null;
        // Angka dibuang agar nomor tujuan tidak ikut tercatat bila Fonnte menyebutkannya di alasan.
        $alasan = is_array($json) && is_string($json['reason'] ?? null) ? $json['reason'] : '';
        $alasan = substr(preg_replace('/[^A-Za-z .,_-]+/', '', $alasan) ?? '', 0, 60);
        error_log('WA kirim gagal (fonnte): HTTP ' . $kode . ($alasan !== '' ? ' alasan=' . $alasan : '') . ($galat !== '' ? ' curl=' . $galat : ''));
        return false;
    }

    $body = json_encode([
        'messaging_product' => 'whatsapp',
        'to' => $pemohon['nomor'],
        'type' => 'template',
        'template' => [
            'name' => $cfg[$status],
            'language' => ['code' => $cfg['bahasa']],
            'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $layanan]]]],
        ],
    ]);
    $ch = curl_init('https://graph.facebook.com/' . $cfg['versi'] . '/' . $cfg['id'] . '/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cfg['token'], 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
    ]);
    $hasil = curl_exec($ch);
    $kode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $galat = curl_error($ch);
    curl_close($ch);

    if ($kode >= 200 && $kode < 300) return true;
    $meta = is_string($hasil) ? json_decode($hasil, true) : null;
    error_log('WA kirim gagal (meta): HTTP ' . $kode . ' kode=' . (int)($meta['error']['code'] ?? 0) . ($galat !== '' ? ' curl=' . $galat : ''));
    return false;
}
