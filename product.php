<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/product_helpers.php';
require_once __DIR__ . '/includes/review_helpers.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$product = $slug !== '' ? get_product_by_slug($slug) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $product && ($_POST['action'] ?? '') === 'submit_review') {
    verify_csrf();
    $res = save_product_review(db(), [
        'product_id'     => (int) $product['product_id'],
        'customer_id'    => !empty($_SESSION['customer_id']) ? (int) $_SESSION['customer_id'] : current_guest_id(),
        'customer_name'  => (string) ($_POST['customer_name'] ?? ''),
        'customer_email' => (string) ($_POST['customer_email'] ?? ''),
        'rating'         => (int) ($_POST['rating'] ?? 5),
        'title'          => (string) ($_POST['title'] ?? ''),
        'review'         => (string) ($_POST['review'] ?? ''),
    ], $_FILES['review_images'] ?? []);

    flash($res['ok'] ? 'success' : 'error', $res['message']);
    redirect('product.php?slug=' . urlencode($slug) . '#reviews-section');
}

$pageTitle = $product ? $product['name'] . ' — TRUNK' : 'Product Not Found — TRUNK';
require __DIR__ . '/includes/header.php';

if (!$product): ?>
  <section class="py-5">
    <div class="container-fluid px-3 px-lg-4 text-center py-5">
      <i class="bi bi-box-seam fs-1 text-muted"></i>
      <h1 class="h3 fw-bold mt-3">Product not found</h1>
      <p class="text-muted mb-4">The item you are looking for may be out of stock or removed.</p>
      <a href="shop.php" class="btn btn-trunk">Back to Shop</a>
    </div>
  </section>
<?php
  require __DIR__ . '/includes/footer.php';
  exit;
endif;

$pid = (int) $product['product_id'];
attach_campaign_deal($product);
$stock = effective_stock($product);
$effPrice = effective_price($product);
$pricingTiers = get_product_pricing_tiers(db(), $pid);
$mrp = isset($product['mrp_npr']) ? (float) $product['mrp_npr'] : (float) $product['price_npr'];
$discountPct = ($mrp > $effPrice && $mrp > 0) ? (int) round((($mrp - $effPrice) / $mrp) * 100) : 0;

$revSummary = db()->prepare('SELECT COALESCE(AVG(rating), 0) AS avg_r, COUNT(*) AS cnt FROM product_reviews WHERE product_id = ? AND status = "approved"');
$revSummary->execute([$pid]);
$rSum = $revSummary->fetch();

$distRows = db()->prepare('SELECT rating, COUNT(*) AS cnt FROM product_reviews WHERE product_id = ? AND status = "approved" GROUP BY rating');
$distRows->execute([$pid]);
$ratingCounts = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
foreach ($distRows->fetchAll() as $dr) {
    $rk = max(1, min(5, (int) $dr['rating']));
    $ratingCounts[$rk] = (int) $dr['cnt'];
}
$totalReviews = (int) ($rSum['cnt'] ?? 0);

$revList = db()->prepare('SELECT * FROM product_reviews WHERE product_id = ? AND status = "approved" ORDER BY created_at DESC LIMIT 20');
$revList->execute([$pid]);
$approvedReviews = $revList->fetchAll();

// Prefill logged-in customer details for review form
$prefillName = (string) ($_SESSION['customer_name'] ?? '');
$prefillEmail = (string) ($_SESSION['customer_email'] ?? '');
if (!empty($_SESSION['customer_id']) && ($prefillName === '' || $prefillEmail === '')) {
    $cStmt = db()->prepare('SELECT name, email FROM customers WHERE customer_id = ? LIMIT 1');
    $cStmt->execute([(int) $_SESSION['customer_id']]);
    if ($cRow = $cStmt->fetch()) {
        $prefillName = (string) ($cRow['name'] ?? $prefillName);
        $prefillEmail = (string) ($cRow['email'] ?? $prefillEmail);
    }
}

