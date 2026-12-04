<?php
declare(strict_types=1);

// Layanan KIA (Kartu Identitas Anak, tabel tb_kia; migrasi sql/20261203_kia.sql). Satu permohonan memuat
// satu atau lebih anak (data_anak JSON). Hasil berupa PDF KIA per anak (diunggah operator, diunduh pemohon) dan kartu fisik.
// Operator boleh memproses tanpa menunggu pemohon; pemohon/kurir boleh hadir sejak diajukan (tidak menunggu PDF), kartu fisik
// dicetak saat mereka hadir dan diserahkan setelah Selesai.
// Cara pengambilan, konfirmasi hadir, dan tahap pengambilan sama dengan Cetak KTP-el, sehingga helper umum
// pengambilan/kurir dari cetak_ktp.php dipakai ulang; yang khusus KTP-el (KTP lama, ganti foto) tidak dipakai.

require_once __DIR__ . '/cetak_ktp.php';
require_once __DIR__ . '/../../app/config/service_hours.php';

const KIA_TABEL = 'tb_kia';
const KIA_LABEL_LAYANAN = 'Kartu Identitas Anak (KIA)';
const KIA_MAKS_ANAK = 10;
// KIA untuk anak di bawah 17 tahun; anak berusia 5 tahun ke atas wajib pasfoto.
const KIA_USIA_MAKS = 17;
const KIA_USIA_PASFOTO = 5;

// Usia (tahun penuh) pada tanggal acuan; null bila tanggal tidak valid.
function siprima_kia_usia(string $tanggalLahir, ?DateTimeImmutable $acuan = null): ?int
{
    $tgl = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggalLahir, new DateTimeZone('Asia/Makassar'));
    if (!$tgl || $tgl->format('Y-m-d') !== $tanggalLahir) return null;
    $acuan = $acuan ?? new DateTimeImmutable('today', new DateTimeZone('Asia/Makassar'));
    return $tgl > $acuan ? -1 : (int)$tgl->diff($acuan)->y;
}

/**
 * Menyusun & memvalidasi daftar anak dari POST (anak_nama[], anak_nik[], anak_tgl[]).
 * Hasil bersih [{nama, nik, tanggal_lahir}] ditulis ke $daftar.
 */
function siprima_kia_validasi_anak(array $post, ?array &$daftar): array
{
    $daftar = [];
    $nama = $post['anak_nama'] ?? null;
    $nik = $post['anak_nik'] ?? null;
    $tgl = $post['anak_tgl'] ?? null;
    if (!is_array($nama) || !$nama) return ['Minimal isi data satu anak.'];
    if (!is_array($nik) || !is_array($tgl) || count($nik) !== count($nama) || count($tgl) !== count($nama)) {
        return ['Data anak tidak terkirim lengkap. Muat ulang halaman lalu coba lagi.'];
    }
    if (count($nama) > KIA_MAKS_ANAK) return ['Anak maksimal ' . KIA_MAKS_ANAK . ' orang dalam satu permohonan.'];

    $nama = array_values($nama);
    $nik = array_values($nik);
    $tgl = array_values($tgl);
    $errors = [];
    foreach ($nama as $i => $n) {
        $nomor = $i + 1;
        $namaAnak = siprima_cetak_ktp_bersihkan(is_string($n) ? $n : '', 100);
        $nikAnak = is_string($nik[$i]) ? trim($nik[$i]) : '';
        $tglAnak = is_string($tgl[$i]) ? trim($tgl[$i]) : '';
        if ($namaAnak === '') $errors[] = "Nama anak ke-{$nomor} wajib diisi.";
        if (preg_match('/^[0-9]{16}$/D', $nikAnak) !== 1) {
            $errors[] = "NIK anak ke-{$nomor} harus 16 digit angka.";
        } elseif (in_array($nikAnak, array_column($daftar, 'nik'), true)) {
            $errors[] = "NIK anak ke-{$nomor} sama dengan anak sebelumnya.";
        }
        $usia = siprima_kia_usia($tglAnak);
        if ($usia === null) $errors[] = "Tanggal lahir anak ke-{$nomor} tidak valid.";
        elseif ($usia < 0) $errors[] = "Tanggal lahir anak ke-{$nomor} tidak boleh di masa depan.";
        elseif ($usia >= KIA_USIA_MAKS) $errors[] = "Anak ke-{$nomor} sudah berusia " . KIA_USIA_MAKS . ' tahun atau lebih; KIA hanya untuk anak di bawah ' . KIA_USIA_MAKS . ' tahun.';
        $daftar[] = ['nama' => $namaAnak, 'nik' => $nikAnak, 'tanggal_lahir' => $tglAnak];
    }
    return array_values(array_unique($errors));
}

