<?php
/**
 * bookings.php
 * Lists bookings (GET) and creates a new booking (POST).
 *
 *   GET  -> students see their own bookings, faculty see bookings on their slots
 *           ?view=active  (default) -> pending, approved, rescheduled, ...
 *           ?view=history           -> completed, declined, cancelled
 *   POST -> a student books an available slot
 * KEY FEATURE: one slot = one student. This is enforced on the SERVER by
 * three layers (see the POST section), so it can't be bypassed from the browser.
 */


// 1. LOAD SHARED HELPERS
require_once __DIR__ . '/helpers.php'; // json_response(), get_json_input(), apply_cors()
apply_cors();                          // sets CORS headers and answers preflight requests
require_once __DIR__ . '/db.php';      // gives us the $pdo database connection
require_once __DIR__ . '/auth.php';    // session + require_login() / require_role()

// Which HTTP method was used: GET, POST, ...
$method = $_SERVER['REQUEST_METHOD'];


// GET: LIST BOOKINGS
if ($method === 'GET') {
    // Any logged-in user may continue (401 if nobody is logged in)
    $user = require_login();

    // ---- Which list does the screen want? ----
    // 'active'  -> bookings still in progress
    // 'history' -> finished bookings (completed, declined, cancelled)
    // $statusCond only ever holds one of these two fixed strings, never user input.
    $view = $_GET['view'] ?? 'active';
    $statusCond = ($view === 'history')
        ? "AND b.status IN ('completed', 'declined', 'cancelled')"
        : "AND b.status NOT IN ('completed', 'declined', 'cancelled')";

    if ($user['role'] === 'student') {
        // ---- STUDENT VIEW: only the student's own bookings ----
        // We join slots (date, time, location) and users (faculty name).
        // TIME_FORMAT makes friendly labels like "8:00 AM" for the screen.
        $stmt = $pdo->prepare(
            "SELECT b.*, s.slot_date, s.start_time, s.end_time, s.location,
                    TIME_FORMAT(s.start_time, '%l:%i %p') AS start_time_label,
                    TIME_FORMAT(s.end_time, '%l:%i %p') AS end_time_label,
                    u.full_name AS faculty_name, u.department AS faculty_department
             FROM bookings b
             JOIN slots s ON b.slot_id = s.id
             JOIN users u ON s.faculty_id = u.id
             WHERE b.student_id = ? $statusCond
             ORDER BY s.slot_date DESC, s.start_time DESC"
        );
        $stmt->execute([$user['id']]); // only this student's rows, never anyone else's
    } else {
        // ---- FACULTY VIEW: bookings made on this faculty member's slots ----
        // Here we join the student's details (name, ID number, email).
        $stmt = $pdo->prepare(
            "SELECT b.*, s.slot_date, s.start_time, s.end_time, s.location,
                    TIME_FORMAT(s.start_time, '%l:%i %p') AS start_time_label,
                    TIME_FORMAT(s.end_time, '%l:%i %p') AS end_time_label,
                    st.full_name AS student_name, st.student_id AS student_number, st.email AS student_email
             FROM bookings b
             JOIN slots s ON b.slot_id = s.id
             JOIN users st ON b.student_id = st.id
             WHERE s.faculty_id = ? $statusCond
             ORDER BY s.slot_date ASC, s.start_time ASC"
        );
        $stmt->execute([$user['id']]); // only slots owned by this faculty member
    }

    // Send the rows back as JSON: { "bookings": [ ... ] }
    json_response(['bookings' => $stmt->fetchAll()]);
}

// ===============================================================
// POST: BOOK A SLOT
// ===============================================================
// KEY FEATURE: one slot = one student. Three layers protect it:
//   1. A transaction with a row lock (FOR UPDATE), so two students clicking at
//      the same moment are handled one after the other.
//   2. Status checks, so a slot that is already taken is rejected.
//   3. UNIQUE(slot_id) in the database, as a last safety net.
if ($method === 'POST') {
    // Only students may book (403 for anyone else, 401 if not logged in)
    $student = require_role('student');

    // Read and clean the request data
    $input   = get_json_input();
    $slotId  = (int)($input['slot_id'] ?? 0);      // which slot to book
    $purpose = trim($input['purpose'] ?? '');      // why the student wants a consultation

    // Both values are required
    if ($slotId <= 0 || $purpose === '') {
        json_response(['error' => 'Valid slot_id and consultation purpose are required'], 400);
    }

    try {
        // Start a transaction: every step below succeeds together or not at all
        $pdo->beginTransaction();

        // ---- Step 1: find the slot and LOCK its row ----
        // FOR UPDATE makes any other booking attempt for this slot wait until
        // we finish. This prevents two students from booking it at once.
        $slotStmt = $pdo->prepare('SELECT id, status FROM slots WHERE id = ? FOR UPDATE');
        $slotStmt->execute([$slotId]);
        $slot = $slotStmt->fetch();

        // The slot doesn't exist
        if (!$slot) {
            $pdo->rollBack();
            json_response(['error' => 'Consultation slot not found'], 404);
        }

        // ---- Step 2: the slot must still be available ----
        if ($slot['status'] !== 'available') {
            $pdo->rollBack();
            json_response(['error' => 'This slot is already taken by another student (1 slot = 1 student).'], 409);
        }

        // ---- Step 3: check for an older booking row on this slot ----
        // A slot can have at most one booking row (UNIQUE slot_id). If a past
        // booking was declined or cancelled, that row still exists.
        $existingStmt = $pdo->prepare('SELECT id, status FROM bookings WHERE slot_id = ? FOR UPDATE');
        $existingStmt->execute([$slotId]);
        $existing = $existingStmt->fetch();

        // An active booking (pending, approved, ...) already holds this slot
        if ($existing && !in_array($existing['status'], ['declined', 'cancelled'], true)) {
            $pdo->rollBack();
            json_response(['error' => 'Slot already reserved by one student.'], 409);
        }

        // ---- Step 4: save the booking ----
        if ($existing) {
            // An old declined/cancelled row exists. A second INSERT would break
            // UNIQUE(slot_id), so we reuse the row for the new student.
            $updBook = $pdo->prepare('UPDATE bookings SET student_id = ?, purpose = ?, status = "pending", faculty_remarks = NULL WHERE id = ?');
            $updBook->execute([$student['id'], $purpose, $existing['id']]);
            $bookingId = (int)$existing['id'];
        } else {
            // First booking for this slot: create a new row, waiting for faculty approval
            $insBook = $pdo->prepare('INSERT INTO bookings (slot_id, student_id, purpose, status) VALUES (?, ?, ?, "pending")');
            $insBook->execute([$slotId, $student['id'], $purpose]);
            $bookingId = (int)$pdo->lastInsertId();
        }

        // ---- Step 5: mark the slot as booked so nobody else can take it ----
        $updSlot = $pdo->prepare('UPDATE slots SET status = "booked" WHERE id = ?');
        $updSlot->execute([$slotId]);

        // Make everything permanent and release the row lock
        $pdo->commit();
        json_response([
            'message'    => 'Slot booked exclusively for you!',
            'booking_id' => $bookingId,
        ], 201); // 201 = created
    } catch (Throwable $e) {
        // Something went wrong: undo any half-finished changes
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Note: this reports EVERY failure as "just booked", even real database errors
        json_response(['error' => 'Unable to reserve slot. It may have just been booked.'], 409);
    }
}

// ---------------------------------------------------------------
// ANY OTHER HTTP METHOD (PUT, DELETE, ...) IS NOT ALLOWED
// ---------------------------------------------------------------
json_response(['error' => 'Method not allowed'], 405);