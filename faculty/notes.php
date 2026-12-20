<?php
/*
 * ====================================================================
 * notes.php  (Faculty Portal)
 * --------------------------------------------------------------------
 * PURPOSE:
 *   Faculty write consultation notes for bookings that are Approved or
 *   Completed, and can edit their own notes later.
 *
 * BEFORE YOU DEPLOY, run this once in MySQL (adds the "edited" marker):
 *
 *     ALTER TABLE consultation_notes
 *       ADD COLUMN updated_at DATETIME NULL DEFAULT NULL;
 *
 *   Recommended too (last safety net against duplicate notes, same idea
 *   as UNIQUE(slot_id) on bookings):
 *
 *     ALTER TABLE consultation_notes
 *       ADD UNIQUE KEY uq_note_booking (booking_id);
 *   (If this fails, you already have duplicate notes. Delete the extras first.)
 *
 * FILE ORDER:
 *   1. Setup   2. Helper   3. POST handler (add / edit / delete)
 *   4. Load data   5. HTML page   6. JavaScript
 * ====================================================================
 */

/* ====================================================================
 * 1. SETUP
 * ==================================================================== */

// guard.php makes sure the user is a logged-in FACULTY and gives us
// $pdo (database) and $facultyUser.
require_once __DIR__ . '/includes/guard.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$pageTitle = 'Consultation Notes';

// Faculty ID always comes from the session, never from the form.
$fid = (int)$facultyUser['id'];

/* ---------- CSRF token ----------
 * One random token per session, placed in every form and checked on POST.
 * It proves the request came from our own page. */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

// Maximum lengths (same numbers are used in the HTML maxlength).
const NOTE_MAX_LEN    = 2000; // Discussion Summary
const REMARKS_MAX_LEN = 255;  // Remarks (increase if your faculty_remarks column is bigger)
const ACTION_MAX_LEN  = 1000; // Action Items

// Allowed values for follow_up_status (same as the database column).
// Format: 'value saved in database' => 'label shown to the faculty'
const FOLLOW_UP_OPTIONS = [
    'none'     => 'No follow-up needed',
    'pending'  => 'Follow-up pending',
    'resolved' => 'Follow-up resolved',
];

/* ====================================================================
 * 2. HELPER
 * ==================================================================== */

/**
 * Safely read a text value from $_POST.
 * FIX: if someone sends an array (note_text[]=x), trim() would crash.
 * This returns an empty string instead.
 */
