<?php
// Menu sidebar bersama halaman admin. Bukan entry point: guard admin_only.php ada di file pemanggil.
// Dipanggil di dalam <aside class="sidebar"> setelah .logo; menggantikan <nav> lama. Menu aktif dari nama skrip.
// $adminLogoutLangsung: true = tautan ../logout.php (halaman tanpa modal logout); default tombol #logoutBtn.
// Stylesheet ikut dimuat di sini (link di body sah untuk rel=stylesheet) agar <head> tiap halaman tidak berubah.
if (!isset($_SESSION) || (string)($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}
$adminHalamanAktif = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
$ikonAdmin = static function (string $nama): string {
    $jalur = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'pengguna' => '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-3.9 3.1-7 7-7s7 3.1 7 7M16 4.1a4 4 0 0 1 0 7.8M22 21c0-3-1.8-5.5-4.5-6.5"/>',
        'kunci' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'verifikasi' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        'laporan' => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>',
        'kinerja' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'dokumen' => '<path d="M4 4h16v16H4z"/><path d="m4 6 8 6 8-6"/>',
        'pkk' => '<path d="M3 10 12 3l9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'tanggapan' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'pengaduan' => '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17h.01"/>',
        'formulir' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
        'formulir_digital' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 8h10M7 12h10M7 16h6"/>',
        'pengaturan' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1"/>',
        'aktivasi' => '<path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.8 0"/>',
        'kapasitas' => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
    ][$nama] ?? '';
    return '<svg class="menu-ikon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $jalur . '</svg>';
};
$menuAdmin = [
    'Utama' => [
        ['dashboard_admin.php', 'Dashboard', 'dashboard'],
    ],
    'Pengguna' => [
        ['manajemen_operator.php', 'Manajemen Pengguna', 'pengguna'],
        ['reset_password.php', 'Reset Password Pengguna', 'kunci'],
        ['verifikasi_pendaftaran.php', 'Verifikasi Pendaftaran', 'verifikasi'],
    ],
    'Monitoring & Laporan' => [
        ['laporan_admin.php', 'Laporan & Analisis', 'laporan'],
        ['kinerja_operator.php', 'Kinerja Operator', 'kinerja'],
        ['dokumen_belum_diterima.php', 'Dokumen Belum Diterima', 'dokumen'],
        ['sip_pkk.php', 'SIP PKK', 'pkk'],
        ['tanggapan_pemohon.php', 'Survei & Tanggapan', 'tanggapan'],
        ['whistleblowing.php', 'Whistleblowing', 'pengaduan'],
    ],
    'Layanan & Sistem' => [
        ['formulir.php', 'Formulir Kependudukan', 'formulir'],
        ['manajemen_formulir_digital.php', 'Manajemen Formulir Digital', 'formulir_digital'],
        ['pengaturan_layanan.php', 'Pengaturan Layanan', 'pengaturan'],
        ['aktivasi_layanan.php', 'Aktivasi Layanan', 'aktivasi'],
        ['kapasitas.php', 'Kapasitas Penyimpanan', 'kapasitas'],
    ],
];
$escAdmin = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<link rel="stylesheet" href="css/admin_sidebar.css?v=20261203-2">
<nav class="menu-admin" aria-label="Menu admin">
    <?php foreach ($menuAdmin as $judulGrup => $itemGrup): ?>
    <div class="menu-judul"><?= $escAdmin($judulGrup) ?></div>
    <ul>
        <?php foreach ($itemGrup as [$href, $label, $ikon]): ?>
        <?php $aktif = $href === $adminHalamanAktif; ?>
        <li<?= $aktif ? ' class="active"' : '' ?>><a href="<?= $escAdmin($href) ?>"<?= $aktif ? ' aria-current="page"' : '' ?>><?= $ikonAdmin($ikon) ?><span><?= $escAdmin($label) ?></span></a></li>
        <?php endforeach; ?>
    </ul>
    <?php endforeach; ?>
    <ul>
        <?php if (!empty($adminLogoutLangsung)): ?>
        <li class="logout-item"><a href="../logout.php"><?= $ikonAdmin('logout') ?><span>Logout</span></a></li>
        <?php else: ?>
        <li class="logout-item"><button type="button" id="logoutBtn" class="sidebar-btn"><?= $ikonAdmin('logout') ?><span>Logout</span></button></li>
        <?php endif; ?>
    </ul>
</nav>
