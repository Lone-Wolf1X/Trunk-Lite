<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/mail_helper.php';
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];
$pid = (int) ($_GET['id'] ?? $_POST['product_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT p.*, c.name AS cat_name, v.business_name AS seller_name, v.vendor_id, v.pan_no AS seller_pan, v.vat_no AS seller_vat, vu.email AS seller_email, v.owner_name AS seller_owner
     FROM products p
     JOIN categories c ON p.category_id = c.category_id
     LEFT JOIN vendors v ON p.vendor_id = v.vendor_id
     LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id
     WHERE p.product_id = ? LIMIT 1'
);
$stmt->execute([$pid]);
$p = $stmt->fetch();

if (!$p) {
    flash('error', 'Product not found.');
    redirect('products.php');
}

$assignedCats = [];
$catMatchesSeller = true;
if (!empty($p['vendor_id'])) {
    $acStmt = $pdo->prepare(
        'SELECT c.category_id, c.name, vc.allowed_type, vc.max_products
         FROM vendor_categories vc
         JOIN categories c ON vc.category_id = c.category_id
         WHERE vc.vendor_id = ? ORDER BY c.name ASC'
    );
    $acStmt->execute([(int) $p['vendor_id']]);
    $assignedCats = $acStmt->fetchAll();
    $catMatchesSeller = false;
    foreach ($assignedCats as $ac) {
        if ((int) $ac['category_id'] === (int) $p['category_id']) {
            $catMatchesSeller = true;
            break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'approve') {
        if (!empty($p['vendor_id']) && !$catMatchesSeller) {
            flash('error', 'Cannot approve: this product\'s category (' . $p['cat_name'] . ') is NOT in the seller\'s assigned categories. Reject it or ask seller to move it.');
            redirect('product-review.php?id=' . $pid);
        }
        $pdo->prepare('UPDATE products SET approval_status = "approved", is_active = 1, rejection_reason = NULL, approved_by = ?, approved_at = NOW() WHERE product_id = ?')
            ->execute([$adminId, $pid]);
        if (!empty($p['vendor_id'])) {
            notify_panel('seller', (int) $p['vendor_id'], 'product_approved', 'Product approved & live', $p['name'] . ' is now live on TRUNK.', '/seller/products.php?status=approved');
        }
        log_audit('admin', $adminId, 'approve_product', "Approved product #{$pid} ({$p['name']})", 'product', $pid);
        flash('success', 'Product approved and live on TRUNK!');
    } elseif ($action === 'return_to_seller') {
        $reason = trim((string) ($_POST['return_reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Product details incomplete (e.g. missing description or images). Please edit and resubmit.';
        }
        $pdo->prepare('UPDATE products SET approval_status = "returned", is_active = 1, rejection_reason = ? WHERE product_id = ?')
            ->execute([$reason, $pid]);
        if (!empty($p['vendor_id'])) {
            $editUrl = seller_portal_url('product-upload.php?edit=' . $pid);
            notify_panel('seller', (int) $p['vendor_id'], 'product_returned', 'Product Returned for Edit', $p['name'] . ': ' . $reason, '/seller/product-upload.php?edit=' . $pid);
            if (!empty($p['seller_email'])) {
                $safeName = htmlspecialchars((string) ($p['seller_owner'] ?? 'Seller'), ENT_QUOTES, 'UTF-8');
                $safeProd = htmlspecialchars((string) $p['name'], ENT_QUOTES, 'UTF-8');
                $safeReason = nl2br(htmlspecialchars($reason, ENT_QUOTES, 'UTF-8'));
                $safeUrl = htmlspecialchars($editUrl, ENT_QUOTES, 'UTF-8');
                @send_mail(
                    (string) $p['seller_email'],
                    (string) ($p['seller_owner'] ?? 'Seller'),
                    'TRUNK Product Returned for Edit: ' . $p['name'],
                    "<div style='font-family:Inter,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;border:1px solid #fde68a;border-radius:14px;background:#fff'><h2 style='color:#b45309;margin:0 0 10px'>Product Returned for Update</h2><p>Hi <strong>{$safeName}</strong>,</p><p>Your product <strong>{$safeProd}</strong> needs a small update before going live:</p><div style='padding:12px 14px;background:#fffbeb;border:1px solid #fde68a;border-radius:10px;margin:14px 0;color:#92400e'><strong>Admin Note:</strong><br>{$safeReason}</div><p><a href='{$safeUrl}' style='display:inline-block;background:#2E8B57;color:#fff;text-decoration:none;font-weight:bold;padding:10px 22px;border-radius:999px'>Edit Product &amp; Resubmit &rarr;</a></p></div>"
                );
            }
        }
        log_audit('admin', $adminId, 'return_product', "Returned product #{$pid} ({$p['name']}) to seller: {$reason}", 'product', $pid);
        flash('success', 'Product returned to seller so they can edit and resubmit.');
    } elseif ($action === 'reject') {
        $reason = trim((string) ($_POST['rejection_reason'] ?? 'Product does not match assigned category or store policy.'));
        $pdo->prepare('UPDATE products SET approval_status = "rejected", is_active = 0, rejection_reason = ? WHERE product_id = ?')
            ->execute([$reason, $pid]);
        if (!empty($p['vendor_id'])) {
            notify_panel('seller', (int) $p['vendor_id'], 'product_rejected', 'Product rejected', $p['name'] . ': ' . $reason, '/seller/products.php?status=rejected');
        }
        log_audit('admin', $adminId, 'reject_product', "Rejected product #{$pid} ({$p['name']}): {$reason}", 'product', $pid);
        flash('error', 'Product rejected.');
    }
    redirect('product-review.php?id=' . $pid);
}

$imgs = $pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC');
$imgs->execute([$pid]);
$images = $imgs->fetchAll();

$st = (string) $p['approval_status'];
$stCls = $st === 'approved' ? 'bg-success' : ($st === 'rejected' ? 'bg-danger' : ($st === 'returned' ? 'bg-info text-dark' : 'bg-warning text-dark'));

$pageTitle = 'Review: ' . $p['name'] . ' — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <a href="products.php?status=<?= urlencode($st === 'draft' ? 'all' : $st) ?>" class="btn btn-trunk-outline btn-sm">&larr; Back to Products</a>
      <span class="badge <?= $stCls ?> text-uppercase px-3 py-2"><?= e($st) ?></span>
    </div>

    <div class="row g-4">
      <!-- LEFT: Product Preview & Details -->
      <div class="col-lg-7">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h1 class="h4 fw-bold mb-1"><?= e($p['name']) ?></h1>
          <div class="small text-muted mb-3">
            SKU: <code><?= e($p['sku']) ?></code> &middot; Category: <strong><?= e($p['cat_name']) ?></strong> &middot; Seller: <strong><?= e($p['seller_name'] ?? 'TRUNK') ?></strong>
          </div>

          <div class="d-flex gap-2 flex-wrap mb-3">
            <?php foreach ($images as $im): ?>
              <a href="../<?= e($im['image_path']) ?>" target="_blank" rel="noopener">
                <img src="../<?= e($im['image_path']) ?>" class="rounded-3 border" style="width:120px;height:120px;object-fit:cover;" alt="">
              </a>
            <?php endforeach; ?>
          </div>

          <div class="p-3 rounded-3 bg-light border small mb-3">
            <div class="fw-bold mb-1">Product Description</div>
            <?php if (trim((string) ($p['description'] ?? '')) === ''): ?>
              <div class="text-danger fw-semibold"><i class="bi bi-exclamation-circle me-1"></i>Description is missing! Consider returning to seller to add details.</div>
            <?php else: ?>
              <div class="text-secondary"><?= nl2br(e($p['description'])) ?></div>
            <?php endif; ?>
          </div>

          <div class="row g-2 small">
            <div class="col-6 col-md-3"><div class="p-2 bg-light rounded-3"><div class="text-muted">Price</div><div class="fw-bold"><?= money($p['price_npr']) ?></div></div></div>
            <div class="col-6 col-md-3"><div class="p-2 bg-light rounded-3"><div class="text-muted">MRP / Offer</div><div class="fw-bold"><?= !empty($p['offer_price_npr']) ? money($p['offer_price_npr']) : (!empty($p['mrp_npr']) ? money($p['mrp_npr']) : '-') ?></div></div></div>
            <div class="col-6 col-md-3"><div class="p-2 bg-light rounded-3"><div class="text-muted">Stock</div><div class="fw-bold"><?= (int) $p['stock_qty'] ?></div></div></div>
            <div class="col-6 col-md-3"><div class="p-2 bg-light rounded-3"><div class="text-muted">Tax</div><div class="fw-bold text-uppercase"><?= (float) ($p['vat_rate'] ?? 0) > 0 ? '13% VAT' : 'PAN 0%' ?></div></div></div>
          </div>

          <?php if (!empty($p['rejection_reason'])): ?>
            <div class="alert alert-warning rounded-3 small mt-3 mb-0">
              <strong>Last Review Note:</strong> <?= e((string) $p['rejection_reason']) ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- RIGHT: Assigned Category Check & 3 Review Actions -->
      <div class="col-lg-5 d-grid gap-3">
        <?php if (!empty($p['vendor_id'])): ?>
          <div class="bg-white border rounded-4 p-4 shadow-sm">
            <h2 class="h6 fw-bold mb-2">Assigned Category &amp; Tax Check</h2>
            <div class="p-3 rounded-3 border mb-3 <?= $catMatchesSeller ? 'bg-success bg-opacity-10 border-success-subtle' : 'bg-danger bg-opacity-10 border-danger-subtle' ?> small">
              <div class="fw-bold mb-1">
                <?php if ($catMatchesSeller): ?>
                  <i class="bi bi-check-circle-fill text-success me-1"></i>Category Match Passed: <?= e($p['cat_name']) ?>
                <?php else: ?>
                  <i class="bi bi-exclamation-triangle-fill text-danger me-1"></i>Category Mismatch: <?= e($p['cat_name']) ?> is NOT assigned!
                <?php endif; ?>
              </div>
              <div class="text-muted mb-1">
                Seller PAN: <code><?= e($p['seller_pan'] ?? '-') ?></code><?= !empty($p['seller_vat']) ? ' &middot; VAT: <code>' . e($p['seller_vat']) . '</code>' : ' (Non-VAT)' ?>
              </div>
              <div>
                Assigned:
                <?php foreach ($assignedCats as $ac): ?>
                  <span class="badge bg-white text-dark border me-1"><?= e($ac['name']) ?></span>
                <?php endforeach; ?>
              </div>
            </div>

            <!-- Action 1: Approve -->
            <form method="post" action="product-review.php" class="d-grid mb-3">
              <?= csrf_field() ?>
              <input type="hidden" name="product_id" value="<?= $pid ?>">
              <input type="hidden" name="action" value="approve">
              <button type="submit" class="btn btn-success py-2 fw-semibold" <?= !$catMatchesSeller ? 'disabled' : '' ?>>
                <i class="bi bi-check2-circle me-1"></i>Approve &amp; Publish Live
              </button>
            </form>

            <!-- Action 2: Return to Seller (Fixable issues like missing description) -->
            <form method="post" action="product-review.php" class="border rounded-3 p-3 bg-warning bg-opacity-10 border-warning-subtle mb-3">
              <?= csrf_field() ?>
              <input type="hidden" name="product_id" value="<?= $pid ?>">
              <input type="hidden" name="action" value="return_to_seller">
              <div class="small fw-bold text-dark mb-2"><i class="bi bi-arrow-return-left me-1"></i>Return to Seller (Editable Fix)</div>
              <div class="d-flex flex-wrap gap-1 mb-2">
                <button type="button" class="btn btn-light border btn-sm py-0" style="font-size:11px;" onclick="document.getElementById('retReasonInput').value='Product description is missing. Please add detailed features & specifications and resubmit.'">Missing Description</button>
                <button type="button" class="btn btn-light border btn-sm py-0" style="font-size:11px;" onclick="document.getElementById('retReasonInput').value='Please upload clearer product images showing the actual item.'">Unclear Images</button>
                <button type="button" class="btn btn-light border btn-sm py-0" style="font-size:11px;" onclick="document.getElementById('retReasonInput').value='Please verify MRP / selling price / tax settings and resubmit.'">Check Pricing</button>
              </div>
              <textarea name="return_reason" id="retReasonInput" rows="2" class="form-control form-control-sm rounded-3 mb-2" placeholder="Explain what the seller should fix..." required></textarea>
              <button type="submit" class="btn btn-warning text-dark btn-sm w-100 fw-semibold">Return for Edit &amp; Resubmit</button>
            </form>

            <!-- Action 3: Reject (Against Assigned Category / Policy) -->
            <form method="post" action="product-review.php" class="border rounded-3 p-3 bg-danger bg-opacity-10 border-danger-subtle">
              <?= csrf_field() ?>
              <input type="hidden" name="product_id" value="<?= $pid ?>">
              <input type="hidden" name="action" value="reject">
              <div class="small fw-bold text-danger mb-2"><i class="bi bi-x-circle me-1"></i>Reject (Against Assigned Category / Policy)</div>
              <input type="text" name="rejection_reason" class="form-control form-control-sm rounded-3 mb-2" value="<?= !$catMatchesSeller ? 'Uploaded outside your assigned categories (' . e($p['cat_name']) . ').' : '' ?>" placeholder="Rejection reason (category mismatch or policy violation)..." required>
              <button type="submit" class="btn btn-outline-danger btn-sm w-100">Reject Product</button>
            </form>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
