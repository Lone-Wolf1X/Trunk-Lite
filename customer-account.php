<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';

if (empty($_SESSION['customer_id'])) {
    redirect('customer-login.php');
}

$cid = (int) $_SESSION['customer_id'];
$pdo = db();

$cStmt = $pdo->prepare('SELECT * FROM customers WHERE customer_id = ? AND deleted_at IS NULL LIMIT 1');
$cStmt->execute([$cid]);
$customer = $cStmt->fetch();
if (!$customer) {
    redirect('customer-logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = (string) ($_POST['privacy_action'] ?? '');
    if ($act === 'toggle_marketing') {
        $opt = isset($_POST['marketing_opt_in']) ? 1 : 0;
        $pdo->prepare('UPDATE customers SET marketing_opt_in = ?, unsubscribed_at = ? WHERE customer_id = ?')
            ->execute([$opt, $opt ? null : date('Y-m-d H:i:s'), $cid]);
        flash('success', $opt ? 'Subscribed to seasonal updates.' : 'Unsubscribed from promotional emails.');
        redirect('customer-account.php#privacy');
    } elseif ($act === 'delete_account') {
        $anonEmail = 'deleted_' . $cid . '_' . bin2hex(random_bytes(3)) . '@deleted.trunk.local';
        $anonPhone = '000' . str_pad((string) $cid, 7, '0', STR_PAD_LEFT);
        $pdo->prepare(
            'UPDATE customers
             SET full_name = "Deleted User", email = ?, phone = ?, password_hash = NULL, google_id = NULL,
                 is_active = 0, marketing_opt_in = 0, deleted_at = NOW()
             WHERE customer_id = ?'
        )->execute([$anonEmail, $anonPhone, $cid]);
        session_destroy();
        redirect('index.php');
    }
}

$oStmt = $pdo->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC');
$oStmt->execute([$cid]);
$orders = $oStmt->fetchAll();

$itemsByOrder = [];
$reviewedMap = [];
if ($orders) {
    $ids = array_map(static fn ($o) => (int) $o['order_id'], $orders);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $iStmt = $pdo->prepare(
        "SELECT oi.*, p.slug AS product_slug,
                (SELECT COALESCE(pi.thumb_url, pi.image_path)
                 FROM product_images pi
                 WHERE pi.product_id = oi.product_id
                 ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.image_id ASC
                 LIMIT 1) AS thumb
         FROM order_items oi
         LEFT JOIN products p ON p.product_id = oi.product_id
         WHERE oi.order_id IN ($in)"
    );
    $iStmt->execute($ids);
    foreach ($iStmt->fetchAll() as $it) {
        $itemsByOrder[(int) $it['order_id']][] = $it;
    }

    $rStmt = $pdo->prepare("SELECT order_id, product_id FROM product_reviews WHERE customer_id = ? OR order_id IN ($in)");
    $rStmt->execute(array_merge([$cid], $ids));
    foreach ($rStmt->fetchAll() as $rr) {
        if (!empty($rr['order_id'])) {
            $reviewedMap[(int) $rr['order_id'] . '_' . (int) $rr['product_id']] = true;
        }
        $reviewedMap['prod_' . (int) $rr['product_id']] = true;
    }
}

require_once __DIR__ . '/includes/review_helpers.php';
$pendingReviewBanner = get_pending_delivered_review_items($pdo, $cid, 6);

$pageTitle = 'My Account — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4">
    <?php if ($pendingReviewBanner): ?>
      <div class="alert border rounded-4 p-3 p-md-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3 shadow-sm" style="background:#fffbeb;border-color:#fde68a !important;">
        <div>
          <div class="small fw-bold text-uppercase" style="color:#b45309;">Order Delivered! Share Your Experience</div>
          <div class="fw-bold" style="color:var(--trunk-blue);">
            <?= count($pendingReviewBanner) ?> delivered item(s) waiting for your rating, review &amp; photos
          </div>
          <div class="small text-muted">Product: <?= e($pendingReviewBanner[0]['product_name']) ?> (<?= e($pendingReviewBanner[0]['order_number']) ?>)</div>
        </div>
        <button type="button" class="btn btn-warning text-dark fw-bold btn-sm rounded-pill px-4"
                onclick='window.openDeliveredReviewModal && window.openDeliveredReviewModal(<?= e(json_encode($pendingReviewBanner[0], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>)'>
          <i class="bi bi-star-fill me-1"></i>Rate &amp; Upload Photos Now
        </button>
      </div>
    <?php endif; ?>

    <div class="rounded-4 p-4 mb-4 border d-flex flex-wrap justify-content-between align-items-center gap-3" style="background:var(--trunk-mint-bg);border-color:#bde5d8 !important;">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);">
          Customer ID: <?= e(guest_code($cid)) ?>
          <?php if (!empty($customer['email_verified_at'])): ?>
            <span class="badge bg-success ms-1">Email Verified &#10003;</span>
          <?php endif; ?>
        </div>
        <h1 class="h3 fw-bold mb-0" style="color:var(--trunk-blue);"><?= e($customer['full_name']) ?></h1>
        <div class="small text-muted"><?= e($customer['email'] ?? '') ?> &middot; <?= e($customer['phone'] ?? '') ?></div>
      </div>
      <div class="d-flex gap-2">
        <a href="profile.php" class="btn btn-trunk-outline btn-sm"><i class="bi bi-geo-alt me-1"></i>Address Book</a>
        <a href="shop.php" class="btn btn-trunk btn-sm">Shop Now</a>
        <a href="customer-logout.php" class="btn btn-outline-danger btn-sm rounded-pill">Logout</a>
      </div>
    </div>

    <h2 class="h5 fw-bold mb-3">My Orders (<?= count($orders) ?>)</h2>
    <?php if (!$orders): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
        <p class="text-muted mb-3">You haven't placed any orders yet.</p>
        <a href="shop.php" class="btn btn-trunk">Start Shopping</a>
      </div>
    <?php else: ?>
      <div class="d-grid gap-3">
        <?php foreach ($orders as $o): $oid = (int) $o['order_id']; ?>
          <div class="bg-white border rounded-4 p-4 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
              <div>
                <div class="fw-bold fs-5" style="color:var(--trunk-blue);"><?= e($o['order_number']) ?></div>
                <div class="small text-muted"><?= e(date('M d, Y h:i A', strtotime($o['created_at']))) ?> &middot; <?= e($o['ship_city']) ?></div>
              </div>
              <div class="text-end">
                <span class="badge bg-secondary text-uppercase"><?= e($o['order_status']) ?></span>
                <span class="badge bg-info text-dark text-uppercase"><?= e(str_replace('_', ' ', $o['payment_status'])) ?></span>
                <div class="fw-bold mt-1"><?= money($o['total_npr']) ?></div>
              </div>
            </div>
            <?php if (!empty($itemsByOrder[$oid])): ?>
              <div class="small text-muted border-top pt-2 mt-2 d-grid gap-1">
                <?php foreach ($itemsByOrder[$oid] as $it):
                  $thumb = !empty($it['thumb']) ? (string) $it['thumb'] : 'assets/images/banner.png';
                ?>
                  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span><?= e($it['product_name']) ?> &times; <?= (int) $it['quantity'] ?> — <?= money($it['line_total_npr']) ?></span>
                    <?php if ($o['order_status'] === 'delivered'):
                      $pid = (int) $it['product_id'];
                      $isReviewed = !empty($reviewedMap[$oid . '_' . $pid]) || !empty($reviewedMap['prod_' . $pid]);
                    ?>
                      <?php if ($isReviewed): ?>
                        <a href="product.php?slug=<?= urlencode((string) ($it['product_slug'] ?? '')) ?>#reviews-section" class="badge bg-success-subtle text-success border border-success-subtle text-decoration-none rounded-pill px-2 py-1">
                          <i class="bi bi-check2 me-1"></i>Reviewed
                        </a>
                      <?php else: ?>
                        <button type="button" class="btn btn-outline-warning text-dark btn-sm py-0 px-2 rounded-pill"
                                onclick='window.openDeliveredReviewModal && window.openDeliveredReviewModal(<?= e(json_encode([
                                    "order_id" => $oid,
                                    "order_number" => (string) $o["order_number"],
                                    "product_id" => $pid,
                                    "product_name" => (string) $it["product_name"],
                                    "thumb" => $thumb,
                                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>)'>
                          <i class="bi bi-star-fill text-warning me-1"></i>Rate &amp; Review
                        </button>
                      <?php endif; ?>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <div class="mt-3 d-flex gap-2">
              <a href="track.php?order_no=<?= urlencode($o['order_number']) ?>&amp;phone=<?= urlencode($o['ship_phone']) ?>" class="btn btn-trunk-outline btn-sm">Track Details</a>
              <?php if (in_array($o['order_status'], ['confirmed', 'packed', 'dispatched', 'delivered'], true)): ?>
                <a href="invoice.php?order_id=<?= (int) $o['order_id'] ?>" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm"><i class="bi bi-receipt me-1"></i>Invoice</a>
              <?php endif; ?>
              <?php if ($o['payment_type'] === 'pay_first' && in_array($o['payment_status'], ['awaiting_proof', 'rejected'], true)): ?>
                <a href="payment.php?order_no=<?= urlencode($o['order_number']) ?>&amp;token=<?= urlencode(payment_token($o)) ?>" class="btn btn-trunk btn-sm">Upload Proof</a>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <!-- Privacy, Unsubscribe & Data Deletion Controls -->
    <div id="privacy" class="bg-white border rounded-4 p-4 shadow-sm mt-4">
      <h2 class="h5 fw-bold mb-2"><i class="bi bi-shield-check me-2 text-success"></i>Privacy, Consent &amp; Data Controls</h2>
      <p class="small text-muted mb-3">Manage your promotional email consent or permanently delete and anonymize your account data.</p>

      <div class="row g-3 align-items-center">
        <div class="col-md-7">
          <form method="post" action="customer-account.php" class="d-flex align-items-center gap-3">
            <?= csrf_field() ?>
            <input type="hidden" name="privacy_action" value="toggle_marketing">
            <div class="form-check form-switch m-0">
              <input class="form-check-input" type="checkbox" name="marketing_opt_in" value="1" id="accMktSwitch" data-ui="squash" <?= !empty($customer['marketing_opt_in']) ? 'checked' : '' ?> onchange="this.form.submit()">
              <label class="form-check-label small fw-semibold" for="accMktSwitch">Receive seasonal offers &amp; updates (optional)</label>
            </div>
          </form>
        </div>
        <div class="col-md-5 text-md-end">
          <form method="post" action="customer-account.php" id="deleteAccForm" class="d-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="privacy_action" value="delete_account">
            <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3" data-hold-confirm="Hold 1s to Delete Account &amp; Data" data-hold-ms="900">
              <i class="bi bi-trash me-1"></i>Hold to Delete My Data
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
