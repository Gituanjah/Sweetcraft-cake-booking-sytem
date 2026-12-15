<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/admin_guard.php';
require_once __DIR__ . '/admin_helpers.php';
require_once __DIR__ . '/admin_layout.php';

$pageTitle = 'Orders Management';
$csrfKey = 'admin_orders_csrf';
$csrfToken = ensure_csrf_token($csrfKey);

$allowedStatuses = ['Pending', 'Confirmed', 'Preparing', 'Ready', 'Completed', 'Rejected', 'Cancelled'];
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order'])) {
  $postedToken = $_POST['csrf_token'] ?? '';
  $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
  $newStatus = trim((string) ($_POST['status'] ?? ''));
  $adminNotes = trim((string) ($_POST['admin_notes'] ?? ''));

  if (!verify_csrf_token($postedToken, $csrfKey)) {
    $message = 'Invalid security token. Please refresh and try again.';
    $messageType = 'error';
  } elseif (!$orderId || $orderId < 1) {
    $message = 'Invalid order ID.';
    $messageType = 'error';
  } elseif (!in_array($newStatus, $allowedStatuses, true)) {
    $message = 'Invalid order status selected.';
    $messageType = 'error';
  } else {
    try {
      $conn->begin_transaction();

      $sel = $conn->prepare("SELECT order_id, user_id, status FROM orders WHERE order_id = ? FOR UPDATE");
      $sel->bind_param('i', $orderId);
      $sel->execute();
      $current = $sel->get_result()->fetch_assoc();
      $sel->close();

      if (!$current) {
        $conn->rollback();
        $message = 'Order #' . $orderId . ' was not found.';
        $messageType = 'error';
      } else {
        $requiresPaid = in_array($newStatus, ['Confirmed', 'Preparing', 'Ready', 'Completed'], true);
        if ($requiresPaid && !order_has_completed_payment($conn, $orderId)) {
          $conn->rollback();
          $message = 'Order #' . $orderId . ' cannot move to "' . $newStatus . '" until a Completed payment is recorded.';
          $messageType = 'error';
        } else {
          $hasNotesCol = false;
          $colCheck = $conn->query("SHOW COLUMNS FROM orders LIKE 'admin_notes'");
          if ($colCheck && $colCheck->num_rows > 0) {
            $hasNotesCol = true;
          }

          if ($hasNotesCol) {
            $upd = $conn->prepare("UPDATE orders SET status = ?, admin_notes = ? WHERE order_id = ?");
            $upd->bind_param('ssi', $newStatus, $adminNotes, $orderId);
          } else {
            $upd = $conn->prepare("UPDATE orders SET status = ? WHERE order_id = ?");
            $upd->bind_param('si', $newStatus, $orderId);
          }

          $upd->execute();
          $upd->close();

          if ($current['status'] !== $newStatus) {
            log_order_notification(
              $conn,
              $orderId,
              (int) $current['user_id'],
              $newStatus,
              'Order #' . $orderId . ' status updated to ' . $newStatus . '.',
              'customer'
            );
          }

          $conn->commit();
          $message = 'Order #' . $orderId . ' updated to ' . $newStatus . '.';
        }
      }
    } catch (Throwable $e) {
      $conn->rollback();
      error_log('Order update error: ' . $e->getMessage());
      $message = 'Could not update order due to a database error.';
      $messageType = 'error';
    }
  }

  $csrfToken = rotate_csrf_token($csrfKey);
}

$filterStatus = trim((string) ($_GET['status'] ?? 'All'));
$searchTerm = trim((string) ($_GET['q'] ?? ''));

$hasNotesCol = false;
$colCheck = $conn->query("SHOW COLUMNS FROM orders LIKE 'admin_notes'");
if ($colCheck && $colCheck->num_rows > 0) {
  $hasNotesCol = true;
}

$notesSelect = $hasNotesCol ? 'o.admin_notes' : "'' AS admin_notes";
$sql = "SELECT o.order_id, o.user_id, o.flavor, o.size, o.custom_message, o.price,
               o.pickup_date, o.image_path, o.status, o.created_at, {$notesSelect},
               u.full_name, u.email, u.phone,
               COALESCE(p.status, 'Unpaid') AS payment_status,
               p.payment_method, p.transaction_reference
        FROM orders o
        INNER JOIN users u ON o.user_id = u.user_id
        LEFT JOIN payments p ON p.order_id = o.order_id AND p.status = 'Completed'
        WHERE 1=1";

$params = [];
$types = '';

if ($filterStatus !== '' && $filterStatus !== 'All' && in_array($filterStatus, $allowedStatuses, true)) {
  $sql .= " AND o.status = ?";
  $params[] = $filterStatus;
  $types .= 's';
}

if ($searchTerm !== '') {
  $sql .= " AND (CAST(o.order_id AS CHAR) LIKE ? OR u.full_name LIKE ? OR o.flavor LIKE ?)";
  $like = '%' . $searchTerm . '%';
  $params[] = $like;
  $params[] = $like;
  $params[] = $like;
  $types .= 'sss';
}

$sql .= " ORDER BY o.created_at DESC";

$orders = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
  if ($types !== '') {
    $stmt->bind_param($types, ...$params);
  }
  $stmt->execute();
  $res = $stmt->get_result();
  while ($row = $res->fetch_assoc()) {
    $orders[] = $row;
  }
  $stmt->close();
}

