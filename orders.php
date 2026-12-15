<?php
// orders.php
require_once 'config.php';

// Check session lifecycle - Redirect unauthorized access back to login
if (!isset($_SESSION["user_id"])) {
  header("location: login.php");
  exit;
}

$userId = $_SESSION["user_id"];
$userName = htmlspecialchars($_SESSION["user_name"]);
$userRole = htmlspecialchars($_SESSION["user_role"]);

// Fetch only this specific user's orders, sorted by newest first
$sql = "SELECT o.order_id, o.flavor, o.size, o.custom_message, o.price, o.pickup_date, o.image_path, o.status, o.created_at, p.payment_id AS completed_payment_id FROM orders o LEFT JOIN payments p ON p.order_id = o.order_id AND p.status = 'Completed' WHERE o.user_id = ? ORDER BY o.created_at DESC";

$user_orders = [];
if ($stmt = $conn->prepare($sql)) {
  $stmt->bind_param("i", $userId);
  $stmt->execute();
  $result = $stmt->get_result();
  while ($row = $result->fetch_assoc()) {
    $user_orders[] = $row;
  }
  $stmt->close();
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SweetCraft Cakes — Order Records</title>
  <link rel="stylesheet" href="index.css">
  <style>
    body {
      align-items: flex-start;
    }

    .dashboard-layout {
      display: grid;
      grid-template-columns: 280px 1fr;
      gap: 30px;
      width: 100%;
      max-width: 1200px;
      margin: 0 auto;
    }

    /* Sidebar Layout styling matching index.php */
    .sidebar {
      background: var(--card-bg);
      border: 1px solid var(--card-border);
      backdrop-filter: blur(30px);
      padding: 2rem;
      border-radius: 24px;
      height: fit-content;
      box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5);
    }

    .profile-zone {
      text-align: center;
      padding-bottom: 1.5rem;
      margin-bottom: 1.5rem;
      border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    }

    .profile-zone h3 {
      font-size: 1.3rem;
      color: #fff;
    }

    .role-tag {
      font-size: 0.7rem;
      color: #ff0a85;
      text-transform: uppercase;
      letter-spacing: 2px;
      font-weight: 700;
    }

    .nav-links {
      list-style: none;
    }

    .nav-links li a {
      display: flex;
      align-items: center;
      gap: 12px;
      color: var(--text-muted);
      text-decoration: none;
      padding: 12px 16px;
      border-radius: 12px;
      font-weight: 600;
      transition: all 0.3s;
    }

    .nav-links li a.active,
    .nav-links li a:hover {
      background: rgba(255, 10, 133, 0.1);
      color: #fff;
    }

    .logout-link {
      margin-top: 2rem;
      border-top: 1px solid rgba(255, 255, 255, 0.08);
      padding-top: 1rem;
    }

    /* Records Workspace */
    .workspace {
      background: var(--card-bg);
      border: 1px solid var(--card-border);
      backdrop-filter: blur(30px);
      padding: 3rem;
      border-radius: 24px;
      box-shadow: 0 25px 60px rgba(0, 0, 0, 0.6);
    }

    .workspace-header h2 {
      font-size: 2.2rem;
      background: linear-gradient(to right, #ffffff, #ffcbd6);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      font-weight: 700;
      margin-bottom: 0.5rem;
    }

    .workspace-header p {
      color: var(--text-muted);
      margin-bottom: 2.5rem;
    }

    /* Order Table Styling with High Contrast */
    .records-table-wrapper {
      overflow-x: auto;
    }

    .records-table {
      width: 100%;
      border-collapse: collapse;
      text-align: left;
      font-size: 0.95rem;
    }

    .records-table th {
      padding: 1rem;
      text-transform: uppercase;
      font-size: 0.75rem;
      letter-spacing: 1.5px;
      color: var(--text-muted);
      border-bottom: 2px solid rgba(255, 255, 255, 0.05);
    }

    .records-table td {
      padding: 1.2rem 1rem;
      border-bottom: 1px solid rgba(255, 255, 255, 0.04);
      color: #fff;
      vertical-align: middle;
    }

    .records-table tr:hover {
      background: rgba(255, 255, 255, 0.01);
    }

    /* Dynamic Status Badges */
    .status-badge {
      display: inline-block;
      padding: 6px 12px;
      border-radius: 8px;
      font-size: 0.75rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 1px;
    }

    .status-pending {
      background: rgba(245, 158, 11, 0.12);
      color: #f59e0b;
      border: 1px solid rgba(245, 158, 11, 0.2);
    }

    .status-completed {
      background: rgba(16, 185, 129, 0.12);
      color: #10b981;
      border: 1px solid rgba(16, 185, 129, 0.2);
    }

    .status-cancelled {
      background: rgba(239, 68, 68, 0.12);
      color: #ef4444;
      border: 1px solid rgba(239, 68, 68, 0.2);
    }

    /* Thumbnail Image Box */
    .img-preview {
      width: 45px;
      height: 45px;
      object-fit: cover;
      border-radius: 8px;
      border: 1px solid var(--card-border);
    }

    .no-img {
      font-size: 0.75rem;
      color: var(--text-muted);
      font-style: italic;
    }

    .empty-state {
      text-align: center;
      padding: 3rem;
      color: var(--text-muted);
    }
  </style>
</head>

<body>

  <?php require __DIR__ . '/customer_notification_widget.php'; ?>

  <div class="dashboard-layout">
    <aside class="sidebar">
      <div class="profile-zone">
        <h3><?php echo $userName; ?></h3>
        <span class="role-tag"><?php echo $userRole; ?></span>
      </div>
      <ul class="nav-links">
        <li><a href="index.php">🎂 Customizer Studio</a></li>
        <li><a href="orders.php" class="active">📦 Order Records</a></li>
        <li><a href="payments.php">💳 Payments</a></li>
        <div class="logout-link">
          <li><a href="logout.php" style="color: #f87171;">🚪 Exit System</a></li>
        </div>
      </ul>
    </aside>

    <main class="workspace">
      <div class="workspace-header">
        <h2>Your Order Records</h2>
        <p>Track your active bookings, review historic specifications, and monitor bakery fulfillment status.</p>
      </div>

      <div class="records-table-wrapper">
        <?php if (empty($user_orders)): ?>
          <div class="empty-state">
            <p>You haven't placed any custom cake orders yet.</p>
          </div>
        <?php else: ?>
          <table class="records-table">
            <thead>
              <tr>
                <th>Design</th>
                <th>Flavor Details</th>
                <th>Size</th>
                <th>Icing Message</th>
                <th>Total Price</th>
                <th>Pickup Date</th>
                <th>Status</th>
                <th>Receipt</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($user_orders as $order): ?>
                <tr>
                  <td>
                    <?php if (!empty($order['image_path'])): ?>
                      <img src="<?php echo htmlspecialchars($order['image_path']); ?>" class="img-preview" alt="Cake Design">
                    <?php else: ?>
                      <span class="no-img">None</span>
                    <?php endif; ?>
                  </td>
                  <td><strong><?php echo htmlspecialchars($order['flavor']); ?></strong></td>
                  <td><?php echo htmlspecialchars($order['size']); ?></td>
                  <td><small
                      style="color: #ffcbd6;"><?php echo !empty($order['custom_message']) ? '"' . htmlspecialchars($order['custom_message']) . '"' : '—'; ?></small>
                  </td>
                  <td style="color: #ff0a85; font-weight: 700;">KES <?php echo number_format($order['price']); ?></td>
                  <td><?php echo date("d M, Y", strtotime($order['pickup_date'])); ?></td>
                  <td>
                    <?php
                    $statusClass = 'status-pending';
                    if (strtolower($order['status']) == 'completed')
                      $statusClass = 'status-completed';
                    if (strtolower($order['status']) == 'cancelled')
                      $statusClass = 'status-cancelled';
                    ?>
                    <span class="status-badge <?php echo $statusClass; ?>">
                      <?php echo htmlspecialchars($order['status']); ?>
                    </span>
                  </td>
                  <td>
                    <?php if (!empty($order['completed_payment_id'])): ?>
                      <a class="admin-link" href="receipt.php?payment_id=<?php echo (int) $order['completed_payment_id']; ?>"
                        target="_blank">View Receipt</a>
                    <?php else: ?>
                      <span class="no-img">Not paid</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </main>
  </div>

</body>

</html>