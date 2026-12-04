<?php
declare(strict_types=1);

// Notifikasi WhatsApp lewat Cloud API resmi Meta untuk pemohon umum yang menyalakannya sendiri (tb_users.wa_notif_at).
// Konfigurasi di app/config/.env (lihat app/config/whatsapp.env.example). Fitur mati bila token/ID kosong.
// Nomor HP dan isi pesan tidak pernah ditulis ke log.

function wa_konfigurasi(): ?array
{
    $cfg = [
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
    $stmt = $db->prepare("SELECT no_hp, wa_notif_at FROM tb_users WHERE id = ? AND role = 'user'
        AND COALESCE(id_kua, 0) = 0 AND COALESCE(id_puskes, 0) = 0 AND COALESCE(id_rs, 0) = 0 LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) return null;
    return ['nomor' => wa_normalisasi_nomor((string)($row['no_hp'] ?? '')), 'aktif' => $row['wa_notif_at'] !== null];
}

/** Kirim template Selesai/Ditolak; {{1}} = nama layanan. Mengembalikan true bila diterima Meta. */
function wa_kirim_status(mysqli $db, int $userId, string $status, string $layanan): bool
{
    $cfg = wa_konfigurasi();
    if ($cfg === null || !isset($cfg[$status]) || !in_array($status, ['selesai', 'ditolak'], true)) return false;
    $pemohon = wa_status_pemohon($db, $userId);
    if (!$pemohon || !$pemohon['aktif'] || $pemohon['nomor'] === null) return false;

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
    error_log('WA kirim gagal: HTTP ' . $kode . ' kode=' . (int)($meta['error']['code'] ?? 0) . ($galat !== '' ? ' curl=' . $galat : ''));
    return false;
}
