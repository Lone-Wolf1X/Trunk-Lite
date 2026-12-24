<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];
$pid = (int) ($_GET['id'] ?? $_POST['product_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT p.*, c.name AS cat_name, v.business_name AS seller_name, v.vendor_id
     FROM products p
     JOIN categories c ON p.category_id = c.category_id
     LEFT JOIN vendors v ON p.vendor_id = v.vendor_id
     WHERE p.product_id = ? LIMIT 1'
);
$stmt->execute([$pid]);
$p = $stmt->fetch();

if (!$p) {
    flash('error', 'Product not found.');
    redirect('products.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'approve') {
        $pdo->prepare('UPDATE products SET approval_status = "approved", is_active = 1, rejection_reason = NULL, approved_by = ?, approved_at = NOW() WHERE product_id = ?')
            ->execute([$adminId, $pid]);
        if (!empty($p['vendor_id'])) {
            notify_panel('seller', (int) $p['vendor_id'], 'product_approved', 'Product approved', $p['name'] . ' is now live on TRUNK.', '/seller/products.php');
        }
        flash('success', 'Product approved and live!');
    } elseif ($action === 'reject') {
        $reason = trim((string) ($_POST['rejection_reason'] ?? 'Does not meet catalog guidelines'));
        $pdo->prepare('UPDATE products SET approval_status = "rejected", is_active = 0, rejection_reason = ? WHERE product_id = ?')
            ->execute([$reason, $pid]);
        if (!empty($p['vendor_id'])) {
            notify_panel('seller', (int) $p['vendor_id'], 'product_rejected', 'Product rejected', $p['name'] . ': ' . $reason, '/seller/products.php');
        }
        flash('error', 'Product rejected.');
    }
    redirect('product-review.php?id=' . $pid);
}

$imgs = $pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC');
$imgs->execute([$pid]);
$images = $imgs->fetchAll();

$pageTitle = 'Review: ' . $p['name'] . ' — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4" style="max-width:920px;">
    <p class="small mb-2"><a href="products.php" class="text-decoration-none">&larr; Back to Products</a></p>
    <div class="bg-white border rounded-4 p-4 shadow-sm">
      <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
          <h1 class="h4 fw-bold mb-1"><?= e($p['name']) ?></h1>
          <div class="small text-muted">SKU: <?= e($p['sku']) ?> &middot; Category: <?= e($p['cat_name']) ?> &middot; Seller: <?= e($p['seller_name'] ?? 'TRUNK') ?></div>
        </div>
        <span class="badge <?= $p['approval_status'] === 'approved' ? 'bg-success' : ($p['approval_status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?> text-uppercase"><?= e($p['approval_status']) ?></span>
      </div>

      <div class="d-flex gap-2 flex-wrap mb-3">
        <?php foreach ($images as $im): ?>
          <img src="../<?= e($im['image_path']) ?>" class="rounded-3 border" style="width:140px;height:140px;object-fit:cover;" alt="">
        <?php endforeach; ?>
      </div>

      <p class="small text-secondary"><?= nl2br(e($p['description'] ?? 'No description')) ?></p>
      <div class="small mb-4">
        <strong>Price:</strong> <?= money($p['price_npr']) ?>
        <?php if (!empty($p['mrp_npr'])): ?> &middot; <strong>MRP:</strong> <?= money($p['mrp_npr']) ?><?php endif; ?>
        <?php if (!empty($p['offer_price_npr'])): ?> &middot; <strong>Offer:</strong> <?= money($p['offer_price_npr']) ?><?php endif; ?>
        &middot; <strong>Stock:</strong> <?= (int) $p['stock_qty'] ?>
      </div>

      <div class="d-flex flex-wrap gap-2">
        <form method="post" action="product-review.php" class="m-0">
          <?= csrf_field() ?>
          <input type="hidden" name="product_id" value="<?= $pid ?>">
          <input type="hidden" name="action" value="approve">
          <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Approve &amp; Publish</button>
        </form>
        <form method="post" action="product-review.php" class="d-flex gap-2 m-0">
          <?= csrf_field() ?>
          <input type="hidden" name="product_id" value="<?= $pid ?>">
          <input type="hidden" name="action" value="reject">
          <input type="text" name="rejection_reason" placeholder="Rejection reason..." class="form-control form-control-sm" required>
          <button type="submit" class="btn btn-outline-danger btn-sm">Reject</button>
        </form>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
