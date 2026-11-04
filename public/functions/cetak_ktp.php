<?php
declare(strict_types=1);

// Layanan Cetak KTP-el (tabel tb_cetak_ktp). Dua jenis: KTP-el milik sendiri dan milik orang lain
// (diwakilkan: pemohon umum wajib Surat Kuasa F-1.07 bermaterai, Petugas Desa tanpa surat kuasa).
// Pemohon umum yang memilih "milik sendiri" boleh menambah anggota yang masih satu KK (kolom satu_kk):
// tanpa surat kuasa, tetapi wajib foto KK.
// Satu pengajuan boleh untuk beberapa orang (daftar_pemilik); KTP/Suket hilang dan selfie diminta
// per orang. Hasil berupa kartu fisik, sehingga status "selesai" berarti KTP-el siap diambil.

const CETAK_KTP_JENIS_DEFAULT = 'milik_sendiri';
const CETAK_KTP_LABEL_LAYANAN = 'Cetak KTP-el';
const CETAK_KTP_LABEL_SELESAI = 'Selesai – KTP-el siap diambil';
const CETAK_KTP_LABEL_DITERIMA = 'Selesai – KTP-el sudah diterima';
const CETAK_KTP_MAKS_PEMILIK = 5;

function siprima_cetak_ktp_jenis_options(): array
{
    return [
        'milik_sendiri' => 'KTP-el Milik Sendiri',
        'milik_orang_lain' => 'KTP-el Milik Orang Lain',
    ];
}

// Alasan cetak per pemilik. Disimpan di daftar_pemilik (JSON); pengajuan lama tidak punya kunci ini.
function siprima_cetak_ktp_alasan_options(): array
{
    return [
        'baru' => 'Baru',
        'hilang' => 'Hilang',
        'perubahan_elemen' => 'Perubahan elemen data',
        'rusak' => 'Rusak',
        'lainnya' => 'Lainnya',
    ];
}

function siprima_cetak_ktp_alasan_label(?string $alasan): string
{
    return siprima_cetak_ktp_alasan_options()[(string)$alasan] ?? '-';
}

// Pemilik KTP-el baru belum punya KTP-el/suket: berkasnya diganti Kartu Keluarga / suket hilang KK.
function siprima_cetak_ktp_untuk_baru(array $perOrang): array
{
    $hasil = [];
    foreach ($perOrang as $type => $label) {
        if ($type === 'ktp_suket_hilang') $hasil['kk_suket_baru'] = 'Foto Kartu Keluarga / Surat Keterangan Hilang KK';
        elseif ($type === 'foto_selfie') $hasil[$type] = 'Foto Selfie Memegang KK / Surat Keterangan Hilang KK';
        elseif ($type === 'selfie_ktp_petugas') $hasil[$type] = 'Foto Selfie Petugas Desa bersama Pemilik KTP-el yang Memegang KK / Surat Keterangan Hilang KK';
        else $hasil[$type] = $label;
    }
    return $hasil;
}

// Nilai dari URL/POST/DB tidak pernah dipercaya: apa pun di luar daftar dikembalikan ke default.
function siprima_cetak_ktp_jenis_normalize($raw): string
{
    $raw = is_string($raw) ? trim($raw) : '';
    return isset(siprima_cetak_ktp_jenis_options()[$raw]) ? $raw : CETAK_KTP_JENIS_DEFAULT;
}

function siprima_cetak_ktp_jenis_label(?string $jenis, bool $satuKk = false): string
{
    $jenis = siprima_cetak_ktp_jenis_normalize($jenis);
    $label = siprima_cetak_ktp_jenis_options()[$jenis];
    return $satuKk ? $label . ' (Anggota 1 KK)' : $label;
}

// Berkas yang diminta untuk SETIAP pemilik KTP-el. Mode milik sendiri + anggota 1 KK ($satuKk) tidak
// meminta selfie per anggota: satu selfie pemohon cukup di Dokumen Bersama (selfie_pemohon_kk).
// Milik orang lain: tiap pemilik punya surat kuasa sendiri + selfie pemohon bersama pemilik memegang surat kuasa. Petugas desa ($pintu 'add')
// tanpa surat kuasa: KTP/Suket + selfie petugas bersama pemilik. Tanpa argumen = daftar milik sendiri (default kartu pemilik).
function siprima_cetak_ktp_dokumen_per_orang(string $jenis = '', bool $satuKk = false, string $pintu = 'line', string $alasan = ''): array
{
    $label = siprima_cetak_ktp_dokumen_per_orang_semua();
    if ($jenis !== '' && siprima_cetak_ktp_jenis_normalize($jenis) === 'milik_orang_lain') {
        // Masih 1 KK dengan pemohon: tanpa surat kuasa; foto KK dan foto pemohon ada di Dokumen Bersama.
        if ($satuKk) {
            $satu = ['ktp_suket_hilang' => $label['ktp_suket_hilang']];
            return $alasan === 'baru' ? siprima_cetak_ktp_untuk_baru($satu) : $satu;
        }
        $kuasa = $pintu === 'add'
            ? ['ktp_suket_hilang' => $label['ktp_suket_hilang'], 'selfie_ktp_petugas' => $label['selfie_ktp_petugas']]
            : ['ktp_suket_hilang' => $label['ktp_suket_hilang'], 'surat_kuasa_f107' => $label['surat_kuasa_f107'], 'selfie_kuasa_pemohon' => $label['selfie_kuasa_pemohon']];
        return $alasan === 'baru' ? siprima_cetak_ktp_untuk_baru($kuasa) : $kuasa;
    }
    $semua = ['ktp_suket_hilang' => $label['ktp_suket_hilang'], 'foto_selfie' => $label['foto_selfie']];
    if ($satuKk && siprima_cetak_ktp_jenis_normalize($jenis) === 'milik_sendiri') unset($semua['foto_selfie']);
    return $alasan === 'baru' ? siprima_cetak_ktp_untuk_baru($semua) : $semua;
}

// Semua tipe berkas per orang, termasuk dari pengajuan lama, untuk label dan normalisasi pemilik.
// surat_kuasa_f107 dulu berkas bersama (tanpa owner); kini per orang, sehingga berkas lama dianggap milik pemilik pertama.
function siprima_cetak_ktp_dokumen_per_orang_semua(): array
{
    return [
        'ktp_suket_hilang' => 'Foto KTP-el / Surat Keterangan Hilang KTP-el dari Polsek',
        'kk_suket_baru' => 'Foto Kartu Keluarga / Surat Keterangan Hilang KK',
        'foto_selfie' => 'Foto Selfie Memegang KTP-el / Surat Keterangan Hilang KTP-el',
        'surat_kuasa_f107' => 'Foto Surat Kuasa (F-1.07, ditandatangani di atas materai)',
        'selfie_kuasa_pemohon' => 'Foto Selfie Pemohon bersama Pemilik KTP-el Memegang Surat Kuasa',
        'selfie_kuasa_petugas' => 'Foto Selfie Pemohon KTP dan Petugas Desa Memegang Surat Kuasa',
        'selfie_ktp_petugas' => 'Foto Selfie Petugas Desa bersama Pemilik KTP-el yang Memegang KTP-el / Surat Keterangan Hilang KTP-el',
    ];
}

