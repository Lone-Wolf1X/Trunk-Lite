<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/image_helper.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$vName = (string) ($_SESSION['vendor_name'] ?? 'Seller');

$assignedStmt = $pdo->prepare(
    'SELECT c.category_id, c.name, vc.max_products, vc.allowed_type
     FROM vendor_categories vc
     JOIN categories c ON vc.category_id = c.category_id
     WHERE vc.vendor_id = ? AND c.is_active = 1
     ORDER BY c.sort_order ASC'
);
$assignedStmt->execute([$vid]);
$assignedCats = $assignedStmt->fetchAll();
$allowedMap = [];
foreach ($assignedCats as $ac) {
    $allowedMap[(int) $ac['category_id']] = [
        'max' => (int) $ac['max_products'],
        'type' => (string) ($ac['allowed_type'] ?? 'both'),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add') {
        $catId = (int) ($_POST['category_id'] ?? 0);
        if (!isset($allowedMap[$catId])) {
            flash('error', 'You are not permitted to add products to this category.');
            redirect('products.php');
        }
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE vendor_id = ? AND category_id = ?');
        $cntStmt->execute([$vid, $catId]);
        if ((int) $cntStmt->fetchColumn() >= $allowedMap[$catId]['max']) {
            flash('error', "Product limit ({$allowedMap[$catId]['max']}) reached for this category.");
            redirect('products.php');
        }

        $isWholesale = isset($_POST['is_wholesale']) ? 1 : 0;
        if ($isWholesale && $allowedMap[$catId]['type'] === 'retail') {
            flash('error', 'Wholesale listings are not enabled for your account in this category.');
            redirect('products.php');
        }
        $wsPrice = !empty($_POST['wholesale_price_npr']) ? (float) $_POST['wholesale_price_npr'] : null;
        $wsMoq = max(1, (int) ($_POST['wholesale_min_qty'] ?? 10));
        $dealTag = trim((string) ($_POST['deal_tag'] ?? ''));

        $name = trim((string) ($_POST['name'] ?? ''));
        $sku = strtoupper(trim((string) ($_POST['sku'] ?? '')));
        $price = (float) ($_POST['price_npr'] ?? 0);
        $mrp = !empty($_POST['mrp_npr']) ? (float) $_POST['mrp_npr'] : null;
        $offerPrice = !empty($_POST['offer_price_npr']) ? (float) $_POST['offer_price_npr'] : null;
        $offerStart = trim((string) ($_POST['offer_start'] ?? ''));
        $offerEnd = trim((string) ($_POST['offer_end'] ?? ''));
        $stock = max(0, (int) ($_POST['stock_qty'] ?? 0));
        $desc = trim((string) ($_POST['description'] ?? ''));

        if ($name === '' || $sku === '' || $price <= 0) {
            flash('error', 'Name, SKU, and Price are required.');
            redirect('products.php');
        }

        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-')) . '-' . substr(bin2hex(random_bytes(3)), 0, 4);
        try {
            $pdo->beginTransaction();
            $pdo->prepare(
                'INSERT INTO products (category_id, vendor_id, sku, name, slug, description, price_npr, mrp_npr, offer_price_npr, offer_start, offer_end, is_wholesale, wholesale_price_npr, wholesale_min_qty, deal_tag, stock_qty, payment_mode, is_active, approval_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "pay_first", 1, "pending")'
            )->execute([
                $catId, $vid, $sku, $name, $slug, $desc !== '' ? $desc : null,
                $price, $mrp, $offerPrice, $offerStart !== '' ? $offerStart : null, $offerEnd !== '' ? $offerEnd : null,
                $isWholesale, $wsPrice, $wsMoq, $dealTag !== '' ? $dealTag : null, $stock,
            ]);
            $pid = (int) $pdo->lastInsertId();

            $insImg = $pdo->prepare('INSERT INTO product_images (product_id, image_path, image_webp, thumb_url, is_primary, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
            $uploadedAny = false;
            if (!empty($_FILES['images']['tmp_name'][0])) {
                foreach ($_FILES['images']['tmp_name'] as $i => $tmp) {
                    if ($i >= 5 || empty($tmp)) {
                        continue;
                    }
                    $file = [
                        'name' => $_FILES['images']['name'][$i],
                        'tmp_name' => $tmp,
                        'size' => $_FILES['images']['size'][$i],
                        'error' => $_FILES['images']['error'][$i],
                    ];
                    $opt = upload_and_optimize_image($file, 'products');
                    $insImg->execute([$pid, $opt['path'], $opt['path'], $opt['thumb'], $i === 0 ? 1 : 0, $i]);
                    $uploadedAny = true;
                }
            }
            if (!$uploadedAny) {
                $insImg->execute([$pid, 'assets/images/banner.png', null, null, 1, 0]);
            }

            $pdo->prepare('INSERT INTO inventory_logs (product_id, vendor_id, change_type, quantity_before, quantity_change, quantity_after, reason, created_by) VALUES (?, ?, "restock", 0, ?, ?, "Initial stock", ?)')
                ->execute([$pid, $vid, $stock, $stock, (int) $_SESSION['vendor_user_id']]);

            notify_panel('admin', null, 'product_pending', 'New product pending review', "{$vName} submitted: {$name}", '/admin/products.php?status=pending');
            $pdo->commit();
            flash('success', 'Product & optimized images submitted for Admin approval.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Could not add product: ' . $e->getMessage());
        }
        redirect('products.php');
    }
}

$pStmt = $pdo->prepare(
    'SELECT p.*, c.name AS cat_name,
            (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi WHERE pi.product_id = p.product_id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS thumb
     FROM products p
     JOIN categories c ON p.category_id = c.category_id
     WHERE p.vendor_id = ?
     ORDER BY p.product_id DESC'
);
$pStmt->execute([$vid]);
$products = $pStmt->fetchAll();

$pageTitle = 'My Products — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h1 class="h3 fw-bold mb-0">My <span class="text-trunk-gradient">Products</span></h1>
        <small class="text-muted">Upload single products or import multiple via CSV</small>
      </div>
      <div class="d-flex gap-2">
        <a href="../api/download-template.php" class="btn btn-trunk-outline btn-sm"><i class="bi bi-download me-1"></i>CSV Template</a>
        <a href="products-bulk.php" class="btn btn-trunk btn-sm"><i class="bi bi-filetype-csv me-1"></i>Bulk Upload Wizard</a>
      </div>
    </div>

    <div class="row g-4">
      <div class="col-lg-4">
        <form method="post" action="products.php" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <h2 class="h5 fw-bold mb-3">Add Product (Needs Admin Approval)</h2>
          <?php if (!$assignedCats): ?>
            <p class="small text-danger mb-0">No categories assigned yet. Contact Admin.</p>
          <?php else: ?>
            <div class="mb-2">
              <label class="form-label small fw-semibold">Assigned Category *</label>
              <select name="category_id" class="form-select form-select-sm rounded-3" required>
                <?php foreach ($assignedCats as $ac): ?>
                  <option value="<?= (int) $ac['category_id'] ?>"><?= e($ac['name']) ?> (max <?= (int) $ac['max_products'] ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-2"><label class="form-label small fw-semibold">Product Name *</label><input type="text" name="name" class="form-control form-control-sm rounded-3" required></div>
            <div class="row g-2 mb-2">
              <div class="col-6"><label class="form-label small fw-semibold">SKU *</label><input type="text" name="sku" class="form-control form-control-sm rounded-3" required></div>
              <div class="col-6"><label class="form-label small fw-semibold">Stock Qty</label><input type="number" min="0" name="stock_qty" value="10" class="form-control form-control-sm rounded-3"></div>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-4"><label class="form-label small fw-semibold">Price *</label><input type="number" step="0.01" min="1" name="price_npr" class="form-control form-control-sm rounded-3" required></div>
              <div class="col-4"><label class="form-label small fw-semibold">MRP</label><input type="number" step="0.01" min="1" name="mrp_npr" class="form-control form-control-sm rounded-3"></div>
              <div class="col-4"><label class="form-label small fw-semibold">Offer Price</label><input type="number" step="0.01" min="1" name="offer_price_npr" class="form-control form-control-sm rounded-3"></div>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-6"><label class="form-label small fw-semibold">Offer Start</label><input type="date" name="offer_start" class="form-control form-control-sm rounded-3"></div>
              <div class="col-6"><label class="form-label small fw-semibold">Offer End</label><input type="date" name="offer_end" class="form-control form-control-sm rounded-3"></div>
            </div>
            <div class="p-2 border rounded-3 mb-2 bg-light">
              <label class="form-check small fw-semibold mb-1">
                <input type="checkbox" name="is_wholesale" value="1" class="form-check-input"> Enable Wholesale Tier
              </label>
              <div class="row g-2">
                <div class="col-4"><input type="number" step="0.01" name="wholesale_price_npr" placeholder="WS Price" class="form-control form-control-sm rounded-3"></div>
                <div class="col-4"><input type="number" min="2" name="wholesale_min_qty" value="10" placeholder="MOQ" class="form-control form-control-sm rounded-3"></div>
                <div class="col-4"><input type="text" name="deal_tag" placeholder="Deal tag" class="form-control form-control-sm rounded-3"></div>
              </div>
            </div>
            <div class="mb-2"><label class="form-label small fw-semibold">Description</label><textarea name="description" rows="2" class="form-control form-control-sm rounded-3"></textarea></div>
            <div class="mb-3">
              <label class="form-label small fw-semibold">Images (1–5, auto-resized &amp; thumb)</label>
              <input type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm rounded-3">
            </div>
            <button type="submit" class="btn btn-trunk w-100">Submit for Approval</button>
          <?php endif; ?>
        </form>
      </div>

      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
          <div class="table-responsive">
            <table class="table align-middle small mb-0">
              <thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th></tr></thead>
              <tbody>
                <?php foreach ($products as $p): ?>
                  <tr>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <img src="../<?= e($p['thumb'] ?: 'assets/images/banner.png') ?>" class="rounded-2" width="42" height="42" style="object-fit:cover;" alt="">
                        <div>
                          <div class="fw-bold"><?= e($p['name']) ?></div>
                          <div class="text-muted" style="font-size:.72rem;"><?= e($p['sku']) ?></div>
                          <?php if ($p['approval_status'] === 'rejected' && !empty($p['rejection_reason'])): ?>
                            <div class="text-danger" style="font-size:.72rem;">Reason: <?= e($p['rejection_reason']) ?></div>
                          <?php endif; ?>
                        </div>
                      </div>
                    </td>
                    <td><?= e($p['cat_name']) ?></td>
                    <td><?= money($p['price_npr']) ?></td>
                    <td><?= (int) $p['stock_qty'] ?></td>
                    <td><span class="badge <?= $p['approval_status'] === 'approved' ? 'bg-success' : ($p['approval_status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= e($p['approval_status']) ?></span></td>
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
