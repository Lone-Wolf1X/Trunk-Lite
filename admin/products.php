<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/image_helper.php';
require_admin();

$pdo = db();
$statusFilter = trim((string) ($_GET['status'] ?? 'all'));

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

$categories = $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC, name ASC')->fetchAll();
$sql = 'SELECT p.*, c.name AS category_name, v.business_name AS seller_name,
               (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi WHERE pi.product_id = p.product_id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
        FROM products p
        JOIN categories c ON p.category_id = c.category_id
        LEFT JOIN vendors v ON p.vendor_id = v.vendor_id';
$params = [];
if (in_array($statusFilter, ['pending', 'approved', 'rejected'], true)) {
    $sql .= ' WHERE p.approval_status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY p.product_id DESC LIMIT 120';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$pageTitle = 'Products & Review — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <h1 class="h3 fw-bold mb-0">Products &amp; <span class="text-trunk-gradient">Approval</span></h1>
      <div class="d-flex gap-2">
        <?php foreach (['all' => 'All', 'pending' => 'Pending Review', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $sk => $sl): ?>
          <a href="products.php?status=<?= e($sk) ?>" class="btn btn-sm rounded-pill <?= $statusFilter === $sk ? 'btn-trunk' : 'btn-trunk-outline' ?>"><?= e($sl) ?></a>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="row g-4">
      <div class="col-lg-4">
        <form method="post" action="products.php" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <h2 class="h5 fw-bold mb-3">Add TRUNK Product</h2>
          <div class="mb-2"><label class="form-label small fw-semibold">Name *</label><input type="text" name="name" class="form-control form-control-sm rounded-3" required></div>
          <div class="row g-2 mb-2">
            <div class="col-6"><label class="form-label small fw-semibold">SKU *</label><input type="text" name="sku" class="form-control form-control-sm rounded-3" required></div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Category *</label>
              <select name="category_id" class="form-select form-select-sm rounded-3" required>
                <?php foreach ($categories as $c): ?><option value="<?= (int) $c['category_id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-4"><label class="form-label small fw-semibold">Price *</label><input type="number" step="0.01" name="price_npr" class="form-control form-control-sm rounded-3" required></div>
            <div class="col-4"><label class="form-label small fw-semibold">MRP</label><input type="number" step="0.01" name="mrp_npr" class="form-control form-control-sm rounded-3"></div>
            <div class="col-4"><label class="form-label small fw-semibold">Offer</label><input type="number" step="0.01" name="offer_price_npr" class="form-control form-control-sm rounded-3"></div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-4"><label class="form-label small fw-semibold">Stock</label><input type="number" name="stock_qty" value="15" class="form-control form-control-sm rounded-3"></div>
            <div class="col-4"><label class="form-label small fw-semibold">Type</label><select name="product_type" class="form-select form-select-sm rounded-3"><option value="item">Item</option><option value="hamper">Hamper</option></select></div>
            <div class="col-4"><label class="form-label small fw-semibold">Pay Mode</label><select name="payment_mode" class="form-select form-select-sm rounded-3"><option value="pay_first">Pay First</option><option value="both">Both</option><option value="cod">COD</option></select></div>
          </div>
          <div class="mb-2"><label class="form-label small fw-semibold">Description</label><textarea name="description" rows="2" class="form-control form-control-sm rounded-3"></textarea></div>
          <div class="mb-3"><label class="form-label small fw-semibold">Image</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm rounded-3"></div>
          <button type="submit" class="btn btn-trunk w-100">Add Product</button>
        </form>
      </div>

      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
          <div class="table-responsive">
            <table class="table align-middle mb-0 small">
              <thead><tr><th>Product</th><th>Price</th><th>Offer</th><th>Stock</th><th>Pay</th><th>Active</th><th>Actions</th></tr></thead>
              <tbody>
                <?php foreach ($products as $p): ?>
                  <tr>
                    <form method="post" action="products.php?status=<?= urlencode($statusFilter) ?>">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="update">
                      <input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                      <td>
                        <div class="d-flex align-items-center gap-2">
                          <img src="../<?= e($p['primary_image'] ?: 'assets/images/banner.png') ?>" class="rounded-2" width="40" height="40" style="object-fit:cover;" alt="">
                          <div>
                            <div class="fw-bold"><?= e($p['name']) ?></div>
                            <div class="text-muted" style="font-size:.72rem;">
                              <?= e($p['sku']) ?> &middot; <?= e($p['seller_name'] ?? 'TRUNK') ?>
                              <span class="badge <?= $p['approval_status'] === 'approved' ? 'bg-success' : ($p['approval_status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= e($p['approval_status']) ?></span>
                            </div>
                          </div>
                        </div>
                      </td>
                      <td><input type="number" step="0.01" name="price_npr" value="<?= e((string) $p['price_npr']) ?>" class="form-control form-control-sm" style="width:84px;"></td>
                      <td><input type="number" step="0.01" name="offer_price_npr" value="<?= e((string) ($p['offer_price_npr'] ?? '')) ?>" placeholder="-" class="form-control form-control-sm" style="width:80px;"></td>
                      <td><input type="number" name="stock_qty" value="<?= (int) $p['stock_qty'] ?>" class="form-control form-control-sm" style="width:65px;"></td>
                      <td>
                        <select name="payment_mode" class="form-select form-select-sm" style="width:92px;">
                          <option value="pay_first" <?= $p['payment_mode'] === 'pay_first' ? 'selected' : '' ?>>Pay First</option>
                          <option value="both" <?= $p['payment_mode'] === 'both' ? 'selected' : '' ?>>Both</option>
                          <option value="cod" <?= $p['payment_mode'] === 'cod' ? 'selected' : '' ?>>COD</option>
                        </select>
                      </td>
                      <td><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= (int) $p['is_active'] === 1 ? 'checked' : '' ?>></td>
                      <td>
                        <div class="d-flex gap-1">
                          <button type="submit" class="btn btn-trunk-outline btn-sm py-0 px-2">Save</button>
                          <a href="product-review.php?id=<?= (int) $p['product_id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-2">Review</a>
                        </div>
                      </td>
                    </form>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
