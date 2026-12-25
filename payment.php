<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/includes/payment_methods_helper.php';

$orderNo = trim((string) ($_GET['order_no'] ?? $_POST['order_no'] ?? ''));
$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$order = null;
$accessDenied = false;

if ($orderNo !== '') {
    $stmt = db()->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1');
    $stmt->execute([$orderNo]);
    $candidate = $stmt->fetch() ?: null;
    if ($candidate) {
        if (verify_payment_token($candidate, $token)) {
            $order = $candidate;
        } else {
            $accessDenied = true;
            http_response_code(403);
        }
    }
}

$activeMethods = get_payment_methods(db(), true);
$wallets = array_values(array_filter($activeMethods, static fn(array $m): bool => ($m['type'] ?? '') === 'wallet'));
$banks = array_values(array_filter($activeMethods, static fn(array $m): bool => ($m['type'] ?? '') === 'bank'));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $order) {
    verify_csrf();
    $res = submit_order_payment_proof(
        db(),
        $order,
        [
            'method_id' => (int) ($_POST['method_id'] ?? 0),
            'method'    => (string) ($_POST['method'] ?? 'bank_qr'),
            'txn_ref'   => (string) ($_POST['transaction_ref'] ?? ''),
        ],
        $_FILES['proof_image'] ?? [],
        true
    );

    flash($res['ok'] ? 'success' : 'error', (string) $res['message']);
    redirect('payment.php?order_no=' . urlencode($order['order_number']) . '&token=' . urlencode($token));
}

