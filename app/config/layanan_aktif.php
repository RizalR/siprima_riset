<?php
// Admin -> Aktivasi Layanan: sakelar PENGAJUAN BARU per pintu sampai sub-jenis. Lihat, edit, ajukan ulang,
// dan pemrosesan operator tidak membaca sakelar ini. Nilai disimpan di tb_layanan_aktif (migrasi
// sql/20261024_layanan_aktif.sql) sebagai {"pintu.layanan": bool, "pintu.layanan.sub": bool}; kunci yang
// tidak ada berarti aktif. Ini bukan kontrol keamanan: bila tabel belum ada atau tidak terbaca, semua
// layanan dianggap aktif agar migrasi yang tertunda tidak mematikan seluruh pelayanan.

// Sumber kebenaran tunggal. Kunci sub sama dengan nilai `jenis` yang dinormalisasi halaman pengajuan
// (siprima_kk_kategori_options, siprima_akta_kelahiran_jenis_options, siprima_cetak_ktp_jenis_options).
function layanan_aktif_catalog(): array
{
    $kk = ['label' => 'Kartu Keluarga', 'sub' => [
        'kk_baru' => 'KK Baru', 'kk_hilang' => 'KK Hilang, Rusak, atau Pembaruan TTE',
        'cetak_biodata' => 'Cetak Biodata', 'perubahan_data' => 'Perubahan Data KK']];
    $akta = ['label' => 'Akta Kelahiran', 'sub' => [
        'baru_belum_nik' => 'Bayi Baru Lahir (Belum Ber-NIK)', 'baru_sudah_nik' => 'Sudah Ber-NIK, Belum Berakta',
        'hilang' => 'Akta Kelahiran Hilang', 'pembaruan' => 'Pembaruan Akta (TTE Barcode)']];
    $pindah = ['label' => 'Pindah Alamat'];
    $pindahMasuk = ['label' => 'Pindah Masuk (Asal Luar Kab. Gorontalo)'];
    $kematian = ['label' => 'Akta Kematian'];
    $konsultasi = ['label' => 'Konsultasi Data'];
    $sipMantap = ['label' => 'SIP MANTAP (Masyarakat Rentan)'];
    return [
        'umum' => ['label' => 'Pemohon Umum (LINE)', 'ajukan' => 'ajukan_permohonan.php', 'layanan' => [
            'lapor_peristiwa' => ['label' => 'Laporkan Peristiwa (Petugas Dasawisma)'],
            'kk' => $kk,
            'cetak_ktp' => ['label' => 'Cetak KTP-el', 'sub' => ['milik_sendiri' => 'KTP-el Milik Sendiri', 'milik_orang_lain' => 'KTP-el Milik Orang Lain']],
            'kia' => ['label' => 'Kartu Identitas Anak (KIA)'],
            'pindah_alamat' => $pindah,
            'pindah_online' => $pindahMasuk,
            'akta_kelahiran' => $akta,
            'akta_kematian' => $kematian,
            'konsultasi_data' => $konsultasi,
            'sip_mantap' => $sipMantap,
            'whistleblowing' => ['label' => 'Whistleblowing (aduan baru)'],
        ]],
        // Petugas desa tidak membuat laporan peristiwa (halamannya memproses laporan warga) dan Cetak KTP-el
        // selalu milik orang lain, sehingga keduanya tanpa sub-jenis.
        'add' => ['label' => 'Petugas Desa (ADD)', 'ajukan' => 'petugas_desa_ajukan_permohonan.php', 'layanan' => [
            'kk' => $kk,
            'cetak_ktp' => ['label' => 'Cetak KTP-el (Milik Orang Lain)'],
            'kia' => ['label' => 'Kartu Identitas Anak (KIA)'],
            'pindah_alamat' => $pindah,
            'pindah_online' => $pindahMasuk,
            'akta_kelahiran' => $akta,
            'akta_kematian' => $kematian,
            'konsultasi_data' => $konsultasi,
            'sip_mantap' => $sipMantap,
        ]],
        'kua' => ['label' => 'KUA', 'ajukan' => 'kua_ajukan_permohonan.php', 'layanan' => [
            'kk' => ['label' => 'Kartu Keluarga Pasutri'],
        ]],
        'ahlak' => ['label' => 'AHLAK (Puskesmas)', 'ajukan' => 'ahlak_ajukan_permohonan.php', 'layanan' => [
            'akta_kelahiran' => ['label' => 'Akta Kelahiran'],
        ]],
        'rs' => ['label' => 'ST SEHATI (Rumah Sakit)', 'ajukan' => 'rs_ajukan_permohonan.php', 'layanan' => [
            'akta_kelahiran' => ['label' => 'Akta Kelahiran'],
            'akta_kematian' => $kematian,
        ]],
    ];
}

// Semua kunci sakelar => label lengkap, berurutan sesuai katalog.
function layanan_aktif_keys(): array
{
    $keys = [];
    foreach (layanan_aktif_catalog() as $pintu => $p) {
        foreach ($p['layanan'] as $layanan => $l) {
            $keys["$pintu.$layanan"] = $p['label'] . ' - ' . $l['label'];
            foreach ($l['sub'] ?? [] as $sub => $label) $keys["$pintu.$layanan.$sub"] = $p['label'] . ' - ' . $l['label'] . ' - ' . $label;
        }
    }
    return $keys;
}

