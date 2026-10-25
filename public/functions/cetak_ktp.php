<?php
declare(strict_types=1);

// Layanan Cetak KTP-el (tabel tb_cetak_ktp). Dua jenis: KTP-el milik sendiri dan milik orang lain
// (diwakilkan, wajib Surat Kuasa F-1.07 bermaterai). Pemohon umum yang memilih "milik sendiri" boleh
// menambah anggota yang masih satu KK (kolom satu_kk): tanpa surat kuasa, tetapi wajib foto KK.
// Satu pengajuan boleh untuk beberapa orang (daftar_pemilik); KTP/Suket hilang dan selfie diminta
// per orang. Hasil berupa kartu fisik, sehingga status "selesai" berarti KTP-el siap diambil.

const CETAK_KTP_JENIS_DEFAULT = 'milik_sendiri';
const CETAK_KTP_LABEL_LAYANAN = 'Cetak KTP-el';
const CETAK_KTP_LABEL_SELESAI = 'Selesai – KTP-el siap diambil';
const CETAK_KTP_MAKS_PEMILIK = 10;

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
    return $satuKk && $jenis === 'milik_sendiri' ? $label . ' (Anggota 1 KK)' : $label;
}

// Berkas yang diminta untuk SETIAP pemilik KTP-el. Mode milik sendiri + anggota 1 KK ($satuKk) tidak
// meminta selfie per anggota: satu selfie pemohon cukup di Dokumen Bersama (selfie_pemohon_kk).
// Milik orang lain: tiap pemilik punya surat kuasa sendiri + selfie memegang surat kuasa; selfie petugas
// desa ($pintu 'add') bersama pemohon KTP. Tanpa argumen = daftar milik sendiri (default kartu pemilik).
function siprima_cetak_ktp_dokumen_per_orang(string $jenis = '', bool $satuKk = false, string $pintu = 'line', string $alasan = ''): array
{
    $label = siprima_cetak_ktp_dokumen_per_orang_semua();
    if ($jenis !== '' && siprima_cetak_ktp_jenis_normalize($jenis) === 'milik_orang_lain') {
        $selfie = $pintu === 'add' ? 'selfie_kuasa_petugas' : 'selfie_kuasa_pemohon';
        $kuasa = ['ktp_suket_hilang' => $label['ktp_suket_hilang'], 'surat_kuasa_f107' => $label['surat_kuasa_f107'], $selfie => $label[$selfie]];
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
        'selfie_kuasa_pemohon' => 'Foto Pemohon Memegang Surat Kuasa',
        'selfie_kuasa_petugas' => 'Foto Selfie Pemohon KTP dan Petugas Desa Memegang Surat Kuasa',
    ];
}

// Berkas yang cukup satu untuk seluruh pengajuan (milik orang lain tidak punya berkas bersama).
function siprima_cetak_ktp_dokumen_bersama(string $jenis, bool $satuKk = false): array
{
    $jenis = siprima_cetak_ktp_jenis_normalize($jenis);
    if ($jenis === 'milik_orang_lain') return [];
    return $satuKk ? [
        'foto_kk' => 'Foto Kartu Keluarga (bukti masih satu KK)',
        'selfie_pemohon_kk' => 'Foto Selfie Pemohon Memegang KK / Surat Keterangan Hilang KTP-el',
    ] : [];
}

function siprima_cetak_ktp_dokumen_label(string $type): string
{
    $semua = siprima_cetak_ktp_dokumen_per_orang_semua() + siprima_cetak_ktp_dokumen_bersama('milik_sendiri', true);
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
    foreach (siprima_cetak_ktp_daftar_dari_baris($row) as $p) {
        if (!empty($p['ganti_foto'])) return true;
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
function siprima_cetak_ktp_status_label(?string $status): string
{
    $status = strtolower(trim((string)$status));
    if ($status === 'selesai') return CETAK_KTP_LABEL_SELESAI;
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
    return ['ambil_kantor' => ['sudah_diambil'], 'cod' => ['dikirim', 'diterima']][(string)$metode] ?? [];
}

// Tahap berikutnya yang boleh ditandai operator; null bila belum memilih, tahap tidak dikenal, atau sudah final.
function siprima_cetak_ktp_tahap_berikutnya(?string $metode, ?string $tahap): ?string
{
    $urutan = siprima_cetak_ktp_tahap_urutan($metode);
    if ((string)$tahap === '') return $urutan[0] ?? null;
    $posisi = array_search($tahap, $urutan, true);
    return $posisi === false ? null : ($urutan[$posisi + 1] ?? null);
}

// Pemohon boleh memilih/mengganti selama permohonan selesai dan operator belum menandai tahap apa pun.
function siprima_cetak_ktp_boleh_ganti_pilihan(array $row): bool
{
    return ($row['status'] ?? '') === 'selesai' && (string)($row['tahap_pengambilan'] ?? '') === '';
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
 *     per_orang (slot yang dirender; default semua, mode 1 KK tanpa selfie per anggota).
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
    </div>
    <?php
}
