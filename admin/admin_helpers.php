<?php
declare(strict_types=1);

if (!isset($conn) || !($conn instanceof mysqli)) {
  http_response_code(500);
  exit('Database connection failed. Check config.php.');
}

function h($value): string
{
  return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function format_ksh($amount): string
{
  return 'KSh ' . number_format((float) $amount, 2);
}

function format_date_display(?string $dateStr, string $fallback = '—'): string
{
  if (!$dateStr) {
    return $fallback;
  }
  $ts = strtotime($dateStr);
  return $ts ? date('d M Y', $ts) : $fallback;
}

function format_datetime_display(?string $dtStr, string $fallback = '—'): string
{
  if (!$dtStr) {
    return $fallback;
  }
  $ts = strtotime($dtStr);
  return $ts ? date('d M Y, H:i', $ts) : $fallback;
}

function ensure_csrf_token(string $key = 'admin_csrf_token'): string
{
  if (empty($_SESSION[$key]) || !is_string($_SESSION[$key])) {
    $_SESSION[$key] = bin2hex(random_bytes(32));
  }
  return $_SESSION[$key];
}

function rotate_csrf_token(string $key = 'admin_csrf_token'): string
{
  $_SESSION[$key] = bin2hex(random_bytes(32));
  return $_SESSION[$key];
}

function verify_csrf_token(?string $token, string $key = 'admin_csrf_token'): bool
{
  if (!is_string($token) || $token === '' || empty($_SESSION[$key]) || !is_string($_SESSION[$key])) {
    return false;
  }
  return hash_equals($_SESSION[$key], $token);
}

function order_has_completed_payment(mysqli $conn, int $orderId): bool
{
  $stmt = $conn->prepare(
    "SELECT 1 FROM payments WHERE order_id = ? AND status = 'Completed' LIMIT 1"
  );
  if (!$stmt) {
    return false;
  }
  $stmt->bind_param('i', $orderId);
  $stmt->execute();
  $res = $stmt->get_result();
  $paid = $res && $res->num_rows > 0;
  $stmt->close();
  return $paid;
}

function log_order_notification(mysqli $conn, int $orderId, int $userId, string $status, string $message = '', string $targetRole = 'customer'): void
{
  // Works whether or not optional columns message/target_role exist
  $hasExtraCols = false;
  $colRes = $conn->query("SHOW COLUMNS FROM order_notifications LIKE 'message'");
  if ($colRes && $colRes->num_rows > 0) {
    $hasExtraCols = true;
  }

  if ($hasExtraCols) {
    $stmt = $conn->prepare(
      "INSERT INTO order_notifications (order_id, user_id, status, message, target_role, created_at)
       VALUES (?, ?, ?, ?, ?, NOW())"
    );
    if ($stmt) {
      $stmt->bind_param('iisss', $orderId, $userId, $status, $message, $targetRole);
      $stmt->execute();
      $stmt->close();
    }
  } else {
    $stmt = $conn->prepare(
      "INSERT INTO order_notifications (order_id, user_id, status, created_at)
       VALUES (?, ?, ?, NOW())"
    );
    if ($stmt) {
      $stmt->bind_param('iis', $orderId, $userId, $status);
      $stmt->execute();
      $stmt->close();
    }
  }
}

function upload_cake_image(array $file, string $projectRoot): array
{
  if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    return ['ok' => true, 'path' => null];
  }

  if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
    return ['ok' => false, 'error' => 'Image upload failed (error code ' . (int) $file['error'] . ').'];
  }

  $maxBytes = 5 * 1024 * 1024; // 5 MB
  if (($file['size'] ?? 0) > $maxBytes) {
    return ['ok' => false, 'error' => 'Image must be 5 MB or smaller.'];
  }

  $tmpPath = $file['tmp_name'] ?? '';
  if (!is_uploaded_file($tmpPath)) {
    return ['ok' => false, 'error' => 'Invalid uploaded file.'];
  }

  $finfo = new finfo(FILEINFO_MIME_TYPE);
  $mime = $finfo->file($tmpPath);
  $allowed = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/gif' => 'gif',
  ];

  if (!isset($allowed[$mime])) {
    return ['ok' => false, 'error' => 'Only JPG, PNG, WEBP, or GIF images are allowed.'];
  }

  $uploadsDir = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads';
  if (!is_dir($uploadsDir) && !mkdir($uploadsDir, 0755, true)) {
    return ['ok' => false, 'error' => 'Could not create uploads directory.'];
  }

  $filename = time() . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
  $destination = $uploadsDir . DIRECTORY_SEPARATOR . $filename;

  if (!move_uploaded_file($tmpPath, $destination)) {
    return ['ok' => false, 'error' => 'Failed to save uploaded image to uploads folder.'];
  }

  return ['ok' => true, 'path' => 'uploads/' . $filename];
}