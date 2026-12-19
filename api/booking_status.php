<?php
/**
 * booking_status.php
 * Changes a booking's status (POST or PATCH).
 *   Student -> may only CANCEL their own PENDING booking
 *   Faculty -> may approve / decline / complete bookings on their OWN slots
 *              (rescheduling is done on the faculty web page, because it needs a new date/time)
 */

require_once __DIR__ . '/helpers.php';
apply_cors();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'PATCH') {
    json_response(['error' => 'Method not allowed'], 405);
}

$user = require_login();

$input     = get_json_input();
$bookingId = (int)($input['booking_id'] ?? 0);
$newStatus = $input['status'] ?? '';
$remarks   = trim($input['faculty_remarks'] ?? '');

// Allowed moves for faculty: current status => statuses they may set
const FACULTY_TRANSITIONS = [
    'pending'     => ['approved', 'declined'],
    'approved'    => ['completed', 'declined'],
    'rescheduled' => ['approved', 'completed', 'declined'],
    'completed'   => [],
    'declined'    => [],
    'cancelled'   => [],
];

if ($bookingId <= 0 || !in_array($newStatus, ['approved', 'declined', 'completed', 'cancelled'], true)) {
    json_response(['error' => 'Invalid booking_id or status'], 400);
}
if (mb_strlen($remarks) > 1000) {
    json_response(['error' => 'Remarks are too long (max 1000 characters)'], 400);
}

try {
    $pdo->beginTransaction();

    // Lock the booking row so two requests can't change it at the same time
    $stmt = $pdo->prepare(
        'SELECT b.id, b.slot_id, b.student_id, b.status, b.faculty_remarks, s.faculty_id
         FROM bookings b
         JOIN slots s ON b.slot_id = s.id
         WHERE b.id = ? FOR UPDATE'
    );
    $stmt->execute([$bookingId]);
    $booking = $stmt->fetch();

    if (!$booking) {
        $pdo->rollBack();
        json_response(['error' => 'Booking not found'], 404);
    }

    // ---- Permission + transition checks (server side) ----
    if ($user['role'] === 'student') {
        if ((int)$booking['student_id'] !== (int)$user['id'] || $newStatus !== 'cancelled') {
            $pdo->rollBack();
            json_response(['error' => 'Students can only cancel their own bookings'], 403);
        }
        if ($booking['status'] !== 'pending') {
            $pdo->rollBack();
            json_response(['error' => 'Only pending bookings can be cancelled'], 409);
        }
        $remarks = ''; // students must never write faculty remarks
    } else {
        if ((int)$booking['faculty_id'] !== (int)$user['id']) {
            $pdo->rollBack();
            json_response(['error' => 'Unauthorized'], 403);
        }
        $allowed = FACULTY_TRANSITIONS[$booking['status']] ?? [];
        if (!in_array($newStatus, $allowed, true)) {
            $pdo->rollBack();
            json_response(['error' => "Cannot change a {$booking['status']} booking to {$newStatus}"], 409);
        }
    }

    // ---- Update the booking (keep old remarks if no new ones were sent) ----
    $finalRemarks = $remarks !== '' ? $remarks : $booking['faculty_remarks'];
    $pdo->prepare('UPDATE bookings SET status = ?, faculty_remarks = ? WHERE id = ?')
        ->execute([$newStatus, $finalRemarks, $bookingId]);

    // ---- Declined / cancelled: reopen the slot for other students ----
    if (in_array($newStatus, ['declined', 'cancelled'], true)) {
        $pdo->prepare('UPDATE slots SET status = "available" WHERE id = ?')
            ->execute([$booking['slot_id']]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('booking_status failed: ' . $e->getMessage());
    json_response(['error' => 'Could not update the booking. Please try again.'], 500);
}

json_response(['success' => true, 'message' => "Booking marked as {$newStatus}"]);