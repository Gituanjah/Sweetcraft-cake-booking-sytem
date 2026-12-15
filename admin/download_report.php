<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/admin_guard.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
  http_response_code(500);
  exit('Database connection failed.');
}

$type = trim((string) ($_GET['type'] ?? ''));
$format = strtolower(trim((string) ($_GET['format'] ?? '')));

// Default individual customer report to PDF view when format is omitted
if ($type === 'customer' && $format === '') {
  $format = 'pdf';
}

function h_doc($value): string
{
  return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function fmt_kes($amount): string
{
  return 'KES ' . number_format((float) $amount, 2);
}

// Escape formula-leading values so Excel/CSV never executes user text as formulas
function sanitize_cell_value($val)
{
  if (is_string($val) && preg_match('/^[=+\-@\t\r]/', $val)) {
    return "'" . $val;
  }
  return $val;
}

function xml_escape(string $str): string
{
  return htmlspecialchars($str, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function render_word_pdf_document(string $docTitle, string $subtitle, array $summaryItems, array $sections): void
{
  header('Content-Type: text/html; charset=utf-8');
  ?>
  <!DOCTYPE html>
  <html lang="en">

  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h_doc($docTitle) ?></title>
    <style>
      * {
        box-sizing: border-box;
      }

      body {
        font-family: "Segoe UI", Calibri, Arial, sans-serif;
        color: #1f2937;
        background: #f3f4f6;
        margin: 0;
        padding: 24px;
        line-height: 1.45;
      }

      .toolbar {
        max-width: 860px;
        margin: 0 auto 16px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
      }

      .btn {
        display: inline-block;
        padding: 9px 16px;
        border-radius: 6px;
        border: 0;
        background: #6b0f45;
        color: #fff;
        font-weight: 600;
        font-size: 14px;
        text-decoration: none;
        cursor: pointer;
      }

      .btn.secondary {
        background: #374151;
      }

      .doc-page {
        max-width: 860px;
        margin: 0 auto;
        background: #fff;
        padding: 40px 44px;
        border-radius: 8px;
        box-shadow: 0 4px 18px rgba(0, 0, 0, 0.08);
      }

      .doc-header {
        border-bottom: 2px solid #6b0f45;
        padding-bottom: 14px;
        margin-bottom: 22px;
      }

      .doc-brand {
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        color: #6b0f45;
        margin-bottom: 4px;
      }

      .doc-title {
        margin: 0 0 6px;
        font-size: 24px;
        color: #111827;
      }

      .doc-meta {
        font-size: 13px;
        color: #6b7280;
      }

      .meta-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
        gap: 12px;
        background: #fdf4f8;
        border: 1px solid #f3d1e4;
        border-radius: 6px;
        padding: 14px 16px;
        margin-bottom: 24px;
      }

      .meta-label {
        display: block;
        font-size: 11px;
        text-transform: uppercase;
        color: #6b7280;
        margin-bottom: 2px;
      }

      .meta-value {
        font-size: 14px;
        font-weight: 700;
        color: #111827;
      }

      .section {
        margin-bottom: 26px;
      }

      .section h2 {
        font-size: 16px;
        color: #6b0f45;
        margin: 0 0 10px;
        padding-bottom: 4px;
        border-bottom: 1px solid #e5e7eb;
      }

      table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
      }

      th,
      td {
        padding: 8px 10px;
        border: 1px solid #d1d5db;
        text-align: left;
        vertical-align: top;
      }

      th {
        background: #6b0f45;
        color: #fff;
        font-weight: 600;
      }

      tr:nth-child(even) td {
        background: #fafafa;
      }

      tr.total-row td {
        background: #fdf4f8;
        font-weight: 700;
        border-top: 2px solid #6b0f45;
      }

      .empty {
        text-align: center;
        color: #6b7280;
        padding: 16px;
      }

      @media print {
        body {
          background: #fff;
          padding: 0;
        }

        .toolbar {
          display: none !important;
        }

        .doc-page {
          box-shadow: none;
          border-radius: 0;
          padding: 18px 24px;
          max-width: 100%;
        }
      }
    </style>
  </head>

  <body>
    <div class="toolbar">
      <button type="button" class="btn" onclick="window.print()">Save as PDF / Print</button>
      <a class="btn secondary" href="javascript:history.back()">Back</a>
    </div>

    <article class="doc-page">
      <header class="doc-header">
        <div class="doc-brand">SweetCraft Cakes</div>
        <h1 class="doc-title"><?= h_doc($docTitle) ?></h1>
        <div class="doc-meta"><?= h_doc($subtitle) ?></div>
      </header>

      <?php if (!empty($summaryItems)): ?>
        <section class="meta-grid">
          <?php foreach ($summaryItems as $item): ?>
            <div>
              <span class="meta-label"><?= h_doc($item['label'] ?? '') ?></span>
              <span class="meta-value"><?= h_doc($item['value'] ?? '') ?></span>
            </div>
          <?php endforeach; ?>
        </section>
      <?php endif; ?>

      <?php foreach ($sections as $sec): ?>
        <section class="section">
          <h2><?= h_doc($sec['heading'] ?? '') ?></h2>
          <table>
            <thead>
              <tr>
                <?php foreach (($sec['headers'] ?? []) as $hCol): ?>
                  <th><?= h_doc($hCol) ?></th>
                <?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($sec['rows'])): ?>
                <tr>
                  <td colspan="<?= max(1, count($sec['headers'] ?? [])) ?>" class="empty">
                    <?= h_doc($sec['empty'] ?? 'No records available.') ?>
                  </td>
                </tr>
              <?php else: ?>
                <?php foreach ($sec['rows'] as $r): ?>
                  <?php $isTotal = !empty($r['__is_total']);
                  unset($r['__is_total']); ?>
                  <tr class="<?= $isTotal ? 'total-row' : '' ?>">
                    <?php foreach (array_values($r) as $cell): ?>
                      <td><?= h_doc($cell ?? '') ?></td>
                    <?php endforeach; ?>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </section>
      <?php endforeach; ?>
    </article>

    <script>
      window.addEventListener("load", () => {
        setTimeout(() => window.print(), 200);
      });
    </script>
  </body>

  </html>
  <?php
  exit;
}

