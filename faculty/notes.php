<?php
require_once __DIR__ . '/includes/guard.php';

$pageTitle = 'Consultation Notes';
$fid = (int)$facultyUser['id'];
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = $pdo->prepare('INSERT INTO consultation_notes (booking_id, faculty_id, note_text, action_items) VALUES (?, ?, ?, ?)');
    $stmt->execute([(int)$_POST['booking_id'], $fid, trim($_POST['note_text']), trim($_POST['action_items']) ?: null]);
    $msg = 'Consultation note recorded.';
}

$bookingsStmt = $pdo->prepare(
    'SELECT b.id, s.slot_date, u.full_name AS student_name, b.purpose
     FROM bookings b
     JOIN slots s ON b.slot_id = s.id
     JOIN users u ON b.student_id = u.id
     WHERE s.faculty_id = ? AND b.status IN ("approved", "completed")
     ORDER BY s.slot_date DESC'
);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$pageTitle = 'Consultation Notes';
$fid = (int)$facultyUser['id'];

/* ---------- CSRF token ---------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

const NOTE_MAX_LEN   = 2000; // Discussion Summary
const ACTION_MAX_LEN = 255;  // Action Items (palakihin kung mas malaki ang column mo sa database)

/* ---------- Handle POST ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        // CSRF check
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            throw new RuntimeException('Invalid or expired form. Please refresh the page and try again.');
        }

        // Pare-parehong validation para sa add at edit
        $noteText    = trim($_POST['note_text'] ?? '');
        $actionItems = trim($_POST['action_items'] ?? '');

        if ($action === 'add' || $action === 'edit') {
            if ($noteText === '') {
                throw new RuntimeException('Discussion summary is required.');
            }
            if (mb_strlen($noteText) > NOTE_MAX_LEN) {
                throw new RuntimeException('Discussion summary is too long (max ' . NOTE_MAX_LEN . ' characters).');
            }
            if (mb_strlen($actionItems) > ACTION_MAX_LEN) {
                throw new RuntimeException('Action items are too long (max ' . ACTION_MAX_LEN . ' characters).');
            }
        }

        if ($action === 'add') {
            $bookingId = (int)($_POST['booking_id'] ?? 0);

            // Ownership + status check: kanya ang booking at approved/completed
            $chk = $pdo->prepare(
                "SELECT b.id
                 FROM bookings b
                 JOIN slots s ON b.slot_id = s.id
                 WHERE b.id = ? AND s.faculty_id = ? AND b.status IN ('approved', 'completed')"
            );
            $chk->execute([$bookingId, $fid]);
            if (!$chk->fetch()) {
                throw new RuntimeException('Please choose a valid Approved or Completed consultation.');
            }

            $stmt = $pdo->prepare('INSERT INTO consultation_notes (booking_id, faculty_id, note_text, action_items) VALUES (?, ?, ?, ?)');
            $stmt->execute([$bookingId, $fid, $noteText, $actionItems !== '' ? $actionItems : null]);

            header('Location: notes.php?msg=added');
            exit;

        } elseif ($action === 'edit') {
            $noteId = (int)($_POST['note_id'] ?? 0);

            $stmt = $pdo->prepare('UPDATE consultation_notes SET note_text = ?, action_items = ? WHERE id = ? AND faculty_id = ?');
            $stmt->execute([$noteText, $actionItems !== '' ? $actionItems : null, $noteId, $fid]);

            // Sinadyang walang rowCount check: nagbabalik ng 0 ang MySQL kapag walang nabago sa laman.
            // Ang ownership ay sinisiguro na ng "AND faculty_id = ?".
            header('Location: notes.php?msg=updated');
            exit;

        } elseif ($action === 'delete') {
            $noteId = (int)($_POST['note_id'] ?? 0);

            $stmt = $pdo->prepare('DELETE FROM consultation_notes WHERE id = ? AND faculty_id = ?');
            $stmt->execute([$noteId, $fid]);

            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('Note not found or not yours.');
            }

            header('Location: notes.php?msg=deleted');
            exit;

        } else {
            throw new RuntimeException('Unknown action.');
        }

    } catch (RuntimeException $e) {
        $_SESSION['flash_error'] = $e->getMessage();
        header('Location: notes.php');
        exit;
    } catch (Throwable $e) {
        error_log('notes.php error: ' . $e->getMessage());
        $_SESSION['flash_error'] = 'Something went wrong. Please try again.';
        header('Location: notes.php');
        exit;
    }
}

/* ---------- Messages ---------- */
$messages = [
    'added'   => 'Consultation note recorded.',
    'updated' => 'Consultation note updated.',
    'deleted' => 'Consultation note deleted.',
];
$msg = $messages[$_GET['msg'] ?? ''] ?? '';

$errorMsg = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);

/* ---------- Load data ---------- */
$bookingsStmt = $pdo->prepare(
    "SELECT b.id, s.slot_date, u.full_name AS student_name, b.purpose
     FROM bookings b
     JOIN slots s ON b.slot_id = s.id
     JOIN users u ON b.student_id = u.id
     WHERE s.faculty_id = ? AND b.status IN ('approved', 'completed')
     ORDER BY s.slot_date DESC"

);
$bookingsStmt->execute([$fid]);
$eligibleBookings = $bookingsStmt->fetchAll();

