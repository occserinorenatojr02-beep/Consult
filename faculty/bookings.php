<?php
/*
 * ====================================================================
 * bookings.php  (Faculty Portal)
 * --------------------------------------------------------------------
 * PURPOSE:
 *   Shows all student bookings on the logged-in faculty's slots, and lets
 *   the faculty Approve, Reschedule or Decline each booking.
 *
 * HOW THE FILE IS ORGANIZED:
 *   1. Setup            (guard, timezone, session, CSRF token)
 *   2. Rules            (which status can change to which)
 *   3. Helper functions
 *   4. POST handler     (runs when the faculty clicks an action)
 *   5. Load data        (messages + the bookings list)
 *   6. HTML page        (table, three-dot menu, reschedule modal)
 *   7. JavaScript       (menu + modal behavior)
 * ====================================================================
 */

/* ====================================================================
 * 1. SETUP
 * ==================================================================== */

// guard.php makes sure the user is a logged-in FACULTY.
// It also gives us $pdo (database connection) and $facultyUser.
require_once __DIR__ . '/includes/guard.php';

// Use the Philippine timezone so "today" and "now" are correct
// when we check for past dates and times.
date_default_timezone_set('Asia/Manila');

// Make sure the session is started (needed for CSRF token and flash messages).
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$pageTitle = 'Student Bookings';

// The ID of the faculty who is logged in.
// We ALWAYS use this from the session, never from the form,
// so a faculty can only touch their own data.
$fid = (int)$facultyUser['id'];

/* ---------- CSRF token (Cross-Site Request Forgery protection) ----------
 * We create one random token per session and put it in every form.
 * When a form is submitted, we compare the two. If they don't match,
 * the request did not come from our own page, so we reject it.
 */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

/* ====================================================================
 * 2. RULES: ALLOWED STATUS CHANGES
 * --------------------------------------------------------------------
 * Format:  'current status' => [statuses it is allowed to change to]
 * An empty list [] means the booking is final (no more actions).
 * ==================================================================== */
const STATUS_TRANSITIONS = [
    'pending'     => ['approved', 'rescheduled', 'declined'],
    // An approved booking keeps the action menu, so an accidental Approve can be fixed
    // (reschedule or decline). Approve itself is not offered again.
    'approved'    => ['rescheduled', 'declined'],
    // A rescheduled booking can be approved, rescheduled again, or declined.
    'rescheduled' => ['approved', 'rescheduled', 'declined'],
    // A finished consultation should not be changed.
    'completed'   => [],
    'declined'    => [],
    'cancelled'   => [],
];

/* ====================================================================
 * 3. HELPER FUNCTIONS
 * ==================================================================== */

/**
 * Safely read a text value from $_POST.
 * If someone sends an array (example: status[]=x), trim() would crash.
 * This returns an empty string instead of crashing.
 */
