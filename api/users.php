<?php
require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

require_role('faculty');
$stmt = $pdo->query('SELECT id, full_name, email, role, student_id, department, created_at FROM users ORDER BY role ASC, full_name ASC');
json_response(['users' => $stmt->fetchAll()]);