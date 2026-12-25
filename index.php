<?php
declare(strict_types=1);
$pageTitle = 'TRUNK — Curated Gift Hampers & Essentials';
require __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/product_helpers.php';

$categories = db()->query(
    'SELECT c.*,
            (SELECT COUNT(*)
             FROM products p
             JOIN categories pc ON pc.category_id = p.category_id
             WHERE p.is_active = 1 AND p.approval_status = "approved"
               AND (pc.category_id = c.category_id
                    OR pc.parent_id = c.category_id
                    OR pc.parent_id IN (SELECT c2.category_id FROM categories c2 WHERE c2.parent_id = c.category_id))) AS product_count
     FROM categories c
     WHERE c.parent_id IS NULL AND c.featured = 1 AND c.is_active = 1
     ORDER BY c.sort_order ASC, c.name ASC'
)->fetchAll();
$featured = get_products('', '', '', 8);
$heroBanners = get_active_banners('hero');
$campaignBanners = get_active_banners('campaign');
$activeSeasonCampaigns = get_active_season_campaigns();

$catIcons = [
    'fashion-apparel' => 'bi-bag-heart',
    'electronics-gadgets' => 'bi-laptop',
    'home-furniture-living' => 'bi-house-heart',
    'beauty-personal-care' => 'bi-stars',
    'grocery-food' => 'bi-basket2',
    'sports-fitness' => 'bi-bicycle',
    'baby-kids-toys' => 'bi-balloon',
    'automotive-accessories' => 'bi-car-front',
    'books-stationery-office' => 'bi-book',
    'hardware-tools-construction' => 'bi-tools',
    'jewellery-accessories' => 'bi-gem',
    'pet-supplies' => 'bi-heart-pulse',
    'musical-instruments' => 'bi-music-note-beamed',
    'travel-luggage' => 'bi-luggage',
    'gifts-crafts-handmade' => 'bi-gift',
    'garden-outdoor' => 'bi-flower1',
    'new-year-special' => 'bi-calendar-event',
    'valentine-special' => 'bi-heart',
    'dashain-special' => 'bi-brightness-high',
    'tihar-special' => 'bi-lamp',
];
?>