// Berkas yang cukup satu untuk seluruh pengajuan; hanya mode 1 KK (milik sendiri bersama anggota, atau
// mewakili anggota yang masih 1 KK dengan pemohon). Milik orang lain beda KK memakai surat kuasa per orang.
function siprima_cetak_ktp_dokumen_bersama(string $jenis, bool $satuKk = false): array
{
    $jenis = siprima_cetak_ktp_jenis_normalize($jenis);
    if ($jenis === 'milik_orang_lain') {
        return $satuKk ? [
            'foto_kk' => 'Foto Kartu Keluarga (bukti masih satu KK)',
            'selfie_pemohon_ktp' => 'Foto Pemohon Memegang KTP-el Pemohon / Surat Keterangan Hilang KTP-el',
        ] : [];
    }
    return $satuKk ? [
        'foto_kk' => 'Foto Kartu Keluarga (bukti masih satu KK)',
        'selfie_pemohon_kk' => 'Foto Selfie Pemohon Memegang KK / Surat Keterangan Hilang KTP-el',
    ] : [];
}

// Berkas fisik yang diperiksa operator di loket untuk pengajuan tanpa unggahan (kiosk kantor): aturan sama dengan
// form web, tanpa foto selfie karena pemohon hadir langsung. Foto pemohon memegang KTP-el (mode 1 KK milik orang
// lain) menjadi KTP-el pemohon itu sendiri. @return ['bersama' => [label], 'per_pemilik' => [i => [label]]]
function siprima_cetak_ktp_berkas_fisik(string $jenis, bool $satuKk, array $daftarPemilik): array
{
    $saring = static function (array $dokumen): array {
        $hasil = [];
        foreach ($dokumen as $type => $label) {
            if ($type === 'selfie_pemohon_ktp') $hasil[] = 'KTP-el Pemohon / Surat Keterangan Hilang KTP-el';
            elseif (!str_contains($type, 'selfie')) $hasil[] = preg_replace('/^Foto /u', '', $label);
        }
        return $hasil;
    };
    $perPemilik = [];
    foreach (array_values($daftarPemilik) as $i => $p) {
        $perPemilik[$i] = $saring(siprima_cetak_ktp_dokumen_per_orang($jenis, $satuKk, 'line', (string)($p['alasan'] ?? '')));
    }
    return ['bersama' => $saring(siprima_cetak_ktp_dokumen_bersama($jenis, $satuKk)), 'per_pemilik' => $perPemilik];
}

function siprima_cetak_ktp_dokumen_label(string $type): string
{
    $semua = siprima_cetak_ktp_dokumen_per_orang_semua() + siprima_cetak_ktp_dokumen_bersama('milik_sendiri', true)
        + siprima_cetak_ktp_dokumen_bersama('milik_orang_lain', true) + ['bukti_ktp_lama' => 'Foto KTP-el Lama yang Sudah Digunting'];
    return $semua[$type] ?? ($type === 'lainnya' ? 'Dokumen Pendukung' : ucwords(str_replace('_', ' ', $type)));
}

// Daftar pemilik dari baris DB; baris lama tanpa daftar_pemilik dianggap satu pemilik.
function siprima_cetak_ktp_daftar_dari_baris(array $row): array
{
    $daftar = json_decode((string)($row['daftar_pemilik'] ?? ''), true);
    if (is_array($daftar) && $daftar) {
        $hasil = [];
        foreach (array_values($daftar) as $p) {
            if (!is_array($p)) continue;
            $orang = ['nama' => (string)($p['nama'] ?? ''), 'nik' => (string)($p['nik'] ?? '')];
            if (isset($p['alasan'])) {
                $orang['alasan'] = isset(siprima_cetak_ktp_alasan_options()[(string)$p['alasan']]) ? (string)$p['alasan'] : '';
                $orang['ganti_foto'] = empty($p['ganti_foto']) ? 0 : 1;
            }
            $hasil[] = $orang;
        }
        if ($hasil) return $hasil;
    }
    return [['nama' => (string)($row['nama_pemilik'] ?? ''), 'nik' => (string)($row['nik_pemilik'] ?? '')]];
}

// Teks daftar pemilik untuk detail/laporan: "1. Nama (NIK: ...)" lalu alasan cetak dan pilihan ganti foto di baris sendiri.
function siprima_cetak_ktp_pemilik_teks(array $row): string
{
    $baris = [];
    foreach (siprima_cetak_ktp_daftar_dari_baris($row) as $i => $p) {
        $ket = ($p['alasan'] ?? '') === '' ? '' : "\nAlasan cetak: " . siprima_cetak_ktp_alasan_label($p['alasan'])
            . "\nGanti foto: " . (!empty($p['ganti_foto']) ? 'Ya – wajib datang ke kantor' : 'Tidak');
        $baris[] = ($i + 1) . '. ' . ($p['nama'] !== '' ? $p['nama'] : '-') . ' (NIK: ' . ($p['nik'] !== '' ? $p['nik'] : '-') . ')' . $ket;
    }
    return implode("\n", $baris);
}

function siprima_cetak_ktp_bersihkan(string $teks, int $maks): string
{
    $teks = trim(preg_replace('/\s+/u', ' ', $teks) ?? '');
    return mb_substr($teks, 0, $maks, 'UTF-8');
}

/**
 * Menyusun & memvalidasi daftar pemilik dari POST (pemilik_nama[], pemilik_nik[]).
 * $akun = ['nama','nik'] pemegang akun. $kunciPertama: orang pertama selalu = akun (milik sendiri).
 * $hanyaAkun: pengajuan hanya untuk akun (POST diabaikan). Hasil [{nama,nik}] ditulis ke $daftar.
 */