$galleryUrls = array_map(static fn ($imgPath) => product_image_url((string) $imgPath), $product['images']);
$waText = sprintf('Hi TRUNK! I am interested in %s (SKU: %s, %s).', $product['name'], $product['sku'], money($effPrice));
$descText = trim((string) ($product['description'] ?? ''));
$taxRate = (float) ($product['vat_rate'] ?? 0);
$taxLabel = $taxRate > 0 ? '13% VAT Included' : 'PAN Bill (0% VAT)';
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:1280px;">
    <nav aria-label="breadcrumb" class="mb-3 small">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Home</a></li>
        <li class="breadcrumb-item"><a href="shop.php?category=<?= urlencode((string) $product['category_slug']) ?>" class="text-decoration-none"><?= e($product['category_name']) ?></a></li>
        <li class="breadcrumb-item active text-truncate" style="max-width:260px;" aria-current="page"><?= e($product['name']) ?></li>
      </ol>
    </nav>

    <!-- HERO: Gallery + Buy Box -->
    <div class="row g-4 align-items-start mb-4">
      <!-- Image Gallery -->
      <div class="col-lg-5">
        <div class="pd-gallery-stage shadow-sm">
          <img id="mainProductImg"
               src="<?= e($galleryUrls[0]) ?>"
               alt="<?= e($product['name']) ?>"
               title="Click to zoom"
               onerror="this.onerror=null;this.src='assets/images/banner.png';"
               onclick="openImgZoom(currentSlideIdx)">
          <?php if (count($galleryUrls) > 1): ?>
            <button type="button" class="btn btn-light border rounded-circle shadow-sm position-absolute start-0 ms-2" style="width:36px;height:36px;padding:0;" onclick="stepGallery(-1)" aria-label="Previous image">
              <i class="bi bi-chevron-left"></i>
            </button>
            <button type="button" class="btn btn-light border rounded-circle shadow-sm position-absolute end-0 me-2" style="width:36px;height:36px;padding:0;" onclick="stepGallery(1)" aria-label="Next image">
              <i class="bi bi-chevron-right"></i>
            </button>
          <?php endif; ?>
          <button type="button" class="btn btn-light border rounded-pill position-absolute bottom-0 end-0 m-2 small py-1 px-2" style="font-size:11px;" onclick="openImgZoom(currentSlideIdx)">
            <i class="bi bi-arrows-fullscreen me-1"></i>Zoom
          </button>
        </div>

        <?php if (count($galleryUrls) > 1): ?>
          <div class="d-flex gap-2 mt-2 flex-wrap">
            <?php foreach ($galleryUrls as $gIdx => $gUrl): ?>
              <button type="button" class="pd-thumb-btn <?= $gIdx === 0 ? 'active' : '' ?>" data-idx="<?= $gIdx ?>" onclick="selectGallery(<?= $gIdx ?>)">
                <img src="<?= e($gUrl) ?>" alt="Thumbnail <?= $gIdx + 1 ?>" onerror="this.onerror=null;this.src='assets/images/banner.png';">
              </button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Buy Box -->
      <div class="col-lg-7">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <a href="shop.php?category=<?= urlencode((string) $product['category_slug']) ?>" class="badge rounded-pill text-decoration-none" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);">
              <?= e($product['category_name']) ?>
            </a>
            <span class="badge bg-light text-dark border rounded-pill text-uppercase"><?= e($product['gender']) ?></span>
            <span class="small text-muted">SKU: <code><?= e($product['sku']) ?></code></span>
            <a href="#reviews-section" class="small text-decoration-none fw-bold ms-auto" style="color:#d97706;">
              <?php if ($totalReviews > 0): ?>
                <?= number_format((float) $rSum['avg_r'], 1) ?> &#9733; (<?= $totalReviews ?> reviews)
              <?php else: ?>
                &#9734; Write first review
              <?php endif; ?>
            </a>
          </div>

          <h1 class="h3 fw-bold mb-2"><?= e($product['name']) ?></h1>

          <div class="d-flex flex-wrap align-items-baseline gap-2 mb-3">
            <span class="fs-2 fw-bold" style="color:var(--trunk-blue);"><?= money($effPrice) ?></span>
            <?php if ($mrp > $effPrice): ?>
              <span class="text-muted text-decoration-line-through fs-5"><?= money($mrp) ?></span>
              <span class="badge bg-danger rounded-pill"><?= $discountPct ?>% OFF</span>
            <?php endif; ?>
            <span class="badge bg-light text-dark border rounded-pill ms-md-2"><?= e($taxLabel) ?></span>
          </div>

          <?php if (!empty($product['campaign_name']) && !empty($product['deal_ends_at'])): ?>
            <div class="alert alert-success rounded-3 py-2 px-3 small d-flex justify-content-between align-items-center mb-3">
              <span><i class="bi bi-fire me-1"></i><strong><?= e($product['campaign_name']) ?></strong> Deal Active</span>
              <span class="badge bg-danger"><?= e(countdown_text((string) $product['deal_ends_at'])) ?></span>
            </div>
          <?php endif; ?>

          <?php if (!empty($product['is_wholesale']) && !empty($product['wholesale_price_npr'])): ?>
            <div class="rounded-3 p-2 px-3 border mb-3 small" style="background:var(--trunk-mint-bg);border-color:#bde5d8 !important;">
              <i class="bi bi-boxes me-1" style="color:var(--trunk-emerald);"></i>
              <strong>Wholesale Tier:</strong> Buy <strong><?= (int) ($product['wholesale_min_qty'] ?? 10) ?>+</strong> units at <strong><?= money($product['wholesale_price_npr']) ?></strong> / unit!
            </div>
          <?php endif; ?>

          <?php if (!empty($pricingTiers)): ?>
            <div class="border rounded-3 p-3 mb-3 bg-light">
              <div class="small fw-bold text-uppercase mb-2" style="color:var(--trunk-blue);">
                <i class="bi bi-tags me-1"></i>Volume / Quantity Pricing
              </div>
              <div class="table-responsive">
                <table class="table table-sm small mb-0 bg-white rounded-2 overflow-hidden">
                  <thead><tr><th>Quantity</th><th>Unit Price</th><th>Tier</th></tr></thead>
                  <tbody>
                    <?php foreach ($pricingTiers as $tier): ?>
                      <tr>
                        <td class="fw-semibold">
                          <?= (int) $tier['min_qty'] ?><?= $tier['max_qty'] !== null ? ' &ndash; ' . (int) $tier['max_qty'] : '+' ?> units
                        </td>
                        <td class="fw-bold" style="color:var(--trunk-emerald);"><?= money($tier['price_npr']) ?></td>
                        <td><?= !empty($tier['label']) ? '<span class="badge bg-info text-dark">' . e($tier['label']) . '</span>' : '—' ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          <?php endif; ?>

          <div class="mb-3 d-flex flex-wrap align-items-center gap-3 small">
            <?= payment_badge_html((string) $product['payment_mode']) ?>
            <?php $sellerVid = (int) ($product['vendor_id'] ?? 0); ?>
            <?php if ($sellerVid > 0): ?>
              <a href="store.php?id=<?= $sellerVid ?>" class="text-decoration-none d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill border bg-light text-dark">
                <i class="bi bi-shop text-success"></i>
                <strong><?= e($product['vendor_name'] ?? 'TRUNK Official') ?></strong>
                <i class="bi bi-patch-check-fill text-success" title="Verified Seller"></i>
                <span class="text-success fw-semibold ms-1">Visit Store</span>
              </a>
              <a href="store.php?id=<?= $sellerVid ?>#chat-box" class="text-decoration-none btn btn-sm btn-outline-success rounded-pill py-0 px-2">
                <i class="bi bi-chat-dots me-1"></i>Chat Seller
              </a>
            <?php else: ?>
              <span class="text-muted"><i class="bi bi-shop me-1"></i>Sold by: <strong><?= e($product['vendor_name'] ?? 'TRUNK Official') ?></strong></span>
            <?php endif; ?>
            <?php if ($stock > 0): ?>
              <span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>In Stock (<?= $stock ?>)</span>
              <?php if ($stock <= 5): ?><span class="badge bg-warning text-dark">Only <?= $stock ?> left!</span><?php endif; ?>
            <?php else: ?>
              <span class="text-danger fw-semibold"><i class="bi bi-x-circle-fill me-1"></i>Out of Stock</span>
            <?php endif; ?>
          </div>

          <?php if ($descText !== ''): ?>
            <div class="p-3 rounded-3 bg-light border-0 small text-secondary mb-3">
              <div class="fw-semibold text-dark mb-1">Highlights</div>
              <div style="display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;">
                <?= nl2br(e($descText)) ?>
              </div>
              <a href="#description-section" class="small fw-semibold text-decoration-none mt-1 d-inline-block" style="color:var(--trunk-emerald);">Read full details &amp; specs &darr;</a>
            </div>
          <?php endif; ?>

          <div class="d-flex flex-wrap gap-2 align-items-center">
            <?php if ($stock > 0): ?>
              <form method="post" action="cart.php" class="d-flex gap-2 align-items-center m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="product_id" value="<?= $pid ?>">
                <div class="input-group input-group-sm" style="width:112px;">
                  <button type="button" class="btn btn-outline-secondary" onclick="stepQty(-1)">-</button>
                  <input type="number" name="qty" id="pdQtyInput" value="1" min="1" max="<?= min(20, $stock) ?>" class="form-control text-center" aria-label="Quantity">
                  <button type="button" class="btn btn-outline-secondary" onclick="stepQty(1)">+</button>
                </div>
                <button type="submit" class="btn btn-trunk snow-cap btn-progress"><i class="bi bi-bag-plus me-1"></i><?= e(__('add_to_bag')) ?></button>
              </form>
            <?php endif; ?>
            <button type="button" class="btn-liquid-heart" data-product-id="<?= $pid ?>" aria-label="Save to favorites" aria-pressed="false" title="Save to favorites">
              <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">
                <path class="heart-outline" d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/>
              </svg>
            </button>
            <?php
              $sellerWa = (setting('whatsapp_route_to_seller', '1') === '1' && !empty($product['vendor_phone']))
                  ? (string) $product['vendor_phone']
                  : null;
            ?>
            <a href="<?= e(whatsapp_url($waText, $sellerWa)) ?>" target="_blank" rel="noopener" class="btn btn-trunk-outline btn-sm">
              <i class="bi bi-whatsapp text-success me-1"></i><?= $sellerWa ? 'Ask Seller' : 'WhatsApp' ?>
            </a>
            <button type="button" class="btn btn-trunk-outline btn-sm" onclick="navigator.clipboard?.writeText(location.href);this.innerHTML='<i class=\'bi bi-check\'></i> Copied'">
              <i class="bi bi-link-45deg"></i> Share
            </button>
          </div>

          <div class="alert alert-light border small mt-4 mb-0">
            <div class="row g-2">
              <div class="col-sm-4"><i class="bi bi-truck text-success me-1"></i><strong>Delivery:</strong> 1–5 days across Nepal</div>
              <div class="col-sm-4"><i class="bi bi-qr-code text-primary me-1"></i><strong>Payment:</strong> QR / eSewa / Khalti</div>
              <div class="col-sm-4"><i class="bi bi-arrow-return-left text-warning me-1"></i><strong>Returns:</strong> 7-day damaged claim*</div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- PRODUCT DESCRIPTION & SPECIFICATIONS -->
    <div id="description-section" class="bg-white border rounded-4 p-4 shadow-sm mb-5">
      <ul class="nav nav-pills gap-2 mb-3" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active btn-sm fw-semibold" data-bs-toggle="tab" data-bs-target="#pdDescTab" type="button" role="tab">Description</button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link btn-sm fw-semibold" data-bs-toggle="tab" data-bs-target="#pdSpecsTab" type="button" role="tab">Specifications</button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link btn-sm fw-semibold" data-bs-toggle="tab" data-bs-target="#pdShipTab" type="button" role="tab">Delivery &amp; Returns</button>
        </li>
      </ul>
      <div class="tab-content">
        <div class="tab-pane fade show active" id="pdDescTab" role="tabpanel">
          <?php if ($descText !== ''): ?>
            <div class="text-secondary" style="line-height:1.75;font-size:.95rem;"><?= nl2br(e($descText)) ?></div>
          <?php else: ?>
            <p class="text-muted small mb-0">Verified product listed on TRUNK Nepal. Contact the seller via WhatsApp above for additional specifications.</p>
          <?php endif; ?>

          <?php if (!empty($product['hamper_items'])): ?>
            <div class="border rounded-3 p-3 bg-light mt-3">
              <div class="small fw-bold text-uppercase mb-2" style="color:var(--trunk-blue);">Inside This Hamper</div>
              <ul class="small mb-0 ps-3">
                <?php foreach ($product['hamper_items'] as $hi): ?>
                  <li><?= (int) $hi['quantity'] ?> &times; <a href="product.php?slug=<?= urlencode((string) $hi['slug']) ?>" class="text-decoration-none"><?= e($hi['name']) ?></a></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
        </div>

        <div class="tab-pane fade" id="pdSpecsTab" role="tabpanel">
          <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle small mb-0" style="max-width:680px;">
              <tbody>
                <tr><th class="bg-light w-25">Category</th><td><?= e($product['category_name']) ?></td></tr>
                <tr><th class="bg-light">SKU</th><td><code><?= e($product['sku']) ?></code></td></tr>
                <tr><th class="bg-light">Seller</th><td><?= e($product['vendor_name'] ?? 'TRUNK Official') ?></td></tr>
                <tr><th class="bg-light">Target / Gender</th><td class="text-capitalize"><?= e($product['gender']) ?></td></tr>
                <tr><th class="bg-light">Tax / Billing</th><td><?= e($taxLabel) ?></td></tr>
                <tr><th class="bg-light">Payment Mode</th><td class="text-uppercase"><?= e(str_replace('_', ' ', (string) $product['payment_mode'])) ?></td></tr>
                <tr><th class="bg-light">Availability</th><td><?= $stock > 0 ? ($stock . ' unit(s) in stock') : 'Out of Stock' ?></td></tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="tab-pane fade" id="pdShipTab" role="tabpanel">
          <ul class="small text-secondary mb-0 ps-3" style="line-height:1.8;">
            <li>Kathmandu Valley delivery within 1–2 business days; outside Valley within 3–5 business days.</li>
            <li>Live courier tracking updates available in your Order Tracking &amp; Customer Account dashboard.</li>
            <li>7-day claim window for damaged, defective, or wrong items as per TRUNK <a href="legal/refund-policy.php">Refund Policy</a>.</li>
          </ul>
        </div>
      </div>
    </div>

    <?php $related = get_related_products((int) $product['category_id'], $pid, 4); ?>
    <?php if ($related): ?>
      <div class="mb-5">
        <h2 class="h4 fw-bold mb-3">You May Also <span class="text-trunk-gradient">Like</span></h2>
        <div class="product-grid">
          <?php foreach ($related as $rp): ?>
            <?= render_product_card($rp) ?>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <!-- REVIEWS & RATINGS SECTION -->
    <div id="reviews-section" class="row g-4">
      <div class="col-lg-5">
        <div class="bg-white border rounded-4 p-4 shadow-sm mb-3">
          <div class="d-flex align-items-center gap-3 mb-3">
            <div class="text-center px-3 py-2 rounded-3" style="background:var(--trunk-mint-bg);min-width:96px;">
              <div class="fs-2 fw-bold" style="color:var(--trunk-blue);"><?= number_format((float) $rSum['avg_r'], 1) ?></div>
              <div class="text-warning small">&#9733;&#9733;&#9733;&#9733;&#9733;</div>
              <div class="text-muted" style="font-size:11px;"><?= $totalReviews ?> review(s)</div>
            </div>
            <div class="flex-grow-1 small">
              <?php for ($s = 5; $s >= 1; $s--):
                $c = $ratingCounts[$s];
                $pct = $totalReviews > 0 ? round(($c / $totalReviews) * 100) : 0;
              ?>
                <div class="d-flex align-items-center gap-2 mb-1">
                  <span style="width:26px;"><?= $s ?>&#9733;</span>
                  <div class="progress flex-grow-1" style="height:7px;">
                    <div class="progress-bar bg-warning" style="width:<?= $pct ?>%;"></div>
                  </div>
                  <span class="text-muted" style="width:24px;text-align:right;"><?= $c ?></span>
                </div>
              <?php endfor; ?>
            </div>
          </div>
        </div>

        <?php
          $loggedCustId = !empty($_SESSION['customer_id']) ? (int) $_SESSION['customer_id'] : 0;
          $canReviewDelivered = $loggedCustId > 0 && find_delivered_order_for_review(db(), $loggedCustId, $pid) !== null;
        ?>
        <?php if ($canReviewDelivered): ?>
          <form method="post" action="product.php?slug=<?= urlencode($slug) ?>" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 shadow-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="submit_review">
            <input type="hidden" name="rating" id="rvRatingInput" value="5">
            <h2 class="h5 fw-bold mb-2">Write a Review</h2>
            <div class="mb-2">
              <label class="form-label small fw-semibold d-block mb-1">Your Rating *</label>
              <div id="rvStarPicker" class="d-flex align-items-center gap-1">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                  <button type="button" class="pd-star-btn active" data-val="<?= $i ?>" aria-label="<?= $i ?> stars">&#9733;</button>
                <?php endfor; ?>
                <span class="small text-muted ms-2" id="rvRatingLabel">5 / 5 Excellent</span>
              </div>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-6"><input type="text" name="customer_name" value="<?= e($prefillName) ?>" placeholder="Your Name *" class="form-control form-control-sm rounded-3" required></div>
              <div class="col-6"><input type="email" name="customer_email" value="<?= e($prefillEmail) ?>" placeholder="Email (optional)" class="form-control form-control-sm rounded-3"></div>
            </div>
            <div class="mb-2"><input type="text" name="title" placeholder="Review Headline (optional)" class="form-control form-control-sm rounded-3"></div>
            <div class="mb-2"><textarea name="review" rows="3" placeholder="Share how the quality, size, or delivery was..." class="form-control form-control-sm rounded-3" required></textarea></div>
            <div class="mb-3">
              <label class="form-label small fw-semibold mb-1"><i class="bi bi-camera me-1"></i>Add Product Photos (optional, max 4)</label>
              <input type="file" name="review_images[]" id="rvPhotoInput" accept="image/jpeg,image/png,image/webp" multiple class="form-control form-control-sm rounded-3">
              <div id="rvPhotoPreview" class="d-flex flex-wrap gap-2 mt-2"></div>
            </div>
            <button type="submit" class="btn btn-trunk btn-sm w-100">Submit Review</button>
          </form>
        <?php else: ?>
          <div class="bg-white border rounded-4 p-4 shadow-sm small text-muted">
            <div class="fw-bold text-dark mb-1"><i class="bi bi-patch-check text-success me-1"></i>Verified Buyer Reviews Only</div>
            Only customers who have received a <strong>delivered order</strong> for this product can write a review.
            <?php if ($loggedCustId === 0): ?>
              <div class="mt-2"><a href="customer-login.php" class="fw-semibold text-decoration-none" style="color:var(--trunk-emerald);">Login to your account &rarr;</a></div>
            <?php else: ?>
              <div class="mt-2"><a href="customer-account.php" class="fw-semibold text-decoration-none" style="color:var(--trunk-emerald);">View my delivered orders &rarr;</a></div>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="col-lg-7">
        <div class="bg-white border rounded-4 p-4 shadow-sm h-100">
          <h2 class="h5 fw-bold mb-3">Customer Reviews (<?= $totalReviews ?>)</h2>
          <?php if (!$approvedReviews): ?>
            <div class="text-center py-5 text-muted small">
              <i class="bi bi-chat-square-quote fs-2 d-block mb-2"></i>
              No approved reviews yet. Be the first customer to review this product!
            </div>
          <?php else: ?>
            <div class="d-grid gap-3">
              <?php foreach ($approvedReviews as $rv):
                $rvImages = decode_review_images($rv['images_json'] ?? null);
              ?>
                <div class="border rounded-3 p-3 bg-light">
                  <div class="d-flex justify-content-between align-items-center mb-1">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                      <span class="badge rounded-circle bg-success text-white" style="width:28px;height:28px;display:inline-grid;place-items:center;">
                        <?= e(strtoupper(substr((string) $rv['customer_name'], 0, 1))) ?>
                      </span>
                      <strong class="small"><?= e($rv['customer_name']) ?></strong>
                      <?php if (!empty($rv['is_verified_purchase'])): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill" style="font-size:.68rem;">
                          <i class="bi bi-patch-check-fill me-1"></i>Verified Buyer
                        </span>
                      <?php endif; ?>
                    </div>
                    <span class="text-warning small fw-bold"><?= str_repeat('&#9733;', (int) $rv['rating']) ?><span class="text-muted"><?= str_repeat('&#9733;', max(0, 5 - (int) $rv['rating'])) ?></span></span>
                  </div>
                  <?php if (!empty($rv['title'])): ?><div class="fw-semibold small mt-1"><?= e($rv['title']) ?></div><?php endif; ?>
                  <p class="small text-secondary mb-2"><?= nl2br(e($rv['review'])) ?></p>
                  <?php if ($rvImages): ?>
                    <div class="d-flex flex-wrap gap-2 mb-2">
                      <?php foreach ($rvImages as $rImg): ?>
                        <button type="button" class="p-0 border rounded-3 overflow-hidden bg-white" style="width:68px;height:68px;" onclick="openStandaloneImgZoom(<?= e(json_encode($rImg)) ?>)" aria-label="View review photo">
                          <img src="<?= e($rImg) ?>" alt="Customer review photo" style="width:100%;height:100%;object-fit:cover;" loading="lazy">
                        </button>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                  <div class="text-muted" style="font-size:.72rem;"><?= e(date('M d, Y', strtotime((string) $rv['created_at']))) ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Image Zoom Lightbox Modal -->