// Daftar anak dari baris tb_kia.
function siprima_kia_daftar_dari_baris(array $row): array
{
    $data = json_decode((string)($row['data_anak'] ?? ''), true);
    $hasil = [];
    foreach (is_array($data) ? $data : [] as $a) {
        if (!is_array($a)) continue;
        $hasil[] = ['nama' => (string)($a['nama'] ?? ''), 'nik' => (string)($a['nik'] ?? ''), 'tanggal_lahir' => (string)($a['tanggal_lahir'] ?? '')];
    }
    return $hasil;
}

// Nama anak dipisah koma, untuk daftar/notifikasi/email.
function siprima_kia_nama_anak(array $row): string
{
    $nama = array_filter(array_column(siprima_kia_daftar_dari_baris($row), 'nama'), static fn($n) => $n !== '');
    return $nama ? implode(', ', $nama) : '-';
}

// Berkas wajib per anak: akta kelahiran, ditambah pasfoto bila berusia 5 tahun ke atas.
function siprima_kia_dokumen_per_anak(string $tanggalLahir = ''): array
{
    $dokumen = ['akta_kelahiran' => 'Foto Akta Kelahiran Anak'];
    $usia = $tanggalLahir === '' ? null : siprima_kia_usia($tanggalLahir);
    if ($tanggalLahir === '' || ($usia !== null && $usia >= KIA_USIA_PASFOTO)) {
        $dokumen['pasfoto'] = 'Pasfoto Anak (wajib untuk usia ' . KIA_USIA_PASFOTO . ' tahun ke atas)';
    }
    return $dokumen;
}

// Berkas bersama yang wajib. Petugas desa mengajukan untuk warga, sehingga KK juga wajib.
function siprima_kia_dokumen_bersama(string $pintu = 'line'): array
{
    return $pintu === 'add'
        ? ['foto_selfie' => 'Foto Selfie Petugas Desa bersama Orang Tua/Wali Anak Memegang KK', 'kk_terbaru' => 'Foto Kartu Keluarga Terbaru']
        : ['foto_selfie' => 'Foto Selfie Pemohon Memegang KK / Akta Kelahiran Anak'];
}

// Berkas bersama opsional (KK opsional untuk pemohon umum).
function siprima_kia_dokumen_opsional(string $pintu = 'line'): array
{
    return ($pintu === 'add' ? [] : ['kk_terbaru' => 'Foto Kartu Keluarga Terbaru']) + ['ktp_ortu' => 'Foto KTP-el Orang Tua/Wali'];
}

function siprima_kia_dokumen_label(string $type): string
{
    $semua = siprima_kia_dokumen_per_anak() + siprima_kia_dokumen_bersama('line') + siprima_kia_dokumen_bersama('add')
        + siprima_kia_dokumen_opsional('line') + ['bukti_kurir' => 'Screenshot Pesanan Kurir', 'bukti_pengambilan' => 'Foto Bukti Terima', 'hasil_kia' => 'PDF Hasil KIA'];
    return $semua[$type] ?? ($type === 'lainnya' ? 'Dokumen Pendukung' : ucwords(str_replace('_', ' ', $type)));
}

/**
 * Menyimpan unggahan dengan memeriksa pasangan doc_type[]/doc_owner[]: berkas per anak wajib menyebut
 * anak yang sah (0..jumlah-1), berkas bersama tanpa pemilik. Pasfoto dirapikan menjadi 480x600 JPG.
 * Membutuhkan upload_compat.php. Pesan gagal ditambahkan ke $errors.
 */
