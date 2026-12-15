<?php
// payments.php
require_once 'config.php';

// Check session lifecycle - Redirect unauthorized access back to login
if (!isset($_SESSION["user_id"])) {
  header("location: login.php");
  exit;
}

$userId = $_SESSION["user_id"];
$userName = htmlspecialchars($_SESSION["user_name"]);
$userRole = htmlspecialchars($_SESSION["user_role"]);
$success_msg = "";
$error_msg = "";

// Handle Electronic Payment Simulation Processing
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['process_payment'])) {
  $order_id = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
  $payment_method = $_POST['payment_method'] ?? '';

  if (!$order_id || !in_array($payment_method, ['M-Pesa', 'Credit/Debit Card'], true)) {
    $error_msg = "Please select a valid order and payment method.";
  } else {
    $transaction_ref = ($payment_method === "M-Pesa")
      ? "Q" . strtoupper(bin2hex(random_bytes(4))) . "K"
      : "CRD" . strtoupper(bin2hex(random_bytes(3)));

    try {
      $conn->begin_transaction();
      $order_sql = "SELECT flavor, price FROM orders
                    WHERE order_id = ? AND user_id = ? AND status = 'Pending'
                    FOR UPDATE";
      $order_stmt = $conn->prepare($order_sql);
      $order_stmt->bind_param("ii", $order_id, $userId);
      $order_stmt->execute();
      $order = $order_stmt->get_result()->fetch_assoc();
      $order_stmt->close();

      if (!$order) {
        throw new RuntimeException("The selected order is no longer pending.");
      }

      $amount = (float) $order['price'];
      $pay_sql = "INSERT INTO payments (order_id, amount, payment_method, transaction_reference, status)
                  VALUES (?, ?, ?, ?, 'Completed')";
      $pay_stmt = $conn->prepare($pay_sql);
      $pay_stmt->bind_param("idss", $order_id, $amount, $payment_method, $transaction_ref);
      $pay_stmt->execute();
      $pay_stmt->close();

      $order_sql = "UPDATE orders SET status = 'Confirmed'
                    WHERE order_id = ? AND user_id = ? AND status = 'Pending'";
      $order_stmt = $conn->prepare($order_sql);
      $order_stmt->bind_param("ii", $order_id, $userId);
      $order_stmt->execute();
      if ($order_stmt->affected_rows !== 1) {
        throw new RuntimeException("The order status could not be updated.");
      }
      $order_stmt->close();

      $conn->commit();
      $success_msg = "Payment processed successfully via " . $payment_method . "! Ref: " . $transaction_ref;
    } catch (mysqli_sql_exception | RuntimeException $e) {
      if ($conn->in_transaction) {
        $conn->rollback();
      }
      error_log("Order payment failed: " . $e->getMessage());
      $error_msg = "Transaction failed. Please try again or contact the bakery.";
    }

    if ($success_msg !== "") {
      try {
        $notification_sql = "INSERT INTO order_notifications (order_id, user_id, status)
                             VALUES (?, ?, 'Confirmed')";
        $notification_stmt = $conn->prepare($notification_sql);
        $notification_stmt->bind_param("ii", $order_id, $userId);
        $notification_stmt->execute();
        $notification_stmt->close();
      } catch (mysqli_sql_exception $e) {
        error_log("Payment succeeded but order notification could not be saved: " . $e->getMessage());
      }
    }
  }
}

// Fetch all Pending orders awaiting custom clearing payment actions
$pending_sql = "SELECT order_id, flavor, size, price FROM orders WHERE user_id = ? AND status = 'Pending' ORDER BY created_at DESC";
$pending_orders = [];
if ($p_stmt = $conn->prepare($pending_sql)) {
  $p_stmt->bind_param("i", $userId);
  $p_stmt->execute();
  $p_result = $p_stmt->get_result();
  while ($row = $p_result->fetch_assoc()) {
    $pending_orders[] = $row;
  }
  $p_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SweetCraft Cakes — Secure Payments</title>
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

    /* Sidebar Styling */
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

    /* Payment Workspace layout */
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
    }

    .workspace-header p {
      color: var(--text-muted);
      margin-bottom: 2.5rem;
    }

    .alert-success {
      background: rgba(16, 185, 129, 0.15);
      color: #34d399;
      border: 1px solid rgba(16, 185, 129, 0.2);
      padding: 1rem;
      border-radius: 12px;
      margin-bottom: 1.5rem;
      font-size: 0.9rem;
    }

    .payment-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 30px;
      margin-top: 1.5rem;
    }

    .payment-method-card {
      background: rgba(4, 0, 8, 0.4);
      border: 1px solid rgba(255, 255, 255, 0.05);
      border-radius: 16px;
      padding: 1.5rem;
      cursor: pointer;
      transition: all 0.3s ease;
      display: flex;
      align-items: center;
      gap: 15px;
    }

    .payment-method-card:hover {
      border-color: rgba(255, 10, 133, 0.4);
      background: rgba(255, 10, 133, 0.02);
    }

    .payment-method-card.selected {
      border-color: #ff0a85;
      background: rgba(255, 10, 133, 0.08);
    }

    .payment-method-card input[type="radio"] {
      accent-color: #ff0a85;
      width: 18px;
      height: 18px;
    }

    .method-details h4 {
      color: #fff;
      margin-bottom: 2px;
    }

    .method-details p {
      color: var(--text-muted);
      font-size: 0.8rem;
    }

    .empty-payment {
      text-align: center;
      color: var(--text-muted);
      padding: 3rem 1rem;
    }
  </style>
