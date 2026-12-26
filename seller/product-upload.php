<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/image_helper.php';
require_once __DIR__ . '/../includes/pricing_helpers.php';
require_once __DIR__ . '/../includes/delivery_helpers.php';
require_once __DIR__ . '/../includes/bulk_validator.php';
require_once __DIR__ . '/../includes/emoji_helper.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$vName = (string) ($_SESSION['vendor_name'] ?? 'Seller');
$allZones = [];
try {
    $allZones = $pdo->query('SELECT zone_id, label, province, district FROM delivery_zones WHERE is_allowed = 1 ORDER BY province ASC, label ASC')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$assignedCats = get_vendor_allowed_categories($pdo, $vid);
$taxDefaults = resolve_seller_tax($pdo, $vid, '');
$allowedMap = [];
foreach ($assignedCats as $ac) {
    $allowedMap[(int) $ac['category_id']] = [
        'max' => (int) $ac['max_products'],
        'type' => (string) ($ac['allowed_type'] ?? 'both'),
        'commission_pct' => (float) ($ac['commission_pct'] ?? 10),
        'used' => (int) ($ac['used_products'] ?? 0),
        'slug' => (string) $ac['slug'],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add' || $action === 'update') {
        $isEdit = ($action === 'update');
        $editPid = $isEdit ? (int) ($_POST['product_id'] ?? 0) : 0;
        if ($isEdit && $editPid <= 0) {
            flash('error', 'Invalid product.');
            redirect('products.php');
        }
        $existingProd = null;
        if ($isEdit) {
            $epStmt = $pdo->prepare('SELECT * FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1');
            $epStmt->execute([$editPid, $vid]);
            $existingProd = $epStmt->fetch();
            if (!$existingProd) {
                flash('error', 'Product not found.');
                redirect('products.php');
            }
        }

        $catId = (int) ($_POST['category_id'] ?? 0);
        if (!isset($allowedMap[$catId])) {
            flash('error', 'You are not permitted to use this category.');
            redirect($isEdit ? ('product-upload.php?edit=' . $editPid) : 'product-upload.php');
        }
        $changingCat = !$isEdit || ((int) ($existingProd['category_id'] ?? 0) !== $catId);
        if ($changingCat) {
            $cntSql = 'SELECT COUNT(*) FROM products WHERE vendor_id = ? AND category_id = ? AND is_active = 1' . ($isEdit ? ' AND product_id != ?' : '');
            $cntStmt = $pdo->prepare($cntSql);
            $cntStmt->execute($isEdit ? [$vid, $catId, $editPid] : [$vid, $catId]);
            if ((int) $cntStmt->fetchColumn() >= $allowedMap[$catId]['max']) {
                flash('error', "Product limit ({$allowedMap[$catId]['max']}) reached for this category.");
                redirect($isEdit ? ('product-upload.php?edit=' . $editPid) : 'product-upload.php');
            }
        }

        $isWholesale = isset($_POST['is_wholesale']) ? 1 : 0;
        if ($isWholesale && $allowedMap[$catId]['type'] === 'retail') {
            flash('error', 'Wholesale listings are not enabled for your account in this category.');
            redirect($isEdit ? ('product-upload.php?edit=' . $editPid) : 'product-upload.php');
        }
        if (!$isWholesale && $allowedMap[$catId]['type'] === 'wholesale') {
            flash('error', 'This category only permits wholesale listings for your account.');
            redirect($isEdit ? ('product-upload.php?edit=' . $editPid) : 'product-upload.php');
        }

        $taxResolved = resolve_seller_tax($pdo, $vid, (string) ($_POST['tax_type'] ?? ''));
        if (!empty($taxResolved['error'])) {
            flash('error', $taxResolved['error']);
            redirect($isEdit ? ('product-upload.php?edit=' . $editPid) : 'product-upload.php');
        }

        $submitMode = ($_POST['submit_mode'] ?? 'pending') === 'draft' ? 'draft' : 'pending';
        $useEmoji = isset($_POST['use_emoji_image']) ? 1 : 0;
        $displayEmoji = trim((string) ($_POST['display_emoji'] ?? ''));
        if ($useEmoji && $displayEmoji === '') {
            $displayEmoji = trunk_default_emoji_for_text((string) ($_POST['name'] ?? ''));
        }
        $wsPrice = !empty($_POST['wholesale_price_npr']) ? (float) $_POST['wholesale_price_npr'] : null;
        $wsMoq = max(1, (int) ($_POST['wholesale_min_qty'] ?? 10));
        $dealTag = trim((string) ($_POST['deal_tag'] ?? ''));

        $name = trim((string) ($_POST['name'] ?? ''));
        $sku = strtoupper(trim((string) ($_POST['sku'] ?? '')));
        if ($sku === '') {
            $sku = $isEdit ? (string) $existingProd['sku'] : ('TRK-' . strtoupper(bin2hex(random_bytes(3))));
        }
        $rawPrice = (float) ($_POST['price_npr'] ?? 0);
        $price = $taxResolved['tax_type'] === 'vat_exclusive' && $rawPrice > 0
            ? round($rawPrice * 1.13, 2)
            : $rawPrice;

        $mrp = !empty($_POST['mrp_npr']) ? (float) $_POST['mrp_npr'] : null;
        $offerPrice = !empty($_POST['offer_price_npr']) ? (float) $_POST['offer_price_npr'] : null;
        $offerStart = trim((string) ($_POST['offer_start'] ?? ''));
        $offerEnd = trim((string) ($_POST['offer_end'] ?? ''));
        $pricingType = (string) ($_POST['pricing_type'] ?? 'fixed');
        if (!in_array($pricingType, ['fixed', 'tiered', 'dynamic'], true)) {
            $pricingType = 'fixed';
        }
        $minPrice = !empty($_POST['min_price_npr']) ? (float) $_POST['min_price_npr'] : null;
        $stock = max(0, (int) ($_POST['stock_qty'] ?? 0));
        $payMode = in_array($_POST['payment_mode'] ?? '', ['cod', 'pay_first', 'both'], true) ? (string) $_POST['payment_mode'] : 'pay_first';
        $gender = in_array($_POST['gender'] ?? '', ['men', 'women', 'unisex'], true) ? (string) $_POST['gender'] : 'unisex';
        $desc = trim((string) ($_POST['description'] ?? ''));

        if ($name === '') {
            flash('error', 'Product Name is required even for a draft.');
            redirect($isEdit ? ('product-upload.php?edit=' . $editPid) : 'product-upload.php');
        }
        if ($submitMode !== 'draft') {
            if ($price <= 0) {
                flash('error', 'A valid Price (> 0) is required before submitting for review.');
                redirect($isEdit ? ('product-upload.php?edit=' . $editPid) : 'product-upload.php');
            }
            if ($desc === '') {
                flash('error', 'Product Description is required before submitting for review.');
                redirect($isEdit ? ('product-upload.php?edit=' . $editPid) : 'product-upload.php');
            }
        }
        if ($offerPrice !== null && $offerPrice >= $price) {
            flash('error', 'Offer price must be less than selling price.');
            redirect($isEdit ? ('product-upload.php?edit=' . $editPid) : 'product-upload.php');
        }

        try {
            $pdo->beginTransaction();
            if ($isEdit) {
                $newApproval = $submitMode === 'draft'
                    ? (in_array($existingProd['approval_status'], ['draft', 'returned', 'rejected'], true) ? 'draft' : $existingProd['approval_status'])
                    : 'pending';
                $pdo->prepare(
                    'UPDATE products
                     SET category_id = ?, sku = ?, name = ?, description = ?, gender = ?, price_npr = ?, pricing_type = ?,
                         min_price_npr = ?, mrp_npr = ?, offer_price_npr = ?, offer_start = ?, offer_end = ?,
                         is_wholesale = ?, wholesale_price_npr = ?, wholesale_min_qty = ?, deal_tag = ?,
                         stock_qty = ?, payment_mode = ?, tax_type = ?, vat_rate = ?,
                         use_emoji_image = ?, display_emoji = ?,
                         approval_status = ?, rejection_reason = NULL, is_active = 1
                     WHERE product_id = ? AND vendor_id = ?'
                )->execute([
                    $catId, $sku, $name, $desc !== '' ? $desc : null, $gender,
                    $price, $pricingType, $minPrice, $mrp, $offerPrice, $offerStart !== '' ? $offerStart : null, $offerEnd !== '' ? $offerEnd : null,
                    $isWholesale, $wsPrice, $wsMoq, $dealTag !== '' ? $dealTag : null, $stock, $payMode,
                    $taxResolved['tax_type'], $taxResolved['vat_rate'],
                    $useEmoji, $displayEmoji !== '' ? $displayEmoji : null,
                    $newApproval, $editPid, $vid,
                ]);
                $pid = $editPid;
                $pdo->prepare('DELETE FROM pricing_tiers WHERE product_id = ? AND vendor_id = ?')->execute([$pid, $vid]);
            } else {
                $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-')) . '-' . substr(bin2hex(random_bytes(3)), 0, 4);
                $pdo->prepare(
                    'INSERT INTO products (category_id, vendor_id, sku, name, slug, description, gender, price_npr, pricing_type, min_price_npr, mrp_npr, offer_price_npr, offer_start, offer_end, is_wholesale, wholesale_price_npr, wholesale_min_qty, deal_tag, stock_qty, payment_mode, tax_type, vat_rate, use_emoji_image, display_emoji, is_active, approval_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
                )->execute([
                    $catId, $vid, $sku, $name, $slug, $desc !== '' ? $desc : null, $gender,
                    $price, $pricingType, $minPrice, $mrp, $offerPrice, $offerStart !== '' ? $offerStart : null, $offerEnd !== '' ? $offerEnd : null,
                    $isWholesale, $wsPrice, $wsMoq, $dealTag !== '' ? $dealTag : null, $stock, $payMode,
                    $taxResolved['tax_type'], $taxResolved['vat_rate'], $useEmoji, $displayEmoji !== '' ? $displayEmoji : null, $submitMode,
                ]);
                $pid = (int) $pdo->lastInsertId();
            }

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
                    $discPct = $price > 0 && $tPrice < $price ? round((($price - $tPrice) / $price) * 100, 2) : null;
                    $insTier->execute([$pid, $vid, $mQty, $mxQty, $tPrice, $discPct, $lbl !== '' ? $lbl : null]);
                }
            }

            if ($isEdit && !empty($_POST['delete_image_ids']) && is_array($_POST['delete_image_ids'])) {
                $delIds = array_values(array_unique(array_filter(array_map('intval', $_POST['delete_image_ids']), static fn ($id) => $id > 0)));
                if ($delIds) {
                    $ph = implode(',', array_fill(0, count($delIds), '?'));
                    $pdo->prepare("DELETE FROM product_images WHERE product_id = ? AND image_id IN ({$ph})")
                        ->execute(array_merge([$pid], $delIds));
                }
            }

            $hasNewImages = !empty($_FILES['images']['tmp_name'][0]);
            if ($hasNewImages) {
                $imgCntStmt = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = ?');
                $imgCntStmt->execute([$pid]);
                $existingImgCount = (int) $imgCntStmt->fetchColumn();
                $insImg = $pdo->prepare('INSERT INTO product_images (product_id, image_path, image_webp, thumb_url, is_primary, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
                $uploadedAny = false;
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
                    $insImg->execute([$pid, $opt['path'], $opt['path'], $opt['thumb'], ($existingImgCount === 0 && $i === 0) ? 1 : 0, $existingImgCount + $i]);
                    $uploadedAny = true;
                }
                if ($uploadedAny) {
                    $pdo->prepare('UPDATE products SET use_emoji_image = 0 WHERE product_id = ?')->execute([$pid]);
                }
            }

            // Ensure primary image exists if photos remain, or enable emoji fallback if 0 photos remain
            $remImgs = $pdo->prepare('SELECT image_id, is_primary FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, image_id ASC');
            $remImgs->execute([$pid]);
            $remRows = $remImgs->fetchAll(PDO::FETCH_ASSOC);
            if ($remRows) {
                $hasPrimary = false;
                foreach ($remRows as $rr) {
                    if (!empty($rr['is_primary'])) {
                        $hasPrimary = true;
                        break;
                    }
                }
                if (!$hasPrimary) {
                    $pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE image_id = ?')->execute([(int) $remRows[0]['image_id']]);
                }
            } else {
                $pdo->prepare('UPDATE products SET use_emoji_image = 1, display_emoji = COALESCE(NULLIF(display_emoji, ""), ?) WHERE product_id = ?')
                    ->execute([$displayEmoji !== '' ? $displayEmoji : trunk_default_emoji_for_text($name), $pid]);
            }

            $deliveryScope = ($_POST['delivery_scope'] ?? 'global') === 'zones_only' ? 'zones_only' : 'global';
            $deliveryZoneIds = is_array($_POST['delivery_zone_ids'] ?? null) ? $_POST['delivery_zone_ids'] : [];
            save_product_delivery_zones($pdo, $pid, $deliveryScope, $deliveryZoneIds);

            if (!$isEdit) {
                $pdo->prepare('INSERT INTO inventory_logs (product_id, vendor_id, change_type, quantity_before, quantity_change, quantity_after, reason, created_by) VALUES (?, ?, "restock", 0, ?, ?, "Initial stock", ?)')
                    ->execute([$pid, $vid, $stock, $stock, (int) $_SESSION['vendor_user_id']]);
            }

            if ($submitMode === 'pending') {
                notify_panel('admin', null, 'product_pending', $isEdit ? 'Updated product pending review' : 'New product pending review', "{$vName} submitted: {$name}", '/admin/product-review.php?id=' . $pid);
                log_audit('seller', $vid, $isEdit ? 'seller_resubmit_product' : 'seller_create_product', ($isEdit ? 'Updated & resubmitted' : 'Submitted') . " product #{$pid} ({$name}) for admin approval", 'product', $pid);
                flash('success', "Product '{$name}' submitted for Admin review!");
            } else {
                log_audit('seller', $vid, 'seller_draft_product', "Saved product #{$pid} ({$name}) as draft", 'product', $pid);
                flash('success', "Product '{$name}' saved as Draft.");
            }
            $pdo->commit();
            redirect('products.php?status=' . $submitMode);
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Could not save product: ' . $e->getMessage());
            redirect($isEdit ? ('product-upload.php?edit=' . $editPid) : 'product-upload.php');
        }
    }
}

