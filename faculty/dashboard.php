<?php
require_once __DIR__ . '/includes/guard.php';
$pageTitle = 'Faculty Dashboard';

$fid = (int)$facultyUser['id'];

// Summary Stats
$totalSlots       = (int)$pdo->query("SELECT COUNT(*) FROM slots WHERE faculty_id = {$fid}")->fetchColumn();
$availSlots       = (int)$pdo->query("SELECT COUNT(*) FROM slots WHERE faculty_id = {$fid} AND status = 'available'")->fetchColumn();
$bookedSlots      = (int)$pdo->query("SELECT COUNT(*) FROM slots WHERE faculty_id = {$fid} AND status = 'booked'")->fetchColumn();

$pendingBookings  = (int)$pdo->query("SELECT COUNT(*) FROM bookings b JOIN slots s ON b.slot_id = s.id WHERE s.faculty_id = {$fid} AND b.status = 'pending'")->fetchColumn();
$approvedBookings = (int)$pdo->query("SELECT COUNT(*) FROM bookings b JOIN slots s ON b.slot_id = s.id WHERE s.faculty_id = {$fid} AND b.status = 'approved'")->fetchColumn();
$reschedBookings  = (int)$pdo->query("SELECT COUNT(*) FROM bookings b JOIN slots s ON b.slot_id = s.id WHERE s.faculty_id = {$fid} AND b.status = 'rescheduled'")->fetchColumn();
$completedBookings= (int)$pdo->query("SELECT COUNT(*) FROM bookings b JOIN slots s ON b.slot_id = s.id WHERE s.faculty_id = {$fid} AND b.status = 'completed'")->fetchColumn();
$declinedBookings = (int)$pdo->query("SELECT COUNT(*) FROM bookings b JOIN slots s ON b.slot_id = s.id WHERE s.faculty_id = {$fid} AND b.status IN ('declined', 'cancelled')")->fetchColumn();

// Bar Chart Data: Bookings per Date (Last/Next 7 scheduled dates)
$dateStmt = $pdo->prepare(
    'SELECT s.slot_date,
            COUNT(s.id) AS total_slots,
            SUM(CASE WHEN b.id IS NOT NULL AND b.status NOT IN ("declined", "cancelled") THEN 1 ELSE 0 END) AS booked_count
     FROM slots s
     LEFT JOIN bookings b ON b.slot_id = s.id
     WHERE s.faculty_id = ?
     GROUP BY s.slot_date
     ORDER BY s.slot_date ASC
     LIMIT 7'
);
$dateStmt->execute([$fid]);
$dateRows = $dateStmt->fetchAll();

$chartDates  = array_column($dateRows, 'slot_date');
$chartTotals = array_map('intval', array_column($dateRows, 'total_slots'));
$chartBooked = array_map('intval', array_column($dateRows, 'booked_count'));

// Upcoming Consultations Table
$upcomingStmt = $pdo->prepare(
    'SELECT b.id, b.purpose, b.status, s.slot_date, s.start_time, s.end_time, s.location, u.full_name AS student_name, u.student_id
     FROM bookings b
     JOIN slots s ON b.slot_id = s.id
     JOIN users u ON b.student_id = u.id
     WHERE s.faculty_id = ? AND s.slot_date >= CURDATE()
     ORDER BY s.slot_date ASC, s.start_time ASC LIMIT 8'
);
$upcomingStmt->execute([$fid]);
$upcoming = $upcomingStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <h1>Welcome, <?= htmlspecialchars($facultyUser['full_name']) ?></h1>
  <p>Overview of your consultation schedules and student requests.</p>
</div>

<div class="stats-grid">
  <div class="stat-card"><span>Total Slots</span><h3><?= $totalSlots ?></h3></div>
  <div class="stat-card"><span>Open Slots</span><h3><?= $availSlots ?></h3></div>
  <div class="stat-card"><span>Pending Requests</span><h3><?= $pendingBookings ?></h3></div>
  <div class="stat-card"><span>Approved Consultations</span><h3><?= $approvedBookings ?></h3></div>
