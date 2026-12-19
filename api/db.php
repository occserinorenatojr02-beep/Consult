<?php
$configFile = __DIR__ . '/config.local.php';
if (!file_exists($configFile)) {
    $configFile = __DIR__ . '/config.local.example.php';
}
$config = require $configFile;

// Railway variables mo-override sa local config
$dbHost = getenv('MYSQLHOST')     ?: $config['db_host'];
$dbPort = getenv('MYSQLPORT')     ?: $config['db_port'];
$dbName = getenv('MYSQLDATABASE') ?: $config['db_name'];
$dbUser = getenv('MYSQLUSER')     ?: $config['db_user'];
$dbPass = getenv('MYSQLPASSWORD');
if ($dbPass === false) {
    $dbPass = $config['db_pass'];
}

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $dbHost,
        (int)$dbPort,
        $dbName
    );
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json');

    $out = ['error' => 'Database connection failed'];

    // Debug ra kung APP_DEBUG=1 sa Railway Variables
    if (getenv('APP_DEBUG') === '1') {
        $out['detail'] = $e->getMessage();
        $out['host']   = $dbHost;
        $out['port']   = $dbPort;
        $out['db']     = $dbName;
        $out['user']   = $dbUser;
    }

    echo json_encode($out);
    exit;
}