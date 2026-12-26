<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . DIRECTORY_SEPARATOR . 'arena_database.php';

const ARENA_PROOF_DIR = __DIR__ . DIRECTORY_SEPARATOR . 'arena_uploads' . DIRECTORY_SEPARATOR;
const ARENA_PROOF_MAX = 2097152; // 2 MB
const ARENA_PROOF_MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];

session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict',
    'path' => '/',
]);
session_start();

function arenaProofJson(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$sessionUser = $_SESSION['arena_user'] ?? null;
$userId = is_array($sessionUser) && is_numeric($sessionUser['id'] ?? null) ? (int) $sessionUser['id'] : 0;
if ($userId < 1) {
    arenaProofJson(401, ['ok' => false, 'message' => 'Silakan masuk terlebih dahulu.']);
}

try {
    $database = getArenaDatabaseConnection();
    $roleQuery = $database->prepare('SELECT role FROM users WHERE id = :id AND status = :status LIMIT 1');
    $roleQuery->execute([':id' => $userId, ':status' => 'AKTIF']);
    $role = $roleQuery->fetchColumn();
    if (!is_string($role)) {
        arenaProofJson(401, ['ok' => false, 'message' => 'Akun tidak aktif.']);
    }
    $isStaff = in_array($role, ['ADMIN', 'MANAGER'], true);

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $code = is_string($method === 'POST' ? ($_POST['code'] ?? null) : ($_GET['code'] ?? null))
        ? (string) ($method === 'POST' ? $_POST['code'] : $_GET['code']) : '';
    if (!preg_match('/\ARSV-[0-9]{6}-[0-9A-F]{6}\z/', $code)) {
        arenaProofJson(422, ['ok' => false, 'message' => 'Kode reservasi tidak valid.']);
    }

    $sql = 'SELECT r.id, r.customer_id, r.status AS reservation_status, p.id AS payment_id, p.status AS payment_status,
                   p.payment_method, p.proof_file_path, p.proof_mime_type
              FROM reservations r JOIN payments p ON p.reservation_id = r.id
             WHERE r.booking_code = :code ORDER BY p.id DESC LIMIT 1';
    $query = $database->prepare($sql);
    $query->execute([':code' => $code]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row) || (!$isStaff && (int) $row['customer_id'] !== $userId)) {
        arenaProofJson(404, ['ok' => false, 'message' => 'Reservasi tidak ditemukan.']);
    }

    if ($method === 'GET') {
        $path = (string) ($row['proof_file_path'] ?? '');
        $file = ARENA_PROOF_DIR . basename($path);
        if ($path === '' || !is_file($file)) {
            arenaProofJson(404, ['ok' => false, 'message' => 'Bukti pembayaran belum diunggah.']);
        }
        $mime = array_key_exists((string) $row['proof_mime_type'], ARENA_PROOF_MIME) ? (string) $row['proof_mime_type'] : 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($file));
        header('Content-Disposition: inline; filename="bukti-' . $code . '.' . (ARENA_PROOF_MIME[$mime] ?? 'bin') . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($file);
        exit;
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        arenaProofJson(405, ['ok' => false, 'message' => 'Metode tidak didukung.']);
    }
    $provided = is_string($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '';
    $expected = $_SESSION['arena_csrf_token'] ?? '';
    if (!is_string($expected) || $expected === '' || !hash_equals($expected, $provided)) {
        arenaProofJson(403, ['ok' => false, 'message' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.']);
    }
    if ($role !== 'CUSTOMER' || (int) $row['customer_id'] !== $userId) {
        arenaProofJson(403, ['ok' => false, 'message' => 'Hanya pemilik reservasi yang dapat mengunggah bukti.']);
    }
    if (!in_array($row['reservation_status'], ['WAITING_DP', 'WAITING_APPROVAL', 'APPROVED'], true) || $row['payment_status'] === 'PAID') {
        arenaProofJson(409, ['ok' => false, 'message' => 'Bukti pembayaran tidak dapat diubah pada status ini.']);
    }
    if ($row['payment_method'] === 'CASH') {
        arenaProofJson(409, ['ok' => false, 'message' => 'Pembayaran langsung tidak memerlukan bukti.']);
    }

    $file = $_FILES['proof'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        arenaProofJson(422, ['ok' => false, 'message' => 'Pilih berkas bukti pembayaran terlebih dahulu.']);
    }
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $file['size'] > ARENA_PROOF_MAX) {
        arenaProofJson(422, ['ok' => false, 'message' => 'Ukuran berkas maksimum 2 MB.']);
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
        arenaProofJson(422, ['ok' => false, 'message' => 'Unggahan gagal. Coba lagi.']);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
    if (!is_string($mime) || !isset(ARENA_PROOF_MIME[$mime])) {
        arenaProofJson(422, ['ok' => false, 'message' => 'Format harus JPG, PNG, atau PDF.']);
    }
    if (!is_dir(ARENA_PROOF_DIR) && !mkdir(ARENA_PROOF_DIR, 0775, true) && !is_dir(ARENA_PROOF_DIR)) {
        arenaProofJson(500, ['ok' => false, 'message' => 'Folder unggahan tidak dapat dibuat.']);
    }
    $name = 'proof_' . bin2hex(random_bytes(12)) . '.' . ARENA_PROOF_MIME[$mime];
    if (!move_uploaded_file((string) $file['tmp_name'], ARENA_PROOF_DIR . $name)) {
        arenaProofJson(500, ['ok' => false, 'message' => 'Berkas tidak dapat disimpan.']);
    }
    $update = $database->prepare(
        "UPDATE payments SET proof_file_path = :path, proof_mime_type = :mime, proof_uploaded_at = NOW(),
                status = IF(status = 'FAILED', 'PENDING', status) WHERE id = :id"
    );
    $update->execute([':path' => $name, ':mime' => $mime, ':id' => $row['payment_id']]);
    $old = basename((string) ($row['proof_file_path'] ?? ''));
    if ($old !== '' && $old !== $name && is_file(ARENA_PROOF_DIR . $old)) {
        unlink(ARENA_PROOF_DIR . $old);
    }
    arenaProofJson(200, ['ok' => true, 'message' => 'Bukti pembayaran berhasil diunggah.']);
} catch (PDOException | RuntimeException $exception) {
    error_log('ARENA RAKET: proof endpoint failed: ' . $exception->getMessage());
    arenaProofJson(500, ['ok' => false, 'message' => 'Bukti pembayaran tidak dapat diproses.']);
}