function siprima_kia_simpan_unggahan(string $pintu, int $jumlah, array $docTypes, array $docOwners, string $folderAbs, string $folderRel, array &$errors): array
{
    $files = $_FILES['dokumen'] ?? null;
    if (!is_array($files) || !is_array($files['name'] ?? null)) return [];
    if (count($files['name']) !== count($docTypes) || count($docTypes) !== count($docOwners)) {
        $errors[] = 'Data berkas tidak terkirim lengkap. Pilih ulang berkas lalu coba lagi.';
        return [];
    }
    $perAnak = siprima_kia_dokumen_per_anak();
    $bersama = siprima_kia_dokumen_bersama($pintu) + siprima_kia_dokumen_opsional($pintu);
    $owners = [];
    foreach (array_values($files['name']) as $i => $_) {
        $ada = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $tipe = is_string($docTypes[$i] ?? null) ? $docTypes[$i] : '';
        $owner = $docOwners[$i] ?? '';
        if (isset($perAnak[$tipe])) {
            $valid = is_string($owner) && preg_match('/^[0-9]{1,2}$/D', $owner) === 1 && (int)$owner < $jumlah;
            if ($ada && !$valid) {
                $errors[] = 'Berkas ' . $perAnak[$tipe] . ' tidak jelas milik anak yang mana. Muat ulang halaman lalu coba lagi.';
                return [];
            }
            $owners[$i] = $valid ? (string)(int)$owner : '';
        } else {
            $owners[$i] = '';
            if (!isset($bersama[$tipe]) && $tipe !== 'lainnya' && $ada) $docTypes[$i] = 'lainnya';
        }
    }
    $izin = array_merge(array_keys($perAnak), array_keys($bersama), ['lainnya']);
    $hasil = siprima_simpan_unggahan_dokumen($izin, $docTypes, $folderAbs, $folderRel, $errors, $owners);
    foreach ($hasil as $i => $d) {
        if (($d['type'] ?? '') === 'pasfoto') $hasil[$i] = siprima_kia_rapikan_pasfoto($d, $folderAbs, $folderRel);
    }
    return $hasil;
}

// Pasfoto dipotong di tengah ke rasio 4:5 lalu disimpan 480x600 JPG. Bila GD tidak tersedia/gagal, file asli dipakai.
function siprima_kia_rapikan_pasfoto(array $doc, string $folderAbs, string $folderRel): array
{
    $asal = $folderAbs . (string)($doc['uploaded_name'] ?? '');
    if (!function_exists('imagecreatetruecolor') || !is_file($asal) || !($info = @getimagesize($asal))) return $doc;
    $src = $info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($asal) : @imagecreatefromjpeg($asal);
    if (!$src) return $doc;
    [$w, $h] = [$info[0], $info[1]];
    $cropW = min($w, (int)floor($h * 4 / 5));
    $cropH = min($h, (int)floor($cropW * 5 / 4));
    $dst = imagecreatetruecolor(480, 600);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    $ok = imagecopyresampled($dst, $src, 0, 0, (int)(($w - $cropW) / 2), (int)(($h - $cropH) / 2), 480, 600, $cropW, $cropH);
    $nama = preg_replace('/\.[a-z]+$/', '', (string)$doc['uploaded_name']) . '.jpg';
    $ok = $ok && imagejpeg($dst, $folderAbs . $nama, 90);
    imagedestroy($src);
    imagedestroy($dst);
    if (!$ok) return $doc;
    if ($nama !== $doc['uploaded_name']) @unlink($asal);
    $doc['uploaded_name'] = $nama;
    $doc['path'] = $folderRel . $nama;
    $doc['size'] = (int)filesize($folderAbs . $nama);
    return $doc;
}

