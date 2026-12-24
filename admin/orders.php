<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/product_helpers.php';
require_admin();

$adminId = (int) $_SESSION['admin_id'];
$pdo = db();

// Handle POST actions: verify_payment, reject_payment, update_order
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'verify_payment' || $action === 'reject_payment') {
        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        $note = trim((string) ($_POST['note'] ?? ''));

        $pStmt = $pdo->prepare(
            'SELECT p.*, o.order_number, o.order_status, o.payment_status, o.total_npr AS order_total_npr
             FROM payments p
             JOIN orders o ON p.order_id = o.order_id
             WHERE p.payment_id = ? LIMIT 1'
        );
        $pStmt->execute([$paymentId]);
        $pay = $pStmt->fetch();

        if (!$pay) {
            flash('error', 'Payment record not found.');
            redirect('orders.php');
        }

        if ($action === 'verify_payment') {
            if (abs((float) $pay['amount_npr'] - (float) $pay['order_total_npr']) > 0.01) {
                flash('error', sprintf(
                    'Amount mismatch: Paid %s does not equal Order Total %s. Cannot verify.',
                    money($pay['amount_npr']),
                    money($pay['order_total_npr'])
                ));
                redirect('orders.php');
            }
            $txnRef = trim((string) ($pay['txn_ref'] ?? ''));
            // Duplicate txn_ref check across other orders
            if ($txnRef !== '') {
                $dupStmt = $pdo->prepare(
                    'SELECT p.payment_id, o.order_number, o.payment_status
                     FROM payments p
                     JOIN orders o ON p.order_id = o.order_id
                     WHERE p.txn_ref = ?
                       AND p.payment_id <> ?
                     LIMIT 1'
                );
                $dupStmt->execute([$txnRef, $paymentId]);
                $dup = $dupStmt->fetch();
                if ($dup) {
                    flash('error', "Duplicate transaction reference '{$txnRef}' detected! Already used on Order {$dup['order_number']}. Verification blocked.");
                    redirect('orders.php');
                }
            }

            $pdo->beginTransaction();
            try {
                $pdo->prepare('UPDATE payments SET verified_by = ?, verified_at = NOW() WHERE payment_id = ?')
                    ->execute([$adminId, $paymentId]);
                $pdo->prepare('UPDATE orders SET payment_status = "verified" WHERE order_id = ?')
                    ->execute([(int) $pay['order_id']]);
                $logNote = 'Payment #' . $paymentId . ' verified' . ($txnRef !== '' ? " (ref: {$txnRef})" : '') . ($note !== '' ? " — {$note}" : '');
                $pdo->prepare('INSERT INTO order_logs (order_id, admin_id, note) VALUES (?, ?, ?)')
                    ->execute([(int) $pay['order_id'], $adminId, $logNote]);
                $pdo->commit();
                flash('success', "Payment verified for Order {$pay['order_number']}.");
            } catch (Throwable $e) {
                $pdo->rollBack();
                error_log('Verify payment error: ' . $e->getMessage());
                flash('error', 'Failed to verify payment.');
            }
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('UPDATE payments SET verified_by = ?, verified_at = NOW() WHERE payment_id = ?')
                    ->execute([$adminId, $paymentId]);
                $pdo->prepare('UPDATE orders SET payment_status = "rejected" WHERE order_id = ?')
                    ->execute([(int) $pay['order_id']]);
                $logNote = 'Payment #' . $paymentId . ' rejected' . ($note !== '' ? " — {$note}" : '');
                $pdo->prepare('INSERT INTO order_logs (order_id, admin_id, note) VALUES (?, ?, ?)')
                    ->execute([(int) $pay['order_id'], $adminId, $logNote]);
                $pdo->commit();
                flash('success', "Payment rejected for Order {$pay['order_number']}.");
            } catch (Throwable $e) {
                $pdo->rollBack();
                error_log('Reject payment error: ' . $e->getMessage());
                flash('error', 'Failed to reject payment.');
            }
        }
        redirect('orders.php');
    }

    if ($action === 'update_order') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $newStatus = (string) ($_POST['order_status'] ?? 'pending');
        $courier = trim((string) ($_POST['courier_name'] ?? ''));
        $tracking = trim((string) ($_POST['tracking_code'] ?? ''));
        $trackingUrlRaw = trim((string) ($_POST['tracking_url'] ?? ''));
        $trackingUrl = $trackingUrlRaw !== '' ? safe_url($trackingUrlRaw, '') : '';
        $note = trim((string) ($_POST['note'] ?? ''));

        $allowedStatuses = ['pending', 'confirmed', 'packed', 'dispatched', 'delivered', 'cancelled', 'rto'];
        if (!in_array($newStatus, $allowedStatuses, true)) {
            flash('error', 'Invalid order status.');
            redirect('orders.php');
        }

        $oStmt = $pdo->prepare('SELECT order_id, order_number, order_status FROM orders WHERE order_id = ? LIMIT 1');
        $oStmt->execute([$orderId]);
        $ord = $oStmt->fetch();
        if (!$ord) {
            flash('error', 'Order not found.');
            redirect('orders.php');
        }

        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE orders SET order_status = ?, courier_name = ?, tracking_code = ?, tracking_url = ? WHERE order_id = ?')
                ->execute([$newStatus, $courier !== '' ? $courier : null, $tracking !== '' ? $tracking : null, $trackingUrl !== '' ? $trackingUrl : null, $orderId]);

            $restored = false;
            if (!in_array($ord['order_status'], ['cancelled', 'rto'], true) && in_array($newStatus, ['cancelled', 'rto'], true)) {
                restore_order_stock($pdo, $orderId);
                $restored = true;
            }
            if ($newStatus === 'delivered') {
                credit_order_seller_earnings($pdo, $orderId);
            }

            $logNote = $note !== '' ? $note : "Status updated to {$newStatus}" . ($courier !== '' ? " ({$courier})" : '');
            if ($restored) {
                $logNote .= ' [stock restored]';
            }
            $pdo->prepare('INSERT INTO order_logs (order_id, admin_id, note) VALUES (?, ?, ?)')
                ->execute([$orderId, $adminId, $logNote]);
            $pdo->commit();
            flash('success', "Order {$ord['order_number']} updated to {$newStatus}" . ($restored ? ' and stock restored.' : '.'));
        } catch (PDOException $e) {
            $pdo->rollBack();
            // Surface DB trigger message (e.g. "Payment not verified") cleanly
            $msg = str_contains($e->getMessage(), 'Payment not verified')
                ? "Blocked by dispatch rule: Payment not verified for Order {$ord['order_number']}. Verify payment first before packing/dispatching."
                : 'Could not update order status.';
            flash('error', $msg);
        }
        redirect('orders.php');
    }
}

