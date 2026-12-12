<?php
require_once __DIR__ . '/includes/guard.php';

date_default_timezone_set('Asia/Manila'); // para tama ang "today" sa past-date check

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$pageTitle = 'Student Bookings';
$fid = (int)$facultyUser['id'];

/* ---------- CSRF token ---------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

/* ---------- Allowed status transitions ----------
 * current status => actions na puwedeng gawin.
 * Ginagamit ito pareho sa pag-validate (server) at sa pag-render ng menu.
 */
const STATUS_TRANSITIONS = [
    'pending'     => ['approved', 'rescheduled', 'completed', 'declined'],
    'approved'    => ['rescheduled', 'completed', 'declined'],
    'rescheduled' => ['approved', 'completed', 'declined'],
    'completed'   => ['approved', 'rescheduled', 'declined'],
    'declined'    => [],
];

/* ---------- Handle POST ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $status    = $_POST['status'] ?? '';
    $remarks   = trim($_POST['faculty_remarks'] ?? '');

    try {
        // CSRF check
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            throw new RuntimeException('Invalid or expired form. Please refresh the page and try again.');
        }

        $pdo->beginTransaction();

        // Ownership check: dapat sa slot ng faculty na ito ang booking.
        // Ang slot_id ay galing sa database, hindi sa POST, para hindi mapeke.
        $chk = $pdo->prepare(
            'SELECT b.id, b.slot_id, b.status
             FROM bookings b
             JOIN slots s ON b.slot_id = s.id
             WHERE b.id = ? AND s.faculty_id = ?'
        );
        $chk->execute([$bookingId, $fid]);
        $booking = $chk->fetch();

        if (!$booking) {
            throw new RuntimeException('Booking not found or not yours.');
        }

        $slotId        = (int)$booking['slot_id'];
        $currentStatus = $booking['status'];

        if ($status === 'save_remarks') {
            $upd = $pdo->prepare('UPDATE bookings SET faculty_remarks = ? WHERE id = ?');
            $upd->execute([$remarks !== '' ? $remarks : null, $bookingId]);

        } elseif (array_key_exists($status, STATUS_TRANSITIONS)) {
            // Status guard
            $allowed = STATUS_TRANSITIONS[$currentStatus] ?? [];
            if (!in_array($status, $allowed, true)) {
                throw new RuntimeException("Cannot change a {$currentStatus} booking to {$status}.");
            }

            if ($status === 'rescheduled') {
                $newDate  = $_POST['new_date'] ?? '';
                $newStart = $_POST['new_start_time'] ?? '';
                $newEnd   = $_POST['new_end_time'] ?? '';

                // Valid na format?
                $d = DateTime::createFromFormat('Y-m-d', $newDate);
                if (!$d || $d->format('Y-m-d') !== $newDate) {
                    throw new RuntimeException('Please enter a valid date.');
                }
                $ts = DateTime::createFromFormat('H:i', $newStart);
                $te = DateTime::createFromFormat('H:i', $newEnd);
                if (!$ts || !$te || $ts->format('H:i') !== $newStart || $te->format('H:i') !== $newEnd) {
                    throw new RuntimeException('Please enter valid start and end times.');
                }

                // Hindi puwedeng nakaraan at dapat mas huli ang end kaysa start
                if ($newDate < date('Y-m-d')) {
                    throw new RuntimeException('The new date cannot be in the past.');
                }
                if ($newEnd <= $newStart) {
                    throw new RuntimeException('End time must be later than start time.');
                }

                // Walang overlap sa ibang slot ng faculty
                $ov = $pdo->prepare(
                    'SELECT COUNT(*) FROM slots
                     WHERE faculty_id = ? AND slot_date = ? AND id <> ?
                       AND start_time < ? AND end_time > ?'
                );
                $ov->execute([$fid, $newDate, $slotId, $newEnd . ':00', $newStart . ':00']);
                if ((int)$ov->fetchColumn() > 0) {
                    throw new RuntimeException('That time overlaps with another one of your slots.');
                }

                $updSlot = $pdo->prepare(
                    "UPDATE slots SET slot_date = ?, start_time = ?, end_time = ?, status = 'booked'
                     WHERE id = ? AND faculty_id = ?"
                );
                $updSlot->execute([$newDate, $newStart . ':00', $newEnd . ':00', $slotId, $fid]);

                $autoRemark = $remarks !== '' ? $remarks : "Rescheduled to {$newDate} ({$newStart} - {$newEnd})";
                $updBook = $pdo->prepare("UPDATE bookings SET status = 'rescheduled', faculty_remarks = ? WHERE id = ?");
                $updBook->execute([$autoRemark, $bookingId]);

            } else {
                $upd = $pdo->prepare('UPDATE bookings SET status = ? WHERE id = ?');
                $upd->execute([$status, $bookingId]);

                if ($status === 'declined') {
                    $pdo->prepare("UPDATE slots SET status = 'available' WHERE id = ? AND faculty_id = ?")
                        ->execute([$slotId, $fid]);
                }
            }
        } else {
            throw new RuntimeException('Unknown action.');
        }

        $pdo->commit();
        header('Location: bookings.php?msg=' . urlencode($status));
        exit;

    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['flash_error'] = $e->getMessage();
        header('Location: bookings.php');
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('bookings.php error: ' . $e->getMessage());
        $_SESSION['flash_error'] = 'Something went wrong. Please try again.';
        header('Location: bookings.php');
        exit;
    }
}

/* ---------- Messages ---------- */
$msgMap = [
    'save_remarks' => 'Faculty remarks saved.',
    'approved'     => 'Booking marked as Approved.',
    'rescheduled'  => 'Consultation rescheduled.',
    'completed'    => 'Consultation marked as Completed.',
    'declined'     => 'Booking declined and slot reopened.',
];
$msg = $msgMap[$_GET['msg'] ?? ''] ?? '';

