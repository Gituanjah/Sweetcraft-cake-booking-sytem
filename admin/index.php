<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/admin_guard.php';
require_once __DIR__ . '/admin_helpers.php';
require_once __DIR__ . '/admin_layout.php';

$pageTitle = 'Admin Dashboard';
$csrfKey = 'admin_dashboard_csrf';
$csrfToken = ensure_csrf_token($csrfKey);

$actionMessage = '';
$actionType = 'success';

// Confirm an order only when it is still Pending and has a Completed payment.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_paid_order'])) {
  $postedToken = $_POST['csrf_token'] ?? '';
  $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);

  if (!verify_csrf_token($postedToken, $csrfKey)) {
    $actionMessage = 'Security check failed. Please refresh the page and try again.';
    $actionType = 'error';
  } elseif (!$orderId || $orderId < 1) {
    $actionMessage = 'Invalid order selected.';
    $actionType = 'error';
  } else {
    try {
      $conn->begin_transaction();

      $checkSql = "SELECT o.order_id, o.user_id,
                          EXISTS (
                            SELECT 1 FROM payments p
                            WHERE p.order_id = o.order_id
                              AND p.status = 'Completed'
                          ) AS is_paid
                   FROM orders o
                   WHERE o.order_id = ?
                     AND o.status = 'Pending'
                   FOR UPDATE";

      $checkStmt = $conn->prepare($checkSql);
      if (!$checkStmt) {
        throw new Exception('Could not prepare order verification query.');
      }

      $checkStmt->bind_param('i', $orderId);
      $checkStmt->execute();
      $orderCheck = $checkStmt->get_result()->fetch_assoc();
      $checkStmt->close();

      if (!$orderCheck) {
        $conn->rollback();
        $actionMessage = 'This order is no longer pending or could not be found.';
        $actionType = 'error';
      } elseif ((int) $orderCheck['is_paid'] !== 1) {
        $conn->rollback();
        $actionMessage = 'This order cannot be confirmed because its payment is not completed.';
        $actionType = 'error';
      } else {
        $updateStmt = $conn->prepare(
          "UPDATE orders SET status = 'Confirmed' WHERE order_id = ? AND status = 'Pending'"
        );
        if (!$updateStmt) {
          throw new Exception('Could not prepare order update.');
        }

        $updateStmt->bind_param('i', $orderId);
        $updateStmt->execute();
        $updated = $updateStmt->affected_rows;
        $updateStmt->close();

        if ($updated === 1) {
          log_order_notification(
            $conn,
            $orderId,
            (int) $orderCheck['user_id'],
            'Confirmed',
            'Order #' . $orderId . ' has been confirmed by admin.',
            'customer'
          );
          $conn->commit();
          $actionMessage = 'Order #' . $orderId . ' has been confirmed successfully.';
        } else {
          $conn->rollback();
          $actionMessage = 'The order was not changed. Please refresh and check its current status.';
          $actionType = 'error';
        }
      }
    } catch (Throwable $e) {
      $conn->rollback();
      error_log('SweetCraft order confirmation error: ' . $e->getMessage());
      $actionMessage = 'The order could not be confirmed due to a database error.';
      $actionType = 'error';
    }
  }

  $csrfToken = rotate_csrf_token($csrfKey);
}

$stats = [
  'Total Orders' => 0,
  'Pending Orders' => 0,
  'In Progress' => 0,
  'Paid Revenue' => 0,
  'Customers' => 0,
  'Active Cakes' => 0,
];

$queries = [
  'Total Orders' => "SELECT COUNT(*) FROM orders",
  'Pending Orders' => "SELECT COUNT(*) FROM orders WHERE status = 'Pending'",
  'In Progress' => "SELECT COUNT(*) FROM orders WHERE status IN ('Confirmed', 'Preparing', 'Ready')",
  'Paid Revenue' => "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'Completed'",
  'Customers' => "SELECT COUNT(*) FROM users WHERE role = 'customer'",
];

foreach ($queries as $label => $sql) {
  $res = $conn->query($sql);
  if ($res) {
    $stats[$label] = $res->fetch_row()[0];
  }
}

$cakeCountRes = $conn->query("SELECT COUNT(*) FROM cakes WHERE is_active = 1");
if ($cakeCountRes) {
  $stats['Active Cakes'] = $cakeCountRes->fetch_row()[0];
}

$recentOrders = [];
$res = $conn->query(
  "SELECT o.order_id, o.flavor, o.size, o.price, o.pickup_date, o.status, o.created_at, u.full_name
   FROM orders o
   INNER JOIN users u ON o.user_id = u.user_id
   ORDER BY o.created_at DESC
   LIMIT 6"
);
if ($res) {
  while ($row = $res->fetch_assoc()) {
    $recentOrders[] = $row;
  }
}

$upcomingOrders = [];
$res = $conn->query(
  "SELECT o.order_id, o.flavor, o.size, o.pickup_date, o.status, u.full_name
   FROM orders o
   INNER JOIN users u ON o.user_id = u.user_id
   WHERE o.pickup_date >= CURDATE()
   ORDER BY o.pickup_date ASC
   LIMIT 5"
);
if ($res) {
  while ($row = $res->fetch_assoc()) {
    $upcomingOrders[] = $row;
  }
}

