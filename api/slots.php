<?php
/**
 * slots.php
 *   GET    -> list slots (students: all; faculty: only their own)
 *   POST   -> faculty creates a slot
 *   PUT    -> faculty edits / closes / reopens their own slot (?id=)
 *   DELETE -> faculty deletes their own available slot (?id=)
 */

require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

date_default_timezone_set('Asia/Manila');
$method = $_SERVER['REQUEST_METHOD'];

/** Validate and normalize slot input. Sends a 400 response if invalid. */
function validate_slot_input(array $input): array {
    $date     = $input['slot_date'] ?? '';
    $start    = $input['start_time'] ?? '';
    $end      = $input['end_time'] ?? '';
    $location = trim($input['location'] ?? 'Faculty Office');
    $mode     = $input['mode'] ?? 'face_to_face';

    if ($date === '' || $start === '' || $end === '') {
        json_response(['error' => 'Date, start time, and end time are required'], 400);
    }

    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        json_response(['error' => 'Invalid date format (use YYYY-MM-DD)'], 400);
    }
    if ($date < date('Y-m-d')) {
        json_response(['error' => 'The date cannot be in the past'], 400);
    }

    // accept HH:MM or HH:MM:SS, always store HH:MM:00
    $timePattern = '/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/';
    if (!preg_match($timePattern, $start) || !preg_match($timePattern, $end)) {
        json_response(['error' => 'Invalid time format'], 400);
    }
    $start = substr($start, 0, 5) . ':00';
    $end   = substr($end, 0, 5) . ':00';
    if ($end <= $start) {
        json_response(['error' => 'End time must be later than start time'], 400);
    }

    if (!in_array($mode, ['face_to_face', 'online'], true)) {
        $mode = 'face_to_face';
    }
    if ($location === '') $location = 'Faculty Office';
    if (mb_strlen($location) > 150) {
        json_response(['error' => 'Location is too long (max 150 characters)'], 400);
    }

    return [$date, $start, $end, $location, $mode];
}

/** True if the faculty already has another slot overlapping this time. */
function slot_overlaps(PDO $pdo, int $facultyId, string $date, string $start, string $end, int $ignoreId = 0): bool {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM slots
         WHERE faculty_id = ? AND slot_date = ? AND id <> ?
           AND start_time < ? AND end_time > ?'
    );
    $stmt->execute([$facultyId, $date, $ignoreId, $end, $start]);
    return (int)$stmt->fetchColumn() > 0;
}

// ---------------------------------------------------------------
// GET
// ---------------------------------------------------------------
if ($method === 'GET') {
    $user = require_login();
    $onlyAvailable = isset($_GET['available']) && $_GET['available'] === '1';

    // Only faculty see which student booked a slot. Students never see other students' names.
    $studentCol = $user['role'] === 'faculty' ? 'st.full_name' : 'NULL';

    $sql = "SELECT s.*,
                   TIME_FORMAT(s.start_time, '%l:%i %p') AS start_time_label,
                   TIME_FORMAT(s.end_time, '%l:%i %p') AS end_time_label,
                   u.full_name AS faculty_name, u.department AS faculty_department,
                   b.id AS booking_id, $studentCol AS student_name
            FROM slots s
            JOIN users u ON s.faculty_id = u.id
            LEFT JOIN bookings b ON b.slot_id = s.id AND b.status NOT IN ('declined', 'cancelled')
            LEFT JOIN users st ON b.student_id = st.id";

    $where  = [];
    $params = [];
    if ($user['role'] === 'faculty') {
        $where[]  = 's.faculty_id = ?';
        $params[] = $user['id'];
    }
    if ($onlyAvailable) {
        $where[] = "s.status = 'available' AND b.id IS NULL AND s.slot_date >= CURDATE()";
    }
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY s.slot_date ASC, s.start_time ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_response(['success' => true, 'slots' => $stmt->fetchAll()]);
}

// ---------------------------------------------------------------
// POST: create slot
// ---------------------------------------------------------------
if ($method === 'POST') {
    $faculty = require_role('faculty');
    [$date, $start, $end, $location, $mode] = validate_slot_input(get_json_input());

    if (slot_overlaps($pdo, (int)$faculty['id'], $date, $start, $end)) {
        json_response(['error' => 'That time overlaps with another one of your slots'], 409);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO slots (faculty_id, slot_date, start_time, end_time, mode, location)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$faculty['id'], $date, $start, $end, $mode, $location]);
    json_response(['success' => true, 'message' => 'Slot created', 'id' => (int)$pdo->lastInsertId()], 201);
}

// ---------------------------------------------------------------
// PUT: edit / close / reopen own slot
// ---------------------------------------------------------------
if ($method === 'PUT') {
    $faculty = require_role('faculty');
    $id = (int)($_GET['id'] ?? 0);
    $input = get_json_input();
    [$date, $start, $end, $location, $mode] = validate_slot_input($input);

    $newStatus = $input['status'] ?? 'available';
    if (!in_array($newStatus, ['available', 'closed'], true)) {
        json_response(['error' => 'Status can only be available or closed'], 400);
    }

    try {
        $pdo->beginTransaction();

        $chk = $pdo->prepare('SELECT status FROM slots WHERE id = ? AND faculty_id = ? FOR UPDATE');
        $chk->execute([$id, $faculty['id']]);
        $slot = $chk->fetch();

        if (!$slot) {
            $pdo->rollBack();
            json_response(['error' => 'Slot not found or not yours'], 404);
        }
        if ($slot['status'] === 'booked') {
            $pdo->rollBack();
            json_response(['error' => 'A booked slot cannot be edited. Use Reschedule on the booking instead.'], 409);
        }
        if (slot_overlaps($pdo, (int)$faculty['id'], $date, $start, $end, $id)) {
            $pdo->rollBack();
            json_response(['error' => 'That time overlaps with another one of your slots'], 409);
        }

        $upd = $pdo->prepare(
            'UPDATE slots SET slot_date = ?, start_time = ?, end_time = ?, mode = ?, location = ?, status = ?
             WHERE id = ? AND faculty_id = ?'
        );
        $upd->execute([$date, $start, $end, $mode, $location, $newStatus, $id, $faculty['id']]);
        $pdo->commit();
        json_response(['success' => true, 'message' => 'Slot updated']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('slots.php PUT: ' . $e->getMessage());
        json_response(['error' => 'Something went wrong. Please try again.'], 500);
    }
}

// ---------------------------------------------------------------
// DELETE: remove own available slot
// ---------------------------------------------------------------
if ($method === 'DELETE') {
    $faculty = require_role('faculty');
    $id = (int)($_GET['id'] ?? 0);

    $stmt = $pdo->prepare("DELETE FROM slots WHERE id = ? AND faculty_id = ? AND status = 'available'");
    $stmt->execute([$id, $faculty['id']]);

    if ($stmt->rowCount() === 0) {
        json_response(['error' => 'Slot not found, not yours, or already booked'], 404);
    }
    json_response(['success' => true, 'message' => 'Slot removed']);
}

json_response(['error' => 'Method not allowed'], 405);