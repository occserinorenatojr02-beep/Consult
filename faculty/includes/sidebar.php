<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$facultyUser = $facultyUser ?? ($_SESSION['user'] ?? [
    'full_name' => 'Faculty Member',
    'department' => 'Faculty',
]);
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<aside id="facultySidebar" class="sidebar">
  <div class="sidebar-header">
    <div class="brand-mark">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <rect x="3" y="4" width="18" height="18" rx="3"/>
        <line x1="16" y1="2" x2="16" y2="6"/>
        <line x1="8" y1="2" x2="8" y2="6"/>
        <line x1="3" y1="10" x2="21" y2="10"/>
      </svg>
    </div>
    <div>
      <h2>IT304 Consultation</h2>
      <span class="brand-sub">Faculty Portal</span>
    </div>
  </div>

  <div style="flex: 1; overflow-y: auto; padding-bottom: 0.75rem;">
    <!-- Section 1: Overview -->
    <div class="sidebar-section-label">OVERVIEW</div>
    <ul class="sidebar-nav" style="flex: none;">
      <li>
        <a href="dashboard.php" class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="3" width="7" height="7" rx="1"/>
            <rect x="14" y="3" width="7" height="7" rx="1"/>
            <rect x="14" y="14" width="7" height="7" rx="1"/>
            <rect x="3" y="14" width="7" height="7" rx="1"/>
          </svg>
          <span>Dashboard</span>
        </a>
      </li>
    </ul>

    <!-- Section 2: Student Bookings (Separate) -->
    <div class="sidebar-section-label">REQUESTS</div>
    <ul class="sidebar-nav" style="flex: none;">
      <li>
        <a href="bookings.php" class="<?= $currentPage === 'bookings.php' ? 'active' : '' ?>">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
            <circle cx="9" cy="7" r="4"/>
            <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
          </svg>
          <span>Student Bookings</span>
        </a>
      </li>
    </ul>

    <!-- Section 3: Consultations (Magkauban ang duha) -->
    <div class="sidebar-section-label">CONSULTATIONS</div>
    <ul class="sidebar-nav" style="flex: none;">
      <li>
        <a href="slots.php" class="<?= $currentPage === 'slots.php' ? 'active' : '' ?>">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="9"/>
            <polyline points="12 7 12 12 15 15"/>
          </svg>
          <span>Consultation Slots</span>
        </a>
      </li>
      <li>
        <a href="notes.php" class="<?= $currentPage === 'notes.php' ? 'active' : '' ?>">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
            <polyline points="14 2 14 8 20 8"/>
            <line x1="16" y1="13" x2="8" y2="13"/>
            <line x1="16" y1="17" x2="8" y2="17"/>
          </svg>
          <span>Consultation Notes</span>
        </a>
      </li>
    </ul>
  </div>

  <!-- Nakabulag nga Sign Out sa pinakaubos -->
  <div class="sidebar-footer">
    <a href="logout.php" class="sidebar-logout-btn">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
        <polyline points="16 17 21 12 16 7"/>
        <line x1="21" y1="12" x2="9" y2="12"/>
      </svg>
      <span>Sign Out</span>
    </a>
  </div>
</aside>