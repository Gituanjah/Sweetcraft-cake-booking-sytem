<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/admin_guard.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
  exit('Database connection failed. Check config.php.');
}

$pageTitle = 'Admin Dashboard';

// Helper for safely displaying database values.
function h($value)
{
  return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Fetch dashboard statistics.
$stats = [
  'Total Orders' => 0,
  'Pending Orders' => 0,
  'In Progress' => 0,
  'Paid Revenue' => 0,
  'Customers' => 0
];

$queries = [
  'Total Orders' => "SELECT COUNT(*) FROM orders",
  'Pending Orders' => "SELECT COUNT(*) FROM orders WHERE status = 'Pending'",
  'In Progress' => "SELECT COUNT(*) FROM orders
        WHERE status IN ('Confirmed', 'Preparing', 'Ready')",
  'Paid Revenue' => "SELECT COALESCE(SUM(amount), 0)
        FROM payments WHERE status = 'Completed'",
  'Customers' => "SELECT COUNT(*) FROM users WHERE role = 'customer'"
];

foreach ($queries as $label => $sql) {
  $result = $conn->query($sql);

  if ($result) {
    $stats[$label] = $result->fetch_row()[0];
  }
}

// Fetch the six most recent bookings.
$recentOrders = [];
$sql = "SELECT o.order_id, o.flavor, o.size, o.price,
               o.pickup_date, o.status, o.created_at,
               u.full_name
        FROM orders o
        INNER JOIN users u ON o.user_id = u.user_id
        ORDER BY o.created_at DESC
        LIMIT 6";

$result = $conn->query($sql);

if ($result) {
  while ($row = $result->fetch_assoc()) {
    $recentOrders[] = $row;
  }
}

// Fetch the next five upcoming pickups.
$upcomingOrders = [];
$sql = "SELECT o.order_id, o.flavor, o.size,
               o.pickup_date, o.status, u.full_name
        FROM orders o
        INNER JOIN users u ON o.user_id = u.user_id
        WHERE o.pickup_date >= CURDATE()
        ORDER BY o.pickup_date ASC
        LIMIT 5";

$result = $conn->query($sql);

if ($result) {
  while ($row = $result->fetch_assoc()) {
    $upcomingOrders[] = $row;
  }
}

$pendingOrders = [];
$sql = "SELECT o.order_id, o.flavor, o.size, o.created_at, u.full_name
        FROM orders o
        INNER JOIN users u ON o.user_id = u.user_id
        WHERE o.status = 'Pending'
        ORDER BY o.created_at ASC
        LIMIT 5";

$result = $conn->query($sql);

if ($result) {
  while ($row = $result->fetch_assoc()) {
    $pendingOrders[] = $row;
  }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= h($pageTitle) ?> | SweetCraft Cakes</title>

  <link rel="stylesheet" href="../index.css">

  <style>
    .admin-dashboard {
      max-width: 1250px;
      margin: 35px auto;
      padding: 20px;
      color: #fff;
    }

    .admin-heading {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 15px;
      margin-bottom: 28px;
    }

    .admin-heading h1 {
      margin: 0 0 8px;
      color: #ffcbd6;
    }

    .admin-heading p,
    .admin-muted {
      color: #c5b5d1;
    }

    .admin-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
    }

    .admin-link {
      display: inline-block;
      padding: 10px 15px;
      border: 1px solid #ff0a85;
      border-radius: 10px;
      color: #fff;
      text-decoration: none;
      background: rgba(255, 10, 133, .12);
    }

    .admin-link:hover {
      background: #960052;
    }

    .admin-stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
      gap: 18px;
      margin-bottom: 28px;
    }

    .admin-card {
      background: linear-gradient(145deg,
          rgba(64, 17, 79, .85),
          rgba(20, 5, 30, .95));
      border: 1px solid rgba(255, 10, 133, .28);
      border-radius: 16px;
      padding: 22px;
      box-shadow: 0 8px 28px rgba(0, 0, 0, .2);
    }

    .admin-stat-label {
      display: block;
      color: #c5b5d1;
      font-size: .9rem;
      margin-bottom: 12px;
    }

    .admin-stat-value {
      display: block;
      font-size: 1.8rem;
      font-weight: 700;
      overflow-wrap: anywhere;
    }

    .admin-section {
      margin-bottom: 25px;
      min-width: 0;
    }

    .admin-section h2 {
      color: #ffcbd6;
      font-size: 1.2rem;
      margin-top: 0;
    }

    .admin-table-wrap {
      overflow-x: auto;
    }

    .admin-table {
      width: 100%;
      border-collapse: collapse;
      min-width: 580px;
    }

    .admin-table th,
    .admin-table td {
      padding: 13px 12px;
      border-bottom: 1px solid rgba(255, 255, 255, .09);
      text-align: left;
    }

    .admin-table th {
      color: #ffcbd6;
      font-size: .85rem;
    }

    .admin-table td {
      color: #f5edf8;
    }

    .admin-status {
      display: inline-block;
      padding: 5px 9px;
      border-radius: 20px;
      background: rgba(255, 10, 133, .15);
      color: #ffcbd6;
      font-size: .8rem;
    }

    .admin-empty {
      text-align: center !important;
      color: #c5b5d1 !important;
      padding: 24px !important;
    }

    @media (max-width: 600px) {
      .admin-dashboard {
        padding: 12px;
        margin-top: 20px;
      }

      .admin-card {
        padding: 17px;
      }

      .admin-stat-value {
        font-size: 1.5rem;
      }
    }
  </style>
