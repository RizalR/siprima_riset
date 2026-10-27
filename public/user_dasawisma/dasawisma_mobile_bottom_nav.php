<?php
$_dwNavPage = basename((string)($_SERVER['PHP_SELF'] ?? ''));
$_dwNavItems = [
    'dasawisma_dashboard.php' => ['Dashboard', 'M3 10.8 12 3l9 7.8|M5.5 9.5V21h13V9.5|M9.5 21v-6h5v6', []],
    'dasawisma_lapor_peristiwa.php' => ['Lapor', 'M12 8v8M8 12h8', ['dasawisma_lapor_peristiwa.php']],
    'dasawisma_status_laporan.php' => ['Status', 'M6 5h12v16H6z|m9 13 2 2 4-5', ['dasawisma_status_laporan.php', 'dasawisma_edit_laporan.php']],
    'dasawisma_profil.php' => ['Profil', 'M4.5 21a7.5 7.5 0 0 1 15 0', []],
    'dasawisma_faq.php' => ['FAQ', 'M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01', []],
];
?>
<nav class="mobile-bottom-nav" aria-label="Navigasi utama petugas dasawisma">
    <?php foreach ($_dwNavItems as $_dwNavHref => [$_dwNavLabel, $_dwNavPaths, $_dwNavAlias]): ?>
        <?php $_dwNavActive = $_dwNavPage === $_dwNavHref || in_array($_dwNavPage, $_dwNavAlias, true); ?>
        <a href="<?= $_dwNavHref ?>" class="mobile-bottom-nav__item<?= $_dwNavActive ? ' is-active' : '' ?>"<?= $_dwNavActive ? ' aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <?php foreach (explode('|', $_dwNavPaths) as $_dwNavPath): ?><path d="<?= $_dwNavPath ?>"></path><?php endforeach; ?>
            </svg>
            <span><?= htmlspecialchars($_dwNavLabel, ENT_QUOTES, 'UTF-8') ?></span>
        </a>
    <?php endforeach; ?>
</nav>
<?php unset($_dwNavPage, $_dwNavItems, $_dwNavHref, $_dwNavLabel, $_dwNavPaths, $_dwNavAlias, $_dwNavActive, $_dwNavPath); ?>