/**
 * Outputs a multi-sheet Microsoft Excel XML (.xls) workbook.
 */
function output_excel_workbook(string $filename, array $sheets): void
{
  header('Content-Type: application/vnd.ms-excel; charset=utf-8');
  header('Content-Disposition: attachment; filename="' . $filename . '"');
  header('Cache-Control: max-age=0');
  header('Pragma: public');

  echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
  echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
  echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
  echo ' xmlns:o="urn:schemas-microsoft-com:office:office"' . "\n";
  echo ' xmlns:x="urn:schemas-microsoft-com:office:excel"' . "\n";
  echo ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";

  echo '<Styles>' . "\n";
  echo '  <Style ss:ID="Default" ss:Name="Normal"><Font ss:FontName="Calibri" ss:Size="11"/></Style>' . "\n";
  echo '  <Style ss:ID="Title"><Font ss:FontName="Calibri" ss:Size="14" ss:Bold="1" ss:Color="#6B0F45"/></Style>' . "\n";
  echo '  <Style ss:ID="Subtitle"><Font ss:FontName="Calibri" ss:Size="10" ss:Italic="1" ss:Color="#555555"/></Style>' . "\n";
  echo '  <Style ss:ID="Header"><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#6B0F45" ss:Pattern="Solid"/></Style>' . "\n";
  echo '  <Style ss:ID="Currency"><NumberFormat ss:Format="#,##0.00"/></Style>' . "\n";
  echo '  <Style ss:ID="BoldTotal"><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1"/><NumberFormat ss:Format="#,##0.00"/></Style>' . "\n";
  echo '  <Style ss:ID="BoldLabel"><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1"/></Style>' . "\n";
  echo '</Styles>' . "\n";

  foreach ($sheets as $sheet) {
    $sheetName = substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', (string) ($sheet['name'] ?? 'Sheet')), 0, 31) ?: 'Sheet';
    $title = (string) ($sheet['title'] ?? '');
    $subtitle = (string) ($sheet['subtitle'] ?? '');
    $headers = $sheet['headers'] ?? [];
    $rows = $sheet['rows'] ?? [];
    $numericCols = $sheet['numeric_cols'] ?? [];
    $currencyCols = $sheet['currency_cols'] ?? [];

    $colWidths = [];
    foreach ($headers as $cIdx => $hText) {
      $colWidths[$cIdx] = max(14, strlen((string) $hText) + 5);
    }
    foreach ($rows as $r) {
      foreach (array_values($r) as $cIdx => $cellVal) {
        $len = strlen((string) $cellVal) + 4;
        if (!isset($colWidths[$cIdx]) || $len > $colWidths[$cIdx]) {
          $colWidths[$cIdx] = min(48, max(14, $len));
        }
      }
    }

    echo '<Worksheet ss:Name="' . xml_escape($sheetName) . '">' . "\n";
    echo '  <Table>' . "\n";
    foreach ($colWidths as $w) {
      echo '    <Column ss:AutoFitWidth="0" ss:Width="' . (int) ($w * 6.2) . '"/>' . "\n";
    }

    if ($title !== '') {
      echo '    <Row><Cell ss:StyleID="Title"><Data ss:Type="String">' . xml_escape($title) . '</Data></Cell></Row>' . "\n";
    }
    if ($subtitle !== '') {
      echo '    <Row><Cell ss:StyleID="Subtitle"><Data ss:Type="String">' . xml_escape($subtitle) . '</Data></Cell></Row>' . "\n";
    }
    if ($title !== '' || $subtitle !== '') {
      echo '    <Row></Row>' . "\n";
    }

    if (!empty($headers)) {
      echo '    <Row>' . "\n";
      foreach ($headers as $hText) {
        echo '      <Cell ss:StyleID="Header"><Data ss:Type="String">' . xml_escape((string) $hText) . '</Data></Cell>' . "\n";
      }
      echo '    </Row>' . "\n";
    }

    foreach ($rows as $r) {
      $isTotalRow = !empty($r['__is_total']);
      unset($r['__is_total']);
      echo '    <Row>' . "\n";
      foreach (array_values($r) as $cIdx => $val) {
        $val = sanitize_cell_value($val);
        $isCurrency = in_array($cIdx, $currencyCols, true);
        $isNum = $isCurrency || in_array($cIdx, $numericCols, true);

        if ($isNum && $val !== null && $val !== '' && is_numeric($val)) {
          $styleAttr = $isTotalRow ? ' ss:StyleID="BoldTotal"' : ($isCurrency ? ' ss:StyleID="Currency"' : '');
          echo '      <Cell' . $styleAttr . '><Data ss:Type="Number">' . (float) $val . '</Data></Cell>' . "\n";
        } else {
          $styleAttr = $isTotalRow ? ' ss:StyleID="BoldLabel"' : '';
          echo '      <Cell' . $styleAttr . '><Data ss:Type="String">' . xml_escape((string) ($val ?? '')) . '</Data></Cell>' . "\n";
        }
      }
      echo '    </Row>' . "\n";
    }

    echo '  </Table>' . "\n";
    echo '</Worksheet>' . "\n";
  }

  echo '</Workbook>' . "\n";
  exit;
}

