<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/product_helpers.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$product = $slug !== '' ? get_product_by_slug($slug) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $product && ($_POST['action'] ?? '') === 'submit_review') {
    verify_csrf();
    $rName = trim((string) ($_POST['customer_name'] ?? ''));
    $rEmail = trim((string) ($_POST['customer_email'] ?? ''));
    $rating = max(1, min(5, (int) ($_POST['rating'] ?? 5)));
    $title = trim((string) ($_POST['title'] ?? ''));
    $reviewText = trim((string) ($_POST['review'] ?? ''));

    if ($rName === '' || $reviewText === '') {
        flash('error', 'Name and review text are required.');
    } else {
        db()->prepare(
            'INSERT INTO product_reviews (product_id, customer_name, customer_email, rating, title, review, status)
             VALUES (?, ?, ?, ?, ?, ?, "pending")'
        )->execute([(int) $product['product_id'], $rName, $rEmail ?: null, $rating, $title ?: null, $reviewText]);
        notify_panel('admin', null, 'review_pending', 'New product review', "{$rName} rated {$product['name']} ({$rating}/5)", '/admin/reviews.php');
        flash('success', 'Thank you! Your review has been submitted for approval.');
    }
    redirect('product.php?slug=' . urlencode($slug));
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
$codEnabled = setting('cod_enabled', '0') === '1';
$effPrice = effective_price($product);
$mrp = isset($product['mrp_npr']) ? (float) $product['mrp_npr'] : (float) $product['price_npr'];
$discountPct = ($mrp > $effPrice && $mrp > 0) ? (int) round((($mrp - $effPrice) / $mrp) * 100) : 0;

$revSummary = db()->prepare('SELECT COALESCE(AVG(rating), 0) AS avg_r, COUNT(*) AS cnt FROM product_reviews WHERE product_id = ? AND status = "approved"');
$revSummary->execute([$pid]);
$rSum = $revSummary->fetch();

$revList = db()->prepare('SELECT * FROM product_reviews WHERE product_id = ? AND status = "approved" ORDER BY created_at DESC LIMIT 10');
$revList->execute([$pid]);
$approvedReviews = $revList->fetchAll();

$waText = sprintf('Hi TRUNK! I am interested in %s (SKU: %s, %s).', $product['name'], $product['sku'], money($effPrice));
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4">
    <nav aria-label="breadcrumb" class="mb-3 small">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Home</a></li>
        <li class="breadcrumb-item"><a href="shop.php?category=<?= urlencode((string) $product['category_slug']) ?>" class="text-decoration-none"><?= e($product['category_name']) ?></a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= e($product['name']) ?></li>
      </ol>
    </nav>

    <div class="row g-4 align-items-start mb-5">
      <div class="col-md-5">
        <div class="bg-white border rounded-4 overflow-hidden shadow-sm">
          <img id="mainProductImg" src="<?= e(product_image_url($product['images'][0])) ?>" alt="<?= e($product['name']) ?>" class="w-100" style="aspect-ratio:1/1;object-fit:cover;cursor:zoom-in;" title="Click to zoom" onclick="openImgZoom(this.src)">
        </div>
        <?php if (count($product['images']) > 1): ?>
          <div class="d-flex gap-2 mt-2 flex-wrap">
            <?php foreach ($product['images'] as $imgPath): ?>
              <button type="button" class="p-0 border rounded-3 overflow-hidden bg-white" style="width:68px;height:68px;" onclick="document.getElementById('mainProductImg').src=this.querySelector('img').src">
                <img src="<?= e(product_image_url($imgPath)) ?>" alt="" class="w-100 h-100" style="object-fit:cover;">
              </button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="col-md-7">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <span class="badge rounded-pill" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);"><?= e($product['category_name']) ?></span>
            <span class="badge bg-light text-dark border rounded-pill text-uppercase"><?= e($product['gender']) ?></span>
            <span class="small text-muted">SKU: <?= e($product['sku']) ?></span>
            <?php if ((int) $rSum['cnt'] > 0): ?>
              <span class="small text-warning fw-bold ms-auto"><?= number_format((float) $rSum['avg_r'], 1) ?> &#9733; (<?= (int) $rSum['cnt'] ?> reviews)</span>
            <?php endif; ?>
          </div>

          <h1 class="h3 fw-bold mb-2"><?= e($product['name']) ?></h1>
          <div class="d-flex align-items-baseline gap-2 mb-3">
            <span class="fs-3 fw-bold" style="color:var(--trunk-blue);"><?= money($effPrice) ?></span>
            <?php if ($mrp > $effPrice): ?>
              <span class="text-muted text-decoration-line-through"><?= money($mrp) ?></span>
              <span class="badge bg-danger rounded-pill"><?= $discountPct ?>% OFF</span>
            <?php endif; ?>
          </div>

          <?php if (!empty($product['is_wholesale']) && !empty($product['wholesale_price_npr'])): ?>
            <div class="rounded-3 p-2 px-3 border mb-3 small" style="background:var(--trunk-mint-bg);border-color:#bde5d8 !important;">
              <i class="bi bi-boxes me-1" style="color:var(--trunk-emerald);"></i>
              <strong>Wholesale Tier:</strong> Buy <strong><?= (int) ($product['wholesale_min_qty'] ?? 10) ?>+</strong> units at <strong><?= money($product['wholesale_price_npr']) ?></strong> / unit!
            </div>
          <?php endif; ?>

          <div class="mb-3 d-flex flex-wrap align-items-center gap-3">
            <?= payment_badge_html((string) $product['payment_mode']) ?>
            <small class="text-muted"><i class="bi bi-shop me-1"></i>Sold by: <strong><?= e($product['vendor_name'] ?? 'TRUNK Official') ?></strong></small>
          </div>

          <?php if (!empty($product['description'])): ?>
            <p class="text-secondary mb-3"><?= nl2br(e($product['description'])) ?></p>
          <?php endif; ?>

          <?php if (!empty($product['hamper_items'])): ?>
            <div class="border rounded-3 p-3 bg-light mb-3">
              <div class="small fw-bold text-uppercase mb-2" style="color:var(--trunk-blue);">Inside This Hamper</div>
              <ul class="small mb-0 ps-3">
                <?php foreach ($product['hamper_items'] as $hi): ?>
                  <li><?= (int) $hi['quantity'] ?> &times; <a href="product.php?slug=<?= urlencode((string) $hi['slug']) ?>" class="text-decoration-none"><?= e($hi['name']) ?></a></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <div class="small mb-3">
            <?php if ($stock > 0): ?>
              <span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>In Stock (<?= $stock ?> available)</span>
              <?php if ($stock <= 5): ?>
                <span class="badge bg-warning text-dark ms-2">Only <?= $stock ?> left!</span>
              <?php endif; ?>
            <?php else: ?>
              <span class="text-danger fw-semibold"><i class="bi bi-x-circle-fill me-1"></i>Out of Stock</span>
            <?php endif; ?>
          </div>

          <div class="d-flex flex-wrap gap-2 align-items-center">
            <?php if ($stock > 0): ?>
              <form method="post" action="cart.php" class="d-flex gap-2 align-items-center m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="product_id" value="<?= $pid ?>">
                <input type="number" name="qty" value="1" min="1" max="<?= min(20, $stock) ?>" class="form-control rounded-pill text-center" style="width:76px;">
                <button type="submit" class="btn btn-trunk snow-cap"><i class="bi bi-bag-plus me-1"></i><?= e(__('add_to_bag')) ?></button>
              </form>
            <?php endif; ?>
            <a href="<?= e(whatsapp_url($waText)) ?>" target="_blank" rel="noopener" class="btn btn-trunk-outline">
              <i class="bi bi-whatsapp text-success me-1"></i>Ask on WhatsApp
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

    <div class="row g-4">
      <div class="col-lg-5">
        <form method="post" action="product.php?slug=<?= urlencode($slug) ?>" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="submit_review">
          <h2 class="h5 fw-bold mb-3">Write a Review</h2>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Rating *</label>
            <select name="rating" class="form-select form-select-sm rounded-3" required>
              <option value="5">5 &#9733; — Excellent</option>
              <option value="4">4 &#9733; — Good</option>
              <option value="3">3 &#9733; — Average</option>
              <option value="2">2 &#9733; — Fair</option>
              <option value="1">1 &#9733; — Poor</option>
            </select>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6"><input type="text" name="customer_name" placeholder="Your Name *" class="form-control form-control-sm rounded-3" required></div>
            <div class="col-6"><input type="email" name="customer_email" placeholder="Email (optional)" class="form-control form-control-sm rounded-3"></div>
          </div>
          <div class="mb-2"><input type="text" name="title" placeholder="Review Headline (optional)" class="form-control form-control-sm rounded-3"></div>
          <div class="mb-3"><textarea name="review" rows="3" placeholder="Share your experience..." class="form-control form-control-sm rounded-3" required></textarea></div>
          <button type="submit" class="btn btn-trunk btn-sm">Submit Review</button>
        </form>
      </div>

      <div class="col-lg-7">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3">Customer Reviews (<?= (int) $rSum['cnt'] ?>)</h2>
          <?php if (!$approvedReviews): ?>
            <p class="small text-muted mb-0">No approved reviews yet. Be the first to review!</p>
          <?php else: ?>
            <div class="d-grid gap-3">
              <?php foreach ($approvedReviews as $rv): ?>
                <div class="border-bottom pb-3">
                  <div class="d-flex justify-content-between align-items-center">
                    <strong class="small"><?= e($rv['customer_name']) ?></strong>
                    <span class="text-warning small fw-bold"><?= str_repeat('&#9733;', (int) $rv['rating']) ?></span>
                  </div>
                  <?php if (!empty($rv['title'])): ?><div class="fw-semibold small mt-1"><?= e($rv['title']) ?></div><?php endif; ?>
                  <p class="small text-secondary mb-1"><?= nl2br(e($rv['review'])) ?></p>
                  <div class="text-muted" style="font-size:.72rem;"><?= e(date('M d, Y', strtotime($rv['created_at']))) ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<div class="modal fade" id="imgZoomModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content bg-dark border-0">
      <div class="modal-body p-2 text-center">
        <img id="zoomImgPreview" src="" class="img-fluid rounded-3" alt="">
      </div>
    </div>
  </div>
</div>
<script>
function openImgZoom(src) {
  document.getElementById('zoomImgPreview').src = src;
  new bootstrap.Modal(document.getElementById('imgZoomModal')).show();
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