function siprima_cetak_ktp_pemilik_validasi(array $post, array $akun, bool $kunciPertama, bool $hanyaAkun, ?array &$daftar, bool $wajibAlasan = false): array
{
    $daftar = [];
    $nama = $hanyaAkun ? [$akun['nama']] : ($post['pemilik_nama'] ?? null);
    $nik = $hanyaAkun ? [$akun['nik']] : ($post['pemilik_nik'] ?? null);
    if (!is_array($nama) || !$nama) return ['Minimal isi data satu pemilik KTP-el.'];
    if (!is_array($nik) || count($nik) !== count($nama)) return ['Data pemilik KTP-el tidak terkirim lengkap. Kurangi jumlah orang lalu coba lagi.'];
    if (count($nama) > CETAK_KTP_MAKS_PEMILIK) return ['Pemilik KTP-el maksimal ' . CETAK_KTP_MAKS_PEMILIK . ' orang dalam satu permohonan.'];

    $nama = array_values($nama);
    $nik = array_values($nik);
    $errors = [];
    foreach ($nama as $i => $n) {
        $nomor = $i + 1;
        if ($i === 0 && $kunciPertama) {
            $namaOrang = siprima_cetak_ktp_bersihkan((string)$akun['nama'], 100);
            $nikOrang = trim((string)$akun['nik']);
        } else {
            $namaOrang = siprima_cetak_ktp_bersihkan(is_string($n) ? $n : '', 100);
            $nikOrang = is_string($nik[$i]) ? trim($nik[$i]) : '';
        }
        if ($namaOrang === '') {
            $errors[] = ($i === 0 && $kunciPertama)
                ? 'Nama/NIK pada akun Anda belum lengkap atau tidak valid. Perbarui profil terlebih dahulu.'
                : "Nama pemilik ke-{$nomor} wajib diisi.";
        }
        if (preg_match('/^[0-9]{16}$/D', $nikOrang) !== 1) {
            $errors[] = ($i === 0 && $kunciPertama)
                ? 'Nama/NIK pada akun Anda belum lengkap atau tidak valid. Perbarui profil terlebih dahulu.'
                : "NIK pemilik ke-{$nomor} harus 16 digit angka.";
        } elseif (in_array($nikOrang, array_column($daftar, 'nik'), true)) {
            $errors[] = "NIK pemilik ke-{$nomor} sama dengan pemilik sebelumnya.";
        }
        $orang = ['nama' => $namaOrang, 'nik' => $nikOrang];
        if ($wajibAlasan) {
            $orang += siprima_cetak_ktp_isian_tambahan($post, $i);
            if ($orang['alasan'] === '') $errors[] = "Alasan cetak pemilik ke-{$nomor} wajib dipilih.";
        }
        $daftar[] = $orang;
    }
    return array_values(array_unique($errors));
}

// Alasan dan pilihan ganti foto kartu ke-$i dari POST (pemilik_alasan[], pemilik_ganti_foto[]); nilai di luar daftar diabaikan.
function siprima_cetak_ktp_isian_tambahan(array $post, int $i): array
{
    $alasan = is_array($post['pemilik_alasan'] ?? null) ? (array_values($post['pemilik_alasan'])[$i] ?? '') : '';
    $ganti = is_array($post['pemilik_ganti_foto'] ?? null) ? (array_values($post['pemilik_ganti_foto'])[$i] ?? '') : '';
    return [
        'alasan' => is_string($alasan) && isset(siprima_cetak_ktp_alasan_options()[$alasan]) ? $alasan : '',
        'ganti_foto' => $ganti === '1' ? 1 : 0,
    ];
}

// Ada pemilik yang mengganti foto: foto hanya bisa diambil di kantor, sehingga KTP-el tidak bisa dikirim (COD).
function siprima_cetak_ktp_wajib_datang_kantor(array $row): bool
{
    return siprima_cetak_ktp_daftar_ganti_foto(siprima_cetak_ktp_daftar_dari_baris($row));
}

// COD: KTP-el lama harus digunting dan difoto. Pemilik beralasan Hilang/Baru tidak punya kartu lama; data lama tanpa alasan tidak ditahan.
function siprima_cetak_ktp_wajib_bukti_ktp_lama(array $row): bool
{
    foreach (siprima_cetak_ktp_daftar_dari_baris($row) as $p) {
        if (in_array($p['alasan'] ?? '', ['rusak', 'perubahan_elemen', 'lainnya'], true)) return true;
    }
    return false;
}

function siprima_cetak_ktp_validasi_keterangan(string $keterangan): array
{
    return mb_strlen($keterangan, 'UTF-8') > 255 ? ['Keterangan maksimal 255 karakter.'] : [];
}

/**
 * Menyimpan unggahan dengan memeriksa pasangan doc_type[]/doc_owner[]: berkas per orang wajib
 * menyebut pemilik yang sah (0..jumlah-1), berkas bersama tidak menyebut pemilik.
 * Membutuhkan upload_compat.php. Pesan gagal ditambahkan ke $errors.
 */
function siprima_cetak_ktp_simpan_unggahan(string $jenis, bool $satuKk, int $jumlah, array $docTypes, array $docOwners, string $folderAbs, string $folderRel, array &$errors, string $pintu = 'line', array $alasan = []): array
{
    $files = $_FILES['dokumen'] ?? null;
    if (!is_array($files) || !is_array($files['name'] ?? null)) return [];
    if (count($files['name']) !== count($docTypes) || count($docTypes) !== count($docOwners)) {
        $errors[] = 'Data berkas tidak terkirim lengkap. Pilih ulang berkas lalu coba lagi.';
        return [];
    }

    // Gabungan varian standar + Baru dipakai untuk mengenali berkas per orang; varian yang berlaku dicek per pemilik.
    $perOrang = siprima_cetak_ktp_dokumen_per_orang($jenis, $satuKk, $pintu) + siprima_cetak_ktp_dokumen_per_orang($jenis, $satuKk, $pintu, 'baru');
    $bersama = siprima_cetak_ktp_dokumen_bersama($jenis, $satuKk);
    $owners = [];
    foreach (array_values($files['name']) as $i => $_) {
        $ada = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $tipe = is_string($docTypes[$i] ?? null) ? $docTypes[$i] : '';
        $owner = $docOwners[$i] ?? '';
        if (isset($perOrang[$tipe])) {
            $valid = is_string($owner) && preg_match('/^[0-9]{1,2}$/D', $owner) === 1 && (int)$owner < $jumlah;
            if ($ada && !$valid) { $errors[] = 'Berkas ' . $perOrang[$tipe] . ' tidak jelas milik pemilik yang mana. Muat ulang halaman lalu coba lagi.'; return []; }
            $owners[$i] = $valid ? (string)(int)$owner : '';
            // Berkas yang bukan milik varian alasan pemiliknya dianggap pendukung biasa, bukan berkas wajib.
            if ($valid && !isset(siprima_cetak_ktp_dokumen_per_orang($jenis, $satuKk, $pintu, (string)($alasan[(int)$owner] ?? ''))[$tipe])) {
                $owners[$i] = '';
                $docTypes[$i] = 'lainnya';
            }
        } else {
            // Berkas bersama atau pendukung: pemilik tidak dipakai.
            $owners[$i] = '';
            if (!isset($bersama[$tipe]) && $tipe !== 'lainnya' && $ada) $docTypes[$i] = 'lainnya';
        }
    }
    $izin = array_merge(array_keys($perOrang), array_keys($bersama), ['lainnya']);
    return siprima_simpan_unggahan_dokumen($izin, $docTypes, $folderAbs, $folderRel, $errors, $owners);
}

