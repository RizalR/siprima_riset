<?php
// Lencana sumber pengajuan dari peran akun pemilik: LINE (pemohon umum) atau ADD (petugas desa).
// Dipakai halaman operator Proses Pengajuan, Cetak KTP-el, dan Konsultasi Data (CSS: css/proses_pengajuan.css).
function sumberPemohonBadge(?string $role): string {
    $sumber = [
        'user' => ['sumber-line', '../assets/line-40.png', 'LINE', 'Pemohon Umum'],
        'petugas_desa' => ['sumber-add', '../assets/add-40.png', 'ADD', 'Petugas Desa'],
    ][$role ?? ''] ?? null;
    if ($sumber === null) return '';
    [$kelas, $logo, $kode, $ket] = $sumber;
    // Di tabel HP hanya kode (LINE/ADD) yang tampil; keterangan disembunyikan lewat CSS, tetap ada di title.
    return '<span class="sumber-pemohon ' . $kelas . '" title="' . $kode . ' - ' . $ket . '"><img src="' . $logo . '" alt="" width="20" height="20">'
        . $kode . '<span class="sumber-ket"> &middot; ' . $ket . '</span></span>';
}
