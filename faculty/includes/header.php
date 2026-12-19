<?php
$pageTitle = $pageTitle ?? 'Faculty Portal';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle) ?> — Consultation System</title>
  <link rel="stylesheet" href="../assets/css/sidebar.css?v=3">
</head>
<body>
<div class="topbar-mobile">
  <strong>IT304 Consultation</strong>
  <button id="sidebarToggle" class="hamburger-btn" aria-label="Toggle Menu">&#9776;</button>
</div>
<div id="sidebarOverlay" class="sidebar-overlay"></div>
<div class="layout">
<?php require_once __DIR__ . '/sidebar.php'; ?>
<main class="main-content" style="display:block; width:100%;">