<?php
require_once 'db.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// Отримати тіло запиту
$body = json_decode(file_get_contents('php://input'), true) ?? [];

switch ($action) {
    case 'register':
        if ($method !== 'POST') jsonResponse(['error' => 'Method not allowed'], 405);
        handleRegister($body);
        break;
    case 'login':
        if ($method !== 'POST') jsonResponse(['error' => 'Method not allowed'], 405);
        handleLogin($body);
        break;
    case 'profile':
        handleProfile();
        break;
    default:
        jsonResponse(['error' => 'Unknown action'], 400);
}

/**
 * Реєстрація нового користувача
 */
function handleRegister(array $data): void {
    $name  = trim($data['name']  ?? '');
    $phone = trim($data['phone'] ?? '');
    $email = trim($data['email'] ?? '');
    $pass  = $data['password']   ?? '';

    // Валідація
    if (!$name || !$email || !$pass) {
        jsonResponse(['error' => "Ім'я, email та пароль обов'язкові"], 400);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['error' => 'Невірний формат email'], 400);
    }
    if (strlen($pass) < 6) {
        jsonResponse(['error' => 'Пароль мінімум 6 символів'], 400);
    }

    $pdo = getConnection();

    // Перевірити чи email не зайнятий
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        jsonResponse(['error' => 'Email вже зареєстрований'], 409);
    }

    // Зберегти користувача
    $hash = password_hash($pass, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare(
        'INSERT INTO users (name, phone, email, password_hash, created_at)
         VALUES (?, ?, ?, ?, NOW())'
    );
    $stmt->execute([$name, $phone, $email, $hash]);
    $userId = $pdo->lastInsertId();

    // Створити токен сесії
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO sessions (user_id, token, created_at) VALUES (?, ?, NOW())')
        ->execute([$userId, $token]);

    jsonResponse([
        'success' => true,
        'token'   => $token,
        'user'    => ['id' => $userId, 'name' => $name, 'email' => $email, 'phone' => $phone],
    ]);
}

/**
 * Авторизація користувача
 */
function handleLogin(array $data): void {
    $email = trim($data['email']    ?? '');
    $pass  = $data['password']      ?? '';

    if (!$email || !$pass) {
        jsonResponse(['error' => 'Email та пароль обов\'язкові'], 400);
    }

    $pdo  = getConnection();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($pass, $user['password_hash'])) {
        jsonResponse(['error' => 'Невірний email або пароль'], 401);
    }

    // Оновити або створити токен
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('DELETE FROM sessions WHERE user_id = ?')->execute([$user['id']]);
    $pdo->prepare('INSERT INTO sessions (user_id, token, created_at) VALUES (?, ?, NOW())')
        ->execute([$user['id'], $token]);

    jsonResponse([
        'success' => true,
        'token'   => $token,
        'user'    => [
            'id'    => $user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
            'phone' => $user['phone'],
        ],
    ]);
}

/**
 * Отримати профіль за токеном
 */
function handleProfile(): void {
    $token = getBearerToken();
    if (!$token) jsonResponse(['error' => 'Не авторизовано'], 401);

    $pdo  = getConnection();
    $stmt = $pdo->prepare(
        'SELECT u.id, u.name, u.email, u.phone, u.created_at
         FROM users u
         JOIN sessions s ON s.user_id = u.id
         WHERE s.token = ?'
    );
    $stmt->execute([$token]);
    $user = $stmt->fetch();
    if (!$user) jsonResponse(['error' => 'Сесія недійсна'], 401);

    jsonResponse(['success' => true, 'user' => $user]);
}

function getBearerToken(): ?string {
    $headers = getallheaders();
    $auth    = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    if (preg_match('/Bearer\s+(.+)/i', $auth, $m)) return $m[1];
    return null;
}
