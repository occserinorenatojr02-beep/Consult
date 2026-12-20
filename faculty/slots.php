<?php
require_once __DIR__ . '/includes/guard.php';

date_default_timezone_set('Asia/Manila'); // so "today" and "now" are correct for past checks

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$pageTitle = 'Manage Consultation Slots';
$fid = (int)$facultyUser['id'];

/* ---------- CSRF token ---------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

// Suggestions only. Faculty can type their own place.
$locationSuggestions = [
    'Faculty Room',
    'Dean\'s Office',
    'Department Office',
    'Library Consultation Room',
    'Computer Laboratory',
];

/* ---------- Location validation ---------- */
function validateLocation(string $loc): void
{
    if ($loc === '') {
        throw new RuntimeException('Please enter a location.');
    }
    if (mb_strlen($loc) > 150) {
        throw new RuntimeException('Location is too long (max 150 characters).');
    }
}

/* ---------- Validation helper ----------
 * Checks the date, the times, the future rule and overlap with the faculty's other slots.
 * $allowPast = true ONLY when date, start and end are all unchanged (location-only edit).
 * Call this inside a transaction: FOR UPDATE locks the overlap range so two
 * requests cannot take the same time.
 */
function validateSlotTimes(PDO $pdo, int $fid, string $date, string $start, string $end, int $excludeId, bool $allowPast): void
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        throw new RuntimeException('Please enter a valid date.');
    }

    $ts = DateTime::createFromFormat('H:i', $start);
    $te = DateTime::createFromFormat('H:i', $end);
    if (!$ts || !$te || $ts->format('H:i') !== $start || $te->format('H:i') !== $end) {
        throw new RuntimeException('Please enter valid start and end times.');
    }

    if ($end <= $start) {
        throw new RuntimeException('End time must be later than start time.');
    }

    // FIX: check date AND time, not only the date.
    if (!$allowPast && new DateTime($date . ' ' . $start) <= new DateTime('now')) {
        throw new RuntimeException('The slot must start in the future.');
    }

    $ov = $pdo->prepare(
        'SELECT id FROM slots
         WHERE faculty_id = ? AND slot_date = ? AND id <> ?
           AND start_time < ? AND end_time > ?
         LIMIT 1
         FOR UPDATE'
    );
    $ov->execute([$fid, $date, $excludeId, $end . ':00', $start . ':00']);
    if ($ov->fetchColumn() !== false) {
        throw new RuntimeException('That time overlaps with another one of your slots.');
    }
}

