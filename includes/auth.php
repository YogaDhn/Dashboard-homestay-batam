<?php
declare(strict_types=1);

/**
 * Helper autentikasi berbasis PHP Session.
 */
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    session_name('ERPHOMESTAY_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function currentUser(): ?array
{
    startSecureSession();
    if (empty($_SESSION['auth_user']) || !is_array($_SESSION['auth_user'])) {
        return null;
    }
    return $_SESSION['auth_user'];
}

function isLoggedIn(): bool
{
    return currentUser() !== null;
}

/**
 * Dipanggil di awal halaman PHP biasa (seperti index.php / booking_erp.php).
 * Jika belum login, arahkan ke login.php.
 */
function requirePageLogin(string $loginUrl = 'login.php'): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    if (!isLoggedIn()) {
        header('Location: ' . $loginUrl);
        exit;
    }
}

/**
 * Dipanggil di awal endpoint API (folder api/).
 * Jika belum login, kembalikan HTTP 401 JSON.
 */
function requireApiLogin(array $allowedRoles = []): array
{
    $user = currentUser();
    if ($user === null) {
        sendJsonResponse([
            'ok' => false,
            'status' => 'error',
            'message' => 'Sesi berakhir atau belum login. Silakan login terlebih dahulu.',
        ], 401);
    }

    if (!empty($allowedRoles)) {
        $role = strtolower((string) ($user['role'] ?? ''));
        $normalizedRoles = array_map('strtolower', $allowedRoles);
        if (!in_array($role, $normalizedRoles, true)) {
            sendJsonResponse([
                'ok' => false,
                'status' => 'error',
                'message' => 'Akses ditolak untuk peran pengguna ini.',
            ], 403);
        }
    }

    return $user;
}