<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'arena_dashboard.php';
$admin = arenaRequireDashboardRole(['ADMIN']);
$database = getArenaDatabaseConnection();
if (!isset($_SESSION['arena_csrf_token']) || !is_string($_SESSION['arena_csrf_token'])) {
    $_SESSION['arena_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['arena_csrf_token'];
$error = '';

function arenaUsersRedirect(string $notice): void
{
    header('Location: users.php?notice=' . rawurlencode($notice));
    exit;
}

function arenaUsersEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function arenaIsLastActiveAdmin(PDO $database, int $userId): bool
{
    $target = $database->prepare('SELECT role, status FROM users WHERE id = :id LIMIT 1');
    $target->execute([':id' => $userId]);
    $user = $target->fetch(PDO::FETCH_ASSOC);
    if (!is_array($user) || $user['role'] !== 'ADMIN' || $user['status'] !== 'AKTIF') {
        return false;
    }
    return (int) $database->query("SELECT COUNT(*) FROM users WHERE role = 'ADMIN' AND status = 'AKTIF'")->fetchColumn() <= 1;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $postedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($csrfToken, $postedToken)) {
        $error = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } else {
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        try {
            if ($action === 'create') {
                $name = is_string($_POST['nama_lengkap'] ?? null) ? trim($_POST['nama_lengkap']) : '';
                $username = is_string($_POST['username'] ?? null) ? strtolower(trim($_POST['username'])) : '';
                $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
                $phone = is_string($_POST['no_hp'] ?? null) ? trim($_POST['no_hp']) : '';
                $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
                $role = is_string($_POST['role'] ?? null) ? $_POST['role'] : '';
                $status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
                if (
                    $name === '' || strlen($name) > 100
                    || !preg_match('/\A[a-z0-9_.-]{3,40}\z/', $username)
                    || strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false
                    || !preg_match('/\A[0-9+(). -]{8,20}\z/', $phone)
                    || strlen($password) < 8 || strlen($password) > 72
                    || !in_array($role, ['ADMIN', 'MANAGER', 'CUSTOMER'], true)
                    || !in_array($status, ['AKTIF', 'NONAKTIF'], true)
                ) {
                    throw new InvalidArgumentException('Data akun tidak valid. Password harus 8–72 karakter.');
                }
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
                    ':role' => $role,
                    ':status' => $status,
                ]);
                arenaUsersRedirect('Akun berhasil dibuat.');
            }

            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new InvalidArgumentException('ID akun tidak valid.');
            }

            if ($action === 'delete') {
                if ($id === $admin['id']) {
                    throw new InvalidArgumentException('Anda tidak dapat menghapus akun yang sedang digunakan.');
                }
                if (arenaIsLastActiveAdmin($database, $id)) {
                    throw new InvalidArgumentException('Admin aktif terakhir tidak dapat dihapus.');
                }
                $delete = $database->prepare('DELETE FROM users WHERE id = :id');
                $delete->execute([':id' => $id]);
                if ($delete->rowCount() !== 1) {
                    throw new InvalidArgumentException('Akun tidak ditemukan.');
                }
                arenaUsersRedirect('Akun berhasil dihapus.');
            }

            if ($action !== 'update') {
                throw new InvalidArgumentException('Aksi tidak dikenali.');
            }

            $name = is_string($_POST['nama_lengkap'] ?? null) ? trim($_POST['nama_lengkap']) : '';
            $username = is_string($_POST['username'] ?? null) ? strtolower(trim($_POST['username'])) : '';
            $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
            $phone = is_string($_POST['no_hp'] ?? null) ? trim($_POST['no_hp']) : '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $role = is_string($_POST['role'] ?? null) ? $_POST['role'] : '';
            $status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
            if (
                $name === '' || strlen($name) > 100
                || !preg_match('/\A[a-z0-9_.-]{3,40}\z/', $username)
                || strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false
                || !preg_match('/\A[0-9+(). -]{8,20}\z/', $phone)
                || ($password !== '' && (strlen($password) < 8 || strlen($password) > 72))
                || !in_array($role, ['ADMIN', 'MANAGER', 'CUSTOMER'], true)
                || !in_array($status, ['AKTIF', 'NONAKTIF'], true)
            ) {
                throw new InvalidArgumentException('Data akun tidak valid. Password baru harus 8–72 karakter.');
            }
            if ($id === $admin['id'] && ($role !== 'ADMIN' || $status !== 'AKTIF')) {
                throw new InvalidArgumentException('Role dan status akun Admin yang sedang digunakan tidak dapat diubah.');
            }
            if (($role !== 'ADMIN' || $status !== 'AKTIF') && arenaIsLastActiveAdmin($database, $id)) {
                throw new InvalidArgumentException('Admin aktif terakhir tidak dapat dinonaktifkan atau diturunkan rolenya.');
            }

            $parameters = [
                ':name' => $name,
                ':username' => $username,
                ':email' => $email,
                ':phone' => $phone,
                ':role' => $role,
                ':status' => $status,
                ':id' => $id,
            ];
            $updateSql = 'UPDATE users SET nama_lengkap = :name, username = :username, email = :email,
                          no_hp = :phone, role = :role, status = :status';
            if ($password !== '') {
                $updateSql .= ', password = :password';
                $parameters[':password'] = password_hash($password, PASSWORD_DEFAULT);
            }
            $updateSql .= ' WHERE id = :id';
            $update = $database->prepare($updateSql);
            $update->execute($parameters);
            arenaUsersRedirect('Perubahan akun berhasil disimpan.');
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $error = 'Email atau username sudah digunakan akun lain.';
            } else {
                error_log('ARENA RAKET: account management failed: ' . $exception->getMessage());
                $error = 'Perubahan akun gagal disimpan. Periksa relasi data dan log Apache.';
            }
        }
    }
}

