<?php
declare(strict_types=1);
$pageTitle = 'TRUNK — Curated Gift Hampers & Essentials';
require __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/product_helpers.php';

$categories = get_categories();
$featured = get_products('', '', '', 8);
$heroBanners = get_active_banners('hero');
$campaignBanners = get_active_banners('campaign');
$activeSeasonCampaigns = get_active_season_campaigns();

$catIcons = [
    'hampers' => 'bi-gift',
    'beauty' => 'bi-stars',
    'grooming' => 'bi-droplet',
    'perfumes' => 'bi-flower1',
    'chocolates' => 'bi-heart',
    'watches' => 'bi-watch',
    'belts-wallets' => 'bi-wallet2',
    'purses' => 'bi-handbag',
    'bouquets' => 'bi-flower2',
];
?>

<?php if ($heroBanners): ?>
<section class="trunk-hero py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4">
    <div id="trunkHeroCarousel" class="carousel slide" data-bs-ride="carousel">
      <?php if (count($heroBanners) > 1): ?>
      <div class="carousel-indicators">
        <?php foreach ($heroBanners as $idx => $b): ?>
          <button type="button" data-bs-target="#trunkHeroCarousel" data-bs-slide-to="<?= $idx ?>" class="<?= $idx === 0 ? 'active' : '' ?>" aria-label="Slide <?= $idx + 1 ?>"></button>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <div class="carousel-inner">
        <?php foreach ($heroBanners as $idx => $b): ?>
          <div class="carousel-item <?= $idx === 0 ? 'active' : '' ?>">
            <div class="row align-items-center g-4 py-lg-3">
              <div class="col-lg-6">
                <span class="badge bg-white bg-opacity-10 border border-white border-opacity-25 rounded-pill px-3 py-2 mb-3">
                  <i class="bi bi-stars me-1"></i>CURATED IN LALITPUR, NEPAL
                </span>
                <h1 class="display-5 fw-bold mb-3"><?= e($b['title']) ?></h1>
                <?php if (!empty($b['subtitle'])): ?>
                  <p class="lead text-white-50 mb-4"><?= e($b['subtitle']) ?></p>
                <?php endif; ?>
                <div class="d-flex flex-wrap gap-2">
                  <a href="<?= e(safe_url($b['link_url'] ?? '', 'shop.php')) ?>" class="btn btn-trunk snow-cap"><?= e($b['button_text'] ?: 'Shop Collection') ?> <i class="bi bi-arrow-right ms-1"></i></a>
                  <a href="track.php" class="btn btn-outline-light rounded-pill px-4"><i class="bi bi-truck me-1"></i>Track Order</a>
                </div>
              </div>
              <div class="col-lg-6 text-center">
                <div class="p-2 rounded-4 bg-white bg-opacity-10 border border-white border-opacity-25 shadow-lg">
                  <img src="<?= e($b['image_path']) ?>" alt="<?= e($b['title']) ?>" class="img-fluid rounded-3 w-100" style="aspect-ratio:16/10;object-fit:cover;">
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if (count($heroBanners) > 1): ?>
        <button class="carousel-control-prev" type="button" data-bs-target="#trunkHeroCarousel" data-bs-slide="prev" style="width:44px;"><span class="carousel-control-prev-icon"></span></button>
        <button class="carousel-control-next" type="button" data-bs-target="#trunkHeroCarousel" data-bs-slide="next" style="width:44px;"><span class="carousel-control-next-icon"></span></button>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($activeSeasonCampaigns): ?>
<section class="pt-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex justify-content-between align-items-end mb-3">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Limited Time</div>
        <h2 class="h4 fw-bold mb-0">&#127881; Special Season <span class="text-trunk-gradient">Offers</span></h2>
      </div>
      <a href="campaign.php" class="small fw-semibold text-decoration-none">All Campaigns &rarr;</a>
    </div>
    <div class="row g-3">
      <?php foreach ($activeSeasonCampaigns as $sc): ?>
        <div class="col-md-6 col-lg-4">
          <a href="campaign.php?slug=<?= urlencode($sc['slug']) ?>" class="card border rounded-4 shadow-sm h-100 overflow-hidden text-decoration-none">
            <?php if (!empty($sc['banner_url'])): ?>
              <img src="<?= e($sc['banner_url']) ?>" class="card-img-top" style="height:170px;object-fit:cover;" alt="<?= e($sc['name']) ?>">
            <?php endif; ?>
            <div class="card-body">
              <span class="badge rounded-pill" style="background:<?= e($sc['theme_color']) ?>;"><?= e(strtoupper(str_replace('_', ' ', $sc['season_tag']))) ?></span>
              <h3 class="h5 fw-bold text-dark mt-2 mb-1"><?= e($sc['name']) ?></h3>
              <p class="small text-muted mb-2"><?= e($sc['description'] ?? '') ?></p>
              <div class="d-flex justify-content-between align-items-center">
                <span class="badge bg-danger">&#9200; <?= e(countdown_text($sc['end_at'])) ?></span>
                <span class="small fw-semibold" style="color:var(--trunk-emerald);">Shop Deals &rarr;</span>
              </div>
            </div>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($campaignBanners): ?>
