<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'arena_dashboard.php';

session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict',
    'path' => '/',
]);
session_start();

$token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
$sessionToken = $_SESSION['arena_csrf_token'] ?? '';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($sessionToken) || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
    http_response_code(403);
    exit('Permintaan tidak valid. Kembali lalu muat ulang halaman.');
}

$_SESSION = [];
$cookie = session_get_cookie_params();
setcookie(session_name(), '', time() - 42000, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
session_destroy();
header('Location: sportify/penyewaan.html');
exit;
