<?php


// 1. LOAD SHARED HELPERS
require_once __DIR__ . '/helpers.php'; // json_response(), get_json_input(), apply_cors()
apply_cors();                          // sets CORS headers and answers preflight requests
require_once __DIR__ . '/db.php';      // gives us the $pdo database connection
require_once __DIR__ . '/auth.php';    // session + require_login() / require_role()


// 2. ONLY ALLOW POST OR PATCH
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'PATCH') {
    json_response(['error' => 'Method not allowed'], 405);
}


// 3. CHECK LOGIN AND READ THE REQUEST DATA
$user = require_login(); // stops with 401 if nobody is logged in

$input     = get_json_input();                         // decoded JSON body
$bookingId = (int)($input['booking_id'] ?? 0);         // which booking to change
$newStatus = $input['status'] ?? '';                   // the status to set
$remarks   = trim($input['faculty_remarks'] ?? '');    // optional note shown to the student

// 4. VALIDATE THE INPUT
// 'pending' is missing on purpose: it is only the starting status.
$allowedStatuses = ['approved', 'declined', 'rescheduled', 'completed', 'cancelled'];

if ($bookingId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
    json_response(['error' => 'Invalid booking_id or status'], 400);
}

// 5. LOAD THE BOOKING
// We join slots to learn which faculty member owns the slot.
$stmt = $pdo->prepare(
    'SELECT b.*, s.faculty_id
     FROM bookings b
     JOIN slots s ON b.slot_id = s.id
     WHERE b.id = ? LIMIT 1'
);
$stmt->execute([$bookingId]);
$booking = $stmt->fetch();

if (!$booking) {
    json_response(['error' => 'Booking not found'], 404);
}


// 6. PERMISSION CHECK (done on the server, so it can't be bypassed)
if ($user['role'] === 'student') {
    // A student may only cancel a booking that belongs to them
    if ((int)$booking['student_id'] !== (int)$user['id'] || $newStatus !== 'cancelled') {
        json_response(['error' => 'Students can only cancel their own bookings'], 403);
    }
} elseif ((int)$booking['faculty_id'] !== (int)$user['id']) {
    // A faculty member may only manage bookings on their own slots
    json_response(['error' => 'Unauthorized'], 403);
}


// 7. BLOCK CHANGES TO CLOSED BOOKINGS
// A declined or cancelled booking has already freed its slot, so another
// student may have booked it. Re-approving the old booking would break the
// 1 slot = 1 student rule.
if (in_array($booking['status'], ['declined', 'cancelled'], true)) {
    json_response(['error' => 'This booking is already closed'], 409);
}

// 8. UPDATE THE BOOKING (inside a transaction)
// The booking update and the slot update succeed or fail together.
try {
    $pdo->beginTransaction();

    // Save the new status. If no new remarks were sent, keep the old ones.
    $upd = $pdo->prepare('UPDATE bookings SET status = ?, faculty_remarks = ? WHERE id = ?');
    $upd->execute([$newStatus, $remarks ?: $booking['faculty_remarks'], $bookingId]);

    // If declined or cancelled, make the slot available again
    // so another student can book it.
    if (in_array($newStatus, ['declined', 'cancelled'], true)) {
        $freeSlot = $pdo->prepare('UPDATE slots SET status = "available" WHERE id = ?');
        $freeSlot->execute([$booking['slot_id']]);
    }

    $pdo->commit(); // make both changes permanent
} catch (Throwable $e) {
    // Something failed: undo any half-finished changes
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('booking_status failed: ' . $e->getMessage());
    json_response(['error' => 'Could not update the booking. Please try again.'], 500);
}


// 9. SEND THE RESULT BACK
json_response(['message' => "Booking marked as {$newStatus}"]);