function postStr(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

/* ====================================================================
 * 3. POST HANDLER
 * --------------------------------------------------------------------
 * "action" tells us what to do: add, edit or delete.
 * Every action runs inside a transaction (all or nothing).
 * ==================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = postStr('action');

    try {
        // ---- CSRF check (applies to every action) ----
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            throw new RuntimeException('Invalid or expired form. Please refresh the page and try again.');
        }

        // Read the form values once.
        $noteText = postStr('note_text');
        $remarks  = postStr('faculty_remarks');
        $actionItems = postStr('action_items');          // what the student should do next
        $followUp    = postStr('follow_up_status');      // none / pending / resolved
        if ($followUp === '') {
            $followUp = 'none';                          // default when nothing is chosen
        }

        // ---- Validation shared by add and edit ----
        if ($action === 'add' || $action === 'edit') {
            if ($noteText === '') {
                throw new RuntimeException('Discussion summary is required.');
            }
            if (mb_strlen($noteText) > NOTE_MAX_LEN) {
                throw new RuntimeException('Discussion summary is too long (max ' . NOTE_MAX_LEN . ' characters).');
            }
            if (mb_strlen($remarks) > REMARKS_MAX_LEN) {
                throw new RuntimeException('Remarks are too long (max ' . REMARKS_MAX_LEN . ' characters).');
            }
            if (mb_strlen($actionItems) > ACTION_MAX_LEN) {
                throw new RuntimeException('Action items are too long (max ' . ACTION_MAX_LEN . ' characters).');
            }
            // Only the three allowed values are accepted (blocks tampered requests).
            if (!array_key_exists($followUp, FOLLOW_UP_OPTIONS)) {
                throw new RuntimeException('Please choose a valid follow-up status.');
            }
        }

        /* ------------------------------------------------------------
         * ACTION: ADD a new note
         * ------------------------------------------------------------ */
        if ($action === 'add') {
            $bookingId = (int)($_POST['booking_id'] ?? 0);

            $pdo->beginTransaction();

            // Ownership + status check. The booking must be on THIS faculty's slot
            // and be Approved or Completed.
            // FIX: FOR UPDATE locks the booking row. If the faculty double-clicks
            // Save (or uses two tabs), the second request waits here until the
            // first one finishes, so the duplicate check below works correctly.
            $chk = $pdo->prepare(
                "SELECT b.id
                 FROM bookings b
                 JOIN slots s ON b.slot_id = s.id
                 WHERE b.id = ? AND s.faculty_id = ? AND b.status IN ('approved', 'completed')
                 FOR UPDATE"
            );
            $chk->execute([$bookingId, $fid]);
            if (!$chk->fetch()) {
                throw new RuntimeException('Please choose a valid Approved or Completed consultation.');
            }

            // FIX: rule "only one note per booking".
            $dup = $pdo->prepare('SELECT id FROM consultation_notes WHERE booking_id = ? LIMIT 1');
            $dup->execute([$bookingId]);
            if ($dup->fetch()) {
                throw new RuntimeException('This consultation already has a note. Please edit the existing note instead.');
            }

            // Save the note (faculty_id comes from the session).
            $stmt = $pdo->prepare(
                'INSERT INTO consultation_notes (booking_id, faculty_id, note_text, action_items, follow_up_status)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$bookingId, $fid, $noteText, $actionItems, $followUp]);

            // If remarks were typed, save them on the booking. If blank, keep the old remarks.
            if ($remarks !== '') {
                $rem = $pdo->prepare('UPDATE bookings SET faculty_remarks = ? WHERE id = ?');
                $rem->execute([$remarks, $bookingId]);
            }

            $pdo->commit();
            header('Location: notes.php?msg=added');
            exit;

        /* ------------------------------------------------------------
         * ACTION: EDIT an existing note
         * ------------------------------------------------------------ */
        } elseif ($action === 'edit') {
            $noteId = (int)($_POST['note_id'] ?? 0);

            $pdo->beginTransaction();

            // Ownership check: the note must belong to THIS faculty.
            // FIX: now inside the transaction with FOR UPDATE (locks the note row).
            $cur = $pdo->prepare('SELECT booking_id FROM consultation_notes WHERE id = ? AND faculty_id = ? FOR UPDATE');
            $cur->execute([$noteId, $fid]);
            $noteRow = $cur->fetch();
            if (!$noteRow) {
                throw new RuntimeException('Note not found or not yours.');
            }

            // Update ONLY the faculty's fields. The student's acknowledgment
            // (the "comment" column) is never touched here.
            // updated_at = NOW() lets the student see that the note was edited.
            $stmt = $pdo->prepare(
                'UPDATE consultation_notes
                 SET note_text = ?, action_items = ?, follow_up_status = ?, updated_at = NOW()
                 WHERE id = ? AND faculty_id = ?'
            );
            $stmt->execute([$noteText, $actionItems, $followUp, $noteId, $fid]);

            // On edit, blank remarks clears the remarks (saved as NULL).
            $rem = $pdo->prepare('UPDATE bookings SET faculty_remarks = ? WHERE id = ?');
            $rem->execute([$remarks !== '' ? $remarks : null, (int)$noteRow['booking_id']]);

            $pdo->commit();
            header('Location: notes.php?msg=updated');
            exit;

        /* ------------------------------------------------------------
         * ACTION: DELETE a note
         * ------------------------------------------------------------ */
        } elseif ($action === 'delete') {
            $noteId = (int)($_POST['note_id'] ?? 0);

            $pdo->beginTransaction();

            // Find the note (ownership check) and lock it.
            $cur = $pdo->prepare('SELECT `comment` FROM consultation_notes WHERE id = ? AND faculty_id = ? FOR UPDATE');
            $cur->execute([$noteId, $fid]);
            $noteRow = $cur->fetch();
            if (!$noteRow) {
                throw new RuntimeException('Note not found or not yours.');
            }

            // FIX: do not delete a note the student already acknowledged,
            // because deleting it would also erase the student's comment.
            if (trim((string)($noteRow['comment'] ?? '')) !== '') {
                throw new RuntimeException('This note cannot be deleted because the student already acknowledged it. You can edit it instead.');
            }

            $stmt = $pdo->prepare('DELETE FROM consultation_notes WHERE id = ? AND faculty_id = ?');
            $stmt->execute([$noteId, $fid]);

            $pdo->commit();
            header('Location: notes.php?msg=deleted');
            exit;

        } else {
            // Unknown action value (possible tampering).
            throw new RuntimeException('Unknown action.');
        }

    // Expected errors: show our own message to the faculty.
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();   // undo everything
        $_SESSION['flash_error'] = $e->getMessage();   // shown once after redirect
        header('Location: notes.php');
        exit;

    // Unexpected errors: log the real error, show a generic message.
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('notes.php error: ' . $e->getMessage());
        $_SESSION['flash_error'] = 'Something went wrong. Please try again.';
        header('Location: notes.php');
        exit;
    }
}

/* ====================================================================
 * 4. LOAD DATA FOR THE PAGE
 * ==================================================================== */

