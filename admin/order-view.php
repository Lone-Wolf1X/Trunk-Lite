<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/product_helpers.php';
require_once __DIR__ . '/../includes/order_flow_helper.php';
require_once __DIR__ . '/../includes/admin_order_ui_helper.php';
require_admin();

$adminId = (int) $_SESSION['admin_id'];
$pdo = db();
$orderId = (int) ($_GET['id'] ?? $_POST['order_id'] ?? 0);

if ($orderId <= 0) {
    flash('error', 'Invalid order ID.');
    redirect('orders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'verify_payment' || $action === 'verify_and_confirm' || $action === 'reject_payment') {
        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        $note = trim((string) ($_POST['note'] ?? ''));

        if ($action === 'reject_payment') {
            $res = order_reject_payment($pdo, $paymentId, $adminId, $note, $orderId);
            flash($res['ok'] ? 'success' : 'error', $res['message']);
            redirect('order-view.php?id=' . $orderId);
        }

        $alsoConfirm = $action === 'verify_and_confirm';
        $res = order_verify_payment($pdo, $paymentId, $adminId, $note, $alsoConfirm, $orderId);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        $qSuffix = ($res['ok'] && !$alsoConfirm) ? '&just_verified=1' : '';
        redirect('order-view.php?id=' . $orderId . $qSuffix);
    }

    if ($action === 'confirm_payment_direct') {
        $res = order_transition($pdo, $orderId, 'confirmed', $adminId, 'admin', 'Payment confirmed & order confirmed by admin', ['confirm_payment' => true]);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        redirect('order-view.php?id=' . $orderId);
    }

    if ($action === 'transition' || $action === 'update_order') {
        $newStatus = (string) ($_POST['order_status'] ?? $_POST['new_status'] ?? '');
        $reason = trim((string) ($_POST['note'] ?? $_POST['reason'] ?? ''));
        $extra = [
            'courier_name'      => trim((string) ($_POST['courier_name'] ?? '')),
            'tracking_code'     => trim((string) ($_POST['tracking_code'] ?? '')),
            'tracking_url'      => safe_url(trim((string) ($_POST['tracking_url'] ?? '')), ''),
            'delivery_estimate' => trim((string) ($_POST['delivery_estimate'] ?? '')),
            'confirm_payment'   => !empty($_POST['confirm_payment']),
        ];
        $res = order_transition($pdo, $orderId, $newStatus, $adminId, 'admin', $reason !== '' ? $reason : null, $extra);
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

$stmt = $pdo->prepare(
    'SELECT o.*, c.full_name AS customer_name, c.email AS customer_email, c.phone AS customer_phone
     FROM orders o
     LEFT JOIN customers c ON c.customer_id = o.customer_id
     WHERE o.order_id = ? LIMIT 1'
);
$stmt->execute([$orderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$order) {
    flash('error', 'Order not found.');
    redirect('orders.php');
}

$itemsStmt = $pdo->prepare(
    'SELECT oi.*, v.business_name AS seller_name
     FROM order_items oi
     LEFT JOIN vendors v ON v.vendor_id = oi.vendor_id
     WHERE oi.order_id = ?'
);
$itemsStmt->execute([$orderId]);
$items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

$payStmt = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY created_at DESC');
$payStmt->execute([$orderId]);
$payments = $payStmt->fetchAll(PDO::FETCH_ASSOC);

$trackingEvents = get_tracking_events($pdo, $orderId);

$histStmt = $pdo->prepare('SELECT * FROM order_status_history WHERE order_id = ? ORDER BY created_at DESC, id DESC');
$histStmt->execute([$orderId]);
$statusHistory = $histStmt->fetchAll(PDO::FETCH_ASSOC);

$couriers = get_courier_providers();
$justVerified = !empty($_GET['just_verified']) && $order['payment_status'] === 'verified' && $order['order_status'] === 'pending';

$pageTitle = 'Order ' . $order['order_number'] . ' — TRUNK Admin';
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
        <span class="badge <?= $order['payment_status'] === 'verified' ? 'bg-success' : ($order['payment_status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?> text-uppercase fs-6">
          <?= e(str_replace('_', ' ', $order['payment_status'])) ?>
        </span>
      </div>
    </div>

    <!-- 5-Step Progress Pipeline -->
    <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
      <div class="small fw-bold text-uppercase text-muted mb-3">Order Fulfillment Pipeline</div>
      <?php render_order_workflow_stepper($order); ?>
    </div>

    <div class="row g-4">
      <!-- Left Column: Items, Payment Verification, Shipping -->
      <div class="col-lg-7 d-grid gap-4 align-content-start">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Items (<?= count($items) ?>)</h2>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr class="small text-muted">
                  <th>Product</th>
                  <th>Seller</th>
                  <th class="text-end">Qty</th>
                  <th class="text-end">Unit</th>
                  <th class="text-end">Total</th>
                  <th class="text-end">Seller Earn</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($items as $it): ?>
                  <tr>
                    <td class="fw-semibold"><?= e($it['product_name']) ?></td>
                    <td class="small text-muted"><?= e($it['seller_name'] ?: 'TRUNK Official') ?></td>
                    <td class="text-end"><?= (int) $it['quantity'] ?></td>
                    <td class="text-end"><?= money($it['unit_price_npr']) ?></td>
                    <td class="text-end fw-semibold"><?= money($it['line_total_npr']) ?></td>
                    <td class="text-end small text-success"><?= money($it['seller_earning_npr']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
              <tfoot>
                <tr><td colspan="4" class="text-end small text-muted">Subtotal</td><td colspan="2" class="text-end"><?= money($order['subtotal_npr']) ?></td></tr>
                <tr><td colspan="4" class="text-end small text-muted">Discount</td><td colspan="2" class="text-end">-<?= money($order['discount_npr']) ?></td></tr>
                <tr><td colspan="4" class="text-end small text-muted">Delivery Fee</td><td colspan="2" class="text-end"><?= money($order['delivery_fee_npr']) ?></td></tr>
                <tr class="fw-bold"><td colspan="4" class="text-end">Total</td><td colspan="2" class="text-end fs-6" style="color:var(--trunk-emerald);"><?= money($order['total_npr']) ?></td></tr>
              </tfoot>
            </table>
          </div>
        </div>

        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h6 fw-bold text-uppercase text-muted mb-0">Payment &amp; Verification</h2>
            <div class="d-flex flex-wrap gap-2">
              <a href="returns.php?order_id=<?= $orderId ?>" class="btn btn-outline-secondary btn-sm rounded-pill">
                <i class="bi bi-arrow-return-left me-1"></i>Return / Refund
              </a>
              <?php if ($order['payment_status'] !== 'verified'): ?>
                <form method="post" action="order-view.php?id=<?= $orderId ?>" class="m-0">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="confirm_payment_direct">
                  <input type="hidden" name="order_id" value="<?= $orderId ?>">
                  <button type="submit" class="btn btn-outline-success btn-sm rounded-pill">Confirm Payment &amp; Order Directly</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
          <div class="small mb-3">
            <strong>Type:</strong> <?= e(strtoupper($order['payment_type'])) ?> &middot;
            <strong>Status:</strong> <?= e(str_replace('_', ' ', $order['payment_status'])) ?>
            <?php if (!empty($order['payment_confirmed_at'])): ?>
              &middot; <strong>Confirmed:</strong> <?= e($order['payment_confirmed_at']) ?>
            <?php endif; ?>
          </div>
          <?php if (!$payments): ?>
            <div class="small text-muted">No payment proof records submitted.</div>
          <?php else: ?>
            <?php foreach ($payments as $p):
              $amtMatch = abs((float) $p['amount_npr'] - (float) $order['total_npr']) <= 0.01;
            ?>
              <div class="border rounded-3 p-3 mb-2 small <?= $order['payment_status'] === 'verified' ? 'bg-success bg-opacity-10 border-success' : 'bg-light' ?>">
                <div class="d-flex justify-content-between align-items-center">
                  <strong><?= e(!empty($p['method_label']) ? $p['method_label'] : strtoupper((string) $p['method'])) ?> &middot; <?= money($p['amount_npr']) ?></strong>
                  <span class="badge <?= $amtMatch ? 'bg-success' : 'bg-danger' ?>"><?= $amtMatch ? 'Amount Matches' : 'Mismatch' ?></span>
                </div>
                <div class="text-muted mt-1"><?= e($p['created_at']) ?></div>
                <?php if (!empty($p['txn_ref'])): ?><div class="mt-1">Txn Ref: <code><?= e($p['txn_ref']) ?></code></div><?php endif; ?>
                <?php if (!empty($p['proof_path'])):
                  $proofRel = ltrim((string) $p['proof_path'], '/');
                ?>
                  <div class="mt-2">
                    <a href="../<?= e($proofRel) ?>" target="_blank" rel="noopener" class="d-inline-block">
                      <img src="../<?= e($proofRel) ?>" alt="Payment Screenshot" class="rounded-3 border shadow-sm" style="max-width:180px;max-height:130px;object-fit:cover;" onerror="this.style.display='none';">
                    </a>
                    <div class="mt-1">
                      <a href="../<?= e($proofRel) ?>" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm py-0 px-2 rounded-pill">
                        <i class="bi bi-arrows-fullscreen me-1"></i>Open Full Screenshot
                      </a>
                    </div>
                  </div>
                <?php endif; ?>
                <?php if ($order['payment_status'] !== 'verified'): ?>
                  <div class="small text-danger fw-semibold mt-2" style="font-size:.74rem;">
                    <i class="bi bi-exclamation-triangle me-1"></i>Verify actual credit in bank/wallet statement before approving.
                  </div>
                  <form method="post" action="order-view.php?id=<?= $orderId ?>" class="d-grid gap-2 mt-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="order_id" value="<?= $orderId ?>">
                    <input type="hidden" name="payment_id" value="<?= (int) $p['payment_id'] ?>">
                    <input type="text" name="note" placeholder="Verification / rejection note (optional)" class="form-control form-control-sm rounded-3 bg-white">
                    <div class="d-flex flex-wrap gap-2">
                      <button type="submit" name="action" value="verify_payment" class="btn btn-success btn-sm rounded-pill px-3">Verify Payment</button>
                      <?php if ($order['order_status'] === 'pending'): ?>
                        <button type="submit" name="action" value="verify_and_confirm" class="btn btn-trunk btn-sm rounded-pill px-3">Verify &amp; Confirm Order</button>
                      <?php endif; ?>
                      <button type="submit" name="action" value="reject_payment" class="btn btn-outline-danger btn-sm rounded-pill px-3">Reject</button>
                    </div>
                  </form>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Customer &amp; Shipping</h2>
          <div class="small d-grid gap-1">
            <div><strong>Recipient:</strong> <?= e($order['ship_name']) ?> (<?= e($order['ship_phone']) ?>)</div>
            <div><strong>Address:</strong> <?= e($order['ship_city']) ?>, <?= e($order['ship_address']) ?><?= !empty($order['landmark']) ? ' (' . e($order['landmark']) . ')' : '' ?></div>
            <?php if (!empty($order['customer_email'])): ?><div><strong>Account:</strong> <?= e($order['customer_name'] ?? '') ?> &middot; <?= e($order['customer_email']) ?></div><?php endif; ?>
            <?php if (!empty($order['gift_message'])): ?><div><strong>Gift Message:</strong> <?= e($order['gift_message']) ?></div><?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Right Column: Dynamic Progressive Actions, Tracking, Status History -->
      <div class="col-lg-5 d-grid gap-4 align-content-start">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Next Step &amp; Status Actions</h2>
          <?php render_dynamic_order_action_panel($order, $couriers, 'order-view.php?id=' . $orderId, $justVerified); ?>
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
                  <div class="text-muted" style="font-size:.7rem;"><?= e($ev['event_time']) ?> (<?= e($ev['source']) ?>)</div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <div class="small text-muted mb-3">No tracking events yet.</div>
          <?php endif; ?>

          <?php if (in_array($order['order_status'], ['packed', 'dispatched'], true)): ?>
            <form method="post" action="order-view.php?id=<?= $orderId ?>" class="border-top pt-3 d-grid gap-2">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="add_tracking_event">
              <input type="hidden" name="order_id" value="<?= $orderId ?>">
              <div class="small fw-bold text-muted">Add Courier Checkpoint Event</div>
              <div class="row g-2">
                <div class="col-5">
                  <select name="event_type" class="form-select form-select-sm rounded-3">
                    <?php foreach (['picked', 'in_transit', 'out_for_delivery', 'delivered', 'exception', 'other'] as $et): ?>
                      <option value="<?= e($et) ?>"><?= e(ucwords(str_replace('_', ' ', $et))) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-7">
                  <input type="text" name="event_title" placeholder="Event title (required)" required class="form-control form-control-sm rounded-3">
                </div>
              </div>
              <input type="text" name="location" placeholder="Location (optional)" class="form-control form-control-sm rounded-3">
              <input type="text" name="event_description" placeholder="Description (optional)" class="form-control form-control-sm rounded-3">
              <button type="submit" class="btn btn-outline-primary btn-sm rounded-pill">Add Tracking Event</button>
            </form>
          <?php endif; ?>
        </div>

        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Status History</h2>
          <?php if (!$statusHistory): ?>
            <div class="small text-muted">No status history recorded yet.</div>
          <?php else: ?>
            <ul class="list-unstyled small d-grid gap-2 mb-0">
              <?php foreach ($statusHistory as $sh): ?>
                <li class="border-start border-2 ps-2" style="border-color:var(--trunk-emerald) !important;">
                  <div class="fw-semibold"><?= e($sh['old_status'] ?: 'new') ?> &rarr; <?= e($sh['new_status']) ?> <span class="text-muted">(<?= e($sh['changed_by_role']) ?>)</span></div>
                  <?php if (!empty($sh['reason'])): ?><div class="text-muted"><?= e($sh['reason']) ?></div><?php endif; ?>
                  <div class="text-muted" style="font-size:.7rem;"><?= e($sh['created_at']) ?></div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<?php render_dynamic_order_scripts(); ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