$pageTitle = 'Payment QR & Proof — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container" style="max-width:740px;">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Pay First Verification</div>
      <h1 class="h2 fw-bold mb-1">Payment <span class="text-trunk-gradient">QR &amp; Proof</span></h1>
    </div>

    <?php if ($accessDenied): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
        <i class="bi bi-shield-lock fs-1 text-danger"></i>
        <h2 class="h5 fw-bold mt-3">Access Denied</h2>
        <p class="text-muted small mb-3">This payment link is missing or has an invalid security token. Please open the payment link from your Order Tracking page.</p>
        <a href="track.php" class="btn btn-trunk">Go to Track Order</a>
      </div>
    <?php elseif (!$order): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
        <p class="text-muted mb-3">Order not found. Please check your tracking page.</p>
        <a href="track.php" class="btn btn-trunk">Track Order</a>
      </div>
    <?php else: ?>
      <?php
        $guestCode = !empty($order['customer_id']) ? guest_code((int) $order['customer_id']) : null;
        $waMsg = sprintf(
            'Hi TRUNK! Payment proof for Order %s%s — Amount: %s.',
            $order['order_number'],
            $guestCode ? " (Guest ID: {$guestCode})" : '',
            money($order['total_npr'])
        );
      ?>

      <?php if ($guestCode): ?>
        <div class="rounded-4 p-3 p-md-4 mb-4 border" style="background:var(--trunk-mint-bg);border-color:#bde5d8 !important;">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);">Your Unique Guest ID</div>
              <div class="fs-4 fw-bold brand-font" style="color:var(--trunk-blue);"><?= e($guestCode) ?></div>
              <div class="small text-muted">Save this ID! Use it anytime on <a href="track.php" class="fw-semibold">Track Order</a> to see your full purchase history &amp; delivery status without logging in.</div>
            </div>
            <a href="track.php?guest_id=<?= urlencode($guestCode) ?>&phone=<?= urlencode((string) $order['ship_phone']) ?>" class="btn btn-trunk-outline btn-sm">
              <i class="bi bi-clock-history me-1"></i>View My Orders
            </a>
          </div>
        </div>
      <?php endif; ?>

      <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
          <div>
            <div class="small text-muted">Order Number</div>
            <div class="fs-5 fw-bold mb-1" style="color:var(--trunk-blue);"><?= e($order['order_number']) ?></div>
            <div class="small">
              Payment Status:
              <?php if ($order['payment_status'] === 'verified'): ?>
                <span class="badge rounded-pill bg-success text-uppercase">Verified</span>
              <?php elseif ($order['payment_status'] === 'under_verification'): ?>
                <span class="badge rounded-pill bg-info text-dark text-uppercase">Pending Verification</span>
              <?php elseif ($order['payment_status'] === 'rejected'): ?>
                <span class="badge rounded-pill bg-danger text-uppercase">Rejected — Re-upload Proof</span>
              <?php else: ?>
                <span class="badge rounded-pill bg-warning text-dark text-uppercase"><?= e(str_replace('_', ' ', $order['payment_status'])) ?></span>
              <?php endif; ?>
            </div>
          </div>
          <div class="text-md-end">
            <div class="small text-muted">Exact Amount to Pay</div>
            <div class="fs-2 fw-bold" style="color:var(--trunk-emerald);"><?= money($order['total_npr']) ?></div>
            <div class="small text-muted">Remarks: <strong><?= e($order['order_number']) ?></strong></div>
          </div>
        </div>
      </div>

      <?php if ($order['payment_status'] === 'verified'): ?>
        <div class="alert alert-success rounded-4">
          <i class="bi bi-check-circle-fill me-1"></i>Payment verified! Your order is confirmed and being prepared for dispatch.
        </div>
      <?php else: ?>
        <?php if ($order['payment_status'] === 'under_verification'): ?>
          <div class="alert alert-info rounded-4 border-info-subtle mb-4">
            <i class="bi bi-hourglass-split me-1"></i>
            <strong>Payment Pending Verification:</strong> Your payment proof has been received. Our team will verify it against our wallet/bank statement before confirming your order.
          </div>
        <?php elseif ($order['payment_status'] === 'rejected'): ?>
          <div class="alert alert-danger rounded-4 mb-4">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <strong>Previous Proof Rejected:</strong> Please verify your payment and submit a clear screenshot with the correct unique Transaction ID below.
          </div>
        <?php endif; ?>

        <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
              <h2 class="h5 fw-bold mb-0">Step 1: Choose Wallet or Bank Account</h2>
              <div class="small text-muted">Send <strong><?= money($order['total_npr']) ?></strong> to any active account below.</div>
            </div>
            <?php if ($wallets && $banks): ?>
              <ul class="nav nav-pills nav-fill gap-2" id="payTabs" role="tablist">
                <li class="nav-item" role="presentation">
                  <button class="nav-link active btn-sm py-1 px-3 rounded-pill" id="wallet-tab" data-bs-toggle="pill" data-bs-target="#wallet-pane" type="button" role="tab">
                    <i class="bi bi-wallet2 me-1"></i>Wallets (<?= count($wallets) ?>)
                  </button>
                </li>
                <li class="nav-item" role="presentation">
                  <button class="nav-link btn-sm py-1 px-3 rounded-pill" id="bank-tab" data-bs-toggle="pill" data-bs-target="#bank-pane" type="button" role="tab">
                    <i class="bi bi-bank me-1"></i>Bank Transfer (<?= count($banks) ?>)
                  </button>
                </li>
              </ul>
            <?php endif; ?>
          </div>

          <?php if (!$activeMethods): ?>
            <div class="alert alert-warning rounded-3 mb-0">
              No online wallet or bank accounts are currently configured. Please contact us on WhatsApp to complete payment.
            </div>
          <?php else: ?>
            <div class="tab-content">
              <?php
                $renderMethods = static function (array $list): void {
                    echo '<div class="row g-3">';
                    foreach ($list as $pm) {
                        $mid = (int) $pm['method_id'];
                        $qr = trim((string) ($pm['qr_image_path'] ?? ''));
                        $isBank = ($pm['type'] ?? '') === 'bank';
                        echo '<div class="col-md-6">';
                        echo '<div class="border rounded-4 p-3 h-100 d-flex flex-column justify-content-between" style="background:var(--trunk-mint-bg);border-color:#c6e6d2 !important;">';
                        echo '<div>';
                        echo '<div class="d-flex justify-content-between align-items-start gap-2 mb-2">';
                        echo '<span class="fw-bold" style="color:var(--trunk-blue);">' . e((string) $pm['title']) . '</span>';
                        echo '<span class="badge bg-white text-dark border small text-uppercase">' . e($isBank ? 'Bank' : 'Wallet') . '</span>';
                        echo '</div>';
                        echo '<div class="small text-muted">Account Name</div>';
                        echo '<div class="fw-semibold small mb-2">' . e((string) $pm['account_name']) . '</div>';
                        if ($isBank && !empty($pm['branch_name'])) {
                            echo '<div class="small text-muted">Branch</div>';
                            echo '<div class="fw-semibold small mb-2">' . e((string) $pm['branch_name']) . '</div>';
                        }
                        echo '<div class="small text-muted">' . ($isBank ? 'Account Number' : 'Wallet ID / Phone') . '</div>';
                        echo '<div class="bg-white rounded-3 px-2 py-1 border d-flex justify-content-between align-items-center mb-2">';
                        echo '<code class="fw-bold text-dark small">' . e((string) $pm['account_number']) . '</code>';
                        echo '<button type="button" class="btn btn-sm btn-link text-decoration-none py-0 px-1 copy-acc-btn" data-copy="' . e((string) $pm['account_number']) . '"><i class="bi bi-copy me-1"></i>Copy</button>';
                        echo '</div>';
                        if (!empty($pm['instructions'])) {
                            echo '<div class="small text-muted mb-2">' . e((string) $pm['instructions']) . '</div>';
                        }
                        echo '</div>';
                        if ($qr !== '') {
                            echo '<div class="bg-white border rounded-3 p-2 text-center mt-2">';
                            echo '<img src="' . e($qr) . '" alt="' . e((string) $pm['title']) . ' QR" class="img-fluid rounded-2" style="max-height:170px;object-fit:contain;">';
                            echo '<div class="mt-2 d-flex justify-content-center gap-2">';
                            echo '<a href="' . e($qr) . '" download="' . e((string) $pm['code']) . '-qr.png" class="btn btn-sm btn-outline-success rounded-pill"><i class="bi bi-download me-1"></i>Save QR</a>';
                            echo '<a href="' . e($qr) . '" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary rounded-pill"><i class="bi bi-zoom-in me-1"></i>Open</a>';
                            echo '</div>';
                            echo '</div>';
                        }
                        echo '</div></div>';
                    }
                    echo '</div>';
                };
              ?>
              <?php if ($wallets): ?>
                <div class="tab-pane fade show active" id="wallet-pane" role="tabpanel">
                  <?php $renderMethods($wallets); ?>
                </div>
              <?php endif; ?>
              <?php if ($banks): ?>
                <div class="tab-pane fade <?= !$wallets ? 'show active' : '' ?>" id="bank-pane" role="tabpanel">
                  <?php $renderMethods($banks); ?>
                </div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>

        <form method="post" action="payment.php" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 shadow-sm mb-3">
          <?= csrf_field() ?>
          <input type="hidden" name="order_no" value="<?= e($order['order_number']) ?>">
          <input type="hidden" name="token" value="<?= e($token) ?>">
          <h2 class="h5 fw-bold mb-1">Step 2: Upload Payment Proof</h2>
          <p class="small text-muted mb-3">Both Transaction ID and Payment Screenshot are required. Your order stays <strong>Payment Pending Verification</strong> until manually confirmed.</p>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Payment Account Used *</label>
              <select name="method_id" class="form-select rounded-3" required>
                <?php if ($activeMethods): ?>
                  <?php foreach ($activeMethods as $pm): ?>
                    <option value="<?= (int) $pm['method_id'] ?>"><?= e((string) $pm['title']) ?> (<?= e((string) $pm['account_number']) ?>)</option>
                  <?php endforeach; ?>
                <?php else: ?>
                  <option value="0">Bank / Wallet QR</option>
                <?php endif; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Transaction Reference / ID *</label>
              <input type="text" name="transaction_ref" required maxlength="120" placeholder="e.g. TXN123456 or Bank Ref" class="form-control rounded-3">
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold">Payment Screenshot * (JPG / PNG / WebP, max 5MB)</label>
              <input type="file" name="proof_image" required accept="image/jpeg,image/png,image/webp" class="form-control rounded-3">
            </div>
          </div>
          <div class="d-flex flex-wrap gap-2 mt-4">
            <button type="submit" class="btn btn-trunk"><i class="bi bi-upload me-1"></i>Submit Proof for Verification</button>
            <a href="<?= e(whatsapp_url($waMsg)) ?>" target="_blank" rel="noopener" class="btn btn-trunk-outline">
              <i class="bi bi-whatsapp text-success me-1"></i>Need Help on WhatsApp
            </a>
          </div>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<script>
document.querySelectorAll('.copy-acc-btn').forEach(function (btn) {
  btn.addEventListener('click', function () {
    const val = btn.getAttribute('data-copy') || '';
    if (!val) return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(val).then(function () {
        const prev = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied';
        setTimeout(function () { btn.innerHTML = prev; }, 1600);
      });
    }
  });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
