<?php
require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Method not allowed'], 405);
}

// Ang role gikan sa server (APP_ROLE sa Railway), dili gikan sa browser.
// Mao nga ang student domain dili makahimo og faculty account.
$role = (getenv('APP_ROLE') === 'faculty') ? 'faculty' : 'student';

$input = get_json_input();
$fullName = trim($input['full_name'] ?? '');
$email = trim($input['email'] ?? '');
$password = $input['password'] ?? '';
$department = trim($input['department'] ?? '') ?: ($role === 'faculty' ? 'IT Department' : 'BSIT');

// Student ID para sa student lang
$studentId = $role === 'student' ? trim($input['student_id'] ?? '') : '';

if ($fullName === '' || strlen($password) < 6) {
    json_response(['error' => 'Full name and a password of at least 6 characters are required'], 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(['error' => 'Please enter a valid email'], 400);
}
if ($role === 'student' && $studentId === '') {
    json_response(['error' => 'Student ID is required'], 400);
}

$check = $pdo->prepare('SELECT id FROM users WHERE email = ? OR (? <> "" AND student_id = ?) LIMIT 1');
$check->execute([$email, $studentId, $studentId]);
if ($check->fetch()) {
    json_response(['error' => 'Email or Student ID is already registered'], 409);
}

$hash = password_hash($password, PASSWORD_BCRYPT);

try {
    $stmt = $pdo->prepare(
        'INSERT INTO users (full_name, email, password_hash, role, student_id, department)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$fullName, $email, $hash, $role, $studentId ?: null, $department]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        json_response(['error' => 'Email or Student ID is already registered'], 409);
    }
    error_log('Register failed: ' . $e->getMessage());
    json_response(['error' => 'Registration failed: ' . $e->getMessage()], 500); // remove the message before submitting
}

$user = [
    'id' => (int)$pdo->lastInsertId(),
    'full_name' => $fullName,
    'email' => $email,
    'role' => $role,
    'student_id' => $studentId ?: null,
    'department' => $department,
];

session_regenerate_id(true);
$_SESSION['user'] = $user;

json_response(['message' => 'Registration successful', 'user' => $user], 201);