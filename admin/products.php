<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/image_helper.php';
require_once __DIR__ . '/../includes/emoji_helper.php';
require_once __DIR__ . '/../includes/pagination_helper.php';
require_admin();

$pdo = db();
$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
$q = trim((string) ($_GET['q'] ?? ''));
$catFilter = (int) ($_GET['category_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $sku = strtoupper(trim((string) ($_POST['sku'] ?? '')));
        $catId = (int) ($_POST['category_id'] ?? 0);
        $price = (float) ($_POST['price_npr'] ?? 0);
        $mrp = !empty($_POST['mrp_npr']) ? (float) $_POST['mrp_npr'] : null;
        $offer = !empty($_POST['offer_price_npr']) ? (float) $_POST['offer_price_npr'] : null;
        $stock = max(0, (int) ($_POST['stock_qty'] ?? 0));
        $type = ($_POST['product_type'] ?? 'item') === 'hamper' ? 'hamper' : 'item';
        $payMode = in_array($_POST['payment_mode'] ?? '', ['cod', 'pay_first', 'both'], true) ? $_POST['payment_mode'] : 'pay_first';
        $desc = trim((string) ($_POST['description'] ?? ''));

        if ($name === '' || $sku === '' || $catId <= 0 || $price <= 0) {
            flash('error', 'Name, SKU, Category, and valid Price are required.');
            redirect('products.php');
        }

        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-')) . '-' . substr(bin2hex(random_bytes(3)), 0, 4);
        try {
            $pdo->beginTransaction();
            $pdo->prepare(
                'INSERT INTO products (category_id, sku, name, slug, description, product_type, price_npr, mrp_npr, offer_price_npr, stock_qty, payment_mode, is_active, approval_status, approved_by, approved_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, "approved", ?, NOW())'
            )->execute([$catId, $sku, $name, $slug, $desc ?: null, $type, $price, $mrp, $offer, $stock, $payMode, (int) $_SESSION['admin_id']]);
            $pid = (int) $pdo->lastInsertId();

            if (!empty($_FILES['image']['tmp_name'])) {
                $opt = upload_and_optimize_image($_FILES['image'], 'products');
                $pdo->prepare('INSERT INTO product_images (product_id, image_path, image_webp, thumb_url, is_primary, sort_order) VALUES (?, ?, ?, ?, 1, 0)')
                    ->execute([$pid, $opt['path'], $opt['path'], $opt['thumb']]);
            } else {
                $pdo->prepare('INSERT INTO product_images (product_id, image_path, is_primary, sort_order) VALUES (?, "assets/images/banner.png", 1, 0)')
                    ->execute([$pid]);
            }
            $pdo->commit();
            flash('success', "Product '{$name}' added.");
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Could not add product: ' . $e->getMessage());
        }
        redirect('products.php');
    }

    if ($action === 'update') {
        $pid = (int) ($_POST['product_id'] ?? 0);
        $price = max(1, (float) ($_POST['price_npr'] ?? 0));
        $offer = !empty($_POST['offer_price_npr']) ? (float) $_POST['offer_price_npr'] : null;
        $stock = max(0, (int) ($_POST['stock_qty'] ?? 0));
        $payMode = in_array($_POST['payment_mode'] ?? '', ['cod', 'pay_first', 'both'], true) ? $_POST['payment_mode'] : 'pay_first';
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($pid > 0) {
            $pdo->prepare('UPDATE products SET price_npr = ?, offer_price_npr = ?, stock_qty = ?, payment_mode = ?, is_active = ? WHERE product_id = ?')
                ->execute([$price, $offer, $stock, $payMode, $isActive, $pid]);
            flash('success', 'Product updated.');
        }
        redirect('products.php?status=' . urlencode($statusFilter));
    }
}

