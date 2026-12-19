<?php
/**
 * notes.php (consultation notes)
 *   GET  -> faculty see notes they wrote; students see notes on their own bookings
 *   POST -> faculty: create a note        { booking_id, note_text, action_items?, follow_up_status? }
 *           student: acknowledge a note   { note_id, comment }
 */

require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$method = $_SERVER['REQUEST_METHOD'];

// ---------------------------------------------------------------
// GET
// ---------------------------------------------------------------
if ($method === 'GET') {
    $user = require_login();
    $bookingId = (int)($_GET['booking_id'] ?? 0);

    $sql = 'SELECT n.*, b.purpose, s.slot_date, st.full_name AS student_name
            FROM consultation_notes n
            JOIN bookings b ON n.booking_id = b.id
            JOIN slots s ON b.slot_id = s.id
            JOIN users st ON b.student_id = st.id';

    // Always scope by role, so a booking_id can't be used to read someone else's note
    $where  = [];
    $params = [];
    if ($user['role'] === 'faculty') {
        $where[]  = 'n.faculty_id = ?';
        $params[] = $user['id'];
    } else {
        $where[]  = 'b.student_id = ?';
        $params[] = $user['id'];
    }
    if ($bookingId > 0) {
        $where[]  = 'n.booking_id = ?';
        $params[] = $bookingId;
    }
    $sql .= ' WHERE ' . implode(' AND ', $where) . ' ORDER BY n.created_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_response(['success' => true, 'notes' => $stmt->fetchAll()]);
}

// ---------------------------------------------------------------
// POST
// ---------------------------------------------------------------
if ($method === 'POST') {
    $user  = require_login();
    $input = get_json_input();

    // ---- STUDENT: acknowledge / comment on a note ----
    if (isset($input['note_id'])) {
        $student = require_role('student');
        $noteId  = (int)$input['note_id'];
        $comment = trim($input['comment'] ?? '');

        if ($noteId <= 0 || $comment === '') {
            json_response(['error' => 'note_id and comment are required'], 400);
        }
        if (mb_strlen($comment) > 1000) {
            json_response(['error' => 'Comment is too long (max 1000 characters)'], 400);
        }

        // The note must belong to one of THIS student's bookings
        $chk = $pdo->prepare(
            'SELECT n.id FROM consultation_notes n
             JOIN bookings b ON n.booking_id = b.id
             WHERE n.id = ? AND b.student_id = ?'
        );
        $chk->execute([$noteId, $student['id']]);
        if (!$chk->fetch()) {
            json_response(['error' => 'Note not found'], 404);
        }

        $pdo->prepare('UPDATE consultation_notes SET comment = ? WHERE id = ?')
            ->execute([$comment, $noteId]);
        json_response(['success' => true, 'message' => 'Comment saved']);
    }

    // ---- FACULTY: create a note ----
    $faculty     = require_role('faculty');
    $bookingId   = (int)($input['booking_id'] ?? 0);
    $noteText    = trim($input['note_text'] ?? '');
    $actionItems = trim($input['action_items'] ?? '');
    $followUp    = $input['follow_up_status'] ?? 'pending';
    if (!in_array($followUp, ['none', 'pending', 'resolved'], true)) {
        $followUp = 'pending';
    }

    if ($bookingId <= 0 || $noteText === '') {
        json_response(['error' => 'booking_id and note_text are required'], 400);
    }

    // The booking must be on one of THIS faculty's slots
    $chk = $pdo->prepare(
        'SELECT b.status FROM bookings b
         JOIN slots s ON b.slot_id = s.id
         WHERE b.id = ? AND s.faculty_id = ?'
    );
    $chk->execute([$bookingId, $faculty['id']]);
    $booking = $chk->fetch();

    if (!$booking) {
        json_response(['error' => 'Booking not found or not yours'], 404);
    }
    if (!in_array($booking['status'], ['approved', 'rescheduled', 'completed'], true)) {
        json_response(['error' => 'Notes can only be written for approved consultations'], 409);
    }

    // One note per booking
    $dup = $pdo->prepare('SELECT id FROM consultation_notes WHERE booking_id = ?');
    $dup->execute([$bookingId]);
    if ($dup->fetch()) {
        json_response(['error' => 'A note already exists for this booking'], 409);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO consultation_notes (booking_id, faculty_id, note_text, action_items, follow_up_status)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$bookingId, $faculty['id'], $noteText, $actionItems ?: null, $followUp]);
    json_response(['success' => true, 'message' => 'Note saved', 'id' => (int)$pdo->lastInsertId()], 201);
}

json_response(['error' => 'Method not allowed'], 405);