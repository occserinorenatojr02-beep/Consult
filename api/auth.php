<?php
const SESSION_LIFETIME = 60 * 60 * 24 * 30; // 30 days (in seconds)

if (session_status() === PHP_SESSION_NONE) {
    // Unique nga ngalan: dili ma-overwrite sa ubang localhost project nga naggamit sa default nga PHPSESSID
    session_name('IT304SESSID');

    // Dedicated folder aron dili ma-clear sa default 24-min PHP garbage collection
    $sessionDir = __DIR__ . '/../sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0777, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    } else {
        // Kung muabot ani, mogamit na lang og default path (24 min) -> makita sa PHP error log
        error_log('IT304: The sessions folder is not writable, so the default session path is being used.');
    }

    ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME);
    ini_set('session.use_strict_mode', '1');

    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Refresh ang cookie expiration kada load sa page
if (isset($_SESSION['user']) && !headers_sent()) {
    setcookie(session_name(), session_id(), [
        'expires' => time() + SESSION_LIFETIME,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * Ang role na pinapayagan sa deployment na ito, galing sa APP_ROLE na environment variable.
 * 'faculty' sa faculty domain, 'student' sa student domain.
 * Walang laman (halimbawa sa local XAMPP) = lahat ng role ay pinapayagan.
 */
function app_role(): string {
    $role = getenv('APP_ROLE');
    return is_string($role) ? strtolower(trim($role)) : '';
}

function current_user(): ?array {
    $user = $_SESSION['user'] ?? null;

    // Dagdag na proteksyon: kahit may session, hindi ituturing na naka-login
    // kung hindi tugma ang role ng user sa role ng portal na ito.
    $appRole = app_role();
    if ($user && $appRole !== '' && ($user['role'] ?? '') !== $appRole) {
        return null;
    }

    return $user;
}

function require_login(): array {
    $user = current_user();
    if (!$user) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Authentication required']);
        exit;
    }
    return $user;
}

function require_role(string $role): array {
    $user = require_login();
    if (($user['role'] ?? '') !== $role) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['error' => "Access denied. {$role} role required."]);
        exit;
    }
    return $user;
}