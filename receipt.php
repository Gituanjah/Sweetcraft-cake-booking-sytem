<?php
require_once __DIR__ . '/config.php';
if (!isset($_SESSION['user_id'])) {
  header('Location: login.php');
  exit;
}
$userId = (int) $_SESSION['user_id'];
$paymentId = filter_input(INPUT_GET, 'payment_id', FILTER_VALIDATE_INT);
if (!$paymentId) {
  http_response_code(400);
  exit('Invalid receipt request.');
}
$sql = "SELECT p.payment_id, p.order_id, p.amount, p.payment_method, p.transaction_reference, p.status AS payment_status, p.paid_at, o.flavor, o.size, o.custom_message, o.pickup_date, o.status AS order_status, u.full_name, u.email, u.phone FROM payments p INNER JOIN orders o ON o.order_id = p.order_id INNER JOIN users u ON u.user_id = o.user_id WHERE p.payment_id = ? AND o.user_id = ? AND p.status = 'Completed' LIMIT 1";
$stmt = $conn->prepare($sql);
$stmt->bind_param('ii', $paymentId, $userId);
$stmt->execute();
$receipt = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$receipt) {
  http_response_code(404);
  exit('Receipt not found or you do not have permission to view it.');
}
function receipt_h($value)
{
  return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Receipt #<?= receipt_h($receipt['transaction_reference']) ?> | SweetCraft Cakes</title>
  <link rel="stylesheet" href="index.css">
  <style>
    .receipt-wrap {
      max-width: 720px;
      margin: 35px auto;
      padding: 20px;
      color: #fff
    }

    .receipt-card {
      background: var(--card-bg);
      border: 1px solid var(--card-border);
      border-radius: 20px;
      padding: 35px;
      box-shadow: 0 20px 50px rgba(0, 0, 0, .45)
    }

    .receipt-head {
      text-align: center;
      border-bottom: 1px dashed rgba(255, 255, 255, .25);
      padding-bottom: 22px;
      margin-bottom: 22px
    }

    .receipt-head h1 {
      color: #ffcbd6;
      margin: 0 0 8px
    }

    .receipt-label {
      color: #10b981;
      font-weight: 800;
      letter-spacing: 1px
    }

    .receipt-row {
      display: flex;
      justify-content: space-between;
      gap: 15px;
      padding: 12px 0;
      border-bottom: 1px solid rgba(255, 255, 255, .07)
    }

    .receipt-row span:first-child {
      color: #c5b5d1
    }

    .receipt-total {
      font-size: 1.25rem;
      font-weight: 800;
      color: #ff0a85;
      margin-top: 12px
    }

    .receipt-actions {
      text-align: center;
      margin-top: 25px;
      display: flex;
      gap: 12px;
      justify-content: center;
      flex-wrap: wrap
    }

    .receipt-btn {
      border: 1px solid #ff0a85;
      border-radius: 10px;
      padding: 11px 17px;
      background: rgba(255, 10, 133, .12);
      color: #fff;
      text-decoration: none;
      cursor: pointer
    }

    @media print {
      body {
        background: #fff !important;
        color: #111 !important
      }

      .receipt-wrap {
        margin: 0 auto;
        padding: 0
      }

      .receipt-card {
        background: #fff !important;
        color: #111 !important;
        box-shadow: none;
        border: 1px solid #ddd
      }

      .receipt-head h1,
      .receipt-label,
      .receipt-total {
        color: #111 !important
      }

      .receipt-row span:first-child {
        color: #555 !important
      }

      .receipt-actions {
        display: none !important
      }
    }
  </style>
</head>

<body>
  <div class="receipt-wrap">
    <div class="receipt-card">
      <div class="receipt-head">
        <h1>SweetCraft Cakes</h1>
        <p>Payment Receipt</p>
        <div class="receipt-label">PAYMENT <?= strtoupper(receipt_h($receipt['payment_status'])) ?></div>
      </div>
      <div class="receipt-row"><span>Receipt / Transaction
          Ref</span><strong><?= receipt_h($receipt['transaction_reference']) ?></strong></div>
      <div class="receipt-row"><span>Payment ID</span><strong>#<?= receipt_h($receipt['payment_id']) ?></strong></div>
      <div class="receipt-row"><span>Order ID</span><strong>#<?= receipt_h($receipt['order_id']) ?></strong></div>
      <div class="receipt-row"><span>Customer</span><strong><?= receipt_h($receipt['full_name']) ?></strong></div>
      <div class="receipt-row"><span>Email</span><strong><?= receipt_h($receipt['email']) ?></strong></div>
      <div class="receipt-row"><span>Phone</span><strong><?= receipt_h($receipt['phone']) ?></strong></div>
      <div class="receipt-row"><span>Cake</span><strong><?= receipt_h($receipt['flavor']) ?></strong></div>
      <div class="receipt-row"><span>Size</span><strong><?= receipt_h($receipt['size']) ?></strong></div>
      <?php if (!empty($receipt['custom_message'])): ?>
        <div class="receipt-row"><span>Custom Message</span><strong><?= receipt_h($receipt['custom_message']) ?></strong>
        </div><?php endif; ?>
      <div class="receipt-row"><span>Pickup
          Date</span><strong><?= date('d M Y', strtotime($receipt['pickup_date'])) ?></strong></div>
      <div class="receipt-row"><span>Payment Method</span><strong><?= receipt_h($receipt['payment_method']) ?></strong>
      </div>
      <div class="receipt-row"><span>Payment
          Date</span><strong><?= date('d M Y, h:i A', strtotime($receipt['paid_at'])) ?></strong></div>
      <div class="receipt-row receipt-total"><span>Amount Paid</span><strong>KSh
          <?= number_format((float) $receipt['amount'], 2) ?></strong></div>
      <div class="receipt-actions"><button class="receipt-btn" onclick="window.print()">Print / Save as PDF</button><a
          class="receipt-btn" href="orders.php">Back to Orders</a></div>
    </div>
  </div>
</body>

</html>