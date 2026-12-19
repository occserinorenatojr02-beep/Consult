<?php
require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/auth.php';

$user = current_user();
if (!$user) {
    json_response(['authenticated' => false, 'user' => null]);
}

json_response(['authenticated' => true, 'user' => $user]);