/* ---------- Success messages ---------- */
$messages = [
    'added'   => 'Consultation note recorded.',
    'updated' => 'Consultation note updated.',
    'deleted' => 'Consultation note deleted.',
];
$msg = $messages[$_GET['msg'] ?? ''] ?? '';

/* ---------- Error message (shown once, then removed) ---------- */
$errorMsg = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);

/* ---------- Bookings that can still get a note ----------
 * Approved/Completed bookings of this faculty.
 * FIX: bookings that already have a note are left out of the dropdown,
 * so the faculty cannot pick one twice. */
$bookingsStmt = $pdo->prepare(
    "SELECT b.id, s.slot_date, u.full_name AS student_name, b.purpose
     FROM bookings b
     JOIN slots s ON b.slot_id = s.id
     JOIN users u ON b.student_id = u.id
     WHERE s.faculty_id = ? AND b.status IN ('approved', 'completed')
       AND NOT EXISTS (SELECT 1 FROM consultation_notes n WHERE n.booking_id = b.id)
     ORDER BY s.slot_date DESC"
);
$bookingsStmt->execute([$fid]);
$eligibleBookings = $bookingsStmt->fetchAll();

/* ---------- This faculty's existing notes ----------
 * n.* includes "comment" (student acknowledgment) and "updated_at". */
$notesStmt = $pdo->prepare(
    'SELECT n.*, s.slot_date, u.full_name AS student_name, b.faculty_remarks AS remarks
     FROM consultation_notes n
     JOIN bookings b ON n.booking_id = b.id
     JOIN slots s ON b.slot_id = s.id
     JOIN users u ON b.student_id = u.id
     WHERE n.faculty_id = ?
     ORDER BY n.created_at DESC'
);
$notesStmt->execute([$fid]);
$notes = $notesStmt->fetchAll();

// Loads the page header (navbar, CSS, etc.).
require_once __DIR__ . '/includes/header.php';
?>

<!-- ====================================================================
     5. HTML PAGE
     ==================================================================== -->

<style>
  .alert-error {
    background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;
    padding: 0.8rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-size: 0.9rem;
  }
  .note-actions { white-space: nowrap; }
  .note-actions form { display: inline; }
  /* Small gray text under a note (Edited / Student acknowledged). */
  .note-meta { font-size: 0.76rem; color: var(--muted); margin-top: 4px; }
</style>

<div class="page-header">
  <h1>Consultation Notes</h1>
  <p>Record what was discussed and leave remarks for each approved or completed consultation.</p>
</div>

<!-- Green box after success, red box after an error -->
<?php if ($msg): ?>
  <div class="alert-success"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<?php if ($errorMsg): ?>
  <div class="alert-error"><?= htmlspecialchars($errorMsg) ?></div>
<?php endif; ?>

