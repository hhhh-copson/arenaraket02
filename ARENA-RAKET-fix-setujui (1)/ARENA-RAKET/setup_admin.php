<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'arena_database.php';

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Penyiapan Admin hanya dapat dilakukan dari komputer server.');
}

session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict',
    'path' => '/',
]);
session_start();
if (!isset($_SESSION['arena_setup_csrf'])) {
    $_SESSION['arena_setup_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$complete = false;
$database = null;
try {
    $database = getArenaDatabaseConnection();
    $complete = (int) $database->query("SELECT COUNT(*) FROM users WHERE role = 'ADMIN'")->fetchColumn() > 0;
} catch (PDOException | RuntimeException $exception) {
    error_log('ARENA RAKET: initial Admin setup failed: ' . $exception->getMessage());
    $error = 'Database arena_raket belum siap. Impor database/1_DATABASE_BARU_hapus_dan_buat_ulang.sql melalui phpMyAdmin, lalu muat ulang halaman ini.';
}

if (!$complete && $error === '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['arena_setup_csrf'], $token)) {
        $error = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } else {
        $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
        $username = is_string($_POST['username'] ?? null) ? strtolower(trim($_POST['username'])) : '';
        $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
        $phone = is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (
            $name === '' || strlen($name) > 100
            || !preg_match('/\A[a-z0-9_.-]{3,40}\z/', $username)
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190
            || !preg_match('/\A[0-9+(). -]{8,20}\z/', $phone)
            || strlen($password) < 12 || strlen($password) > 72
        ) {
            $error = 'Periksa kembali data. Password Admin minimal 12 karakter.';
        } else {
            try {
                $statement = $database->prepare(
                    'INSERT INTO users (nama_lengkap, username, email, no_hp, password, role, status)
                     VALUES (:name, :username, :email, :phone, :password, :role, :status)'
                );
                $statement->execute([
                    ':name' => $name,
                    ':username' => $username,
                    ':email' => $email,
                    ':phone' => $phone,
                    ':password' => password_hash($password, PASSWORD_DEFAULT),
                    ':role' => 'ADMIN',
                    ':status' => 'AKTIF',
                ]);
                session_regenerate_id(true);
                $_SESSION = [];
                session_destroy();
                header('Location: sportify/penyewaan.html?setup=success');
                exit;
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') {
                    $error = 'Email atau username sudah terdaftar.';
                } else {
                    error_log('ARENA RAKET: initial Admin creation failed: ' . $exception->getMessage());
                    $error = 'Akun Admin gagal disimpan. Periksa log Apache.';
                }
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Penyiapan Admin — ARENA RAKET</title>
  <link rel="stylesheet" href="sportify/login.css">
  <style>
    body{display:grid;min-height:100vh;place-items:center;padding:24px}
    .setup-card{width:min(100%,480px);padding:32px;border:1px solid #e6ece9;border-radius:16px;background:#fff;box-shadow:0 22px 65px #1c3e2e17}
    .setup-card h1{font:800 25px Manrope,sans-serif;color:#203d34}
    .setup-card p{color:#82938d;line-height:1.6}
    .setup-card .input-wrap{margin-bottom:14px}
    .setup-card .submit-button{margin-top:20px}
    .setup-error{color:#b24949!important}
  </style>
</head>
<body>
  <main class="setup-card">
    <p class="eyebrow">ARENA RAKET SPORTS CENTER</p>
    <h1>Penyiapan Admin pertama</h1>
    <?php if ($complete): ?>
      <p>Admin sudah terdaftar. Penyiapan awal telah ditutup.</p>
      <a class="password-label" href="sportify/penyewaan.html">Kembali ke halaman login</a>
    <?php elseif ($error !== ''): ?>
      <p class="setup-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
      <?php if ($database instanceof PDO): ?>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['arena_setup_csrf'], ENT_QUOTES, 'UTF-8') ?>">
          <label class="field-label" for="name">Nama lengkap</label><div class="input-wrap"><input id="name" name="name" maxlength="100" required></div>
          <label class="field-label" for="username">Username</label><div class="input-wrap"><input id="username" name="username" minlength="3" maxlength="40" pattern="[A-Za-z0-9_.\-]+" required></div>
          <label class="field-label" for="email">Email</label><div class="input-wrap"><input id="email" name="email" type="email" maxlength="190" required></div>
          <label class="field-label" for="phone">Nomor HP</label><div class="input-wrap"><input id="phone" name="phone" type="tel" pattern="(?:[0-9+]|&#92;x28|&#92;x29|&#92;x2E|&#92;x20|&#92;x2D){8,20}" required></div>
          <label class="field-label" for="password">Password (minimal 12 karakter)</label><div class="input-wrap"><input id="password" name="password" type="password" minlength="12" maxlength="72" required></div>
          <button class="submit-button" type="submit">Buat Admin pertama</button>
        </form>
      <?php endif; ?>
    <?php else: ?>
      <p>Halaman ini hanya bisa dibuka dari komputer server, dan hanya berfungsi sebelum Admin pertama dibuat.</p>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['arena_setup_csrf'], ENT_QUOTES, 'UTF-8') ?>">
        <label class="field-label" for="name">Nama lengkap</label><div class="input-wrap"><input id="name" name="name" maxlength="100" required></div>
        <label class="field-label" for="username">Username</label><div class="input-wrap"><input id="username" name="username" minlength="3" maxlength="40" pattern="[A-Za-z0-9_.\-]+" required></div>
        <label class="field-label" for="email">Email</label><div class="input-wrap"><input id="email" name="email" type="email" maxlength="190" required></div>
        <label class="field-label" for="phone">Nomor HP</label><div class="input-wrap"><input id="phone" name="phone" type="tel" pattern="(?:[0-9+]|&#92;x28|&#92;x29|&#92;x2E|&#92;x20|&#92;x2D){8,20}" required></div>
        <label class="field-label" for="password">Password (minimal 12 karakter)</label><div class="input-wrap"><input id="password" name="password" type="password" minlength="12" maxlength="72" required></div>
        <button class="submit-button" type="submit">Buat Admin pertama <span>→</span></button>
      </form>
    <?php endif; ?>
  </main>
</body>
</html>