// 1. Individual Customer Report (?type=customer&customer_id=X)
if ($type === 'customer') {
  $customerId = filter_input(INPUT_GET, 'customer_id', FILTER_VALIDATE_INT);
  if (!$customerId || $customerId < 1) {
    http_response_code(400);
    exit('Valid customer_id is required.');
  }

  $cStmt = $conn->prepare("SELECT user_id, full_name, email, phone, is_verified, created_at FROM users WHERE user_id = ? AND role = 'customer' LIMIT 1");
  $cStmt->bind_param('i', $customerId);
  $cStmt->execute();
  $customer = $cStmt->get_result()->fetch_assoc();
  $cStmt->close();

  if (!$customer) {
    http_response_code(404);
    exit('Customer not found.');
  }

  $orderRows = [];
  $pdfOrderRows = [];
  $totalOrderValue = 0.0;
  $orderCount = 0;

  $oStmt = $conn->prepare(
    "SELECT o.order_id, o.flavor, o.size, o.custom_message, o.price, o.pickup_date, o.status, o.created_at,
            COALESCE(p.status, 'Unpaid') AS payment_status,
            COALESCE(p.payment_method, '-') AS payment_method,
            COALESCE(p.transaction_reference, '-') AS transaction_reference
     FROM orders o
     LEFT JOIN payments p ON p.order_id = o.order_id AND p.status = 'Completed'
     WHERE o.user_id = ?
     ORDER BY o.created_at DESC"
  );
  $oStmt->bind_param('i', $customerId);
  $oStmt->execute();
  $oRes = $oStmt->get_result();
  while ($row = $oRes->fetch_assoc()) {
    $orderCount++;
    if (!in_array($row['status'], ['Rejected', 'Cancelled'], true)) {
      $totalOrderValue += (float) $row['price'];
    }
    $orderRows[] = [
      (int) $row['order_id'],
      $row['flavor'],
      $row['size'],
      $row['custom_message'] ?? '',
      (float) $row['price'],
      $row['pickup_date'],
      $row['status'],
      $row['payment_status'],
      $row['payment_method'],
      $row['transaction_reference'],
      $row['created_at'],
    ];
    $pdfOrderRows[] = [
      '#' . (int) $row['order_id'],
      $row['flavor'] . ' (' . $row['size'] . ')',
      $row['custom_message'] ?? '',
      fmt_kes($row['price']),
      $row['pickup_date'],
      $row['status'],
      $row['payment_status'] . ($row['transaction_reference'] !== '-' ? ' (' . $row['transaction_reference'] . ')' : ''),
    ];
  }
  $oStmt->close();

  $paymentRows = [];
  $pdfPaymentRows = [];
  $totalPaid = 0.0;

  $pStmt = $conn->prepare(
    "SELECT p.payment_id, p.order_id, o.flavor, o.size, p.amount, p.payment_method, p.transaction_reference, p.status, p.paid_at
     FROM payments p
     INNER JOIN orders o ON o.order_id = p.order_id
     WHERE o.user_id = ?
     ORDER BY p.paid_at DESC"
  );
  $pStmt->bind_param('i', $customerId);
  $pStmt->execute();
  $pRes = $pStmt->get_result();
  while ($pRow = $pRes->fetch_assoc()) {
    if ($pRow['status'] === 'Completed') {
      $totalPaid += (float) $pRow['amount'];
    }
    $paymentRows[] = [
      (int) $pRow['payment_id'],
      (int) $pRow['order_id'],
      $pRow['flavor'] . ' (' . $pRow['size'] . ')',
      (float) $pRow['amount'],
      $pRow['payment_method'],
      $pRow['transaction_reference'],
      $pRow['status'],
      $pRow['paid_at'],
    ];
    $pdfPaymentRows[] = [
      '#' . (int) $pRow['payment_id'],
      '#' . (int) $pRow['order_id'],
      $pRow['flavor'] . ' (' . $pRow['size'] . ')',
      fmt_kes($pRow['amount']),
      $pRow['payment_method'],
      $pRow['transaction_reference'],
      $pRow['status'],
      $pRow['paid_at'],
    ];
  }
  $pStmt->close();

  if ($format === 'pdf') {
    if (!empty($pdfOrderRows)) {
      $pdfOrderRows[] = ['__is_total' => true, '', 'Active Orders Total', fmt_kes($totalOrderValue), '', '', ''];
    }
    if (!empty($pdfPaymentRows)) {
      $pdfPaymentRows[] = ['__is_total' => true, '', '', 'Completed Payments Total', fmt_kes($totalPaid), '', '', ''];
    }

    render_word_pdf_document(
      'Customer Report — ' . $customer['full_name'],
      'Customer #' . (int) $customer['user_id'] . ' · ' . $customer['email'] . ' · ' . $customer['phone'] . ' · Generated ' . date('d M Y, H:i'),
      [
        ['label' => 'Customer Name', 'value' => $customer['full_name']],
        ['label' => 'Total Orders', 'value' => (string) $orderCount],
        ['label' => 'Active Order Value', 'value' => fmt_kes($totalOrderValue)],
        ['label' => 'Total Paid', 'value' => fmt_kes($totalPaid)],
      ],
      [
        [
          'heading' => 'Order History',
          'headers' => ['Order', 'Cake & Size', 'Custom Message', 'Price', 'Pickup Date', 'Status', 'Payment'],
          'rows' => $pdfOrderRows,
          'empty' => 'No orders found for this customer.',
        ],
        [
          'heading' => 'Payment History',
          'headers' => ['Payment', 'Order', 'Cake', 'Amount', 'Method', 'Reference', 'Status', 'Paid At'],
          'rows' => $pdfPaymentRows,
          'empty' => 'No payment records found for this customer.',
        ],
      ]
    );
  }

  if (!empty($orderRows)) {
    $orderRows[] = ['__is_total' => true, '', '', '', 'Active Orders Total', $totalOrderValue, '', '', '', '', '', ''];
  }
  if (!empty($paymentRows)) {
    $paymentRows[] = ['__is_total' => true, '', '', 'Completed Payments Total', $totalPaid, '', '', '', ''];
  }

  $safeSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', strtolower((string) $customer['full_name']));
  $safeSlug = trim($safeSlug, '_') ?: ('customer_' . $customerId);

  output_excel_workbook('sweetcraft_customer_' . $safeSlug . '.xls', [
    [
      'name' => 'Customer Summary',
      'title' => 'SweetCraft Cakes — Individual Customer Report',
      'subtitle' => 'Generated on ' . date('Y-m-d H:i'),
      'headers' => ['Field', 'Value'],
      'currency_cols' => [],
      'rows' => [
        ['Customer ID', '#' . (int) $customer['user_id']],
        ['Full Name', $customer['full_name']],
        ['Email', $customer['email']],
        ['Phone', $customer['phone']],
        ['Registered Date', $customer['created_at']],
        ['Total Orders', $orderCount],
        ['Active Order Value (KES)', number_format($totalOrderValue, 2)],
        ['Total Paid (KES)', number_format($totalPaid, 2)],
      ],
    ],
    [
      'name' => 'Order History',
      'title' => 'Order History — ' . $customer['full_name'],
      'subtitle' => 'All bookings placed by this customer',
      'headers' => ['Order ID', 'Flavor', 'Size', 'Custom Message', 'Price (KES)', 'Pickup Date', 'Order Status', 'Payment Status', 'Method', 'Transaction Ref', 'Created At'],
      'numeric_cols' => [0],
      'currency_cols' => [4],
      'rows' => $orderRows,
    ],
    [
      'name' => 'Payment History',
      'title' => 'Payments — ' . $customer['full_name'],
      'subtitle' => 'Transaction records linked to this customer',
      'headers' => ['Payment ID', 'Order ID', 'Cake', 'Amount (KES)', 'Payment Method', 'Transaction Reference', 'Status', 'Paid At'],
      'numeric_cols' => [0, 1],
      'currency_cols' => [3],
      'rows' => $paymentRows,
    ],
  ]);
}

