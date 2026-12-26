<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/returns_helper.php';
require_admin();

$pdo = db();
$adminId = (int) ($_SESSION['admin_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_return') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $res = create_return_case($pdo, $orderId, [
            'return_type'       => (string) ($_POST['return_type'] ?? 'customer_return'),
            'reason'            => (string) ($_POST['reason'] ?? ''),
            'refund_amount_npr' => (float) ($_POST['refund_amount_npr'] ?? 0),
            'admin_notes'       => (string) ($_POST['admin_notes'] ?? ''),
        ], $adminId, 'admin');
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        redirect('returns.php');
    }

    if ($action === 'reconcile') {
        $returnId = (int) ($_POST['return_id'] ?? 0);
        $res = process_return_reconciliation($pdo, $returnId, [
            'item_condition'         => (string) ($_POST['item_condition'] ?? 'pending_inspection'),
            'status'                 => (string) ($_POST['status'] ?? 'requested'),
            'refund_status'          => (string) ($_POST['refund_status'] ?? 'none'),
            'refund_amount_npr'      => (float) ($_POST['refund_amount_npr'] ?? 0),
            'refund_ref'             => (string) ($_POST['refund_ref'] ?? ''),
            'admin_notes'            => (string) ($_POST['admin_notes'] ?? ''),
            'restock_inventory'      => isset($_POST['restock_inventory']),
            'reverse_seller_earning' => isset($_POST['reverse_seller_earning']),
        ], $adminId);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        redirect('returns.php');
    }
}

$prefillOrderId = (int) ($_GET['order_id'] ?? 0);
$recentOrders = $pdo->query(
    "SELECT order_id, order_number, ship_name, total_npr, order_status, payment_status
     FROM orders
     WHERE order_status IN ('dispatched', 'delivered', 'rto', 'cancelled')
     ORDER BY order_id DESC
     LIMIT 60"
)->fetchAll(PDO::FETCH_ASSOC);

$filterCond = trim((string) ($_GET['condition'] ?? ''));
$sql = "SELECT r.*, o.order_number, o.ship_name, o.ship_phone, o.total_npr, o.order_status, o.payment_status,
               v.business_name AS seller_name
        FROM order_returns r
        JOIN orders o ON o.order_id = r.order_id
        LEFT JOIN vendors v ON v.vendor_id = r.vendor_id";
$params = [];
if ($filterCond !== '') {
    $sql .= ' WHERE r.item_condition = ?';
    $params[] = $filterCond;
}
$sql .= ' ORDER BY r.return_id DESC';
$rStmt = $pdo->prepare($sql);
$rStmt->execute($params);
$returns = $rStmt->fetchAll(PDO::FETCH_ASSOC);

$stats = $pdo->query(
    "SELECT
        COUNT(*) AS total_cases,
        SUM(CASE WHEN item_condition = 'pending_inspection' THEN 1 ELSE 0 END) AS pending_inspection,
        SUM(CASE WHEN inventory_restocked = 1 THEN 1 ELSE 0 END) AS restocked_count,
        SUM(CASE WHEN item_condition IN ('damaged', 'not_returned', 'invalid_claim') THEN 1 ELSE 0 END) AS loss_or_invalid,
        COALESCE(SUM(CASE WHEN refund_status = 'processed' THEN refund_amount_npr ELSE 0 END), 0) AS total_refunded
     FROM order_returns"
)->fetch(PDO::FETCH_ASSOC) ?: [];

