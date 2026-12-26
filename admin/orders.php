<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/product_helpers.php';
require_once __DIR__ . '/../includes/order_flow_helper.php';
require_once __DIR__ . '/../includes/admin_order_ui_helper.php';
require_admin();

$adminId = (int) $_SESSION['admin_id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'verify_payment' || $action === 'verify_and_confirm' || $action === 'reject_payment') {
        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        $note = trim((string) ($_POST['note'] ?? ''));

        if ($action === 'reject_payment') {
            $res = order_reject_payment($pdo, $paymentId, $adminId, $note);
            flash($res['ok'] ? 'success' : 'error', $res['message']);
            redirect('orders.php' . (!empty($res['order_id']) ? '#order-' . (int) $res['order_id'] : ''));
        }

        $alsoConfirm = $action === 'verify_and_confirm';
        $res = order_verify_payment($pdo, $paymentId, $adminId, $note, $alsoConfirm);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        if ($res['ok'] && !$alsoConfirm && !empty($res['order_id'])) {
            redirect('orders.php?just_verified=' . (int) $res['order_id'] . '#order-' . (int) $res['order_id']);
        }
        redirect('orders.php' . (!empty($res['order_id']) ? '#order-' . (int) $res['order_id'] : ''));
    }

    if ($action === 'confirm_payment_direct') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $res = order_transition($pdo, $orderId, 'confirmed', $adminId, 'admin', 'Payment confirmed & order confirmed by admin', ['confirm_payment' => true]);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        redirect('orders.php' . ($orderId > 0 ? '#order-' . $orderId : ''));
    }

    if ($action === 'update_order') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $newStatus = (string) ($_POST['order_status'] ?? 'pending');
        $courier = trim((string) ($_POST['courier_name'] ?? ''));
        $tracking = trim((string) ($_POST['tracking_code'] ?? ''));
        $trackingUrlRaw = trim((string) ($_POST['tracking_url'] ?? ''));
        $trackingUrl = $trackingUrlRaw !== '' ? safe_url($trackingUrlRaw, '') : '';
        $deliveryEstimate = trim((string) ($_POST['delivery_estimate'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));

        $allowedStatuses = ['pending', 'confirmed', 'packed', 'dispatched', 'delivered', 'cancelled', 'rto'];
        if (!in_array($newStatus, $allowedStatuses, true)) {
            flash('error', 'Invalid order status.');
            redirect('orders.php');
        }

        $res = order_transition($pdo, $orderId, $newStatus, $adminId, 'admin', $note !== '' ? $note : null, [
            'courier_name'      => $courier,
            'tracking_code'     => $tracking,
            'tracking_url'      => $trackingUrl,
            'delivery_estimate' => $deliveryEstimate,
        ]);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        redirect('orders.php' . ($orderId > 0 ? '#order-' . $orderId : ''));
    }
}