// Label berkas wajib yang belum ada (per anak diberi nomor anaknya).
function siprima_kia_dokumen_kurang(string $pintu, array $daftarAnak, array $dokumen): array
{
    $ada = [];
    foreach ($dokumen as $d) {
        if (is_array($d)) $ada[(string)($d['type'] ?? '') . '|' . (isset($d['owner']) ? (int)$d['owner'] : '')] = true;
    }
    $kurang = [];
    foreach (array_values($daftarAnak) as $i => $anak) {
        foreach (siprima_kia_dokumen_per_anak((string)($anak['tanggal_lahir'] ?? '')) as $type => $label) {
            if (!isset($ada[$type . '|' . $i])) $kurang[] = $label . ' (anak ke-' . ($i + 1) . ')';
        }
    }
    foreach (siprima_kia_dokumen_bersama($pintu) as $type => $label) {
        if (!isset($ada[$type . '|'])) $kurang[] = $label;
    }
    return $kurang;
}

// Mengelompokkan dokumen untuk tampilan: ['bersama' => [...], 0 => [...], 1 => [...]] (indeks = anak).
function siprima_kia_dokumen_per_anak_grup(array $dokumen): array
{
    $grup = ['bersama' => []];
    foreach ($dokumen as $index => $d) {
        if (!is_array($d)) continue;
        $grup[isset($d['owner']) ? (int)$d['owner'] : 'bersama'][$index] = $d;
    }
    return $grup;
}

function siprima_kia_status_label(?string $status, ?string $tahap = null): string
{
    $status = strtolower(trim((string)$status));
    if ($status === 'selesai') return siprima_cetak_ktp_tahap_final($tahap) ? 'Selesai – KIA sudah diterima' : 'Selesai – PDF tersedia, kartu belum diambil';
    return $status === '' ? '-' : ucfirst($status);
}

// Alasan kartu fisik KIA belum boleh dicetak/diserahkan (syarat kehadiran; penyerahan tetap setelah Selesai); null = boleh.
function siprima_kia_syarat_kurang(array $row): ?string
{
    $metode = (string)($row['metode_pengambilan'] ?? '');
    if ($metode === 'ambil_kantor' && empty($row['hadir_dikonfirmasi_at'])) {
        return 'Pemohon memilih Ambil di Kantor: konfirmasi dulu kehadiran pemohon di kantor (Konfirmasi Hadir) sebelum kartu dicetak dan diserahkan.';
    }
    if ($metode === 'cod' && (empty($row['kurir']) || empty($row['bukti_kurir']) || empty($row['kurir_dikonfirmasi_at']))) {
        return 'Pemohon memilih COD: tunggu pemohon mengonfirmasi pesanan kurir resmi beserta screenshot sebelum kartu dicetak dan diserahkan.';
    }
    if ($metode === 'cod' && empty($row['hadir_dikonfirmasi_at'])) {
        return 'Pemohon memilih COD: konfirmasi dulu kehadiran kurir di kantor (Konfirmasi Hadir) sebelum kartu dicetak dan diserahkan.';
    }
    return null;
}

// Teks singkat syarat untuk pemohon/operator.
function siprima_kia_syarat_teks(array $row): string
{
    $metode = (string)($row['metode_pengambilan'] ?? '');
    if ($metode === 'cod') {
        $kurir = siprima_cetak_ktp_kurir_label($row['kurir'] ?? null);
        if (empty($row['kurir']) || empty($row['bukti_kurir']) || empty($row['kurir_dikonfirmasi_at'])) return 'Menunggu pemohon mengonfirmasi pesanan kurir resmi';
        return empty($row['hadir_dikonfirmasi_at']) ? 'Menunggu kurir ' . $kurir . ' lapor ke petugas front office' : 'Kurir ' . $kurir . ' sudah hadir di kantor';
    }
    return empty($row['hadir_dikonfirmasi_at']) ? 'Menunggu pemohon hadir di kantor dan lapor ke petugas front office' : 'Kehadiran di kantor sudah dikonfirmasi';
}

/**
 * PDF hasil KIA per anak (kolom hasil_kia, JSON berkunci NIK anak), urut sesuai data_anak.
 * Tiap anak: {nama, nik, tanggal_lahir, pdf: {path, nama_asli, ukuran, diunggah_at, diunggah_oleh} | null}.
 * Berkas milik NIK yang sudah tidak ada di data_anak (anak diubah saat perbaikan) diabaikan.
 */
