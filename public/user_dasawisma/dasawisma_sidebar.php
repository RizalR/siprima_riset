<?php
$_dwSidebarPage = basename((string)($_SERVER['PHP_SELF'] ?? ''));
$_dwSidebarPageMap = [
  'dasawisma_dashboard.php' => 'dashboard',
  'dasawisma_lapor_peristiwa.php' => 'lapor',
  'dasawisma_status_laporan.php' => 'status',
  'dasawisma_edit_laporan.php' => 'status',
  'dasawisma_profil.php' => 'profil',
  'dasawisma_faq.php' => 'faq',
];
$_dwSidebarActive = (string)($_dwSidebarPageMap[$_dwSidebarPage] ?? '');
$_dwSidebarItems = [
  'dashboard' => ['Dashboard', 'dasawisma_dashboard.php'],
  'lapor' => ['Laporkan Peristiwa', 'dasawisma_lapor_peristiwa.php'],
  'status' => ['Status Laporan', 'dasawisma_status_laporan.php'],
  'profil' => ['Profil', 'dasawisma_profil.php'],
  'faq' => ['FAQ & Panduan', 'dasawisma_faq.php'],
];
?>
<aside class="sidebar user-sidebar" aria-label="Navigasi petugas dasawisma">
  <div class="logo sidebar-brand">
    <img class="sidebar-brand__logo" src="../assets/logo sip pkk.png" alt="Logo SIP PKK">
    <span class="sidebar-brand__text">Sistem Informasi Pelaporan Peristiwa Kependudukan Kolaboratif</span>
    <span class="sidebar-brand__short">(SIP PKK)</span>
  </div>
  <nav class="user-sidebar__nav">
    <ul>
      <?php foreach ($_dwSidebarItems as $_dwSidebarKey => $_dwSidebarItem): ?>
        <li class="<?= $_dwSidebarActive === $_dwSidebarKey ? 'active' : '' ?>">
          <a href="<?= htmlspecialchars($_dwSidebarItem[1], ENT_QUOTES, 'UTF-8') ?>"<?= $_dwSidebarActive === $_dwSidebarKey ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($_dwSidebarItem[0], ENT_QUOTES, 'UTF-8') ?></a>
        </li>
      <?php endforeach; ?>
      <li class="user-sidebar__logout-item">
        <button type="button" id="logoutBtn" class="user-sidebar__logout-button">Logout</button>
      </li>
    </ul>
  </nav>
</aside>
<?php
unset($_dwSidebarPage, $_dwSidebarPageMap, $_dwSidebarActive, $_dwSidebarItems, $_dwSidebarKey, $_dwSidebarItem);
?>
