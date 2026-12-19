<?php
return [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'it304_consultation',
    'db_user' => 'root',
    'db_pass' => '',
    'allowed_origin' => getenv('ALLOWED_ORIGIN') ?: 'http://localhost:5173',
];