function siprima_kia_hasil(array $row): array
{
    $simpan = json_decode((string)($row['hasil_kia'] ?? ''), true);
    $simpan = is_array($simpan) ? $simpan : [];
    $hasil = [];
    foreach (siprima_kia_daftar_dari_baris($row) as $anak) {
        $pdf = $simpan[$anak['nik']] ?? null;
        $sah = is_array($pdf) && is_string($pdf['path'] ?? null) && str_starts_with($pdf['path'], 'uploads/kia/') && !str_contains($pdf['path'], '..');
        $hasil[] = $anak + ['pdf' => $sah ? $pdf : null];
    }
    return $hasil;
}

// Tautan unduh PDF hasil KIA untuk pemohon/petugas desa: hanya setelah Selesai, lewat token dokumen sesi (path tidak
// dikirim). Pemanggil wajib sudah membatasi $row milik pengguna ini dan memuat functions/document_token.php.
function siprima_kia_hasil_unduh(array $row, string $baseDirectory): array
{
    if (strtolower((string)($row['status'] ?? '')) !== 'selesai') return [];
    $daftar = [];
    foreach (siprima_kia_hasil($row) as $anak) {
        // Nama unduhan rapi "KIA_<nama anak>.pdf" (dibersihkan di siprima_document_token_url), bukan nama simpanan.
        $url = $anak['pdf'] ? siprima_document_token_url($baseDirectory, (string)$anak['pdf']['path'], 'KIA_' . $anak['nama']) : null;
        if ($url !== null) $daftar[] = ['nama' => $anak['nama'], 'url' => $url];
    }
    return $daftar;
}

// Pesan bila masih ada anak tanpa PDF hasil (Selesai ditahan); null = lengkap.
function siprima_kia_hasil_kurang(array $row): ?string
{
    $kurang = [];
    foreach (siprima_kia_hasil($row) as $i => $anak) {
        if ($anak['pdf'] === null) $kurang[] = 'anak ke-' . ($i + 1) . ($anak['nama'] !== '' ? ' (' . $anak['nama'] . ')' : '');
    }
    return $kurang ? 'Unggah dulu PDF hasil KIA untuk ' . implode(', ', $kurang) . ' sebelum memilih Selesai.' : null;
}

/**
 * Cara pengambilan, konfirmasi hadir, dan tahap untuk kartu Status Permohonan (query kartu tidak memuat kolom ini).
 * Hanya baris KIA berstatus diajukan/diproses/selesai milik $userId.
 */
function siprima_kia_info_pengambilan(mysqli $db, array $rows, int $userId): array
{
    $ids = [];
    foreach ($rows as $row) {
        if (($row['jenis'] ?? '') === 'kia' && in_array(strtolower((string)($row['status'] ?? '')), ['diajukan', 'diproses', 'selesai'], true)) $ids[] = (int)$row['id'];
    }
    if (!$ids || $userId <= 0) return [];
    $ids = array_values(array_unique($ids));
    $stmt = $db->prepare('SELECT id, metode_pengambilan, kurir_dikonfirmasi_at, hadir_dikonfirmasi_at, tahap_pengambilan, nama_pengambil, data_anak, hasil_kia FROM tb_kia WHERE id IN ('
        . implode(',', array_fill(0, count($ids), '?')) . ') AND id_user = ?');
    if (!$stmt) return [];
    $stmt->bind_param(str_repeat('i', count($ids) + 1), ...array_merge($ids, [$userId]));
    $stmt->execute();
    $peta = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $peta[(int)$r['id']] = $r;
    $stmt->close();
    return $peta;
}

/**
 * Ketersediaan bahan cetak kartu fisik KIA (diatur admin di Pengaturan Layanan, kunci payload cetak_kia).
 * Kunci tidak ada atau pengaturan gagal dibaca = dianggap tersedia, agar alur tidak terkunci karena error.
 * Hasil: ['tersedia' => bool, 'kurang' => ['Blangko', 'Tinta'], 'catatan' => string, 'pesan' => string].
 */
