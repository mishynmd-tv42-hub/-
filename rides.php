<?php
require_once 'db.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// Авторизація через Bearer токен
$token = getBearerToken();
if (!$token) jsonResponse(['error' => 'Не авторизовано'], 401);

$pdo  = getConnection();
$stmt = $pdo->prepare('SELECT user_id FROM sessions WHERE token = ?');
$stmt->execute([$token]);
$session = $stmt->fetch();
if (!$session) jsonResponse(['error' => 'Сесія недійсна'], 401);
$userId = $session['user_id'];

$body = json_decode(file_get_contents('php://input'), true) ?? [];

switch ($action) {
    case 'create':
        if ($method !== 'POST') jsonResponse(['error' => 'Method not allowed'], 405);
        createRide($pdo, $userId, $body);
        break;
    case 'list':
        listRides($pdo, $userId);
        break;
    case 'get':
        getRide($pdo, $userId, (int)($_GET['id'] ?? 0));
        break;
    case 'cancel':
        cancelRide($pdo, $userId, (int)($_GET['id'] ?? 0));
        break;
    case 'drivers':
        getNearbyDrivers($pdo);
        break;
    default:
        jsonResponse(['error' => 'Unknown action'], 400);
}

/**
 * Створити нове замовлення
 */
function createRide(PDO $pdo, int $userId, array $data): void {
    $from   = trim($data['from_address'] ?? '');
    $to     = trim($data['to_address']   ?? '');
    $tariff = $data['tariff']            ?? 'Економ';
    $price  = (float)($data['price']     ?? 0);

    if (!$from || !$to) {
        jsonResponse(['error' => 'Адреси відправлення та призначення обов\'язкові'], 400);
    }

    $allowedTariffs = ['Економ', 'Комфорт', 'Бізнес', 'Вантаж'];
    if (!in_array($tariff, $allowedTariffs)) {
        jsonResponse(['error' => 'Невідомий тариф'], 400);
    }

    // Знайти доступного водія
    $stmt = $pdo->prepare(
        'SELECT * FROM drivers WHERE status = "available" ORDER BY RAND() LIMIT 1'
    );
    $stmt->execute();
    $driver = $stmt->fetch();

    $driverId = $driver ? $driver['id'] : null;
    $eta      = $driver ? $driver['eta_minutes'] : null;

    $stmt = $pdo->prepare(
        'INSERT INTO rides
         (user_id, driver_id, from_address, to_address, tariff, price, status, eta_minutes, created_at)
         VALUES (?, ?, ?, ?, ?, ?, "searching", ?, NOW())'
    );
    $stmt->execute([$userId, $driverId, $from, $to, $tariff, $price, $eta]);
    $rideId = $pdo->lastInsertId();

    // Оновити статус водія
    if ($driverId) {
        $pdo->prepare('UPDATE drivers SET status = "busy" WHERE id = ?')
            ->execute([$driverId]);
    }

    $ride = $pdo->prepare('SELECT r.*, d.name as driver_name, d.car_model, d.car_plate, d.rating
                           FROM rides r
                           LEFT JOIN drivers d ON d.id = r.driver_id
                           WHERE r.id = ?');
    $ride->execute([$rideId]);

    jsonResponse([
        'success' => true,
        'ride'    => $ride->fetch(),
        'message' => $driverId ? "Водій {$driver['name']} прийняв замовлення" : 'Шукаємо водія...',
    ], 201);
}

/**
 * Список поїздок користувача
 */
function listRides(PDO $pdo, int $userId): void {
    $page     = max(1, (int)($_GET['page'] ?? 1));
    $perPage  = 10;
    $offset   = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        'SELECT r.*, d.name as driver_name, d.car_model, d.car_plate, d.rating
         FROM rides r
         LEFT JOIN drivers d ON d.id = r.driver_id
         WHERE r.user_id = ?
         ORDER BY r.created_at DESC
         LIMIT ? OFFSET ?'
    );
    $stmt->execute([$userId, $perPage, $offset]);
    $rides = $stmt->fetchAll();

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM rides WHERE user_id = ?');
    $countStmt->execute([$userId]);
    $total = (int)$countStmt->fetchColumn();

    jsonResponse([
        'success'    => true,
        'rides'      => $rides,
        'total'      => $total,
        'page'       => $page,
        'total_pages' => ceil($total / $perPage),
    ]);
}

/**
 * Отримати деталі поїздки
 */
function getRide(PDO $pdo, int $userId, int $rideId): void {
    if (!$rideId) jsonResponse(['error' => 'ID обов\'язковий'], 400);

    $stmt = $pdo->prepare(
        'SELECT r.*, d.name as driver_name, d.car_model, d.car_plate, d.rating, d.phone as driver_phone
         FROM rides r
         LEFT JOIN drivers d ON d.id = r.driver_id
         WHERE r.id = ? AND r.user_id = ?'
    );
    $stmt->execute([$rideId, $userId]);
    $ride = $stmt->fetch();

    if (!$ride) jsonResponse(['error' => 'Поїздку не знайдено'], 404);
    jsonResponse(['success' => true, 'ride' => $ride]);
}

/**
 * Скасувати поїздку
 */
function cancelRide(PDO $pdo, int $userId, int $rideId): void {
    if (!$rideId) jsonResponse(['error' => 'ID обов\'язковий'], 400);

    $stmt = $pdo->prepare('SELECT * FROM rides WHERE id = ? AND user_id = ?');
    $stmt->execute([$rideId, $userId]);
    $ride = $stmt->fetch();
    if (!$ride) jsonResponse(['error' => 'Поїздку не знайдено'], 404);

    if (!in_array($ride['status'], ['searching', 'accepted'])) {
        jsonResponse(['error' => 'Поїздку неможливо скасувати на цьому етапі'], 400);
    }

    $pdo->prepare('UPDATE rides SET status = "cancelled" WHERE id = ?')
        ->execute([$rideId]);

    if ($ride['driver_id']) {
        $pdo->prepare('UPDATE drivers SET status = "available" WHERE id = ?')
            ->execute([$ride['driver_id']]);
    }

    jsonResponse(['success' => true, 'message' => 'Поїздку скасовано']);
}

/**
 * Отримати доступних водіїв поблизу
 */
function getNearbyDrivers(PDO $pdo): void {
    $lat = (float)($_GET['lat'] ?? 50.4501);
    $lng = (float)($_GET['lng'] ?? 30.5234);

    $stmt = $pdo->prepare(
        'SELECT id, name, car_model, car_plate, tariff, rating, eta_minutes, lat, lng
         FROM drivers
         WHERE status = "available"
         ORDER BY eta_minutes ASC
         LIMIT 10'
    );
    $stmt->execute();
    $drivers = $stmt->fetchAll();

    jsonResponse(['success' => true, 'drivers' => $drivers]);
}

function getBearerToken(): ?string {
    $headers = getallheaders();
    $auth    = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    if (preg_match('/Bearer\s+(.+)/i', $auth, $m)) return $m[1];
    return null;
}