// Filters
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$payFilter = trim((string) ($_GET['pay'] ?? ''));
$q = trim((string) ($_GET['q'] ?? ''));

$sql = 'SELECT * FROM orders WHERE 1=1';
$params = [];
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

// Load payments, items, logs for displayed orders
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

$pageTitle = 'Orders & Payment Verification — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Admin Panel</div>
        <h1 class="h3 fw-bold mb-0">Orders &amp; <span class="text-trunk-gradient">Payment Verification</span></h1>
      </div>

      <form method="get" action="orders.php" class="d-flex flex-wrap gap-2">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Order #, phone, name..." class="form-control form-control-sm rounded-pill px-3" style="width:200px;">
        <select name="pay" class="form-select form-select-sm rounded-pill" style="width:auto;">
          <option value="">All Payment Status</option>
          <?php foreach (['awaiting_proof', 'under_verification', 'verified', 'rejected', 'cod_pending', 'cod_collected'] as $ps): ?>
            <option value="<?= e($ps) ?>" <?= $payFilter === $ps ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $ps)) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="status" class="form-select form-select-sm rounded-pill" style="width:auto;">
          <option value="">All Order Status</option>
          <?php foreach (['pending', 'confirmed', 'packed', 'dispatched', 'delivered', 'cancelled', 'rto'] as $os): ?>
            <option value="<?= e($os) ?>" <?= $statusFilter === $os ? 'selected' : '' ?>><?= e($os) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-trunk btn-sm">Filter</button>
      </form>
    </div>

    <?php if (!$orders): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
        <p class="text-muted mb-0">No orders matched your filter.</p>
      </div>
    <?php else: ?>
      <div class="d-grid gap-4">
        <?php foreach ($orders as $o):
          $oid = (int) $o['order_id'];
          $guestCode = !empty($o['customer_id']) ? guest_code((int) $o['customer_id']) : 'Guest';
          $payments = $paymentsByOrder[$oid] ?? [];
          $items = $itemsByOrder[$oid] ?? [];
          $logs = $logsByOrder[$oid] ?? [];
        ?>
          <div class="bg-white border rounded-4 p-4 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 pb-3 border-bottom">
              <div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                  <span class="fw-bold fs-5 brand-font" style="color:var(--trunk-blue);"><?= e($o['order_number']) ?></span>
                  <span class="badge rounded-pill" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);"><?= e($guestCode) ?></span>
                  <span class="badge bg-light text-dark border rounded-pill text-uppercase"><?= e($o['order_source']) ?></span>
                </div>
                <div class="small text-muted mt-1">
                  <strong><?= e($o['ship_name']) ?></strong> &middot; <?= e($o['ship_phone']) ?> &middot; <?= e($o['ship_city']) ?>, <?= e($o['ship_address']) ?>
                  <?= !empty($o['landmark']) ? ' (' . e($o['landmark']) . ')' : '' ?>
                </div>
              </div>
              <div class="text-end">
                <div class="fs-5 fw-bold" style="color:var(--trunk-emerald);"><?= money($o['total_npr']) ?></div>
                <div class="small">
                  <span class="badge bg-secondary text-uppercase"><?= e($o['order_status']) ?></span>
                  <span class="badge <?= $o['payment_status'] === 'verified' ? 'bg-success' : ($o['payment_status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?> text-uppercase">
                    <?= e(str_replace('_', ' ', $o['payment_status'])) ?>
                  </span>
                </div>
              </div>
            </div>

            <div class="row g-3 mt-1">
              <div class="col-lg-5">
                <div class="small fw-bold text-uppercase text-muted mb-2">Items</div>
                <?php foreach ($items as $it): ?>
                  <div class="d-flex justify-content-between small mb-1">
                    <span><?= e($it['product_name']) ?> &times; <?= (int) $it['quantity'] ?></span>
                    <span><?= money($it['line_total_npr']) ?></span>
                  </div>
                <?php endforeach; ?>

                <div class="small fw-bold text-uppercase text-muted mt-3 mb-2">Payment Proofs (<?= count($payments) ?>)</div>
                <?php if (!$payments): ?>
                  <div class="small text-muted">No payment proof submitted yet.</div>
                <?php else: ?>
                  <?php foreach ($payments as $p): ?>
                    <div class="border rounded-3 p-2 mb-2 small bg-light">
                      <div class="d-flex justify-content-between">
                        <strong><?= e(strtoupper($p['method'])) ?> &middot; <?= money($p['amount_npr']) ?></strong>
                        <span class="badge <?= $o['payment_status'] === 'verified' ? 'bg-success' : ($o['payment_status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= e(str_replace('_', ' ', $o['payment_status'])) ?></span>
                      </div>
                      <?php if (!empty($p['txn_ref'])): ?>
                        <div>Txn Ref: <code><?= e($p['txn_ref']) ?></code></div>
                      <?php endif; ?>
                      <?php if (!empty($p['proof_path'])): ?>
                        <div class="mt-1"><a href="../<?= e($p['proof_path']) ?>" target="_blank" rel="noopener">View Screenshot &rarr;</a></div>
                      <?php endif; ?>

                      <?php if ($o['payment_status'] !== 'verified'): ?>
                        <div class="d-flex gap-2 mt-2">
                          <form method="post" action="orders.php" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="verify_payment">
                            <input type="hidden" name="payment_id" value="<?= (int) $p['payment_id'] ?>">
                            <button type="submit" class="btn btn-success btn-sm py-0 px-2 rounded-pill">Verify</button>
                          </form>
                          <form method="post" action="orders.php" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reject_payment">
                            <input type="hidden" name="payment_id" value="<?= (int) $p['payment_id'] ?>">
                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2 rounded-pill">Reject</button>
                          </form>
                        </div>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>

              <div class="col-lg-4">
                <div class="small fw-bold text-uppercase text-muted mb-2">Update Order Status</div>
                <form method="post" action="orders.php" class="d-grid gap-2">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update_order">
                  <input type="hidden" name="order_id" value="<?= $oid ?>">
                  <select name="order_status" class="form-select form-select-sm rounded-3">
                    <?php foreach (['pending', 'confirmed', 'packed', 'dispatched', 'delivered', 'cancelled', 'rto'] as $st): ?>
                      <option value="<?= e($st) ?>" <?= $o['order_status'] === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <input type="text" name="courier_name" value="<?= e($o['courier_name'] ?? '') ?>" placeholder="Courier (Pathao / NCM)" class="form-control form-control-sm rounded-3">
                  <input type="text" name="tracking_code" value="<?= e($o['tracking_code'] ?? '') ?>" placeholder="Tracking ID" class="form-control form-control-sm rounded-3">
                  <input type="url" name="tracking_url" value="<?= e($o['tracking_url'] ?? '') ?>" placeholder="Courier Tracking Link (https://...)" class="form-control form-control-sm rounded-3">
                  <input type="text" name="note" placeholder="Audit note (optional)" class="form-control form-control-sm rounded-3">
                  <button type="submit" class="btn btn-trunk btn-sm">Save Status</button>
                </form>
              </div>

              <div class="col-lg-3">
                <div class="small fw-bold text-uppercase text-muted mb-2">Order Log</div>
                <?php if (!$logs): ?>
                  <div class="small text-muted">No logs yet.</div>
                <?php else: ?>
                  <ul class="list-unstyled small mb-0 d-grid gap-1" style="max-height:190px;overflow-y:auto;">
                    <?php foreach ($logs as $lg): ?>
                      <li class="border-start border-2 ps-2" style="border-color:var(--trunk-emerald) !important;">
                        <div class="fw-semibold"><?= e($lg['note']) ?></div>
                        <?php if (!empty($lg['admin_name'])): ?><div class="text-muted">by <?= e($lg['admin_name']) ?></div><?php endif; ?>
                        <div class="text-muted" style="font-size:.7rem;"><?= e(date('M d H:i', strtotime($lg['created_at']))) ?></div>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