function siprima_kia_bahan_cetak(?array $settings = null): array
{
    $cetak = ($settings ?? service_hours_settings())['cetak_kia'] ?? null;
    $kurang = [];
    if (is_array($cetak)) {
        if (($cetak['blangko'] ?? true) === false) $kurang[] = 'Blangko';
        if (($cetak['tinta'] ?? true) === false) $kurang[] = 'Tinta';
    }
    $catatan = $kurang && is_array($cetak) && is_string($cetak['catatan'] ?? null) ? trim($cetak['catatan']) : '';
    return [
        'tersedia' => !$kurang,
        'kurang' => $kurang,
        'catatan' => $catatan,
        'pesan' => $kurang ? 'Kartu fisik KIA ditunda: bahan cetak (' . implode(' dan ', $kurang) . ') sedang habis. '
            . 'PDF KIA tetap bisa diunduh. Mohon belum datang ke kantor atau memesan kurir; pemberitahuan akan muncul di sini saat bahan tersedia.' : '',
    ];
}

// Peringatan bahan cetak KIA habis (kosong bila tersedia). $kelas = kelas kotak pesan halaman pemanggil.
function siprima_kia_peringatan_bahan(array $bahan, string $kelas, string $gaya = ''): string
{
    if ($bahan['tersedia']) return '';
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    return '<div class="' . $esc($kelas) . '" role="status" style="background:#ffedd5;border-left-color:#ea580c;color:#7c2d12;' . $esc($gaya) . '">'
        . '<strong>Bahan cetak KIA habis:</strong> ' . $esc($bahan['pesan'])
        . ($bahan['catatan'] !== '' ? '<br><em>Catatan petugas:</em> ' . $esc($bahan['catatan']) : '') . '</div>';
}

// Pemberitahuan pada kartu status KIA yang belum diproses: lapor ke front office (kantor) atau pesan kurir (COD).
// Bila bahan cetak habis, diganti peringatan agar pemohon belum datang/memesan kurir.
function siprima_kia_pesan_front_office(array $peta, array $row, string $kelas, bool $petugasDesa = false): string
{
    $status = strtolower((string)($row['status'] ?? ''));
    if (($row['jenis'] ?? '') !== 'kia' || !in_array($status, ['diajukan', 'diproses', 'selesai'], true)) return '';
    $info = $peta[(int)($row['id'] ?? 0)] ?? null;
    if ($info === null || !in_array($info['metode_pengambilan'] ?? '', ['ambil_kantor', 'cod'], true) || !empty($info['hadir_dikonfirmasi_at']) || (string)($info['tahap_pengambilan'] ?? '') !== '') return '';
    $bahan = siprima_kia_bahan_cetak();
    if (!$bahan['tersedia']) return siprima_kia_peringatan_bahan($bahan, $kelas);
    $cod = ($info['metode_pengambilan'] ?? '') === 'cod';
    if ($cod && !empty($info['kurir_dikonfirmasi_at'])) return '';
    $teks = $cod
        ? ($petugasDesa ? 'Untuk kartu fisik, pemohon memilih COD: buka Pengambilan KIA, pesan kurir resmi, lalu unggah screenshot pesanannya.'
            : 'Untuk kartu fisik, Anda memilih COD: buka Pengambilan KIA, pesan kurir resmi (Gojek, Grab, Maxim, atau InDrive), lalu unggah screenshot pesanannya.')
        : ($petugasDesa ? 'Untuk kartu fisik, minta orang tua/wali anak datang ke kantor Disdukcapil dan lapor ke petugas front office. Kartu dicetak setelah petugas mengonfirmasi kehadirannya.'
            : 'Untuk kartu fisik, datang ke kantor Disdukcapil dan lapor ke petugas front office dengan menyebut nama anak. Kartu dicetak setelah petugas mengonfirmasi kehadiran Anda dan nomor antrian loket KIA terbit.');
    if ($status !== 'selesai') $teks .= $cod ? ' Tidak perlu menunggu PDF selesai.' : ' Boleh datang sekarang, tidak perlu menunggu PDF selesai.';
    return '<div class="' . htmlspecialchars($kelas, ENT_QUOTES, 'UTF-8') . '" style="background:#fef3c7;border-left-color:#d97706;color:#78350f">'
        . '<strong>' . ($cod ? 'COD' : 'Ambil di Kantor') . ':</strong> ' . htmlspecialchars($teks, ENT_QUOTES, 'UTF-8') . '</div>';
}

