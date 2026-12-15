<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/admin_guard.php';
require_once __DIR__ . '/admin_helpers.php';
require_once __DIR__ . '/admin_layout.php';

$pageTitle = 'Payments & Transactions';
$methodFilter = trim((string) ($_GET['method'] ?? 'All'));
$statusFilter = trim((string) ($_GET['status'] ?? 'All'));
$searchRef = trim((string) ($_GET['q'] ?? ''));

$summary = [
  'completed_total' => 0.0,
  'completed_count' => 0,
  'pending_total' => 0.0,
  'pending_count' => 0,
];

$sumRes = $conn->query(
  "SELECT status, COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total
   FROM payments
   GROUP BY status"
);
if ($sumRes) {
  while ($s = $sumRes->fetch_assoc()) {
    if ($s['status'] === 'Completed') {
      $summary['completed_count'] = (int) $s['cnt'];
      $summary['completed_total'] = (float) $s['total'];
    } elseif ($s['status'] === 'Pending') {
      $summary['pending_count'] = (int) $s['cnt'];
      $summary['pending_total'] = (float) $s['total'];
    }
  }
}

$sql = "SELECT p.payment_id, p.order_id, p.amount, p.payment_method, p.transaction_reference,
               p.status AS payment_status, p.paid_at,
               o.flavor, o.size, o.status AS order_status,
               u.full_name, u.email
        FROM payments p
        INNER JOIN orders o ON o.order_id = p.order_id
        INNER JOIN users u ON u.user_id = o.user_id
        WHERE 1=1";

$params = [];
$types = '';

if ($methodFilter !== '' && $methodFilter !== 'All') {
  $sql .= " AND p.payment_method = ?";
  $params[] = $methodFilter;
  $types .= 's';
}

if ($statusFilter !== '' && $statusFilter !== 'All') {
  $sql .= " AND p.status = ?";
  $params[] = $statusFilter;
  $types .= 's';
}

if ($searchRef !== '') {
  $sql .= " AND (p.transaction_reference LIKE ? OR u.full_name LIKE ? OR CAST(p.order_id AS CHAR) LIKE ?)";
  $like = '%' . $searchRef . '%';
  $params[] = $like;
  $params[] = $like;
  $params[] = $like;
  $types .= 'sss';
}

$sql .= " ORDER BY p.paid_at DESC";

$payments = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
  if ($types !== '') {
    $stmt->bind_param($types, ...$params);
  }
  $stmt->execute();
  $res = $stmt->get_result();
  while ($row = $res->fetch_assoc()) {
    $payments[] = $row;
  }
  $stmt->close();
}

$unreadAlerts = count_admin_unread_notifications($conn);
render_admin_head($pageTitle);
?>
<main class="admin-shell">
  <header class="admin-topbar">
    <div>
      <h1 class="admin-brand-title">Payments &amp; Transactions</h1>
      <p class="admin-subtext">Inspect transaction references, payment methods, and linked order statuses.</p>
    </div>
    <a class="admin-btn" href="download_report.php?type=payments">Export Payments CSV</a>
  </header>

  <?php render_admin_nav('payments.php', $unreadAlerts); ?>

  <section class="admin-stats">
    <article class="admin-card" style="margin-bottom:0;">
      <span class="admin-stat-label">Completed Revenue</span>
      <strong class="admin-stat-value"><?= h(format_ksh($summary['completed_total'])) ?></strong>
    </article>
    <article class="admin-card" style="margin-bottom:0;">
      <span class="admin-stat-label">Completed Transactions</span>
      <strong class="admin-stat-value"><?= (int) $summary['completed_count'] ?></strong>
    </article>
    <article class="admin-card" style="margin-bottom:0;">
      <span class="admin-stat-label">Pending Payments</span>
      <strong class="admin-stat-value"><?= (int) $summary['pending_count'] ?>
        (<?= h(format_ksh($summary['pending_total'])) ?>)</strong>
    </article>
  </section>

  <section class="admin-card">
    <form method="GET" action="payments.php" class="admin-form-grid" style="margin-bottom:0;">
      <div class="admin-field">
        <label for="pay_method">Payment Method</label>
        <select id="pay_method" name="method">
          <option value="All" <?= $methodFilter === 'All' ? 'selected' : '' ?>>All Methods</option>
          <option value="M-Pesa" <?= $methodFilter === 'M-Pesa' ? 'selected' : '' ?>>M-Pesa</option>
          <option value="Credit/Debit Card" <?= $methodFilter === 'Credit/Debit Card' ? 'selected' : '' ?>>Credit/Debit
            Card</option>
        </select>
      </div>
      <div class="admin-field">
        <label for="pay_status">Status</label>
        <select id="pay_status" name="status">
          <option value="All" <?= $statusFilter === 'All' ? 'selected' : '' ?>>All Statuses</option>
          <option value="Completed" <?= $statusFilter === 'Completed' ? 'selected' : '' ?>>Completed</option>
          <option value="Pending" <?= $statusFilter === 'Pending' ? 'selected' : '' ?>>Pending</option>
        </select>
      </div>
      <div class="admin-field">
        <label for="pay_q">Search Reference / Customer / Order</label>
        <input id="pay_q" type="text" name="q" value="<?= h($searchRef) ?>" placeholder="e.g. Q2B47355FK">
      </div>
      <div class="admin-field" style="display:flex;align-items:flex-end;gap:8px;">
        <button type="submit" class="admin-btn">Filter</button>
        <a href="payments.php" class="admin-btn admin-btn-secondary">Reset</a>
      </div>
    </form>
  </section>

  <section class="admin-card">
    <h2>Transaction Log (<?= count($payments) ?>)</h2>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Payment ID</th>
            <th>Order</th>
            <th>Customer</th>
            <th>Amount</th>
            <th>Method</th>
            <th>Reference</th>
            <th>Status</th>
            <th>Paid At</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($payments)): ?>
            <tr>
              <td colspan="8" class="admin-empty">No payments match the selected filters.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($payments as $p): ?>
              <tr>
                <td>#<?= (int) $p['payment_id'] ?></td>
                <td>#<?= (int) $p['order_id'] ?> <span class="admin-muted">(<?= h($p['order_status']) ?>)</span></td>
                <td><?= h($p['full_name']) ?></td>
                <td><?= h(format_ksh($p['amount'])) ?></td>
                <td><?= h($p['payment_method']) ?></td>
                <td><code><?= h($p['transaction_reference']) ?></code></td>
                <td>
                  <span class="admin-pill <?= $p['payment_status'] === 'Completed' ? 'pill-paid' : 'pill-unpaid' ?>">
                    <?= h($p['payment_status']) ?>
                  </span>
                </td>
                <td><?= h(format_datetime_display($p['paid_at'])) ?></td>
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