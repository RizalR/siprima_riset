<?php
// Shared by browser and mobile. Nilai diatur dari Admin -> Manajemen Formulir Digital
// (tabel tb_document_features). Daftar di bawah dipakai sebagai cadangan ketika tabel
// pengaturan belum dimigrasi atau tidak dapat dibaca, sehingga perilaku aplikasi tidak berubah.
function document_features_defaults(): array
{
    return [
        // Fitur dokumen hasil operator dibiarkan nonaktif seperti konfigurasi sebelumnya.
        'dokumen_hasil' => false,
        // Pilot browser Kartu Keluarga. Catatan konfigurasi lama: app/Api/Catalog.php only()
        // menolak kunci tak dikenal dengan 422, sehingga permohonan KK yang dibuat lewat web
        // bisa tidak dapat diperbaiki dari aplikasi Android sampai field per-anggota diterima.
        'formulir_f101' => true,
        // Pilot F-2.01 kelahiran. Juga berlaku untuk aplikasi Android (app/Api/Catalog.php).
        'formulir_f201_kelahiran' => true,
        // Pilot browser F-2.01 kematian. Catalog.php sudah mewajibkan nama/nik saksi 1 dan 2
        // untuk layanan 'kematian' di mobile, sehingga aturan web selaras dengan mobile.
        'formulir_f201_kematian' => true,
        // Jalur petugas desa (ADD) diatur terpisah dan nonaktif sampai admin menyalakannya.
        'formulir_f101_add' => false,
        'formulir_f201_kelahiran_add' => false,
        'formulir_f201_kematian_add' => false,
        // Pintu instansi (KUA, AHLAK/Puskesmas, ST SEHATI/RS) juga diatur terpisah dan nonaktif.
        'formulir_f101_kua' => false,
        'formulir_f201_kelahiran_ahlak' => false,
        'formulir_f201_kelahiran_rs' => false,
        'formulir_f201_kematian_rs' => false,
    ];
}

