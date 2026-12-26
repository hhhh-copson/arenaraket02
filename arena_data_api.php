<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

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

function arenaDataRespond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function arenaDataReadRequest(): array
{
    $body = file_get_contents('php://input');
    if (!is_string($body) || strlen($body) > 32768) {
        arenaDataRespond(413, ['ok' => false, 'message' => 'Data permintaan terlalu besar.']);
    }

    try {
        $request = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        arenaDataRespond(400, ['ok' => false, 'message' => 'Data permintaan tidak valid.']);
    }

    if (!is_array($request)) {
        arenaDataRespond(400, ['ok' => false, 'message' => 'Data permintaan tidak valid.']);
    }

    return $request;
}

function arenaDataStatus(string $status): string
{
    $statuses = [
        'WAITING_DP' => 'Menunggu',
        'WAITING_APPROVAL' => 'Menunggu',
        'APPROVED' => 'Disetujui',
        'CHECKED_IN' => 'Disetujui',
        'COMPLETED' => 'Selesai',
        'REJECTED' => 'Ditolak',
        'CANCELLED' => 'Dibatalkan',
    ];
    return $statuses[$status] ?? 'Menunggu';
}

function arenaDataPaymentStatus(string $status): string
{
    $statuses = ['PENDING' => 'Menunggu', 'PAID' => 'Berhasil', 'FAILED' => 'Gagal', 'REFUNDED' => 'Gagal'];
    return $statuses[$status] ?? 'Menunggu';
}

function arenaDataPaymentMethod(?string $method): string
{
    $methods = [
        'BANK_TRANSFER' => 'Transfer Bank',
        'E_WALLET' => 'E-Wallet',
        'CASH' => 'Pembayaran langsung',
        'QRIS' => 'QRIS',
    ];
    return $method !== null && isset($methods[$method]) ? $methods[$method] : 'Transfer Bank';
}

