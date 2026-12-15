<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/admin_guard.php';
require_once __DIR__ . '/admin_helpers.php';
require_once __DIR__ . '/admin_layout.php';

$pageTitle = 'Sales, Orders & Payment Reports';

$dateFrom = trim((string) ($_GET['from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['to'] ?? date('Y-m-d')));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
  $dateFrom = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
  $dateTo = date('Y-m-d');
}

// Sales & orders by flavor and size within range
$flavorBreakdown = [];
$stmt = $conn->prepare(
  "SELECT o.flavor, o.size,
          COUNT(o.order_id) AS order_count,
          SUM(CASE WHEN o.status NOT IN ('Rejected', 'Cancelled') THEN o.price ELSE 0 END) AS gross_orders,
          COALESCE(SUM(CASE WHEN p.status = 'Completed' THEN p.amount ELSE 0 END), 0) AS collected_revenue
   FROM orders o
   LEFT JOIN payments p ON p.order_id = o.order_id AND p.status = 'Completed'
   WHERE DATE(o.created_at) BETWEEN ? AND ?
   GROUP BY o.flavor, o.size
   ORDER BY collected_revenue DESC, order_count DESC"
);
if ($stmt) {
  $stmt->bind_param('ss', $dateFrom, $dateTo);
  $stmt->execute();
  $res = $stmt->get_result();
  while ($row = $res->fetch_assoc()) {
    $flavorBreakdown[] = $row;
  }
  $stmt->close();
}

// Payment method breakdown within range
$methodBreakdown = [];
$mStmt = $conn->prepare(
  "SELECT payment_method, status,
          COUNT(*) AS tx_count,
          COALESCE(SUM(amount), 0) AS total_amount
   FROM payments
   WHERE DATE(paid_at) BETWEEN ? AND ?
   GROUP BY payment_method, status
   ORDER BY total_amount DESC"
);
if ($mStmt) {
  $mStmt->bind_param('ss', $dateFrom, $dateTo);
  $mStmt->execute();
  $mRes = $mStmt->get_result();
  while ($row = $mRes->fetch_assoc()) {
    $methodBreakdown[] = $row;
  }
  $mStmt->close();
}

$totalCollected = 0.0;
$totalOrdersInRange = 0;
foreach ($flavorBreakdown as $fb) {
  $totalCollected += (float) $fb['collected_revenue'];
  $totalOrdersInRange += (int) $fb['order_count'];
}

$unreadAlerts = count_admin_unread_notifications($conn);
render_admin_head($pageTitle);
?>
<main class="admin-shell">
  <header class="admin-topbar">
    <div>
      <h1 class="admin-brand-title">Sales, Orders &amp; Payment Reports</h1>
      <p class="admin-subtext">Analyze revenue by flavor, size, and payment method, or download full CSV exports.</p>
    </div>
    <div class="admin-inline-form">
      <a class="admin-btn" href="download_report.php?type=orders">Orders CSV</a>
      <a class="admin-btn" href="download_report.php?type=payments">Payments CSV</a>
      <a class="admin-btn" href="download_report.php?type=customers">Customers CSV</a>
    </div>
  </header>

  <?php render_admin_nav('reports.php', $unreadAlerts); ?>

  <section class="admin-card">
    <form method="GET" action="reports.php" class="admin-form-grid" style="margin-bottom:0;">
      <div class="admin-field">
        <label for="rep_from">From Date</label>
        <input id="rep_from" type="date" name="from" value="<?= h($dateFrom) ?>">
      </div>
      <div class="admin-field">
        <label for="rep_to">To Date</label>
        <input id="rep_to" type="date" name="to" value="<?= h($dateTo) ?>">
      </div>
      <div class="admin-field" style="display:flex;align-items:flex-end;gap:8px;">
        <button type="submit" class="admin-btn">Run Report</button>
        <button type="button" onclick="window.print()" class="admin-btn admin-btn-secondary">Print View</button>
      </div>
    </form>
  </section>

  <section class="admin-stats">
    <article class="admin-card" style="margin-bottom:0;">
      <span class="admin-stat-label">Orders in Period</span>
      <strong class="admin-stat-value"><?= (int) $totalOrdersInRange ?></strong>
    </article>
    <article class="admin-card" style="margin-bottom:0;">
      <span class="admin-stat-label">Collected Revenue in Period</span>
      <strong class="admin-stat-value"><?= h(format_ksh($totalCollected)) ?></strong>
    </article>
  </section>

  <section class="admin-card">
    <h2>Sales &amp; Orders by Flavor and Size</h2>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Flavor</th>
            <th>Size</th>
            <th>Orders</th>
            <th>Active Order Value</th>
            <th>Completed Payment Revenue</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($flavorBreakdown)): ?>
            <tr>
              <td colspan="5" class="admin-empty">No orders found in this date range.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($flavorBreakdown as $row): ?>
              <tr>
                <td><strong><?= h($row['flavor']) ?></strong></td>
                <td><?= h($row['size']) ?></td>
                <td><?= (int) $row['order_count'] ?></td>
                <td><?= h(format_ksh($row['gross_orders'])) ?></td>
                <td><strong><?= h(format_ksh($row['collected_revenue'])) ?></strong></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="admin-card">
    <h2>Payments Breakdown by Method</h2>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Payment Method</th>
            <th>Status</th>
            <th>Transactions</th>
            <th>Total Amount</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($methodBreakdown)): ?>
            <tr>
              <td colspan="4" class="admin-empty">No payment records in this date range.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($methodBreakdown as $m): ?>
              <tr>
                <td><?= h($m['payment_method']) ?></td>
                <td><span
                    class="admin-pill <?= $m['status'] === 'Completed' ? 'pill-paid' : 'pill-unpaid' ?>"><?= h($m['status']) ?></span>
                </td>
                <td><?= (int) $m['tx_count'] ?></td>
                <td><?= h(format_ksh($m['total_amount'])) ?></td>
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