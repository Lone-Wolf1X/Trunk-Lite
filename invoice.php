<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/includes/invoice_helper.php';

$pdo = db();
$orderId = (int) ($_GET['order_id'] ?? 0);
$orderNo = trim((string) ($_GET['order_no'] ?? ''));
$token = trim((string) ($_GET['token'] ?? ''));

if ($orderId <= 0 && $orderNo !== '') {
    $st = $pdo->prepare('SELECT order_id FROM orders WHERE order_number = ? LIMIT 1');
    $st->execute([$orderNo]);
    $orderId = (int) ($st->fetchColumn() ?: 0);
}

$orderRow = null;
if ($orderId > 0) {
    $st = $pdo->prepare('SELECT * FROM orders WHERE order_id = ? LIMIT 1');
    $st->execute([$orderId]);
    $orderRow = $st->fetch(PDO::FETCH_ASSOC);
}
if (!$orderRow) {
    http_response_code(404);
    exit('Invoice not found.');
}

// Authorization: Admin, owning Customer, owning Seller, or valid HMAC token (from mobile app)
$onlyVendorId = null;
$authorized = false;
if (is_admin()) {
    $authorized = true;
} elseif (is_seller()) {
    $onlyVendorId = (int) $_SESSION['vendor_id'];
    $authorized = true;
} elseif (!empty($_SESSION['customer_id']) && (int) $_SESSION['customer_id'] === (int) $orderRow['customer_id']) {
    $authorized = true;
} elseif ($token !== '' && verify_payment_token($orderRow, $token)) {
    $authorized = true;
    if (!empty($_GET['vendor_id'])) {
        $onlyVendorId = (int) $_GET['vendor_id'];
    }
}

if (!$authorized) {
    http_response_code(403);
    exit('Access denied.');
}