$pendingOrders = [];
$res = $conn->query(
  "SELECT o.order_id, o.flavor, o.size, o.price, o.pickup_date, o.created_at, u.full_name,
          CASE WHEN EXISTS (
            SELECT 1 FROM payments p
            WHERE p.order_id = o.order_id AND p.status = 'Completed'
          ) THEN 'Paid' ELSE 'Awaiting Payment' END AS payment_status
   FROM orders o
   INNER JOIN users u ON o.user_id = u.user_id
   WHERE o.status = 'Pending'
   ORDER BY o.created_at ASC"
);
if ($res) {
  while ($row = $res->fetch_assoc()) {
    $pendingOrders[] = $row;
  }
}

$unreadAlerts = count_admin_unread_notifications($conn);

render_admin_head($pageTitle);
?>
<main class="admin-shell">
  <header class="admin-topbar">
    <div>
      <h1 class="admin-brand-title">SweetCraft Dashboard</h1>
      <p class="admin-subtext">Welcome, <?= h($_SESSION['user_name'] ?? 'Administrator') ?>.</p>
    </div>
    <div class="admin-inline-form">
      <a class="admin-btn" href="orders.php">Manage Orders</a>
      <a class="admin-btn admin-btn-secondary" href="cakes.php">Manage Cakes &amp; Sizes</a>
      <a class="admin-btn admin-btn-secondary" href="reports.php">Reports &amp; CSV</a>
    </div>
  </header>

  <?php render_admin_nav('index.php', $unreadAlerts); ?>

  <?php if ($actionMessage !== ''): ?>
    <div class="admin-alert <?= $actionType === 'error' ? 'error' : '' ?>" role="status" aria-live="polite">
      <?= h($actionMessage) ?>
    </div>
  <?php endif; ?>

  <?php if ((int) $stats['Pending Orders'] > 0): ?>
    <section class="admin-card" role="status" aria-live="polite">
      <h2>
        <?= number_format((int) $stats['Pending Orders']) ?>
        pending <?= (int) $stats['Pending Orders'] === 1 ? 'order needs' : 'orders need' ?> attention
      </h2>
      <p class="admin-subtext">Review payment status below or open <a href="orders.php" style="color:#ffcbd6;">Orders</a>
        for full status &amp; rejection controls.</p>
    </section>
  <?php endif; ?>

  <section class="admin-stats">
    <?php foreach ($stats as $label => $value): ?>
      <article class="admin-card" style="margin-bottom:0;">
        <span class="admin-stat-label"><?= h($label) ?></span>
        <strong class="admin-stat-value">
          <?= $label === 'Paid Revenue' ? h(format_ksh($value)) : number_format((int) $value) ?>
        </strong>
      </article>
    <?php endforeach; ?>
  </section>

  <section class="admin-card">
    <h2>Pending Orders</h2>
    <p class="admin-section-intro">Only orders with a completed payment can be confirmed. Unpaid orders remain pending.
    </p>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Order</th>
            <th>Customer</th>
            <th>Cake</th>
            <th>Price</th>
            <th>Pickup Date</th>
            <th>Payment</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($pendingOrders)): ?>
            <tr>
              <td colspan="7" class="admin-empty">There are no pending orders. All caught up!</td>
            </tr>
          <?php else: ?>
            <?php foreach ($pendingOrders as $order): ?>
              <tr>
                <td>#<?= (int) $order['order_id'] ?></td>
                <td><?= h($order['full_name']) ?></td>
                <td><?= h($order['flavor']) ?> (<?= h($order['size']) ?>)</td>
                <td><?= h(format_ksh($order['price'])) ?></td>
                <td><?= h(format_date_display($order['pickup_date'])) ?></td>
                <td>
                  <?php if ($order['payment_status'] === 'Paid'): ?>
                    <span class="admin-pill pill-paid">Paid</span>
                  <?php else: ?>
                    <span class="admin-pill pill-unpaid">Awaiting Payment</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($order['payment_status'] === 'Paid'): ?>
                    <form method="POST" action="index.php" class="admin-inline-form"
                      onsubmit="return confirm('Confirm order #<?= (int) $order['order_id'] ?>?');">
                      <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                      <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
                      <button type="submit" name="confirm_paid_order" class="admin-btn admin-btn-success admin-btn-sm">Confirm
                        Order</button>
                    </form>
                  <?php else: ?>
                    <span class="admin-muted">Awaiting payment</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="admin-card">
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
              <td colspan="5" class="admin-empty">No bookings yet.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($recentOrders as $order): ?>
              <tr>
                <td>#<?= (int) $order['order_id'] ?></td>
                <td><?= h($order['full_name']) ?></td>
                <td><?= h($order['flavor']) ?> (<?= h($order['size']) ?>)</td>
                <td><?= h(format_ksh($order['price'])) ?></td>
                <td><span class="admin-pill"><?= h($order['status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="admin-card">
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
              <td colspan="5" class="admin-empty">No upcoming pickups scheduled.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($upcomingOrders as $order): ?>
              <tr>
                <td><?= h(format_date_display($order['pickup_date'])) ?></td>
                <td>#<?= (int) $order['order_id'] ?></td>
                <td><?= h($order['full_name']) ?></td>
                <td><?= h($order['flavor']) ?> (<?= h($order['size']) ?>)</td>
                <td><span class="admin-pill"><?= h($order['status']) ?></span></td>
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