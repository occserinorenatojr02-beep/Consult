<?php
require_once __DIR__ . '/includes/guard.php';

date_default_timezone_set('Asia/Manila'); // para tama ang "today" sa past-date check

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

$locationOptions = [
    'IT Faculty Room',
    'College of IT Dean\'s Office',
    'IT Computer Lab 1',
    'IT Computer Lab 2',
    'Google Meet (Online)',
    'Zoom Meeting (Online)',
    'MS Teams (Online)',
];

/* ---------- Validation helper ----------
 * Chine-check ang date, oras, at overlap sa ibang slot ng faculty.
 * $allowPast = true kapag hindi nagbago ang petsa sa pag-edit.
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

    if (!$allowPast && $date < date('Y-m-d')) {
        throw new RuntimeException('The date cannot be in the past.');
    }
    if ($end <= $start) {
        throw new RuntimeException('End time must be later than start time.');
    }

    $ov = $pdo->prepare(
        'SELECT COUNT(*) FROM slots
         WHERE faculty_id = ? AND slot_date = ? AND id <> ?
           AND start_time < ? AND end_time > ?'
    );
    $ov->execute([$fid, $date, $excludeId, $end . ':00', $start . ':00']);
    if ((int)$ov->fetchColumn() > 0) {
        throw new RuntimeException('That time overlaps with another one of your slots.');
    }
}

/* ---------- Handle POST ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        // CSRF check
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            throw new RuntimeException('Invalid or expired form. Please refresh the page and try again.');
        }

        if ($action === 'add') {
            $date  = trim($_POST['slot_date'] ?? '');
            $start = trim($_POST['start_time'] ?? '');
            $end   = trim($_POST['end_time'] ?? '');
            $loc   = trim($_POST['location'] ?? '');

            if (!in_array($loc, $locationOptions, true)) {
                throw new RuntimeException('Please choose a valid location.');
            }
            validateSlotTimes($pdo, $fid, $date, $start, $end, 0, false);

            $stmt = $pdo->prepare('INSERT INTO slots (faculty_id, slot_date, start_time, end_time, location) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$fid, $date, $start . ':00', $end . ':00', $loc]);

            header('Location: slots.php?msg=added');
            exit;

        } elseif ($action === 'edit') {
            $slotId = (int)($_POST['slot_id'] ?? 0);
            $date   = trim($_POST['slot_date'] ?? '');
            $start  = trim($_POST['start_time'] ?? '');
            $end    = trim($_POST['end_time'] ?? '');
            $loc    = trim($_POST['location'] ?? '');

            // Kunin ang slot mula sa database (kasama ang ownership check)
            $cur = $pdo->prepare('SELECT slot_date, location, status FROM slots WHERE id = ? AND faculty_id = ?');
            $cur->execute([$slotId, $fid]);
            $slot = $cur->fetch();

            if (!$slot) {
                throw new RuntimeException('Slot not found or not yours.');
            }
            // Naka-lock ang slot na may booking na. Gamitin ang Reschedule sa Student Bookings.
            if ($slot['status'] !== 'available') {
                throw new RuntimeException('This slot already has a booking. Use Reschedule in Student Bookings instead.');
            }
            // Puwede ang kasalukuyang location (kahit luma) o isa sa listahan
            if (!in_array($loc, $locationOptions, true) && $loc !== $slot['location']) {
                throw new RuntimeException('Please choose a valid location.');
            }

            $dateUnchanged = ($date === $slot['slot_date']);
            validateSlotTimes($pdo, $fid, $date, $start, $end, $slotId, $dateUnchanged);

            $stmt = $pdo->prepare(
                "UPDATE slots SET slot_date = ?, start_time = ?, end_time = ?, location = ?
                 WHERE id = ? AND faculty_id = ? AND status = 'available'"
            );
            $stmt->execute([$date, $start . ':00', $end . ':00', $loc, $slotId, $fid]);

            header('Location: slots.php?msg=updated');
            exit;

        } elseif ($action === 'delete') {
            $slotId = (int)($_POST['slot_id'] ?? 0);

            // May booking history ba (kahit declined)? Maaaring pumigil ito dahil sa foreign key.
            $hist = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE slot_id = ?');
            $hist->execute([$slotId]);
            if ((int)$hist->fetchColumn() > 0) {
                throw new RuntimeException('This slot has booking history and cannot be deleted. Leave it as Available to reuse it.');
            }

            $stmt = $pdo->prepare("DELETE FROM slots WHERE id = ? AND faculty_id = ? AND status = 'available'");
            $stmt->execute([$slotId, $fid]);

            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('Slot could not be deleted. It may be booked or not yours.');
            }

            header('Location: slots.php?msg=deleted');
            exit;

        } else {
            throw new RuntimeException('Unknown action.');
        }

    } catch (RuntimeException $e) {
        $_SESSION['flash_error'] = $e->getMessage();
        header('Location: slots.php');
        exit;
    } catch (Throwable $e) {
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

/* ---------- Load slots ---------- */
$slotsStmt = $pdo->prepare(
    "SELECT s.*, u.full_name AS student_name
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
  <p>Each slot is strictly assigned to one student (1 Slot = 1 Student).</p>
</div>

<?php if ($msg): ?>
  <div class="alert-success"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<?php if ($errorMsg): ?>
  <div class="alert-error"><?= htmlspecialchars($errorMsg) ?></div>
<?php endif; ?>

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
        <label>Location / Platform</label>
        <select name="location" required>
          <?php foreach ($locationOptions as $loc): ?>
            <option value="<?= htmlspecialchars($loc) ?>"><?= htmlspecialchars($loc) ?></option>
          <?php endforeach; ?>
        </select>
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
          <th>Location / Platform</th>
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
              <select name="location" form="<?= $formId ?>" style="min-width:170px;" <?= $dis ?>>
                <?php
                $found = false;
                foreach ($locationOptions as $loc):
                    if ($loc === $s['location']) $found = true;
                ?>
                  <option value="<?= htmlspecialchars($loc) ?>" <?= $loc === $s['location'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($loc) ?>
                  </option>
                <?php endforeach; ?>
                <?php if (!$found && $s['location'] !== ''): ?>
                  <option value="<?= htmlspecialchars($s['location']) ?>" selected><?= htmlspecialchars($s['location']) ?></option>
                <?php endif; ?>
              </select>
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

                <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this open slot?');">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="slot_id" value="<?= $sid ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                </form>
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