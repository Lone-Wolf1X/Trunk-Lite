<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/product_helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $newStatus = (string) ($_POST['order_status'] ?? '');
    $courier = trim((string) ($_POST['courier_name'] ?? ''));
    $tracking = trim((string) ($_POST['tracking_code'] ?? ''));
    $trackingUrl = safe_url(trim((string) ($_POST['tracking_url'] ?? '')), '');

    $allowed = ['confirmed', 'packed', 'dispatched', 'delivered'];
    if (!in_array($newStatus, $allowed, true)) {
        flash('error', 'Invalid status.');
        redirect('orders.php');
    }

    // Verify this seller has items in this order
    $chk = $pdo->prepare('SELECT o.* FROM orders o JOIN order_items oi ON o.order_id = oi.order_id WHERE o.order_id = ? AND oi.vendor_id = ? LIMIT 1');
    $chk->execute([$orderId, $vid]);
    $ord = $chk->fetch();

    if (!$ord) {
        flash('error', 'Order not found.');
        redirect('orders.php');
    }
    if ($ord['payment_type'] === 'pay_first' && $ord['payment_status'] !== 'verified') {
        flash('error', 'Payment is not verified yet by TRUNK Admin. Seller cannot confirm/pack/dispatch unverified Pay First orders.');
        redirect('orders.php');
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE orders SET order_status = ?, courier_name = ?, tracking_code = ?, tracking_url = ? WHERE order_id = ?')
            ->execute([$newStatus, $courier !== '' ? $courier : $ord['courier_name'], $tracking !== '' ? $tracking : $ord['tracking_code'], $trackingUrl !== '' ? $trackingUrl : $ord['tracking_url'], $orderId]);
        if ($newStatus === 'delivered') {
            credit_order_seller_earnings($pdo, $orderId);
        }
        $pdo->prepare('INSERT INTO order_logs (order_id, note) VALUES (?, ?)')
            ->execute([$orderId, "Seller updated status to {$newStatus}" . ($courier !== '' ? " via {$courier}" : '')]);
        $pdo->commit();
        flash('success', "Order {$ord['order_number']} updated to {$newStatus}.");
    } catch (PDOException $e) {
        $pdo->rollBack();
        flash('error', 'Could not update order: ' . $e->getMessage());
    }
    redirect('orders.php');
}

$oStmt = $pdo->prepare(
    'SELECT DISTINCT o.*
     FROM orders o
     JOIN order_items oi ON o.order_id = oi.order_id
     WHERE oi.vendor_id = ?
     ORDER BY o.created_at DESC'
);
$oStmt->execute([$vid]);
$orders = $oStmt->fetchAll();

$pageTitle = 'Seller Orders — TRUNK';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <h1 class="h3 fw-bold mb-4">My <span class="text-trunk-gradient">Orders</span></h1>

    <?php if (!$orders): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm"><p class="text-muted mb-0">No orders for your products yet.</p></div>
    <?php else: ?>
      <div class="d-grid gap-3">
        <?php foreach ($orders as $o): ?>
          <div class="bg-white border rounded-4 p-4 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
              <div>
                <div class="fw-bold fs-5" style="color:var(--trunk-blue);"><?= e($o['order_number']) ?></div>
                <div class="small text-muted"><?= e($o['ship_name']) ?> &middot; <?= e($o['ship_city']) ?>, <?= e($o['ship_address']) ?></div>
              </div>
              <div class="text-end">
                <span class="badge bg-secondary text-uppercase"><?= e($o['order_status']) ?></span>
                <span class="badge <?= $o['payment_status'] === 'verified' ? 'bg-success' : 'bg-warning text-dark' ?> text-uppercase"><?= e(str_replace('_', ' ', $o['payment_status'])) ?></span>
              </div>
            </div>

            <?php if ($o['payment_type'] === 'pay_first' && $o['payment_status'] !== 'verified'): ?>
              <div class="alert alert-warning py-2 small mb-0">Waiting for Admin payment verification before you can confirm &amp; pack.</div>
            <?php else: ?>
              <form method="post" action="orders.php" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <input type="hidden" name="order_id" value="<?= (int) $o['order_id'] ?>">
                <div class="col-md-2">
                  <label class="form-label small fw-semibold">Status</label>
                  <select name="order_status" class="form-select form-select-sm rounded-3">
                    <?php foreach (['confirmed', 'packed', 'dispatched', 'delivered'] as $st): ?>
                      <option value="<?= e($st) ?>" <?= $o['order_status'] === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-3">
                  <label class="form-label small fw-semibold">Courier Name</label>
                  <input type="text" name="courier_name" value="<?= e($o['courier_name'] ?? '') ?>" placeholder="Pathao / NCM" class="form-control form-control-sm rounded-3">
                </div>
                <div class="col-md-3">
                  <label class="form-label small fw-semibold">Tracking ID</label>
                  <input type="text" name="tracking_code" value="<?= e($o['tracking_code'] ?? '') ?>" class="form-control form-control-sm rounded-3">
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-semibold">Tracking Link</label>
                  <input type="url" name="tracking_url" value="<?= e($o['tracking_url'] ?? '') ?>" class="form-control form-control-sm rounded-3">
                </div>
                <div class="col-md-2">
                  <button type="submit" class="btn btn-trunk btn-sm w-100">Update</button>
                </div>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
