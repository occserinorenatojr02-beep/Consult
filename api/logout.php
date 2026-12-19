<?php
require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/auth.php';

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

json_response(['message' => 'Logged out successfully']);