<div class="modal fade" id="imgZoomModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content bg-dark border-0 rounded-4">
      <div class="modal-header border-0 pb-0">
        <span class="text-white-50 small" id="zoomCounter"></span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-3 text-center position-relative">
        <img id="zoomImgPreview" src="" class="img-fluid rounded-3" style="max-height:78vh;object-fit:contain;" alt="<?= e($product['name']) ?>">
        <?php if (count($galleryUrls) > 1): ?>
          <button type="button" class="btn btn-light rounded-circle position-absolute top-50 start-0 translate-middle-y ms-3" style="width:38px;height:38px;padding:0;" onclick="stepZoom(-1)"><i class="bi bi-chevron-left"></i></button>
          <button type="button" class="btn btn-light rounded-circle position-absolute top-50 end-0 translate-middle-y me-3" style="width:38px;height:38px;padding:0;" onclick="stepZoom(1)"><i class="bi bi-chevron-right"></i></button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>
const PD_GALLERY = <?= json_encode($galleryUrls, JSON_UNESCAPED_SLASHES) ?>;
let currentSlideIdx = 0;

function selectGallery(idx) {
  if (!PD_GALLERY.length) return;
  currentSlideIdx = (idx + PD_GALLERY.length) % PD_GALLERY.length;
  const main = document.getElementById('mainProductImg');
  if (main) main.src = PD_GALLERY[currentSlideIdx];
  document.querySelectorAll('.pd-thumb-btn').forEach(b => {
    b.classList.toggle('active', Number(b.dataset.idx) === currentSlideIdx);
  });
}
function stepGallery(delta) {
  selectGallery(currentSlideIdx + delta);
}
function openImgZoom(idx) {
  selectGallery(idx);
  const zImg = document.getElementById('zoomImgPreview');
  const zCnt = document.getElementById('zoomCounter');
  if (zImg) zImg.src = PD_GALLERY[currentSlideIdx];
  if (zCnt) zCnt.textContent = (currentSlideIdx + 1) + ' / ' + PD_GALLERY.length;
  new bootstrap.Modal(document.getElementById('imgZoomModal')).show();
}
function stepZoom(delta) {
  selectGallery(currentSlideIdx + delta);
  const zImg = document.getElementById('zoomImgPreview');
  const zCnt = document.getElementById('zoomCounter');
  if (zImg) zImg.src = PD_GALLERY[currentSlideIdx];
  if (zCnt) zCnt.textContent = (currentSlideIdx + 1) + ' / ' + PD_GALLERY.length;
}
function openStandaloneImgZoom(src) {
  const zImg = document.getElementById('zoomImgPreview');
  const zCnt = document.getElementById('zoomCounter');
  if (zImg) zImg.src = src;
  if (zCnt) zCnt.textContent = 'Customer Review Photo';
  new bootstrap.Modal(document.getElementById('imgZoomModal')).show();
}
function stepQty(delta) {
  const inp = document.getElementById('pdQtyInput');
  if (!inp) return;
  const min = parseInt(inp.min || '1', 10);
  const max = parseInt(inp.max || '20', 10);
  const next = Math.max(min, Math.min(max, (parseInt(inp.value || '1', 10) || 1) + delta));
  inp.value = String(next);
}