// Label berkas wajib yang belum ada (per orang diberi nomor orangnya bila lebih dari satu).
function siprima_cetak_ktp_dokumen_kurang(string $jenis, bool $satuKk, int $jumlah, array $dokumen, string $pintu = 'line', array $alasan = []): array
{
    $ada = [];
    foreach (siprima_cetak_ktp_normalisasi_dokumen($dokumen) as $d) $ada[(string)($d['type'] ?? '') . '|' . (isset($d['owner']) ? (int)$d['owner'] : '')] = true;
    $kurang = [];
    for ($i = 0; $i < max(1, $jumlah); $i++) {
        foreach (siprima_cetak_ktp_dokumen_per_orang($jenis, $satuKk, $pintu, (string)($alasan[$i] ?? '')) as $type => $label) {
            if (!isset($ada[$type . '|' . $i])) $kurang[] = $label . ($jumlah > 1 ? ' (pemilik ke-' . ($i + 1) . ')' : '');
        }
    }
    foreach (siprima_cetak_ktp_dokumen_bersama($jenis, $satuKk) as $type => $label) {
        if (!isset($ada[$type . '|'])) $kurang[] = $label;
    }
    return $kurang;
}

// Pengajuan lama (satu pemilik) belum mencatat 'owner': berkas per orang tanpa owner dianggap milik
// pemilik pertama. Kunci array dipertahankan karena dipakai sebagai indeks existing_docs[].
function siprima_cetak_ktp_normalisasi_dokumen(array $dokumen): array
{
    $perOrang = siprima_cetak_ktp_dokumen_per_orang_semua();
    foreach ($dokumen as $i => $d) {
        if (is_array($d) && isset($perOrang[$d['type'] ?? '']) && !isset($d['owner'])) $dokumen[$i]['owner'] = 0;
    }
    return $dokumen;
}

// Mengelompokkan dokumen untuk tampilan: ['bersama' => [...], 0 => [...], 1 => [...]] (indeks = pemilik).
function siprima_cetak_ktp_dokumen_per_pemilik(array $dokumen): array
{
    $grup = ['bersama' => []];
    foreach (siprima_cetak_ktp_normalisasi_dokumen($dokumen) as $index => $d) {
        if (!is_array($d)) continue;
        $kunci = isset($d['owner']) ? (int)$d['owner'] : 'bersama';
        $grup[$kunci][$index] = $d;
    }
    return $grup;
}

// Status untuk tampilan: selesai pada layanan ini berarti kartu siap diambil.
// $tahap: tahap_pengambilan; setelah tahap terakhir ditandai operator, pemohon melihat KTP-el sudah diterima.
function siprima_cetak_ktp_status_label(?string $status, ?string $tahap = null): string
{
    $status = strtolower(trim((string)$status));
    if ($status === 'selesai') return siprima_cetak_ktp_tahap_final($tahap) ? CETAK_KTP_LABEL_DITERIMA : CETAK_KTP_LABEL_SELESAI;
    return $status === '' ? '-' : ucfirst($status);
}

// === Pengambilan setelah selesai (migrasi 20261023_cetak_ktp_pengambilan.sql) ===
// Status permohonan tetap 'selesai'; cara & tahap pengambilan disimpan di kolom sendiri. Ongkir COD tidak dicatat.
function siprima_cetak_ktp_metode_options(): array
{
    return ['ambil_kantor' => 'Ambil di Kantor', 'cod' => 'COD Pengiriman'];
}

function siprima_cetak_ktp_metode_label(?string $metode): string
{
    return siprima_cetak_ktp_metode_options()[(string)$metode] ?? 'Belum memilih';
}

function siprima_cetak_ktp_tahap_label(?string $tahap): string
{
    return ['sudah_diambil' => 'Sudah Diambil', 'dikirim' => 'Dikirim', 'diterima' => 'Diterima'][(string)$tahap] ?? 'Belum ditandai';
}

// Urutan tahap yang ditandai operator untuk tiap cara pengambilan.
function siprima_cetak_ktp_tahap_urutan(?string $metode): array
{
    return ['ambil_kantor' => ['sudah_diambil'], 'cod' => ['diterima']][(string)$metode] ?? [];
}

// Tahap berikutnya yang boleh ditandai operator; null bila belum memilih, tahap tidak dikenal, atau sudah final.
function siprima_cetak_ktp_tahap_berikutnya(?string $metode, ?string $tahap): ?string
{
    // Data lama yang ditandai Dikirim sebelum COD menjadi satu tahap tetap bisa ditandai Diterima.
    if ($metode === 'cod' && $tahap === 'dikirim') return 'diterima';
    $urutan = siprima_cetak_ktp_tahap_urutan($metode);
    if ((string)$tahap === '') return $urutan[0] ?? null;
    $posisi = array_search($tahap, $urutan, true);
    return $posisi === false ? null : ($urutan[$posisi + 1] ?? null);
}

// Tahap terakhir: KTP-el sudah sampai ke pengambil/penerima ('dikirim' pada data lama belum termasuk).
function siprima_cetak_ktp_tahap_final(?string $tahap): bool
{
    return in_array($tahap, ['sudah_diambil', 'diterima'], true);
}

// Bukti saat operator menandai tahap terakhir (migrasi 20261101_cetak_ktp_bukti_pengambilan.sql).
// Nama wajib untuk pengambil di kantor dan penerima COD, dan juga tampil ke pemohon. Foto hanya COD, hanya untuk operator.
function siprima_cetak_ktp_tahap_wajib_nama(?string $tahap): bool
{
    return siprima_cetak_ktp_tahap_final($tahap);
}

function siprima_cetak_ktp_tahap_wajib_foto(?string $tahap): bool
{
    return $tahap === 'diterima';
}

function siprima_cetak_ktp_label_pengambil(?string $metode): string
{
    return $metode === 'cod' ? 'Nama Penerima' : 'Nama Pengambil';
}

function siprima_cetak_ktp_bukti_pengambilan_aktif(mysqli $db): bool
{
    static $aktif = null;
    if ($aktif === null) {
        $res = $db->query("SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tb_cetak_ktp' AND COLUMN_NAME IN ('nama_pengambil','bukti_pengambilan')");
        $aktif = $res && (int)($res->fetch_assoc()['n'] ?? 0) === 2;
    }
    return $aktif;
}

