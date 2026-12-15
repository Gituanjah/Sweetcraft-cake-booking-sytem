<?php
declare(strict_types=1);

function render_admin_head(string $pageTitle): void
{
  ?>
  <!DOCTYPE html>
  <html lang="en">

  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle) ?> | SweetCraft Cakes Admin</title>
    <link rel="stylesheet" href="../index.css">
    <style>
      :root {
        --bg-card: linear-gradient(145deg, rgba(64, 17, 79, .88), rgba(20, 5, 30, .96));
        --border-pink: rgba(255, 10, 133, .32);
        --text-soft: #c5b5d1;
        --text-rose: #ffcbd6;
      }

      * {
        box-sizing: border-box;
      }

      .admin-shell {
        max-width: 1320px;
        margin: 28px auto 48px;
        padding: 0 18px;
        color: #fff;
      }

      .admin-topbar {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        flex-wrap: wrap;
        gap: 16px;
        margin-bottom: 22px;
        padding-bottom: 16px;
        border-bottom: 1px solid rgba(255, 255, 255, .1);
      }

      .admin-brand-title {
        margin: 0 0 6px;
        color: var(--text-rose);
        font-size: 1.75rem;
      }

      .admin-subtext,
      .admin-muted {
        color: var(--text-soft);
        margin: 0;
      }

      .admin-nav {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 22px;
      }

      .admin-nav-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 9px 14px;
        border: 1px solid var(--border-pink);
        border-radius: 10px;
        color: #fff;
        text-decoration: none;
        background: rgba(255, 10, 133, .1);
        font-size: .92rem;
        transition: background .15s ease, border-color .15s ease;
      }

      .admin-nav-link:hover,
      .admin-nav-link.active {
        background: #960052;
        border-color: #ff0a85;
      }

      .admin-nav-link.logout {
        border-color: rgba(248, 113, 113, .45);
        background: rgba(248, 113, 113, .12);
      }

      .admin-nav-link.logout:hover {
        background: rgba(220, 38, 38, .45);
      }

      .admin-badge-count {
        background: #ff0a85;
        color: #fff;
        font-size: .75rem;
        font-weight: 700;
        padding: 2px 7px;
        border-radius: 999px;
      }

      .admin-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
        gap: 16px;
        margin-bottom: 24px;
      }

      .admin-card {
        background: var(--bg-card);
        border: 1px solid var(--border-pink);
        border-radius: 16px;
        padding: 20px;
        box-shadow: 0 8px 28px rgba(0, 0, 0, .25);
        margin-bottom: 22px;
      }

      .admin-stat-label {
        display: block;
        color: var(--text-soft);
        font-size: .88rem;
        margin-bottom: 10px;
      }

      .admin-stat-value {
        display: block;
        font-size: 1.65rem;
        font-weight: 700;
        overflow-wrap: anywhere;
      }

      .admin-card h2,
      .admin-card h3 {
        color: var(--text-rose);
        margin-top: 0;
      }

      .admin-section-intro {
        color: var(--text-soft);
        margin: -4px 0 16px;
        font-size: .92rem;
      }

      .admin-table-wrap {
        overflow-x: auto;
      }

      .admin-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 640px;
      }

      .admin-table th,
      .admin-table td {
        padding: 12px 11px;
        border-bottom: 1px solid rgba(255, 255, 255, .09);
        text-align: left;
        vertical-align: middle;
      }

      .admin-table th {
        color: var(--text-rose);
        font-size: .84rem;
        white-space: nowrap;
      }

      .admin-table td {
        color: #f5edf8;
        font-size: .92rem;
      }

      .admin-pill {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: .78rem;
        font-weight: 600;
        white-space: nowrap;
        background: rgba(255, 10, 133, .16);
        color: var(--text-rose);
      }

      .pill-paid,
      .pill-confirmed,
      .pill-completed,
      .pill-active {
        background: rgba(16, 185, 129, .18);
        color: #6ee7b7;
      }

      .pill-unpaid,
      .pill-pending {
        background: rgba(245, 158, 11, .18);
        color: #fcd34d;
      }

      .pill-progress {
        background: rgba(59, 130, 246, .2);
        color: #93c5fd;
      }

      .pill-rejected,
      .pill-cancelled,
      .pill-inactive {
        background: rgba(248, 113, 113, .18);
        color: #fca5a5;
      }

      .admin-btn {
        display: inline-block;
        padding: 8px 13px;
        border: 0;
        border-radius: 8px;
        background: linear-gradient(90deg, #960052, #ff0a85);
        color: #fff;
        font-weight: 600;
        font-size: .86rem;
        text-decoration: none;
        cursor: pointer;
        white-space: nowrap;
      }

      .admin-btn:hover {
        filter: brightness(1.1);
      }

      .admin-btn-success {
        background: linear-gradient(90deg, #047857, #10b981);
      }

      .admin-btn-danger {
        background: linear-gradient(90deg, #991b1b, #ef4444);
      }

      .admin-btn-secondary {
        background: rgba(255, 255, 255, .12);
        border: 1px solid rgba(255, 255, 255, .22);
      }

      .admin-btn-sm {
        padding: 6px 10px;
        font-size: .8rem;
      }

      .admin-alert {
        padding: 13px 16px;
        margin-bottom: 18px;
        border-radius: 10px;
        border: 1px solid rgba(16, 185, 129, .35);
        background: rgba(16, 185, 129, .14);
        color: #6ee7b7;
      }

      .admin-alert.error {
        border-color: rgba(248, 113, 113, .4);
        background: rgba(248, 113, 113, .14);
        color: #fca5a5;
      }

      .admin-form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 14px;
        margin-bottom: 14px;
      }

      .admin-field label {
        display: block;
        margin-bottom: 6px;
        color: var(--text-rose);
        font-size: .86rem;
      }

      .admin-field input[type="text"],
      .admin-field input[type="number"],
      .admin-field input[type="date"],
      .admin-field input[type="file"],
      .admin-field select,
      .admin-field textarea {
        width: 100%;
        padding: 9px 11px;
        border-radius: 8px;
        border: 1px solid rgba(255, 255, 255, .2);
        background: rgba(16, 4, 24, .85);
        color: #fff;
        font-size: .9rem;
      }

      .admin-field textarea {
        min-height: 70px;
        resize: vertical;
      }

      .admin-inline-form {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
      }

      .admin-thumb {
        width: 54px;
        height: 54px;
        object-fit: cover;
        border-radius: 8px;
        border: 1px solid rgba(255, 255, 255, .18);
      }

      .admin-empty {
        text-align: center !important;
        color: var(--text-soft) !important;
        padding: 24px !important;
      }

      .admin-btn:focus-visible,
      .admin-nav-link:focus-visible,
      input:focus-visible,
      select:focus-visible,
      textarea:focus-visible {
        outline: 2px solid #fff;
        outline-offset: 2px;
      }
    </style>
  </head>

  <body>
    <?php
}

function render_admin_nav(string $activePage, int $unreadAlerts = 0): void
{
  $items = [
    'index.php' => 'Dashboard',
    'orders.php' => 'Orders',
    'cakes.php' => 'Cakes & Sizes',
    'customers.php' => 'Customers',
    'payments.php' => 'Payments',
    'reports.php' => 'Reports',
    'notifications.php' => 'Notifications',
  ];
  ?>
    <nav class="admin-nav" aria-label="Admin Navigation">
      <?php foreach ($items as $file => $label): ?>
        <?php $isActive = ($activePage === $file); ?>
        <a class="admin-nav-link <?= $isActive ? 'active' : '' ?>" href="<?= h($file) ?>">
          <?= h($label) ?>
          <?php if ($file === 'notifications.php' && $unreadAlerts > 0): ?>
            <span class="admin-badge-count"><?= (int) $unreadAlerts ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
      <a class="admin-nav-link" href="../index.php" target="_blank" rel="noopener">Customer Site</a>
      <a class="admin-nav-link logout" href="../logout.php">Log Out</a>
    </nav>
    <?php
}

function count_admin_unread_notifications(mysqli $conn): int
{
  $hasRoleCol = false;
  $res = $conn->query("SHOW COLUMNS FROM order_notifications LIKE 'target_role'");
  if ($res && $res->num_rows > 0) {
    $hasRoleCol = true;
  }

  $sql = $hasRoleCol
    ? "SELECT COUNT(*) FROM order_notifications WHERE read_at IS NULL AND target_role = 'admin'"
    : "SELECT COUNT(*) FROM order_notifications WHERE read_at IS NULL";

  $q = $conn->query($sql);
  return $q ? (int) $q->fetch_row()[0] : 0;
}