$errorMsg = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);

/* ---------- Load bookings ---------- */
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

/* ---------- Menu item definitions ---------- */
$menuItems = [
    'approved' => [
        'label' => 'Approve', 'class' => 'dots-approve',
        'icon'  => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
    ],
    'rescheduled' => [
        'label' => 'Reschedule', 'class' => 'dots-resched',
        'icon'  => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
    ],
    'completed' => [
        'label' => 'Completed', 'class' => 'dots-complete',
        'icon'  => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
    ],
    'declined' => [
        'label' => 'Declined', 'class' => 'dots-decline',
        'icon'  => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
    ],
];

require_once __DIR__ . '/includes/header.php';
?>

<style>
  .action-dropdown { position: relative; display: inline-block; }
  .dots-btn {
    width: 34px; height: 34px; border-radius: 8px;
    border: 1px solid var(--border); background: #ffffff; color: var(--text);
    display: inline-flex; align-items: center; justify-content: center;
    cursor: pointer; transition: background 0.15s, border-color 0.15s;
  }
  .dots-btn:hover { background: #f1f5f9; border-color: #cbd5e1; }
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
  .dots-approve  { color: #059669; }
  .dots-resched  { color: #d97706; }
  .dots-complete { color: #2563eb; }
  .dots-decline  { color: #dc2626; }
  .dots-divider  { height: 1px; background: var(--border); margin: 0.25rem 0; }
  .remarks-inline-form { display: flex; align-items: center; gap: 6px; }
  .remarks-inline-form input { flex: 1; min-width: 0; width: 100%; }
  .alert-error {
    background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;
    padding: 0.8rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-size: 0.9rem;
  }

  /* ---------- Mobile: gawing stacked cards ang table rows ---------- */
  @media (max-width: 768px) {
    .card { max-width: 100%; }

    .table-responsive table,
    .table-responsive tbody,
    .table-responsive tr,
    .table-responsive td {
      display: block;
      width: 100% !important;
      min-width: 0 !important;
    }
    .table-responsive thead { display: none; }

    .table-responsive tr {
      padding: 0.9rem 1rem;
      border-bottom: 1px solid var(--border);
    }
    .table-responsive td {
      padding: 0.4rem 0 !important;
      border: 0 !important;
      text-align: left !important;
    }

    /* Label sa ibabaw sa matag bahin */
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
    .table-responsive td:nth-child(5)::before { content: 'Remarks'; }
    .table-responsive td:nth-child(6)::before { content: 'Action'; }
    .table-responsive td[colspan]::before { display: none; }

    /* Dropdown: mo-open pa-right, dili mugawas sa wala sa screen */
    .dots-menu { left: 0; right: auto; }
  }
</style>

<div class="page-header">
  <h1>Student Consultation Requests</h1>
  <p>Review student topics, leave remarks, or manage booking status via the action menu.</p>
</div>

<?php if ($msg): ?>
  <div class="alert-success"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<?php if ($errorMsg): ?>
  <div class="alert-error"><?= htmlspecialchars($errorMsg) ?></div>
<?php endif; ?>

<div class="card" style="overflow: visible;">
  <div class="table-responsive" style="overflow: visible;">
    <table>
      <thead>
        <tr>
          <th style="width:17%;">Schedule &amp; Venue</th>
          <th style="width:18%;">Student</th>
          <th style="width:24%;">Consultation Purpose</th>
          <th style="width:11%;">Status</th>
          <th style="width:23%;">Remarks</th>
          <th style="width:7%; text-align:center;">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$bookings): ?>
          <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:1.5rem;">No student bookings found.</td></tr>
        <?php endif; ?>
        <?php foreach ($bookings as $b):
          $actions = STATUS_TRANSITIONS[$b['status']] ?? [];
        ?>
          <tr>
            <td>
              <div style="font-weight:700; color:var(--text);"><?= htmlspecialchars($b['slot_date']) ?></div>
              <div style="font-size:0.82rem; color:var(--muted); margin:2px 0;">
                <?= substr($b['start_time'], 0, 5) ?> – <?= substr($b['end_time'], 0, 5) ?>
              </div>
              <span style="display:inline-block; font-size:0.74rem; background:#eff6ff; color:#1e40af; padding:2px 7px; border-radius:5px; font-weight:600;">
                <?= htmlspecialchars($b['location']) ?>
              </span>
            </td>

            <td>
              <div style="font-weight:700; color:var(--text);"><?= htmlspecialchars($b['student_name']) ?></div>
              <div style="font-size:0.8rem; color:var(--muted);"><?= htmlspecialchars($b['student_id'] ?? '') ?></div>
            </td>

            <td>
              <div style="background:#f8fafc; border:1px solid var(--border); border-radius:8px; padding:0.55rem 0.7rem; font-size:0.85rem; word-break:break-word;">
                <?= nl2br(htmlspecialchars($b['purpose'])) ?>
              </div>
            </td>

            <td>
              <span class="badge badge-<?= htmlspecialchars($b['status']) ?>"><?= htmlspecialchars($b['status']) ?></span>
            </td>

            <td>
              <form method="POST" class="remarks-inline-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                <input type="hidden" name="status" value="save_remarks">
                <input
                  type="text"
                  name="faculty_remarks"
                  placeholder="Write remarks..."
                  value="<?= htmlspecialchars($b['faculty_remarks'] ?? '') ?>"
                  style="font-size:0.83rem; padding:0.42rem 0.6rem;"
                >
                <button type="submit" class="btn btn-primary btn-sm" title="Save Remarks">Save</button>
              </form>
            </td>

            <td style="text-align:center;">
              <?php if (!$actions): ?>
                <span style="color:var(--muted);" title="No further actions">—</span>
              <?php else: ?>
                <div class="action-dropdown">
                  <button type="button" class="dots-btn" data-menu="<?= (int)$b['id'] ?>" aria-label="Booking Actions">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                      <circle cx="12" cy="5" r="2"/>
                      <circle cx="12" cy="12" r="2"/>
                      <circle cx="12" cy="19" r="2"/>
                    </svg>
                  </button>

                  <div id="dotsMenu-<?= (int)$b['id'] ?>" class="dots-menu">
                    <form method="POST" style="margin:0;">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                      <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">

                      <?php foreach ($menuItems as $key => $item):
                        if (!in_array($key, $actions, true)) continue;
                        if ($key === 'declined'): ?>
                          <div class="dots-divider"></div>
                        <?php endif; ?>

                        <?php if ($key === 'rescheduled'): ?>
                          <button
                            type="button"
                            class="dots-item <?= $item['class'] ?> js-resched"
                            data-booking="<?= (int)$b['id'] ?>"
                            data-student="<?= htmlspecialchars($b['student_name'], ENT_QUOTES) ?>"
                            data-date="<?= htmlspecialchars($b['slot_date'], ENT_QUOTES) ?>"
                            data-start="<?= substr($b['start_time'], 0, 5) ?>"
                            data-end="<?= substr($b['end_time'], 0, 5) ?>"
                            data-remarks="<?= htmlspecialchars($b['faculty_remarks'] ?? '', ENT_QUOTES) ?>"
                          >
                            <?= $item['icon'] ?> <?= $item['label'] ?>
                          </button>
                        <?php elseif ($key === 'declined'): ?>
                          <button type="submit" name="status" value="declined" class="dots-item <?= $item['class'] ?>"
                                  onclick="return confirm('Decline this booking and reopen the slot?');">
                            <?= $item['icon'] ?> <?= $item['label'] ?>
                          </button>
                        <?php else: ?>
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

<!-- Reschedule Calendar Modal -->
<div id="rescheduleModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:2000; align-items:center; justify-content:center; padding:1rem;">
  <div class="card" style="width:100%; max-width:420px; margin:0; padding:1.5rem;">
    <h2 style="margin-bottom:0.25rem;">Reschedule Consultation</h2>
    <p id="reschedStudentLabel" style="font-size:0.85rem; color:var(--muted); margin-bottom:1rem;"></p>

    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
      <input type="hidden" name="status" value="rescheduled">
      <input type="hidden" name="booking_id" id="reschedBookingId">

      <div class="form-group" style="margin-bottom:0.85rem;">
        <label>Select New Date (Calendar)</label>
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
        <label>Reschedule Note / Remarks</label>
        <input type="text" name="faculty_remarks" id="reschedRemarks" placeholder="Reason for rescheduling...">
      </div>

      <div style="display:flex; gap:0.5rem; justify-content:flex-end;">
        <button type="button" class="btn" style="background:#e2e8f0; color:#0f172a;" id="reschedCancel">Cancel</button>
        <button type="submit" class="btn btn-warning">Confirm Reschedule</button>
      </div>
    </form>
  </div>
</div>

<script>
function closeAllMenus() {
  document.querySelectorAll('.dots-menu').forEach(m => m.classList.remove('open'));
}

// Open/close the three-dot menu
document.querySelectorAll('.dots-btn').forEach(btn => {
  btn.addEventListener('click', e => {
    e.stopPropagation();
    const target = document.getElementById('dotsMenu-' + btn.dataset.menu);
    const wasOpen = target.classList.contains('open');
    closeAllMenus();
    if (!wasOpen) target.classList.add('open');
  });
});

document.addEventListener('click', closeAllMenus);

// Reschedule modal (data-* attributes, walang inline JS strings)
const modal = document.getElementById('rescheduleModal');

document.querySelectorAll('.js-resched').forEach(btn => {
  btn.addEventListener('click', e => {
    e.stopPropagation();
    closeAllMenus();
    const d = btn.dataset;
    document.getElementById('reschedBookingId').value = d.booking;
    document.getElementById('reschedStudentLabel').textContent = 'Student: ' + d.student;
    document.getElementById('reschedDate').value = d.date;
    document.getElementById('reschedStart').value = d.start;
    document.getElementById('reschedEnd').value = d.end;
    document.getElementById('reschedRemarks').value = d.remarks;
    modal.style.display = 'flex';
  });
});

function closeRescheduleModal() { modal.style.display = 'none'; }
document.getElementById('reschedCancel').addEventListener('click', closeRescheduleModal);
modal.addEventListener('click', e => { if (e.target === modal) closeRescheduleModal(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeRescheduleModal(); });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>