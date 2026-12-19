<?php
require_once __DIR__ . '/../api/auth.php';

// I-clear ang session data
$_SESSION = [];

// I-delete ang session cookie
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// I-destroy ang session
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

// Redirect padulong sa React login page
$isLocal = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1'], true);
$loginUrl = $isLocal ? 'http://localhost:5173/login' : '/#/login';
header("Location: $loginUrl");
exit;