<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';

$guestIdInput = trim((string) ($_GET['guest_id'] ?? ''));
$orderNoInput = trim((string) ($_GET['order_no'] ?? ''));
$phoneInput = preg_replace('/\s+/', '', trim((string) ($_GET['phone'] ?? '')));

$orders = [];
$activeGuestCode = null;
$lookupError = '';
$mode = 'auto';

// 1. Explicit Single Order Lookup (order_no + phone)
if ($orderNoInput !== '' && $phoneInput !== '') {
    $mode = 'order';
    $stmt = db()->prepare('SELECT * FROM orders WHERE order_number = ? AND ship_phone = ? LIMIT 1');
    $stmt->execute([$orderNoInput, $phoneInput]);
    $row = $stmt->fetch();
    if ($row) {
        $orders = [$row];
        if (!empty($row['customer_id'])) {
            $activeGuestCode = guest_code((int) $row['customer_id']);
        }
    } else {
        $lookupError = 'No order found matching that Order Number and Phone Number.';
    }
}
// 2. Explicit Guest ID + Phone Lookup (full purchase history)
elseif ($guestIdInput !== '' && $phoneInput !== '') {
    $mode = 'guest';
    $cid = parse_guest_code($guestIdInput);
    if ($cid === null) {
        $lookupError = 'Invalid Guest ID format. Example: TRK-C00001';
    } else {
        $cStmt = db()->prepare('SELECT customer_id FROM customers WHERE customer_id = ? AND phone = ? AND deleted_at IS NULL LIMIT 1');
        $cStmt->execute([$cid, $phoneInput]);
        if (!$cStmt->fetchColumn()) {
            $lookupError = 'No guest profile found matching that Guest ID and Phone Number.';
        } else {
            $activeGuestCode = guest_code($cid);
            set_guest_identity($cid);
            $oStmt = db()->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC');
            $oStmt->execute([$cid]);
            $orders = $oStmt->fetchAll();
        }
    }
}
// 3. Auto-load from saved browser Guest ID cookie (no typing needed!)
elseif ($guestIdInput === '' && $orderNoInput === '') {
    $cid = current_guest_id();
    if ($cid !== null) {
        $activeGuestCode = guest_code($cid);
        $oStmt = db()->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC');
        $oStmt->execute([$cid]);
        $orders = $oStmt->fetchAll();
    }
}

// Load items and logs for matched orders
$itemsByOrder = [];
$logsByOrder = [];
if ($orders) {
    $ids = array_map(static fn ($o) => (int) $o['order_id'], $orders);
    $in = implode(',', array_fill(0, count($ids), '?'));

    $iStmt = db()->prepare("SELECT * FROM order_items WHERE order_id IN ($in)");
    $iStmt->execute($ids);
    foreach ($iStmt->fetchAll() as $it) {
        $itemsByOrder[(int) $it['order_id']][] = $it;
    }

    $lStmt = db()->prepare("SELECT * FROM order_logs WHERE order_id IN ($in) ORDER BY created_at DESC");
    $lStmt->execute($ids);
    foreach ($lStmt->fetchAll() as $lg) {
        $logsByOrder[(int) $lg['order_id']][] = $lg;
    }
}