/* ---------- Handle POST ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $action = is_string($action) ? $action : '';

    try {
        // CSRF check
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            throw new RuntimeException('Invalid or expired form. Please refresh the page and try again.');
        }

        // Safe readers (arrays sent by a tamperer become '').
        $str = function (string $k): string {
            $v = $_POST[$k] ?? '';
            return is_string($v) ? trim($v) : '';
        };

        if ($action === 'add') {
            $date  = $str('slot_date');
            $start = $str('start_time');
            $end   = $str('end_time');
            $loc   = $str('location');

            validateLocation($loc);

            $pdo->beginTransaction();
            validateSlotTimes($pdo, $fid, $date, $start, $end, 0, false);

            $stmt = $pdo->prepare('INSERT INTO slots (faculty_id, slot_date, start_time, end_time, location) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$fid, $date, $start . ':00', $end . ':00', $loc]);
            $pdo->commit();

            header('Location: slots.php?msg=added');
            exit;

        } elseif ($action === 'edit') {
            $slotId = (int)($_POST['slot_id'] ?? 0);
            $date   = $str('slot_date');
            $start  = $str('start_time');
            $end    = $str('end_time');
            $loc    = $str('location');

            validateLocation($loc);

            $pdo->beginTransaction();

            // Get the slot from the database (ownership check) and lock the row.
            $cur = $pdo->prepare(
                'SELECT slot_date, start_time, end_time, status
                 FROM slots WHERE id = ? AND faculty_id = ? FOR UPDATE'
            );
            $cur->execute([$slotId, $fid]);
            $slot = $cur->fetch();

            if (!$slot) {
                throw new RuntimeException('Slot not found or not yours.');
            }
            // A booked slot is locked. Use Reschedule in Student Bookings.
            if ($slot['status'] !== 'available') {
                throw new RuntimeException('This slot is not open for editing. If it is booked, use Reschedule in Student Bookings.');
            }

            // FIX: past times are tolerated only when date AND times are unchanged.
            $unchanged = ($date === $slot['slot_date']
                && $start === substr($slot['start_time'], 0, 5)
                && $end === substr($slot['end_time'], 0, 5));
            validateSlotTimes($pdo, $fid, $date, $start, $end, $slotId, $unchanged);

            $stmt = $pdo->prepare(
                "UPDATE slots SET slot_date = ?, start_time = ?, end_time = ?, location = ?
                 WHERE id = ? AND faculty_id = ? AND status = 'available'"
            );
            $stmt->execute([$date, $start . ':00', $end . ':00', $loc, $slotId, $fid]);
            $pdo->commit();

            header('Location: slots.php?msg=updated');
            exit;

        } elseif ($action === 'delete') {
            $slotId = (int)($_POST['slot_id'] ?? 0);

            $pdo->beginTransaction();

            // Lock the slot row so a student cannot book it while we delete.
            $lock = $pdo->prepare('SELECT status FROM slots WHERE id = ? AND faculty_id = ? FOR UPDATE');
            $lock->execute([$slotId, $fid]);
            $row = $lock->fetch();
            if (!$row) {
                throw new RuntimeException('Slot not found or not yours.');
            }

            // Any booking history (even declined or cancelled) blocks deletion.
            $hist = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE slot_id = ?');
            $hist->execute([$slotId]);
            if ((int)$hist->fetchColumn() > 0) {
                throw new RuntimeException('This slot has booking history and cannot be deleted. Leave it as Available to reuse it.');
            }

            $stmt = $pdo->prepare("DELETE FROM slots WHERE id = ? AND faculty_id = ? AND status = 'available'");
            $stmt->execute([$slotId, $fid]);

            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('Slot could not be deleted. It may be booked or closed.');
            }
            $pdo->commit();

            header('Location: slots.php?msg=deleted');
            exit;

        } else {
            throw new RuntimeException('Unknown action.');
        }

    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['flash_error'] = $e->getMessage();
        header('Location: slots.php');
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('slots.php error: ' . $e->getMessage());
        $_SESSION['flash_error'] = 'Something went wrong. Please try again.';
        header('Location: slots.php');
        exit;
    }
}

/* ---------- Messages ---------- */
$messages = [
    'added'   => 'New 1-on-1 consultation slot added.',
    'updated' => 'Slot updated successfully.',
    'deleted' => 'Unbooked slot deleted.',
];
$msg = $messages[$_GET['msg'] ?? ''] ?? '';

$errorMsg = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);

/* ---------- Load slots ----------
 * history_count = how many bookings this slot ever had (used to hide Delete). */
$slotsStmt = $pdo->prepare(
    "SELECT s.*, u.full_name AS student_name,
            (SELECT COUNT(*) FROM bookings x WHERE x.slot_id = s.id) AS history_count
     FROM slots s
     LEFT JOIN bookings b ON b.slot_id = s.id AND b.status NOT IN ('declined', 'cancelled')
     LEFT JOIN users u ON b.student_id = u.id
     WHERE s.faculty_id = ?
     ORDER BY s.slot_date DESC, s.start_time ASC"
);
$slotsStmt->execute([$fid]);
$slots = $slotsStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<style>
  .alert-error {
    background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;
    padding: 0.8rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-size: 0.9rem;
  }
  .locked-note { font-size: 0.78rem; color: var(--muted); }
</style>

