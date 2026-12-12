<?php
require_once __DIR__ . '/../../api/auth.php';
require_once __DIR__ . '/../../api/db.php';

// Asa i-redirect ang wala naka-login (React login page).
// Sa Railway, ang React naa sa root, ug naggamit og hash router (#/login).
if (!defined('FRONTEND_LOGIN_URL')) {
    $isLocal = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1'], true);
    define('FRONTEND_LOGIN_URL', $isLocal ? 'http://localhost:5173/login' : '/#/login');
}

$facultyUser = current_user();
if (!$facultyUser || ($facultyUser['role'] ?? '') !== 'faculty') {
    header('Location: ' . FRONTEND_LOGIN_URL);
    exit;
}