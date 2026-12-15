<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

if (
  ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
  !isset($_SESSION['user_id']) ||
  ($_SESSION['user_role'] ?? '') !== 'customer'
) {
  http_response_code(403);
  echo json_encode(['success' => false]);
  exit;
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (
  !is_string($csrfToken) ||
  !isset($_SESSION['notification_csrf_token']) ||
  !hash_equals($_SESSION['notification_csrf_token'], $csrfToken)
) {
  http_response_code(403);
  echo json_encode(['success' => false]);
  exit;
}

$notificationIds = $_POST['notification_ids'] ?? [];
if (!is_array($notificationIds) || count($notificationIds) > 100) {
  http_response_code(400);
  echo json_encode(['success' => false]);
  exit;
}

$notificationIds = array_map(
  static fn($id) => is_scalar($id) ? filter_var($id, FILTER_VALIDATE_INT) : false,
  $notificationIds
);
$notificationIds = array_values(array_filter(
  $notificationIds,
  static fn($id) => $id !== false && $id > 0
));

try {
  if (!empty($notificationIds)) {
    $userId = (int) $_SESSION['user_id'];
    $idList = implode(',', $notificationIds);
    $stmt = $conn->prepare(
      "UPDATE order_notifications
       SET read_at = CURRENT_TIMESTAMP
       WHERE user_id = ? AND read_at IS NULL AND notification_id IN ($idList)"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $stmt->close();
  }
  echo json_encode(['success' => true]);
} catch (mysqli_sql_exception $e) {
  error_log("Unable to mark customer notifications as read: " . $e->getMessage());
  http_response_code(500);
  echo json_encode(['success' => false]);
}