<!-- ---------- Form: record a new note ---------- -->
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
      <label>Action Items (optional)</label>
      <textarea name="action_items" rows="2" maxlength="<?= ACTION_MAX_LEN ?>" placeholder="What should the student do next?"></textarea>
    </div>

    <div style="margin-bottom:0.75rem;">
      <label>Follow-up Status</label>
      <select name="follow_up_status">
        <?php foreach (FOLLOW_UP_OPTIONS as $val => $label): ?>
          <option value="<?= $val ?>"><?= htmlspecialchars($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div style="margin-bottom:0.75rem;">
      <label>Remarks</label>
      <input type="text" name="faculty_remarks" maxlength="<?= REMARKS_MAX_LEN ?>" placeholder="Write remarks...">
    </div>

    <button type="submit" class="btn btn-primary">Save Note</button>
  </form>
</div>

<!-- ---------- Table: existing notes ---------- -->
<div class="card">
  <h2 style="margin-bottom:0.75rem; font-size:1.05rem;">Past Consultation Records</h2>
  <div class="table-responsive">
    <table>
      <thead>
        <tr><th>Date</th><th>Student</th><th>Notes</th><th>Remarks</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (!$notes): ?>
          <tr><td colspan="5">No notes recorded yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($notes as $n):
          // Did the student already acknowledge this note?
          $acknowledged = trim((string)($n['comment'] ?? '')) !== '';
        ?>
          <tr>
            <td><?= htmlspecialchars($n['slot_date']) ?></td>
            <td><?= htmlspecialchars($n['student_name']) ?></td>
            <td>
              <?= nl2br(htmlspecialchars($n['note_text'])) ?>
              <!-- Action items and follow-up status (shown only when there is something to show) -->
              <?php if (!empty($n['action_items'])): ?>
                <div class="note-meta"><strong>Action items:</strong> <?= nl2br(htmlspecialchars($n['action_items'])) ?></div>
              <?php endif; ?>
              <?php if (($n['follow_up_status'] ?? 'none') !== 'none'): ?>
                <div class="note-meta"><?= htmlspecialchars(FOLLOW_UP_OPTIONS[$n['follow_up_status']] ?? $n['follow_up_status']) ?></div>
              <?php endif; ?>
              <!-- Shown only if the note was edited after it was created -->
              <?php if (!empty($n['updated_at'])): ?>
                <div class="note-meta">Edited <?= htmlspecialchars(substr($n['updated_at'], 0, 16)) ?></div>
              <?php endif; ?>
              <!-- Shown only if the student saved an acknowledgment -->
              <?php if ($acknowledged): ?>
                <div class="note-meta">Student acknowledged</div>
              <?php endif; ?>
            </td>
            <td><?= htmlspecialchars($n['remarks'] ?? '—') ?></td>
            <td class="note-actions">
              <!-- Edit opens the modal. The note's data is passed through data-* attributes. -->
              <button
                type="button"
                class="btn btn-primary btn-sm js-edit-note"
                data-id="<?= (int)$n['id'] ?>"
                data-student="<?= htmlspecialchars($n['student_name'], ENT_QUOTES) ?>"
                data-note="<?= htmlspecialchars($n['note_text'], ENT_QUOTES) ?>"
                data-remarks="<?= htmlspecialchars($n['remarks'] ?? '', ENT_QUOTES) ?>"
                data-actions="<?= htmlspecialchars($n['action_items'] ?? '', ENT_QUOTES) ?>"
                data-followup="<?= htmlspecialchars($n['follow_up_status'] ?? 'none', ENT_QUOTES) ?>"
              >Edit</button>

              <!-- FIX: the Delete button is hidden once the student acknowledged the note
                   (the server also blocks it, this just keeps the screen clean). -->
              <?php if (!$acknowledged): ?>
                <form method="POST" onsubmit="return confirm('Delete this note? This cannot be undone.');">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="note_id" value="<?= (int)$n['id'] ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ---------- Edit note modal (popup, hidden by default) ---------- -->
<div id="editNoteModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:2000; align-items:center; justify-content:center; padding:1rem;">
  <div class="card" style="width:100%; max-width:520px; margin:0; padding:1.5rem;">
    <h2 style="margin-bottom:0.25rem;">Edit Note</h2>
    <p id="editNoteStudent" style="font-size:0.85rem; color:var(--muted); margin-bottom:1rem;"></p>

    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
      <input type="hidden" name="action" value="edit">
      <!-- Filled by JavaScript when the modal opens -->
      <input type="hidden" name="note_id" id="editNoteId">

      <div style="margin-bottom:0.75rem;">
        <label>Discussion Summary</label>
        <textarea name="note_text" id="editNoteText" rows="4" maxlength="<?= NOTE_MAX_LEN ?>" required></textarea>
      </div>

      <div style="margin-bottom:0.75rem;">
        <label>Action Items (optional)</label>
        <textarea name="action_items" id="editNoteActions" rows="2" maxlength="<?= ACTION_MAX_LEN ?>"></textarea>
      </div>

      <div style="margin-bottom:0.75rem;">
        <label>Follow-up Status</label>
        <select name="follow_up_status" id="editNoteFollowup">
          <?php foreach (FOLLOW_UP_OPTIONS as $val => $label): ?>
            <option value="<?= $val ?>"><?= htmlspecialchars($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="margin-bottom:1.1rem;">
        <label>Remarks</label>
        <input type="text" name="faculty_remarks" id="editNoteRemarks" maxlength="<?= REMARKS_MAX_LEN ?>">
      </div>

      <div style="display:flex; gap:0.5rem; justify-content:flex-end;">
        <button type="button" class="btn" style="background:#e2e8f0; color:#0f172a;" id="editNoteCancel">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<!-- ====================================================================
     6. JAVASCRIPT
     ==================================================================== -->
<script>
const noteModal = document.getElementById('editNoteModal');

// When "Edit" is clicked: copy that note's data into the modal and show it.
document.querySelectorAll('.js-edit-note').forEach(btn => {
  btn.addEventListener('click', () => {
    const d = btn.dataset; // values from the data-* attributes above
    document.getElementById('editNoteId').value = d.id;
    document.getElementById('editNoteStudent').textContent = 'Student: ' + d.student;
    document.getElementById('editNoteText').value = d.note;
    document.getElementById('editNoteRemarks').value = d.remarks;
    document.getElementById('editNoteActions').value = d.actions;
    document.getElementById('editNoteFollowup').value = d.followup;
    noteModal.style.display = 'flex';
  });
});

// Ways to close the modal: Cancel button, clicking the dark background, or Escape.
function closeNoteModal() { noteModal.style.display = 'none'; }
document.getElementById('editNoteCancel').addEventListener('click', closeNoteModal);
noteModal.addEventListener('click', e => { if (e.target === noteModal) closeNoteModal(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeNoteModal(); });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>