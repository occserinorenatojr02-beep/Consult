<?php
/**
 * bookings.php
 * Lists bookings (GET) and creates a new booking (POST).
 * KEY FEATURE: one slot = one student, enforced on the SERVER by 3 layers:
 *   1. Transaction + row lock (FOR UPDATE)
 *   2. Status checks (slot must be available, no active booking)
 *   3. UNIQUE(slot_id) in the database
 */

require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

date_default_timezone_set('Asia/Manila');

$method = $_SERVER['REQUEST_METHOD'];

// ---------------------------------------------------------------
// GET: LIST BOOKINGS
// ---------------------------------------------------------------
if ($method === 'GET') {
    $user = require_login();

    if ($user['role'] === 'student') {
        // Student: only their own bookings, plus the advising note (if any)
        // FIX: s.mode removed because the column no longer exists.
        $stmt = $pdo->prepare(
            'SELECT b.*, s.slot_date, s.start_time, s.end_time, s.location,
                    TIME_FORMAT(s.start_time, "%l:%i %p") AS start_time_label,
                    TIME_FORMAT(s.end_time, "%l:%i %p") AS end_time_label,
                    u.full_name AS faculty_name, u.department AS faculty_department,
                    n.id AS note_id, n.note_text, n.action_items,
                    n.follow_up_status, n.comment AS note_comment
             FROM bookings b
             JOIN slots s ON b.slot_id = s.id
             JOIN users u ON s.faculty_id = u.id
             LEFT JOIN consultation_notes n ON n.booking_id = b.id
             WHERE b.student_id = ?
             ORDER BY s.slot_date DESC, s.start_time DESC'
        );
        $stmt->execute([$user['id']]);
    } else {
        // Faculty: bookings on their own slots only
        $stmt = $pdo->prepare(
            'SELECT b.*, s.slot_date, s.start_time, s.end_time, s.location,
                    TIME_FORMAT(s.start_time, "%l:%i %p") AS start_time_label,
                    TIME_FORMAT(s.end_time, "%l:%i %p") AS end_time_label,
                    st.full_name AS student_name, st.student_id AS student_number, st.email AS student_email
             FROM bookings b
             JOIN slots s ON b.slot_id = s.id
             JOIN users st ON b.student_id = st.id
             WHERE s.faculty_id = ?
             ORDER BY s.slot_date ASC, s.start_time ASC'
        );
        $stmt->execute([$user['id']]);
    }

    json_response(['success' => true, 'bookings' => $stmt->fetchAll()]);
}

// ---------------------------------------------------------------
// POST: BOOK A SLOT
// ---------------------------------------------------------------
if ($method === 'POST') {
    $student = require_role('student');

    $input   = get_json_input();
    $slotId  = (int)($input['slot_id'] ?? 0);
    $purpose = is_string($input['purpose'] ?? null) ? trim($input['purpose']) : '';
    $urgency = $input['urgency'] ?? 'normal';
    if (!is_string($urgency) || !in_array($urgency, ['normal', 'urgent'], true)) {
        $urgency = 'normal';
    }

    if ($slotId <= 0 || $purpose === '') {
        json_response(['error' => 'Valid slot_id and consultation purpose are required'], 400);
    }
    if (mb_strlen($purpose) > 1000) {
        json_response(['error' => 'Purpose is too long (max 1000 characters)'], 400);
    }

    try {
        $pdo->beginTransaction();

        // Step 1: lock the slot row
        $slotStmt = $pdo->prepare('SELECT id, status, slot_date, start_time FROM slots WHERE id = ? FOR UPDATE');
        $slotStmt->execute([$slotId]);
        $slot = $slotStmt->fetch();

        if (!$slot) {
            $pdo->rollBack();
            json_response(['error' => 'Consultation slot not found'], 404);
        }

        // Step 2: must be available and not in the past (date AND time)
        if ($slot['status'] !== 'available') {
            $pdo->rollBack();
            json_response(['error' => 'This slot is already taken by another student (1 slot = 1 student).'], 409);
        }
        $slotStart = new DateTime($slot['slot_date'] . ' ' . substr($slot['start_time'], 0, 5));
        if ($slotStart <= new DateTime('now')) {
            $pdo->rollBack();
            json_response(['error' => 'This slot is already in the past.'], 409);
        }

        // Step 3: look for an older booking row on this slot
        $existingStmt = $pdo->prepare('SELECT id, status FROM bookings WHERE slot_id = ? FOR UPDATE');
        $existingStmt->execute([$slotId]);
        $existing = $existingStmt->fetch();

        if ($existing && !in_array($existing['status'], ['declined', 'cancelled'], true)) {
            $pdo->rollBack();
            json_response(['error' => 'Slot already reserved by one student.'], 409);
        }

        // Step 4: save the booking
        if ($existing) {
            // Reuse the old declined/cancelled row (UNIQUE slot_id).
            // The old advising note (if any) is removed so it won't show for the new student.
            $pdo->prepare('DELETE FROM consultation_notes WHERE booking_id = ?')->execute([$existing['id']]);
            $updBook = $pdo->prepare(
                'UPDATE bookings
                 SET student_id = ?, purpose = ?, urgency = ?, status = "pending",
                     faculty_remarks = NULL
                 WHERE id = ?'
            );
            $updBook->execute([$student['id'], $purpose, $urgency, $existing['id']]);
            $bookingId = (int)$existing['id'];
        } else {
            $insBook = $pdo->prepare(
                'INSERT INTO bookings (slot_id, student_id, purpose, urgency, status)
                 VALUES (?, ?, ?, ?, "pending")'
            );
            $insBook->execute([$slotId, $student['id'], $purpose, $urgency]);
            $bookingId = (int)$pdo->lastInsertId();
        }

        // Step 5: mark the slot as booked
        $pdo->prepare('UPDATE slots SET status = "booked" WHERE id = ?')->execute([$slotId]);

        $pdo->commit();
        json_response([
            'success'    => true,
            'message'    => 'Slot booked exclusively for you!',
            'booking_id' => $bookingId,
        ], 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('bookings.php POST: ' . $e->getMessage());
        // 23000 = duplicate key (UNIQUE slot_id): someone else won the race
        if ($e->getCode() === '23000') {
            json_response(['error' => 'This slot was just booked by another student.'], 409);
        }
        json_response(['error' => 'Something went wrong. Please try again.'], 500);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('bookings.php POST: ' . $e->getMessage());
        json_response(['error' => 'Something went wrong. Please try again.'], 500);
    }
}

json_response(['error' => 'Method not allowed'], 405);