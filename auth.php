<?php
require_once __DIR__ . '/db.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    $action = $_GET['action'] ?? '';

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $pdo = db();

    switch ($action) {

        case 'register':
            $name = trim($input['name'] ?? '');
            $email = strtolower(trim($input['email'] ?? ''));
            $password = $input['password'] ?? '';

            if (!$name || !$email || !$password) {
                http_response_code(400);
                json_response(['message' => 'Name, email, and password required'], 400);
            }

            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                http_response_code(409);
                json_response(['message' => 'Email already registered'], 409);
            }

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)'
            );
            $stmt->execute([$name, $email, $hash]);

            // Do NOT log in automatically. Just return success.
            // $_SESSION['user'] = ...; 

            http_response_code(200);
            json_response(['message' => 'Registration successful. Please log in.']);
            break;

        case 'login':
            $email = strtolower(trim($input['email'] ?? ''));
            $password = $input['password'] ?? '';

            if (!$email || !$password) {
                http_response_code(400);
                json_response(['message' => 'Email and password required'], 400);
            }

            $stmt = $pdo->prepare(
                'SELECT id, name, email, password_hash FROM users WHERE email = ?'
            );
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                http_response_code(401);
                json_response(['message' => 'Invalid credentials'], 401);
            }

            $_SESSION['user'] = [
                'id'    => (int)$user['id'],
                'name'  => $user['name'],
                'email' => $user['email']
            ];

            http_response_code(200);
            json_response(['user' => $_SESSION['user']]);
            break;

        case 'logout':
            $_SESSION = [];
            session_destroy();
            http_response_code(200);
            json_response(['message' => 'Logged out']);
            break;

        case 'session':
            // Return current session user
            if (isset($_SESSION['user'])) {
                http_response_code(200);
                json_response(['user' => $_SESSION['user']]);
            } else {
                http_response_code(200);
                json_response(['user' => null]);
            }
            break;

        default:
            http_response_code(400);
            json_response(['message' => 'Invalid action'], 400);
    }
}

http_response_code(405);
echo json_encode(['message' => 'Method not allowed']);
exit;