<div class="page-header">
  <h1>Consultation Slots</h1>
</div>

<?php if ($msg): ?>
  <div class="alert-success"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<?php if ($errorMsg): ?>
  <div class="alert-error"><?= htmlspecialchars($errorMsg) ?></div>
<?php endif; ?>

<!-- Location suggestions (used by the add form and the edit rows) -->
<datalist id="locationList">
  <?php foreach ($locationSuggestions as $opt): ?>
    <option value="<?= htmlspecialchars($opt) ?>">
  <?php endforeach; ?>
</datalist>

<div class="card">
  <h2>Add New Consultation Slot</h2>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
    <input type="hidden" name="action" value="add">
    <div class="form-row">
      <div class="form-group">
        <label>Date</label>
        <input type="date" name="slot_date" min="<?= date('Y-m-d') ?>" required>
      </div>
      <div class="form-group">
        <label>Start Time</label>
        <input type="time" name="start_time" required>
      </div>
      <div class="form-group">
        <label>End Time</label>
        <input type="time" name="end_time" required>
      </div>
      <div class="form-group">
        <label>Location</label>
        <input type="text" name="location" list="locationList" maxlength="150"
               placeholder="e.g. Faculty Room, Room 204" required>
      </div>
    </div>
    <button type="submit" class="btn btn-primary">+ Create Slot</button>
  </form>
</div>

<div class="card">
  <h2>Your Consultation Schedules</h2>
  <div class="table-responsive">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Start</th>
          <th>End</th>
          <th>Location</th>
          <th>Status</th>
          <th>Assigned Student</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$slots): ?>
          <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:1.5rem;">No consultation slots created yet.</td></tr>
        <?php endif; ?>

        <?php foreach ($slots as $s):
          $sid      = (int)$s['id'];
          $editable = ($s['status'] === 'available');
          $dis      = $editable ? '' : 'disabled';
          $formId   = 'edit-' . $sid;
        ?>
          <tr>
            <td><input type="date" name="slot_date" form="<?= $formId ?>" value="<?= htmlspecialchars($s['slot_date']) ?>" <?= $dis ?>></td>
            <td><input type="time" name="start_time" form="<?= $formId ?>" value="<?= htmlspecialchars(substr($s['start_time'], 0, 5)) ?>" <?= $dis ?>></td>
            <td><input type="time" name="end_time" form="<?= $formId ?>" value="<?= htmlspecialchars(substr($s['end_time'], 0, 5)) ?>" <?= $dis ?>></td>
            <td>
              <input type="text" name="location" form="<?= $formId ?>" list="locationList" maxlength="150"
                     value="<?= htmlspecialchars($s['location']) ?>" style="min-width:170px;" required <?= $dis ?>>
            </td>
            <td><span class="badge badge-<?= htmlspecialchars($s['status']) ?>"><?= htmlspecialchars($s['status']) ?></span></td>
            <td><?= htmlspecialchars($s['student_name'] ?? '— Open —') ?></td>
            <td style="white-space:nowrap;">
              <?php if ($editable): ?>
                <form method="POST" id="<?= $formId ?>" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                  <input type="hidden" name="action" value="edit">
                  <input type="hidden" name="slot_id" value="<?= $sid ?>">
                  <button type="submit" class="btn btn-primary btn-sm">Save</button>
                </form>

                <?php // FIX: Delete is shown only when the slot never had a booking. ?>
                <?php if ((int)$s['history_count'] === 0): ?>
                  <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this open slot?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="slot_id" value="<?= $sid ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                  </form>
                <?php else: ?>
                  <span class="locked-note">Has booking history</span>
                <?php endif; ?>

              <?php elseif ($s['status'] === 'closed'): ?>
                <!-- FIX: closed slots get their own text -->
                <span class="locked-note">Closed. The time had already passed when it was declined.</span>
              <?php else: ?>
                <span class="locked-note">Locked. Booked, use Reschedule in Student Bookings.</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>