// Cara pengambilan kini dipilih saat mengajukan. Memilih setelah selesai hanya untuk pengajuan lama yang
// belum punya pilihan, selama operator belum menandai tahap apa pun.
function siprima_cetak_ktp_boleh_ganti_pilihan(array $row): bool
{
    return ($row['status'] ?? '') === 'selesai' && (string)($row['metode_pengambilan'] ?? '') === ''
        && (string)($row['tahap_pengambilan'] ?? '') === '';
}

// === Syarat lanjut cetak (migrasi 20261026_cetak_ktp_syarat_cetak.sql) ===
// Ambil di Kantor: pemohon lapor ke petugas front office (operator) yang mengonfirmasi kehadirannya.
// COD: pemohon memesan kurir resmi sendiri, mengunggah screenshot pesanan dan foto KTP-el lama yang sudah digunting
// (migrasi 20261102_cetak_ktp_bukti_ktp_lama.sql), lalu kurir lapor ke front office.
function siprima_cetak_ktp_kurir_options(): array
{
    return ['gojek' => 'Gojek', 'grab' => 'Grab', 'maxim' => 'Maxim', 'indrive' => 'InDrive'];
}

function siprima_cetak_ktp_kurir_label(?string $kurir): string
{
    return siprima_cetak_ktp_kurir_options()[(string)$kurir] ?? '-';
}

function siprima_cetak_ktp_syarat_aktif(mysqli $db): bool
{
    static $aktif = null;
    if ($aktif === null) {
        $res = $db->query("SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tb_cetak_ktp' AND COLUMN_NAME IN ('kurir','bukti_kurir','bukti_ktp_lama','kurir_dikonfirmasi_at','hadir_dikonfirmasi_at','hadir_dikonfirmasi_oleh')");
        $aktif = $res && (int)($res->fetch_assoc()['n'] ?? 0) === 6;
    }
    return $aktif;
}

// Alasan permohonan belum boleh diproses/dicetak (tetap Diajukan); null = boleh.
// Pengajuan lama tanpa cara pengambilan (sebelum aturan ini) tidak ditahan.
function siprima_cetak_ktp_syarat_cetak_kurang(array $row): ?string
{
    $metode = (string)($row['metode_pengambilan'] ?? '');
    if ($metode === 'ambil_kantor' && empty($row['hadir_dikonfirmasi_at'])) {
        return 'Pemohon memilih Ambil di Kantor: konfirmasi dulu kehadiran pemohon di kantor (Konfirmasi Hadir) sebelum permohonan diproses.';
    }
    if ($metode === 'cod' && (empty($row['kurir']) || empty($row['bukti_kurir']) || empty($row['kurir_dikonfirmasi_at']))) {
        return 'Pemohon memilih COD: tunggu pemohon mengonfirmasi pesanan kurir resmi beserta screenshot sebelum permohonan diproses.';
    }
    // Hanya selama kurir belum hadir: COD yang kurirnya sudah dikonfirmasi sebelum syarat ini berlaku tidak ikut ditahan.
    if ($metode === 'cod' && empty($row['hadir_dikonfirmasi_at']) && empty($row['bukti_ktp_lama']) && siprima_cetak_ktp_wajib_bukti_ktp_lama($row)) {
        return 'Pemohon memilih COD: tunggu pemohon mengunggah foto KTP-el lama yang sudah digunting sebelum permohonan diproses.';
    }
    if ($metode === 'cod' && empty($row['hadir_dikonfirmasi_at'])) {
        return 'Pemohon memilih COD: konfirmasi dulu kehadiran kurir di kantor (Konfirmasi Hadir) sebelum permohonan diproses.';
    }
    return null;
}

// Teks singkat syarat untuk pemohon/operator; string kosong bila tidak ada syarat (pengajuan lama).
function siprima_cetak_ktp_syarat_teks(array $row): string
{
    $metode = (string)($row['metode_pengambilan'] ?? '');
    if ($metode === 'ambil_kantor') {
        return empty($row['hadir_dikonfirmasi_at']) ? 'Menunggu pemohon hadir di kantor dan lapor ke petugas front office' : 'Kehadiran di kantor sudah dikonfirmasi';
    }
    if ($metode === 'cod') {
        $kurir = siprima_cetak_ktp_kurir_label($row['kurir'] ?? null);
        if (empty($row['kurir']) || empty($row['bukti_kurir']) || empty($row['kurir_dikonfirmasi_at'])) return 'Menunggu pemohon mengonfirmasi pesanan kurir resmi';
        if (empty($row['hadir_dikonfirmasi_at']) && empty($row['bukti_ktp_lama']) && siprima_cetak_ktp_wajib_bukti_ktp_lama($row)) return 'Menunggu pemohon mengunggah foto KTP-el lama yang sudah digunting';
        return empty($row['hadir_dikonfirmasi_at']) ? 'Menunggu kurir ' . $kurir . ' lapor ke petugas front office' : 'Kurir ' . $kurir . ' sudah hadir di kantor';
    }
    return '';
}

/**
 * Cara pengambilan, konfirmasi hadir, dan tahap untuk kartu Status Permohonan (query kartu tidak memuat kolom ini).
 * Hanya baris KTP berstatus diajukan/diproses/selesai milik $userId.
 * @return array id => ['metode_pengambilan','hadir_dikonfirmasi_at','tahap_pengambilan','nama_pengambil']
 */
function siprima_cetak_ktp_info_pengambilan(mysqli $db, array $rows, int $userId): array
{
    $ids = [];
    foreach ($rows as $row) {
        if (($row['jenis'] ?? '') === 'ktp' && in_array(strtolower((string)($row['status'] ?? '')), ['diajukan', 'diproses', 'selesai'], true)) $ids[] = (int)$row['id'];
    }
    if (!$ids || $userId <= 0 || !siprima_cetak_ktp_syarat_aktif($db)) return [];
    $ids = array_values(array_unique($ids));
    $kolomNama = siprima_cetak_ktp_bukti_pengambilan_aktif($db) ? 'nama_pengambil' : 'NULL AS nama_pengambil';
    $stmt = $db->prepare('SELECT id, metode_pengambilan, hadir_dikonfirmasi_at, tahap_pengambilan, ' . $kolomNama . ' FROM tb_cetak_ktp WHERE id IN ('
        . implode(',', array_fill(0, count($ids), '?')) . ') AND id_user = ?');
    if (!$stmt) return [];
    $stmt->bind_param(str_repeat('i', count($ids) + 1), ...array_merge($ids, [$userId]));
    $stmt->execute();
    $peta = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $peta[(int)$r['id']] = $r;
    $stmt->close();
    return $peta;
}

