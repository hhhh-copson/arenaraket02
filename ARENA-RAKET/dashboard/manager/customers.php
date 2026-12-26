<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'arena_dashboard.php';
$manager = arenaRequireDashboardRole(['ADMIN', 'MANAGER']);
$database = getArenaDatabaseConnection();
if (!isset($_SESSION['arena_csrf_token']) || !is_string($_SESSION['arena_csrf_token'])) {
    $_SESSION['arena_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['arena_csrf_token'];
$statement = $database->query(
    "SELECT id, nama_lengkap, username, email, no_hp, created_at
     FROM users WHERE role = 'CUSTOMER' AND status = 'AKTIF'
     ORDER BY nama_lengkap, id"
);
$customers = $statement->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Data pelanggan — ARENA RAKET</title>
  <link rel="stylesheet" href="../../sportify/style.css">
  <style>body{background:#f5f7f6}.customers-page{width:min(1100px,calc(100% - 36px));margin:28px auto}.customers-head{display:flex;align-items:center;justify-content:space-between;gap:16px}@media(max-width:600px){.customers-head{align-items:flex-start;flex-direction:column}}</style>
</head>
<body>
  <main class="customers-page">
    <form class="page-logout" method="post" action="../../logout.php"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="topbar-logout" type="submit">⎋ Keluar / ganti akun</button></form>
    <div class="customers-head"><div><p class="eyebrow">ARENA RAKET / MANAGER</p><h1>Data pelanggan</h1><p class="form-hint"><?= count($customers) ?> akun Pengguna aktif.</p></div><a class="secondary-button" href="<?= $manager['role'] === 'ADMIN' ? '../admin/index.php' : 'index.php' ?>">← Kembali ke dashboard</a></div>
    <section class="panel table-panel">
      <div class="panel-head"><div><h2>Pelanggan aktif</h2><p>Data akun pelanggan yang tersimpan di ARENA RAKET</p></div></div>
      <div class="table-wrap"><table><thead><tr><th>Nama lengkap</th><th>Username</th><th>Email</th><th>Nomor HP</th><th>Terdaftar</th></tr></thead><tbody>
      <?php foreach ($customers as $customer): ?>
        <tr><td><strong><?= htmlspecialchars($customer['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></strong></td><td><?= htmlspecialchars($customer['username'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($customer['no_hp'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars(substr((string) $customer['created_at'], 0, 10), ENT_QUOTES, 'UTF-8') ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$customers): ?><tr><td colspan="5"><div class="empty-state">Belum ada pelanggan aktif.</div></td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
  </main>
</body>
</html>
