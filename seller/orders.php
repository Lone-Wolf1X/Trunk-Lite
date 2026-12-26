<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/product_helpers.php';
require_once __DIR__ . '/../includes/order_flow_helper.php';
require_once __DIR__ . '/../includes/delivery_helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$sellerUserId = (int) ($_SESSION['vendor_user_id'] ?? $vid);
$delegationEnabled = is_seller_order_delegation_enabled();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$delegationEnabled) {
        flash('error', 'Order processing is currently managed by TRUNK Admin. Seller order actions are disabled.');
        redirect('orders.php');
    }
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

    $chk = $pdo->prepare('SELECT o.order_id, o.payment_mode, o.payment_status FROM orders o JOIN order_items oi ON o.order_id = oi.order_id WHERE o.order_id = ? AND oi.vendor_id = ? LIMIT 1');
    $chk->execute([$orderId, $vid]);
    $ordRow = $chk->fetch(PDO::FETCH_ASSOC);
    if (!$ordRow) {
        flash('error', 'Order not found.');
        redirect('orders.php');
    }
    if (($ordRow['payment_mode'] ?? '') !== 'cod' && ($ordRow['payment_status'] ?? '') !== 'verified') {
        flash('error', 'Payment must be verified by TRUNK Admin before confirming this order.');
        redirect('orders.php');
    }

    $res = order_transition($pdo, $orderId, $newStatus, $sellerUserId, 'seller', null, [
        'courier_name'  => $courier,
        'tracking_code' => $tracking,
        'tracking_url'  => $trackingUrl,
    ]);
    flash($res['ok'] ? 'success' : 'error', $res['message']);
    redirect('orders.php');
}

$statusFilter = trim((string) ($_GET['status'] ?? ''));
$tabs = [
    ''           => 'All',
    'pending'    => 'Pending',
    'confirmed'  => 'Confirmed',
    'packed'     => 'Packed',
    'dispatched' => 'Dispatched',
    'delivered'  => 'Delivered',
    'cancelled'  => 'Cancelled',
];

$sql = 'SELECT DISTINCT o.*
        FROM orders o
        JOIN order_items oi ON o.order_id = oi.order_id
        WHERE oi.vendor_id = ?';
$params = [$vid];
if ($statusFilter !== '' && array_key_exists($statusFilter, $tabs)) {
    $sql .= ' AND o.order_status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY o.created_at DESC';

$oStmt = $pdo->prepare($sql);
$oStmt->execute($params);
$orders = $oStmt->fetchAll();

$couriers = get_courier_providers();

$pageTitle = 'Seller Orders — TRUNK';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <h1 class="h3 fw-bold mb-0">My <span class="text-trunk-gradient">Orders</span></h1>
      <span class="badge <?= $delegationEnabled ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?> px-3 py-2">
        <?= $delegationEnabled ? 'Seller Self-Processing Active' : 'Admin-Managed Orders (Read-Only)' ?>
      </span>
    </div>
    <?php if (!$delegationEnabled): ?>
      <div class="alert alert-info rounded-4 small mb-3">
        <i class="bi bi-info-circle me-1"></i>Order verification, confirmation, and dispatch are currently handled by <strong>TRUNK Admin</strong>. Once order delegation is enabled in the future, you will be able to confirm, pack, and dispatch directly here.
      </div>
    <?php endif; ?>

    <ul class="nav nav-pills gap-2 mb-4">
      <?php foreach ($tabs as $key => $label): ?>
        <li class="nav-item">
          <a class="nav-link rounded-pill py-1 px-3 <?= $statusFilter === $key ? 'active' : 'bg-white border text-dark' ?>" href="orders.php<?= $key !== '' ? '?status=' . e($key) : '' ?>">
            <?= e($label) ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>

    <?php if (!$orders): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm"><p class="text-muted mb-0">No orders found in this view.</p></div>
    <?php else: ?>
      <div class="d-grid gap-3">
        <?php foreach ($orders as $o):
          $oid = (int) $o['order_id'];
        ?>
          <div class="bg-white border rounded-4 p-4 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
              <div>
                <div class="d-flex align-items-center gap-2">
                  <a href="order-view.php?id=<?= $oid ?>" class="fw-bold fs-5 text-decoration-none" style="color:var(--trunk-blue);"><?= e($o['order_number']) ?></a>
                  <a href="../invoice.php?order_id=<?= $oid ?>" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm py-0 px-2 rounded-pill"><i class="bi bi-receipt me-1"></i>Invoice</a>
                  <a href="../shipping-label.php?order_id=<?= $oid ?>" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm py-0 px-2 rounded-pill"><i class="bi bi-upc-scan me-1"></i>Label</a>
                  <a href="order-view.php?id=<?= $oid ?>" class="btn btn-outline-primary btn-sm py-0 px-2 rounded-pill">Manage Order &rarr;</a>
                </div>
                <div class="small text-muted mt-1"><?= e($o['ship_name']) ?> &middot; <?= e($o['ship_city']) ?>, <?= e($o['ship_address']) ?></div>
              </div>
              <div class="text-end">
                <span class="badge bg-secondary text-uppercase"><?= e($o['order_status']) ?></span>
                <span class="badge <?= $o['payment_status'] === 'verified' ? 'bg-success' : 'bg-warning text-dark' ?> text-uppercase"><?= e(str_replace('_', ' ', $o['payment_status'])) ?></span>
              </div>
            </div>

            <?php if ($o['payment_type'] === 'pay_first' && $o['payment_status'] !== 'verified'): ?>
              <div class="alert alert-warning py-2 small mb-0">Waiting for Admin payment verification before you can pack &amp; dispatch.</div>
            <?php else: ?>
              <form method="post" action="orders.php" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <input type="hidden" name="order_id" value="<?= $oid ?>">
                <div class="col-md-2">
                  <label class="form-label small fw-semibold">Status</label>
                  <select name="order_status" class="form-select form-select-sm rounded-3">
                    <?php foreach (['confirmed', 'packed', 'dispatched', 'delivered'] as $st): ?>
                      <option value="<?= e($st) ?>" <?= $o['order_status'] === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-3">
                  <label class="form-label small fw-semibold">Courier</label>
                  <select name="courier_name" class="form-select form-select-sm rounded-3">
                    <option value="">-- Courier --</option>
                    <?php foreach ($couriers as $slug => $c): ?>
                      <option value="<?= e($slug) ?>" <?= ($o['courier_name'] === $slug || $o['courier_name'] === $c['name']) ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-3">
                  <label class="form-label small fw-semibold">Tracking ID</label>
                  <input type="text" name="tracking_code" value="<?= e($o['tracking_code'] ?? '') ?>" class="form-control form-control-sm rounded-3">
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-semibold">Tracking Link</label>
                  <input type="url" name="tracking_url" value="<?= e($o['tracking_url'] ?? '') ?>" placeholder="Auto if blank" class="form-control form-control-sm rounded-3">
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
