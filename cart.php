<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/product_helpers.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $productId = (int) ($_POST['product_id'] ?? 0);
    $qty = max(1, (int) ($_POST['qty'] ?? 1));

    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }

    if ($action === 'add' && $productId > 0) {
        $stmt = db()->prepare(
            'SELECT p.product_id, p.name, p.stock_qty, p.product_type
             FROM products p
             JOIN categories c ON p.category_id = c.category_id
             WHERE p.product_id = ? AND p.is_active = 1 AND p.approval_status = "approved" AND c.is_active = 1
             LIMIT 1'
        );
        $stmt->execute([$productId]);
        $prod = $stmt->fetch();
        if ($prod) {
            $newQty = min(20, ((int) ($_SESSION['cart'][$productId] ?? 0)) + $qty);
            if ($prod['product_type'] !== 'hamper' && (int) $prod['stock_qty'] < $newQty) {
                $newQty = max(1, (int) $prod['stock_qty']);
            }
            $_SESSION['cart'][$productId] = $newQty;
            flash('success', $prod['name'] . ' added to your bag.');
        }
    } elseif ($action === 'update' && $productId > 0) {
        $reqQty = (int) ($_POST['qty'] ?? 0);
        if ($reqQty <= 0) {
            unset($_SESSION['cart'][$productId]);
            flash('success', 'Item removed from bag.');
        } else {
            $_SESSION['cart'][$productId] = min(20, $reqQty);
            flash('success', 'Bag updated.');
        }
    } elseif ($action === 'remove' && $productId > 0) {
        unset($_SESSION['cart'][$productId]);
        flash('success', 'Item removed from bag.');
    } elseif ($action === 'clear') {
        $_SESSION['cart'] = [];
        flash('success', 'Bag cleared.');
    }

    redirect('cart.php');
}

$cart = cart_items();
$lines = [];
$subtotal = 0.0;
$requiresPayFirst = setting('cod_enabled', '0') !== '1';

if ($cart) {
    $ids = array_map('intval', array_keys($cart));
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare(
        "SELECT p.*,
                (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.product_id ORDER BY pi.sort_order ASC, pi.image_id ASC LIMIT 1) AS primary_image
         FROM products p
         JOIN categories c ON p.category_id = c.category_id
         WHERE p.product_id IN ($in) AND p.is_active = 1 AND p.approval_status = 'approved' AND c.is_active = 1"
    );
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $p) {
        $pid = (int) $p['product_id'];
        $q = max(1, (int) ($cart[$pid] ?? 1));
        attach_campaign_deal($p);
        $unitPrice = effective_price($p, $q);
        $lineTotal = $unitPrice * $q;
        $subtotal += $lineTotal;
        if ($p['payment_mode'] === 'pay_first') {
            $requiresPayFirst = true;
        }
        $lines[] = ['product' => $p, 'qty' => $q, 'unit_price' => $unitPrice, 'line_total' => $lineTotal];
    }
}

$pageTitle = 'Shopping Bag — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Bag</div>
        <h1 class="h2 fw-bold mb-0">Your <span class="text-trunk-gradient">Shopping Bag</span></h1>
      </div>
      <?php if ($lines): ?>
        <form method="post" action="cart.php">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="clear">
          <button type="submit" class="btn btn-outline-secondary btn-sm rounded-pill">Clear Bag</button>
        </form>
      <?php endif; ?>
    </div>

    <?php if (!$lines): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
        <i class="bi bi-bag fs-1 text-muted"></i>
        <h2 class="h5 fw-bold mt-3">Your bag is empty</h2>
        <p class="text-muted small mb-4">Add a curated hamper or beauty item to get started.</p>
        <a href="shop.php" class="btn btn-trunk">Browse Shop</a>
      </div>
    <?php else: ?>
      <div class="row g-4">
        <div class="col-lg-8">
          <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm d-grid gap-3">
            <?php foreach ($lines as $line): $p = $line['product']; ?>
              <div class="d-flex gap-3 align-items-center pb-3 border-bottom">
                <a href="product.php?slug=<?= urlencode((string) $p['slug']) ?>" class="flex-shrink-0">
                  <img src="<?= e(product_image_url($p['primary_image'] ?? null)) ?>" alt="<?= e($p['name']) ?>" class="rounded-3" style="width:82px;height:82px;object-fit:cover;">
                </a>
                <div class="flex-grow-1 min-w-0">
                  <a href="product.php?slug=<?= urlencode((string) $p['slug']) ?>" class="fw-bold text-dark text-decoration-none d-block text-truncate"><?= e($p['name']) ?></a>
                  <div class="small text-muted mb-1"><?= money($line['unit_price']) ?> &middot; <?= payment_badge_html((string) $p['payment_mode']) ?></div>
                  <div class="d-flex align-items-center gap-2 mt-2">
                    <form method="post" action="cart.php" class="d-inline-flex align-items-center gap-1">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="update">
                      <input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                      <input type="number" name="qty" value="<?= (int) $line['qty'] ?>" min="1" max="20" class="form-control form-control-sm text-center rounded-pill" style="width:66px;">
                      <button type="submit" class="btn btn-trunk-outline btn-sm py-0 px-2">Update</button>
                    </form>
                    <form method="post" action="cart.php" class="m-0">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="remove">
                      <input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                      <button type="submit" class="btn btn-link btn-sm text-danger text-decoration-none p-0 ms-2">Remove</button>
                    </form>
                  </div>
                </div>
                <div class="fw-bold text-end" style="color:var(--trunk-blue);">
                  <?= money($line['line_total']) ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="col-lg-4">
          <div class="bg-white border rounded-4 p-4 shadow-sm">
            <h2 class="h5 fw-bold mb-3">Order Summary</h2>
            <div class="d-flex justify-content-between mb-2">
              <span class="text-muted">Subtotal</span>
              <span class="fw-bold"><?= money($subtotal) ?></span>
            </div>
            <div class="d-flex justify-content-between small text-muted mb-3">
              <span>Delivery</span>
              <span>Calculated at checkout</span>
            </div>
            <?php if ($requiresPayFirst): ?>
              <div class="alert alert-warning py-2 px-3 small rounded-3 mb-3">
                <i class="bi bi-qr-code me-1"></i><strong>Pay First Required:</strong> Your bag requires QR/bank payment verification before dispatch.
              </div>
            <?php endif; ?>
            <a href="checkout.php" class="btn btn-trunk w-100 snow-cap">Proceed to Guest Checkout <i class="bi bi-arrow-right ms-1"></i></a>
            <div class="small text-muted text-center mt-2">
              <i class="bi bi-person-badge me-1"></i>No login required — you'll get a unique Guest ID to track all orders.
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