</head>

<body>

  <main class="admin-dashboard">

    <header class="admin-heading">
      <div>
        <h1>SweetCraft Dashboard</h1>
        <p>Welcome, <?= h($_SESSION['user_name'] ?? 'Administrator') ?>.</p>
      </div>

      <nav class="admin-actions">
        <a class="admin-link" href="../index.php">View Website</a>
        <a class="admin-link" href="../logout.php">Log Out</a>
      </nav>
    </header>

    <?php if ((int) $stats['Pending Orders'] > 0): ?>
      <section class="notification notification-admin" role="status" aria-live="polite">
        <h2>
          <?= number_format((int) $stats['Pending Orders']) ?>
          pending <?= (int) $stats['Pending Orders'] === 1 ? 'order needs' : 'orders need' ?> attention
        </h2>
        <p>New and unpaid orders are waiting for review.</p>
        <?php if (!empty($pendingOrders)): ?>
          <ul class="notification-list">
            <?php foreach ($pendingOrders as $order): ?>
              <li>
                Order #<?= h($order['order_id']) ?> —
                <?= h($order['full_name']) ?>,
                <?= h($order['flavor']) ?> (<?= h($order['size']) ?>)
              </li>
            <?php endforeach; ?>
          </ul>
          <?php if ((int) $stats['Pending Orders'] > count($pendingOrders)): ?>
            <p style="margin-top: 0.75rem;">
              And <?= number_format((int) $stats['Pending Orders'] - count($pendingOrders)) ?> more pending orders.
            </p>
          <?php endif; ?>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <section class="admin-stats">
      <?php foreach ($stats as $label => $value): ?>
        <article class="admin-card">
          <span class="admin-stat-label"><?= h($label) ?></span>

          <strong class="admin-stat-value">
            <?php if ($label === 'Paid Revenue'): ?>
              KSh <?= number_format((float) $value, 2) ?>
            <?php else: ?>
              <?= number_format((int) $value) ?>
            <?php endif; ?>
          </strong>
        </article>
      <?php endforeach; ?>
    </section>

    <section class="admin-card admin-section">
      <h2>Recent Bookings</h2>

      <div class="admin-table-wrap">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Order</th>
              <th>Customer</th>
              <th>Cake</th>
              <th>Price</th>
              <th>Status</th>
            </tr>
          </thead>

          <tbody>
            <?php if (empty($recentOrders)): ?>
              <tr>
                <td colspan="5" class="admin-empty">
                  No bookings yet.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($recentOrders as $order): ?>
                <tr>
                  <td>#<?= h($order['order_id']) ?></td>
                  <td><?= h($order['full_name']) ?></td>
                  <td>
                    <?= h($order['flavor']) ?>
                    (<?= h($order['size']) ?>)
                  </td>
                  <td>
                    KSh <?= number_format((float) $order['price'], 2) ?>
                  </td>
                  <td>
                    <span class="admin-status">
                      <?= h($order['status']) ?>
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="admin-card admin-section">
      <h2>Upcoming Pickups</h2>

      <div class="admin-table-wrap">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Pickup Date</th>
              <th>Order</th>
              <th>Customer</th>
              <th>Cake</th>
              <th>Status</th>
            </tr>
          </thead>

          <tbody>
            <?php if (empty($upcomingOrders)): ?>
              <tr>
                <td colspan="5" class="admin-empty">
                  No upcoming pickups scheduled.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($upcomingOrders as $order): ?>
                <tr>
                  <td>
                    <?= h(date(
                      'd M Y',
                      strtotime($order['pickup_date'])
                    )) ?>
                  </td>
                  <td>#<?= h($order['order_id']) ?></td>
                  <td><?= h($order['full_name']) ?></td>
                  <td>
                    <?= h($order['flavor']) ?>
                    (<?= h($order['size']) ?>)
                  </td>
                  <td>
                    <span class="admin-status">
                      <?= h($order['status']) ?>
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

  </main>

</body>

</html>