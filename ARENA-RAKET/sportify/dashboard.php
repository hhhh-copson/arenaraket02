<?php
$arenaRoleNames = ['ADMIN' => 'Administrator', 'MANAGER' => 'Manager', 'CUSTOMER' => 'Pelanggan'];
$arenaRoleName = $arenaRoleNames[$arenaDashboardRole] ?? 'Pengguna';
$arenaInitials = implode('', array_map(static fn (string $part): string => strtoupper(substr($part, 0, 1)), array_slice(preg_split('/\s+/', trim($arenaDashboardUser['name'])) ?: [], 0, 2)));
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#205a43">
  <title>Dashboard <?= htmlspecialchars($arenaRoleName, ENT_QUOTES, 'UTF-8') ?> — ARENA RAKET</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../../sportify/style.css?v=20261225-2">
</head>
<body>
  <div class="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="Navigasi utama">
      <a class="brand" href="index.php" aria-label="ARENA RAKET">
        <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 13.2 9.2 4l3.1 5.2L9.1 16H4Zm7.6 6.8 4.7-8.3 3.7 6.2-1.2 2.1h-7.2Zm5.3-16h2.3L23 12l-2.2 3.8-3.8-6.4L14.9 6l2-2Z"/></svg></span>
        <span class="brand-copy"><strong>ARENA RAKET</strong><small>SPORTS CENTER</small></span>
      </a>
      <p class="sidebar-label">MENU <?= htmlspecialchars(strtoupper($arenaRoleName), ENT_QUOTES, 'UTF-8') ?></p>
      <nav class="side-nav" id="sideNav"></nav>
      <?php if ($arenaDashboardRole === 'ADMIN'): ?>
        <nav class="side-nav role-nav"><a class="side-link" href="users.php"><span class="nav-icon">♙</span><span>Kelola akun</span></a></nav>
      <?php elseif ($arenaDashboardRole === 'MANAGER'): ?>
        <nav class="side-nav role-nav"><a class="side-link" href="customers.php"><span class="nav-icon">♙</span><span>Data pelanggan</span></a></nav>
      <?php elseif ($arenaDashboardRole === 'CUSTOMER'): ?>
        <nav class="side-nav role-nav"><a class="side-link" href="profile.php"><span class="nav-icon">♙</span><span>Profil saya</span></a></nav>
      <?php endif; ?>
      <div class="sidebar-bottom">
        <div class="help-card"><span class="help-icon">i</span><strong>Butuh bantuan?</strong><p>Hubungi administrator untuk bantuan akses.</p><a href="mailto:bantuan@arenaraket.id">Hubungi kami <span>→</span></a></div>
        <div class="profile-button">
          <span class="avatar"><?= htmlspecialchars($arenaInitials ?: 'AR', ENT_QUOTES, 'UTF-8') ?></span>
          <span class="profile-copy"><strong><?= htmlspecialchars($arenaDashboardUser['name'], ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars($arenaRoleName, ENT_QUOTES, 'UTF-8') ?></small></span>
        </div>
        <button class="logout-button" id="logoutButton" type="button">Keluar dari akun <span>→</span></button>
      </div>
    </aside>
    <div class="mobile-overlay" id="mobileOverlay"></div>
    <section class="main-shell">
      <header class="topbar">
        <button class="icon-button mobile-menu" id="menuToggle" type="button" aria-label="Buka navigasi">☰</button>
        <div class="breadcrumbs"><span>ARENA RAKET</span><span class="crumb-slash">/</span><strong id="crumbLabel">Dashboard</strong></div>
        <div class="topbar-actions">
          <label class="search-box" for="globalSearch"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6"/><path d="m16 16 4 4"/></svg><input id="globalSearch" type="search" placeholder="Cari lapangan atau reservasi" autocomplete="off"><kbd>Ctrl K</kbd></label>
          <button class="icon-button notification-button" id="notificationButton" type="button" aria-label="Notifikasi"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Z"/><path d="M10 21h4"/></svg><span class="notification-dot" id="notificationDot" hidden></span></button>
          <span class="top-user"><span class="avatar"><?= htmlspecialchars($arenaInitials ?: 'AR', ENT_QUOTES, 'UTF-8') ?></span><span><?= htmlspecialchars($arenaDashboardUser['name'], ENT_QUOTES, 'UTF-8') ?></span></span>
          <button class="topbar-logout" id="topLogoutButton" type="button" title="Keluar / ganti akun">⎋ <span>Ganti akun</span></button>
        </div>
      </header>
      <main class="page-content" id="pageContent"></main>
      <footer class="app-footer">© <span id="currentYear"></span> ARENA RAKET <span>•</span> SPORTS CENTER</footer>
    </section>
  </div>
  <dialog class="modal" id="modal"><div class="modal-card"><div class="modal-heading"><div><p class="eyebrow" id="modalEyebrow">ARENA RAKET</p><h2 id="modalTitle"></h2></div><button class="icon-button modal-close" id="modalClose" type="button" aria-label="Tutup">×</button></div><div id="modalContent"></div></div></dialog>
  <div class="toast-region" id="toastRegion" aria-live="polite"></div>
  <script>window.ARENA_BASE_URL = <?= json_encode(rtrim(arenaProjectUrl(''), '/') . '/', JSON_UNESCAPED_SLASHES) ?>;</script>
  <script src="../../sportify/script.js?v=20261226"></script>
</body>
</html>