function postStr(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

/**
 * Check a time and return it as "HH:MM", or null if it is not valid.
 * Some browsers send "HH:MM:SS" (with seconds). We accept both formats.
 */
function normalizeTime(string $t): ?string
{
    foreach (['H:i', 'H:i:s'] as $fmt) {
        $dt = DateTime::createFromFormat($fmt, $t);
        // The second check makes sure the time is real (example: rejects "25:99").
        if ($dt && $dt->format($fmt) === $t) {
            return $dt->format('H:i');
        }
    }
    return null;
}

/* ====================================================================
 * 4. POST HANDLER
 * --------------------------------------------------------------------
 * Runs when the faculty clicks Approve / Reschedule / Decline.
 * Flow: validate -> lock rows -> check rules -> update -> redirect.
 * ==================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Read the form values.
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $status    = postStr('status');           // the NEW status the faculty wants
    $remarks   = postStr('faculty_remarks');  // optional note (used by Reschedule only)
    $msgKey    = $status;                     // which success message to show after the redirect (may change below)

    try {
        // ---- Step 1: CSRF check ----
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            throw new RuntimeException('Invalid or expired form. Please refresh the page and try again.');
        }

        // ---- Step 2: Start a transaction ----
        // Everything below is "all or nothing": if one query fails,
        // we rollBack() and nothing is saved.
        $pdo->beginTransaction();

        // ---- Step 3: Ownership check + row lock ----
        // We find the booking AND make sure its slot belongs to THIS faculty.
        // The slot_id comes from the database, not from the form, so it cannot be faked.
        // FOR UPDATE locks these rows, so if the faculty clicks twice (or uses two tabs),
        // the second request waits for the first one to finish.
        $chk = $pdo->prepare(
            'SELECT b.id, b.slot_id, b.status,
                    s.slot_date, s.start_time, s.end_time
             FROM bookings b
             JOIN slots s ON b.slot_id = s.id
             WHERE b.id = ? AND s.faculty_id = ?
             FOR UPDATE'
        );
        $chk->execute([$bookingId, $fid]);
        $booking = $chk->fetch();

        // No result = the booking does not exist OR it belongs to another faculty.
        if (!$booking) {
            throw new RuntimeException('Booking not found or not yours.');
        }

        $slotId        = (int)$booking['slot_id'];
        $currentStatus = $booking['status'];

        // ---- Step 4: Is the requested status a known one? ----
        if (array_key_exists($status, STATUS_TRANSITIONS)) {

            // ---- Step 5: Is this status change allowed? ----
            // Example: a declined or approved booking cannot be changed again.
            $allowed = STATUS_TRANSITIONS[$currentStatus] ?? [];
            if (!in_array($status, $allowed, true)) {
                throw new RuntimeException("Cannot change a {$currentStatus} booking to {$status}.");
            }

            /* ------------------------------------------------------------
             * CASE A: RESCHEDULE
             * Moves the slot to a new date/time and marks the booking
             * as "rescheduled". This is the ONLY place remarks are saved.
             * ------------------------------------------------------------ */
            if ($status === 'rescheduled') {

                // Read the new schedule from the modal form.
                $newDate  = postStr('new_date');                       // example: 2026-12-25
                $newStart = normalizeTime(postStr('new_start_time'));  // example: 09:00
                $newEnd   = normalizeTime(postStr('new_end_time'));    // example: 10:00

                // (1) The date must be a real date in Y-m-d format.
                $d = DateTime::createFromFormat('Y-m-d', $newDate);
                if (!$d || $d->format('Y-m-d') !== $newDate) {
                    throw new RuntimeException('Please enter a valid date.');
                }

                // (2) The times must be real times.
                if ($newStart === null || $newEnd === null) {
                    throw new RuntimeException('Please enter valid start and end times.');
                }

                // (3) End time must be later than start time.
                if ($newEnd <= $newStart) {
                    throw new RuntimeException('End time must be later than start time.');
                }

                // (4) The new schedule must be in the future (date AND time).
                $newStartDt = new DateTime($newDate . ' ' . $newStart);
                if ($newStartDt <= new DateTime('now')) {
                    throw new RuntimeException('The new schedule must be in the future.');
                }

                // (5) The new schedule must be different from the current one.
                if (
                    $newDate === $booking['slot_date'] &&
                    $newStart === substr($booking['start_time'], 0, 5) &&
                    $newEnd === substr($booking['end_time'], 0, 5)
                ) {
                    throw new RuntimeException('That is the same as the current schedule. Pick a different date or time.');
                }

                // (6) No overlap with the faculty's OTHER slots on that date.
                // Two time ranges overlap when: existing start < new end AND existing end > new start.
                // "id <> ?" skips the slot we are moving, so it does not clash with itself.
                // FOR UPDATE locks the range so two reschedules cannot take the same time.
                $ov = $pdo->prepare(
                    'SELECT id FROM slots
                     WHERE faculty_id = ? AND slot_date = ? AND id <> ?
                       AND start_time < ? AND end_time > ?
                     LIMIT 1
                     FOR UPDATE'
                );
                $ov->execute([$fid, $newDate, $slotId, $newEnd . ':00', $newStart . ':00']);
                if ($ov->fetchColumn() !== false) {
                    throw new RuntimeException('That time overlaps with another one of your slots.');
                }

                // (7) Save the new date/time on the slot.
                // The slot stays 'booked' because the student still holds it.
                $updSlot = $pdo->prepare(
                    "UPDATE slots SET slot_date = ?, start_time = ?, end_time = ?, status = 'booked'
                     WHERE id = ? AND faculty_id = ?"
                );
                $updSlot->execute([$newDate, $newStart . ':00', $newEnd . ':00', $slotId, $fid]);

                // (8) Build the remarks the student will read.
                // The new schedule is ALWAYS included, even when the faculty
                // also types a reason. The note is cut at 150 characters so the
                // whole text fits in the faculty_remarks column.
                $autoRemark = "Rescheduled to {$newDate} ({$newStart} - {$newEnd})";
                if ($remarks !== '') {
                    $autoRemark .= ' | Note: ' . mb_substr($remarks, 0, 150);
                }

                // (9) Update the booking status and save the remarks.
                $updBook = $pdo->prepare("UPDATE bookings SET status = 'rescheduled', faculty_remarks = ? WHERE id = ?");
                $updBook->execute([$autoRemark, $bookingId]);

            /* ------------------------------------------------------------
             * CASE B: APPROVE or DECLINE
             * Only the booking status changes (plus the slot if declined).
             * FIX: the old reschedule remarks are ERASED here, so remarks
             * only exist while the booking is in the "rescheduled" status.
             * ------------------------------------------------------------ */
            } else {
                // A booking that already has a consultation note cannot be declined.
                // Why: declining reopens the slot, and the booking row is reused for the next
                // student. The new student would then be attached to the old student's note.
                if ($status === 'declined') {
                    $noteChk = $pdo->prepare('SELECT 1 FROM consultation_notes WHERE booking_id = ? LIMIT 1');
                    $noteChk->execute([$bookingId]);
                    if ($noteChk->fetchColumn() !== false) {
                        throw new RuntimeException('This booking already has a consultation note, so it cannot be declined.');
                    }
                }

                // FIX: clear faculty_remarks together with the status change.
                // '' (empty string) is used instead of NULL in case the column is NOT NULL.
                $upd = $pdo->prepare("UPDATE bookings SET status = ?, faculty_remarks = '' WHERE id = ?");
                $upd->execute([$status, $bookingId]);

                if ($status === 'declined') {
                    // Only reopen the slot if its start time is still in the future.
                    // Otherwise students could book a slot that already passed, so close it instead.
                    $slotStart = new DateTime($booking['slot_date'] . ' ' . substr($booking['start_time'], 0, 5));
                    $newSlotStatus = ($slotStart > new DateTime('now')) ? 'available' : 'closed';
                    if ($newSlotStatus === 'closed') {
                        $msgKey = 'declined_past';   // use the "slot closed" message instead
                    }
                    $pdo->prepare("UPDATE slots SET status = ? WHERE id = ? AND faculty_id = ?")
                        ->execute([$newSlotStatus, $slotId, $fid]);
                }
            }

        } else {
            // The status value is not one we know (possible tampering).
            throw new RuntimeException('Unknown action.');
        }

        // ---- Step 6: Everything worked, save all changes ----
        $pdo->commit();

        // Redirect so a page refresh does not re-submit the form.
        // "msg" tells the page which success message to show.
        header('Location: bookings.php?msg=' . urlencode($msgKey));
        exit;

    // Expected errors (our own messages): show them to the faculty.
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();   // undo everything
        $_SESSION['flash_error'] = $e->getMessage();   // shown once after redirect
        header('Location: bookings.php');
        exit;

    // Unexpected errors (database problems, bugs): log them, show a generic message.
    // We do not show the real error so we never leak database details.
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('bookings.php error: ' . $e->getMessage());
        $_SESSION['flash_error'] = 'Something went wrong. Please try again.';
        header('Location: bookings.php');
        exit;
    }
}

