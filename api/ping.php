<?php
require_once __DIR__ . '/auth.php';
header('Content-Type: application/json; charset=utf-8');

if (current_user()) {
    $_SESSION['last_active'] = time();
    echo json_encode(['alive' => true]);
} else {
    http_response_code(401);
    echo json_encode(['alive' => false]);
}