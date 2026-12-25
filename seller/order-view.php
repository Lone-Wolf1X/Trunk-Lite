<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/product_helpers.php';
require_once __DIR__ . '/../includes/order_flow_helper.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$sellerUserId = (int) ($_SESSION['vendor_user_id'] ?? $vid);
$orderId = (int) ($_GET['id'] ?? $_POST['order_id'] ?? 0);

if ($orderId <= 0) {
    flash('error', 'Invalid order ID.');
    redirect('orders.php');
}

$chk = $pdo->prepare('SELECT o.* FROM orders o JOIN order_items oi ON o.order_id = oi.order_id WHERE o.order_id = ? AND oi.vendor_id = ? LIMIT 1');
$chk->execute([$orderId, $vid]);
$order = $chk->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    flash('error', 'Order not found.');
    redirect('orders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'transition') {
        $newStatus = (string) ($_POST['new_status'] ?? '');
        if (!in_array($newStatus, ['confirmed', 'packed', 'dispatched', 'delivered'], true)) {
            flash('error', 'Invalid status transition for seller.');
            redirect('order-view.php?id=' . $orderId);
        }
        $extra = [
            'courier_name'      => trim((string) ($_POST['courier_name'] ?? '')),
            'tracking_code'     => trim((string) ($_POST['tracking_code'] ?? '')),
            'tracking_url'      => safe_url(trim((string) ($_POST['tracking_url'] ?? '')), ''),
            'delivery_estimate' => trim((string) ($_POST['delivery_estimate'] ?? '')),
        ];
        $res = order_transition($pdo, $orderId, $newStatus, $sellerUserId, 'seller', trim((string) ($_POST['reason'] ?? '')) ?: null, $extra);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        redirect('order-view.php?id=' . $orderId);
    }

    if ($action === 'add_tracking_event') {
        $eventType = (string) ($_POST['event_type'] ?? 'in_transit');
        $title = trim((string) ($_POST['event_title'] ?? ''));
        $desc = trim((string) ($_POST['event_description'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        if ($title === '') {
            flash('error', 'Event title is required.');
        } else {
            add_tracking_event($pdo, $orderId, $eventType, $title, $desc !== '' ? $desc : null, $location !== '' ? $location : null, 'manual');
            flash('success', 'Tracking event added.');
        }
        redirect('order-view.php?id=' . $orderId);
    }
}

$itemsStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? AND vendor_id = ?');
$itemsStmt->execute([$orderId, $vid]);
$items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

$trackingEvents = get_tracking_events($pdo, $orderId);
$couriers = get_courier_providers();

$steps = ['pending', 'confirmed', 'packed', 'dispatched', 'delivered'];
$currentStepIdx = array_search($order['order_status'], $steps, true);
$payBlocked = ($order['payment_type'] === 'pay_first' && $order['payment_status'] !== 'verified');

$pageTitle = 'Order ' . $order['order_number'] . ' — Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <a href="orders.php" class="small text-decoration-none text-muted">&larr; Back to Orders</a>
        <h1 class="h3 fw-bold mb-0 mt-1">Order <span class="text-trunk-gradient"><?= e($order['order_number']) ?></span></h1>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="badge bg-secondary text-uppercase fs-6"><?= e($order['order_status']) ?></span>
        <span class="badge <?= $order['payment_status'] === 'verified' ? 'bg-success' : 'bg-warning text-dark' ?> text-uppercase fs-6">
          <?= e(str_replace('_', ' ', $order['payment_status'])) ?>
        </span>
      </div>
    </div>

    <!-- Status Timeline -->
    <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
      <div class="small fw-bold text-uppercase text-muted mb-3">Order Progress</div>
      <?php if (in_array($order['order_status'], ['cancelled', 'rto'], true)): ?>
        <div class="alert alert-danger mb-0">
          <strong><?= e(strtoupper($order['order_status'])) ?></strong>
          <?php if (!empty($order['cancellation_reason'])): ?> — <?= e($order['cancellation_reason']) ?><?php endif; ?>
        </div>
      <?php else: ?>
        <div class="d-flex flex-wrap justify-content-between gap-2">
          <?php foreach ($steps as $idx => $st):
            $done = $currentStepIdx !== false && $idx <= $currentStepIdx;
          ?>
            <div class="flex-fill text-center p-2 rounded-3 border <?= $done ? 'bg-success bg-opacity-10 border-success text-success fw-bold' : 'bg-light text-muted' ?>">
              <div class="small text-uppercase"><?= e($st) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="row g-4">
      <div class="col-lg-7 d-grid gap-4 align-content-start">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Your Items in This Order</h2>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr class="small text-muted">
                  <th>Product</th>
                  <th class="text-end">Qty</th>
                  <th class="text-end">Unit</th>
                  <th class="text-end">Total</th>
                  <th class="text-end">Your Earning</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($items as $it): ?>
                  <tr>
                    <td class="fw-semibold"><?= e($it['product_name']) ?></td>
                    <td class="text-end"><?= (int) $it['quantity'] ?></td>
                    <td class="text-end"><?= money($it['unit_price_npr']) ?></td>
                    <td class="text-end"><?= money($it['line_total_npr']) ?></td>
                    <td class="text-end fw-semibold text-success"><?= money($it['seller_earning_npr']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Shipping Details</h2>
          <div class="small d-grid gap-1">
            <div><strong>Recipient:</strong> <?= e($order['ship_name']) ?> (<?= e($order['ship_phone']) ?>)</div>
            <div><strong>Address:</strong> <?= e($order['ship_city']) ?>, <?= e($order['ship_address']) ?><?= !empty($order['landmark']) ? ' (' . e($order['landmark']) . ')' : '' ?></div>
            <?php if (!empty($order['gift_message'])): ?><div><strong>Gift Message:</strong> <?= e($order['gift_message']) ?></div><?php endif; ?>
          </div>
        </div>
      </div>

      <div class="col-lg-5 d-grid gap-4 align-content-start">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Fulfillment Actions</h2>
          <?php if ($payBlocked): ?>
            <div class="alert alert-warning small mb-0">Waiting for TRUNK Admin to verify payment before packing or dispatching.</div>
          <?php elseif (in_array($order['order_status'], ['delivered', 'cancelled', 'rto'], true)): ?>
            <div class="small text-muted">Order is finalized (<?= e($order['order_status']) ?>).</div>
          <?php else: ?>
            <div class="d-flex flex-wrap gap-2">
              <?php if ($order['order_status'] === 'pending'): ?>
                <form method="post" action="order-view.php?id=<?= $orderId ?>" class="m-0">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="transition">
                  <input type="hidden" name="order_id" value="<?= $orderId ?>">
                  <input type="hidden" name="new_status" value="confirmed">
                  <button type="submit" class="btn btn-outline-primary btn-sm rounded-pill">Confirm Order</button>
                </form>
              <?php endif; ?>

              <?php if (in_array($order['order_status'], ['pending', 'confirmed'], true)): ?>
                <form method="post" action="order-view.php?id=<?= $orderId ?>" class="m-0">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="transition">
                  <input type="hidden" name="order_id" value="<?= $orderId ?>">
                  <input type="hidden" name="new_status" value="packed">
                  <button type="submit" class="btn btn-primary btn-sm rounded-pill">Mark Packed</button>
                </form>
              <?php endif; ?>

              <?php if (in_array($order['order_status'], ['confirmed', 'packed'], true)): ?>
                <button type="button" class="btn btn-trunk btn-sm rounded-pill" data-bs-toggle="modal" data-bs-target="#dispatchModal">
                  Mark Dispatched
                </button>
              <?php endif; ?>

              <?php if ($order['order_status'] === 'dispatched'): ?>
                <form method="post" action="order-view.php?id=<?= $orderId ?>" class="m-0">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="transition">
                  <input type="hidden" name="order_id" value="<?= $orderId ?>">
                  <input type="hidden" name="new_status" value="delivered">
                  <button type="submit" class="btn btn-success btn-sm rounded-pill">Mark Delivered</button>
                </form>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Tracking &amp; Events</h2>
          <?php if (!empty($order['courier_name']) || !empty($order['tracking_code'])): ?>
            <div class="small bg-light rounded-3 p-2 mb-3">
              <div><strong>Courier:</strong> <?= e($order['courier_name'] ?? '—') ?> &middot; <strong>Code:</strong> <code><?= e($order['tracking_code'] ?? '—') ?></code></div>
              <?php if (!empty($order['tracking_url'])): ?>
                <div><a href="<?= e($order['tracking_url']) ?>" target="_blank" rel="noopener">Open Tracking Link &rarr;</a></div>
              <?php endif; ?>
              <?php if (!empty($order['delivery_estimate'])): ?>
                <div><strong>ETA:</strong> <?= e($order['delivery_estimate']) ?></div>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <?php if ($trackingEvents): ?>
            <ul class="list-unstyled small d-grid gap-2 mb-3">
              <?php foreach ($trackingEvents as $ev): ?>
                <li class="border-start border-2 ps-2" style="border-color:var(--trunk-blue) !important;">
                  <div class="fw-semibold"><?= e($ev['event_title']) ?> <span class="badge bg-light text-dark border"><?= e($ev['event_type']) ?></span></div>
                  <?php if (!empty($ev['event_description'])): ?><div class="text-muted"><?= e($ev['event_description']) ?></div><?php endif; ?>
                  <?php if (!empty($ev['location'])): ?><div class="text-muted">Location: <?= e($ev['location']) ?></div><?php endif; ?>
                  <div class="text-muted" style="font-size:.7rem;"><?= e($ev['event_time']) ?></div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <div class="small text-muted mb-3">No tracking events yet.</div>
          <?php endif; ?>

          <form method="post" action="order-view.php?id=<?= $orderId ?>" class="border-top pt-3 d-grid gap-2">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_tracking_event">
            <input type="hidden" name="order_id" value="<?= $orderId ?>">
            <div class="small fw-bold text-muted">Add Tracking Event</div>
            <div class="row g-2">
              <div class="col-5">
                <select name="event_type" class="form-select form-select-sm rounded-3">
                  <?php foreach (['picked', 'in_transit', 'out_for_delivery', 'delivered', 'exception', 'other'] as $et): ?>
                    <option value="<?= e($et) ?>"><?= e(ucwords(str_replace('_', ' ', $et))) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-7">
                <input type="text" name="event_title" placeholder="Event title" required class="form-control form-control-sm rounded-3">
              </div>
            </div>
            <input type="text" name="location" placeholder="Location (optional)" class="form-control form-control-sm rounded-3">
            <input type="text" name="event_description" placeholder="Description (optional)" class="form-control form-control-sm rounded-3">
            <button type="submit" class="btn btn-outline-primary btn-sm rounded-pill">Add Tracking Event</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Dispatch Modal -->
<div class="modal fade" id="dispatchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="order-view.php?id=<?= $orderId ?>" class="modal-content rounded-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="transition">
      <input type="hidden" name="order_id" value="<?= $orderId ?>">
      <input type="hidden" name="new_status" value="dispatched">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Dispatch Order <?= e($order['order_number']) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body d-grid gap-3">
        <div>
          <label class="form-label small fw-semibold">Courier *</label>
          <select name="courier_name" required class="form-select rounded-3">
            <option value="">-- Select Courier --</option>
            <?php foreach ($couriers as $slug => $c): ?>
              <option value="<?= e($slug) ?>" <?= ($order['courier_name'] === $slug || $order['courier_name'] === $c['name']) ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="form-label small fw-semibold">Tracking Number *</label>
          <input type="text" name="tracking_code" required value="<?= e($order['tracking_code'] ?? '') ?>" class="form-control rounded-3">
        </div>
        <div>
          <label class="form-label small fw-semibold">Delivery Estimate</label>
          <input type="date" name="delivery_estimate" value="<?= e($order['delivery_estimate'] ?? '') ?>" class="form-control rounded-3">
        </div>
        <div>
          <label class="form-label small fw-semibold">Tracking URL (optional, auto-generated if blank)</label>
          <input type="url" name="tracking_url" value="<?= e($order['tracking_url'] ?? '') ?>" class="form-control rounded-3">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light rounded-pill" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-trunk rounded-pill">Confirm Dispatch</button>
      </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
