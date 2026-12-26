<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'arena_database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict',
    'path' => '/',
]);
session_start();

function arenaRespond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function arenaReadRequest(): array
{
    $body = file_get_contents('php://input');
    if (!is_string($body) || strlen($body) > 16384) {
        arenaRespond(413, ['ok' => false, 'message' => 'Data permintaan terlalu besar.']);
    }

    try {
        $request = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        arenaRespond(400, ['ok' => false, 'message' => 'Data permintaan tidak valid.']);
    }

    if (!is_array($request)) {
        arenaRespond(400, ['ok' => false, 'message' => 'Data permintaan tidak valid.']);
    }

    return $request;
}

function arenaGetCsrfToken(): string
{
    if (!isset($_SESSION['arena_csrf_token']) || !is_string($_SESSION['arena_csrf_token'])) {
        $_SESSION['arena_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['arena_csrf_token'];
}

function arenaDashboardUrl(string $role): string
{
    $paths = [
        'ADMIN' => '/dashboard/admin/index.php',
        'MANAGER' => '/dashboard/manager/index.php',
        'CUSTOMER' => '/dashboard/pengguna/index.php',
    ];
    $basePath = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/arena_auth.php')));
    $basePath = rtrim($basePath, '/');
    $encodedBase = implode('/', array_map('rawurlencode', explode('/', $basePath)));
    return $encodedBase . ($paths[$role] ?? $paths['CUSTOMER']);
}

function arenaLogLogin(PDO $database, ?int $userId, string $status): void
{
    $statement = $database->prepare(
        'INSERT INTO log_login (user_id, waktu_login, status_login) VALUES (:user_id, NOW(), :status_login)'
    );
    $statement->execute([':user_id' => $userId, ':status_login' => $status]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    arenaRespond(405, ['ok' => false, 'message' => 'Metode permintaan tidak didukung.']);
}

$request = arenaReadRequest();
$action = is_string($request['action'] ?? null) ? $request['action'] : '';

if ($action === 'csrf') {
    arenaRespond(200, ['ok' => true, 'csrfToken' => arenaGetCsrfToken()]);
}

$providedToken = is_string($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)
    ? $_SERVER['HTTP_X_CSRF_TOKEN']
    : '';
$sessionToken = $_SESSION['arena_csrf_token'] ?? '';
if (!is_string($sessionToken) || $sessionToken === '' || !hash_equals($sessionToken, $providedToken)) {
    arenaRespond(403, ['ok' => false, 'message' => 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.']);
}

if (!in_array($action, ['register', 'login', 'session', 'logout'], true)) {
    arenaRespond(400, ['ok' => false, 'message' => 'Aksi tidak dikenali.']);
}

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
    }
    session_destroy();
    arenaRespond(200, ['ok' => true, 'message' => 'Anda berhasil keluar.']);
}

try {
    $database = getArenaDatabaseConnection();
} catch (PDOException | RuntimeException $exception) {
    error_log('ARENA RAKET: MySQL connection failed: ' . $exception->getMessage());
    arenaRespond(503, [
        'ok' => false,
        'message' => 'Database MySQL tidak dapat dihubungi. Pastikan MySQL XAMPP aktif dan impor skema ARENA RAKET.',
    ]);
}

if ($action === 'session') {
    $sessionUser = $_SESSION['arena_user'] ?? null;
    $userId = is_array($sessionUser) && is_numeric($sessionUser['id'] ?? null) ? (int) $sessionUser['id'] : 0;
    if ($userId < 1) {
        arenaRespond(401, ['ok' => false, 'message' => 'Silakan masuk untuk melihat profil akun.']);
    }

    $statement = $database->prepare(
        'SELECT id, nama_lengkap, email, role FROM users WHERE id = :id AND status = :status LIMIT 1'
    );
    $statement->execute([':id' => $userId, ':status' => 'AKTIF']);
    $user = $statement->fetch(PDO::FETCH_ASSOC);
    if (!is_array($user) || !in_array($user['role'], ['ADMIN', 'MANAGER', 'CUSTOMER'], true)) {
        $_SESSION = [];
        session_destroy();
        arenaRespond(401, ['ok' => false, 'message' => 'Akun tidak aktif. Silakan masuk kembali.']);
    }

    $_SESSION['arena_user']['role'] = $user['role'];
    $_SESSION['arena_user']['name'] = $user['nama_lengkap'];
    $_SESSION['arena_user']['email'] = $user['email'];
    arenaRespond(200, [
        'ok' => true,
        'user' => ['id' => (int) $user['id'], 'name' => $user['nama_lengkap'], 'email' => $user['email'], 'role' => $user['role']],
        'redirect' => arenaDashboardUrl($user['role']),
    ]);
}

if ($action === 'register') {
    $name = is_string($request['name'] ?? null) ? trim($request['name']) : '';
    $username = is_string($request['username'] ?? null) ? strtolower(trim($request['username'])) : '';
    $email = is_string($request['email'] ?? null) ? strtolower(trim($request['email'])) : '';
    $phone = is_string($request['phone'] ?? null) ? trim($request['phone']) : '';
    $password = is_string($request['password'] ?? null) ? $request['password'] : '';

    if (
        $name === '' || strlen($name) > 100 || preg_match('//u', $name) !== 1 || preg_match('/[\x00-\x1F\x7F]/u', $name) === 1
        || !preg_match('/\A[a-z0-9_.-]{3,40}\z/', $username)
        || strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        || !preg_match('/\A[0-9+(). -]{8,20}\z/', $phone)
        || strlen($password) < 8 || strlen($password) > 72
    ) {
        arenaRespond(422, ['ok' => false, 'message' => 'Periksa kembali nama, username, email, nomor HP, dan kata sandi (8–72 karakter).']);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    if (!is_string($passwordHash)) {
        error_log('ARENA RAKET: password hashing failed.');
        arenaRespond(500, ['ok' => false, 'message' => 'Akun gagal dibuat. Silakan coba lagi.']);
    }

    try {
        $statement = $database->prepare(
            'INSERT INTO users (nama_lengkap, username, email, no_hp, password, role, status)
             VALUES (:nama_lengkap, :username, :email, :no_hp, :password, :role, :status)'
        );
        $statement->execute([
            ':nama_lengkap' => $name,
            ':username' => $username,
            ':email' => $email,
            ':no_hp' => $phone,
            ':password' => $passwordHash,
            ':role' => 'CUSTOMER',
            ':status' => 'AKTIF',
        ]);
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000') {
            arenaRespond(409, ['ok' => false, 'message' => 'Email atau username sudah terdaftar.']);
        }
        error_log('ARENA RAKET: account registration failed: ' . $exception->getMessage());
        arenaRespond(500, ['ok' => false, 'message' => 'Akun gagal disimpan ke database. Silakan coba lagi.']);
    }

    arenaRespond(201, ['ok' => true, 'message' => 'Akun berhasil dibuat. Silakan masuk dengan akun baru Anda.']);
}

$identifier = is_string($request['identifier'] ?? null)
    ? trim($request['identifier'])
    : (is_string($request['email'] ?? null) ? trim($request['email']) : '');
$password = is_string($request['password'] ?? null) ? $request['password'] : '';
if ($identifier === '' || strlen($identifier) > 190 || $password === '' || strlen($password) > 72) {
    arenaRespond(422, ['ok' => false, 'message' => 'Masukkan email atau username dan kata sandi yang valid.']);
}

$identifier = strtolower($identifier);
$lookupColumn = strpos($identifier, '@') !== false ? 'email' : 'username';
$statement = $database->prepare(
    'SELECT id, nama_lengkap, username, email, password, role, status
     FROM users WHERE ' . $lookupColumn . ' = :identifier LIMIT 1'
);
$statement->execute([':identifier' => $identifier]);
$user = $statement->fetch(PDO::FETCH_ASSOC);
$validUser = is_array($user)
    && is_string($user['password'] ?? null)
    && password_verify($password, $user['password'])
    && $user['status'] === 'AKTIF'
    && in_array($user['role'], ['ADMIN', 'MANAGER', 'CUSTOMER'], true);

try {
    arenaLogLogin($database, is_array($user) ? (int) $user['id'] : null, $validUser ? 'BERHASIL' : 'GAGAL');
} catch (PDOException $exception) {
    error_log('ARENA RAKET: login attempt could not be logged: ' . $exception->getMessage());
    arenaRespond(503, ['ok' => false, 'message' => 'Log login tidak dapat disimpan. Periksa skema database.']);
}

if (!$validUser) {
    arenaRespond(401, ['ok' => false, 'message' => 'Email/username atau kata sandi salah, atau akun tidak aktif.']);
}

session_regenerate_id(true);
$_SESSION['arena_user'] = [
    'id' => (int) $user['id'],
    'name' => $user['nama_lengkap'],
    'email' => $user['email'],
    'role' => $user['role'],
];
$_SESSION['arena_csrf_token'] = bin2hex(random_bytes(32));

arenaRespond(200, [
    'ok' => true,
    'message' => 'Berhasil masuk.',
    'redirect' => arenaDashboardUrl($user['role']),
]);