// Pemberitahuan "lapor ke petugas front office" pada kartu status: hanya Ambil di Kantor yang kehadirannya belum dikonfirmasi.
function siprima_cetak_ktp_pesan_front_office(array $peta, array $row, string $kelas, bool $petugasDesa = false): string
{
    if (($row['jenis'] ?? '') !== 'ktp' || !in_array(strtolower((string)($row['status'] ?? '')), ['diajukan', 'diproses'], true)) return '';
    $info = $peta[(int)($row['id'] ?? 0)] ?? null;
    if ($info === null || ($info['metode_pengambilan'] ?? '') !== 'ambil_kantor' || !empty($info['hadir_dikonfirmasi_at'])) return '';
    $teks = $petugasDesa
        ? 'Minta pemohon datang ke kantor Disdukcapil dan lapor ke petugas front office dengan menyebut nama dan NIK pemilik KTP-el. KTP-el dicetak setelah petugas mengonfirmasi kehadiran pemohon.'
        : 'Datang ke kantor Disdukcapil dan lapor ke petugas front office dengan menyebut nama dan NIK pemilik KTP-el. KTP-el dicetak setelah petugas mengonfirmasi kehadiran Anda.';
    return '<div class="' . htmlspecialchars($kelas, ENT_QUOTES, 'UTF-8') . '" style="background:#fef3c7;border-left-color:#d97706;color:#78350f">'
        . '<strong>Ambil di Kantor:</strong> ' . htmlspecialchars($teks, ENT_QUOTES, 'UTF-8') . '</div>';
}

// Nama pengambil/penerima pada kartu status setelah tahap terakhir ditandai; data lama tanpa nama tidak menampilkan apa pun.
function siprima_cetak_ktp_pesan_diterima(array $peta, array $row, string $kelas): string
{
    if (($row['jenis'] ?? '') !== 'ktp' || strtolower((string)($row['status'] ?? '')) !== 'selesai') return '';
    $info = $peta[(int)($row['id'] ?? 0)] ?? null;
    $nama = (string)($info['nama_pengambil'] ?? '');
    if ($info === null || $nama === '' || !siprima_cetak_ktp_tahap_final($info['tahap_pengambilan'] ?? null)) return '';
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    return '<div class="' . $esc($kelas) . '" style="background:#dcfce7;border-left-color:#16a34a;color:#14532d">'
        . '<strong>' . $esc(siprima_cetak_ktp_label_pengambil($info['metode_pengambilan'] ?? null)) . ':</strong> ' . $esc($nama) . '</div>';
}

// Ada pemilik yang mengganti foto pada daftar pemilik (hasil validasi form atau dari baris tersimpan).
function siprima_cetak_ktp_daftar_ganti_foto(array $daftarPemilik): bool
{
    foreach ($daftarPemilik as $p) {
        if (!empty($p['ganti_foto'])) return true;
    }
    return false;
}

// Validasi konfirmasi pesanan kurir COD dari POST (kurir + centang). Screenshot divalidasi saat disimpan.
function siprima_cetak_ktp_validasi_kurir(array $post, ?string &$kurir): array
{
    $kurir = null;
    $pilih = is_string($post['kurir'] ?? null) ? trim($post['kurir']) : '';
    $errors = [];
    if (!isset(siprima_cetak_ktp_kurir_options()[$pilih])) $errors[] = 'Pilih kurir resmi: Gojek, Grab, Maxim, atau InDrive.';
    if (($post['konfirmasi_kurir'] ?? '') !== '1') $errors[] = 'Centang pernyataan bahwa Anda sudah memesan kurir resmi.';
    if (!$errors) $kurir = $pilih;
    return $errors;
}

/**
 * Bagian "Cara Pengambilan" pada form pengajuan/edit. $isian = ['metode','alamat','no_hp'].
 * Data COD hanya tampil dan wajib bila COD dipilih; server tetap memvalidasi ulang.
 */
function siprima_cetak_ktp_form_pengambilan(array $isian): void
{
    $esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $metode = (string)($isian['metode'] ?? '');
    ?>
    <h3 class="f-section-title">Cara Pengambilan KTP-el</h3>
    <fieldset id="ambilPilihan" style="border:0;margin:0;padding:0">
      <legend class="field-label">Pilih cara pengambilan <span style="color:red">*</span></legend>
      <div class="pilihan-radio">
        <?php foreach (siprima_cetak_ktp_metode_options() as $kode => $label): ?>
        <label><input type="radio" name="metode_pengambilan" value="<?= $esc($kode) ?>" required<?= $metode === $kode ? ' checked' : '' ?>> <?= $esc($label) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <p class="helper"><strong>Ambil di Kantor:</strong> permohonan baru dicetak setelah Anda datang ke kantor Disdukcapil dan lapor ke petugas front office.</p>
    <p class="helper"><strong>COD:</strong> permohonan baru dicetak setelah Anda memesan kurir resmi (Gojek, Grab, Maxim, atau InDrive), mengunggah screenshot pesanannya di menu Status Permohonan, dan kurir lapor ke petugas front office di kantor. Bila alasan cetak Rusak, Perubahan elemen data, atau Lainnya, gunting KTP-el lama dan unggah juga fotonya. Ongkos dibayar langsung kepada kurir. Pemilik yang mengganti foto wajib memilih Ambil di Kantor.</p>
    <div id="ambilCod"<?= $metode === 'cod' ? '' : ' hidden' ?>>
      <div>
        <label class="field-label" for="ambilAlamat">Alamat pengiriman lengkap <span style="color:red">*</span></label>
        <textarea id="ambilAlamat" name="alamat_pengiriman" class="input" rows="3" maxlength="255" autocomplete="street-address"><?= $esc($isian['alamat'] ?? '') ?></textarea>
        <p class="helper">Dusun/jalan, RT/RW, desa, kecamatan, dan patokan. 10–255 karakter.</p>
      </div>
      <div>
        <label class="field-label" for="ambilHp">No HP penerima <span style="color:red">*</span></label>
        <input type="tel" id="ambilHp" name="no_hp_penerima" class="input" maxlength="20" inputmode="tel" autocomplete="tel" placeholder="081234567890" value="<?= $esc($isian['no_hp'] ?? '') ?>">
      </div>
    </div>
    <script>
    (function () {
      const pilihan = document.getElementById('ambilPilihan');
      const cod = document.getElementById('ambilCod');
      const sesuaikan = function () {
        const terpilih = pilihan.querySelector('input[name="metode_pengambilan"]:checked');
        const pilihCod = terpilih !== null && terpilih.value === 'cod';
        cod.hidden = !pilihCod;
        cod.querySelectorAll('input, textarea').forEach(function (el) { el.required = pilihCod; });
      };
      pilihan.addEventListener('change', sesuaikan);
      sesuaikan();
    })();
    </script>
    <?php
}