<section class="pt-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="row g-3">
      <?php foreach ($campaignBanners as $cb): ?>
        <div class="col-md-<?= count($campaignBanners) === 1 ? '12' : '6' ?>">
          <a href="<?= e(safe_url($cb['link_url'] ?? '', 'shop.php')) ?>" class="d-block position-relative rounded-4 overflow-hidden shadow-sm text-decoration-none">
            <img src="<?= e($cb['image_path']) ?>" alt="<?= e($cb['title']) ?>" class="w-100" style="height:220px;object-fit:cover;" loading="lazy">
            <div class="position-absolute bottom-0 start-0 end-0 p-3 text-white" style="background:linear-gradient(transparent,rgba(0,0,0,.7));">
              <div class="fw-bold fs-5"><?= e($cb['title']) ?></div>
              <?php if (!empty($cb['button_text'])): ?>
                <span class="small"><?= e($cb['button_text']) ?> &rarr;</span>
              <?php endif; ?>
            </div>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($categories): ?>
<section class="py-5">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex justify-content-between align-items-end mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Browse</div>
        <h2 class="h3 fw-bold mb-0">Shop by <span class="text-trunk-gradient">Category</span></h2>
      </div>
      <a href="shop.php" class="small fw-semibold text-decoration-none" style="color:var(--trunk-blue);">View All &rarr;</a>
    </div>

    <div class="row g-2 g-md-3 row-cols-2 row-cols-sm-3 row-cols-lg-5">
      <?php foreach ($categories as $cat): ?>
        <?php $icon = $catIcons[$cat['slug']] ?? 'bi-box-seam'; ?>
        <div class="col">
          <a href="shop.php?category=<?= urlencode((string) $cat['slug']) ?>" class="card h-100 border rounded-4 text-decoration-none text-center p-3 shadow-sm">
            <div class="mx-auto mb-2 d-grid place-items-center rounded-3" style="width:46px;height:46px;background:rgba(15,123,108,.1);color:var(--trunk-emerald);display:grid;place-items:center;">
              <i class="bi <?= e($icon) ?> fs-5"></i>
            </div>
            <div class="fw-semibold small text-dark"><?= e($cat['name']) ?></div>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="pb-5">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex justify-content-between align-items-end mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Featured</div>
        <h2 class="h3 fw-bold mb-0">Latest <span class="text-trunk-gradient">Hampers &amp; Picks</span></h2>
      </div>
      <a href="shop.php" class="btn btn-trunk-outline btn-sm">See All</a>
    </div>

    <?php if (!$featured): ?>
      <div class="bg-white border rounded-4 p-5 text-center">
        <p class="text-muted mb-3">No active products yet.</p>
        <a href="admin/login.php" class="btn btn-trunk btn-sm">Add Products in Admin</a>
      </div>
    <?php else: ?>
      <div class="product-grid">
        <?php foreach ($featured as $p): ?>
          <?= render_product_card($p) ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="pb-5">
  <div class="container-fluid px-3 px-lg-4">
    <div class="bg-trunk-gradient rounded-4 p-4 p-md-5 text-center shadow">
      <span class="badge bg-white bg-opacity-25 rounded-pill px-3 py-2 mb-3">CUSTOM GIFTING</span>
      <h2 class="fw-bold mb-2">Want a Custom Gift Hamper?</h2>
      <p class="text-white-50 mx-auto mb-4" style="max-width:560px;">Tell us your budget and occasion on WhatsApp — we'll curate, gift-wrap, and deliver your custom TRUNK hamper.</p>
      <a href="<?= e(whatsapp_url('Hi TRUNK! I would like to customize a gift hamper.')) ?>" target="_blank" rel="noopener" class="btn btn-light rounded-pill px-4 fw-semibold">
        <i class="bi bi-whatsapp text-success me-1"></i>Chat on WhatsApp
      </a>
    </div>
  </div>
</section>

<section class="pb-5">
  <div class="container-fluid px-3 px-lg-4">
    <div class="row g-3">
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 h-100">
          <i class="bi bi-truck fs-4" style="color:var(--trunk-emerald);"></i>
          <h3 class="h6 fw-bold mt-2 mb-1">Fast Valley Delivery</h3>
          <p class="small text-muted mb-0">Same-day / next-day inside Kathmandu Valley via Pathao.</p>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 h-100">
          <i class="bi bi-geo-alt fs-4" style="color:var(--trunk-emerald);"></i>
          <h3 class="h6 fw-bold mt-2 mb-1">Nationwide NCM</h3>
          <p class="small text-muted mb-0">Reliable courier shipping across major cities in Nepal.</p>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 h-100">
          <i class="bi bi-qr-code-scan fs-4" style="color:var(--trunk-emerald);"></i>
          <h3 class="h6 fw-bold mt-2 mb-1">Verified Payments</h3>
          <p class="small text-muted mb-0">Clear QR Pay First rules before packing &amp; dispatch.</p>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 h-100">
          <i class="bi bi-shield-check fs-4" style="color:var(--trunk-emerald);"></i>
          <h3 class="h6 fw-bold mt-2 mb-1">Act 2081 Compliant</h3>
          <p class="small text-muted mb-0">Backed by Next Gen Innovations Pvt. Ltd. with 15-day SLA.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