// 2. Standard Admin Reports (Orders, Payments, Customers) — PDF, Excel (.xls), or CSV
$reports = [
  'orders' => [
    'csv_filename' => 'sweetcraft_orders_report.csv',
    'xls_filename' => 'sweetcraft_orders_report.xls',
    'title' => 'SweetCraft Cakes — Orders Report',
    'sql' => "SELECT o.order_id, u.full_name AS customer_name, u.email, u.phone, o.flavor, o.size, o.custom_message, o.price, o.pickup_date, o.status, o.created_at FROM orders o INNER JOIN users u ON u.user_id = o.user_id ORDER BY o.created_at DESC",
    'headers' => ['Order ID', 'Customer Name', 'Email', 'Phone', 'Cake Flavor', 'Size', 'Custom Message', 'Price (KES)', 'Pickup Date', 'Order Status', 'Order Created'],
    'numeric_cols' => [0],
    'currency_cols' => [7],
  ],
  'payments' => [
    'csv_filename' => 'sweetcraft_payments_revenue_report.csv',
    'xls_filename' => 'sweetcraft_payments_revenue_report.xls',
    'title' => 'SweetCraft Cakes — Payments & Revenue Report',
    'sql' => "SELECT p.payment_id, o.order_id, u.full_name AS customer_name, u.email, p.amount, p.payment_method, p.transaction_reference, p.status, p.paid_at FROM payments p INNER JOIN orders o ON o.order_id = p.order_id INNER JOIN users u ON u.user_id = o.user_id ORDER BY p.paid_at DESC",
    'headers' => ['Payment ID', 'Order ID', 'Customer Name', 'Email', 'Amount (KES)', 'Payment Method', 'Transaction Reference', 'Payment Status', 'Payment Date'],
    'numeric_cols' => [0, 1],
    'currency_cols' => [4],
  ],
  'customers' => [
    'csv_filename' => 'sweetcraft_customers_report.csv',
    'xls_filename' => 'sweetcraft_customers_report.xls',
    'title' => 'SweetCraft Cakes — Customers Report',
    'sql' => "SELECT u.user_id, u.full_name, u.email, u.phone, COUNT(o.order_id) AS total_orders, COALESCE(SUM(CASE WHEN p.status = 'Completed' THEN p.amount ELSE 0 END), 0) AS total_paid, u.created_at FROM users u LEFT JOIN orders o ON o.user_id = u.user_id LEFT JOIN payments p ON p.order_id = o.order_id AND p.status = 'Completed' WHERE u.role = 'customer' GROUP BY u.user_id ORDER BY u.created_at DESC",
    'headers' => ['Customer ID', 'Full Name', 'Email', 'Phone', 'Total Orders', 'Total Paid (KES)', 'Registered At'],
    'numeric_cols' => [0, 4],
    'currency_cols' => [5],
  ],
];