/**
 * Validasi cara pengambilan dari form pengajuan: COD ditolak bila ada pemilik yang mengganti foto.
 * Hasil bersih ditulis ke $pilihan (lihat siprima_cetak_ktp_validasi_pilihan).
 */
function siprima_cetak_ktp_validasi_pengambilan_form(array $post, array $daftarPemilik, ?array &$pilihan): array
{
    $errors = siprima_cetak_ktp_validasi_pilihan($post, $pilihan);
    if ($pilihan !== null && $pilihan['metode'] === 'cod' && siprima_cetak_ktp_daftar_ganti_foto($daftarPemilik)) {
        $pilihan = null;
        $errors[] = 'Ada pemilik yang mengganti foto: foto diambil di kantor, sehingga pilih Ambil di Kantor (tidak bisa COD).';
    }
    return $errors;
}

// Kolom pengambilan (migrasi 20261023_cetak_ktp_pengambilan.sql) sudah ada? Dipakai agar daftar operator
// tetap tampil bila kode terpasang lebih dulu daripada migrasi.
function siprima_cetak_ktp_pengambilan_aktif(mysqli $db): bool
{
    static $aktif = null;
    if ($aktif === null) {
        $res = $db->query("SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tb_cetak_ktp' AND COLUMN_NAME IN ('metode_pengambilan','alamat_pengiriman','no_hp_penerima','tahap_pengambilan','pengambilan_updated_at')");
        $aktif = $res && (int)($res->fetch_assoc()['n'] ?? 0) === 5;
    }
    return $aktif;
}

// Versi data pengambilan yang dilihat operator; bila pemohon mengganti metode/alamat/no HP sebelum operator
// menekan tombol, versi berbeda dan penandaan ditolak (operator tidak menandai berdasarkan alamat lama).
function siprima_cetak_ktp_versi_pengambilan(array $row): string
{
    return hash('sha256', implode("\0", [
        (string)($row['metode_pengambilan'] ?? ''), (string)($row['alamat_pengiriman'] ?? ''),
        (string)($row['no_hp_penerima'] ?? ''), (string)($row['tahap_pengambilan'] ?? ''),
    ]));
}

/**
 * Validasi pilihan pengambilan dari POST (metode_pengambilan, alamat_pengiriman, no_hp_penerima).
 * Hasil bersih ditulis ke $data = ['metode','alamat','no_hp']; alamat/no HP null bila ambil di kantor.
 */
function siprima_cetak_ktp_validasi_pilihan(array $post, ?array &$data): array
{
    $data = null;
    $metode = is_string($post['metode_pengambilan'] ?? null) ? trim($post['metode_pengambilan']) : '';
    if (!isset(siprima_cetak_ktp_metode_options()[$metode])) return ['Pilih cara pengambilan: Ambil di Kantor atau COD Pengiriman.'];
    if ($metode === 'ambil_kantor') {
        $data = ['metode' => $metode, 'alamat' => null, 'no_hp' => null];
        return [];
    }

    $alamat = siprima_cetak_ktp_bersihkan(is_string($post['alamat_pengiriman'] ?? null) ? $post['alamat_pengiriman'] : '', 1000);
    $noHp = preg_replace('/[\s.\-]/u', '', is_string($post['no_hp_penerima'] ?? null) ? $post['no_hp_penerima'] : '') ?? '';
    $errors = [];
    $panjang = mb_strlen($alamat, 'UTF-8');
    if ($panjang < 10 || $panjang > 255) $errors[] = 'Alamat pengiriman wajib diisi lengkap, 10 sampai 255 karakter.';
    if (preg_match('/^(?:\+62|62|0)8[0-9]{7,12}$/D', $noHp) !== 1) $errors[] = 'Nomor HP penerima tidak valid. Contoh: 081234567890.';
    if (!$errors) $data = ['metode' => $metode, 'alamat' => $alamat, 'no_hp' => $noHp];
    return $errors;
}

// Tautan unduh F-1.07 diambil dari daftar formulir admin agar tetap benar saat file diganti;
// path cadangan adalah file yang terdaftar saat fitur ini dibuat.
function siprima_cetak_ktp_link_f107(mysqli $koneksi): string
{
    $path = 'uploads/formulir/1766758456_694e9838b09ae.docx';
    $pola = 'F-1.07%';
    $stmt = $koneksi->prepare('SELECT file_formulir FROM tb_formulir WHERE nama_formulir LIKE ? ORDER BY id DESC LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('s', $pola);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!empty($row['file_formulir'])) $path = (string)$row['file_formulir'];
    }
    return '../' . ltrim($path, '/');
}

/**
 * Satu slot unggah berkas. $owner null = berkas bersama; $owner = indeks pemilik (JS menomori ulang
 * saat kartu ditambah/dihapus). $existing: dokumen tersimpan [indeks => dokumen] (mode edit) yang
 * bisa dipertahankan lewat checkbox existing_docs[]; $urlFn mengubah path menjadi URL bertoken.
 */
function siprima_cetak_ktp_slot(string $type, string $label, ?int $owner, string $uid, bool $edit = false, array $existing = [], ?callable $urlFn = null): void
{
    $esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    ?>
    <div class="file-input-group" data-doc-type="<?= $esc($type) ?>">
      <input type="hidden" name="doc_type[]" value="<?= $esc($type) ?>">
      <input type="hidden" name="doc_owner[]" value="<?= $owner === null ? '' : (int)$owner ?>" class="doc-owner">
      <p class="field-label"><?= $esc($label) ?></p>
      <?php foreach ($existing as $index => $doc): ?>
      <div class="existing-doc-item" data-doc-type="<?= $esc($type) ?>">
        <div class="doc-info"><span class="doc-name"><?= $esc($doc['original_name'] ?? 'Dokumen') ?></span></div>
        <div class="doc-actions">
          <label><input type="checkbox" name="existing_docs[]" value="<?= (int)$index ?>" checked class="doc-checkbox"> Pertahankan</label>
          <?php $url = $urlFn && !empty($doc['path']) ? $urlFn((string)$doc['path']) : null; ?>
          <?php if ($url): ?><a class="btn-preview" target="_blank" rel="noopener noreferrer" href="<?= $esc($url) ?>">Lihat</a><?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
      <div class="file-wrapper">
        <label class="file-label" for="f_<?= $esc($uid) ?>"><?= $edit ? 'Ganti / Unggah File' : 'Pilih File' ?></label>
        <span class="file-name">Belum ada file dipilih</span>
        <input type="file" id="f_<?= $esc($uid) ?>" name="dokumen[]" accept="image/jpeg,image/png,.jpg,.jpeg,.png" class="file-input"
               data-label="<?= $esc($label) ?>"<?= $edit ? '' : ' required' ?>>
      </div>
      <div class="file-size-warning">Maksimal 5 MB per file, dikompres otomatis</div>
    </div>
    <?php
}