// Metadata untuk halaman admin: label, cakupan, dan peringatan yang perlu dibaca sebelum diubah.
function document_features_catalog(): array
{
    return [
        'dokumen_hasil' => [
            'constant' => 'DOKUMEN_HASIL_ENABLED',
            'label' => 'Dokumen hasil dari operator',
            'scope' => 'Web dan aplikasi Android',
            'description' => 'Operator dapat mengunggah dokumen hasil, dan pemohon dapat mengunduhnya dari riwayat permohonan.',
            'caution' => 'Memengaruhi aplikasi Android: endpoint dokumen hasil pada API menolak akses dengan 404 selama fitur nonaktif.',
        ],
        'formulir_f101' => [
            'constant' => 'FORMULIR_F101_AUTO_ENABLED',
            'label' => 'Formulir F-1.01 otomatis (Kartu Keluarga)',
            'scope' => 'Web pemohon umum (LINE)',
            'description' => 'ST PRIMA menyusun sendiri formulir F-1.01 dari data yang diisi pemohon, menggantikan unggahan formulir tulis tangan.',
            'caution' => 'Jika dinonaktifkan, pemohon web kembali diwajibkan mengunggah berkas formulir. Pemohon aplikasi Android memang selalu mengunggah manual.',
        ],
        'formulir_f201_kelahiran' => [
            'constant' => 'FORMULIR_F201_AUTO_ENABLED',
            'label' => 'Formulir F-2.01 otomatis (Akta Kelahiran)',
            'scope' => 'Web dan aplikasi Android pemohon umum (LINE)',
            'description' => 'ST PRIMA menyusun sendiri formulir F-2.01 kelahiran beserta pratinjaunya, menggantikan unggahan formulir tulis tangan.',
            'caution' => 'Jika dinonaktifkan, halaman pratinjau formulir ditutup dan unggahan formulir kembali menjadi dokumen wajib, juga di aplikasi Android.',
        ],
        'formulir_f201_kematian' => [
            'constant' => 'FORMULIR_F201_KEMATIAN_AUTO_ENABLED',
            'label' => 'Formulir F-2.01 otomatis (Akta Kematian)',
            'scope' => 'Web dan aplikasi Android pemohon umum (LINE)',
            'description' => 'ST PRIMA menyusun sendiri formulir F-2.01 kematian, termasuk data dua saksi, menggantikan unggahan formulir tulis tangan.',
            'caution' => 'Jika dinonaktifkan, halaman pratinjau formulir kematian ditutup dan unggahan formulir kembali menjadi dokumen wajib, juga di aplikasi Android.',
        ],
        'formulir_f101_add' => [
            'constant' => 'FORMULIR_F101_ADD_AUTO_ENABLED',
            'label' => 'Formulir F-1.01 otomatis (Kartu Keluarga) — Petugas Desa',
            'scope' => 'Web petugas desa (ADD)',
            'description' => 'Petugas desa tidak lagi mengunggah formulir F-1.01; ST PRIMA menyusunnya dari isian dan tanda tangan petugas.',
            'caution' => 'Terpisah dari sakelar pemohon umum. Jika dinonaktifkan, petugas desa kembali wajib mengunggah formulir F-1.01.',
        ],
        'formulir_f201_kelahiran_add' => [
            'constant' => 'FORMULIR_F201_ADD_AUTO_ENABLED',
            'label' => 'Formulir F-2.01 otomatis (Akta Kelahiran) — Petugas Desa',
            'scope' => 'Web dan aplikasi Android petugas desa (ADD)',
            'description' => 'Petugas desa tidak lagi mengunggah formulir F-2.01 kelahiran; ST PRIMA menyusunnya dari isian dan tanda tangan petugas.',
            'caution' => 'Terpisah dari sakelar pemohon umum. Jika dinonaktifkan, petugas desa kembali wajib mengunggah formulir F-2.01 kelahiran.',
        ],
        'formulir_f201_kematian_add' => [
            'constant' => 'FORMULIR_F201_KEMATIAN_ADD_AUTO_ENABLED',
            'label' => 'Formulir F-2.01 otomatis (Akta Kematian) — Petugas Desa',
            'scope' => 'Web dan aplikasi Android petugas desa (ADD)',
            'description' => 'Petugas desa tidak lagi mengunggah formulir F-2.01 kematian; ST PRIMA menyusunnya dari isian dan tanda tangan petugas.',
            'caution' => 'Terpisah dari sakelar pemohon umum. Jika dinonaktifkan, petugas desa kembali wajib mengunggah formulir F-2.01 kematian.',
        ],
        'formulir_f101_kua' => [
            'constant' => 'FORMULIR_F101_KUA_AUTO_ENABLED',
            'label' => 'Formulir F-1.01 otomatis (Kartu Keluarga Pasutri) — KUA',
            'scope' => 'Web KUA',
            'description' => 'Petugas KUA tidak lagi mengunggah formulir F-1.01 halaman 1 dan 2; ST PRIMA menyusunnya dari isian dan tanda tangan petugas.',
            'caution' => 'Terpisah dari sakelar lain. Jika dinonaktifkan, petugas KUA kembali wajib mengunggah formulir F-1.01 halaman 1 dan 2.',
        ],
        'formulir_f201_kelahiran_ahlak' => [
            'constant' => 'FORMULIR_F201_AHLAK_AUTO_ENABLED',
            'label' => 'Formulir F-2.01 otomatis (Akta Kelahiran) — AHLAK',
            'scope' => 'Web Puskesmas (AHLAK)',
            'description' => 'Petugas Puskesmas tidak lagi mengunggah formulir F-2.01 kelahiran; ST PRIMA menyusunnya dari isian dan tanda tangan petugas.',
            'caution' => 'Terpisah dari sakelar lain. Jika dinonaktifkan, petugas Puskesmas kembali wajib mengunggah formulir F-2.01 kelahiran.',
        ],
        'formulir_f201_kelahiran_rs' => [
            'constant' => 'FORMULIR_F201_RS_AUTO_ENABLED',
            'label' => 'Formulir F-2.01 otomatis (Akta Kelahiran) — ST SEHATI',
            'scope' => 'Web Rumah Sakit (ST SEHATI)',
            'description' => 'Petugas rumah sakit tidak lagi mengunggah formulir F-2.01 kelahiran; ST PRIMA menyusunnya dari isian dan tanda tangan petugas.',
            'caution' => 'Terpisah dari sakelar lain. Jika dinonaktifkan, petugas rumah sakit kembali wajib mengunggah formulir F-2.01 kelahiran.',
        ],
        'formulir_f201_kematian_rs' => [
            'constant' => 'FORMULIR_F201_KEMATIAN_RS_AUTO_ENABLED',
            'label' => 'Formulir F-2.01 otomatis (Akta Kematian) — ST SEHATI',
            'scope' => 'Web Rumah Sakit (ST SEHATI)',
            'description' => 'Petugas rumah sakit tidak lagi mengunggah formulir F-2.01 kematian; ST PRIMA menyusunnya dari isian dan tanda tangan petugas.',
            'caution' => 'Terpisah dari sakelar lain. Jika dinonaktifkan, petugas rumah sakit kembali wajib mengunggah formulir F-2.01 kematian.',
        ],
    ];
}