$users = $database->query(
    'SELECT id, nama_lengkap, username, email, no_hp, role, status, created_at FROM users ORDER BY created_at DESC, id DESC'
)->fetchAll(PDO::FETCH_ASSOC);
$notice = is_string($_GET['notice'] ?? null) ? $_GET['notice'] : '';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Kelola akun — ARENA RAKET</title>
  <link rel="stylesheet" href="../../sportify/style.css">
  <style>
    body{background:#f5f7f6}.users-page{width:min(1240px,calc(100% - 36px));margin:28px auto}.users-head{display:flex;justify-content:space-between;align-items:center;gap:16px}    .user-edit{display:grid;grid-template-columns:1.1fr 1fr 1.2fr 1fr .8fr .8fr 1fr auto;gap:8px;align-items:center;min-width:980px}.user-edit input,.user-edit select,.create-user input,.create-user select{min-width:0;width:100%;padding:9px;border:1px solid #e1e9e4;border-radius:6px}.user-edit small{color:#82938d}.table-wrap form{margin:0}.create-user{display:grid;grid-template-columns:repeat(4,minmax(140px,1fr));gap:12px}.create-user .form-field{margin:0}.users-notice{padding:12px;border-radius:7px;background:#eef5e9;color:#42623f}.users-error{padding:12px;border-radius:7px;background:#fff1ef;color:#a33d3d}.user-actions{display:flex;gap:6px;margin-top:8px}@media(max-width:760px){.create-user{grid-template-columns:1fr 1fr}.users-head{align-items:flex-start;flex-direction:column}}
  </style>
</head>
<body>
  <main class="users-page">
    <form class="page-logout" method="post" action="../../logout.php"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="topbar-logout" type="submit">⎋ Keluar / ganti akun</button></form>
    <div class="users-head"><div><p class="eyebrow">ARENA RAKET / ADMINISTRATOR</p><h1>Kelola akun</h1><p class="form-hint">Admin dapat membuat dan mengatur semua peran. Admin aktif terakhir tidak dapat dihapus atau dinonaktifkan.</p></div><a class="secondary-button" href="index.php">← Kembali ke dashboard</a></div>
    <?php if ($notice !== ''): ?><p class="users-notice" role="status"><?= arenaUsersEscape($notice) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="users-error" role="alert"><?= arenaUsersEscape($error) ?></p><?php endif; ?>
    <section class="panel settings-card">
      <h2>Buat akun baru</h2>
      <form class="create-user" method="post">
        <input type="hidden" name="csrf_token" value="<?= arenaUsersEscape($csrfToken) ?>"><input type="hidden" name="action" value="create">
        <div class="form-field"><label>Nama lengkap</label><input name="nama_lengkap" maxlength="100" required></div>
        <div class="form-field"><label>Username</label><input name="username" minlength="3" maxlength="40" pattern="[A-Za-z0-9_.\-]+" required></div>
        <div class="form-field"><label>Email</label><input name="email" type="email" maxlength="190" required></div>
        <div class="form-field"><label>Nomor HP</label><input name="no_hp" type="tel" pattern="(?:[0-9+]|&#92;x28|&#92;x29|&#92;x2E|&#92;x20|&#92;x2D){8,20}" required></div>
        <div class="form-field"><label>Password</label><input name="password" type="password" minlength="8" maxlength="72" required></div>
        <div class="form-field"><label>Role</label><select name="role"><option value="CUSTOMER">Pengguna</option><option value="MANAGER">Manager</option><option value="ADMIN">Admin</option></select></div>
        <div class="form-field"><label>Status</label><select name="status"><option value="AKTIF">Aktif</option><option value="NONAKTIF">Nonaktif</option></select></div>
        <div class="form-field" style="align-self:end"><button class="primary-button" type="submit">Buat akun</button></div>
      </form>
    </section>
    <section class="panel table-panel">
      <div class="panel-head"><div><h2>Semua akun</h2><p><?= count($users) ?> akun terdaftar</p></div></div>
      <div class="table-wrap"><table><thead><tr><th>Nama / ID</th><th>Username</th><th>Email</th><th>Nomor HP</th><th>Role</th><th>Status</th><th>Password baru (opsional)</th><th>Aksi</th></tr></thead><tbody>
      <?php foreach ($users as $user): ?>
        <tr><td colspan="8">
          <form class="user-edit" method="post">
            <input type="hidden" name="csrf_token" value="<?= arenaUsersEscape($csrfToken) ?>"><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
            <input name="nama_lengkap" aria-label="Nama lengkap" value="<?= arenaUsersEscape($user['nama_lengkap']) ?>" maxlength="100" required>
            <input name="username" aria-label="Username" value="<?= arenaUsersEscape($user['username']) ?>" minlength="3" maxlength="40" pattern="[A-Za-z0-9_.\-]+" required>
            <input name="email" type="email" aria-label="Email" value="<?= arenaUsersEscape($user['email']) ?>" maxlength="190" required>
            <input name="no_hp" type="tel" aria-label="Nomor HP" value="<?= arenaUsersEscape($user['no_hp']) ?>" pattern="(?:[0-9+]|&#92;x28|&#92;x29|&#92;x2E|&#92;x20|&#92;x2D){8,20}" required>
            <select name="role" aria-label="Role"><option value="CUSTOMER"<?= $user['role'] === 'CUSTOMER' ? ' selected' : '' ?>>Pengguna</option><option value="MANAGER"<?= $user['role'] === 'MANAGER' ? ' selected' : '' ?>>Manager</option><option value="ADMIN"<?= $user['role'] === 'ADMIN' ? ' selected' : '' ?>>Admin</option></select>
            <select name="status" aria-label="Status"><option value="AKTIF"<?= $user['status'] === 'AKTIF' ? ' selected' : '' ?>>Aktif</option><option value="NONAKTIF"<?= $user['status'] === 'NONAKTIF' ? ' selected' : '' ?>>Nonaktif</option></select>
            <input name="password" type="password" aria-label="Password baru (opsional)" placeholder="Kosongkan jika tetap" minlength="8" maxlength="72">
            <button class="small-button" type="submit">Simpan</button>
          </form>
          <form class="user-actions" method="post" onsubmit="return confirm('Hapus akun ini?')">
            <input type="hidden" name="csrf_token" value="<?= arenaUsersEscape($csrfToken) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
            <button class="small-button danger-button" type="submit"<?= (int) $user['id'] === $admin['id'] ? ' disabled' : '' ?>>Hapus akun</button>
          </form>
        </td></tr>
      <?php endforeach; ?>
      <?php if (!$users): ?><tr><td colspan="8"><div class="empty-state">Belum ada akun.</div></td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
  </main>
</body>
</html>