/**
 * Kartu satu pemilik KTP-el: nama, NIK, dan slot berkas miliknya. $nomor null = isi <template> untuk JS.
 * $o: kunci (nama/NIK terkunci dari akun), asal (indeks pemilik di data tersimpan, mode edit),
 *     edit, dokumen (daftar dokumen tersimpan pemilik ini [indeks => dokumen]), urlFn,
 *     per_orang (slot yang dirender; default semua, mode 1 KK tanpa selfie per anggota),
 *     tanpa_dokumen (kiosk kantor: berkas diperiksa fisik di loket, blok dokumen tidak dirender).
 */
function siprima_cetak_ktp_kartu_pemilik(array $p, ?int $nomor, array $o = []): void
{
    $esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $kunci = !empty($o['kunci']);
    $edit = !empty($o['edit']);
    $indeks = $nomor === null ? 0 : $nomor - 1;
    $uid = 'p' . $indeks . '_' . bin2hex(random_bytes(3));
    $alasan = (string)($p['alasan'] ?? '');
    $gantiFoto = !empty($p['ganti_foto']);
    ?>
    <div class="pemilik-kartu" data-asal="<?= isset($o['asal']) ? (int)$o['asal'] : '' ?>">
      <div class="pemilik-kepala">
        <strong>Pemilik KTP-el <span class="pemilik-nomor"><?= $nomor === null ? '' : (int)$nomor ?></span></strong>
        <button type="button" class="btn-hapus-pemilik">Hapus</button>
      </div>
      <input type="hidden" name="pemilik_asal[]" value="<?= isset($o['asal']) ? (int)$o['asal'] : '' ?>" class="pemilik-asal">
      <div class="form-grid-2">
        <div>
          <label class="field-label" for="pn_<?= $esc($uid) ?>">Nama Lengkap <span style="color:red">*</span></label>
          <input type="text" id="pn_<?= $esc($uid) ?>" name="pemilik_nama[]" class="input<?= $kunci ? ' bg-gray-100' : '' ?>" value="<?= $esc($p['nama'] ?? '') ?>"
                 maxlength="100" placeholder="Nama lengkap sesuai KTP-el" required<?= $kunci ? ' readonly' : '' ?>>
        </div>
        <div>
          <label class="field-label" for="pk_<?= $esc($uid) ?>">NIK <span style="color:red">*</span></label>
          <input type="text" id="pk_<?= $esc($uid) ?>" name="pemilik_nik[]" class="input<?= $kunci ? ' bg-gray-100' : '' ?>" value="<?= $esc($p['nik'] ?? '') ?>"
                 maxlength="16" inputmode="numeric" pattern="[0-9]{16}" title="Harus 16 digit angka" placeholder="16 digit NIK" required<?= $kunci ? ' readonly' : '' ?>
                 oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 16)">
        </div>
      </div>
      <div class="form-grid-2">
        <div>
          <label class="field-label" for="pa_<?= $esc($uid) ?>">Alasan Cetak <span style="color:red">*</span></label>
          <select id="pa_<?= $esc($uid) ?>" name="pemilik_alasan[]" class="select pemilik-alasan" required>
            <option value="">-- Pilih alasan --</option>
            <?php foreach (siprima_cetak_ktp_alasan_options() as $kode => $teksAlasan): ?>
            <option value="<?= $esc($kode) ?>"<?= $alasan === $kode ? ' selected' : '' ?>><?= $esc($teksAlasan) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="field-label" for="pg_<?= $esc($uid) ?>">Ganti Foto KTP-el?</label>
          <select id="pg_<?= $esc($uid) ?>" name="pemilik_ganti_foto[]" class="select pemilik-ganti-foto">
            <option value="0">Tidak ganti foto</option>
            <option value="1"<?= $gantiFoto ? ' selected' : '' ?>>Ya, ganti foto</option>
          </select>
        </div>
      </div>
      <p class="helper catatan-ganti-foto"<?= $gantiFoto ? '' : ' hidden' ?>><i class="fas fa-info-circle"></i> <strong>Catatan:</strong> untuk mengganti foto, pemilik KTP-el wajib datang langsung ke kantor Disdukcapil untuk pengambilan foto. KTP-el yang baru juga diambil di kantor (tidak bisa dikirim COD).</p>
      <?php if (empty($o['tanpa_dokumen'])): ?>
      <div class="f-doc-group">
        <h4 class="f-doc-group__judul"><i class="fas fa-exclamation-circle"></i> Dokumen Pemilik Ini</h4>
        <?php
        // Alasan "Baru": KTP-el/suket diganti KK/suket hilang KK dan selfie berlabel KK. Kedua varian dirender;
        // JS menyembunyikan dan menonaktifkan varian yang tidak berlaku (server tetap yang menentukan).
        $standar = $o['per_orang'] ?? siprima_cetak_ktp_dokumen_per_orang();
        $untukBaru = siprima_cetak_ktp_untuk_baru($standar);
        $kunciBaru = array_keys($untukBaru);
        $slotDokumen = function (string $type, string $label, string $varian) use ($o, $nomor, $indeks, $uid, $edit): void {
            $ada = [];
            foreach ($o['dokumen'] ?? [] as $i => $d) if (($d['type'] ?? '') === $type) $ada[$i] = $d;
            siprima_cetak_ktp_slot($type, $label, $nomor === null ? null : $indeks, $uid . '_' . $varian . $type, $edit, $ada, $o['urlFn'] ?? null);
        };
        foreach (array_keys($standar) as $n => $type) {
            $typeBaru = $kunciBaru[$n];
            if ($type === $typeBaru && $standar[$type] === $untukBaru[$typeBaru]) {
                $slotDokumen($type, $standar[$type], '');
                continue;
            }
            ?>
        <div class="varian-doc" data-varian="standar"<?= $alasan === 'baru' ? ' hidden' : '' ?>><?php $slotDokumen($type, $standar[$type], 's_'); ?></div>
        <div class="varian-doc" data-varian="baru"<?= $alasan === 'baru' ? '' : ' hidden' ?>><?php $slotDokumen($typeBaru, $untukBaru[$typeBaru], 'b_'); ?></div>
            <?php
        }
        ?>
      </div>
      <?php endif; ?>
    </div>
    <?php
}
