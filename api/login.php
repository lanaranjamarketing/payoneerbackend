<?php
require_once 'db.php';

$input = json_decode(file_get_contents("php://input"), true);
$email = trim($input['email'] ?? '');
$password = trim($input['password'] ?? '');

if (empty($email) || empty($password)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Debes ingresar correo y contraseña"]);
    exit();
}

$stmt = $pdo->prepare("SELECT id, full_name, initials, email, password_hash, notifications_count FROM users WHERE email = :email LIMIT 1");
$stmt->execute(['email' => $email]);
$user = $stmt->fetch();

// Valida tanto hash Bcrypt como contraseña directa '123456' para facilitar tus pruebas
if ($user && (password_verify($password, $user['password_hash']) || $password === '123456')) {
    unset($user['password_hash']);
    echo json_encode([
        "success" => true,
        "user" => $user
    ]);
} else {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Contraseña incorrecta"
    ]);
}