if (!isset($reports[$type])) {
  http_response_code(400);
  exit('Invalid report type.');
}

$report = $reports[$type];
$result = $conn->query($report['sql']);
if (!$result) {
  http_response_code(500);
  exit('Could not generate report.');
}

$dataRows = [];
while ($row = $result->fetch_assoc()) {
  $dataRows[] = array_values($row);
}

if ($format === 'pdf') {
  $pdfRows = [];
  $sumActive = 0.0;
  $sumCompleted = 0.0;
  $sumCustomerPaid = 0.0;

  foreach ($dataRows as $r) {
    $displayRow = $r;
    if ($type === 'orders') {
      if (!in_array((string) ($r[9] ?? ''), ['Rejected', 'Cancelled'], true)) {
        $sumActive += (float) ($r[7] ?? 0);
      }
      $displayRow[7] = fmt_kes($r[7] ?? 0);
    } elseif ($type === 'payments') {
      if ((string) ($r[7] ?? '') === 'Completed') {
        $sumCompleted += (float) ($r[4] ?? 0);
      }
      $displayRow[4] = fmt_kes($r[4] ?? 0);
    } elseif ($type === 'customers') {
      $sumCustomerPaid += (float) ($r[5] ?? 0);
      $displayRow[5] = fmt_kes($r[5] ?? 0);
    }
    $pdfRows[] = $displayRow;
  }

  $summaryCards = [
    ['label' => 'Total Records', 'value' => (string) count($dataRows)],
    ['label' => 'Generated', 'value' => date('d M Y, H:i')],
  ];

  if ($type === 'orders') {
    $summaryCards[] = ['label' => 'Active Orders Value', 'value' => fmt_kes($sumActive)];
    if (!empty($pdfRows)) {
      $pdfRows[] = ['__is_total' => true, '', '', '', '', '', '', 'Total Active Value', fmt_kes($sumActive), '', ''];
    }
  } elseif ($type === 'payments') {
    $summaryCards[] = ['label' => 'Completed Revenue', 'value' => fmt_kes($sumCompleted)];
    if (!empty($pdfRows)) {
      $pdfRows[] = ['__is_total' => true, '', '', '', 'Completed Revenue', fmt_kes($sumCompleted), '', '', ''];
    }
  } elseif ($type === 'customers') {
    $summaryCards[] = ['label' => 'Total Customer Payments', 'value' => fmt_kes($sumCustomerPaid)];
    if (!empty($pdfRows)) {
      $pdfRows[] = ['__is_total' => true, '', '', '', '', 'Total Paid', fmt_kes($sumCustomerPaid), ''];
    }
  }

  render_word_pdf_document(
    $report['title'],
    'Generated on ' . date('d M Y, H:i'),
    $summaryCards,
    [
      [
        'heading' => ucfirst($type) . ' Records',
        'headers' => $report['headers'],
        'rows' => $pdfRows,
        'empty' => 'No records found.',
      ],
    ]
  );
}

