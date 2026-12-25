<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/pricing_helpers.php';
require_once __DIR__ . '/../includes/bulk_validator.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$vName = (string) ($_SESSION['vendor_name'] ?? 'Seller');

$assignedCats = get_vendor_allowed_categories($pdo, $vid);
$allowedMap = [];
foreach ($assignedCats as $ac) {
    $allowedMap[(int) $ac['category_id']] = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'submit_for_review') {
        $pid = (int) ($_POST['product_id'] ?? 0);
        $pChk = $pdo->prepare('SELECT product_id, name, category_id, approval_status FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1');
        $pChk->execute([$pid, $vid]);
        $pRow = $pChk->fetch();
        if (!$pRow) {
            flash('error', 'Product not found.');
            redirect('products.php');
        }
        if (!isset($allowedMap[(int) $pRow['category_id']])) {
            flash('error', 'Category is no longer assigned to your account.');
            redirect('products.php');
        }
        if (!in_array($pRow['approval_status'], ['draft', 'returned', 'rejected'], true)) {
            flash('error', 'Only Draft, Returned, or Rejected products can be submitted for review.');
            redirect('products.php');
        }
        $pdo->prepare('UPDATE products SET approval_status = "pending", rejection_reason = NULL WHERE product_id = ? AND vendor_id = ?')
            ->execute([$pid, $vid]);
        notify_panel('admin', null, 'product_pending', 'Product submitted for review', "{$vName} submitted: {$pRow['name']}", '/admin/product-review.php?id=' . $pid);
        log_audit('seller', $vid, 'seller_submit_product', "Submitted product #{$pid} ({$pRow['name']}) for review", 'product', $pid);
        flash('success', "'{$pRow['name']}' submitted for Admin review!");
        redirect('products.php?status=pending');
    }

    if ($action === 'edit_pricing') {
        $pid = (int) ($_POST['product_id'] ?? 0);
        $newPrice = (float) ($_POST['price_npr'] ?? 0);
        $newMrp = !empty($_POST['mrp_npr']) ? (float) $_POST['mrp_npr'] : null;
        $newOffer = !empty($_POST['offer_price_npr']) ? (float) $_POST['offer_price_npr'] : null;
        $minPrice = !empty($_POST['min_price_npr']) ? (float) $_POST['min_price_npr'] : null;
        $pricingType = (string) ($_POST['pricing_type'] ?? 'fixed');
        if (!in_array($pricingType, ['fixed', 'tiered', 'dynamic'], true)) {
            $pricingType = 'fixed';
        }
        $reason = trim((string) ($_POST['price_reason'] ?? 'Seller price update'));

        if ($pid > 0 && $newPrice > 0) {
            $curStmt = $pdo->prepare('SELECT price_npr, mrp_npr FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1');
            $curStmt->execute([$pid, $vid]);
            $cur = $curStmt->fetch();
            if ($cur) {
                $pdo->beginTransaction();
                try {
                    $pdo->prepare(
                        'UPDATE products SET price_npr = ?, mrp_npr = ?, offer_price_npr = ?, pricing_type = ?, min_price_npr = ?
                         WHERE product_id = ? AND vendor_id = ?'
                    )->execute([$newPrice, $newMrp, $newOffer, $pricingType, $minPrice, $pid, $vid]);

                    $oldPrice = (float) $cur['price_npr'];
                    $oldMrp = $cur['mrp_npr'] !== null ? (float) $cur['mrp_npr'] : null;
                    if (abs($oldPrice - $newPrice) > 0.001 || $oldMrp !== $newMrp) {
                        log_price_change($pdo, $pid, $vid, $oldPrice, $newPrice, $oldMrp, $newMrp, 'seller:' . $vid, $reason);
                    }

                    $pdo->prepare('DELETE FROM pricing_tiers WHERE product_id = ? AND vendor_id = ?')->execute([$pid, $vid]);
                    $tMins = $_POST['tier_min_qty'] ?? [];
                    $tMaxs = $_POST['tier_max_qty'] ?? [];
                    $tPrices = $_POST['tier_price'] ?? [];
                    $tLabels = $_POST['tier_label'] ?? [];
                    if (is_array($tMins) && is_array($tPrices)) {
                        $insTier = $pdo->prepare(
                            'INSERT INTO pricing_tiers (product_id, vendor_id, min_qty, max_qty, price_npr, discount_pct, label)
                             VALUES (?, ?, ?, ?, ?, ?, ?)'
                        );
                        foreach ($tMins as $idx => $mQtyRaw) {
                            $mQty = (int) $mQtyRaw;
                            $tPrice = (float) ($tPrices[$idx] ?? 0);
                            if ($mQty < 1 || $tPrice <= 0) {
                                continue;
                            }
                            $mxQty = !empty($tMaxs[$idx]) ? max($mQty, (int) $tMaxs[$idx]) : null;
                            $lbl = trim((string) ($tLabels[$idx] ?? ''));
                            $discPct = $newPrice > 0 && $tPrice < $newPrice ? round((($newPrice - $tPrice) / $newPrice) * 100, 2) : null;
                            $insTier->execute([$pid, $vid, $mQty, $mxQty, $tPrice, $discPct, $lbl !== '' ? $lbl : null]);
                        }
                    }

                    $pdo->commit();
                    flash('success', 'Pricing & quantity tiers updated.');
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    flash('error', 'Could not update pricing: ' . $e->getMessage());
                }
            }
        }
        redirect('products.php');
    }
}

