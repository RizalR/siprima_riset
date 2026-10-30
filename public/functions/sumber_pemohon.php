<?php
// Lencana sumber pengajuan dari peran akun pemilik: LINE (pemohon umum), ADD (petugas desa), atau KIOSK (kiosk kantor).
// Dipakai halaman operator Proses Pengajuan, Cetak KTP-el, dan Konsultasi Data (CSS: css/proses_pengajuan.css).
function sumberPemohonBadge(?string $role): string {
    $sumber = [
        'user' => ['sumber-line', '../assets/line-40.png', 'LINE', 'Pemohon Umum'],
        'petugas_desa' => ['sumber-add', '../assets/add-40.png', 'ADD', 'Petugas Desa'],
        'kiosk' => ['sumber-kiosk', null, 'KIOSK', 'Kiosk Kantor'],
    ][$role ?? ''] ?? null;
    if ($sumber === null) return '';
    [$kelas, $logo, $kode, $ket] = $sumber;
    // Di tabel HP hanya kode (LINE/ADD) yang tampil; keterangan disembunyikan lewat CSS, tetap ada di title.
    return '<span class="sumber-pemohon ' . $kelas . '" title="' . $kode . ' - ' . $ket . '">'
        . ($logo !== null ? '<img src="' . $logo . '" alt="" width="20" height="20">' : '')
        . $kode . '<span class="sumber-ket"> &middot; ' . $ket . '</span></span>';
}
