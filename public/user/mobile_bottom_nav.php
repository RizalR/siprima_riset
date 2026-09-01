<?php
$mobile_nav_current_page = basename((string)($_SERVER['PHP_SELF'] ?? ''));
$mobile_nav_ajukan_pages = [
    'ajukan_permohonan.php',
    'lapor_peristiwa.php',
    'kk.php',
    'pindah_alamat.php',
    'pindah_online.php',
    'akta_kelahiran.php',
    'akta_kematian.php',
    'generate_nama_bayi.php',
    'edit_lapor_peristiwa.php',
    'edit_kk.php',
    'edit_pindah_alamat.php',
    'edit_pindah_online.php',
    'edit_permohonan_akta_kelahiran.php',
    'edit_permohonan_akta_kematian.php',
];

$mobile_nav_active_page = in_array($mobile_nav_current_page, $mobile_nav_ajukan_pages, true)
    ? 'ajukan_permohonan.php'
    : $mobile_nav_current_page;

$mobile_nav_item_class = static function (string $page) use ($mobile_nav_active_page): string {
    return 'mobile-bottom-nav__item' . ($mobile_nav_active_page === $page ? ' is-active' : '');
};

$mobile_nav_current_attribute = static function (string $page) use ($mobile_nav_active_page): string {
    return $mobile_nav_active_page === $page ? ' aria-current="page"' : '';
};
?>
<nav class="mobile-bottom-nav" aria-label="Navigasi utama pengguna">
    <a href="dashboard_user.php" class="<?= $mobile_nav_item_class('dashboard_user.php') ?>"<?= $mobile_nav_current_attribute('dashboard_user.php') ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M3 10.8 12 3l9 7.8"></path>
            <path d="M5.5 9.5V21h13V9.5"></path>
            <path d="M9.5 21v-6h5v6"></path>
        </svg>
        <span>Dashboard</span>
    </a>
    <a href="ajukan_permohonan.php" class="<?= $mobile_nav_item_class('ajukan_permohonan.php') ?>"<?= $mobile_nav_current_attribute('ajukan_permohonan.php') ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="12" cy="12" r="9"></circle>
            <path d="M12 8v8M8 12h8"></path>
        </svg>
        <span>Ajukan</span>
    </a>
    <a href="status_permohonan.php" class="<?= $mobile_nav_item_class('status_permohonan.php') ?>"<?= $mobile_nav_current_attribute('status_permohonan.php') ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M8 4h8"></path>
            <path d="M9 3h6v3H9z"></path>
            <path d="M6 5h12v16H6z"></path>
            <path d="m9 13 2 2 4-5"></path>
        </svg>
        <span>Status</span>
    </a>
    <a href="formulir_user.php" class="<?= $mobile_nav_item_class('formulir_user.php') ?>"<?= $mobile_nav_current_attribute('formulir_user.php') ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M6 3h8l4 4v14H6z"></path>
            <path d="M14 3v5h4M9 12h6M9 16h6"></path>
        </svg>
        <span>Formulir</span>
    </a>
    <a href="profil.php" class="<?= $mobile_nav_item_class('profil.php') ?>"<?= $mobile_nav_current_attribute('profil.php') ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="12" cy="8" r="4"></circle>
            <path d="M4.5 21a7.5 7.5 0 0 1 15 0"></path>
        </svg>
        <span>Profil</span>
    </a>
</nav>