// Sakelar formulir mana yang berlaku untuk sesi saat ini. Dipakai endpoint pratinjau bersama di
// public/user yang dipanggil oleh semua pintu. Urutan cek mengikuti middleware tiap pintu:
// akun KUA/Puskesmas/RS ber-role 'user' dan dibedakan lewat id instansi di sesi.
// $jenis: 'f101' | 'f201_kelahiran' | 'f201_kematian'.
function document_features_formulir_aktif(string $jenis): bool
{
    $pintu = 'umum';
    if (($_SESSION['role'] ?? '') === 'petugas_desa') $pintu = 'add';
    elseif (!empty($_SESSION['id_kua'])) $pintu = 'kua';
    elseif (!empty($_SESSION['id_puskes'])) $pintu = 'ahlak';
    elseif (!empty($_SESSION['id_rs'])) $pintu = 'rs';

    $peta = [
        'f101' => ['umum' => 'formulir_f101', 'add' => 'formulir_f101_add', 'kua' => 'formulir_f101_kua'],
        'f201_kelahiran' => ['umum' => 'formulir_f201_kelahiran', 'add' => 'formulir_f201_kelahiran_add',
            'ahlak' => 'formulir_f201_kelahiran_ahlak', 'rs' => 'formulir_f201_kelahiran_rs'],
        'f201_kematian' => ['umum' => 'formulir_f201_kematian', 'add' => 'formulir_f201_kematian_add',
            'rs' => 'formulir_f201_kematian_rs'],
    ];
    // Pintu yang tidak melayani formulir ini tidak pernah mendapat pratinjau.
    $kunci = $peta[$jenis][$pintu] ?? null;
    if ($kunci === null) return false;
    return (bool)constant(document_features_catalog()[$kunci]['constant']);
}

// Payload yang tersimpan sebelum suatu sakelar ditambahkan belum memuat kuncinya. Kunci yang hilang
// diisi nilai cadangan agar pengaturan lain yang sudah diubah admin tetap terbaca; kunci asing dan
// nilai non-boolean tetap ditolak oleh document_features_validate().
function document_features_lengkapi(array $settings): array
{
    return array_merge(array_diff_key(document_features_defaults(), $settings), $settings);
}

function document_features_db(): mysqli
{
    static $db;
    if ($db instanceof mysqli) return $db;
    require_once __DIR__ . '/env_loader.php';
    if (!loadEnv(__DIR__ . '/.env')) throw new RuntimeException('Konfigurasi database tidak tersedia.');
    $db = new mysqli((string)env('DB_HOST', 'localhost'), (string)env('DB_USER', 'root'), (string)env('DB_PASS', ''), (string)env('DB_NAME'), (int)env('DB_PORT', 3306));
    if ($db->connect_errno || !$db->set_charset('utf8mb4')) throw new RuntimeException('Database pengaturan tidak tersedia.');
    return $db;
}

function document_features_validate(array $settings): void
{
    foreach (array_keys(document_features_defaults()) as $key) {
        if (!array_key_exists($key, $settings) || !is_bool($settings[$key])) {
            throw new InvalidArgumentException('Pengaturan fitur tidak valid: ' . $key . '.');
        }
    }
    if (array_diff(array_keys($settings), array_keys(document_features_defaults()))) {
        throw new InvalidArgumentException('Pengaturan fitur memuat kunci yang tidak dikenal.');
    }
}

function document_features_settings(): array
{
    static $settings;
    if ($settings !== null) return $settings;
    try {
        $result = document_features_db()->query('SELECT payload FROM tb_document_features WHERE id=1');
        if (!$result || !($row = $result->fetch_assoc())) throw new RuntimeException('Pengaturan belum tersedia.');
        $settings = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
        $settings = document_features_lengkapi(is_array($settings) ? $settings : []);
        document_features_validate($settings);
    } catch (Throwable $e) {
        error_log('Document feature settings could not be loaded.');
        $settings = document_features_defaults();
        $settings['unavailable'] = true;
    }
    return $settings;
}

// Nama konstanta dipertahankan agar seluruh halaman pemohon dan app/Api tidak perlu diubah.
foreach (document_features_catalog() as $documentFeatureKey => $documentFeatureMeta) {
    if (!defined($documentFeatureMeta['constant'])) {
        define($documentFeatureMeta['constant'], (bool)document_features_settings()[$documentFeatureKey]);
    }
}
unset($documentFeatureKey, $documentFeatureMeta);