</head>

<body>

  <?php require __DIR__ . '/customer_notification_widget.php'; ?>

  <div class="dashboard-layout">
    <!-- Persistent Sidebar Navigation Frame -->
    <aside class="sidebar">
      <div class="profile-zone">
        <h3><?php echo $userName; ?></h3>
        <span class="role-tag"><?php echo $userRole; ?></span>
      </div>
      <ul class="nav-links">
        <li><a href="index.php">🎂 Customizer Studio</a></li>
        <li><a href="orders.php">📦 Order Records</a></li>
        <li><a href="payments.php" class="active">💳 Payments</a></li>
        <div class="logout-link">
          <li><a href="logout.php" style="color: #f87171;">🚪 Exit System</a></li>
        </div>
      </ul>
    </aside>

    <!-- Payments Workspace Section -->
    <main class="workspace">
      <div class="workspace-header">
        <h2>Secure Checkout Portal</h2>
        <p>Complete transaction processing using active domestic electronic clearings.</p>
      </div>

      <?php if (!empty($success_msg))
        echo '<div class="alert alert-success">' . $success_msg . '</div>'; ?>
      <?php if (!empty($error_msg))
        echo '<div class="alert alert-danger">' . $error_msg . '</div>'; ?>

      <?php if (empty($pending_orders)): ?>
        <div class="empty-payment">
          <p>🎉 All clear! You have no pending invoices or unbilled cake custom orders requiring attention.</p>
        </div>
      <?php else: ?>
        <form action="payments.php" method="POST" id="checkoutForm">
          <div class="form-group">
            <label>Select Outstanding Order Invoice</label>
            <select name="order_id" id="invoiceSelect" class="form-control"
              style="appearance: none; background-image: url('data:image/svg+xml;utf8,<svg fill=%27%23837194%27 height=%2724%27 viewBox=%270 0 24 24%27 width=%2724%27 xmlns=%27http://www.w3.org/2000/svg%27><path d=%27M7 10l5 5 5-5z%27/></svg>'); background-repeat: no-repeat; background-position: right 15px center;"
              required>
              <option value="" disabled selected>-- Choose an open order execution --</option>
              <?php foreach ($pending_orders as $order): ?>
                <option value="<?php echo $order['order_id']; ?>" data-cost="<?php echo $order['price']; ?>">
                  Order #<?php echo $order['order_id']; ?>: <?php echo htmlspecialchars($order['flavor']); ?>
                  (<?php echo htmlspecialchars($order['size']); ?>) — KES <?php echo number_format($order['price']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Hidden calculated input wrapper elements -->
          <input type="hidden" name="amount" id="hiddenAmountInput" value="0">

          <label
            style="display:block; margin-top: 2rem; margin-bottom: 0.5rem; color: #ffcbd6; font-size: 0.85rem; font-weight: 700; text-transform: uppercase; letter-spacing: 1px;">
            Select Payment Channel Gateway
          </label>
          <div class="payment-grid">
            <div class="payment-method-card selected" onclick="selectPaymentMethod('M-Pesa', this)">
              <input type="radio" name="payment_method" value="M-Pesa" checked>
              <div class="method-details">
                <h4>Safaricom M-Pesa Express</h4>
                <p>Simulate an electronic STK Push notification direct to your mobile device.</p>
              </div>
            </div>
            <div class="payment-method-card" onclick="selectPaymentMethod('Credit/Debit Card', this)">
              <input type="radio" name="payment_method" value="Credit/Debit Card">
              <div class="method-details">
                <h4>Credit or Debit Card</h4>
                <p>Simulate gateway verification workflows for international standard cards.</p>
              </div>
            </div>
          </div>

          <!-- Dynamic Payment Interactive Form Extension Fields -->
          <div id="dynamicInputs" style="margin-top: 2rem;">
            <div class="form-group">
              <label id="dynamicLabel">M-Pesa Safaricom Subscriber Number</label>
              <input type="text" id="dynamicField" class="form-control" placeholder="e.g., 0712345678" required>
            </div>
          </div>

          <button type="submit" name="process_payment" class="btn-submit" style="margin-top: 2rem;">Authorize Electronic
            Transaction</button>
        </form>
      <?php endif; ?>
    </main>
  </div>

  <script>
    // Form field data mutations
    const invoiceSelect = document.getElementById('invoiceSelect');
    const hiddenAmountInput = document.getElementById('hiddenAmountInput');
    const dynamicLabel = document.getElementById('dynamicLabel');
    const dynamicField = document.getElementById('dynamicField');

    if (invoiceSelect) {
      invoiceSelect.addEventListener('change', function () {
        const selectedOption = this.options[this.selectedIndex];
        const costValue = selectedOption.getAttribute('data-cost');
        hiddenAmountInput.value = costValue;
      });
    }

    function selectPaymentMethod(method, cardElement) {
      document.querySelectorAll('.payment-method-card').forEach(card => card.classList.remove('selected'));
      cardElement.classList.add('selected');
      cardElement.querySelector('input[type="radio"]').checked = true;

      if (method === 'M-Pesa') {
        dynamicLabel.textContent = "M-Pesa Safaricom Subscriber Number";
        dynamicField.placeholder = "e.g., 0712345678";
        dynamicField.type = "text";
      } else {
        dynamicLabel.textContent = "Visa/MasterCard Account Number";
        dynamicField.placeholder = "XXXX - XXXX - XXXX - XXXX";
        dynamicField.type = "text";
      }
    }
  </script>
</body>

</html>