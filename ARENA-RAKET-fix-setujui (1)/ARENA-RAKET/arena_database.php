<?php
declare(strict_types=1);

function getArenaDatabaseConnection(): PDO
{
    // Hosting tanpa variabel lingkungan: salin arena_config.local.php.contoh menjadi arena_config.local.php.
    $local = is_file(__DIR__ . DIRECTORY_SEPARATOR . 'arena_config.local.php') ? (array) require __DIR__ . DIRECTORY_SEPARATOR . 'arena_config.local.php' : [];
    $host = getenv('ARENA_DB_HOST') ?: (getenv('DB_HOST') ?: ($local['host'] ?? '127.0.0.1'));
    $port = getenv('ARENA_DB_PORT') ?: (getenv('DB_PORT') ?: ($local['port'] ?? '3306'));
    $username = getenv('ARENA_DB_USER') ?: (getenv('DB_USER') ?: ($local['user'] ?? 'root'));
    $password = getenv('ARENA_DB_PASSWORD') ?: (getenv('DB_PASSWORD') ?: ($local['password'] ?? ''));
    $databaseName = getenv('ARENA_DB_NAME') ?: ($local['name'] ?? 'arena_raket');

    if (!preg_match('/\A[a-zA-Z0-9_]{1,64}\z/', $databaseName)) {
        throw new RuntimeException('Invalid ARENA_DB_NAME configuration.');
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    return new PDO(
        "mysql:host={$host};port={$port};dbname={$databaseName};charset=utf8mb4",
        $username,
        $password,
        $options
    );
}
