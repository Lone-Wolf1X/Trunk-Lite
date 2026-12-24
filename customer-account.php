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

$oStmt = $pdo->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC');
$oStmt->execute([$cid]);
$orders = $oStmt->fetchAll();

$itemsByOrder = [];
if ($orders) {
    $ids = array_map(static fn ($o) => (int) $o['order_id'], $orders);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $iStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($in)");
    $iStmt->execute($ids);
    foreach ($iStmt->fetchAll() as $it) {
        $itemsByOrder[(int) $it['order_id']][] = $it;
    }
}

$pageTitle = 'My Account — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4">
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
              <div class="small text-muted border-top pt-2 mt-2">
                <?php foreach ($itemsByOrder[$oid] as $it): ?>
                  <div><?= e($it['product_name']) ?> &times; <?= (int) $it['quantity'] ?> — <?= money($it['line_total_npr']) ?></div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <div class="mt-3 d-flex gap-2">
              <a href="track.php?order_no=<?= urlencode($o['order_number']) ?>&amp;phone=<?= urlencode($o['ship_phone']) ?>" class="btn btn-trunk-outline btn-sm">Track Details</a>
              <?php if ($o['payment_type'] === 'pay_first' && in_array($o['payment_status'], ['awaiting_proof', 'rejected'], true)): ?>
                <a href="payment.php?order_no=<?= urlencode($o['order_number']) ?>&amp;token=<?= urlencode(payment_token($o)) ?>" class="btn btn-trunk btn-sm">Upload Proof</a>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
