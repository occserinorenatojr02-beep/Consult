<?php
require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Method not allowed'], 405);
}

$input = get_json_input();
$email = trim($input['email'] ?? '');
$password = $input['password'] ?? '';

if ($email === '' || $password === '') {
    json_response(['error' => 'Email and password are required'], 400);
}

$stmt = $pdo->prepare('SELECT id, full_name, email, password_hash, role, student_id, department FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash'])) {
    json_response(['error' => 'Invalid email or password'], 401);
}

// Hiwalay na portal: tanggihan ang account na hindi tugma sa role ng portal na ito.
// Halimbawa, hindi makakapag-login ang student sa faculty domain, at kabaligtaran.
$appRole = app_role();
if ($appRole !== '' && ($user['role'] ?? '') !== $appRole) {
    json_response(['error' => "This portal is for {$appRole} accounts only. Please use the correct site for your account."], 403);
}

unset($user['password_hash']);
session_regenerate_id(true);
$_SESSION['user'] = $user;

// Relative path: mo-work sa Railway (walay :8080) ug sa local XAMPP
$base = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
$facultyUrl = ($base === '' ? '' : $base) . '/faculty/dashboard.php';

json_response([
    'message' => 'Login successful',
    'user' => $user,
    'redirect' => $user['role'] === 'faculty' ? $facultyUrl : '/student/dashboard',
]);