$steps = ['pending', 'confirmed', 'packed', 'dispatched', 'delivered'];
$pageTitle = 'Track Order & Guest History — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:860px;">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Live Tracking</div>
      <h1 class="h2 fw-bold mb-1">Track Order &amp; <span class="text-trunk-gradient">Guest History</span></h1>
      <p class="text-muted small mb-0">Use your <strong>Unique Guest ID</strong> to view all past orders &amp; delivery updates without creating an account, or track a single order.</p>
    </div>

    <?php if ($activeGuestCode): ?>
      <div class="rounded-4 p-3 mb-4 border d-flex flex-wrap justify-content-between align-items-center gap-2" style="background:var(--trunk-mint-bg);border-color:#bde5d8 !important;">
        <div>
          <span class="small text-muted">Active Guest ID:</span>
          <strong class="ms-1 brand-font fs-5" style="color:var(--trunk-blue);"><?= e($activeGuestCode) ?></strong>
          <span class="badge rounded-pill ms-2" style="background:var(--trunk-emerald);"><?= count($orders) ?> Order<?= count($orders) === 1 ? '' : 's' ?></span>
        </div>
        <div class="d-flex gap-2">
          <a href="profile.php" class="btn btn-trunk-outline btn-sm"><i class="bi bi-geo-alt me-1"></i>Address Book</a>
          <a href="shop.php" class="btn btn-trunk btn-sm">Continue Shopping</a>
        </div>
      </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
      <div class="col-md-6">
        <form method="get" action="track.php" class="bg-white border rounded-4 p-3 p-md-4 h-100 shadow-sm">
          <h2 class="h6 fw-bold mb-3"><i class="bi bi-person-badge me-1" style="color:var(--trunk-emerald);"></i>Full History by Guest ID</h2>
          <div class="mb-2">
            <input type="text" name="guest_id" value="<?= e($guestIdInput ?: ($activeGuestCode ?? '')) ?>" placeholder="Guest ID (e.g. TRK-C00001)" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="mb-3">
            <input type="tel" name="phone" value="<?= e($phoneInput) ?>" placeholder="Phone Number (98XXXXXXXX)" class="form-control form-control-sm rounded-3" required>
          </div>
          <button type="submit" class="btn btn-trunk btn-sm w-100">View My Orders</button>
        </form>
      </div>

      <div class="col-md-6">
        <form method="get" action="track.php" class="bg-white border rounded-4 p-3 p-md-4 h-100 shadow-sm">
          <h2 class="h6 fw-bold mb-3"><i class="bi bi-box-seam me-1" style="color:var(--trunk-emerald);"></i>Single Order Lookup</h2>
          <div class="mb-2">
            <input type="text" name="order_no" value="<?= e($orderNoInput) ?>" placeholder="Order No. (e.g. TRK-20261224-XXXXXX)" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="mb-3">
            <input type="tel" name="phone" value="<?= e($phoneInput) ?>" placeholder="Phone Number (98XXXXXXXX)" class="form-control form-control-sm rounded-3" required>
          </div>
          <button type="submit" class="btn btn-trunk-outline btn-sm w-100">Track Single Order</button>
        </form>
      </div>
    </div>

    <?php if ($lookupError !== ''): ?>
      <div class="alert alert-danger rounded-4"><?= e($lookupError) ?></div>
    <?php elseif ($orders): ?>
      <div class="d-grid gap-4">
        <?php foreach ($orders as $o):
          $oid = (int) $o['order_id'];
          $curStatus = (string) $o['order_status'];
          $stepIdx = array_search($curStatus, $steps, true);
        ?>
          <div class="bg-white border rounded-4 p-4 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
              <div>
                <div class="fw-bold fs-5 brand-font" style="color:var(--trunk-blue);"><?= e($o['order_number']) ?></div>
                <div class="small text-muted">Placed on <?= e(date('M d, Y h:i A', strtotime($o['created_at']))) ?> &middot; <?= e($o['ship_city']) ?></div>
              </div>
              <div class="text-end">
                <span class="badge rounded-pill px-3 py-2 text-uppercase" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);">
                  <?= e(str_replace('_', ' ', $curStatus)) ?>
                </span>
                <div class="small text-muted mt-1">
                  <?= e(strtoupper($o['payment_type'])) ?>:
                  <strong><?= e(str_replace('_', ' ', $o['payment_status'])) ?></strong>
                </div>
              </div>
            </div>

            <?php if ($stepIdx !== false): ?>
              <div class="d-flex justify-content-between align-items-center gap-1 my-3 text-center small">
                <?php foreach ($steps as $idx => $st): ?>
                  <div class="flex-fill">
                    <div class="rounded-pill py-1 px-2 fw-semibold" style="font-size:.72rem;<?= $idx <= $stepIdx ? 'background:var(--trunk-emerald);color:#fff;' : 'background:#edf2f5;color:#7a8b99;' ?>">
                      <?= e(ucfirst($st)) ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <?php if (!empty($itemsByOrder[$oid])): ?>
              <div class="border-top pt-3 mt-3">
                <div class="small fw-bold text-uppercase text-muted mb-2">Items</div>
                <?php foreach ($itemsByOrder[$oid] as $it): ?>
                  <div class="d-flex justify-content-between small mb-1">
                    <span><?= e($it['product_name']) ?> &times; <?= (int) $it['quantity'] ?></span>
                    <span class="fw-semibold"><?= money($it['line_total_npr']) ?></span>
                  </div>
                <?php endforeach; ?>
                <div class="d-flex justify-content-between fw-bold border-top pt-2 mt-2" style="color:var(--trunk-blue);">
                  <span>Total (incl. delivery)</span>
                  <span><?= money($o['total_npr']) ?></span>
                </div>
              </div>
            <?php endif; ?>

            <?php if (!empty($o['courier_name']) || !empty($o['tracking_code']) || !empty($o['tracking_url'])): ?>
              <div class="alert alert-light border rounded-3 py-2 px-3 small mt-3 mb-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                  <i class="bi bi-truck me-1" style="color:var(--trunk-emerald);"></i>
                  <strong>Courier:</strong> <?= e($o['courier_name'] ?? 'Assigned') ?>
                  <?php if (!empty($o['tracking_code'])): ?>
                    &middot; <strong>Tracking ID:</strong> <?= e($o['tracking_code']) ?>
                  <?php endif; ?>
                </div>
                <?php $tUrl = safe_url($o['tracking_url'] ?? '', ''); ?>
                <?php if ($tUrl !== ''): ?>
                  <a href="<?= e($tUrl) ?>" target="_blank" rel="noopener" class="btn btn-trunk btn-sm py-1 px-3">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Live Courier Tracking
                  </a>
                <?php endif; ?>
              </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-2 mt-3">
              <?php if ($o['payment_type'] === 'pay_first' && in_array($o['payment_status'], ['awaiting_proof', 'rejected'], true)): ?>
                <a href="payment.php?order_no=<?= urlencode($o['order_number']) ?>&amp;token=<?= urlencode(payment_token($o)) ?>" class="btn btn-trunk btn-sm">
                  <i class="bi bi-qr-code me-1"></i>Pay &amp; Upload Proof
                </a>
              <?php endif; ?>
              <a href="<?= e(whatsapp_url("Hi TRUNK! I have a question about Order {$o['order_number']}.")) ?>" target="_blank" rel="noopener" class="btn btn-trunk-outline btn-sm">
                <i class="bi bi-whatsapp text-success me-1"></i>WhatsApp Support
              </a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
        <i class="bi bi-truck fs-1 text-muted"></i>
        <h2 class="h5 fw-bold mt-3">No orders to display yet</h2>
        <p class="text-muted small mb-0">Enter your Guest ID or Order Number above, or place your first order from the shop.</p>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