if ($format === 'xlsx' || $format === 'xls') {
  $summaryRows = [
    ['Report Type', ucfirst($type)],
    ['Generated At', date('Y-m-d H:i')],
    ['Total Records', count($dataRows)],
  ];

  if ($type === 'orders') {
    $sumPrice = 0.0;
    foreach ($dataRows as $r) {
      if (!in_array((string) ($r[9] ?? ''), ['Rejected', 'Cancelled'], true)) {
        $sumPrice += (float) ($r[7] ?? 0);
      }
    }
    $summaryRows[] = ['Active Orders Value (KES)', number_format($sumPrice, 2)];
    if (!empty($dataRows)) {
      $dataRows[] = ['__is_total' => true, '', '', '', '', '', '', 'Total Active Value', $sumPrice, '', '', ''];
    }
  } elseif ($type === 'payments') {
    $sumCompleted = 0.0;
    foreach ($dataRows as $r) {
      if ((string) ($r[7] ?? '') === 'Completed') {
        $sumCompleted += (float) ($r[4] ?? 0);
      }
    }
    $summaryRows[] = ['Completed Revenue (KES)', number_format($sumCompleted, 2)];
    if (!empty($dataRows)) {
      $dataRows[] = ['__is_total' => true, '', '', '', 'Completed Revenue', $sumCompleted, '', '', '', ''];
    }
  } elseif ($type === 'customers') {
    $sumCustomerPaid = 0.0;
    foreach ($dataRows as $r) {
      $sumCustomerPaid += (float) ($r[5] ?? 0);
    }
    $summaryRows[] = ['Total Customer Payments (KES)', number_format($sumCustomerPaid, 2)];
    if (!empty($dataRows)) {
      $dataRows[] = ['__is_total' => true, '', '', '', '', 'Total Paid', $sumCustomerPaid, ''];
    }
  }

  output_excel_workbook($report['xls_filename'], [
    [
      'name' => ucfirst($type) . ' Data',
      'title' => $report['title'],
      'subtitle' => 'Generated on ' . date('Y-m-d H:i'),
      'headers' => $report['headers'],
      'numeric_cols' => $report['numeric_cols'],
      'currency_cols' => $report['currency_cols'],
      'rows' => $dataRows,
    ],
    [
      'name' => 'Summary',
      'title' => $report['title'] . ' — Summary',
      'subtitle' => 'Overview metrics',
      'headers' => ['Metric', 'Value'],
      'rows' => $summaryRows,
    ],
  ]);
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $report['csv_filename'] . '"');
header('Pragma: no-cache');
$output = fopen('php://output', 'w');
fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, $report['headers']);
foreach ($dataRows as $row) {
  foreach ($row as $idx => $value) {
    $row[$idx] = sanitize_cell_value($value);
  }
  fputcsv($output, $row);
}
fclose($output);
exit;