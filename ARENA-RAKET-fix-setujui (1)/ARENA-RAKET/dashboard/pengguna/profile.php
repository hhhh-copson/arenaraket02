<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'arena_dashboard.php';
$customer = arenaRequireDashboardRole(['CUSTOMER']);
$database = getArenaDatabaseConnection();
if (!isset($_SESSION['arena_csrf_token']) || !is_string($_SESSION['arena_csrf_token'])) {
    $_SESSION['arena_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['arena_csrf_token'];
$error = '';
$saved = false;
$passwordSaved = false;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($csrfToken, $token)) {
        $error = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } elseif (($_POST['action'] ?? '') === 'password') {
        $current = is_string($_POST['password_lama'] ?? null) ? $_POST['password_lama'] : '';
        $new = is_string($_POST['password_baru'] ?? null) ? $_POST['password_baru'] : '';
        $confirm = is_string($_POST['password_ulang'] ?? null) ? $_POST['password_ulang'] : '';
        $check = $database->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
        $check->execute([':id' => $customer['id']]);
        $hash = $check->fetchColumn();
        if (!is_string($hash) || !password_verify($current, $hash)) {
            $error = 'Kata sandi lama salah.';
        } elseif (strlen($new) < 8 || strlen($new) > 72 || $new !== $confirm) {
            $error = 'Kata sandi baru harus 8–72 karakter dan sama dengan pengulangannya.';
        } else {
            $update = $database->prepare('UPDATE users SET password = :password WHERE id = :id');
            $update->execute([':password' => password_hash($new, PASSWORD_DEFAULT), ':id' => $customer['id']]);
            session_regenerate_id(true);
            $passwordSaved = true;
        }
    } else {
        $name = is_string($_POST['nama_lengkap'] ?? null) ? trim($_POST['nama_lengkap']) : '';
        $username = is_string($_POST['username'] ?? null) ? strtolower(trim($_POST['username'])) : '';
        $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
        $phone = is_string($_POST['no_hp'] ?? null) ? trim($_POST['no_hp']) : '';
        if (
            $name === '' || strlen($name) > 100 || preg_match('//u', $name) !== 1
            || !preg_match('/\A[a-z0-9_.-]{3,40}\z/', $username)
            || strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || !preg_match('/\A[0-9+(). -]{8,20}\z/', $phone)
        ) {
            $error = 'Periksa kembali nama, username, email, dan nomor HP.';
        } else {
            try {
                $update = $database->prepare(
                    'UPDATE users SET nama_lengkap = :name, username = :username, email = :email, no_hp = :phone
                     WHERE id = :id AND role = :role'
                );
                $update->execute([
                    ':name' => $name,
                    ':username' => $username,
                    ':email' => $email,
                    ':phone' => $phone,
                    ':id' => $customer['id'],
                    ':role' => 'CUSTOMER',
                ]);
                $_SESSION['arena_user']['name'] = $name;
                $_SESSION['arena_user']['email'] = $email;
                $customer['name'] = $name;
                $customer['email'] = $email;
                $saved = true;
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') {
                    $error = 'Email atau username sudah digunakan akun lain.';
                } else {
                    error_log('ARENA RAKET: customer profile update failed: ' . $exception->getMessage());
                    $error = 'Profil gagal disimpan. Periksa log Apache.';
                }
            }
        }
    }
}

$query = $database->prepare('SELECT nama_lengkap, username, email, no_hp FROM users WHERE id = :id LIMIT 1');
$query->execute([':id' => $customer['id']]);
$profile = $query->fetch(PDO::FETCH_ASSOC);
if (!is_array($profile)) {
    http_response_code(404);
    exit('Profil tidak ditemukan.');
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Profil saya — ARENA RAKET</title>
  <link rel="stylesheet" href="../../sportify/style.css">
  <style>body{background:#f5f7f6}.profile-page{width:min(760px,calc(100% - 36px));margin:28px auto}.profile-head{display:flex;align-items:center;justify-content:space-between;gap:16px}.users-error,.users-notice{padding:12px;border-radius:7px}.users-error{background:#fff1ef;color:#a33d3d}.users-notice{background:#eef5e9;color:#42623f}@media(max-width:600px){.profile-head{align-items:flex-start;flex-direction:column}}</style>
</head>
<body>
  <main class="profile-page">
    <form class="page-logout" method="post" action="../../logout.php"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="topbar-logout" type="submit">⎋ Keluar / ganti akun</button></form>
    <div class="profile-head"><div><p class="eyebrow">ARENA RAKET / PENGGUNA</p><h1>Profil saya</h1><p class="form-hint">Perbarui informasi akun Anda.</p></div><a class="secondary-button" href="index.php">← Kembali ke dashboard</a></div>
    <?php if ($error !== ''): ?><p class="users-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php if ($saved): ?><p class="users-notice" role="status">Profil berhasil diperbarui.</p><?php endif; ?>
    <?php if ($passwordSaved): ?><p class="users-notice" role="status">Kata sandi berhasil diganti.</p><?php endif; ?>
    <section class="panel settings-card">
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <div class="form-grid">
          <div class="form-field full"><label for="nama_lengkap">Nama lengkap</label><input id="nama_lengkap" name="nama_lengkap" value="<?= htmlspecialchars($profile['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?>" maxlength="100" required></div>
          <div class="form-field"><label for="username">Username</label><input id="username" name="username" value="<?= htmlspecialchars($profile['username'], ENT_QUOTES, 'UTF-8') ?>" minlength="3" maxlength="40" pattern="[A-Za-z0-9_.\-]+" required></div>
          <div class="form-field"><label for="email">Email</label><input id="email" name="email" type="email" value="<?= htmlspecialchars($profile['email'], ENT_QUOTES, 'UTF-8') ?>" maxlength="190" required></div>
          <div class="form-field"><label for="no_hp">Nomor HP</label><input id="no_hp" name="no_hp" type="tel" value="<?= htmlspecialchars($profile['no_hp'], ENT_QUOTES, 'UTF-8') ?>" pattern="(?:[0-9+]|&#92;x28|&#92;x29|&#92;x2E|&#92;x20|&#92;x2D){8,20}" required></div>
        </div>
        <div class="modal-actions"><button class="primary-button" type="submit">Simpan profil</button></div>
      </form>
    </section>
    <section class="panel settings-card" style="margin-top:16px">
      <h2>Ganti kata sandi</h2>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="password">
        <div class="form-grid">
          <div class="form-field full"><label for="password_lama">Kata sandi lama</label><input id="password_lama" name="password_lama" type="password" autocomplete="current-password" maxlength="72" required></div>
          <div class="form-field"><label for="password_baru">Kata sandi baru</label><input id="password_baru" name="password_baru" type="password" autocomplete="new-password" maxlength="72" minlength="8" required></div>
          <div class="form-field"><label for="password_ulang">Ulangi kata sandi baru</label><input id="password_ulang" name="password_ulang" type="password" autocomplete="new-password" maxlength="72" minlength="8" required></div>
        </div>
        <div class="modal-actions"><button class="primary-button" type="submit">Ganti kata sandi</button></div>
      </form>
    </section>
  </main>
</body>
</html>