$justVerifiedId = (int) ($_GET['just_verified'] ?? 0);
$queue = trim((string) ($_GET['queue'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$payFilter = trim((string) ($_GET['pay'] ?? ''));
$q = trim((string) ($_GET['q'] ?? ''));

// Live queue counts
$counts = [
    'all'          => (int) $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn(),
    'needs_verify' => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE payment_type = 'pay_first' AND payment_status IN ('awaiting_proof','under_verification') AND order_status NOT IN ('cancelled','rto')")->fetchColumn(),
    'to_confirm'   => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'pending' AND (payment_status = 'verified' OR payment_type = 'cod')")->fetchColumn(),
    'confirmed'    => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'confirmed'")->fetchColumn(),
    'packed'       => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'packed'")->fetchColumn(),
    'dispatched'   => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'dispatched'")->fetchColumn(),
    'delivered'    => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'delivered'")->fetchColumn(),
];

$sql = 'SELECT * FROM orders WHERE 1=1';
$params = [];

if ($queue === 'needs_verify') {
    $sql .= " AND payment_type = 'pay_first' AND payment_status IN ('awaiting_proof','under_verification') AND order_status NOT IN ('cancelled','rto')";
} elseif ($queue === 'to_confirm') {
    $sql .= " AND order_status = 'pending' AND (payment_status = 'verified' OR payment_type = 'cod')";
} elseif (in_array($queue, ['confirmed', 'packed', 'dispatched', 'delivered'], true)) {
    $sql .= ' AND order_status = ?';
    $params[] = $queue;
}

if ($statusFilter !== '') {
    $sql .= ' AND order_status = ?';
    $params[] = $statusFilter;
}
if ($payFilter !== '') {
    $sql .= ' AND payment_status = ?';
    $params[] = $payFilter;
}
if ($q !== '') {
    $sql .= ' AND (order_number LIKE ? OR ship_phone LIKE ? OR ship_name LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY created_at DESC LIMIT 100';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$paymentsByOrder = [];
$itemsByOrder = [];
$logsByOrder = [];

if ($orders) {
    $ids = array_map(static fn ($o) => (int) $o['order_id'], $orders);
    $in = implode(',', array_fill(0, count($ids), '?'));

    $pStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id IN ($in) ORDER BY created_at DESC");
    $pStmt->execute($ids);
    foreach ($pStmt->fetchAll() as $p) {
        $paymentsByOrder[(int) $p['order_id']][] = $p;
    }

    $iStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($in)");
    $iStmt->execute($ids);
    foreach ($iStmt->fetchAll() as $it) {
        $itemsByOrder[(int) $it['order_id']][] = $it;
    }

    $lStmt = $pdo->prepare(
        "SELECT l.*, a.username AS admin_name
         FROM order_logs l
         LEFT JOIN admins a ON l.admin_id = a.admin_id
         WHERE l.order_id IN ($in)
         ORDER BY l.created_at DESC"
    );
    $lStmt->execute($ids);
    foreach ($lStmt->fetchAll() as $lg) {
        $logsByOrder[(int) $lg['order_id']][] = $lg;
    }
}

$couriers = get_courier_providers();

$pageTitle = 'Orders & Payment Verification — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Admin Fulfillment Desk</div>
        <h1 class="h3 fw-bold mb-0">Orders &amp; <span class="text-trunk-gradient">Payment Verification</span></h1>
      </div>

      <form method="get" action="orders.php" class="d-flex flex-wrap gap-2">
        <?php if ($queue !== ''): ?><input type="hidden" name="queue" value="<?= e($queue) ?>"><?php endif; ?>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Order #, phone, name..." class="form-control form-control-sm rounded-pill px-3" style="width:200px;">
        <select name="pay" class="form-select form-select-sm rounded-pill" style="width:auto;">
          <option value="">All Payment Status</option>
          <?php foreach (['awaiting_proof', 'under_verification', 'verified', 'rejected', 'cod_pending', 'refunded'] as $ps): ?>
            <option value="<?= e($ps) ?>" <?= $payFilter === $ps ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $ps))) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="status" class="form-select form-select-sm rounded-pill" style="width:auto;">
          <option value="">All Order Status</option>
          <?php foreach (['pending', 'confirmed', 'packed', 'dispatched', 'delivered', 'cancelled', 'rto'] as $os): ?>
            <option value="<?= e($os) ?>" <?= $statusFilter === $os ? 'selected' : '' ?>><?= e(ucfirst($os)) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-trunk btn-sm">Filter</button>
      </form>
    </div>

    <!-- Progressive Queue Filter Pills -->
    <div class="d-flex flex-wrap gap-2 mb-4">
      <?php
      $tabs = [
          ''             => ['label' => 'All Orders',       'count' => $counts['all'],          'badge' => 'bg-secondary'],
          'needs_verify' => ['label' => 'Verify Payment',   'count' => $counts['needs_verify'], 'badge' => 'bg-warning text-dark'],
          'to_confirm'   => ['label' => 'Ready to Confirm', 'count' => $counts['to_confirm'],   'badge' => 'bg-success'],
          'confirmed'    => ['label' => 'To Pack',          'count' => $counts['confirmed'],    'badge' => 'bg-info text-dark'],
          'packed'       => ['label' => 'Ready to Dispatch','count' => $counts['packed'],       'badge' => 'bg-primary'],
          'dispatched'   => ['label' => 'Dispatched',       'count' => $counts['dispatched'],   'badge' => 'bg-dark'],
          'delivered'    => ['label' => 'Delivered',        'count' => $counts['delivered'],    'badge' => 'bg-success'],
      ];
      foreach ($tabs as $tKey => $tInfo):
        $active = $queue === $tKey && $statusFilter === '' && $payFilter === '';
      ?>
        <a href="orders.php<?= $tKey !== '' ? '?queue=' . urlencode($tKey) : '' ?>"
           class="btn btn-sm rounded-pill px-3 d-inline-flex align-items-center gap-2 <?= $active ? 'btn-trunk' : 'btn-outline-secondary bg-white' ?>">
          <span><?= e($tInfo['label']) ?></span>
          <span class="badge rounded-pill <?= $tInfo['badge'] ?>"><?= (int) $tInfo['count'] ?></span>
        </a>
      <?php endforeach; ?>
    </div>

    <?php if (!$orders): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
        <i class="bi bi-inbox fs-1 text-muted d-block mb-2"></i>
        <p class="text-muted mb-0">No orders matched your filter.</p>
      </div>
    <?php else: ?>
      <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light small text-uppercase text-muted">
              <tr>
                <th class="ps-4">Order</th>
                <th>Customer</th>
                <th>Items</th>
                <th>Total</th>
                <th>Payment</th>
                <th>Status</th>
                <th class="text-end pe-4">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($orders as $o):
                $oid = (int) $o['order_id'];
                $guestCode = !empty($o['customer_id']) ? guest_code((int) $o['customer_id']) : 'Guest';
                $payments = $paymentsByOrder[$oid] ?? [];
                $items = $itemsByOrder[$oid] ?? [];
                $logs = $logsByOrder[$oid] ?? [];
                $isJustVerified = $justVerifiedId === $oid && $o['payment_status'] === 'verified' && $o['order_status'] === 'pending';
                $payBadge = $o['payment_status'] === 'verified' ? 'bg-success' : ($o['payment_status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark');
                $statusBadge = $o['order_status'] === 'delivered' ? 'bg-success' : ($o['order_status'] === 'cancelled' || $o['order_status'] === 'rto' ? 'bg-danger' : ($o['order_status'] === 'pending' ? 'bg-secondary' : 'bg-primary'));
              ?>
                <tr id="order-<?= $oid ?>" class="<?= $isJustVerified ? 'table-success' : '' ?>">
                  <td class="ps-4">
                    <a href="order-view.php?id=<?= $oid ?>" class="fw-bold text-decoration-none" style="color:var(--trunk-blue);"><?= e($o['order_number']) ?></a>
                    <div class="small text-muted"><?= e(date('M d, H:i', strtotime((string) $o['created_at']))) ?></div>
                    <span class="badge bg-light text-dark border rounded-pill" style="font-size:.65rem;"><?= e($o['order_source']) ?></span>
                  </td>
                  <td>
                    <div class="fw-semibold small"><?= e($o['ship_name']) ?></div>
                    <div class="small text-muted"><?= e($o['ship_phone']) ?> &middot; <?= e($o['ship_city']) ?></div>
                    <span class="badge rounded-pill" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);font-size:.65rem;"><?= e($guestCode) ?></span>
                  </td>
                  <td class="small">
                    <span class="fw-semibold"><?= count($items) ?></span> item<?= count($items) === 1 ? '' : 's' ?>
                    <?php if (!empty($items[0]['product_name'])): ?>
                      <div class="text-muted text-truncate" style="max-width:170px;font-size:.75rem;"><?= e($items[0]['product_name']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="fw-bold" style="color:var(--trunk-emerald);"><?= money($o['total_npr']) ?></td>
                  <td>
                    <span class="badge <?= $payBadge ?> text-uppercase" style="font-size:.7rem;">
                      <?= e(str_replace('_', ' ', $o['payment_status'])) ?>
                    </span>
                    <div class="small text-muted text-uppercase" style="font-size:.68rem;"><?= e($o['payment_type']) ?></div>
                  </td>
                  <td>
                    <span class="badge <?= $statusBadge ?> text-uppercase" style="font-size:.7rem;"><?= e($o['order_status']) ?></span>
                  </td>
                  <td class="text-end pe-4">
                    <div class="d-inline-flex gap-1">
                      <button type="button"
                              class="btn btn-sm btn-trunk rounded-pill px-3"
                              data-bs-toggle="collapse"
                              data-bs-target="#order-drawer-<?= $oid ?>"
                              aria-expanded="<?= $isJustVerified ? 'true' : 'false' ?>">
                        <i class="bi bi-sliders2 me-1"></i>Process
                      </button>
                      <a href="order-view.php?id=<?= $oid ?>" class="btn btn-sm btn-outline-secondary rounded-pill px-2" title="Open Full Detail">
                        <i class="bi bi-box-arrow-up-right"></i>
                      </a>
                    </div>
                  </td>
                </tr>
                <tr class="bg-light">
                  <td colspan="7" class="p-0 border-0">
                    <div id="order-drawer-<?= $oid ?>" class="collapse <?= $isJustVerified ? 'show' : '' ?>">
                      <div class="p-4 border-top">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                          <div class="small text-muted">
                            <i class="bi bi-geo-alt me-1"></i><strong>Shipping:</strong>
                            <?= e($o['ship_name']) ?> (<?= e($o['ship_phone']) ?>) &mdash; <?= e($o['ship_city']) ?>, <?= e($o['ship_address']) ?>
                            <?= !empty($o['landmark']) ? ' (' . e($o['landmark']) . ')' : '' ?>
                          </div>
                          <div class="d-flex gap-2">
                            <a href="../invoice.php?order_id=<?= $oid ?>" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm rounded-pill px-3"><i class="bi bi-receipt me-1"></i>Invoice</a>
                            <a href="../shipping-label.php?order_id=<?= $oid ?>" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm rounded-pill px-3"><i class="bi bi-upc-scan me-1"></i>Barcode Label</a>
                            <a href="order-view.php?id=<?= $oid ?>" class="btn btn-outline-primary btn-sm rounded-pill px-3">Full Order View &rarr;</a>
                          </div>
                        </div>

                        <div class="py-2 mb-3 border-top border-bottom bg-white rounded-3 px-3">
                          <?php render_order_workflow_stepper($o); ?>
                        </div>

                        <div class="row g-3">
                          <!-- Column 1: Items & Payment Verification -->
                          <div class="col-lg-4">
                            <div class="small fw-bold text-uppercase text-muted mb-2">Items (<?= count($items) ?>)</div>
                            <div class="border rounded-3 p-2 bg-white mb-3 d-grid gap-1">
                              <?php foreach ($items as $it): ?>
                                <div class="d-flex justify-content-between small">
                                  <span><?= e($it['product_name']) ?> &times; <?= (int) $it['quantity'] ?></span>
                                  <span class="fw-semibold"><?= money($it['line_total_npr']) ?></span>
                                </div>
                              <?php endforeach; ?>
                            </div>

                            <div class="small fw-bold text-uppercase text-muted mb-2">Payment Proofs (<?= count($payments) ?>)</div>
                            <?php if (!$payments): ?>
                              <div class="small text-muted border rounded-3 p-2 bg-white">
                                <?= $o['payment_type'] === 'cod' ? 'Cash on Delivery (COD) — no upfront proof required.' : 'No payment proof uploaded yet.' ?>
                              </div>
                            <?php else: ?>
                              <?php foreach ($payments as $p):
                                $amtMatch = abs((float) $p['amount_npr'] - (float) $o['total_npr']) <= 0.01;
                              ?>
                                <div class="border rounded-3 p-3 mb-2 small <?= $o['payment_status'] === 'verified' ? 'bg-success bg-opacity-10 border-success' : 'bg-white' ?>">
                                  <div class="d-flex justify-content-between align-items-center mb-1">
                                    <strong><?= e(!empty($p['method_label']) ? $p['method_label'] : strtoupper((string) $p['method'])) ?> &middot; <?= money($p['amount_npr']) ?></strong>
                                    <span class="badge <?= $amtMatch ? 'bg-success' : 'bg-danger' ?>"><?= $amtMatch ? 'Amount Matches' : 'Mismatch' ?></span>
                                  </div>
                                  <?php if (!empty($p['txn_ref'])): ?>
                                    <div class="mb-1">Txn Ref: <code><?= e($p['txn_ref']) ?></code></div>
                                  <?php endif; ?>
                                  <?php if (!empty($p['proof_path'])):
                                    $proofRel = ltrim((string) $p['proof_path'], '/');
                                  ?>
                                    <div class="mb-2">
                                      <a href="../<?= e($proofRel) ?>" target="_blank" rel="noopener" class="d-inline-block">
                                        <img src="../<?= e($proofRel) ?>" alt="Payment Screenshot" class="rounded-3 border shadow-sm" style="max-width:160px;max-height:120px;object-fit:cover;" onerror="this.style.display='none';">
                                      </a>
                                      <div class="mt-1">
                                        <a href="../<?= e($proofRel) ?>" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm py-0 px-2 rounded-pill">
                                          <i class="bi bi-arrows-fullscreen me-1"></i>Open Full Screenshot
                                        </a>
                                      </div>
                                    </div>
                                  <?php endif; ?>

                                  <?php if ($o['payment_status'] !== 'verified'): ?>
                                    <div class="small text-danger fw-semibold mb-1" style="font-size:.72rem;">
                                      <i class="bi bi-exclamation-triangle me-1"></i>Confirm credit in your bank/wallet statement before approving.
                                    </div>
                                    <form method="post" action="orders.php" class="d-grid gap-2 mt-2">
                                      <?= csrf_field() ?>
                                      <input type="hidden" name="payment_id" value="<?= (int) $p['payment_id'] ?>">
                                      <input type="text" name="note" placeholder="Verification / rejection note (optional)" class="form-control form-control-sm rounded-3 bg-white">
                                      <div class="d-flex flex-wrap gap-1">
                                        <button type="submit" name="action" value="verify_payment" class="btn btn-success btn-sm rounded-pill px-3">
                                          <i class="bi bi-check2 me-1"></i>Verify Payment
                                        </button>
                                        <?php if ($o['order_status'] === 'pending'): ?>
                                          <button type="submit" name="action" value="verify_and_confirm" class="btn btn-trunk btn-sm rounded-pill px-3">
                                            Verify &amp; Confirm Order
                                          </button>
                                        <?php endif; ?>
                                        <button type="submit" name="action" value="reject_payment" class="btn btn-outline-danger btn-sm rounded-pill px-2">Reject</button>
                                      </div>
                                    </form>
                                  <?php endif; ?>
                                </div>
                              <?php endforeach; ?>
                            <?php endif; ?>
                          </div>

                          <!-- Column 2: Dynamic Progressive Action Panel -->
                          <div class="col-lg-5">
                            <div class="small fw-bold text-uppercase text-muted mb-2">Next Action</div>
                            <?php render_dynamic_order_action_panel($o, $couriers, 'orders.php', $isJustVerified); ?>
                          </div>

                          <!-- Column 3: Audit / Order Log -->
                          <div class="col-lg-3">
                            <div class="small fw-bold text-uppercase text-muted mb-2">Order Activity Log</div>
                            <?php if (!$logs): ?>
                              <div class="small text-muted">No logs yet.</div>
                            <?php else: ?>
                              <ul class="list-unstyled small mb-0 d-grid gap-2 bg-white border rounded-3 p-3" style="max-height:240px;overflow-y:auto;">
                                <?php foreach ($logs as $lg): ?>
                                  <li class="border-start border-2 ps-2" style="border-color:var(--trunk-emerald) !important;">
                                    <div class="fw-semibold"><?= e($lg['note']) ?></div>
                                    <?php if (!empty($lg['admin_name'])): ?><div class="text-muted">by <?= e($lg['admin_name']) ?></div><?php endif; ?>
                                    <div class="text-muted" style="font-size:.7rem;"><?= e(date('M d H:i', strtotime((string) $lg['created_at']))) ?></div>
                                  </li>
                                <?php endforeach; ?>
                              </ul>
                            <?php endif; ?>
                          </div>
                        </div>
                      </div>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
  if (location.hash && location.hash.startsWith('#order-')) {
    var oid = location.hash.replace('#order-', '');
    var el = document.getElementById('order-drawer-' + oid);
    if (el && window.bootstrap && bootstrap.Collapse) {
      new bootstrap.Collapse(el, { toggle: false }).show();
    }
  }
});
</script>
<?php render_dynamic_order_scripts(); ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
