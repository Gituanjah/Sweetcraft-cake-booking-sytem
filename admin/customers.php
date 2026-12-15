<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/admin_guard.php';
require_once __DIR__ . '/admin_helpers.php';
require_once __DIR__ . '/admin_layout.php';

$pageTitle = 'Customers & Order Histories';
$search = trim((string) ($_GET['q'] ?? ''));
$selectedCustomerId = filter_input(INPUT_GET, 'customer_id', FILTER_VALIDATE_INT);

$sql = "SELECT u.user_id, u.full_name, u.email, u.phone, u.is_verified, u.created_at,
               COUNT(o.order_id) AS total_orders,
               COALESCE(SUM(CASE WHEN o.status NOT IN ('Rejected', 'Cancelled') THEN o.price ELSE 0 END), 0) AS total_booked,
               COALESCE(SUM(CASE WHEN p.status = 'Completed' THEN p.amount ELSE 0 END), 0) AS total_paid
        FROM users u
        LEFT JOIN orders o ON o.user_id = u.user_id
        LEFT JOIN payments p ON p.order_id = o.order_id AND p.status = 'Completed'
        WHERE u.role = 'customer'";

$params = [];
$types = '';

if ($search !== '') {
  $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
  $like = '%' . $search . '%';
  $params[] = $like;
  $params[] = $like;
  $params[] = $like;
  $types .= 'sss';
}

$sql .= " GROUP BY u.user_id ORDER BY u.created_at DESC";

$customers = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
  if ($types !== '') {
    $stmt->bind_param($types, ...$params);
  }
  $stmt->execute();
  $res = $stmt->get_result();
  while ($row = $res->fetch_assoc()) {
    $customers[] = $row;
  }
  $stmt->close();
}

$selectedCustomer = null;
$customerOrders = [];
if ($selectedCustomerId && $selectedCustomerId > 0) {
  $cStmt = $conn->prepare("SELECT user_id, full_name, email, phone, created_at FROM users WHERE user_id = ? AND role = 'customer'");
  $cStmt->bind_param('i', $selectedCustomerId);
  $cStmt->execute();
  $selectedCustomer = $cStmt->get_result()->fetch_assoc();
  $cStmt->close();

  if ($selectedCustomer) {
    $oStmt = $conn->prepare(
      "SELECT o.order_id, o.flavor, o.size, o.custom_message, o.price, o.pickup_date, o.status, o.created_at,
              COALESCE(p.status, 'Unpaid') AS payment_status, p.transaction_reference
       FROM orders o
       LEFT JOIN payments p ON p.order_id = o.order_id AND p.status = 'Completed'
       WHERE o.user_id = ?
       ORDER BY o.created_at DESC"
    );
    $oStmt->bind_param('i', $selectedCustomerId);
    $oStmt->execute();
    $oRes = $oStmt->get_result();
    while ($oRow = $oRes->fetch_assoc()) {
      $customerOrders[] = $oRow;
    }
    $oStmt->close();
  }
}

$unreadAlerts = count_admin_unread_notifications($conn);
render_admin_head($pageTitle);
?>
<main class="admin-shell">
  <header class="admin-topbar">
    <div>
      <h1 class="admin-brand-title">Customers &amp; Order Histories</h1>
      <p class="admin-subtext">View registered customers, order counts, spend totals, and individual order history.</p>
    </div>
    <a class="admin-btn admin-btn-success" href="download_report.php?type=customers&amp;format=xlsx">Export All
      Customers Excel</a>
  </header>

  <?php render_admin_nav('customers.php', $unreadAlerts); ?>

  <section class="admin-card">
    <form method="GET" action="customers.php" class="admin-inline-form">
      <input type="text" name="q" value="<?= h($search) ?>" placeholder="Search customer name, email, or phone..."
        style="padding:9px 12px;border-radius:8px;background:#1a0626;color:#fff;border:1px solid rgba(255,255,255,.22);min-width:260px;">
      <button type="submit" class="admin-btn">Search</button>
      <a href="customers.php" class="admin-btn admin-btn-secondary">Reset</a>
    </form>
  </section>

  <?php if ($selectedCustomer): ?>
    <section class="admin-card">
      <div
        style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
        <h2>Order History — <?= h($selectedCustomer['full_name']) ?></h2>
        <div class="admin-inline-form">
          <a href="download_report.php?type=customer&amp;customer_id=<?= (int) $selectedCustomer['user_id'] ?>"
            class="admin-btn admin-btn-success admin-btn-sm">Download Excel</a>
          <a href="customers.php" class="admin-btn admin-btn-secondary admin-btn-sm">Close History</a>
        </div>
      </div>
      <p class="admin-section-intro">
        Email: <?= h($selectedCustomer['email']) ?> · Phone: <?= h($selectedCustomer['phone']) ?> · Joined:
        <?= h(format_date_display($selectedCustomer['created_at'])) ?>
      </p>
      <div class="admin-table-wrap">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Order</th>
              <th>Cake</th>
              <th>Price</th>
              <th>Pickup Date</th>
              <th>Status</th>
              <th>Payment</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($customerOrders)): ?>
              <tr>
                <td colspan="6" class="admin-empty">This customer has no orders yet.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($customerOrders as $co): ?>
                <tr>
                  <td>#<?= (int) $co['order_id'] ?></td>
                  <td><?= h($co['flavor']) ?> (<?= h($co['size']) ?>)</td>
                  <td><?= h(format_ksh($co['price'])) ?></td>
                  <td><?= h(format_date_display($co['pickup_date'])) ?></td>
                  <td><span class="admin-pill"><?= h($co['status']) ?></span></td>
                  <td>
                    <?= h($co['payment_status']) ?>
                    <?= !empty($co['transaction_reference']) ? ' · ' . h($co['transaction_reference']) : '' ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>

  <section class="admin-card">
    <h2>Customer Directory (<?= count($customers) ?>)</h2>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Customer</th>
            <th>Contact</th>
            <th>Orders</th>
            <th>Total Paid</th>
            <th>Joined</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($customers)): ?>
            <tr>
              <td colspan="7" class="admin-empty">No customers found.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($customers as $c): ?>
              <tr>
                <td>#<?= (int) $c['user_id'] ?></td>
                <td><strong><?= h($c['full_name']) ?></strong></td>
                <td>
                  <?= h($c['email']) ?><br>
                  <span class="admin-muted" style="font-size:.82rem;"><?= h($c['phone']) ?></span>
                </td>
                <td><?= (int) $c['total_orders'] ?></td>
                <td><?= h(format_ksh($c['total_paid'])) ?></td>
                <td><?= h(format_date_display($c['created_at'])) ?></td>
                <td>
                  <div class="admin-inline-form">
                    <a class="admin-btn admin-btn-sm"
                      href="customers.php?customer_id=<?= (int) $c['user_id'] ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>">
                      View Orders
                    </a>
                    <a class="admin-btn admin-btn-success admin-btn-sm"
                      href="download_report.php?type=customer&amp;customer_id=<?= (int) $c['user_id'] ?>">
                      Excel Report
                    </a>
                  </div>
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