/* ====================================================================
 * 5. LOAD DATA FOR THE PAGE
 * ==================================================================== */

/* ---------- Success messages ---------- */
$msgMap = [
    'approved'      => 'Booking marked as Approved.',
    'rescheduled'   => 'Consultation rescheduled.',
    'declined'      => 'Booking declined and slot reopened.',
    'declined_past' => 'Booking declined. The slot time has already passed, so it was closed instead of reopened.',
];
// Pick the message that matches ?msg=... in the URL (or empty if none).
$msg = $msgMap[$_GET['msg'] ?? ''] ?? '';

/* ---------- Error message (flash) ----------
 * Read it once, then delete it so it does not show again on refresh. */
$errorMsg = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);

/* ---------- Get all bookings on THIS faculty's slots ----------
 * JOIN slots    -> to get the date, time and location
 * JOIN users    -> to get the student's name and student number
 * WHERE faculty_id = ? -> faculty only sees their own bookings
 */
$stmt = $pdo->prepare(
    'SELECT b.*, s.slot_date, s.start_time, s.end_time, s.location,
            u.full_name AS student_name, u.student_id, u.email
     FROM bookings b
     JOIN slots s ON b.slot_id = s.id
     JOIN users u ON b.student_id = u.id
     WHERE s.faculty_id = ?
     ORDER BY s.slot_date DESC, s.start_time ASC'
);
$stmt->execute([$fid]);
$bookings = $stmt->fetchAll();

