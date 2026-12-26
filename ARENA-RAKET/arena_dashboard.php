<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'arena_database.php';

function arenaProjectUrl(string $relativePath): string
{
    $scriptPath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
    $basePath = rtrim(dirname(dirname(dirname($scriptPath))), '/');
    $encodedBase = implode('/', array_map('rawurlencode', explode('/', $basePath)));
    $path = ltrim($relativePath, '/');
    $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));
    return $encodedBase . '/' . $encodedPath;
}

function arenaRequireDashboardRole(array $allowedRoles): array
{
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Strict',
        'path' => '/',
    ]);
    session_start();

    $sessionUser = $_SESSION['arena_user'] ?? null;
    $userId = is_array($sessionUser) && is_numeric($sessionUser['id'] ?? null) ? (int) $sessionUser['id'] : 0;
    if ($userId < 1) {
        header('Location: ' . arenaProjectUrl('sportify/penyewaan.html'));
        exit;
    }

    try {
        $database = getArenaDatabaseConnection();
        $statement = $database->prepare(
            'SELECT id, nama_lengkap, email, role FROM users WHERE id = :id AND status = :status LIMIT 1'
        );
        $statement->execute([':id' => $userId, ':status' => 'AKTIF']);
        $user = $statement->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException | RuntimeException $exception) {
        error_log('ARENA RAKET: dashboard authentication failed: ' . $exception->getMessage());
        http_response_code(503);
        exit('Database tidak dapat dihubungi. Pastikan MySQL aktif dan skema arena_raket sudah diimpor.');
    }

    if (!is_array($user) || !in_array($user['role'], ['ADMIN', 'MANAGER', 'CUSTOMER'], true)) {
        $_SESSION = [];
        session_destroy();
        header('Location: ' . arenaProjectUrl('sportify/penyewaan.html'));
        exit;
    }

    if (!in_array($user['role'], $allowedRoles, true)) {
        http_response_code(403);
        exit('Anda tidak memiliki akses ke halaman ini.');
    }

    $_SESSION['arena_user']['role'] = $user['role'];
    $_SESSION['arena_user']['name'] = $user['nama_lengkap'];
    $_SESSION['arena_user']['email'] = $user['email'];
    return [
        'id' => (int) $user['id'],
        'name' => (string) $user['nama_lengkap'],
        'email' => (string) $user['email'],
        'role' => (string) $user['role'],
    ];
}