function arenaDataLoad(PDO $database, int $userId, string $role): array
{
    $courts = $database->query(
        'SELECT c.id, c.code, c.name, c.court_type, c.location, c.facilities, c.session_rate, c.is_active, s.name AS sport
         FROM courts c JOIN sports s ON s.id = c.sport_id ORDER BY c.id'
    )->fetchAll(PDO::FETCH_ASSOC);
    $reservationSql = 'SELECT r.id, r.booking_code, r.customer_name, r.customer_phone, r.players, r.notes,
                r.court_id, r.starts_at, r.ends_at, r.total_amount, r.status AS reservation_status,
                c.name AS court_name, c.court_type, c.location, c.facilities, c.session_rate,
                s.name AS sport, p.status AS payment_status, p.payment_method, p.proof_file_path, r.equipment_amount,
                (SELECT GROUP_CONCAT(CONCAT(e.name, " ×", re.quantity) ORDER BY e.name SEPARATOR ", ")
                   FROM reservation_equipment re JOIN equipment e ON e.id = re.equipment_id
                  WHERE re.reservation_id = r.id) AS equipment_text
         FROM reservations r
         JOIN courts c ON c.id = r.court_id
         JOIN sports s ON s.id = r.sport_id
         LEFT JOIN payments p ON p.reservation_id = r.id';
    if (!in_array($role, ['ADMIN', 'MANAGER'], true)) {
        $reservationSql .= ' WHERE r.customer_id = :customer_id';
    }
    $reservationSql .= ' ORDER BY r.starts_at DESC, r.id DESC';
    $reservations = $database->prepare($reservationSql);
    if (!in_array($role, ['ADMIN', 'MANAGER'], true)) {
        $reservations->execute([':customer_id' => $userId]);
    } else {
        $reservations->execute();
    }

    $mappedCourts = array_map(static function (array $court): array {
        $type = $court['court_type'] === 'OUTDOOR' ? 'Outdoor' : 'Indoor';
        $location = trim((string) $court['location']);
        return [
            'id' => (string) $court['id'],
            'code' => (string) $court['code'],
            'name' => (string) $court['name'],
            'sport' => $court['sport'] === 'Tennis' ? 'Tenis Lapangan' : (string) $court['sport'],
            'location' => $type . ($location !== '' ? ' · ' . $location : ''),
            'facilities' => (string) ($court['facilities'] ?? ''),
            'price' => (int) $court['session_rate'],
            'status' => (bool) $court['is_active'] ? 'Tersedia' : 'Tidak aktif',
        ];
    }, $courts);

    $mappedReservations = array_map(static function (array $reservation): array {
        $start = new DateTimeImmutable((string) $reservation['starts_at']);
        $end = new DateTimeImmutable((string) $reservation['ends_at']);
        $hours = max(1, (int) (($end->getTimestamp() - $start->getTimestamp()) / 3600));
        return [
            'id' => (string) $reservation['booking_code'],
            'name' => (string) ($reservation['customer_name'] ?: 'Pelanggan'),
            'whatsapp' => (string) ($reservation['customer_phone'] ?? ''),
            'courtId' => (string) $reservation['court_id'],
            'date' => $start->format('Y-m-d'),
            'time' => $start->format('H:i'),
            'duration' => $hours,
            'players' => (int) $reservation['players'],
            'total' => (int) $reservation['total_amount'],
            'method' => arenaDataPaymentMethod($reservation['payment_method']),
            'status' => arenaDataStatus((string) $reservation['reservation_status']),
            'paymentStatus' => arenaDataPaymentStatus((string) ($reservation['payment_status'] ?? 'PENDING')),
            'notes' => (string) ($reservation['notes'] ?? ''),
            'equipmentAmount' => (int) $reservation['equipment_amount'],
            'equipmentText' => (string) ($reservation['equipment_text'] ?? ''),
            'hasProof' => !empty($reservation['proof_file_path']),
            'phase' => $reservation['reservation_status'] === 'CHECKED_IN' ? 'checked_in' : '',
        ];
    }, $reservations->fetchAll(PDO::FETCH_ASSOC));

    $equipment = array_map(static function (array $item): array {
        return [
            'id' => (string) $item['id'],
            'name' => (string) $item['name'],
            'sport' => $item['sport'] === 'Tennis' ? 'Tenis Lapangan' : (string) $item['sport'],
            'rate' => (int) $item['rental_rate'],
            'stock' => (int) $item['stock_quantity'],
        ];
    }, $database->query(
        'SELECT e.id, e.name, e.rental_rate, e.stock_quantity, s.name AS sport
           FROM equipment e JOIN sports s ON s.id = e.sport_id WHERE e.is_active = 1 ORDER BY s.name, e.name'
    )->fetchAll(PDO::FETCH_ASSOC));

    // Slot terisi (semua pengguna, tanpa data pribadi) agar jadwal pelanggan akurat.
    $busy = array_map(static function (array $slot): array {
        $start = new DateTimeImmutable((string) $slot['starts_at']);
        $end = new DateTimeImmutable((string) $slot['ends_at']);
        return [
            'courtId' => (string) $slot['court_id'], 'date' => $start->format('Y-m-d'), 'time' => $start->format('H:i'),
            'duration' => max(1, (int) (($end->getTimestamp() - $start->getTimestamp()) / 3600)),
        ];
    }, $database->query(
        "SELECT court_id, starts_at, ends_at FROM reservations
          WHERE status IN ('WAITING_DP', 'WAITING_APPROVAL', 'APPROVED', 'CHECKED_IN') AND ends_at >= CURDATE()"
    )->fetchAll(PDO::FETCH_ASSOC));

    return ['ok' => true, 'data' => ['courts' => $mappedCourts, 'reservations' => $mappedReservations, 'equipment' => $equipment, 'busy' => $busy]];
}

function arenaDataSportId(PDO $database, string $sport): int
{
    if ($sport === 'Tenis Lapangan') {
        $statement = $database->prepare("SELECT id FROM sports WHERE name IN ('Tenis Lapangan', 'Tennis') ORDER BY name = 'Tenis Lapangan' DESC LIMIT 1");
    } else {
        $statement = $database->prepare('SELECT id FROM sports WHERE name = :name LIMIT 1');
        $statement->bindValue(':name', $sport);
    }
    $statement->execute();
    $id = $statement->fetchColumn();
    if ($id === false) {
        arenaDataRespond(422, ['ok' => false, 'message' => 'Jenis olahraga tidak dikenal.']);
    }
    return (int) $id;
}