</div>

<!-- Charts Section (Pie Chart + Bar Chart) -->
<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.25rem; margin-bottom: 1.35rem;">
  <div class="card" style="margin-bottom:0;">
    <h2>Booking Status Distribution (Pie Chart)</h2>
    <div style="position:relative; height:260px; width:100%;">
      <canvas id="bookingPieChart"></canvas>
    </div>
  </div>

  <div class="card" style="margin-bottom:0;">
    <h2>Slots vs. Booked per Date (Bar Chart)</h2>
    <div style="position:relative; height:260px; width:100%;">
      <canvas id="slotsBarChart"></canvas>
    </div>
  </div>
</div>

<div class="card">
  <h2>Upcoming 1-on-1 Consultations</h2>
  <div class="table-responsive">
    <table>
      <thead>
        <tr>
          <th>Date &amp; Time</th>
          <th>Student</th>
          <th>Purpose</th>
          <th>Location</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$upcoming): ?>
          <tr><td colspan="5" style="text-align:center;color:var(--muted);padding:1.25rem;">No upcoming bookings yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($upcoming as $row): ?>
          <tr>
            <td><?= htmlspecialchars($row['slot_date']) ?> (<?= substr($row['start_time'], 0, 5) ?> - <?= substr($row['end_time'], 0, 5) ?>)</td>
            <td><?= htmlspecialchars($row['student_name']) ?> <small>(<?= htmlspecialchars($row['student_id'] ?? '') ?>)</small></td>
            <td><?= htmlspecialchars($row['purpose']) ?></td>
            <td><?= htmlspecialchars($row['location']) ?></td>
            <td><span class="badge badge-<?= htmlspecialchars($row['status']) ?>"><?= htmlspecialchars($row['status']) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// 1. Pie Chart: Booking Status Breakdown
const pieCtx = document.getElementById('bookingPieChart').getContext('2d');
const pieValues = [
  <?= $approvedBookings ?>,
  <?= $pendingBookings ?>,
  <?= $reschedBookings ?>,
  <?= $completedBookings ?>,
  <?= $declinedBookings ?>
];
const hasBookings = pieValues.some(v => v > 0);

new Chart(pieCtx, {
  type: 'pie',
  data: {
    labels: hasBookings
      ? ['Approved', 'Pending', 'Rescheduled', 'Completed', 'Declined / Cancelled']
      : ['No Bookings Yet'],
    datasets: [{
      data: hasBookings ? pieValues : [1],
      backgroundColor: hasBookings
        ? ['#16a34a', '#f59e0b', '#2563eb', '#0d9488', '#dc2626']
        : ['#e2e8f0'],
      borderWidth: 2,
      borderColor: '#ffffff'
    }]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: {
        position: 'bottom',
        labels: { boxWidth: 12, padding: 12 }
      }
    }
  }
});

// 2. Bar Chart: Total Slots vs Booked Slots per Date
const barCtx = document.getElementById('slotsBarChart').getContext('2d');
const dateLabels = <?= json_encode($chartDates) ?>;
const totalData  = <?= json_encode($chartTotals) ?>;
const bookedData = <?= json_encode($chartBooked) ?>;

new Chart(barCtx, {
  type: 'bar',
  data: {
    labels: dateLabels.length ? dateLabels : ['No Schedules'],
    datasets: [
      {
        label: 'Total Slots',
        data: totalData.length ? totalData : [0],
        backgroundColor: '#93c5fd',
        borderRadius: 6
      },
      {
        label: 'Booked (1:1)',
        data: bookedData.length ? bookedData : [0],
        backgroundColor: '#1e3a8a',
        borderRadius: 6
      }
    ]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    scales: {
      y: {
        beginAtZero: true,
        ticks: { stepSize: 1, precision: 0 }
      }
    },
    plugins: {
      legend: {
        position: 'bottom',
        labels: { boxWidth: 12, padding: 12 }
      }
    }
  }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>