document.addEventListener('DOMContentLoaded', function () {
  const starBtns = document.querySelectorAll('#rvStarPicker .pd-star-btn');
  const ratingInp = document.getElementById('rvRatingInput');
  const ratingLbl = document.getElementById('rvRatingLabel');
  const labels = {1: '1 / 5 Poor', 2: '2 / 5 Fair', 3: '3 / 5 Average', 4: '4 / 5 Good', 5: '5 / 5 Excellent'};
  starBtns.forEach(btn => {
    btn.addEventListener('click', function () {
      const val = Number(btn.dataset.val || 5);
      if (ratingInp) ratingInp.value = String(val);
      if (ratingLbl) ratingLbl.textContent = labels[val] || (val + ' / 5');
      starBtns.forEach(b => b.classList.toggle('active', Number(b.dataset.val) <= val));
    });
  });

  const photoInp = document.getElementById('rvPhotoInput');
  const photoPrev = document.getElementById('rvPhotoPreview');
  photoInp?.addEventListener('change', () => {
    if (!photoPrev) return;
    photoPrev.innerHTML = '';
    Array.from(photoInp.files || []).slice(0, 4).forEach(file => {
      const img = document.createElement('img');
      img.className = 'rounded-3 border';
      img.style.cssText = 'width:56px;height:56px;object-fit:cover;';
      img.alt = file.name;
      const reader = new FileReader();
      reader.onload = e => { img.src = e.target.result; };
      reader.readAsDataURL(file);
      photoPrev.appendChild(img);
    });
  });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
