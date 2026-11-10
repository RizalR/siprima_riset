<?php
declare(strict_types=1);

// Web Push (notifikasi browser walau tab ditutup) tanpa dependensi: enkripsi payload RFC 8291 (aes128gcm) dan
// otentikasi VAPID RFC 8292 (JWT ES256), memakai OpenSSL + curl bawaan PHP. Kunci di app/config/.env
// (lihat app/config/webpush.env.example, buat dengan app/tools/buat_kunci_vapid.php). Tabel: sql/20261109_web_push.sql.
// Fitur mati bila kunci kosong.

const WEBPUSH_TTL = 86400;
const WEBPUSH_MAKS_LANGGANAN = 10;
// Prefiks DER tetap untuk kunci P-256: SEC1 ECPrivateKey (d 32 byte + kunci publik 65 byte) dan SubjectPublicKeyInfo.
const WEBPUSH_DER_PRIVAT_A = '30770201010420';
const WEBPUSH_DER_PRIVAT_B = 'a00a06082a8648ce3d030107a144034200';
const WEBPUSH_DER_PUBLIK = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

function webpush_b64u(string $biner): string
{
    return rtrim(strtr(base64_encode($biner), '+/', '-_'), '=');
}

function webpush_b64u_dekode(string $teks): string
{
    $hasil = base64_decode(strtr($teks, '-_', '+/') . str_repeat('=', (4 - strlen($teks) % 4) % 4), true);
    return $hasil === false ? '' : $hasil;
}

function webpush_kunci_publik_pem(string $titik): string
{
    if (strlen($titik) !== 65 || $titik[0] !== "\x04") throw new InvalidArgumentException('Kunci publik P-256 tidak valid.');
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(WEBPUSH_DER_PUBLIK) . $titik), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function webpush_kunci_privat_pem(string $d, string $titik): string
{
    if (strlen($d) !== 32 || strlen($titik) !== 65) throw new InvalidArgumentException('Kunci privat P-256 tidak valid.');
    $der = hex2bin(WEBPUSH_DER_PRIVAT_A) . $d . hex2bin(WEBPUSH_DER_PRIVAT_B) . $titik;
    return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
}

/**
 * Pasangan kunci P-256 baru: ['kunci' => OpenSSLAsymmetricKey, 'privat' => 32 byte, 'publik' => 65 byte].
 * PHP Windows sering tidak menemukan openssl.cnf, jadi bila gagal dicoba lagi dengan openssl.cnf bawaan PHP.
 */
