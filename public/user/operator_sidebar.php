<?php
// Sidebar bersama halaman operator (dashboard, proses pengajuan, Cetak KTP-el, KIA, Konsultasi Data, riwayat,
// formulir). Bukan entry point: guard session/role ada di file pemanggil. Gaya: css/operator_bersama.css.
// $operatorHalamanAktif : kunci menu aktif (lihat $menuOperator).
// $operatorLogoutLangsung: true = tautan ../logout.php (halaman tanpa modal logout); default tombol #logoutBtn.
if (!isset($_SESSION) || (string)($_SESSION['role'] ?? '') !== 'operator') {
    http_response_code(403);
    exit('Akses ditolak.');
}
$operatorHalamanAktif = (string)($operatorHalamanAktif ?? '');
$ikonOperator = static function (string $nama): string {
    $jalur = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'proses' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5h13L22 12v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-6z"/>',
        'ktp' => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="12" r="2.5"/><path d="M13 10h5M13 14h3"/>',
        'kia' => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="11" r="2"/><path d="M5 16c.6-1.4 1.7-2 3-2s2.4.6 3 2M14 10h4"/>',
        'konsultasi' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'sip_mantap' => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'riwayat' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'dokumen' => '<path d="M4 4h16v16H4z"/><path d="m4 6 8 6 8-6"/>',
        'formulir' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
    ][$nama] ?? '';
    return '<svg class="menu-ikon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $jalur . '</svg>';
};
$menuOperator = [
    'Pelayanan' => [
        'dashboard' => ['dashboard_operator.php', 'Dashboard', 'dashboard'],
        'proses' => ['proses_pengajuan.php', 'Proses Pengajuan', 'proses'],
        'ktp' => ['proses_cetak_ktp.php', 'Cetak KTP-el', 'ktp'],
        'kia' => ['proses_kia.php', 'KIA', 'kia'],
    ],
    'Monitoring & Arsip' => [
        'riwayat' => ['riwayat_operator.php', 'Riwayat', 'riwayat'],
        'dokumen' => ['dokumen_email_belum_masuk.php', 'Dokumen Belum Diterima', 'dokumen'],
        'formulir' => ['formulir_operator.php', 'Formulir Kependudukan', 'formulir'],
    ],
];
// Konsultasi Data dan SIP MANTAP hanya untuk operator kecamatan (halamannya sendiri juga membatasi).
if (($_SESSION['operator_type'] ?? '') === 'kecamatan' || $operatorHalamanAktif === 'konsultasi') {
    $menuOperator['Pelayanan']['konsultasi'] = ['proses_konsultasi_data.php', 'Konsultasi Data', 'konsultasi'];
}
if (($_SESSION['operator_type'] ?? '') === 'kecamatan' || $operatorHalamanAktif === 'sip_mantap') {
    $menuOperator['Pelayanan']['sip_mantap'] = ['proses_sip_mantap.php', 'SIP MANTAP', 'sip_mantap'];
}
$escOperator = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
    <aside class="sidebar"<?= !empty($operatorSidebarId) ? ' id="' . $escOperator((string)$operatorSidebarId) . '"' : '' ?>>
        <div class="logo">Operator Dukcapil</div>
        <nav class="menu-operator" aria-label="Menu operator">
            <?php foreach ($menuOperator as $judulGrup => $itemGrup): ?>
            <div class="menu-judul"><?= $escOperator($judulGrup) ?></div>
            <ul>
                <?php foreach ($itemGrup as $kunci => [$href, $label, $ikon]): ?>
                <?php $aktif = $kunci === $operatorHalamanAktif; ?>
                <li<?= $aktif ? ' class="active"' : '' ?>><a href="<?= $escOperator($href) ?>"<?= $aktif ? ' aria-current="page"' : '' ?>><?= $ikonOperator($ikon) ?><span><?= $escOperator($label) ?></span></a></li>
                <?php endforeach; ?>
            </ul>
            <?php endforeach; ?>
            <ul>
                <?php if (!empty($operatorLogoutLangsung)): ?>
                <li class="menu-logout"><a href="../logout.php"><?= $ikonOperator('logout') ?><span>Logout</span></a></li>
                <?php else: ?>
                <li id="logoutBtn" class="menu-logout" role="button" tabindex="0" onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); this.click(); }"><?= $ikonOperator('logout') ?><span>Logout</span></li>
                <?php endif; ?>
            </ul>
        </nav>
    </aside>
