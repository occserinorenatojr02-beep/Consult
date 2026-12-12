<?php
require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/db.php';

$stmt = $pdo->query('SELECT 1');
json_response([
    'status' => 'ok',
    'database' => (bool)$stmt->fetchColumn(),
    'timestamp' => date('c'),
]);