// Tombol Unduh PDF KIA per anak di panel Dokumen kartu status setelah Selesai (tautan token sesi; path tidak tampil).
// data-feedback-* membuat unduhan membuka popup survei (permohonan_feedback_modal.php).
// $peta dari siprima_kia_info_pengambilan() yang sudah dibatasi id_user; butuh functions/document_token.php.
function siprima_kia_kartu_pdf(array $peta, array $row, string $baseDirectory): string
{
    if (($row['jenis'] ?? '') !== 'kia' || strtolower((string)($row['status'] ?? '')) !== 'selesai') return '';
    $info = $peta[(int)($row['id'] ?? 0)] ?? null;
    $unduh = $info === null ? [] : siprima_kia_hasil_unduh($info + ['status' => 'selesai'], $baseDirectory);
    if (!$unduh) return '';
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $html = '<div style="padding:10px 12px;border-radius:8px;background:#f2f6f5;border:1px solid #c6d8d4">'
        . '<div style="font-size:13px;font-weight:700;color:#0f172a;margin-bottom:2px">Dokumen Hasil KIA</div>';
    $terakhir = count($unduh) - 1;
    foreach ($unduh as $i => $pdf) {
        $html .= '<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:6px 0;'
            . ($i < $terakhir ? 'border-bottom:1px solid #dbe5e3' : '') . '">'
            . '<span style="font-weight:600;color:#1f2937;overflow-wrap:anywhere;min-width:0">' . $esc($pdf['nama']) . '</span>'
            . '<a href="' . $esc($pdf['url'] . '&download=1') . '" data-feedback-table="' . KIA_TABEL . '" data-feedback-id="' . (int)$row['id'] . '" aria-label="' . $esc('Unduh PDF KIA ' . $pdf['nama']) . '" style="flex:none;display:inline-flex;align-items:center;gap:6px;'
            . 'min-height:44px;padding:8px 14px;border-radius:10px;background:#c2410c;color:#fff;font-weight:700;text-decoration:none;white-space:nowrap">'
            . '<span aria-hidden="true">⬇</span> Unduh PDF</a></div>';
    }
    return $html . '</div>';
}

// Nama pengambil/penerima pada kartu status setelah tahap terakhir ditandai.
function siprima_kia_pesan_diterima(array $peta, array $row, string $kelas): string
{
    if (($row['jenis'] ?? '') !== 'kia' || strtolower((string)($row['status'] ?? '')) !== 'selesai') return '';
    $info = $peta[(int)($row['id'] ?? 0)] ?? null;
    $nama = (string)($info['nama_pengambil'] ?? '');
    if ($info === null || $nama === '' || !siprima_cetak_ktp_tahap_final($info['tahap_pengambilan'] ?? null)) return '';
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    return '<div class="' . $esc($kelas) . '" style="background:#dcfce7;border-left-color:#16a34a;color:#14532d">'
        . '<strong>' . $esc(siprima_cetak_ktp_label_pengambil($info['metode_pengambilan'] ?? null)) . ':</strong> ' . $esc($nama) . '</div>';
}

/**
 * Bagian "Cara Pengambilan KIA" pada form pengajuan/edit. $isian = ['metode','alamat','no_hp'].
 * Data COD hanya tampil dan wajib bila COD dipilih; server tetap memvalidasi ulang (siprima_cetak_ktp_validasi_pilihan).
 */