$data = build_order_invoices($pdo, $orderId, $onlyVendorId);
if (!$data) {
    http_response_code(404);
    exit('No invoice items found.');
}
$o = $data['order'];
$invoices = $data['invoices'];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Invoice <?= e($o['order_number']) ?> — TRUNK</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background: #f3f4f6; font-family: system-ui, -apple-system, sans-serif; }
    .inv-sheet { background: #fff; max-width: 820px; margin: 20px auto; padding: 32px; border-radius: 12px; border: 1px solid #e5e7eb; }
    @media print {
      body { background: #fff; }
      .no-print { display: none !important; }
      .inv-sheet { border: none; margin: 0; padding: 16px; page-break-after: always; }
      .inv-sheet:last-child { page-break-after: auto; }
    }
  </style>
</head>
<body>
  <div class="container py-3 no-print text-center">
    <button onclick="window.print()" class="btn btn-success rounded-pill px-4 fw-semibold">Print / Save as PDF</button>
    <button onclick="window.close()" class="btn btn-outline-secondary rounded-pill px-3 ms-2">Close</button>
  </div>

  <?php foreach ($invoices as $inv): ?>
    <div class="inv-sheet">
      <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
        <div>
          <h1 class="h4 fw-bold mb-1"><?= e($inv['seller_name']) ?></h1>
          <div class="small text-muted">
            <?php if ($inv['is_vat']): ?>
              <span class="badge bg-primary">TAX INVOICE (13% VAT)</span>
              <span class="ms-2"><strong>VAT No:</strong> <?= e($inv['vat_no']) ?></span>
            <?php else: ?>
              <span class="badge bg-secondary">PAN BILL (0% VAT)</span>
            <?php endif; ?>
            <?php if ($inv['pan_no'] !== ''): ?>
              <span class="ms-2"><strong>PAN:</strong> <?= e($inv['pan_no']) ?></span>
            <?php endif; ?>
          </div>
          <?php if ($inv['seller_addr'] !== ''): ?>
            <div class="small text-muted mt-1"><?= e($inv['seller_addr']) ?></div>
          <?php endif; ?>
        </div>
        <div class="text-end small">
          <div class="fw-bold fs-6"><?= e($inv['invoice_no']) ?></div>
          <div>Order: <strong><?= e($o['order_number']) ?></strong></div>
          <div>Date: <?= e(date('M d, Y', strtotime((string) $o['created_at']))) ?></div>
          <div>Payment: <span class="text-uppercase fw-semibold"><?= e(str_replace('_', ' ', (string) $o['payment_type'])) ?></span> (<?= e((string) $o['payment_status']) ?>)</div>
        </div>
      </div>

      <div class="row mb-3 small">
        <div class="col-6">
          <div class="text-muted text-uppercase fw-bold" style="font-size:11px;">Billed / Shipped To</div>
          <div class="fw-bold"><?= e((string) $o['ship_name']) ?></div>
          <div><?= e((string) $o['ship_phone']) ?></div>
          <div><?= e((string) $o['ship_address']) ?>, <?= e((string) $o['ship_city']) ?></div>
        </div>
        <div class="col-6 text-end">
          <div class="text-muted text-uppercase fw-bold" style="font-size:11px;">Marketplace Facilitator</div>
          <div class="fw-bold">TRUNK (Made in Nepal 🇳🇵)</div>
          <div class="text-muted">Developed &amp; Managed by NextGen Innovations</div>
        </div>
      </div>

      <table class="table table-bordered table-sm small align-middle mb-3">
        <thead class="table-light">
          <tr>
            <th>#</th>
            <th>Product / SKU</th>
            <th class="text-center">Qty</th>
            <th class="text-end">Unit Price</th>
            <th class="text-end">Taxable</th>
            <th class="text-end">VAT (13%)</th>
            <th class="text-end">Total (NPR)</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($inv['items'] as $idx => $it): ?>
            <tr>
              <td><?= $idx + 1 ?></td>
              <td>
                <div class="fw-semibold"><?= e($it['product_name']) ?></div>
                <?php if ($it['sku'] !== ''): ?><div class="text-muted" style="font-size:11px;">SKU: <?= e($it['sku']) ?></div><?php endif; ?>
              </td>
              <td class="text-center"><?= (int) $it['quantity'] ?></td>
              <td class="text-end"><?= number_format($it['unit_price'], 2) ?></td>
              <td class="text-end"><?= number_format($it['taxable'], 2) ?></td>
              <td class="text-end"><?= number_format($it['vat'], 2) ?></td>
              <td class="text-end fw-bold"><?= number_format($it['line_total'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div class="row justify-content-end small">
        <div class="col-md-5">
          <table class="table table-sm mb-0">
            <tr><td>Taxable Amount:</td><td class="text-end fw-semibold">NPR <?= number_format($inv['taxable_total'], 2) ?></td></tr>
            <tr><td>13% VAT:</td><td class="text-end fw-semibold">NPR <?= number_format($inv['vat_total'], 2) ?></td></tr>
            <?php if (count($invoices) === 1 && (float) $o['discount_npr'] > 0): ?>
              <tr><td>Discount:</td><td class="text-end text-danger">- NPR <?= number_format((float) $o['discount_npr'], 2) ?></td></tr>
            <?php endif; ?>
            <?php if (count($invoices) === 1 && (float) $o['delivery_fee_npr'] > 0): ?>
              <tr><td>Delivery Fee:</td><td class="text-end">NPR <?= number_format((float) $o['delivery_fee_npr'], 2) ?></td></tr>
            <?php endif; ?>
            <tr class="table-light fw-bold fs-6">
              <td>Total Payable:</td>
              <td class="text-end">NPR <?= number_format(count($invoices) === 1 ? (float) $o['total_npr'] : $inv['grand_total'], 2) ?></td>
            </tr>
          </table>
        </div>
      </div>

      <div class="border-top pt-3 mt-4 small text-muted d-flex justify-content-between">
        <span>Seller Copy / Customer Copy — Electronic Invoice</span>
        <span>Thank you for shopping Made in Nepal 🇳🇵</span>
      </div>
    </div>
  <?php endforeach; ?>
</body>
</html>