$counts = ['all' => 0, 'pending' => 0, 'returned' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($pdo->query('SELECT approval_status, COUNT(*) AS cnt FROM products WHERE approval_status != "draft" GROUP BY approval_status')->fetchAll() as $cr) {
    $k = (string) $cr['approval_status'];
    if (isset($counts[$k])) {
        $counts[$k] = (int) $cr['cnt'];
        $counts['all'] += (int) $cr['cnt'];
    }
}

$categories = $pdo->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC')->fetchAll();
$where = ' WHERE p.approval_status != "draft"';
$params = [];
if (in_array($statusFilter, ['pending', 'returned', 'approved', 'rejected'], true)) {
    $where .= ' AND p.approval_status = ?';
    $params[] = $statusFilter;
}
if ($catFilter > 0) {
    $where .= ' AND p.category_id = ?';
    $params[] = $catFilter;
}
if ($q !== '') {
    $where .= ' AND (p.name LIKE ? OR p.sku LIKE ? OR v.business_name LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$cntStmt = $pdo->prepare('SELECT COUNT(*) FROM products p LEFT JOIN vendors v ON p.vendor_id = v.vendor_id' . $where);
$cntStmt->execute($params);
$prodPg = trunk_paginate((int) $cntStmt->fetchColumn(), (int) ($_GET['page'] ?? 1), 20);

$sql = 'SELECT p.*, c.name AS category_name, v.business_name AS seller_name,
               (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi WHERE pi.product_id = p.product_id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
        FROM products p
        JOIN categories c ON p.category_id = c.category_id
        LEFT JOIN vendors v ON p.vendor_id = v.vendor_id'
    . $where
    . ' ORDER BY FIELD(p.approval_status, "pending", "returned", "rejected", "approved"), p.product_id DESC LIMIT ' . (int) $prodPg['per_page'] . ' OFFSET ' . (int) $prodPg['offset'];
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$pageTitle = 'Products & Review — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Catalog Control</div>
        <h1 class="h3 fw-bold mb-0">Products &amp; <span class="text-trunk-gradient">Approval Queue</span></h1>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <a href="bulk-review.php" class="btn btn-trunk-outline btn-sm">
          <i class="bi bi-check2-all me-1"></i>Bulk Review Queue
        </a>
        <a href="category-requests.php" class="btn btn-trunk-outline btn-sm">
          <i class="bi bi-folder-check me-1"></i>Category Requests
        </a>
        <button type="button" class="btn btn-trunk btn-sm" data-bs-toggle="modal" data-bs-target="#addTrunkProductModal">
          <i class="bi bi-plus-circle me-1"></i>Add TRUNK Product
        </button>
      </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div class="d-flex flex-wrap gap-2">
        <?php
          $tabs = [
            'all' => ['All', 'bg-dark'],
            'pending' => ['Pending Review', 'bg-warning text-dark'],
            'returned' => ['Returned to Seller', 'bg-info text-dark'],
            'approved' => ['Approved', 'bg-success'],
            'rejected' => ['Rejected', 'bg-danger'],
          ];
          foreach ($tabs as $sk => [$sl, $sb]):
        ?>
          <a href="products.php?status=<?= e($sk) ?>" class="btn btn-sm rounded-pill <?= $statusFilter === $sk ? 'btn-trunk' : 'btn-trunk-outline' ?>">
            <?= e($sl) ?> <span class="badge <?= $sb ?> ms-1"><?= $counts[$sk] ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <form method="get" action="products.php" class="d-flex flex-wrap gap-2">
        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
        <select name="category_id" class="form-select form-select-sm rounded-pill" style="max-width:190px;">
          <option value="0">All Categories</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['category_id'] ?>" <?= $catFilter === (int) $c['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, SKU, seller..." class="form-control form-control-sm rounded-pill px-3" style="max-width:210px;">
        <button type="submit" class="btn btn-trunk-outline btn-sm">Filter</button>
      </form>
    </div>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
          <thead>
            <tr>
              <th>Product</th>
              <th>Category</th>
              <th>Price</th>
              <th>Offer</th>
              <th>Stock</th>
              <th>Pay</th>
              <th>Active</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$products): ?>
              <tr><td colspan="8" class="text-center text-muted py-5">No products match your filter.</td></tr>
            <?php else: ?>
              <?php foreach ($products as $p):
                $st = (string) $p['approval_status'];
                $stCls = $st === 'approved' ? 'bg-success' : ($st === 'rejected' ? 'bg-danger' : ($st === 'returned' ? 'bg-info text-dark' : 'bg-warning text-dark'));
              ?>
                <tr>
                  <form method="post" action="products.php?status=<?= urlencode($statusFilter) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <?php
                          $pMedia = $p;
                          if (!empty($pMedia['primary_image'])) {
                              $pMedia['primary_image'] = '../' . ltrim((string) $pMedia['primary_image'], '/');
                          }
                        ?>
                        <div class="rounded-2 border overflow-hidden flex-shrink-0" style="width:44px;height:44px;">
                          <?= trunk_render_product_media($pMedia, 'w-100 h-100 object-fit-cover', 'sm') ?>
                        </div>
                        <div>
                          <div class="fw-bold"><?= e($p['name']) ?></div>
                          <div class="text-muted" style="font-size:.72rem;">
                            <?= e($p['sku']) ?> &middot; <?= e($p['seller_name'] ?? 'TRUNK') ?>
                            <span class="badge <?= $stCls ?> text-uppercase ms-1"><?= e($st) ?></span>
                            <?php if (!empty($p['bulk_review_flag']) && $p['bulk_review_flag'] !== 'none'): ?>
                              <span class="badge bg-danger ms-1"><?= e(str_replace('_', ' ', (string) $p['bulk_review_flag'])) ?></span>
                            <?php endif; ?>
                          </div>
                        </div>
                      </div>
                    </td>
                    <td>
                      <div><?= e($p['category_name']) ?></div>
                      <span class="badge bg-light text-dark border" style="font-size:.66rem;"><?= (float) ($p['vat_rate'] ?? 0) > 0 ? '13% VAT' : 'PAN 0%' ?></span>
                    </td>
                    <td><input type="number" step="0.01" name="price_npr" value="<?= e((string) $p['price_npr']) ?>" class="form-control form-control-sm" style="width:86px;"></td>
                    <td><input type="number" step="0.01" name="offer_price_npr" value="<?= e((string) ($p['offer_price_npr'] ?? '')) ?>" placeholder="-" class="form-control form-control-sm" style="width:80px;"></td>
                    <td><input type="number" name="stock_qty" value="<?= (int) $p['stock_qty'] ?>" class="form-control form-control-sm" style="width:66px;"></td>
                    <td>
                      <select name="payment_mode" class="form-select form-select-sm" style="width:94px;">
                        <option value="pay_first" <?= $p['payment_mode'] === 'pay_first' ? 'selected' : '' ?>>Pay First</option>
                        <option value="both" <?= $p['payment_mode'] === 'both' ? 'selected' : '' ?>>Both</option>
                        <option value="cod" <?= $p['payment_mode'] === 'cod' ? 'selected' : '' ?>>COD</option>
                      </select>
                    </td>
                    <td><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= (int) $p['is_active'] === 1 ? 'checked' : '' ?>></td>
                    <td class="text-end">
                      <div class="d-flex justify-content-end gap-1">
                        <button type="submit" class="btn btn-trunk-outline btn-sm py-1 px-2">Save</button>
                        <a href="product-review.php?id=<?= (int) $p['product_id'] ?>" class="btn <?= $st === 'pending' ? 'btn-trunk fw-semibold' : 'btn-outline-primary' ?> btn-sm py-1 px-2">Review</a>
                      </div>
                    </td>
                  </form>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <?= trunk_render_pagination($prodPg) ?>
    </div>
  </div>
</section>

<!-- Add TRUNK Product Modal -->
<div class="modal fade" id="addTrunkProductModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="post" action="products.php" enctype="multipart/form-data" class="modal-content rounded-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Add TRUNK Own Product</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body d-grid gap-2">
        <div class="row g-2">
          <div class="col-md-8"><label class="form-label small fw-semibold">Name *</label><input type="text" name="name" class="form-control form-control-sm rounded-3" required></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">SKU *</label><input type="text" name="sku" class="form-control form-control-sm rounded-3" required></div>
        </div>
        <div class="row g-2">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Category *</label>
            <select name="category_id" class="form-select form-select-sm rounded-3" required>
              <?php foreach ($categories as $c): ?><option value="<?= (int) $c['category_id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Type</label><select name="product_type" class="form-select form-select-sm rounded-3"><option value="item">Item</option><option value="hamper">Hamper</option></select></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Pay Mode</label><select name="payment_mode" class="form-select form-select-sm rounded-3"><option value="pay_first">Pay First</option><option value="both">Both</option><option value="cod">COD</option></select></div>
        </div>
        <div class="row g-2">
          <div class="col-md-3"><label class="form-label small fw-semibold">Price *</label><input type="number" step="0.01" name="price_npr" class="form-control form-control-sm rounded-3" required></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">MRP</label><input type="number" step="0.01" name="mrp_npr" class="form-control form-control-sm rounded-3"></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Offer</label><input type="number" step="0.01" name="offer_price_npr" class="form-control form-control-sm rounded-3"></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Stock</label><input type="number" name="stock_qty" value="15" class="form-control form-control-sm rounded-3"></div>
        </div>
        <div><label class="form-label small fw-semibold">Description</label><textarea name="description" rows="2" class="form-control form-control-sm rounded-3"></textarea></div>
        <div><label class="form-label small fw-semibold">Image</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm rounded-3"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-trunk btn-sm">Publish Product</button>
      </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
