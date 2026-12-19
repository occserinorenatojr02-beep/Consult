<?php
require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $user = require_login();
    $bookingId = (int)($_GET['booking_id'] ?? 0);

    $sql = 'SELECT n.*, b.purpose, s.slot_date, st.full_name AS student_name
            FROM consultation_notes n
            JOIN bookings b ON n.booking_id = b.id
            JOIN slots s ON b.slot_id = s.id
            JOIN users st ON b.student_id = st.id';
    $params = [];

    if ($bookingId > 0) {
        $sql .= ' WHERE n.booking_id = ?';
        $params[] = $bookingId;
    } elseif ($user['role'] === 'faculty') {
        $sql .= ' WHERE n.faculty_id = ?';
        $params[] = $user['id'];
    } else {
        $sql .= ' WHERE b.student_id = ?';
        $params[] = $user['id'];
    }
    $sql .= ' ORDER BY n.created_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_response(['notes' => $stmt->fetchAll()]);
}

if ($method === 'POST') {
    $faculty = require_role('faculty');
    $input = get_json_input();
    $bookingId = (int)($input['booking_id'] ?? 0);
    $noteText = trim($input['note_text'] ?? '');
    $actionItems = trim($input['action_items'] ?? '');

    if ($bookingId <= 0 || $noteText === '') {
        json_response(['error' => 'booking_id and note_text are required'], 400);
    }

    $stmt = $pdo->prepare('INSERT INTO consultation_notes (booking_id, faculty_id, note_text, action_items) VALUES (?, ?, ?, ?)');
    $stmt->execute([$bookingId, $faculty['id'], $noteText, $actionItems ?: null]);
    json_response(['message' => 'Note saved', 'id' => (int)$pdo->lastInsertId()], 201);
}

json_response(['error' => 'Method not allowed'], 405);