$editId = (int) ($_GET['edit'] ?? 0);
$editProduct = null;
$editImages = [];
$editTiers = [];
if ($editId > 0) {
    $epStmt = $pdo->prepare('SELECT * FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1');
    $epStmt->execute([$editId, $vid]);
    $editProduct = $epStmt->fetch();
    if (!$editProduct) {
        flash('error', 'Product not found.');
        redirect('products.php');
    }
    $imgStmt = $pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC');
    $imgStmt->execute([$editId]);
    $editImages = $imgStmt->fetchAll();
    $trStmt = $pdo->prepare('SELECT * FROM pricing_tiers WHERE product_id = ? ORDER BY min_qty ASC');
    $trStmt->execute([$editId]);
    $editTiers = $trStmt->fetchAll();
}
$editZoneIds = $editProduct ? get_product_delivery_zone_ids($pdo, (int) $editProduct['product_id']) : [];
$editDeliveryScope = (string) ($editProduct['delivery_scope'] ?? 'global');

$activeTab = (!$editProduct && ($_GET['tab'] ?? '') === 'bulk') ? 'bulk' : 'single';
$pageTitle = ($editProduct ? 'Edit Product: ' . $editProduct['name'] : 'Upload Products') . ' — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4" style="max-width:1180px;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;"><?= $editProduct ? 'Edit &amp; Resubmit' : 'Upload Studio' ?></div>
        <h1 class="h3 fw-bold mb-0"><?= $editProduct ? 'Edit <span class="text-trunk-gradient">' . e($editProduct['name']) . '</span>' : 'Upload <span class="text-trunk-gradient">New Products</span>' ?></h1>
      </div>
      <div class="d-flex flex-wrap align-items-center gap-2">
        <?php if ($taxDefaults['is_vat_registered']): ?>
          <span class="badge bg-success bg-opacity-10 text-success border border-success-subtle px-3 py-2">
            <i class="bi bi-receipt-cutoff me-1"></i>VAT Registered (13%): <?= e($taxDefaults['vat_no']) ?>
          </span>
        <?php else: ?>
          <span class="badge bg-light text-dark border px-3 py-2">
            <i class="bi bi-file-earmark-text me-1"></i>PAN Seller (0% VAT): <?= e($taxDefaults['pan_no'] ?: 'N/A') ?>
          </span>
        <?php endif; ?>
        <a href="products.php" class="btn btn-trunk-outline btn-sm"><i class="bi bi-grid me-1"></i>View Catalogue</a>
      </div>
    </div>

    <?php if ($editProduct && in_array($editProduct['approval_status'], ['returned', 'rejected'], true) && !empty($editProduct['rejection_reason'])): ?>
      <div class="alert <?= $editProduct['approval_status'] === 'returned' ? 'alert-warning' : 'alert-danger' ?> rounded-4 border-0 shadow-sm mb-4">
        <div class="fw-bold"><i class="bi bi-exclamation-triangle-fill me-1"></i><?= $editProduct['approval_status'] === 'returned' ? 'Returned by Admin for Update' : 'Rejected by Admin' ?></div>
        <div class="small"><?= e((string) $editProduct['rejection_reason']) ?></div>
      </div>
    <?php endif; ?>

    <?php if (!$editProduct): ?>
    <!-- Mode Switcher Tabs -->
    <ul class="nav nav-pills gap-2 mb-4" role="tablist">
      <li class="nav-item" role="presentation">
        <button class="nav-link <?= $activeTab === 'single' ? 'active' : '' ?> fw-semibold px-4" data-bs-toggle="tab" data-bs-target="#singleUploadPane" type="button" role="tab">
          <i class="bi bi-plus-circle me-1"></i>Single Product Upload
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link <?= $activeTab === 'bulk' ? 'active' : '' ?> fw-semibold px-4" data-bs-toggle="tab" data-bs-target="#bulkUploadPane" type="button" role="tab">
          <i class="bi bi-filetype-csv me-1"></i>Bulk CSV Upload
        </button>
      </li>
    </ul>
    <?php endif; ?>

    <div class="tab-content">
      <!-- TAB 1: SINGLE UPLOAD / EDIT -->
      <div class="tab-pane fade <?= $activeTab === 'single' ? 'show active' : '' ?>" id="singleUploadPane" role="tabpanel">
        <?php if (!$assignedCats): ?>
          <div class="alert alert-warning rounded-4">No categories assigned yet. Complete KYC approval or contact Admin.</div>
        <?php else: ?>
          <form method="post" action="product-upload.php" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editProduct ? 'update' : 'add' ?>">
            <?php if ($editProduct): ?>
              <input type="hidden" name="product_id" value="<?= (int) $editProduct['product_id'] ?>">
            <?php endif; ?>

            <div class="row g-4">
              <div class="col-lg-8 d-grid gap-3">
                <!-- Card 1: Basic Info -->
                <div class="bg-white border rounded-4 p-4 shadow-sm">
                  <h2 class="h6 fw-bold mb-3">1. Product Details &amp; Category</h2>
                  <div class="row g-3">
                    <div class="col-md-12">
                      <label class="form-label small fw-semibold">Assigned Category *</label>
                      <select name="category_id" id="spCategory" class="form-select rounded-3" required>
                        <?php foreach ($assignedCats as $ac):
                          $comm = (float) ($ac['commission_pct'] ?? 10);
                          $used = (int) ($ac['used_products'] ?? 0);
                          $maxP = (int) $ac['max_products'];
                          $selCat = $editProduct && (int) $editProduct['category_id'] === (int) $ac['category_id'];
                        ?>
                          <option value="<?= (int) $ac['category_id'] ?>" data-comm="<?= $comm ?>" data-type="<?= e($ac['allowed_type']) ?>" data-quota="<?= $used ?> / <?= $maxP ?>" <?= $selCat ? 'selected' : '' ?>>
                            <?= e($ac['name']) ?> (<?= $used ?>/<?= $maxP ?> used &middot; <?= $comm ?>% fee &middot; <?= e($ac['allowed_type']) ?>)
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-md-8">
                      <label class="form-label small fw-semibold">Product Name *</label>
                      <input type="text" name="name" value="<?= e((string) ($editProduct['name'] ?? '')) ?>" class="form-control rounded-3" placeholder="e.g. Himalayan Herbal Face Serum" required>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold">SKU (auto if blank)</label>
                      <input type="text" name="sku" value="<?= e((string) ($editProduct['sku'] ?? '')) ?>" class="form-control rounded-3" placeholder="TRK-101">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold">Stock Qty</label>
                      <input type="number" min="0" name="stock_qty" value="<?= (int) ($editProduct['stock_qty'] ?? 10) ?>" class="form-control rounded-3">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold">Gender / Target</label>
                      <?php $gVal = (string) ($editProduct['gender'] ?? 'unisex'); ?>
                      <select name="gender" class="form-select rounded-3">
                        <option value="unisex" <?= $gVal === 'unisex' ? 'selected' : '' ?>>Unisex</option>
                        <option value="women" <?= $gVal === 'women' ? 'selected' : '' ?>>Women</option>
                        <option value="men" <?= $gVal === 'men' ? 'selected' : '' ?>>Men</option>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold">Payment Mode</label>
                      <?php $pmVal = (string) ($editProduct['payment_mode'] ?? 'both'); ?>
                      <select name="payment_mode" class="form-select rounded-3">
                        <option value="both" <?= $pmVal === 'both' ? 'selected' : '' ?>>COD + Pay First</option>
                        <option value="pay_first" <?= $pmVal === 'pay_first' ? 'selected' : '' ?>>Pay First Only</option>
                        <option value="cod" <?= $pmVal === 'cod' ? 'selected' : '' ?>>COD Only</option>
                      </select>
                    </div>
                    <div class="col-12">
                      <label class="form-label small fw-semibold">Description *</label>
                      <textarea name="description" rows="3" class="form-control rounded-3" placeholder="Key features, material, size, warranty, usage instructions..."><?= e((string) ($editProduct['description'] ?? '')) ?></textarea>
                    </div>
                  </div>
                </div>

                <!-- Card 2: Pricing & PAN/VAT -->
                <div class="bg-white border rounded-4 p-4 shadow-sm">
                  <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h6 fw-bold mb-0">2. Pricing &amp; Nepal PAN / VAT</h2>
                    <span class="badge bg-success bg-opacity-10 text-success border border-success-subtle"><?= $taxDefaults['is_vat_registered'] ? 'VAT 13% Registered' : 'PAN Non-VAT (0%)' ?></span>
                  </div>
                  <div class="row g-3">
                    <div class="col-12">
                      <label class="form-label small fw-semibold">Tax Treatment *</label>
                      <?php $txVal = (string) ($editProduct['tax_type'] ?? $taxDefaults['tax_type']); ?>
                      <select name="tax_type" id="spTaxType" class="form-select rounded-3">
                        <?php if ($taxDefaults['is_vat_registered']): ?>
                          <option value="vat_inclusive" <?= $txVal === 'vat_inclusive' ? 'selected' : '' ?>>13% VAT Included in Price (Recommended for Retail)</option>
                          <option value="vat_exclusive" <?= $txVal === 'vat_exclusive' ? 'selected' : '' ?>>Base Price + 13% VAT Added on Top</option>
                          <option value="vat_exempt" <?= $txVal === 'vat_exempt' ? 'selected' : '' ?>>VAT Exempt Item (0% VAT)</option>
                        <?php else: ?>
                          <option value="non_vat">PAN Seller — No VAT (0% Tax, MRP Final)</option>
                        <?php endif; ?>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold">Selling Price (NPR) *</label>
                      <input type="number" step="0.01" min="1" name="price_npr" id="spPrice" value="<?= e((string) ($editProduct['price_npr'] ?? '')) ?>" class="form-control rounded-3" required>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold">MRP (Optional)</label>
                      <input type="number" step="0.01" min="1" name="mrp_npr" value="<?= e((string) ($editProduct['mrp_npr'] ?? '')) ?>" class="form-control rounded-3">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold">Offer Price (Optional)</label>
                      <input type="number" step="0.01" min="1" name="offer_price_npr" id="spOffer" value="<?= e((string) ($editProduct['offer_price_npr'] ?? '')) ?>" class="form-control rounded-3">
                    </div>
                  </div>

                  <details class="border rounded-3 p-3 mt-3 bg-light small" <?= ($editProduct && (!empty($editProduct['is_wholesale']) || !empty($editTiers))) ? 'open' : '' ?>>
                    <summary class="fw-semibold" style="cursor:pointer;">Optional: Wholesale, Offer Dates &amp; Quantity Tiers</summary>
                    <div class="pt-3 d-grid gap-2">
                      <div class="row g-2">
                        <div class="col-6"><label class="form-label mb-1">Offer Start</label><input type="date" name="offer_start" value="<?= e((string) ($editProduct['offer_start'] ?? '')) ?>" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label mb-1">Offer End</label><input type="date" name="offer_end" value="<?= e((string) ($editProduct['offer_end'] ?? '')) ?>" class="form-control form-control-sm"></div>
                      </div>
                      <label class="form-check fw-semibold mb-0">
                        <input type="checkbox" name="is_wholesale" value="1" class="form-check-input" <?= !empty($editProduct['is_wholesale']) ? 'checked' : '' ?>> Enable Wholesale Tier
                      </label>
                      <div class="row g-2">
                        <div class="col-4"><input type="number" step="0.01" name="wholesale_price_npr" value="<?= e((string) ($editProduct['wholesale_price_npr'] ?? '')) ?>" placeholder="WS Price" class="form-control form-control-sm"></div>
                        <div class="col-4"><input type="number" min="2" name="wholesale_min_qty" value="<?= (int) ($editProduct['wholesale_min_qty'] ?? 10) ?>" placeholder="MOQ" class="form-control form-control-sm"></div>
                        <div class="col-4"><input type="text" name="deal_tag" value="<?= e((string) ($editProduct['deal_tag'] ?? '')) ?>" placeholder="Deal tag" class="form-control form-control-sm"></div>
                      </div>
                      <div class="row g-2">
                        <div class="col-6">
                          <?php $ptVal = (string) ($editProduct['pricing_type'] ?? 'fixed'); ?>
                          <select name="pricing_type" class="form-select form-select-sm">
                            <option value="fixed" <?= $ptVal === 'fixed' ? 'selected' : '' ?>>Fixed Price</option>
                            <option value="tiered" <?= $ptVal === 'tiered' ? 'selected' : '' ?>>Tiered (Volume)</option>
                            <option value="dynamic" <?= $ptVal === 'dynamic' ? 'selected' : '' ?>>Dynamic (Rules)</option>
                          </select>
                        </div>
                        <div class="col-6"><input type="number" step="0.01" min="0" name="min_price_npr" value="<?= e((string) ($editProduct['min_price_npr'] ?? '')) ?>" placeholder="Min Floor (NPR)" class="form-control form-control-sm"></div>
                      </div>
                      <div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                          <span class="fw-semibold">Quantity Tiers</span>
                          <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" onclick="addTierRow('addTiersWrap')">+ Add Tier</button>
                        </div>
                        <div id="addTiersWrap" class="d-grid gap-1">
                          <?php foreach ($editTiers as $et): ?>
                            <div class="row g-1 align-items-center">
                              <div class="col-3"><input type="number" min="1" name="tier_min_qty[]" value="<?= (int) $et['min_qty'] ?>" class="form-control form-control-sm"></div>
                              <div class="col-3"><input type="number" min="1" name="tier_max_qty[]" value="<?= e((string) ($et['max_qty'] ?? '')) ?>" class="form-control form-control-sm"></div>
                              <div class="col-3"><input type="number" step="0.01" min="1" name="tier_price[]" value="<?= e((string) $et['price_npr']) ?>" class="form-control form-control-sm"></div>
                              <div class="col-2"><input type="text" name="tier_label[]" value="<?= e((string) ($et['label'] ?? '')) ?>" class="form-control form-control-sm"></div>
                              <div class="col-1 text-end"><button type="button" class="btn btn-outline-danger btn-sm py-0 px-1" onclick="this.closest('.row').remove()">&times;</button></div>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      </div>
                    </div>
                  </details>
                </div>

                <!-- Card 3: Images -->
                <div class="bg-white border rounded-4 p-4 shadow-sm">
                  <h2 class="h6 fw-bold mb-2">3. Product Images (1–5 Photos)</h2>
                  <?php if ($editImages): ?>
                    <div class="d-flex flex-wrap gap-2 mb-2">
                      <?php foreach ($editImages as $eim): $eid = (int) $eim['image_id']; ?>
                        <div class="position-relative border rounded-3 p-1 bg-light text-center existing-img-box" style="width:82px;">
                          <img src="../<?= e($eim['image_path']) ?>" class="rounded-2 d-block mx-auto" style="width:68px;height:68px;object-fit:cover;" alt="">
                          <label class="d-flex align-items-center justify-content-center gap-1 mt-1 small text-danger fw-semibold" style="font-size:.7rem;cursor:pointer;">
                            <input type="checkbox" name="delete_image_ids[]" value="<?= $eid ?>" class="form-check-input m-0" onchange="this.closest('.existing-img-box').style.opacity = this.checked ? '0.4' : '1';">
                            Remove
                          </label>
                        </div>
                      <?php endforeach; ?>
                    </div>
                    <p class="small text-muted mb-2">Tick <strong>Remove</strong> on any photo to delete it, or upload new photos below (updates go to Admin review).</p>
                  <?php else: ?>
                    <p class="small text-muted mb-2">Images are automatically resized &amp; converted to WebP for fast loading.</p>
                  <?php endif; ?>
                  <input type="file" name="images[]" id="spImages" multiple accept="image/jpeg,image/png,image/webp" class="form-control rounded-3">
                  <div id="spImgPreview" class="d-flex flex-wrap gap-2 mt-3"></div>

                  <div class="border rounded-3 p-3 mt-3" style="background:#f8fafc;">
                    <?php
                      $curUseEmoji = !empty($editProduct['use_emoji_image']);
                      $curEmoji = (string) ($editProduct['display_emoji'] ?? '📦');
                    ?>
                    <label class="form-check-label small fw-bold d-flex align-items-center gap-2 mb-2">
                      <input type="checkbox" name="use_emoji_image" id="spUseEmoji" value="1" class="form-check-input" <?= $curUseEmoji ? 'checked' : '' ?>>
                      No product photo? Tick to use Free TRUNK Emoji Kit &amp; go live!
                    </label>
                    <input type="hidden" name="display_emoji" id="spDisplayEmoji" value="<?= e($curEmoji) ?>">
                    <div id="spEmojiPickerWrap" class="<?= $curUseEmoji ? '' : 'd-none' ?>">
                      <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="small text-muted">Selected Emoji:</span>
                        <span id="spEmojiSelectedBadge" class="fs-3 border rounded-3 px-3 py-1 bg-white"><?= e($curEmoji) ?></span>
                      </div>
                      <div class="d-flex flex-wrap gap-1" style="max-height:150px;overflow-y:auto;">
                        <?php foreach (trunk_all_emojis() as $em): ?>
                          <button type="button" class="btn btn-sm btn-light border sp-emoji-btn" data-emoji="<?= e($em) ?>" style="font-size:1.25rem;line-height:1.1;padding:4px 7px;"><?= e($em) ?></button>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  </div>
                  <script>
                  (function(){
                    var cb = document.getElementById('spUseEmoji');
                    var wrap = document.getElementById('spEmojiPickerWrap');
                    var inp = document.getElementById('spDisplayEmoji');
                    var badge = document.getElementById('spEmojiSelectedBadge');
                    if (cb && wrap) {
                      cb.addEventListener('change', function(){ wrap.classList.toggle('d-none', !cb.checked); });
                    }
                    document.querySelectorAll('.sp-emoji-btn').forEach(function(b){
                      b.addEventListener('click', function(){
                        var e = b.getAttribute('data-emoji');
                        if (inp) inp.value = e;
                        if (badge) badge.textContent = e;
                        if (cb && !cb.checked) { cb.checked = true; wrap.classList.remove('d-none'); }
                      });
                    });
                  })();
                  </script>
                </div>

                <!-- Card 4: Delivery Scope (All Nepal Default / Future Zone Config) -->
                <div class="bg-white border rounded-4 p-4 shadow-sm">
                  <h2 class="h6 fw-bold mb-1">4. Delivery Coverage (All Nepal Default)</h2>
                  <p class="small text-muted mb-3">By default, products ship across <strong>All Nepal (Global)</strong>. You can pre-configure specific zones below for future logistics enforcement.</p>
                  <div class="d-flex flex-wrap gap-3 mb-2">
                    <label class="form-check-label small fw-semibold d-flex align-items-center gap-2">
                      <input type="radio" name="delivery_scope" value="global" class="form-check-input spScopeRadio" <?= $editDeliveryScope !== 'zones_only' ? 'checked' : '' ?>> Global — All Nepal (Default)
                    </label>
                    <label class="form-check-label small fw-semibold d-flex align-items-center gap-2">
                      <input type="radio" name="delivery_scope" value="zones_only" class="form-check-input spScopeRadio" <?= $editDeliveryScope === 'zones_only' ? 'checked' : '' ?>> Specific Zones Only
                    </label>
                  </div>
                  <div id="spZonesPicker" class="border rounded-3 p-3 bg-light <?= $editDeliveryScope === 'zones_only' ? '' : 'd-none' ?>" style="max-height:180px;overflow:auto;">
                    <?php if (!$allZones): ?>
                      <div class="small text-muted">No custom delivery zones configured by Admin yet. Product will default to Global All Nepal.</div>
                    <?php else: ?>
                      <div class="row g-2">
                        <?php foreach ($allZones as $zn): ?>
                          <div class="col-md-6">
                            <label class="form-check-label small d-flex align-items-center gap-2">
                              <input type="checkbox" name="delivery_zone_ids[]" value="<?= (int) $zn['zone_id'] ?>" class="form-check-input" <?= in_array((int) $zn['zone_id'], $editZoneIds, true) ? 'checked' : '' ?>>
                              <span><?= e((string) $zn['label']) ?> <span class="text-muted">(<?= e((string) $zn['province']) ?>)</span></span>
                            </label>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

              <!-- Sticky Right Summary & Publish Box -->
              <div class="col-lg-4">
                <div class="bg-white border rounded-4 p-4 shadow-sm position-sticky" style="top:86px;">
                  <h2 class="h6 fw-bold mb-3">Live Payout &amp; Review Summary</h2>
                  <div class="p-3 rounded-3 mb-3 small" style="background:var(--trunk-mint-bg);">
                    <div class="d-flex justify-content-between mb-1"><span>Category Quota:</span><strong id="estQuota">-</strong></div>
                    <div class="d-flex justify-content-between mb-1"><span>Customer Pays:</span><strong id="estCustomer">NPR 0.00</strong></div>
                    <div class="d-flex justify-content-between text-muted mb-1"><span>VAT Component:</span><span id="estVat">NPR 0.00</span></div>
                    <div class="d-flex justify-content-between text-muted mb-1"><span>TRUNK Fee (<span id="estCommPct">10</span>%):</span><span id="estFee">NPR 0.00</span></div>
                    <div class="d-flex justify-content-between text-success fw-bold border-top pt-2 mt-2 fs-6"><span>Est. Net Payout:</span><span id="estNet">NPR 0.00</span></div>
                  </div>
                  <p class="small text-muted mb-3">
                    <strong>Draft:</strong> Saved privately so you can edit later.<br>
                    <strong>Submit for Review:</strong> Sent to Admin to verify assigned category before going live.
                  </p>
                  <div class="d-grid gap-2">
                    <button type="submit" name="submit_mode" value="pending" class="btn btn-trunk py-2 fw-semibold">
                      <i class="bi bi-send-check me-1"></i><?= $editProduct ? 'Save &amp; Resubmit for Review' : 'Submit for Admin Review' ?>
                    </button>
                    <button type="submit" name="submit_mode" value="draft" class="btn btn-outline-secondary py-2">
                      <i class="bi bi-file-earmark me-1"></i>Save as Draft
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </form>
        <?php endif; ?>
      </div>

      <!-- TAB 2: BULK CSV UPLOAD -->
      <div class="tab-pane fade <?= $activeTab === 'bulk' ? 'show active' : '' ?>" id="bulkUploadPane" role="tabpanel">
        <div class="row g-4">
          <div class="col-lg-6">
            <div class="bg-white border rounded-4 p-4 shadow-sm h-100">
              <h2 class="h5 fw-bold mb-2">Step 1: Prepare Your CSV Sheet</h2>
              <p class="small text-muted mb-3">Download the pre-filled CSV template (already includes your assigned category &amp; Nepal PAN/VAT column), fill it in Excel or Google Sheets on PC/Phone, and upload.</p>
              <div class="d-flex flex-wrap gap-2 mb-3">
                <a href="../api/download-template.php" class="btn btn-trunk-outline btn-sm"><i class="bi bi-download me-1"></i>Download Sample CSV Template</a>
                <a href="products-bulk.php" class="btn btn-light border btn-sm"><i class="bi bi-magic me-1"></i>Open 5-Step Guided Wizard</a>
              </div>
              <div class="border rounded-3 p-3 small" style="background:var(--trunk-mint-bg);">
                <div class="fw-bold mb-2">Your Assigned <code>category_slug</code> Values:</div>
                <?php if (!$assignedCats): ?>
                  <span class="text-danger">None assigned yet.</span>
                <?php else: ?>
                  <div class="d-flex flex-wrap gap-1">
                    <?php foreach ($assignedCats as $ac): ?>
                      <span class="badge bg-white text-dark border"><code><?= e($ac['slug']) ?></code> &middot; <?= e($ac['name']) ?></span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
                <div class="text-muted mt-2">
                  Tax column (<code>tax_type</code>): <code><?= e($taxDefaults['tax_type']) ?></code>
                  <?= $taxDefaults['is_vat_registered'] ? ' (or <code>vat_inclusive</code> / <code>vat_exempt</code>)' : ' (PAN-only seller)' ?>.
                </div>
              </div>
            </div>
          </div>

          <div class="col-lg-6">
            <div class="bg-white border rounded-4 p-4 shadow-sm h-100">
              <h2 class="h5 fw-bold mb-2">Step 2: Upload CSV for Preview &amp; Import</h2>
              <p class="small text-muted mb-3">Every row is validated before saving. On the preview screen you can choose <strong>Import as Drafts</strong> or <strong>Import &amp; Submit for Review</strong>.</p>
              <form method="post" action="../api/bulk-preview.php" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <label class="form-label small fw-semibold">Select .csv File (Max 5MB) *</label>
                <input type="file" name="csv" accept=".csv" class="form-control rounded-3 mb-3" required>
                <button type="submit" class="btn btn-trunk w-100 py-2">
                  <i class="bi bi-eye me-1"></i>Preview &amp; Validate CSV
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<script>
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

