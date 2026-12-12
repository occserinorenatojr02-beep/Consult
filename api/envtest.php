<?php
header('Content-Type: application/json');
echo json_encode([
    'MYSQLHOST'     => getenv('MYSQLHOST') ?: null,
    'MYSQLPORT'     => getenv('MYSQLPORT') ?: null,
    'MYSQLDATABASE' => getenv('MYSQLDATABASE') ?: null,
    'MYSQLUSER'     => getenv('MYSQLUSER') ?: null,
    'has_password'  => getenv('MYSQLPASSWORD') !== false,
    'APP_DEBUG'     => getenv('APP_DEBUG') ?: null,
    'db_php_has_debug' => strpos(file_get_contents(__DIR__ . '/db.php'), 'APP_DEBUG') !== false,
]);