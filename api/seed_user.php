<?php
// Usa-ra-ka-gamit nga script: mohimo og account gikan sa env values.
// Ibutang sa api/seed_user.php. TANGTANGA KINI human magamit.

require_once __DIR__ . '/db.php'; // naghatag sa $pdo

// 1) Basaha ang api/.env kung naa (para sa XAMPP/local). Sa hosting, ang tinuod nga env variables ang gamiton.
$envFile = __DIR__ . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if (getenv($key) === false) {
            putenv($key . '=' . trim($value, " \t\"'"));
        }
    }
}

function out(string $msg, int $code = 200): void {
    if (PHP_SAPI !== 'cli') {
        http_response_code($code);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo $msg . PHP_EOL;
    exit;
}

// 2) Proteksyon: sa browser, kinahanglan ang tama nga ?token=
if (PHP_SAPI !== 'cli') {
    $expected = getenv('SEED_TOKEN');
    if (!$expected || !hash_equals($expected, $_GET['token'] ?? '')) {
        out('Forbidden.', 403);
    }
}

$email      = trim((string)getenv('SEED_EMAIL'));
$password   = (string)getenv('SEED_PASSWORD');
$fullName   = trim((string)(getenv('SEED_NAME') ?: 'Faculty Admin'));
$role       = trim((string)(getenv('SEED_ROLE') ?: 'faculty'));
$department = trim((string)(getenv('SEED_DEPARTMENT') ?: 'IT'));
$studentId  = trim((string)getenv('SEED_STUDENT_ID')) ?: null; // para sa student lang

if ($email === '' || $password === '') {
    out('Butangi og SEED_EMAIL ug SEED_PASSWORD sa env.', 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    out('Dili valid ang SEED_EMAIL.', 400);
}
if (strlen($password) < 8) {
    out('Gamita og labing menos 8 ka karakter nga password.', 400);
}
if (!in_array($role, ['faculty', 'student'], true)) {
    out('SEED_ROLE kinahanglan faculty o student.', 400);
}

if ($role === 'student' && $studentId === null) {
    out('Butangi og SEED_STUDENT_ID kung student ang SEED_ROLE.', 400);
}
if ($role === 'faculty') {
    $studentId = null; // NULL for faculty, sama sa imong database
}

// 3) Ayaw i-overwrite kung naa nay account
$check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$check->execute([$email]);
if ($check->fetch()) {
    out('Naa na ang account nga kana nga email. Walay gibag-o.');
}

$stmt = $pdo->prepare(
    "INSERT INTO users (full_name, email, password_hash, role, account_status, student_id, department)
     VALUES (?, ?, ?, ?, 'active', ?, ?)"
);
$stmt->execute([$fullName, $email, password_hash($password, PASSWORD_DEFAULT), $role, $studentId, $department]);

out("Nahimo na ang {$role} account para sa {$email}. Tangtanga na karon ang seed_user.php ug ang SEED_PASSWORD sa env.");