/* ---------- Items shown in the three-dot menu ----------
 * Each item has a label, a CSS class (color) and an icon. */
$menuItems = [
    'approved' => [
        'label' => 'Approve', 'class' => 'dots-approve',
        'icon'  => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
    ],
    'rescheduled' => [
        'label' => 'Reschedule', 'class' => 'dots-resched',
        'icon'  => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
    ],
    'declined' => [
        'label' => 'Decline', 'class' => 'dots-decline',
        'icon'  => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
    ],
];

// Loads the page header (navbar, CSS, etc.).
require_once __DIR__ . '/includes/header.php';
?>

<!-- ====================================================================
     6. HTML PAGE
     ==================================================================== -->

<style>
  /* ----- Three-dot action menu ----- */
  .action-dropdown { position: relative; display: inline-block; }
  .dots-btn {
    width: 34px; height: 34px; border-radius: 8px;
    border: 1px solid var(--border); background: #ffffff; color: var(--text);
    display: inline-flex; align-items: center; justify-content: center;
    cursor: pointer; transition: background 0.15s, border-color 0.15s;
  }
  .dots-btn:hover { background: #f1f5f9; border-color: #cbd5e1; }
  /* The menu is hidden by default and shown when it has the "open" class. */
  .dots-menu {
    display: none; position: absolute; right: 0; top: calc(100% + 6px);
    min-width: 165px; background: #ffffff; border: 1px solid var(--border);
    border-radius: 10px; box-shadow: 0 10px 25px rgba(15, 23, 42, 0.14);
    padding: 0.35rem; z-index: 500;
  }
  .dots-menu.open { display: block; }
  .dots-item {
    width: 100%; display: flex; align-items: center; gap: 0.55rem;
    padding: 0.52rem 0.7rem; border: none; background: transparent;
    border-radius: 7px; font-size: 0.84rem; font-weight: 600;
    text-align: left; cursor: pointer; transition: background 0.12s;
  }
  .dots-item:hover { background: #f8fafc; }
  .dots-approve  { color: #059669; }   /* green */
  .dots-resched  { color: #d97706; }   /* orange */
  .dots-decline  { color: #dc2626; }   /* red */
  .dots-divider  { height: 1px; background: var(--border); margin: 0.25rem 0; }

  /* ----- Red error box ----- */
  .alert-error {
    background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;
    padding: 0.8rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-size: 0.9rem;
  }

  /* ----- Mobile: turn each table row into a stacked card ----- */
  @media (max-width: 768px) {
    .card { max-width: 100%; }

    /* Make table parts behave like normal blocks. */
    .table-responsive table,
    .table-responsive tbody,
    .table-responsive tr,
    .table-responsive td {
      display: block;
      width: 100% !important;
      min-width: 0 !important;
    }
    .table-responsive thead { display: none; }  /* labels are added below instead */

    .table-responsive tr {
      padding: 0.9rem 1rem;
      border-bottom: 1px solid var(--border);
    }
    .table-responsive td {
      padding: 0.4rem 0 !important;
      border: 0 !important;
      text-align: left !important;
    }

    /* Small label above each part of the card. */
    .table-responsive td::before {
      display: block;
      font-size: 0.7rem;
      font-weight: 700;
      letter-spacing: 0.04em;
      text-transform: uppercase;
      color: var(--muted);
      margin-bottom: 3px;
    }
    .table-responsive td:nth-child(1)::before { content: 'Schedule & Venue'; }
    .table-responsive td:nth-child(2)::before { content: 'Student'; }
    .table-responsive td:nth-child(3)::before { content: 'Consultation Purpose'; }
    .table-responsive td:nth-child(4)::before { content: 'Status'; }
    .table-responsive td:nth-child(5)::before { content: 'Action'; }
    .table-responsive td[colspan]::before { display: none; }  /* no label on the "empty" row */

    /* Open the menu to the right so it does not go off the screen. */
    .dots-menu { left: 0; right: auto; }
  }
</style>

<div class="page-header">
  <h1>Student Consultation Requests</h1>
  <p>Review student topics and manage booking status via the action menu.</p>
</div>

<!-- Green box after a successful action -->
<?php if ($msg): ?>
  <div class="alert-success"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<!-- Red box when something was rejected -->
<?php if ($errorMsg): ?>
  <div class="alert-error"><?= htmlspecialchars($errorMsg) ?></div>
<?php endif; ?>

<div class="card" style="overflow: visible;">
  <div class="table-responsive" style="overflow: visible;">
    <table>
      <thead>
        <tr>
          <th style="width:21%;">Schedule &amp; Venue</th>
          <th style="width:21%;">Student</th>
          <th style="width:34%;">Consultation Purpose</th>
          <th style="width:13%;">Status</th>
          <th style="width:11%; text-align:center;">Action</th>
        </tr>
      </thead>
      <tbody>
        <!-- Show this row when there are no bookings yet -->
        <?php if (!$bookings): ?>
          <tr><td colspan="5" style="text-align:center;color:var(--muted);padding:1.5rem;">No student bookings found.</td></tr>
        <?php endif; ?>

        <!-- One table row per booking -->
        <?php foreach ($bookings as $b):
          // The actions allowed for this booking's CURRENT status.
          $actions = STATUS_TRANSITIONS[$b['status']] ?? [];
        ?>
          <tr>
            <!-- Column 1: date, time, location (+ reschedule note ONLY when status is rescheduled) -->
            <td>
              <div style="font-weight:700; color:var(--text);"><?= htmlspecialchars($b['slot_date']) ?></div>
              <div style="font-size:0.82rem; color:var(--muted); margin:2px 0;">
                <?= substr($b['start_time'], 0, 5) ?> – <?= substr($b['end_time'], 0, 5) ?>
              </div>
              <span style="display:inline-block; font-size:0.74rem; background:#eff6ff; color:#1e40af; padding:2px 7px; border-radius:5px; font-weight:600;">
                <?= htmlspecialchars($b['location']) ?>
              </span>
              <?php if (!empty($b['faculty_remarks']) && $b['status'] === 'rescheduled'): ?>
                <div style="font-size:0.76rem; color:#b45309; margin-top:4px;"><?= htmlspecialchars($b['faculty_remarks']) ?></div>
              <?php endif; ?>
            </td>

            <!-- Column 2: student name and student number -->
            <td>
              <div style="font-weight:700; color:var(--text);"><?= htmlspecialchars($b['student_name']) ?></div>
              <div style="font-size:0.8rem; color:var(--muted);"><?= htmlspecialchars($b['student_id'] ?? '') ?></div>
            </td>

            <!-- Column 3: the student's consultation purpose
                 htmlspecialchars stops XSS (students cannot inject HTML/JS here) -->
            <td>
              <div style="background:#f8fafc; border:1px solid var(--border); border-radius:8px; padding:0.55rem 0.7rem; font-size:0.85rem; word-break:break-word;">
                <?= nl2br(htmlspecialchars($b['purpose'])) ?>
              </div>
            </td>

            <!-- Column 4: status badge -->
            <td>
              <span class="badge badge-<?= htmlspecialchars($b['status']) ?>"><?= htmlspecialchars($b['status']) ?></span>
            </td>

            <!-- Column 5: action menu -->
            <td style="text-align:center;">
              <?php if (!$actions): ?>
                <!-- Final status (declined/completed/cancelled): no actions -->
                <span style="color:var(--muted);" title="No further actions">—</span>
              <?php else: ?>
                <div class="action-dropdown">
                  <!-- The three-dot button -->
                  <button type="button" class="dots-btn" data-menu="<?= (int)$b['id'] ?>" aria-label="Booking Actions">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                      <circle cx="12" cy="5" r="2"/>
                      <circle cx="12" cy="12" r="2"/>
                      <circle cx="12" cy="19" r="2"/>
                    </svg>
                  </button>

                  <!-- The menu (hidden until the button is clicked) -->
                  <div id="dotsMenu-<?= (int)$b['id'] ?>" class="dots-menu">
                    <form method="POST" style="margin:0;">
                      <!-- Hidden fields sent with every action -->
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                      <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">

                      <?php foreach ($menuItems as $key => $item):
                        // Only show the actions allowed for the current status.
                        if (!in_array($key, $actions, true)) continue;
                        // Thin line above Decline to separate it from the other actions.
                        if ($key === 'declined'): ?>
                          <div class="dots-divider"></div>
                        <?php endif; ?>

                        <?php if ($key === 'rescheduled'): ?>
                          <!-- Reschedule does NOT submit directly.
                               It opens the modal and passes the booking info through data-* attributes. -->
                          <button
                            type="button"
                            class="dots-item <?= $item['class'] ?> js-resched"
                            data-booking="<?= (int)$b['id'] ?>"
                            data-student="<?= htmlspecialchars($b['student_name'], ENT_QUOTES) ?>"
                            data-date="<?= htmlspecialchars($b['slot_date'], ENT_QUOTES) ?>"
                            data-start="<?= substr($b['start_time'], 0, 5) ?>"
                            data-end="<?= substr($b['end_time'], 0, 5) ?>"
                          >
                            <?= $item['icon'] ?> <?= $item['label'] ?>
                          </button>
                        <?php elseif ($key === 'declined'): ?>
                          <!-- Decline asks "Are you sure?" first because it reopens the slot. -->
                          <button type="submit" name="status" value="declined" class="dots-item <?= $item['class'] ?>"
                                  onclick="return confirm('Decline this booking and reopen the slot?');">
                            <?= $item['icon'] ?> <?= $item['label'] ?>
                          </button>
                        <?php else: ?>
                          <!-- Approve submits right away -->
                          <button type="submit" name="status" value="<?= $key ?>" class="dots-item <?= $item['class'] ?>">
                            <?= $item['icon'] ?> <?= $item['label'] ?>
                          </button>
                        <?php endif; ?>
                      <?php endforeach; ?>
                    </form>
                  </div>
                </div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ---------- Reschedule modal (popup) ----------
     Hidden by default. The JavaScript below fills it and shows it. -->
<div id="rescheduleModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:2000; align-items:center; justify-content:center; padding:1rem;">
  <div class="card" style="width:100%; max-width:420px; margin:0; padding:1.5rem;">
    <h2 style="margin-bottom:0.25rem;">Reschedule Consultation</h2>
    <p id="reschedStudentLabel" style="font-size:0.85rem; color:var(--muted); margin-bottom:1rem;"></p>

    <form method="POST" id="reschedForm">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
      <!-- Tells the server this is a reschedule action -->
      <input type="hidden" name="status" value="rescheduled">
      <!-- Filled by JavaScript when the modal opens -->
      <input type="hidden" name="booking_id" id="reschedBookingId">

      <div class="form-group" style="margin-bottom:0.85rem;">
        <label>Select New Date (Calendar)</label>
        <!-- min = today, so past dates are blocked in the browser too -->
        <input type="date" name="new_date" id="reschedDate" min="<?= date('Y-m-d') ?>" required>
      </div>

      <div class="form-row" style="margin-bottom:0.85rem;">
        <div class="form-group">
          <label>New Start Time</label>
          <input type="time" name="new_start_time" id="reschedStart" required>
        </div>
        <div class="form-group">
          <label>New End Time</label>
          <input type="time" name="new_end_time" id="reschedEnd" required>
        </div>
      </div>

      <div class="form-group" style="margin-bottom:1.1rem;">
        <label>Reschedule Note (optional)</label>
        <!-- maxlength 150 matches the limit in the PHP code -->
        <input type="text" name="faculty_remarks" id="reschedRemarks" maxlength="150" placeholder="Reason for rescheduling...">
      </div>

      <div style="display:flex; gap:0.5rem; justify-content:flex-end;">
        <button type="button" class="btn" style="background:#e2e8f0; color:#0f172a;" id="reschedCancel">Cancel</button>
        <button type="submit" class="btn btn-warning">Confirm Reschedule</button>
      </div>
    </form>
  </div>
</div>

<!-- ====================================================================
     7. JAVASCRIPT
     ==================================================================== -->
<script>
// Close every open three-dot menu.
function closeAllMenus() {
  document.querySelectorAll('.dots-menu').forEach(m => m.classList.remove('open'));
}

// Three-dot button: open its own menu, close all the others.
// Clicking the same button again closes it.
document.querySelectorAll('.dots-btn').forEach(btn => {
  btn.addEventListener('click', e => {
    e.stopPropagation(); // do not let the click reach the "close all" listener below
    const target = document.getElementById('dotsMenu-' + btn.dataset.menu);
    const wasOpen = target.classList.contains('open');
    closeAllMenus();
    if (!wasOpen) target.classList.add('open');
  });
});

// Clicking anywhere else on the page closes the menus.
document.addEventListener('click', closeAllMenus);

// ---------- Reschedule modal ----------
const modal = document.getElementById('rescheduleModal');

// When "Reschedule" is clicked: fill the modal with that booking's data and show it.
document.querySelectorAll('.js-resched').forEach(btn => {
  btn.addEventListener('click', e => {
    e.stopPropagation();
    closeAllMenus();
    const d = btn.dataset; // values from the data-* attributes in the HTML above
    document.getElementById('reschedBookingId').value = d.booking;
    document.getElementById('reschedStudentLabel').textContent = 'Student: ' + d.student;
    // Pre-fill with the current schedule so the faculty only changes what is needed.
    document.getElementById('reschedDate').value = d.date;
    document.getElementById('reschedStart').value = d.start;
    document.getElementById('reschedEnd').value = d.end;
    document.getElementById('reschedRemarks').value = '';
    modal.style.display = 'flex'; // show the modal
  });
});

// Quick check in the browser so the faculty sees the error right away.
// (The server checks again anyway, this is only for convenience.)
document.getElementById('reschedForm').addEventListener('submit', e => {
  const s  = document.getElementById('reschedStart').value;
  const en = document.getElementById('reschedEnd').value;
  if (en <= s) {
    e.preventDefault(); // stop the form from being sent
    alert('End time must be later than start time.');
  }
});

// Ways to close the modal: Cancel button, clicking the dark background, or the Escape key.
function closeRescheduleModal() { modal.style.display = 'none'; }
document.getElementById('reschedCancel').addEventListener('click', closeRescheduleModal);
modal.addEventListener('click', e => { if (e.target === modal) closeRescheduleModal(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeRescheduleModal(); });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>