$pageTitle = 'Returns, Refunds & Reconciliation — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Inventory &amp; Financial Reconciliation</div>
        <h1 class="h3 fw-bold mb-0">Returns, Refunds &amp; <span class="text-trunk-gradient">Reconciliation</span></h1>
        <p class="small text-muted mb-0">Inspect returned items, verify whether stock came back resellable or damaged/invalid, process refunds, and reconcile seller earnings.</p>
      </div>
      <a href="orders.php" class="btn btn-trunk-outline btn-sm">Back to Orders &rarr;</a>
    </div>

    <!-- Reconciliation KPIs -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <div class="small text-muted">Pending Inspection</div>
          <div class="fs-4 fw-bold text-warning"><?= (int) ($stats['pending_inspection'] ?? 0) ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <div class="small text-muted">Restocked (Resellable)</div>
          <div class="fs-4 fw-bold text-success"><?= (int) ($stats['restocked_count'] ?? 0) ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <div class="small text-muted">Damaged / Invalid / Missing</div>
          <div class="fs-4 fw-bold text-danger"><?= (int) ($stats['loss_or_invalid'] ?? 0) ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <div class="small text-muted">Total Refunded</div>
          <div class="fs-4 fw-bold" style="color:var(--trunk-blue);"><?= money((float) ($stats['total_refunded'] ?? 0)) ?></div>
        </div>
      </div>
    </div>

    <div class="row g-4">
      <!-- Open Return / Refund Case -->
      <div class="col-lg-4">
        <form method="post" action="returns.php" class="bg-white border rounded-4 p-4 shadow-sm d-grid gap-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create_return">
          <h2 class="h5 fw-bold mb-0">Open Return / Refund Case</h2>
          <div>
            <label class="form-label small fw-semibold">Select Order *</label>
            <select name="order_id" class="form-select form-select-sm rounded-3" required>
              <option value="">Choose order...</option>
              <?php foreach ($recentOrders as $ro): ?>
                <option value="<?= (int) $ro['order_id'] ?>" <?= $prefillOrderId === (int) $ro['order_id'] ? 'selected' : '' ?>>
                  <?= e($ro['order_number']) ?> — <?= e($ro['ship_name']) ?> (<?= money($ro['total_npr']) ?> · <?= e($ro['order_status']) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="row g-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Return Type</label>
              <select name="return_type" class="form-select form-select-sm rounded-3">
                <option value="customer_return">Customer Return</option>
                <option value="rto">Courier RTO</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Refund Amount (NPR)</label>
              <input type="number" step="0.01" min="0" name="refund_amount_npr" value="0" class="form-control form-control-sm rounded-3">
            </div>
          </div>
          <div>
            <label class="form-label small fw-semibold">Reason *</label>
            <input type="text" name="reason" required placeholder="e.g. Damaged on arrival / Size issue / Customer refused" class="form-control form-control-sm rounded-3">
          </div>
          <div>
            <label class="form-label small fw-semibold">Internal Note</label>
            <textarea name="admin_notes" rows="2" class="form-control form-control-sm rounded-3" placeholder="Optional inspection note..."></textarea>
          </div>
          <button type="submit" class="btn btn-trunk btn-sm rounded-pill">Create Return Case</button>
        </form>
      </div>

      <!-- Reconciliation Queue -->
      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h5 fw-bold mb-0">Reconciliation Queue</h2>
            <div class="d-flex flex-wrap gap-1">
              <?php foreach (['' => 'All', 'pending_inspection' => 'Pending', 'resellable' => 'Resellable', 'damaged' => 'Damaged', 'invalid_claim' => 'Invalid'] as $ck => $cl): ?>
                <a href="returns.php<?= $ck !== '' ? '?condition=' . urlencode($ck) : '' ?>" class="btn btn-sm <?= $filterCond === $ck ? 'btn-trunk' : 'btn-outline-secondary' ?> rounded-pill py-0 px-2"><?= e($cl) ?></a>
              <?php endforeach; ?>
            </div>
          </div>

          <?php if (!$returns): ?>
            <div class="text-muted small text-center py-4">No return or refund cases found.</div>
          <?php else: ?>
            <div class="d-grid gap-3">
              <?php foreach ($returns as $r): ?>
                <form method="post" action="returns.php" class="border rounded-4 p-3 bg-light">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reconcile">
                  <input type="hidden" name="return_id" value="<?= (int) $r['return_id'] ?>">
                  <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                    <div>
                      <span class="fw-bold">#<?= (int) $r['return_id'] ?> · <?= e($r['order_number']) ?></span>
                      <span class="badge bg-white text-dark border ms-1"><?= e(strtoupper($r['return_type'])) ?></span>
                      <div class="small text-muted"><?= e($r['ship_name']) ?> · Seller: <?= e($r['seller_name'] ?: 'TRUNK Official') ?> · Order Total: <?= money($r['total_npr']) ?></div>
                      <div class="small mt-1"><strong>Reason:</strong> <?= e($r['reason']) ?></div>
                    </div>
                    <div class="text-end small">
                      <?php if ((int) $r['inventory_restocked'] === 1): ?>
                        <span class="badge bg-success">Inventory Restocked</span>
                      <?php endif; ?>
                      <?php if ((int) $r['seller_earning_reversed'] === 1): ?>
                        <span class="badge bg-dark">Earning Reversed</span>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold mb-1">Physical Inspection</label>
                      <select name="item_condition" class="form-select form-select-sm">
                        <option value="pending_inspection" <?= $r['item_condition'] === 'pending_inspection' ? 'selected' : '' ?>>Pending Inspection</option>
                        <option value="resellable" <?= $r['item_condition'] === 'resellable' ? 'selected' : '' ?>>Returned — Resellable (Good)</option>
                        <option value="damaged" <?= $r['item_condition'] === 'damaged' ? 'selected' : '' ?>>Returned — Damaged (No Restock)</option>
                        <option value="not_returned" <?= $r['item_condition'] === 'not_returned' ? 'selected' : '' ?>>Not Returned by Customer/Courier</option>
                        <option value="invalid_claim" <?= $r['item_condition'] === 'invalid_claim' ? 'selected' : '' ?>>Invalid Return Claim (Reject)</option>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold mb-1">Case Status</label>
                      <select name="status" class="form-select form-select-sm">
                        <?php foreach (['requested', 'approved', 'item_received', 'refunded', 'rejected', 'closed'] as $stOpt): ?>
                          <option value="<?= e($stOpt) ?>" <?= $r['status'] === $stOpt ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $stOpt))) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold mb-1">Refund Status</label>
                      <select name="refund_status" class="form-select form-select-sm">
                        <?php foreach (['none', 'pending', 'processed', 'rejected'] as $rfOpt): ?>
                          <option value="<?= e($rfOpt) ?>" <?= $r['refund_status'] === $rfOpt ? 'selected' : '' ?>><?= e(ucfirst($rfOpt)) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold mb-1">Refund Amount (NPR)</label>
                      <input type="number" step="0.01" min="0" name="refund_amount_npr" value="<?= e((string) $r['refund_amount_npr']) ?>" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold mb-1">Refund Txn Ref</label>
                      <input type="text" name="refund_ref" value="<?= e((string) ($r['refund_ref'] ?? '')) ?>" placeholder="e.g. RFND-123" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold mb-1">Notes</label>
                      <input type="text" name="admin_notes" value="<?= e((string) ($r['admin_notes'] ?? '')) ?>" placeholder="Inspection note" class="form-control form-control-sm">
                    </div>
                  </div>

                  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 pt-2 border-top">
                    <div class="d-flex flex-wrap gap-3 small">
                      <label class="form-check-label d-flex align-items-center gap-1">
                        <input type="checkbox" name="restock_inventory" value="1" class="form-check-input" <?= (int) $r['inventory_restocked'] === 1 ? 'checked disabled' : '' ?>>
                        <span>Restock inventory (if resellable)</span>
                      </label>
                      <label class="form-check-label d-flex align-items-center gap-1">
                        <input type="checkbox" name="reverse_seller_earning" value="1" class="form-check-input" <?= (int) $r['seller_earning_reversed'] === 1 ? 'checked disabled' : '' ?>>
                        <span>Reverse seller pending earning</span>
                      </label>
                    </div>
                    <button type="submit" class="btn btn-trunk btn-sm rounded-pill px-3">Save Reconciliation</button>
                  </div>
                </form>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