$unreadAlerts = count_admin_unread_notifications($conn);
render_admin_head($pageTitle);
?>
<main class="admin-shell">
  <header class="admin-topbar">
    <div>
      <h1 class="admin-brand-title">Orders Management</h1>
      <p class="admin-subtext">Confirm paid orders, update preparation stages, reject/cancel orders, and add notes.</p>
    </div>
  </header>

  <?php render_admin_nav('orders.php', $unreadAlerts); ?>

  <?php if ($message !== ''): ?>
    <div class="admin-alert <?= $messageType === 'error' ? 'error' : '' ?>" role="status" aria-live="polite">
      <?= h($message) ?>
    </div>
  <?php endif; ?>

  <section class="admin-card">
    <h2>Filter Orders</h2>
    <form method="GET" action="orders.php" class="admin-form-grid" style="margin-bottom:0;">
      <div class="admin-field">
        <label for="filter_status">Status</label>
        <select id="filter_status" name="status">
          <option value="All" <?= $filterStatus === 'All' ? 'selected' : '' ?>>All Statuses</option>
          <?php foreach ($allowedStatuses as $st): ?>
            <option value="<?= h($st) ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= h($st) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="admin-field">
        <label for="search_q">Search (Order #, Customer, Flavor)</label>
        <input id="search_q" type="text" name="q" value="<?= h($searchTerm) ?>" placeholder="e.g. Velvet or #6">
      </div>
      <div class="admin-field" style="display:flex;align-items:flex-end;gap:8px;">
        <button type="submit" class="admin-btn">Apply Filter</button>
        <a href="orders.php" class="admin-btn admin-btn-secondary">Reset</a>
      </div>
    </form>
  </section>

  <section class="admin-card">
    <h2>All Orders (<?= count($orders) ?>)</h2>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Order</th>
            <th>Customer</th>
            <th>Cake &amp; Message</th>
            <th>Price</th>
            <th>Pickup</th>
            <th>Payment</th>
            <th>Status &amp; Update</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($orders)): ?>
            <tr>
              <td colspan="7" class="admin-empty">No orders match your filter.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($orders as $o): ?>
              <?php
              $stLower = strtolower((string) $o['status']);
              $pillClass = '';
              if ($stLower === 'confirmed' || $stLower === 'completed')
                $pillClass = 'pill-confirmed';
              elseif ($stLower === 'pending')
                $pillClass = 'pill-pending';
              elseif (in_array($stLower, ['preparing', 'ready'], true))
                $pillClass = 'pill-progress';
              elseif (in_array($stLower, ['rejected', 'cancelled'], true))
                $pillClass = 'pill-rejected';
              ?>
              <tr>
                <td>
                  <strong>#<?= (int) $o['order_id'] ?></strong><br>
                  <span class="admin-muted" style="font-size:.78rem;"><?= h(format_date_display($o['created_at'])) ?></span>
                  <?php if (!empty($o['image_path'])): ?>
                    <br><a href="../<?= h(ltrim((string) $o['image_path'], '/')) ?>" target="_blank" rel="noopener"
                      style="color:#ffcbd6;font-size:.8rem;">View Ref Image</a>
                  <?php endif; ?>
                </td>
                <td>
                  <?= h($o['full_name']) ?><br>
                  <span class="admin-muted" style="font-size:.8rem;"><?= h($o['phone']) ?></span>
                </td>
                <td>
                  <strong><?= h($o['flavor']) ?></strong> (<?= h($o['size']) ?>)
                  <?php if (!empty($o['custom_message'])): ?>
                    <br><span class="admin-muted" style="font-size:.82rem;">"<?= h($o['custom_message']) ?>"</span>
                  <?php endif; ?>
                </td>
                <td><?= h(format_ksh($o['price'])) ?></td>
                <td><?= h(format_date_display($o['pickup_date'])) ?></td>
                <td>
                  <?php if ($o['payment_status'] === 'Completed'): ?>
                    <span class="admin-pill pill-paid">Paid</span><br>
                    <span class="admin-muted" style="font-size:.78rem;"><?= h($o['payment_method']) ?> ·
                      <?= h($o['transaction_reference']) ?></span>
                  <?php else: ?>
                    <span class="admin-pill pill-unpaid">Awaiting Payment</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div style="margin-bottom:6px;">
                    <span class="admin-pill <?= $pillClass ?>"><?= h($o['status']) ?></span>
                  </div>
                  <form method="POST" action="orders.php" class="admin-inline-form">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="order_id" value="<?= (int) $o['order_id'] ?>">
                    <select name="status" aria-label="Order Status"
                      style="padding:6px 8px;border-radius:7px;background:#1a0626;color:#fff;border:1px solid rgba(255,255,255,.22);">
                      <?php foreach ($allowedStatuses as $st): ?>
                        <option value="<?= h($st) ?>" <?= $o['status'] === $st ? 'selected' : '' ?>><?= h($st) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <?php if ($hasNotesCol): ?>
                      <input type="text" name="admin_notes" value="<?= h($o['admin_notes'] ?? '') ?>"
                        placeholder="Admin note..."
                        style="padding:6px 8px;border-radius:7px;background:#1a0626;color:#fff;border:1px solid rgba(255,255,255,.22);width:130px;">
                    <?php endif; ?>
                    <button type="submit" name="update_order" class="admin-btn admin-btn-sm">Save</button>
                  </form>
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