<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';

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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $order) {
    verify_csrf();
    $method = (string) ($_POST['method'] ?? 'bank_qr');
    if (!in_array($method, ['esewa', 'khalti', 'bank_transfer', 'bank_qr'], true)) {
        $method = 'bank_qr';
    }
    $ref = trim((string) ($_POST['transaction_ref'] ?? ''));
    $hasUpload = !empty($_FILES['proof_image']['name']);
    $proofPath = $hasUpload ? safe_upload_image($_FILES['proof_image'], 'proofs') : null;

    if ($hasUpload && $proofPath === null) {
        flash('error', 'Invalid file. Please upload a valid JPG, PNG, or WebP image (max 5MB).');
        redirect('payment.php?order_no=' . urlencode($order['order_number']) . '&token=' . urlencode($token));
    }

    if ($ref === '' && $proofPath === null) {
        flash('error', 'Please enter your transaction reference ID or upload a payment screenshot.');
        redirect('payment.php?order_no=' . urlencode($order['order_number']) . '&token=' . urlencode($token));
    }

    $pdo = db();

    // Friendly check for duplicate or resubmitted txn_ref
    if ($ref !== '') {
        $dupStmt = $pdo->prepare(
            'SELECT p.payment_id, o.order_number, o.payment_status
             FROM payments p
             JOIN orders o ON p.order_id = o.order_id
             WHERE p.txn_ref = ?
             LIMIT 1'
        );
        $dupStmt->execute([$ref]);
        $dup = $dupStmt->fetch();
        if ($dup) {
            $msg = $dup['order_number'] === $order['order_number']
                ? "This transaction reference ({$ref}) has already been submitted for this order ({$dup['payment_status']})."
                : "This transaction reference ({$ref}) has already been used on another order. Please enter a unique transaction reference.";
            flash('error', $msg);
            redirect('payment.php?order_no=' . urlencode($order['order_number']) . '&token=' . urlencode($token));
        }
    }

    try {
        $pdo->prepare(
            'INSERT INTO payments (order_id, method, amount_npr, txn_ref, proof_path)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([
            (int) $order['order_id'],
            $method,
            (float) $order['total_npr'],
            $ref !== '' ? $ref : null,
            $proofPath,
        ]);

        $pdo->prepare(
            'UPDATE orders SET payment_status = "under_verification"
             WHERE order_id = ? AND payment_status IN ("awaiting_proof", "rejected")'
        )->execute([(int) $order['order_id']]);

        flash('success', 'Payment proof submitted! Our team will verify it shortly.');
    } catch (PDOException $e) {
        error_log('Payment proof submit error: ' . $e->getMessage());
        flash('error', 'This transaction reference could not be submitted (it may already exist). Please check and try again.');
    }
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
        <div class="row g-3 align-items-center">
          <div class="col-md-7">
            <div class="small text-muted">Order Number</div>
            <div class="fs-5 fw-bold mb-2" style="color:var(--trunk-blue);"><?= e($order['order_number']) ?></div>
            <div class="small text-muted">Amount to Pay</div>
            <div class="fs-3 fw-bold mb-2" style="color:var(--trunk-emerald);"><?= money($order['total_npr']) ?></div>
            <div class="small">
              Payment Status:
              <span class="badge rounded-pill bg-warning text-dark text-uppercase"><?= e(str_replace('_', ' ', $order['payment_status'])) ?></span>
            </div>
          </div>
          <div class="col-md-5 text-center">
            <div class="border rounded-4 p-3 bg-light">
              <i class="bi bi-qr-code fs-1" style="color:var(--trunk-blue);"></i>
              <div class="small fw-bold mt-2"><?= e(app_config('company')) ?></div>
              <div class="small text-muted">Fonepay / eSewa / Khalti QR<br>(Add remarks: <?= e($order['order_number']) ?>)</div>
            </div>
          </div>
        </div>
      </div>

      <?php if ($order['payment_status'] === 'verified'): ?>
        <div class="alert alert-success rounded-4">
          <i class="bi bi-check-circle-fill me-1"></i>Payment verified! Your order is being prepared for dispatch.
        </div>
      <?php else: ?>
        <form method="post" action="payment.php" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 shadow-sm mb-3">
          <?= csrf_field() ?>
          <input type="hidden" name="order_no" value="<?= e($order['order_number']) ?>">
          <input type="hidden" name="token" value="<?= e($token) ?>">
          <h2 class="h5 fw-bold mb-3">Upload Payment Proof</h2>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Payment Method</label>
              <select name="method" class="form-select rounded-3">
                <option value="bank_qr">Fonepay / Bank QR</option>
                <option value="esewa">eSewa</option>
                <option value="khalti">Khalti</option>
                <option value="bank_transfer">Bank Transfer</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Transaction Reference / ID</label>
              <input type="text" name="transaction_ref" placeholder="e.g. TXN123456" class="form-control rounded-3">
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold">Payment Screenshot (JPG / PNG / WebP, max 5MB)</label>
              <input type="file" name="proof_image" accept="image/jpeg,image/png,image/webp" class="form-control rounded-3">
            </div>
          </div>
          <div class="d-flex flex-wrap gap-2 mt-4">
            <button type="submit" class="btn btn-trunk"><i class="bi bi-upload me-1"></i>Submit Proof</button>
            <a href="<?= e(whatsapp_url($waMsg)) ?>" target="_blank" rel="noopener" class="btn btn-trunk-outline">
              <i class="bi bi-whatsapp text-success me-1"></i>Send Screenshot on WhatsApp
            </a>
          </div>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