function siprima_kia_form_pengambilan(array $isian): void
{
    $esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $metode = (string)($isian['metode'] ?? '');
    ?>
    <h3 class="f-section-title">Cara Pengambilan KIA</h3>
    <fieldset id="ambilPilihan" style="border:0;margin:0;padding:0">
      <legend class="field-label">Pilih cara pengambilan <span style="color:red">*</span></legend>
      <div class="pilihan-radio">
        <?php foreach (siprima_cetak_ktp_metode_options() as $kode => $label): ?>
        <label><input type="radio" name="metode_pengambilan" value="<?= $esc($kode) ?>" required<?= $metode === $kode ? ' checked' : '' ?>> <?= $esc($label) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <p class="helper"><strong>Ambil di Kantor:</strong> setelah permohonan dikirim, Anda boleh datang ke kantor Disdukcapil kapan saja (tidak perlu menunggu PDF selesai) dan lapor ke petugas front office. Nomor antrian loket KIA terbit saat kehadiran Anda dikonfirmasi; PDF KIA menyusul di menu Status Permohonan.</p>
    <p class="helper"><strong>COD:</strong> setelah permohonan dikirim, pesan kurir resmi (Gojek, Grab, Maxim, atau InDrive), unggah screenshot pesanannya di menu Status Permohonan (Pengambilan KIA), lalu kurir lapor ke petugas front office di kantor. Kartu diserahkan kepada kurir setelah data KIA selesai diproses. Ongkos dibayar langsung kepada kurir.</p>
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
 * Kartu satu anak: nama, NIK, tanggal lahir, dan slot berkasnya. $nomor null = isi <template> untuk JS.
 * $o: asal (indeks anak di data tersimpan, mode edit), edit, dokumen (dokumen tersimpan anak ini [indeks => dokumen]), urlFn.
 * Slot pasfoto diaktifkan JS bila usia anak >= 5 tahun; server tetap yang menentukan berkas wajib.
 */
function siprima_kia_kartu_anak(array $a, ?int $nomor, array $o = []): void
{
    $esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $edit = !empty($o['edit']);
    $indeks = $nomor === null ? 0 : $nomor - 1;
    $uid = 'a' . $indeks . '_' . bin2hex(random_bytes(3));
    ?>
    <div class="pemilik-kartu anak-kartu">
      <div class="pemilik-kepala">
        <strong>Anak <span class="pemilik-nomor"><?= $nomor === null ? '' : (int)$nomor ?></span></strong>
        <button type="button" class="btn-hapus-pemilik">Hapus</button>
      </div>
      <input type="hidden" name="anak_asal[]" value="<?= isset($o['asal']) ? (int)$o['asal'] : '' ?>">
      <div class="form-grid-2">
        <div>
          <label class="field-label" for="an_<?= $esc($uid) ?>">Nama Lengkap Anak <span style="color:red">*</span></label>
          <input type="text" id="an_<?= $esc($uid) ?>" name="anak_nama[]" class="input" value="<?= $esc($a['nama'] ?? '') ?>"
                 maxlength="100" placeholder="Sesuai akta kelahiran" required>
        </div>
        <div>
          <label class="field-label" for="ak_<?= $esc($uid) ?>">NIK Anak <span style="color:red">*</span></label>
          <input type="text" id="ak_<?= $esc($uid) ?>" name="anak_nik[]" class="input" value="<?= $esc($a['nik'] ?? '') ?>"
                 maxlength="16" inputmode="numeric" pattern="[0-9]{16}" title="Harus 16 digit angka" placeholder="16 digit NIK (lihat KK)" required
                 oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 16)">
        </div>
        <div>
          <label class="field-label" for="at_<?= $esc($uid) ?>">Tanggal Lahir <span style="color:red">*</span></label>
          <input type="date" id="at_<?= $esc($uid) ?>" name="anak_tgl[]" class="input anak-tgl" value="<?= $esc($a['tanggal_lahir'] ?? '') ?>"
                 max="<?= $esc(date('Y-m-d')) ?>" required>
        </div>
      </div>
      <div class="f-doc-group">
        <h4 class="f-doc-group__judul"><i class="fas fa-exclamation-circle"></i> Dokumen Anak Ini</h4>
        <?php foreach (siprima_kia_dokumen_per_anak() as $type => $label): ?>
          <?php
          $ada = [];
          foreach ($o['dokumen'] ?? [] as $i => $d) if (($d['type'] ?? '') === $type) $ada[$i] = $d;
          siprima_cetak_ktp_slot($type, $label, $nomor === null ? null : $indeks, $uid . '_' . $type, $edit, $ada, $o['urlFn'] ?? null);
          ?>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
}