$notesStmt = $pdo->prepare(
    'SELECT n.*, s.slot_date, u.full_name AS student_name
     FROM consultation_notes n
     JOIN bookings b ON n.booking_id = b.id
     JOIN slots s ON b.slot_id = s.id
     JOIN users u ON b.student_id = u.id
     WHERE n.faculty_id = ?
     ORDER BY n.created_at DESC'
);
$notesStmt->execute([$fid]);
$notes = $notesStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<style>
  .alert-error {
    background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;
    padding: 0.8rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-size: 0.9rem;
  }
  .note-actions { white-space: nowrap; }
  .note-actions form { display: inline; }
</style>

<div class="page-header">
  <h1>Consultation Notes</h1>
  <p>Record what was discussed and the next steps for each approved or completed consultation.</p>
</div>

<?php if ($msg): ?>
  <div class="alert-success"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<?php if ($errorMsg): ?>
  <div class="alert-error"><?= htmlspecialchars($errorMsg) ?></div>
<?php endif; ?>


<div class="card">
  <h2 style="margin-bottom:0.75rem; font-size:1.05rem;">Record New Note</h2>
  <form method="POST">

    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
    <input type="hidden" name="action" value="add">

    <div class="form-row">
      <div>
        <label>Select Consultation</label>
        <select name="booking_id" required>
          <option value="">-- Choose Approved/Completed Booking --</option>
          <?php foreach ($eligibleBookings as $eb): ?>
            <option value="<?= (int)$eb['id'] ?>"><?= htmlspecialchars($eb['slot_date'] . ' — ' . $eb['student_name'] . ' (' . $eb['purpose'] . ')') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div style="margin-bottom:0.75rem;">
      <label>Discussion Summary</label>
      <textarea name="note_text" rows="3" maxlength="<?= NOTE_MAX_LEN ?>" required placeholder="Key points discussed during consultation..."></textarea>
    </div>

    <div style="margin-bottom:0.75rem;">
      <label>Action Items / Next Steps</label>
      <input type="text" name="action_items" maxlength="<?= ACTION_MAX_LEN ?>" placeholder="e.g., Revise Chapter 2 ERD and resubmit Friday">
    </div>

    <button type="submit" class="btn btn-primary">Save Note</button>
  </form>
</div>

<div class="card">
  <h2 style="margin-bottom:0.75rem; font-size:1.05rem;">Past Consultation Records</h2>
  <div class="table-responsive">
    <table>
      <thead>
        <tr><th>Date</th><th>Student</th><th>Notes</th><th>Action Items</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (!$notes): ?>
          <tr><td colspan="5">No notes recorded yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($notes as $n): ?>
          <tr>
            <td><?= htmlspecialchars($n['slot_date']) ?></td>
            <td><?= htmlspecialchars($n['student_name']) ?></td>
            <td><?= nl2br(htmlspecialchars($n['note_text'])) ?></td>
            <td><?= htmlspecialchars($n['action_items'] ?? '—') ?></td>
            <td class="note-actions">
              <button
                type="button"
                class="btn btn-primary btn-sm js-edit-note"
                data-id="<?= (int)$n['id'] ?>"
                data-student="<?= htmlspecialchars($n['student_name'], ENT_QUOTES) ?>"
                data-note="<?= htmlspecialchars($n['note_text'], ENT_QUOTES) ?>"
                data-items="<?= htmlspecialchars($n['action_items'] ?? '', ENT_QUOTES) ?>"
              >Edit</button>

              <form method="POST" onsubmit="return confirm('Delete this note? This cannot be undone.');">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="note_id" value="<?= (int)$n['id'] ?>">
                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Edit Note Modal -->
<div id="editNoteModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:2000; align-items:center; justify-content:center; padding:1rem;">
  <div class="card" style="width:100%; max-width:520px; margin:0; padding:1.5rem;">
    <h2 style="margin-bottom:0.25rem;">Edit Note</h2>
    <p id="editNoteStudent" style="font-size:0.85rem; color:var(--muted); margin-bottom:1rem;"></p>

    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="note_id" id="editNoteId">

      <div style="margin-bottom:0.75rem;">
        <label>Discussion Summary</label>
        <textarea name="note_text" id="editNoteText" rows="4" maxlength="<?= NOTE_MAX_LEN ?>" required></textarea>
      </div>

      <div style="margin-bottom:1.1rem;">
        <label>Action Items / Next Steps</label>
        <input type="text" name="action_items" id="editNoteItems" maxlength="<?= ACTION_MAX_LEN ?>">
      </div>

      <div style="display:flex; gap:0.5rem; justify-content:flex-end;">
        <button type="button" class="btn" style="background:#e2e8f0; color:#0f172a;" id="editNoteCancel">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
const noteModal = document.getElementById('editNoteModal');

document.querySelectorAll('.js-edit-note').forEach(btn => {
  btn.addEventListener('click', () => {
    const d = btn.dataset;
    document.getElementById('editNoteId').value = d.id;
    document.getElementById('editNoteStudent').textContent = 'Student: ' + d.student;
    document.getElementById('editNoteText').value = d.note;
    document.getElementById('editNoteItems').value = d.items;
    noteModal.style.display = 'flex';
  });
});

function closeNoteModal() { noteModal.style.display = 'none'; }
document.getElementById('editNoteCancel').addEventListener('click', closeNoteModal);
noteModal.addEventListener('click', e => { if (e.target === noteModal) closeNoteModal(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeNoteModal(); });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>