$statusFilter = in_array($_GET['status'] ?? '', ['all', 'draft', 'returned', 'pending', 'approved', 'rejected'], true)
    ? (string) $_GET['status']
    : 'all';
$q = trim((string) ($_GET['q'] ?? ''));

$cntStmt = $pdo->prepare('SELECT approval_status, COUNT(*) AS cnt FROM products WHERE vendor_id = ? GROUP BY approval_status');
$cntStmt->execute([$vid]);
$statusCounts = ['all' => 0, 'draft' => 0, 'returned' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($cntStmt->fetchAll() as $cr) {
    $stKey = (string) $cr['approval_status'];
    if (isset($statusCounts[$stKey])) {
        $statusCounts[$stKey] = (int) $cr['cnt'];
        $statusCounts['all'] += (int) $cr['cnt'];
    }
}

$sql = 'SELECT p.*, c.name AS cat_name,
               (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi WHERE pi.product_id = p.product_id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS thumb
        FROM products p
        JOIN categories c ON p.category_id = c.category_id
        WHERE p.vendor_id = ?';
$params = [$vid];
if ($statusFilter !== 'all') {
    $sql .= ' AND p.approval_status = ?';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $sql .= ' AND (p.name LIKE ? OR p.sku LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY FIELD(p.approval_status, "returned", "draft", "rejected", "pending", "approved"), p.product_id DESC';
$pStmt = $pdo->prepare($sql);
$pStmt->execute($params);
$products = $pStmt->fetchAll();

$tiersByProd = [];
$tStmt = $pdo->prepare('SELECT * FROM pricing_tiers WHERE vendor_id = ? ORDER BY min_qty ASC');
$tStmt->execute([$vid]);
foreach ($tStmt->fetchAll() as $tr) {
    $tiersByProd[(int) $tr['product_id']][] = $tr;
}

$pageTitle = 'Product Catalogue — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">My Storefront</div>
        <h1 class="h3 fw-bold mb-0">Product <span class="text-trunk-gradient">Catalogue</span></h1>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <a href="product-upload.php" class="btn btn-trunk btn-sm"><i class="bi bi-plus-circle me-1"></i>Upload Product</a>
        <a href="product-upload.php?tab=bulk" class="btn btn-trunk-outline btn-sm"><i class="bi bi-filetype-csv me-1"></i>Bulk CSV</a>
      </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div class="d-flex flex-wrap gap-2">
        <?php
          $tabMeta = [
            'all' => ['All', 'bg-dark'],
            'draft' => ['Drafts', 'bg-secondary'],
            'returned' => ['Returned', 'bg-info text-dark'],
            'pending' => ['Pending Review', 'bg-warning text-dark'],
            'approved' => ['Approved (Live)', 'bg-success'],
            'rejected' => ['Rejected', 'bg-danger'],
          ];
          foreach ($tabMeta as $sk => [$sLabel, $sBadge]):
        ?>
          <a href="products.php?status=<?= e($sk) ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="btn btn-sm rounded-pill <?= $statusFilter === $sk ? 'btn-trunk' : 'btn-trunk-outline' ?>">
            <?= e($sLabel) ?> <span class="badge <?= $sBadge ?> ms-1"><?= $statusCounts[$sk] ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <form method="get" action="products.php" class="d-flex gap-2">
        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name or SKU..." class="form-control form-control-sm rounded-pill px-3">
        <button type="submit" class="btn btn-trunk-outline btn-sm">Search</button>
      </form>
    </div>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <?php if (!$products): ?>
        <div class="text-center py-5">
          <p class="text-muted mb-3">No products found in this view.</p>
          <a href="product-upload.php" class="btn btn-trunk btn-sm"><i class="bi bi-plus-circle me-1"></i>Upload Your Product</a>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle small mb-0">
            <thead>
              <tr>
                <th>Product</th>
                <th>Category</th>
                <th>Price &amp; Tax</th>
                <th>Stock</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($products as $p): $pid = (int) $p['product_id']; ?>
                <tr>
                  <td>
                    <div class="d-flex align-items-center gap-2">
                      <img src="../<?= e($p['thumb'] ?: 'assets/images/banner.png') ?>" class="rounded-2 border" width="46" height="46" style="object-fit:cover;" alt="">
                      <div>
                        <div class="fw-bold"><?= e($p['name']) ?></div>
                        <div class="text-muted" style="font-size:.74rem;"><?= e($p['sku']) ?></div>
                        <?php if (in_array($p['approval_status'], ['returned', 'rejected'], true) && !empty($p['rejection_reason'])): ?>
                          <div class="<?= $p['approval_status'] === 'returned' ? 'text-warning-emphasis' : 'text-danger' ?>" style="font-size:.74rem;">Note: <?= e($p['rejection_reason']) ?></div>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td><?= e($p['cat_name']) ?></td>
                  <td>
                    <div class="fw-semibold"><?= money($p['price_npr']) ?></div>
                    <div class="d-flex gap-1 mt-1">
                      <span class="badge bg-light text-dark border" style="font-size:.66rem;"><?= (float) ($p['vat_rate'] ?? 0) > 0 ? '13% VAT' : '0% PAN/Exempt' ?></span>
                      <span class="badge bg-light text-dark border text-uppercase" style="font-size:.66rem;"><?= e($p['pricing_type'] ?? 'fixed') ?></span>
                    </div>
                  </td>
                  <td><?= (int) $p['stock_qty'] ?></td>
                  <td>
                    <?php
                      $st = (string) $p['approval_status'];
                      $stClass = $st === 'approved' ? 'bg-success' : ($st === 'rejected' ? 'bg-danger' : ($st === 'returned' ? 'bg-info text-dark' : ($st === 'draft' ? 'bg-secondary' : 'bg-warning text-dark')));
                    ?>
                    <span class="badge <?= $stClass ?> text-uppercase"><?= e($st) ?></span>
                  </td>
                  <td class="text-end">
                    <div class="d-flex justify-content-end gap-1">
                      <a href="product-upload.php?edit=<?= $pid ?>" class="btn btn-light border btn-sm py-1 px-2" title="Edit Product"><i class="bi bi-pencil me-1"></i>Edit</a>
                      <?php if (in_array($st, ['draft', 'returned', 'rejected'], true)): ?>
                        <form method="post" action="products.php" class="m-0">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="submit_for_review">
                          <input type="hidden" name="product_id" value="<?= $pid ?>">
                          <button type="submit" class="btn btn-trunk btn-sm py-1 px-2">Submit</button>
                        </form>
                      <?php endif; ?>
                      <button type="button" class="btn btn-trunk-outline btn-sm py-1 px-2"
                              onclick="openEditPricingModal(<?= $pid ?>, <?= e(json_encode($p['name'])) ?>, <?= e(json_encode((string) $p['price_npr'])) ?>, <?= e(json_encode($p['mrp_npr'] !== null ? (string) $p['mrp_npr'] : '')) ?>, <?= e(json_encode($p['offer_price_npr'] !== null ? (string) $p['offer_price_npr'] : '')) ?>, <?= e(json_encode((string) ($p['pricing_type'] ?? 'fixed'))) ?>, <?= e(json_encode($p['min_price_npr'] !== null ? (string) $p['min_price_npr'] : '')) ?>)">
                        <i class="bi bi-tags me-1"></i>Edit Pricing
                      </button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- Edit Pricing Modal -->
<div class="modal fade" id="editPricingModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="post" action="products.php" class="modal-content rounded-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit_pricing">
      <input type="hidden" name="product_id" id="ep_pid">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Edit Pricing: <span id="ep_pname"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body d-grid gap-3">
        <div class="row g-2">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Base Price (NPR) *</label>
            <input type="number" step="0.01" min="1" name="price_npr" id="ep_price" class="form-control form-control-sm" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">MRP (NPR)</label>
            <input type="number" step="0.01" min="1" name="mrp_npr" id="ep_mrp" class="form-control form-control-sm">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Offer Price (NPR)</label>
            <input type="number" step="0.01" min="1" name="offer_price_npr" id="ep_offer" class="form-control form-control-sm">
          </div>
        </div>
        <div class="row g-2">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Pricing Type</label>
            <select name="pricing_type" id="ep_type" class="form-select form-select-sm">
              <option value="fixed">Fixed</option>
              <option value="tiered">Tiered (Volume)</option>
              <option value="dynamic">Dynamic (Rules)</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Min Price Floor (NPR)</label>
            <input type="number" step="0.01" min="0" name="min_price_npr" id="ep_min_price" class="form-control form-control-sm">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Reason for Change</label>
            <input type="text" name="price_reason" placeholder="e.g. Seasonal update" class="form-control form-control-sm">
          </div>
        </div>
        <div class="p-3 border rounded-3 bg-light">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="small fw-bold">Quantity Pricing Tiers</span>
            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" onclick="addTierRow('epTiersWrap')">+ Add Tier</button>
          </div>
          <div id="epTiersWrap" class="d-grid gap-2"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-trunk btn-sm">Save Pricing</button>
      </div>
    </form>
  </div>
</div>

<script>
const PROD_TIERS = <?= json_encode($tiersByProd, JSON_HEX_TAG | JSON_HEX_AMP) ?>;

function addTierRow(wrapId, minQ, maxQ, price, label) {
  const wrap = document.getElementById(wrapId);
  const row = document.createElement('div');
  row.className = 'row g-1 align-items-center';
  row.innerHTML =
    '<div class="col-3"><input type="number" min="1" name="tier_min_qty[]" value="' + (minQ || '') + '" placeholder="Min Qty" class="form-control form-control-sm"></div>' +
    '<div class="col-3"><input type="number" min="1" name="tier_max_qty[]" value="' + (maxQ || '') + '" placeholder="Max Qty" class="form-control form-control-sm"></div>' +
    '<div class="col-3"><input type="number" step="0.01" min="1" name="tier_price[]" value="' + (price || '') + '" placeholder="Price" class="form-control form-control-sm"></div>' +
    '<div class="col-2"><input type="text" name="tier_label[]" value="' + (label ? String(label).replace(/"/g, '&quot;') : '') + '" placeholder="Label" class="form-control form-control-sm"></div>' +
    '<div class="col-1 text-end"><button type="button" class="btn btn-outline-danger btn-sm py-0 px-1" onclick="this.closest(\'.row\').remove()">&times;</button></div>';
  wrap.appendChild(row);
}

function openEditPricingModal(pid, name, price, mrp, offer, type, minPrice) {
  document.getElementById('ep_pid').value = pid;
  document.getElementById('ep_pname').textContent = name;
  document.getElementById('ep_price').value = price || '';
  document.getElementById('ep_mrp').value = mrp || '';
  document.getElementById('ep_offer').value = offer || '';
  document.getElementById('ep_type').value = type || 'fixed';
  document.getElementById('ep_min_price').value = minPrice || '';

  const wrap = document.getElementById('epTiersWrap');
  wrap.innerHTML = '';
  const tiers = PROD_TIERS[pid] || [];
  tiers.forEach(t => addTierRow('epTiersWrap', t.min_qty, t.max_qty, t.price_npr, t.label));
  new bootstrap.Modal(document.getElementById('editPricingModal')).show();
}
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