function webpush_kunci_baru(): array
{
    $opsi = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
    $kunci = openssl_pkey_new($opsi);
    if ($kunci === false) {
        foreach ([dirname(PHP_BINARY), dirname((string)php_ini_loaded_file())] as $dir) {
            $cnf = $dir . '/extras/ssl/openssl.cnf';
            if (is_file($cnf) && ($kunci = openssl_pkey_new($opsi + ['config' => $cnf])) !== false) break;
        }
    }
    while (openssl_error_string() !== false);
    if ($kunci === false) throw new RuntimeException('Kunci P-256 gagal dibuat (periksa konfigurasi OpenSSL).');
    $ec = openssl_pkey_get_details($kunci)['ec'];
    return ['kunci' => $kunci, 'privat' => str_pad($ec['d'], 32, "\0", STR_PAD_LEFT),
        'publik' => "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)];
}

/** Kunci VAPID dari env: ['publik' => 65 byte, 'privat' => 32 byte, 'subjek' => mailto:/https:] atau null. */
function webpush_vapid(): ?array
{
    $publik = webpush_b64u_dekode((string)getenv('WEBPUSH_VAPID_PUBLIC'));
    $privat = webpush_b64u_dekode((string)getenv('WEBPUSH_VAPID_PRIVATE'));
    $subjek = trim((string)getenv('WEBPUSH_SUBJECT'));
    if (strlen($publik) !== 65 || strlen($privat) !== 32 || !preg_match('#^(mailto:|https://)#', $subjek)) return null;
    return ['publik' => $publik, 'privat' => $privat, 'subjek' => $subjek];
}

function webpush_aktif(): bool
{
    return webpush_vapid() !== null && function_exists('curl_multi_init') && function_exists('openssl_pkey_derive');
}

/**
 * Endpoint langganan dibuat browser, tetapi server yang mengirim POST ke sana: hanya layanan push resmi yang diterima
 * (mencegah server dipakai menembak alamat lain/internal).
 */
function webpush_endpoint_sah(string $url): bool
{
    if (strlen($url) > 500) return false;
    $p = parse_url($url);
    if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass'])) return false;
    if (isset($p['port']) && (int)$p['port'] !== 443) return false;
    $host = strtolower((string)($p['host'] ?? ''));
    if (in_array($host, ['fcm.googleapis.com', 'updates.push.services.mozilla.com'], true)) return true;
    foreach (['.push.apple.com', '.notify.windows.com'] as $akhiran) {
        if (str_ends_with($host, $akhiran) && preg_match('/^[a-z0-9.-]+$/', $host) === 1) return true;
    }
    return false;
}

/**
 * Enkripsi payload untuk satu langganan (RFC 8291, satu record aes128gcm). $salt dan $kunciServer hanya diisi oleh uji
 * vektor; normalnya dibuat acak per pesan. $kunciServer = ['privat' => 32 byte, 'publik' => 65 byte].
 */
function webpush_enkripsi(string $p256dh, string $auth, string $payload, ?string $salt = null, ?array $kunciServer = null): string
{
    $uaPublik = webpush_b64u_dekode($p256dh);
    $rahasia = webpush_b64u_dekode($auth);
    if (strlen($uaPublik) !== 65 || strlen($rahasia) !== 16) throw new InvalidArgumentException('Kunci langganan tidak valid.');
    if (strlen($payload) > 3000) throw new InvalidArgumentException('Payload terlalu panjang.');
    $salt ??= random_bytes(16);

    if ($kunciServer === null) {
        $efemeral = webpush_kunci_baru();
        $kunci = $efemeral['kunci'];
        $asPublik = $efemeral['publik'];
    } else {
        $asPublik = $kunciServer['publik'];
        $kunci = openssl_pkey_get_private(webpush_kunci_privat_pem($kunciServer['privat'], $asPublik));
    }
    $ecdh = openssl_pkey_derive(openssl_pkey_get_public(webpush_kunci_publik_pem($uaPublik)), $kunci, 32);
    if ($ecdh === false || strlen($ecdh) !== 32) throw new RuntimeException('ECDH gagal.');

    $ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\0" . $uaPublik . $asPublik, $rahasia);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $tag = '';
    $sandi = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($sandi === false) throw new RuntimeException('Enkripsi gagal.');
    return $salt . pack('N', 4096) . chr(65) . $asPublik . $sandi . $tag;
}

// Tanda tangan OpenSSL berformat DER; JWT ES256 memakai r||s mentah 64 byte.
function webpush_der_ke_mentah(string $der): string
{
    $pos = 2;
    if (ord($der[1]) & 0x80) $pos += ord($der[1]) & 0x7f;
    $hasil = '';
    for ($i = 0; $i < 2; $i++) {
        $panjang = ord($der[$pos + 1]);
        $angka = ltrim(substr($der, $pos + 2, $panjang), "\0");
        $hasil .= str_pad($angka, 32, "\0", STR_PAD_LEFT);
        $pos += 2 + $panjang;
    }
    return $hasil;
}

/** Header Authorization VAPID untuk satu endpoint (aud = origin layanan push). */
function webpush_vapid_header(string $endpoint, array $vapid, ?int $sekarang = null): string
{
    $p = parse_url($endpoint);
    $klaim = ['aud' => $p['scheme'] . '://' . $p['host'], 'exp' => ($sekarang ?? time()) + 43200, 'sub' => $vapid['subjek']];
    $data = webpush_b64u('{"typ":"JWT","alg":"ES256"}') . '.' . webpush_b64u(json_encode($klaim, JSON_UNESCAPED_SLASHES));
    $der = '';
    if (!openssl_sign($data, $der, webpush_kunci_privat_pem($vapid['privat'], $vapid['publik']), OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Tanda tangan VAPID gagal.');
    }
    return 'vapid t=' . $data . '.' . webpush_b64u(webpush_der_ke_mentah($der)) . ', k=' . webpush_b64u($vapid['publik']);
}

/**
 * Kirim satu pesan ke semua perangkat milik user. $pesan = ['title','body','url','tag'].
 * $pengirim (uji): fn(array $permintaan): array kode HTTP per indeks; default curl_multi (connect 3 dtk, total 5 dtk).
 * Langganan yang dijawab 404/410 (sudah dicabut browser) dihapus. Mengembalikan jumlah yang terkirim.
 */
function webpush_kirim_ke_user(mysqli $db, int $userId, array $pesan, ?callable $pengirim = null): int
{
    $vapid = webpush_vapid();
    if ($vapid === null || $userId <= 0) return 0;
    $stmt = $db->prepare('SELECT id, endpoint, p256dh, auth FROM tb_push_langganan WHERE user_id = ? ORDER BY id DESC LIMIT ' . WEBPUSH_MAKS_LANGGANAN);
    if (!$stmt) return 0;
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $langganan = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $payload = json_encode($pesan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $permintaan = [];
    foreach ($langganan as $l) {
        if (!webpush_endpoint_sah((string)$l['endpoint'])) continue;
        try {
            $permintaan[] = ['id' => (int)$l['id'], 'endpoint' => (string)$l['endpoint'],
                'body' => webpush_enkripsi((string)$l['p256dh'], (string)$l['auth'], (string)$payload),
                'headers' => ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: ' . WEBPUSH_TTL,
                    'Urgency: high', 'Authorization: ' . webpush_vapid_header((string)$l['endpoint'], $vapid)]];
        } catch (Throwable $e) {
            error_log('WEBPUSH siapkan gagal (langganan ' . (int)$l['id'] . '): ' . $e->getMessage());
        }
    }
    if (!$permintaan) return 0;

    $kode = ($pengirim ?? 'webpush_kirim_curl')($permintaan);
    $terkirim = 0;
    foreach ($permintaan as $i => $p) {
        $k = (int)($kode[$i] ?? 0);
        if ($k >= 200 && $k < 300) {
            $terkirim++;
        } elseif ($k === 404 || $k === 410) {
            error_log('WEBPUSH langganan ' . $p['id'] . ' dihapus: HTTP ' . $k . ' dari ' . (string)parse_url($p['endpoint'], PHP_URL_HOST));
            $hapus = $db->prepare('DELETE FROM tb_push_langganan WHERE id = ?');
            $hapus->bind_param('i', $p['id']);
            $hapus->execute();
            $hapus->close();
        } else {
            error_log('WEBPUSH kirim gagal: HTTP ' . $k . ' ke ' . (string)parse_url($p['endpoint'], PHP_URL_HOST));
        }
    }
    return $terkirim;
}

function webpush_kirim_curl(array $permintaan): array
{
    $multi = curl_multi_init();
    $handle = [];
    foreach ($permintaan as $i => $p) {
        $ch = curl_init($p['endpoint']);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $p['body'], CURLOPT_HTTPHEADER => $p['headers'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
        curl_multi_add_handle($multi, $ch);
        $handle[$i] = $ch;
    }
    $hasil = [];
    do {
        $status = curl_multi_exec($multi, $aktif);
        if ($aktif) curl_multi_select($multi, 1.0);
        while (($info = curl_multi_info_read($multi)) !== false) $hasil[spl_object_id($info['handle'])] = (int)$info['result'];
    } while ($aktif && $status === CURLM_OK);
    $kode = [];
    foreach ($handle as $i => $ch) {
        $kode[$i] = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        // Tanpa jawaban HTTP (jaringan/SSL/DNS/batas waktu): catat galat curl beserta PHP yang dipakai web server.
        $errno = $hasil[spl_object_id($ch)] ?? 0;
        if ($kode[$i] === 0) {
            error_log(sprintf('WEBPUSH koneksi gagal ke %s: curl %d %s (%.1f dtk) | PHP %s, ini %s, curl.cainfo=%s',
                (string)parse_url($permintaan[$i]['endpoint'], PHP_URL_HOST), $errno, curl_strerror($errno),
                (float)curl_getinfo($ch, CURLINFO_TOTAL_TIME), PHP_VERSION, (string)php_ini_loaded_file(), ini_get('curl.cainfo') ?: '(kosong)'));
        }
        curl_multi_remove_handle($multi, $ch);
    }
    curl_multi_close($multi);
    return $kode;
}

// Pemohon umum: role user tanpa penugasan KUA/Puskesmas/RS (aturan yang sama dengan service_hours_session_restricted).
function webpush_pemohon_umum(mysqli $db, int $userId): bool
{
    $stmt = $db->prepare("SELECT 1 FROM tb_users WHERE id = ? AND role = 'user'
        AND COALESCE(id_kua, 0) = 0 AND COALESCE(id_puskes, 0) = 0 AND COALESCE(id_rs, 0) = 0 LIMIT 1");
    if (!$stmt) return false;
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $ada = $stmt->get_result()->num_rows === 1;
    $stmt->close();
    return $ada;
}
