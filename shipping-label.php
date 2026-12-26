<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/includes/invoice_helper.php';

$pdo = db();
$orderId = (int) ($_GET['order_id'] ?? 0);
$token = trim((string) ($_GET['token'] ?? ''));

$st = $pdo->prepare('SELECT * FROM orders WHERE order_id = ? LIMIT 1');
$st->execute([$orderId]);
$orderRow = $st->fetch(PDO::FETCH_ASSOC);
if (!$orderRow) {
    http_response_code(404);
    exit('Order not found.');
}

$onlyVendorId = null;
$authorized = false;
if (is_admin()) {
    $authorized = true;
} elseif (is_seller()) {
    $onlyVendorId = (int) $_SESSION['vendor_id'];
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
    exit('No items found.');
}
$o = $data['order'];
$invoices = $data['invoices'];
$isCod = ($o['payment_type'] ?? '') === 'cod';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Shipping Label <?= e($o['order_number']) ?> — TRUNK</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
  <style>
    body { background: #f3f4f6; font-family: system-ui, -apple-system, sans-serif; }
    .lbl-card { background: #fff; width: 4in; min-height: 5.5in; margin: 18px auto; padding: 16px; border: 2px solid #111827; border-radius: 8px; }
    @media print {
      body { background: #fff; }
      .no-print { display: none !important; }
      .lbl-card { margin: 0 auto; page-break-after: always; }
      .lbl-card:last-child { page-break-after: auto; }
    }
  </style>
</head>
<body>
  <div class="container py-3 no-print text-center">
    <button onclick="window.print()" class="btn btn-dark rounded-pill px-4 fw-semibold">Print Sticker / Label</button>
    <button onclick="window.close()" class="btn btn-outline-secondary rounded-pill px-3 ms-2">Close</button>
  </div>

  <?php foreach ($invoices as $idx => $inv): ?>
    <div class="lbl-card">
      <div class="d-flex justify-content-between align-items-center border-bottom border-dark pb-2 mb-2">
        <div>
          <div class="fw-bold fs-5">TRUNK.</div>
          <div style="font-size:10px;">Made in Nepal 🇳🇵</div>
        </div>
        <div class="text-end">
          <span class="badge <?= $isCod ? 'bg-danger' : 'bg-success' ?> fs-6">
            <?= $isCod ? ('COD: NPR ' . number_format((float) $o['total_npr'], 0)) : 'PREPAID' ?>
          </span>
        </div>
      </div>

      <div class="text-center border-bottom border-dark pb-2 mb-2">
        <svg class="barcode-svg" jsbarcode-value="<?= e($o['order_number']) ?>" jsbarcode-height="46" jsbarcode-width="1.6" jsbarcode-fontSize="13"></svg>
        <div style="font-size:11px;" class="fw-bold"><?= e($inv['invoice_no']) ?></div>
      </div>

      <div class="mb-2 border-bottom border-dark pb-2" style="font-size:12px;">
        <div class="fw-bold text-uppercase" style="font-size:10px;">Deliver To:</div>
        <div class="fw-bold fs-6"><?= e((string) $o['ship_name']) ?></div>
        <div><strong>Phone:</strong> <?= e((string) $o['ship_phone']) ?></div>
        <div><?= e((string) $o['ship_address']) ?>, <?= e((string) $o['ship_city']) ?></div>
        <?php if (!empty($o['landmark'])): ?><div>Landmark: <?= e((string) $o['landmark']) ?></div><?php endif; ?>
      </div>

      <div class="mb-2 border-bottom border-dark pb-2" style="font-size:11px;">
        <div class="fw-bold text-uppercase" style="font-size:10px;">Items (<?= count($inv['items']) ?>):</div>
        <?php foreach ($inv['items'] as $it): ?>
          <div class="d-flex justify-content-between">
            <span class="text-truncate" style="max-width:220px;"><?= e($it['product_name']) ?></span>
            <strong>&times;<?= (int) $it['quantity'] ?></strong>
          </div>
        <?php endforeach; ?>
      </div>

      <div style="font-size:10.5px;" class="d-flex justify-content-between">
        <div>
          <strong>From:</strong> <?= e($inv['seller_name']) ?><br>
          <?php if ($inv['pan_no'] !== ''): ?><span>PAN: <?= e($inv['pan_no']) ?></span><?php endif; ?>
        </div>
        <div class="text-end">
          <?php if (!empty($o['courier_name'])): ?><strong><?= e((string) $o['courier_name']) ?></strong><br><?php endif; ?>
          <span><?= e(date('Y-m-d', strtotime((string) $o['created_at']))) ?></span>
        </div>
      </div>
    </div>
  <?php endforeach; ?>

  <script>
    if (window.JsBarcode) { JsBarcode('.barcode-svg').init(); }
  </script>
</body>
</html>
