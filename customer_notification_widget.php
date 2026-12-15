<?php
if (($_SESSION['user_role'] ?? '') !== 'customer') {
  return;
}

$notificationUserId = (int) $_SESSION['user_id'];
$customerNotifications = [];
$notificationQueryFailed = false;

try {
  $notificationStmt = $conn->prepare(
    "SELECT notification_id, order_id, status
     FROM order_notifications
     WHERE user_id = ? AND read_at IS NULL
     ORDER BY created_at DESC"
  );
  $notificationStmt->bind_param("i", $notificationUserId);
  $notificationStmt->execute();
  $notificationResult = $notificationStmt->get_result();
  while ($notification = $notificationResult->fetch_assoc()) {
    $customerNotifications[] = $notification;
  }
  $notificationStmt->close();
} catch (mysqli_sql_exception $e) {
  error_log("Unable to load customer order notifications: " . $e->getMessage());
  $notificationQueryFailed = true;
}

if (!isset($_SESSION['notification_csrf_token'])) {
  $_SESSION['notification_csrf_token'] = bin2hex(random_bytes(32));
}

$notificationEscape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$unreadNotificationCount = count($customerNotifications);
?>
<div
  class="customer-notifications"
  id="customerNotifications"
  data-csrf-token="<?= $notificationEscape($_SESSION['notification_csrf_token']) ?>"
  data-notification-ids="<?= $notificationEscape(json_encode(array_column($customerNotifications, 'notification_id'))) ?>">
  <button
    class="notification-button"
    id="notificationButton"
    type="button"
    aria-label="<?= $unreadNotificationCount > 0
      ? 'Notifications, ' . $unreadNotificationCount . ' unread'
      : 'Notifications' ?>"
    aria-expanded="false"
    aria-controls="notificationPanel">
    <svg viewBox="0 0 24 24" aria-hidden="true">
      <path d="M12 22a2 2 0 0 0 2-2h-4a2 2 0 0 0 2 2Zm6-6v-5a6 6 0 0 0-5-5.91V4a1 1 0 1 0-2 0v1.09A6 6 0 0 0 6 11v5l-2 2v1h16v-1l-2-2Z" />
    </svg>
    <?php if ($unreadNotificationCount > 0): ?>
      <span class="notification-count" id="notificationCount" aria-hidden="true">
        <?= $unreadNotificationCount > 9 ? '9+' : $unreadNotificationCount ?>
      </span>
    <?php endif; ?>
  </button>

  <section class="notification-panel" id="notificationPanel" aria-label="Notifications" hidden>
    <h2>Notifications</h2>
    <?php if ($notificationQueryFailed): ?>
      <p class="notification-error">Notifications are temporarily unavailable. Please refresh the page.</p>
    <?php elseif (empty($customerNotifications)): ?>
      <p class="notification-empty">You're all caught up. New order updates will appear here.</p>
    <?php else: ?>
      <div id="notificationMessages">
        <?php foreach ($customerNotifications as $notification): ?>
          <p class="notification-message">
            Your order #<?= $notificationEscape($notification['order_id']) ?> has been processed.
            Its status is now <strong><?= $notificationEscape($notification['status']) ?></strong>.
          </p>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p class="notification-error" id="notificationError" role="alert" hidden>
      Could not mark notifications as read. Please try again.
    </p>
  </section>
</div>
<script>
  (() => {
    const root = document.getElementById("customerNotifications");
    const button = document.getElementById("notificationButton");
    const panel = document.getElementById("notificationPanel");
    const error = document.getElementById("notificationError");
    const count = document.getElementById("notificationCount");

    if (!root || !button || !panel) return;

    let markReadRequest = null;

    const markNotificationsRead = () => {
      if (!count || markReadRequest) return markReadRequest;

      markReadRequest = fetch("customer_notifications_read.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: (() => {
          const body = new URLSearchParams({ csrf_token: root.dataset.csrfToken });
          JSON.parse(root.dataset.notificationIds || "[]").forEach((id) => {
            body.append("notification_ids[]", id);
          });
          return body;
        })()
      })
        .then((response) => {
          if (!response.ok) throw new Error("Notification update failed.");
          return response.json();
        })
        .then((result) => {
          if (!result.success) throw new Error("Notification update failed.");
          count.remove();
          button.setAttribute("aria-label", "Notifications");
        })
        .catch(() => {
          if (error) error.hidden = false;
        })
        .finally(() => {
          markReadRequest = null;
        });

      return markReadRequest;
    };

    button.addEventListener("click", () => {
      const isOpening = panel.hidden;
      panel.hidden = !isOpening;
      button.setAttribute("aria-expanded", String(isOpening));
      if (isOpening) markNotificationsRead();
    });

    document.addEventListener("click", (event) => {
      if (!root.contains(event.target)) {
        panel.hidden = true;
        button.setAttribute("aria-expanded", "false");
      }
    });

    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape") {
        panel.hidden = true;
        button.setAttribute("aria-expanded", "false");
      }
    });
  })();
</script>