<section class="py-4">
  <div class="trunk-shell">
  <?php
    $defaultBrandSlides = [
        [
            'badge'       => '🇳🇵 Now Live Across Nepal',
            'title'       => 'We Are Live Now!',
            'subtitle'    => 'TRUNK — Your Everything Store is officially open. Eco-friendly goods, curated gift hampers & daily essentials delivered to your door.',
            'primary_txt' => 'Shop Now',
            'primary_url' => 'shop.php',
            'sec_txt'     => 'Download App',
            'sec_url'     => 'download-app.php',
            'image'       => 'assets/images/branding/hero-live-now.jpg',
            'alt'         => 'TRUNK Grand Opening — We Are Live Now',
        ],
        [
            'badge'       => '✨ Limited Time · New Year',
            'title'       => 'New Year Offers Are Here',
            'subtitle'    => 'Celebrate fresh beginnings with special festive discounts on gifts, fashion, beauty & home essentials across Nepal.',
            'primary_txt' => 'Explore Offers',
            'primary_url' => 'shop.php?on_sale=1',
            'sec_txt'     => 'View Campaigns',
            'sec_url'     => 'campaign.php',
            'image'       => 'assets/images/branding/hero-new-year.jpg',
            'alt'         => 'TRUNK New Year Offers',
        ],
        [
            'badge'       => '❤️ Valentine Week Specials',
            'title'       => 'Make Valentine Week Unforgettable',
            'subtitle'    => 'Handpicked gift hampers, perfumes, chocolates, watches & thoughtful surprises for the one you love.',
            'primary_txt' => 'Shop Valentine Gifts',
            'primary_url' => 'shop.php?category=valentine-special',
            'sec_txt'     => 'All Gift Ideas',
            'sec_url'     => 'shop.php?category=gifts-crafts-handmade',
            'image'       => 'assets/images/branding/hero-valentine.jpg',
            'alt'         => 'TRUNK Valentine Week Specials',
        ],
        [
            'badge'       => '👨‍👩‍👧‍👦 Verified Nepali Sellers',
            'title'       => 'Shopping for Yourself & Family',
            'subtitle'    => 'From fashion & electronics to groceries, baby care & home living — everything your family needs in one trusted store.',
            'primary_txt' => 'Browse Categories',
            'primary_url' => '#categories-section',
            'sec_txt'     => 'Start Shopping',
            'sec_url'     => 'shop.php',
            'image'       => 'assets/images/branding/hero-family.jpg',
            'alt'         => 'TRUNK Shopping for Yourself and Family',
        ],
    ];
  ?>

  <?php if ($heroBanners): ?>
    <div id="trunkHeroCarousel" class="carousel slide carousel-fade trunk-hero-frame" data-bs-ride="carousel" data-bs-interval="4800" data-bs-pause="hover" data-bs-touch="true">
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
            <div class="trunk-hero-banner">
              <img src="<?= e($b['image_path']) ?>" alt="<?= e($b['title']) ?>" class="trunk-hero-img" <?= $idx > 0 ? 'loading="lazy"' : '' ?>>
              <div class="trunk-hero-overlay"></div>
              <div class="trunk-hero-content px-4 px-md-5">
                <div style="max-width:580px;">
                  <span class="trunk-hero-badge mb-3">🇳🇵 Made in Nepal</span>
                  <h1 class="display-6 fw-bold text-white mb-2"><?= e($b['title']) ?></h1>
                  <?php if (!empty($b['subtitle'])): ?>
                    <p class="text-white text-opacity-75 mb-4"><?= e($b['subtitle']) ?></p>
                  <?php endif; ?>
                  <div class="d-flex flex-wrap gap-2">
                    <a href="<?= e(safe_url($b['link_url'] ?? '', 'shop.php')) ?>" class="btn btn-trunk snow-cap"><?= e($b['button_text'] ?: 'Shop Now') ?> <i class="bi bi-arrow-right ms-1"></i></a>
                    <a href="#categories-section" class="btn btn-outline-light rounded-pill px-4">Explore Categories</a>
                  </div>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if (count($heroBanners) > 1): ?>
        <button class="carousel-control-prev" type="button" data-bs-target="#trunkHeroCarousel" data-bs-slide="prev" aria-label="Previous slide"><span class="carousel-control-prev-icon"></span></button>
        <button class="carousel-control-next" type="button" data-bs-target="#trunkHeroCarousel" data-bs-slide="next" aria-label="Next slide"><span class="carousel-control-next-icon"></span></button>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div id="trunkHeroCarousel" class="carousel slide carousel-fade trunk-hero-frame" data-bs-ride="carousel" data-bs-interval="4800" data-bs-pause="hover" data-bs-touch="true">
      <div class="carousel-indicators">
        <?php foreach ($defaultBrandSlides as $idx => $s): ?>
          <button type="button" data-bs-target="#trunkHeroCarousel" data-bs-slide-to="<?= $idx ?>" class="<?= $idx === 0 ? 'active' : '' ?>" aria-current="<?= $idx === 0 ? 'true' : 'false' ?>" aria-label="Slide <?= $idx + 1 ?>: <?= e($s['title']) ?>"></button>
        <?php endforeach; ?>
      </div>
      <div class="carousel-inner">
        <?php foreach ($defaultBrandSlides as $idx => $s): ?>
          <div class="carousel-item <?= $idx === 0 ? 'active' : '' ?>">
            <div class="trunk-hero-banner">
              <img src="<?= e($s['image']) ?>" alt="<?= e($s['alt']) ?>" class="trunk-hero-img" <?= $idx > 0 ? 'loading="lazy"' : '' ?>>
              <div class="trunk-hero-overlay"></div>
              <div class="trunk-hero-content">
                <div style="max-width:540px;">
                  <span class="trunk-hero-badge mb-3"><?= e($s['badge']) ?></span>
                  <?php if ($idx === 0): ?>
                    <h1 class="display-5 fw-bold text-white mb-3"><?= e($s['title']) ?></h1>
                  <?php else: ?>
                    <h2 class="display-5 fw-bold text-white mb-3"><?= e($s['title']) ?></h2>
                  <?php endif; ?>
                  <p class="text-white text-opacity-75 mb-4" style="font-size:1.05rem;">
                    <?= e($s['subtitle']) ?>
                  </p>
                  <div class="d-flex flex-wrap gap-2">
                    <a href="<?= e($s['primary_url']) ?>" class="btn btn-light text-dark fw-bold rounded-pill px-4 py-2 snow-cap">
                      <?= e($s['primary_txt']) ?> <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                    <a href="<?= e($s['sec_url']) ?>" class="btn btn-outline-light rounded-pill px-4 py-2">
                      <?= e($s['sec_txt']) ?>
                    </a>
                  </div>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <button class="carousel-control-prev" type="button" data-bs-target="#trunkHeroCarousel" data-bs-slide="prev" aria-label="Previous slide" style="width:48px;"><span class="carousel-control-prev-icon"></span></button>
      <button class="carousel-control-next" type="button" data-bs-target="#trunkHeroCarousel" data-bs-slide="next" aria-label="Next slide" style="width:48px;"><span class="carousel-control-next-icon"></span></button>
    </div>
  <?php endif; ?>
  </div>
