<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/admin_guard.php';
require_once __DIR__ . '/admin_helpers.php';
require_once __DIR__ . '/admin_layout.php';

$pageTitle = 'Order Notifications & Alerts';
$csrfKey = 'admin_notif_csrf';
$csrfToken = ensure_csrf_token($csrfKey);

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!verify_csrf_token($_POST['csrf_token'] ?? '', $csrfKey)) {
    $message = 'Security check failed. Please refresh and try again.';
    $messageType = 'error';
  } elseif (isset($_POST['mark_read'])) {
    $notifId = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);
    if ($notifId && $notifId > 0) {
      $stmt = $conn->prepare("UPDATE order_notifications SET read_at = NOW() WHERE notification_id = ? AND read_at IS NULL");
      $stmt->bind_param('i', $notifId);
      $stmt->execute();
      $stmt->close();
      $message = 'Notification #' . $notifId . ' marked as read.';
    }
  } elseif (isset($_POST['mark_all_read'])) {
    $conn->query("UPDATE order_notifications SET read_at = NOW() WHERE read_at IS NULL");
    $message = 'All unread notifications marked as read.';
  }

  $csrfToken = rotate_csrf_token($csrfKey);
}

$hasMsgCol = false;
$c1 = $conn->query("SHOW COLUMNS FROM order_notifications LIKE 'message'");
if ($c1 && $c1->num_rows > 0) {
  $hasMsgCol = true;
}
$msgSelect = $hasMsgCol ? 'n.message' : "'' AS message";

$alerts = [];
$sql = "SELECT n.notification_id, n.order_id, n.user_id, n.status, {$msgSelect},
               n.created_at, n.read_at,
               u.full_name, o.flavor, o.size, o.price, o.status AS current_order_status
        FROM order_notifications n
        INNER JOIN orders o ON o.order_id = n.order_id
        INNER JOIN users u ON u.user_id = n.user_id
        ORDER BY (n.read_at IS NULL) DESC, n.created_at DESC
        LIMIT 100";

$res = $conn->query($sql);
if ($res) {
  while ($row = $res->fetch_assoc()) {
    $alerts[] = $row;
  }
}

$unreadAlerts = count_admin_unread_notifications($conn);
render_admin_head($pageTitle);
?>
<main class="admin-shell">
  <header class="admin-topbar">
    <div>
      <h1 class="admin-brand-title">Order Notifications &amp; Updates</h1>
      <p class="admin-subtext">Track order status notifications, confirmations, and recent activity.</p>
    </div>
    <?php if ($unreadAlerts > 0): ?>
      <form method="POST" action="notifications.php">
        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
        <button type="submit" name="mark_all_read" class="admin-btn">Mark All Read (<?= $unreadAlerts ?>)</button>
      </form>
    <?php endif; ?>
  </header>

  <?php render_admin_nav('notifications.php', $unreadAlerts); ?>

  <?php if ($message !== ''): ?>
    <div class="admin-alert <?= $messageType === 'error' ? 'error' : '' ?>" role="status" aria-live="polite">
      <?= h($message) ?>
    </div>
  <?php endif; ?>

  <section class="admin-card">
    <h2>Order Alerts Log (<?= count($alerts) ?>)</h2>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Order</th>
            <th>Customer</th>
            <th>Cake</th>
            <th>Event Status</th>
            <th>Details</th>
            <th>Date</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($alerts)): ?>
            <tr>
              <td colspan="8" class="admin-empty">No notifications recorded yet.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($alerts as $al): ?>
              <?php $isUnread = ($al['read_at'] === null); ?>
              <tr>
                <td>#<?= (int) $al['notification_id'] ?></td>
                <td>
                  <a href="orders.php?q=<?= (int) $al['order_id'] ?>"
                    style="color:#ffcbd6;">#<?= (int) $al['order_id'] ?></a>
                  <br><span class="admin-muted" style="font-size:.78rem;">Now: <?= h($al['current_order_status']) ?></span>
                </td>
                <td><?= h($al['full_name']) ?></td>
                <td><?= h($al['flavor']) ?> (<?= h($al['size']) ?>)</td>
                <td>
                  <span class="admin-pill <?= $isUnread ? 'pill-pending' : 'pill-confirmed' ?>">
                    <?= h($al['status']) ?>
                  </span>
                </td>
                <td>
                  <?= h(!empty($al['message']) ? $al['message'] : ('Order #' . $al['order_id'] . ' status: ' . $al['status'])) ?>
                </td>
                <td><?= h(format_datetime_display($al['created_at'])) ?></td>
                <td>
                  <?php if ($isUnread): ?>
                    <form method="POST" action="notifications.php">
                      <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                      <input type="hidden" name="notification_id" value="<?= (int) $al['notification_id'] ?>">
                      <button type="submit" name="mark_read" class="admin-btn admin-btn-success admin-btn-sm">Mark
                        Read</button>
                    </form>
                  <?php else: ?>
                    <span class="admin-muted">Read <?= h(format_date_display($al['read_at'])) ?></span>
                  <?php endif; ?>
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