document.addEventListener('DOMContentLoaded', function () {
  const catEl = document.getElementById('spCategory');
  const taxEl = document.getElementById('spTaxType');
  const priceEl = document.getElementById('spPrice');
  const offerEl = document.getElementById('spOffer');

  function updatePayout() {
    if (!priceEl) return;
    const opt = catEl?.selectedOptions?.[0];
    const commPct = parseFloat(opt?.dataset?.comm || '10') || 10;
    document.getElementById('estQuota').textContent = opt?.dataset?.quota || '-';
    const raw = parseFloat(offerEl?.value || '') > 0 ? parseFloat(offerEl.value) : (parseFloat(priceEl.value || '0') || 0);
    const taxType = taxEl?.value || 'non_vat';
    let custTotal = raw;
    let vatAmt = 0;
    if (taxType === 'vat_exclusive' && raw > 0) {
      vatAmt = raw * 0.13;
      custTotal = raw + vatAmt;
    } else if (taxType === 'vat_inclusive' && raw > 0) {
      vatAmt = raw - (raw / 1.13);
    }
    const fee = custTotal * (commPct / 100);
    const net = Math.max(0, custTotal - fee);
    document.getElementById('estCommPct').textContent = commPct.toFixed(1).replace(/\.0$/, '');
    document.getElementById('estCustomer').textContent = 'NPR ' + custTotal.toFixed(2);
    document.getElementById('estVat').textContent = 'NPR ' + vatAmt.toFixed(2);
    document.getElementById('estFee').textContent = '- NPR ' + fee.toFixed(2);
    document.getElementById('estNet').textContent = 'NPR ' + net.toFixed(2);
  }
  [catEl, taxEl, priceEl, offerEl].forEach(el => el?.addEventListener('input', updatePayout));
  [catEl, taxEl].forEach(el => el?.addEventListener('change', updatePayout));
  updatePayout();

  const imgInput = document.getElementById('spImages');
  document.querySelectorAll('.spScopeRadio').forEach(r => r.addEventListener('change', () => {
    const chosen = document.querySelector('.spScopeRadio:checked');
    document.getElementById('spZonesPicker')?.classList.toggle('d-none', chosen?.value !== 'zones_only');
  }));
  const imgPrev = document.getElementById('spImgPreview');
  imgInput?.addEventListener('change', function () {
    imgPrev.innerHTML = '';
    Array.from(imgInput.files || []).slice(0, 5).forEach(f => {
      const r = new FileReader();
      r.onload = ev => {
        const img = document.createElement('img');
        img.src = ev.target.result;
        img.className = 'rounded-2 border';
        img.style.width = '64px';
        img.style.height = '64px';
        img.style.objectFit = 'cover';
        imgPrev.appendChild(img);
      };
      r.readAsDataURL(f);
    });
  });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
