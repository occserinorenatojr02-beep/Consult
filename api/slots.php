<?php
require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    require_login();
    $onlyAvailable = isset($_GET['available']) && $_GET['available'] === '1';

    $sql = 'SELECT s.*,
                   TIME_FORMAT(s.start_time, "%l:%i %p") AS start_time_label,
                   TIME_FORMAT(s.end_time, "%l:%i %p") AS end_time_label,
                   u.full_name AS faculty_name, u.department AS faculty_department,
                   b.id AS booking_id, st.full_name AS student_name
            FROM slots s
            JOIN users u ON s.faculty_id = u.id
            LEFT JOIN bookings b ON b.slot_id = s.id AND b.status NOT IN ("declined", "cancelled")
            LEFT JOIN users st ON b.student_id = st.id';
    if ($onlyAvailable) {
        $sql .= ' WHERE s.status = "available" AND b.id IS NULL AND s.slot_date >= CURDATE()';
    }
    $sql .= ' ORDER BY s.slot_date ASC, s.start_time ASC';

    $slots = $pdo->query($sql)->fetchAll();
    json_response(['slots' => $slots]);
}

if ($method === 'POST') {
    $faculty = require_role('faculty');
    $input = get_json_input();
    $date = $input['slot_date'] ?? '';
    $start = $input['start_time'] ?? '';
    $end = $input['end_time'] ?? '';
    $location = trim($input['location'] ?? 'Faculty Office');

    if ($date === '' || $start === '' || $end === '') {
        json_response(['error' => 'Date, start time, and end time are required'], 400);
    }

    // accept HH:MM or HH:MM:SS, always store HH:MM:00
    $timePattern = '/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/';
    if (!preg_match($timePattern, $start) || !preg_match($timePattern, $end)) {
        json_response(['error' => 'Invalid time format'], 400);
    }
    $start = substr($start, 0, 5) . ':00';
    $end = substr($end, 0, 5) . ':00';

    if ($end <= $start) {
        json_response(['error' => 'End time must be later than start time'], 400);
    }

    $stmt = $pdo->prepare('INSERT INTO slots (faculty_id, slot_date, start_time, end_time, location) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$faculty['id'], $date, $start, $end, $location]);
    json_response(['message' => 'Slot created', 'id' => (int)$pdo->lastInsertId()], 201);
}

if ($method === 'DELETE') {
    $faculty = require_role('faculty');
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare('DELETE FROM slots WHERE id = ? AND faculty_id = ? AND status = "available"');
    $stmt->execute([$id, $faculty['id']]);
    json_response(['message' => 'Slot removed']);
}

json_response(['error' => 'Method not allowed'], 405);