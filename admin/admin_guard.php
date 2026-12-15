<?php
// Protect administrator-only pages.
require_once __DIR__ . '/../config.php';

// Redirect users who are not logged in.
if (!isset($_SESSION['user_id'])) {
  header('Location: ../login.php');
  exit;
}

// Allow only administrator accounts.
if (
  !isset($_SESSION['user_role']) ||
  $_SESSION['user_role'] !== 'admin'
) {
  http_response_code(403);
  exit('Access denied. Administrator privileges are required.');
}