function arenaDataFindReservation(PDO $database, int $userId, string $bookingCode, string $role): array
{
    $sql = 'SELECT id, court_id, starts_at, ends_at, status FROM reservations WHERE booking_code = :booking_code';
    if (!in_array($role, ['ADMIN', 'MANAGER'], true)) {
        $sql .= ' AND customer_id = :customer_id';
    }
    $sql .= ' LIMIT 1';
    $statement = $database->prepare($sql);
    $parameters = [':booking_code' => $bookingCode];
    if (!in_array($role, ['ADMIN', 'MANAGER'], true)) {
        $parameters[':customer_id'] = $userId;
    }
    $statement->execute($parameters);
    $reservation = $statement->fetch(PDO::FETCH_ASSOC);
    if (!is_array($reservation)) {
        arenaDataRespond(404, ['ok' => false, 'message' => 'Reservasi tidak ditemukan.']);
    }
    return $reservation;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    arenaDataRespond(405, ['ok' => false, 'message' => 'Metode permintaan tidak didukung.']);
}

$request = arenaDataReadRequest();
$providedToken = is_string($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '';
$sessionToken = $_SESSION['arena_csrf_token'] ?? '';
if (!is_string($sessionToken) || $sessionToken === '' || !hash_equals($sessionToken, $providedToken)) {
    arenaDataRespond(403, ['ok' => false, 'message' => 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu masuk kembali.']);
}

$sessionUser = $_SESSION['arena_user'] ?? null;
$userId = is_array($sessionUser) && is_numeric($sessionUser['id'] ?? null) ? (int) $sessionUser['id'] : 0;
if ($userId < 1) {
    arenaDataRespond(401, ['ok' => false, 'message' => 'Silakan masuk untuk mengakses data aplikasi.']);
}

$action = is_string($request['action'] ?? null) ? $request['action'] : '';
try {
    $database = getArenaDatabaseConnection();
    $userQuery = $database->prepare(
        'SELECT role FROM users WHERE id = :id AND status = :status LIMIT 1'
    );
    $userQuery->execute([':id' => $userId, ':status' => 'AKTIF']);
    $role = $userQuery->fetchColumn();
    if (!is_string($role) || !in_array($role, ['ADMIN', 'MANAGER', 'CUSTOMER'], true)) {
        $_SESSION = [];
        session_destroy();
        arenaDataRespond(401, ['ok' => false, 'message' => 'Akun tidak aktif. Silakan masuk kembali.']);
    }
    $_SESSION['arena_user']['role'] = $role;

    if ($action === 'bootstrap') {
        arenaDataRespond(200, arenaDataLoad($database, $userId, $role));
    }

    if ($action === 'save_court') {
        if (!in_array($role, ['ADMIN', 'MANAGER'], true)) {
            arenaDataRespond(403, ['ok' => false, 'message' => 'Hanya Admin dan Manager yang dapat mengelola data lapangan.']);
        }
        $id = is_string($request['id'] ?? null) ? $request['id'] : '';
        $name = is_string($request['name'] ?? null) ? trim($request['name']) : '';
        $sport = is_string($request['sport'] ?? null) ? trim($request['sport']) : '';
        $type = ($request['area'] ?? '') === 'Outdoor' ? 'OUTDOOR' : 'INDOOR';
        $location = is_string($request['building'] ?? null) ? trim($request['building']) : '';
        $facilities = is_string($request['facilities'] ?? null) ? trim($request['facilities']) : '';
        $price = filter_var($request['price'] ?? null, FILTER_VALIDATE_INT);
        $active = ($request['status'] ?? '') !== 'Tidak aktif';
        if (
            $name === '' || strlen($name) > 80 || !in_array($sport, ['Badminton', 'Tenis Lapangan', 'Tenis Meja', 'Padel', 'Pickleball'], true)
            || strlen($location) > 80 || strlen($facilities) > 255 || $price === false || $price < 1
        ) {
            arenaDataRespond(422, ['ok' => false, 'message' => 'Data lapangan tidak valid.']);
        }
        $sportId = arenaDataSportId($database, $sport);
        if ($id !== '') {
            if (!ctype_digit($id)) {
                arenaDataRespond(422, ['ok' => false, 'message' => 'ID lapangan tidak valid.']);
            }
            $statement = $database->prepare(
                'UPDATE courts SET sport_id = :sport_id, name = :name, court_type = :court_type,
                 location = :location, facilities = :facilities, session_rate = :session_rate, is_active = :is_active
                 WHERE id = :id'
            );
            $statement->execute([
                ':sport_id' => $sportId, ':name' => $name, ':court_type' => $type, ':location' => $location,
                ':facilities' => $facilities, ':session_rate' => $price, ':is_active' => (int) $active, ':id' => (int) $id,
            ]);
            if ($statement->rowCount() === 0) {
                $exists = $database->prepare('SELECT 1 FROM courts WHERE id = :id');
                $exists->execute([':id' => (int) $id]);
                if (!$exists->fetchColumn()) {
                    arenaDataRespond(404, ['ok' => false, 'message' => 'Lapangan tidak ditemukan.']);
                }
            }
        } else {
            $code = 'CR-' . strtoupper(bin2hex(random_bytes(5)));
            $statement = $database->prepare(
                'INSERT INTO courts (sport_id, code, name, court_type, location, facilities, session_rate, is_active)
                 VALUES (:sport_id, :code, :name, :court_type, :location, :facilities, :session_rate, :is_active)'
            );
            $statement->execute([
                ':sport_id' => $sportId, ':code' => $code, ':name' => $name, ':court_type' => $type,
                ':location' => $location, ':facilities' => $facilities, ':session_rate' => $price, ':is_active' => (int) $active,
            ]);
        }
        arenaDataRespond(200, arenaDataLoad($database, $userId, $role));
    }

    if ($action === 'delete_court') {
        if (!in_array($role, ['ADMIN', 'MANAGER'], true)) {
            arenaDataRespond(403, ['ok' => false, 'message' => 'Hanya Admin dan Manager yang dapat mengelola data lapangan.']);
        }
        $id = is_string($request['id'] ?? null) ? $request['id'] : '';
        if (!ctype_digit($id)) {
            arenaDataRespond(422, ['ok' => false, 'message' => 'ID lapangan tidak valid.']);
        }
        $reservationExists = $database->prepare('SELECT 1 FROM reservations WHERE court_id = :id LIMIT 1');
        $reservationExists->execute([':id' => (int) $id]);
        if ($reservationExists->fetchColumn()) {
            arenaDataRespond(409, ['ok' => false, 'message' => 'Lapangan masih memiliki riwayat reservasi dan tidak dapat dihapus.']);
        }
        $statement = $database->prepare('DELETE FROM courts WHERE id = :id');
        $statement->execute([':id' => (int) $id]);
        if ($statement->rowCount() !== 1) {
            arenaDataRespond(404, ['ok' => false, 'message' => 'Lapangan tidak ditemukan.']);
        }
        arenaDataRespond(200, arenaDataLoad($database, $userId, $role));
    }

    if ($action === 'create_reservation') {
        if ($role !== 'CUSTOMER') {
            arenaDataRespond(403, ['ok' => false, 'message' => 'Reservasi baru hanya dapat dibuat oleh akun Pengguna.']);
        }
        $name = is_string($request['name'] ?? null) ? trim($request['name']) : '';
        $phone = is_string($request['whatsapp'] ?? null) ? trim($request['whatsapp']) : '';
        $courtId = filter_var($request['courtId'] ?? null, FILTER_VALIDATE_INT);
        $date = is_string($request['date'] ?? null) ? $request['date'] : '';
        $time = is_string($request['time'] ?? null) ? $request['time'] : '';
        $duration = filter_var($request['duration'] ?? null, FILTER_VALIDATE_INT);
        $players = filter_var($request['players'] ?? null, FILTER_VALIDATE_INT);
        $notes = is_string($request['notes'] ?? null) ? trim($request['notes']) : '';
        $method = is_string($request['method'] ?? null) ? $request['method'] : '';
        $paymentMethods = ['Transfer Bank' => 'BANK_TRANSFER', 'E-Wallet' => 'E_WALLET', 'Pembayaran langsung' => 'CASH', 'QRIS' => 'QRIS'];
        $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $time);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $name === '' || strlen($name) > 100 || !preg_match('/\A[0-9+(). -]{8,20}\z/', $phone)
            || $courtId === false || $courtId < 1 || $start === false || $start->format('Y-m-d H:i') !== $date . ' ' . $time
            || (is_array($dateErrors) && ($dateErrors['warning_count'] || $dateErrors['error_count']))
            || $date < date('Y-m-d') || !preg_match('/\A(?:0[89]|1[0-9]|20):00\z/', $time)
            || $duration === false || $duration < 1 || $duration > 4
            || $players === false || $players < 1 || $players > 50 || strlen($notes) > 300
            || !isset($paymentMethods[$method])
        ) {
            arenaDataRespond(422, ['ok' => false, 'message' => 'Detail reservasi tidak valid. Periksa kembali isian Anda.']);
        }

        if ($start <= new DateTimeImmutable('now')) {
            arenaDataRespond(422, ['ok' => false, 'message' => 'Jam mulai sudah lewat. Pilih jadwal berikutnya.']);
        }
        $equipmentRequest = is_array($request['equipment'] ?? null) ? $request['equipment'] : [];
        $equipmentItems = [];
        if (count($equipmentRequest) > 10) {
            arenaDataRespond(422, ['ok' => false, 'message' => 'Peralatan yang dipilih terlalu banyak.']);
        }
        foreach ($equipmentRequest as $entry) {
            $equipmentId = is_array($entry) ? filter_var($entry['id'] ?? null, FILTER_VALIDATE_INT) : false;
            $quantity = is_array($entry) ? filter_var($entry['quantity'] ?? null, FILTER_VALIDATE_INT) : false;
            if ($equipmentId === false || $equipmentId < 1 || $quantity === false || $quantity < 1 || $quantity > 20 || isset($equipmentItems[$equipmentId])) {
                arenaDataRespond(422, ['ok' => false, 'message' => 'Pilihan peralatan tidak valid.']);
            }
            $equipmentItems[$equipmentId] = $quantity;
        }

        $database->beginTransaction();
        $courtQuery = $database->prepare(
            'SELECT c.id, c.sport_id, c.session_rate FROM courts c WHERE c.id = :id AND c.is_active = 1 FOR UPDATE'
        );
        $courtQuery->execute([':id' => $courtId]);
        $court = $courtQuery->fetch(PDO::FETCH_ASSOC);
        if (!is_array($court)) {
            $database->rollBack();
            arenaDataRespond(422, ['ok' => false, 'message' => 'Lapangan tidak tersedia. Pilih lapangan lain.']);
        }
        $end = $start->modify('+' . $duration . ' hours');
        if ($end->format('Y-m-d') !== $date || $end->format('H:i') > '21:00') {
            $database->rollBack();
            arenaDataRespond(422, ['ok' => false, 'message' => 'Reservasi harus selesai sebelum pukul 21.00.']);
        }
        $conflict = $database->prepare(
            "SELECT 1 FROM reservations
             WHERE court_id = :court_id AND status NOT IN ('REJECTED', 'CANCELLED')
               AND starts_at < :ends_at AND ends_at > :starts_at LIMIT 1 FOR UPDATE"
        );
        $conflict->execute([
            ':court_id' => $courtId,
            ':ends_at' => $end->format('Y-m-d H:i:s'),
            ':starts_at' => $start->format('Y-m-d H:i:s'),
        ]);
        if ($conflict->fetchColumn()) {
            $database->rollBack();
            arenaDataRespond(409, ['ok' => false, 'message' => 'Jadwal tersebut sudah dipesan. Pilih waktu lain.']);
        }

        $courtAmount = (int) $court['session_rate'] * $duration;
        $equipmentAmount = 0;
        $equipmentRows = [];
        foreach ($equipmentItems as $equipmentId => $quantity) {
            $itemQuery = $database->prepare(
                'SELECT id, name, rental_rate, stock_quantity FROM equipment
                  WHERE id = :id AND is_active = 1 AND sport_id = :sport_id FOR UPDATE'
            );
            $itemQuery->execute([':id' => $equipmentId, ':sport_id' => $court['sport_id']]);
            $item = $itemQuery->fetch(PDO::FETCH_ASSOC);
            if (!is_array($item)) {
                $database->rollBack();
                arenaDataRespond(422, ['ok' => false, 'message' => 'Peralatan tidak tersedia untuk olahraga ini.']);
            }
            $usedQuery = $database->prepare(
                "SELECT COALESCE(SUM(re.quantity), 0) FROM reservation_equipment re
                   JOIN reservations r ON r.id = re.reservation_id
                  WHERE re.equipment_id = :equipment_id
                    AND r.status IN ('WAITING_DP', 'WAITING_APPROVAL', 'APPROVED', 'CHECKED_IN')
                    AND r.starts_at < :ends_at AND r.ends_at > :starts_at"
            );
            $usedQuery->execute([
                ':equipment_id' => $equipmentId,
                ':ends_at' => $end->format('Y-m-d H:i:s'), ':starts_at' => $start->format('Y-m-d H:i:s'),
            ]);
            $remaining = (int) $item['stock_quantity'] - (int) $usedQuery->fetchColumn();
            if ($quantity > $remaining) {
                $database->rollBack();
                arenaDataRespond(409, ['ok' => false, 'message' => 'Stok ' . $item['name'] . ' tidak cukup pada jam tersebut (tersisa ' . max(0, $remaining) . ').']);
            }
            $equipmentAmount += (int) $item['rental_rate'] * $quantity;
            $equipmentRows[$equipmentId] = ['quantity' => $quantity, 'rate' => (int) $item['rental_rate']];
        }
        $total = $courtAmount + $equipmentAmount;
        $bookingCode = 'RSV-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $insert = $database->prepare(
            "INSERT INTO reservations
             (booking_code, customer_id, court_id, sport_id, customer_name, customer_phone, players, notes,
              starts_at, ends_at, court_amount, equipment_amount, total_amount, dp_required, status)
             VALUES
             (:booking_code, :customer_id, :court_id, :sport_id, :customer_name, :customer_phone, :players, :notes,
              :starts_at, :ends_at, :court_amount, :equipment_amount, :total_amount, :dp_required, 'WAITING_APPROVAL')"
        );
        $insert->execute([
            ':booking_code' => $bookingCode, ':customer_id' => $userId, ':court_id' => $courtId,
            ':sport_id' => $court['sport_id'], ':customer_name' => $name, ':customer_phone' => $phone,
            ':players' => $players, ':notes' => $notes !== '' ? $notes : null,
            ':starts_at' => $start->format('Y-m-d H:i:s'), ':ends_at' => $end->format('Y-m-d H:i:s'),
            ':court_amount' => $courtAmount, ':equipment_amount' => $equipmentAmount, ':total_amount' => $total, ':dp_required' => $total,
        ]);
        $reservationId = (int) $database->lastInsertId();
        foreach ($equipmentRows as $equipmentId => $line) {
            $database->prepare('INSERT INTO reservation_equipment (reservation_id, equipment_id, quantity, unit_rate) VALUES (:r, :e, :q, :u)')
                ->execute([':r' => $reservationId, ':e' => $equipmentId, ':q' => $line['quantity'], ':u' => $line['rate']]);
        }
        $payment = $database->prepare(
            "INSERT INTO payments (reservation_id, payment_type, amount, status, payment_method)
             VALUES (:reservation_id, 'DP', :amount, 'PENDING', :payment_method)"
        );
        $payment->execute([
            ':reservation_id' => $reservationId, ':amount' => $total, ':payment_method' => $paymentMethods[$method],
        ]);
        $database->commit();
        arenaDataRespond(201, arenaDataLoad($database, $userId, $role));
    }

    if ($action === 'update_reservation_status') {
        if (!in_array($role, ['ADMIN', 'MANAGER'], true)) {
            arenaDataRespond(403, ['ok' => false, 'message' => 'Hanya Admin dan Manager yang dapat menyetujui reservasi.']);
        }
        $code = is_string($request['id'] ?? null) ? $request['id'] : '';
        $status = is_string($request['status'] ?? null) ? $request['status'] : '';
        if (!in_array($status, ['Disetujui', 'Ditolak'], true)) {
            arenaDataRespond(422, ['ok' => false, 'message' => 'Status reservasi tidak valid.']);
        }
        $reservation = arenaDataFindReservation($database, $userId, $code, $role);
        if ($reservation['status'] !== 'WAITING_APPROVAL') {
            arenaDataRespond(409, ['ok' => false, 'message' => 'Reservasi ini tidak lagi menunggu persetujuan.']);
        }
        if ($status === 'Disetujui') {
            $paymentCheck = $database->prepare(
                "SELECT COUNT(*) FROM payments WHERE reservation_id = :id AND status = 'PAID'
                   OR (reservation_id = :id2 AND payment_method = 'CASH')"
            );
            $paymentCheck->execute([':id' => $reservation['id'], ':id2' => $reservation['id']]);
            if ((int) $paymentCheck->fetchColumn() === 0) {
                arenaDataRespond(409, ['ok' => false, 'message' => 'Verifikasi pembayaran (status Berhasil) terlebih dahulu sebelum menyetujui reservasi.']);
            }
            $conflict = $database->prepare(
                "SELECT 1 FROM reservations
                 WHERE court_id = :court_id AND id <> :id AND status NOT IN ('REJECTED', 'CANCELLED')
                   AND starts_at < :ends_at AND ends_at > :starts_at LIMIT 1"
            );
            $conflict->execute([
                ':court_id' => $reservation['court_id'], ':id' => $reservation['id'],
                ':ends_at' => $reservation['ends_at'], ':starts_at' => $reservation['starts_at'],
            ]);
            if ($conflict->fetchColumn()) {
                arenaDataRespond(409, ['ok' => false, 'message' => 'Jadwal berbenturan dengan reservasi lain.']);
            }
        }
        $nextStatus = $status === 'Disetujui' ? 'APPROVED' : 'REJECTED';
        $update = $database->prepare(
            'UPDATE reservations SET status = :status, approved_at = NOW(), approved_by = :approved_by WHERE id = :id'
        );
        $update->execute([':status' => $nextStatus, ':approved_by' => $userId, ':id' => $reservation['id']]);
        arenaDataRespond(200, arenaDataLoad($database, $userId, $role));
    }

    if ($action === 'cancel_reservation') {
        if ($role !== 'CUSTOMER') {
            arenaDataRespond(403, ['ok' => false, 'message' => 'Pembatalan reservasi hanya dapat dilakukan oleh akun Pengguna.']);
        }
        $code = is_string($request['id'] ?? null) ? $request['id'] : '';
        $reservation = arenaDataFindReservation($database, $userId, $code, $role);
        if (!in_array($reservation['status'], ['WAITING_DP', 'WAITING_APPROVAL'], true)) {
            arenaDataRespond(409, ['ok' => false, 'message' => 'Reservasi ini tidak dapat dibatalkan pada status saat ini.']);
        }
        $update = $database->prepare(
            "UPDATE reservations SET status = 'CANCELLED' WHERE id = :id AND customer_id = :customer_id"
        );
        $update->execute([':id' => $reservation['id'], ':customer_id' => $userId]);
        arenaDataRespond(200, arenaDataLoad($database, $userId, $role));
    }

    if ($action === 'update_reservation_progress') {
        if (!in_array($role, ['ADMIN', 'MANAGER'], true)) {
            arenaDataRespond(403, ['ok' => false, 'message' => 'Hanya Admin dan Manager yang dapat memproses check-in.']);
        }
        $code = is_string($request['id'] ?? null) ? $request['id'] : '';
        $step = is_string($request['step'] ?? null) ? $request['step'] : '';
        if (!in_array($step, ['check_in', 'complete'], true)) {
            arenaDataRespond(422, ['ok' => false, 'message' => 'Langkah tidak valid.']);
        }
        $reservation = arenaDataFindReservation($database, $userId, $code, $role);
        if ($step === 'check_in') {
            if ($reservation['status'] !== 'APPROVED') {
                arenaDataRespond(409, ['ok' => false, 'message' => 'Check-in hanya untuk reservasi yang sudah disetujui.']);
            }
            if (substr((string) $reservation['starts_at'], 0, 10) !== date('Y-m-d')) {
                arenaDataRespond(409, ['ok' => false, 'message' => 'Check-in hanya dapat dilakukan pada hari reservasi.']);
            }
            $next = 'CHECKED_IN';
        } else {
            if ($reservation['status'] !== 'CHECKED_IN') {
                arenaDataRespond(409, ['ok' => false, 'message' => 'Reservasi harus check-in terlebih dahulu sebelum diselesaikan.']);
            }
            $next = 'COMPLETED';
        }
        $database->prepare('UPDATE reservations SET status = :status WHERE id = :id')->execute([':status' => $next, ':id' => $reservation['id']]);
        arenaDataRespond(200, arenaDataLoad($database, $userId, $role));
    }

    if ($action === 'update_payment') {
        if (!in_array($role, ['ADMIN', 'MANAGER'], true)) {
            arenaDataRespond(403, ['ok' => false, 'message' => 'Hanya Admin dan Manager yang dapat memverifikasi pembayaran.']);
        }
        $code = is_string($request['id'] ?? null) ? $request['id'] : '';
        $status = is_string($request['status'] ?? null) ? $request['status'] : '';
        $method = is_string($request['method'] ?? null) ? $request['method'] : '';
        $statuses = ['Menunggu' => 'PENDING', 'Berhasil' => 'PAID', 'Gagal' => 'FAILED'];
        $methods = ['Transfer Bank' => 'BANK_TRANSFER', 'E-Wallet' => 'E_WALLET', 'Pembayaran langsung' => 'CASH', 'QRIS' => 'QRIS'];
        if (!isset($statuses[$status]) || !isset($methods[$method])) {
            arenaDataRespond(422, ['ok' => false, 'message' => 'Status atau metode pembayaran tidak valid.']);
        }
        $reservation = arenaDataFindReservation($database, $userId, $code, $role);
        $paymentExists = $database->prepare('SELECT id FROM payments WHERE reservation_id = :reservation_id LIMIT 1');
        $paymentExists->execute([':reservation_id' => $reservation['id']]);
        $paymentId = $paymentExists->fetchColumn();
        if ($paymentId === false) {
            arenaDataRespond(404, ['ok' => false, 'message' => 'Transaksi pembayaran tidak ditemukan.']);
        }
        if ($statuses[$status] === 'PAID' && $methods[$method] !== 'CASH') {
            $proofCheck = $database->prepare('SELECT proof_file_path FROM payments WHERE id = :id');
            $proofCheck->execute([':id' => $paymentId]);
            if (!$proofCheck->fetchColumn()) {
                arenaDataRespond(409, ['ok' => false, 'message' => 'Pelanggan belum mengunggah bukti pembayaran. Pembayaran non-tunai baru dapat ditandai berhasil setelah ada bukti.']);
            }
        }
        $payment = $database->prepare(
            'UPDATE payments p SET p.status = :status, p.payment_method = :payment_method,
                 p.verified_by = IF(:verified = 1, :verified_by, NULL),
                 p.verified_at = IF(:verified_at = 1, COALESCE(p.verified_at, NOW()), NULL),
                 p.paid_at = IF(:is_paid = 1, COALESCE(p.paid_at, NOW()), NULL)
             WHERE p.id = :payment_id'
        );
        $payment->execute([
            ':status' => $statuses[$status], ':payment_method' => $methods[$method],
            ':verified' => $statuses[$status] === 'PAID' ? 1 : 0,
            ':verified_by' => $userId,
            ':verified_at' => $statuses[$status] === 'PAID' ? 1 : 0,
            ':is_paid' => $statuses[$status] === 'PAID' ? 1 : 0, ':payment_id' => $paymentId,
        ]);
        arenaDataRespond(200, arenaDataLoad($database, $userId, $role));
    }

    arenaDataRespond(400, ['ok' => false, 'message' => 'Aksi tidak dikenali.']);
} catch (PDOException | RuntimeException $exception) {
    if (isset($database) && $database instanceof PDO && $database->inTransaction()) {
        $database->rollBack();
    }
    error_log('ARENA RAKET: data API failed: ' . $exception->getMessage());
    if ($exception instanceof PDOException && in_array((string) $exception->getCode(), ['42S02', '42S22'], true)) {
        arenaDataRespond(503, ['ok' => false, 'message' => 'Tabel database ARENA RAKET belum lengkap. Impor arenaraket_schema.sql melalui phpMyAdmin.']);
    }
    arenaDataRespond(500, ['ok' => false, 'message' => 'Data tidak dapat disimpan atau dimuat dari MySQL. Periksa skema database dan log Apache.']);
}