</section>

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
<section class="py-5" id="categories-section">
  <div class="trunk-shell">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
      <div>
        <div class="small fw-semibold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Curated Departments</div>
        <h2 class="h3 fw-bold mb-0">Explore by <span class="text-trunk-gradient">Category</span></h2>
      </div>
      <a href="shop.php" class="btn btn-trunk-outline btn-sm rounded-pill px-3">All <?= count($categories) ?> Categories &rarr;</a>
    </div>

    <div class="cat-grid-modern">
      <?php foreach (array_slice($categories, 0, 12) as $idx => $cat): ?>
        <?php
          $icon = $catIcons[$cat['slug']] ?? 'bi-box-seam';
          $cnt = (int) ($cat['product_count'] ?? 0);
          $isSeasonal = !empty($cat['is_seasonal']);
        ?>
        <a href="shop.php?category=<?= urlencode((string) $cat['slug']) ?>" class="cat-link-wrap fade-up-stagger" style="animation-delay: <?= min($idx * 35, 320) ?>ms;">
          <article class="cat-card-modern">
            <div class="cat-icon-modern">
              <i class="bi <?= e($icon) ?>"></i>
            </div>
            <div class="cat-info-modern">
              <h3 class="cat-title-modern"><?= e($cat['name']) ?></h3>
              <p class="cat-meta-modern">
                <?php if ($isSeasonal): ?><span class="cat-season-dot" aria-hidden="true"></span>Seasonal &middot; <?php endif; ?>
                <?= $cnt > 0 ? ($cnt . ' products') : 'Explore picks' ?>
              </p>
            </div>
            <span class="cat-arrow-modern" aria-hidden="true"><i class="bi bi-arrow-right-short"></i></span>
          </article>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="pb-5">
  <div class="trunk-shell">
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
          <h3 class="h6 fw-bold mt-2 mb-1">Free Delivery NPR 5,000+</h3>
          <p class="small text-muted mb-0">Free delivery on orders NPR 5,000+ in eligible locations; transparent fee below.</p>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 h-100">
          <i class="bi bi-geo-alt fs-4" style="color:var(--trunk-emerald);"></i>
          <h3 class="h6 fw-bold mt-2 mb-1">Location-Based Rates</h3>
          <p class="small text-muted mb-0">Check availability &amp; calculated delivery charges at checkout.</p>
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