// Peta lengkap kunci katalog => bool. Kunci asing dibuang; hanya nilai false yang menonaktifkan.
function layanan_aktif_lengkapi(array $raw): array
{
    $out = [];
    foreach (array_keys(layanan_aktif_keys()) as $key) $out[$key] = ($raw[$key] ?? true) !== false;
    return $out;
}

function layanan_aktif_db(): mysqli
{
    static $db;
    if ($db instanceof mysqli) return $db;
    require_once __DIR__ . '/env_loader.php';
    if (!loadEnv(__DIR__ . '/.env')) throw new RuntimeException('Konfigurasi database tidak tersedia.');
    $db = new mysqli((string)env('DB_HOST', 'localhost'), (string)env('DB_USER', 'root'), (string)env('DB_PASS', ''), (string)env('DB_NAME'), (int)env('DB_PORT', 3306));
    if ($db->connect_errno || !$db->set_charset('utf8mb4')) throw new RuntimeException('Database pengaturan tidak tersedia.');
    return $db;
}

function layanan_aktif_settings(): array
{
    static $settings;
    if ($settings !== null) return $settings;
    try {
        $result = layanan_aktif_db()->query('SELECT payload FROM tb_layanan_aktif WHERE id=1');
        if (!$result || !($row = $result->fetch_assoc())) throw new RuntimeException('Pengaturan belum tersedia.');
        $raw = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
        $settings = layanan_aktif_lengkapi(is_array($raw) ? $raw : []);
    } catch (Throwable $e) {
        error_log('Layanan aktif settings could not be loaded; all services treated as active.');
        $settings = layanan_aktif_lengkapi([]);
    }
    return $settings;
}

// Tanpa $sub: layanan dapat diajukan bila induk aktif dan (tidak punya sub atau minimal satu sub aktif) -
// dipakai untuk kartu induk. Dengan $sub: induk dan sub itu harus aktif. Pintu/layanan/sub di luar katalog
// tidak punya sakelar sehingga selalu aktif. $settings hanya untuk pengujian.
function layanan_aktif_is(string $pintu, string $layanan, ?string $sub = null, ?array $settings = null): bool
{
    $meta = layanan_aktif_catalog()[$pintu]['layanan'][$layanan] ?? null;
    if ($meta === null) return true;
    $settings = $settings ?? layanan_aktif_settings();
    $base = "$pintu.$layanan";
    if (($settings[$base] ?? true) === false) return false;
    $subs = array_keys($meta['sub'] ?? []);
    if ($sub !== null) return !in_array($sub, $subs, true) || ($settings["$base.$sub"] ?? true) !== false;
    if (!$subs) return true;
    foreach ($subs as $s) if (($settings["$base.$s"] ?? true) !== false) return true;
    return false;
}

// Status kartu induk setiap layanan satu pintu, untuk halaman Ajukan Permohonan.
function layanan_aktif_pintu(string $pintu): array
{
    $out = [];
    foreach (array_keys(layanan_aktif_catalog()[$pintu]['layanan'] ?? []) as $layanan) $out[$layanan] = layanan_aktif_is($pintu, $layanan);
    return $out;
}

// Dipanggil di atas setiap entry point PENGAJUAN BARU (GET dan POST), sejajar service_hours_guard_submission().
function layanan_aktif_guard(string $pintu, string $layanan, ?string $sub = null): void
{
    if (layanan_aktif_is($pintu, $layanan, $sub)) return;
    $p = layanan_aktif_catalog()[$pintu];
    $subLabel = $sub !== null ? ($p['layanan'][$layanan]['sub'][$sub] ?? null) : null;
    $label = $p['layanan'][$layanan]['label'] . ($subLabel !== null ? ' - ' . $subLabel : '');
    $message = 'Layanan ' . $label . ' sementara tidak tersedia untuk pengajuan baru. Permohonan yang sudah diajukan tetap dapat dilihat dan diperbaiki.';
    http_response_code(403);
    if (stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
        || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'code' => 'service_disabled', 'message' => $message]);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Layanan sementara tidak tersedia</title><body style="font-family:system-ui;background:#f1f5f9;padding:24px">'
            . '<main style="max-width:680px;margin:40px auto;background:white;padding:28px;border-radius:16px">'
            . '<h1>Layanan sementara tidak tersedia</h1><p style="line-height:1.7">'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p><a href="' . htmlspecialchars($p['ajukan'], ENT_QUOTES, 'UTF-8')
            . '" style="display:inline-block;min-height:44px;line-height:44px">Kembali ke Ajukan Permohonan</a></main></body></html>';
    }
    exit;
}

// Kartu layanan. Aktif: <a href> seperti sebelumnya. Nonaktif: <div> bukan tautan (tidak dapat diklik dan tidak
// disentuh service-availability.js yang hanya memproses a[href]) + label; gaya di assets/css/layanan-aktif.css.
function layanan_aktif_kartu_buka(bool $aktif, string $href, string $class = 'service-card', string $style = 'text-decoration: none; color: inherit;'): string
{
    $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $styleAttr = $style === '' ? '' : ' style="' . $e($style) . '"';
    return $aktif
        ? '<a href="' . $e($href) . '" class="' . $e($class) . '"' . $styleAttr . '>'
        : '<div class="' . $e($class) . ' is-disabled" aria-disabled="true"' . $styleAttr . '>';
}

function layanan_aktif_kartu_tutup(bool $aktif): string
{
    return $aktif ? '</a>' : '<span class="layanan-nonaktif-label">Sementara tidak tersedia</span></div>';
}
