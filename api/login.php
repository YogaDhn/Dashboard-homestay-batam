<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

startSecureSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse([
        'ok' => false,
        'status' => 'error',
        'message' => 'Metode request tidak diizinkan. Gunakan POST.',
    ], 405);
}

$rawInput = file_get_contents('php://input');
$jsonData = json_decode($rawInput ?: '', true);

$username = trim((string) (
    (is_array($jsonData) ? ($jsonData['username'] ?? '') : '')
    ?: ($_POST['username'] ?? '')
));
$password = (string) (
    (is_array($jsonData) ? ($jsonData['password'] ?? '') : '')
    ?: ($_POST['password'] ?? '')
);

if ($username === '' || $password === '') {
    sendJsonResponse([
        'ok' => false,
        'status' => 'error',
        'message' => 'Username dan password wajib diisi.',
    ], 422);
}

try {
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT user_id, nama, username, password_hash, role, is_active
         FROM users
         WHERE username = :username
         LIMIT 1'
    );
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch();

    if (!$user || (int) ($user['is_active'] ?? 0) !== 1) {
        sendJsonResponse([
            'ok' => false,
            'status' => 'error',
            'message' => 'Username atau password salah, atau akun tidak aktif.',
        ], 401);
    }

    $hash = (string) ($user['password_hash'] ?? '');
    if ($hash === '' || !password_verify($password, $hash)) {
        sendJsonResponse([
            'ok' => false,
            'status' => 'error',
            'message' => 'Username atau password salah.',
        ], 401);
    }

    session_regenerate_id(true);

    $_SESSION['auth_user'] = [
        'user_id' => (int) $user['user_id'],
        'nama' => (string) $user['nama'],
        'username' => (string) $user['username'],
        'role' => (string) $user['role'],
    ];

    sendJsonResponse([
        'ok' => true,
        'status' => 'ok',
        'message' => 'Login berhasil.',
        'user' => $_SESSION['auth_user'],
    ], 200);
} catch (Throwable $e) {
    sendJsonResponse([
        'ok' => false,
        'status' => 'error',
        'message' => 'Terjadi kesalahan pada server saat proses login.',
    ], 500);
}