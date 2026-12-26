<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/seasonal_helpers.php';

$base = base_prefix();
$scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$scriptFile = basename($scriptPath);
$inAdmin = str_contains($scriptPath, '/admin/');
$inSeller = str_contains($scriptPath, '/seller/');
$isPanel = $inAdmin || $inSeller;
$showSidebar = ($inAdmin && is_admin() && $scriptFile !== 'login.php') || ($inSeller && is_seller() && !in_array($scriptFile, ['onboarding.php', 'login.php'], true));

$pageTitle = $pageTitle ?? 'TRUNK — Curated Gift Hampers & Essentials';
$seasonalEffect = $isPanel ? null : active_seasonal_effect();
$seasonalMode = $seasonalEffect['type'] ?? 'none';
$flashes = take_flashes();
$lang = current_lang();

$panelRole = $inAdmin ? 'admin' : 'seller';
$panelUid = $inAdmin ? ($_SESSION['admin_id'] ?? null) : ($_SESSION['vendor_id'] ?? null);
$panelName = $inAdmin ? ($_SESSION['admin_username'] ?? 'Admin') : ($_SESSION['vendor_name'] ?? 'Seller');
$notifs = $showSidebar ? unread_notifications($panelRole, is_int($panelUid) ? $panelUid : null, 6) : [];
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?></title>
  <link rel="icon" href="<?= e($base) ?>assets/images/favicon.png" type="image/png">
  <link rel="apple-touch-icon" href="<?= e($base) ?>assets/images/apple-touch-icon.png">
  <link rel="manifest" href="<?= e($base) ?>assets/images/site.webmanifest">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@600;700;800&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= e($base) ?>assets/css/style.css?v=6">
</head>
<body data-seasonal-mode="<?= e($seasonalMode) ?>">
<a href="#main-content" class="skip-link">Skip to main content</a>

<?php if (!$isPanel): ?>
<?php
  $announcements = [];
  try {
      $today = ktm_today();
      $aStmt = db()->prepare(
          'SELECT text, link_url FROM announcements
           WHERE is_active = 1
             AND (start_date IS NULL OR start_date <= ?)
             AND (end_date IS NULL OR end_date >= ?)
           ORDER BY announcement_id DESC'
      );
      $aStmt->execute([$today, $today]);
      $announcements = $aStmt->fetchAll();
  } catch (Throwable $e) {}
?>
<?php if ($announcements): ?>
<div class="ticker-bar" role="region" aria-label="Store announcements">
  <div class="ticker-track">
    <?php foreach ($announcements as $a): ?>
      <?php $aHref = safe_url($a['link_url'] ?? '', ''); ?>
      <?php if ($aHref !== ''): ?>
        <a href="<?= e($aHref) ?>" class="ticker-item"><i class="bi bi-megaphone me-2"></i><?= e($a['text']) ?></a>
      <?php else: ?>
        <span class="ticker-item"><i class="bi bi-megaphone me-2"></i><?= e($a['text']) ?></span>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>
<?php endif; ?>

<nav class="navbar navbar-expand-lg sticky-top trunk-navbar snow-cap">
  <div class="container-fluid px-3 px-lg-4">
    <?php if ($showSidebar): ?>
      <button class="btn btn-sm btn-trunk-outline me-2 py-1 px-2" id="sidebarToggle" type="button" aria-label="Toggle Sidebar">
        <i class="bi bi-list fs-5"></i>
      </button>
    <?php endif; ?>

    <a class="navbar-brand d-flex align-items-center gap-2 fw-bold brand-font" href="<?= e($isPanel ? 'index.php' : $base . 'index.php') ?>" style="color:var(--trunk-blue);">
      <img src="<?= e($base) ?>assets/images/logo.png" alt="TRUNK" class="trunk-logo-img">
      <span>TRUNK<span style="color:var(--trunk-emerald-2);">.</span></span>
      <?php if (!$isPanel): ?>
        <span class="badge rounded-pill d-none d-sm-inline-flex align-items-center" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);font-size:.66rem;font-weight:600;">Made in Nepal 🇳🇵</span>
      <?php endif; ?>
    </a>

    <?php if ($showSidebar): ?>
      <div class="ms-auto d-flex align-items-center gap-2">
        <div class="dropdown">
          <button class="btn btn-sm btn-trunk-outline position-relative py-1 px-2" data-bs-toggle="dropdown" aria-label="Notifications">
            <i class="bi bi-bell"></i>
            <?php if ($notifs): ?>
              <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"><?= count($notifs) ?></span>
            <?php endif; ?>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="min-width:270px;">
            <li class="dropdown-header small fw-bold">Notifications</li>
            <?php if (!$notifs): ?>
              <li><span class="dropdown-item-text small text-muted">All caught up!</span></li>
            <?php else: ?>
              <?php foreach ($notifs as $nf): ?>
                <li>
                  <a class="dropdown-item small py-2" href="<?= e($nf['link'] ? ($base . ltrim($nf['link'], '/')) : '#') ?>">
                    <div class="fw-semibold"><?= e($nf['title']) ?></div>
                    <?php if (!empty($nf['body'])): ?><div class="text-muted text-truncate" style="max-width:240px;"><?= e($nf['body']) ?></div><?php endif; ?>
                  </a>
                </li>
              <?php endforeach; ?>
            <?php endif; ?>
          </ul>
        </div>

        <a href="../index.php" class="btn btn-trunk-outline btn-sm d-none d-sm-inline-flex"><i class="bi bi-shop me-1"></i>Storefront</a>

        <div class="dropdown">
          <button class="btn p-0 border-0 d-flex align-items-center gap-2 dropdown-toggle" data-bs-toggle="dropdown">
            <img src="<?= e(avatar_data_uri((string) $panelName)) ?>" class="rounded-circle border" width="34" height="34" alt="Avatar">
            <span class="small fw-semibold d-none d-md-inline"><?= e($panelName) ?></span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            <?php if ($inSeller): ?>
              <li><a class="dropdown-item small" href="profile.php"><i class="bi bi-person me-2"></i>Profile &amp; Bank</a></li>
            <?php else: ?>
              <li><a class="dropdown-item small" href="change_password.php"><i class="bi bi-key me-2"></i>Change Password</a></li>
            <?php endif; ?>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item small text-danger" href="login.php?logout=1"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
          </ul>
        </div>
      </div>
    <?php elseif (!$isPanel): ?>
      <?php
        $navParents = [];
        $navChildrenByParent = [];
        try {
            $navRows = db()->query(
                'SELECT category_id, parent_id, name, slug, show_in_navbar
                 FROM categories
                 WHERE is_active = 1
                 ORDER BY sort_order ASC, name ASC'
            )->fetchAll();
            foreach ($navRows as $nr) {
                if (empty($nr['parent_id'])) {
                    if ((int) ($nr['show_in_navbar'] ?? 1) === 1) {
                        $navParents[] = $nr;
                    }
                } else {
                    $pid = (int) $nr['parent_id'];
                    $navChildrenByParent[$pid][] = $nr;
                }
            }
        } catch (Throwable $e) {}
      ?>

      <!-- Mobile right controls: Search, Cart, Drawer Toggle -->
      <div class="d-flex d-lg-none align-items-center gap-2 ms-auto">
        <button class="btn btn-sm btn-trunk-outline p-2 lh-1" type="button" data-bs-toggle="collapse" data-bs-target="#mobileSearchBar" aria-label="Search">
          <i class="bi bi-search"></i>
        </button>
        <a href="<?= e($base) ?>cart.php" class="btn btn-sm btn-trunk-outline position-relative p-2 lh-1" aria-label="Cart">
          <i class="bi bi-bag"></i>
          <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill" style="background:var(--trunk-emerald);font-size:.65rem;"><?= cart_count() ?></span>
        </a>
        <button class="btn btn-sm btn-trunk-outline p-2 lh-1" type="button" data-bs-toggle="offcanvas" data-bs-target="#trunkMobileDrawer" aria-label="Open menu">
          <i class="bi bi-list fs-6"></i>
        </button>
      </div>

      <!-- Desktop clean 7-item navbar -->
      <div class="collapse navbar-collapse" id="trunkNav">
        <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-lg-1">
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle fw-semibold" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Categories</a>
            <ul class="dropdown-menu shadow border-0 rounded-4 p-2" style="min-width:270px;max-height:75vh;overflow-y:auto;">
              <?php foreach ($navParents as $np): ?>
                <?php $kids = $navChildrenByParent[(int) $np['category_id']] ?? []; ?>
                <li>
                  <a class="dropdown-item small fw-semibold rounded-3" href="<?= e($base) ?>shop.php?category=<?= urlencode((string) $np['slug']) ?>">
                    <?= e($np['name']) ?>
                  </a>
                </li>
                <?php foreach (array_slice($kids, 0, 5) as $kc): ?>
                  <li>
                    <a class="dropdown-item small text-muted ps-4 py-1 rounded-3" href="<?= e($base) ?>shop.php?category=<?= urlencode((string) $kc['slug']) ?>">
                      &rsaquo; <?= e($kc['name']) ?>
                    </a>
                  </li>
                <?php endforeach; ?>
              <?php endforeach; ?>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item small fw-bold text-success rounded-3" href="<?= e($base) ?>shop.php">View All Products &rarr;</a></li>
            </ul>
          </li>
          <li class="nav-item"><a class="nav-link fw-semibold" href="<?= e($base) ?>campaign.php">Campaigns</a></li>
          <li class="nav-item"><a class="nav-link fw-semibold" href="<?= e($base) ?>legal/about.php">About</a></li>
        </ul>

        <form class="d-none d-lg-flex me-3 trunk-search-wrap" action="<?= e($base) ?>shop.php" method="get" role="search">
          <div class="input-group input-group-sm">
            <input class="form-control rounded-start-pill border-end-0 ps-3" type="search" name="q" value="<?= e((string) ($_GET['q'] ?? '')) ?>" placeholder="<?= e(__('search_placeholder')) ?>">
            <button class="btn btn-trunk rounded-end-pill px-3" type="submit" aria-label="Search"><i class="bi bi-search"></i></button>
          </div>
        </form>

        <div class="d-none d-lg-flex align-items-center gap-2">
          <div class="btn-group btn-group-sm pill-glide" role="group" aria-label="Language">
            <a href="<?= e(lang_switch_url('en')) ?>" class="btn <?= $lang === 'en' ? 'btn-trunk' : 'btn-trunk-outline' ?> py-1 px-2">EN</a>
            <a href="<?= e(lang_switch_url('ne')) ?>" class="btn <?= $lang === 'ne' ? 'btn-trunk' : 'btn-trunk-outline' ?> py-1 px-2">ने</a>
          </div>
          <a href="<?= e($base) ?>cart.php" class="btn btn-trunk-outline btn-sm position-relative" aria-label="Cart">
            <i class="bi bi-bag"></i>
            <span class="badge rounded-pill ms-1" style="background:var(--trunk-emerald);"><?= cart_count() ?></span>
          </a>
          <div class="dropdown">
            <button class="btn btn-trunk-outline btn-sm dropdown-toggle d-flex align-items-center gap-1" type="button" data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi bi-person-circle"></i>
              <span class="small"><?= !empty($_SESSION['customer_id']) ? 'Account' : 'Menu' ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-4 p-2" style="min-width:210px;">
              <?php if (!empty($_SESSION['customer_id'])): ?>
                <li><a class="dropdown-item small rounded-3" href="<?= e($base) ?>customer-account.php"><i class="bi bi-person me-2"></i>My Account &amp; Orders</a></li>
                <li><a class="dropdown-item small rounded-3" href="<?= e($base) ?>track.php"><i class="bi bi-truck me-2"></i>Track Order</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item small text-danger rounded-3" href="<?= e($base) ?>customer-logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
              <?php else: ?>
                <li><a class="dropdown-item small rounded-3" href="<?= e($base) ?>customer-login.php"><i class="bi bi-box-arrow-in-right me-2"></i>Customer Login</a></li>
                <li><a class="dropdown-item small rounded-3" href="<?= e($base) ?>customer-register.php"><i class="bi bi-person-plus me-2"></i>Register</a></li>
                <li><a class="dropdown-item small rounded-3" href="<?= e($base) ?>track.php"><i class="bi bi-truck me-2"></i>Track Order</a></li>
                <li><a class="dropdown-item small rounded-3" href="<?= e($base) ?>contact.php"><i class="bi bi-chat-dots me-2"></i>Contact / Support</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item small rounded-3" href="<?= e($base) ?>seller/onboarding.php"><i class="bi bi-shop me-2"></i>Become a Seller</a></li>
                <li><a class="dropdown-item small rounded-3" href="<?= e($base) ?>seller/login.php"><i class="bi bi-person-badge me-2"></i>Seller Login</a></li>
              <?php endif; ?>
            </ul>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</nav>

<?php if (!$isPanel): ?>
  <div class="collapse bg-white border-bottom px-3 py-2 d-lg-none" id="mobileSearchBar">
    <form action="<?= e($base) ?>shop.php" method="get" role="search">
      <div class="input-group input-group-sm">
        <input class="form-control rounded-start-pill ps-3" type="search" name="q" value="<?= e((string) ($_GET['q'] ?? '')) ?>" placeholder="<?= e(__('search_placeholder')) ?>">
        <button class="btn btn-trunk rounded-end-pill px-3" type="submit">Go</button>
      </div>
    </form>
  </div>

  <!-- Mobile Offcanvas Drawer -->
  <div class="offcanvas offcanvas-end" tabindex="-1" id="trunkMobileDrawer" aria-labelledby="trunkDrawerLabel">
    <div class="offcanvas-header border-bottom">
      <h5 class="offcanvas-title fw-bold brand-font" id="trunkDrawerLabel">TRUNK <span class="badge bg-success-subtle text-success small">🇳🇵 Made in Nepal</span></h5>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body d-grid gap-3 align-content-start">
      <div class="d-flex gap-2">
        <a href="<?= e(lang_switch_url('en')) ?>" class="btn btn-sm flex-fill <?= $lang === 'en' ? 'btn-trunk' : 'btn-trunk-outline' ?>">English</a>
        <a href="<?= e(lang_switch_url('ne')) ?>" class="btn btn-sm flex-fill <?= $lang === 'ne' ? 'btn-trunk' : 'btn-trunk-outline' ?>">नेपाली</a>
      </div>
      <div class="list-group list-group-flush">
        <a href="<?= e($base) ?>shop.php" class="list-group-item list-group-item-action fw-semibold"><i class="bi bi-grid me-2 text-success"></i>All Products</a>
        <a href="<?= e($base) ?>campaign.php" class="list-group-item list-group-item-action fw-semibold"><i class="bi bi-stars me-2 text-success"></i>Campaigns</a>
        <a href="<?= e($base) ?>track.php" class="list-group-item list-group-item-action fw-semibold"><i class="bi bi-truck me-2 text-success"></i>Track Order</a>
        <a href="<?= e($base) ?>legal/about.php" class="list-group-item list-group-item-action fw-semibold"><i class="bi bi-info-circle me-2 text-success"></i>About Trunk</a>
        <a href="<?= e($base) ?>contact.php" class="list-group-item list-group-item-action fw-semibold"><i class="bi bi-chat-dots me-2 text-success"></i>Contact / Support</a>
        <?php if (!empty($_SESSION['customer_id'])): ?>
          <a href="<?= e($base) ?>customer-account.php" class="list-group-item list-group-item-action fw-semibold"><i class="bi bi-person me-2 text-success"></i>My Account</a>
        <?php else: ?>
          <a href="<?= e($base) ?>customer-login.php" class="list-group-item list-group-item-action fw-semibold"><i class="bi bi-box-arrow-in-right me-2 text-success"></i>Customer Login</a>
          <a href="<?= e($base) ?>seller/login.php" class="list-group-item list-group-item-action fw-semibold"><i class="bi bi-person-badge me-2 text-success"></i>Seller Login</a>
          <a href="<?= e($base) ?>seller/onboarding.php" class="list-group-item list-group-item-action fw-semibold"><i class="bi bi-shop me-2 text-success"></i>Become a Seller</a>
        <?php endif; ?>
      </div>
      <div>
        <div class="small fw-bold text-uppercase text-muted mb-2">Categories</div>
        <div class="d-flex flex-wrap gap-1">
          <?php foreach ($navParents as $np): ?>
            <a href="<?= e($base) ?>shop.php?category=<?= urlencode((string) $np['slug']) ?>" class="badge bg-light text-dark border text-decoration-none py-2 px-2"><?= e($np['name']) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($showSidebar): ?>
<div class="panel-shell">
  <aside class="panel-sidebar">
    <?php if ($inAdmin): ?>
      <a href="index.php" class="side-link <?= $scriptFile === 'index.php' ? 'active' : '' ?>"><i class="bi bi-speedometer2"></i><span class="side-text">Dashboard</span></a>
      <a href="orders.php" class="side-link <?= $scriptFile === 'orders.php' ? 'active' : '' ?>"><i class="bi bi-receipt"></i><span class="side-text">Orders &amp; Verify</span></a>
      <a href="returns.php" class="side-link <?= $scriptFile === 'returns.php' ? 'active' : '' ?>"><i class="bi bi-arrow-return-left"></i><span class="side-text">Returns &amp; Refunds</span></a>
      <a href="products.php" class="side-link <?= in_array($scriptFile, ['products.php', 'product-review.php'], true) ? 'active' : '' ?>"><i class="bi bi-box-seam"></i><span class="side-text">Products &amp; Review</span></a>
      <a href="categories.php" class="side-link <?= $scriptFile === 'categories.php' ? 'active' : '' ?>"><i class="bi bi-tags"></i><span class="side-text">Categories</span></a>
      <a href="seller-hub.php" class="side-link <?= in_array($scriptFile, ['seller-hub.php', 'sellers.php', 'seller-view.php', 'kyc-review.php'], true) ? 'active' : '' ?>"><i class="bi bi-shop"></i><span class="side-text">Seller Hub</span></a>
      <a href="inventory.php" class="side-link <?= $scriptFile === 'inventory.php' ? 'active' : '' ?>"><i class="bi bi-boxes"></i><span class="side-text">Inventory</span></a>
      <a href="pricing-rules.php" class="side-link <?= str_starts_with($scriptFile, 'pricing-') ? 'active' : '' ?>"><i class="bi bi-percent"></i><span class="side-text">Pricing Rules</span></a>
      <a href="customers.php" class="side-link <?= $scriptFile === 'customers.php' ? 'active' : '' ?>"><i class="bi bi-people"></i><span class="side-text">Customers</span></a>
      <a href="settlements.php" class="side-link <?= str_starts_with($scriptFile, 'settlement') ? 'active' : '' ?>"><i class="bi bi-cash-stack"></i><span class="side-text">Settlements</span></a>
      <a href="campaigns.php" class="side-link <?= $scriptFile === 'campaigns.php' ? 'active' : '' ?>"><i class="bi bi-camera-reels"></i><span class="side-text">Campaigns</span></a>
      <a href="vouchers.php" class="side-link <?= $scriptFile === 'vouchers.php' ? 'active' : '' ?>"><i class="bi bi-ticket-perforated"></i><span class="side-text">Vouchers &amp; Points</span></a>
      <a href="broadcast.php" class="side-link <?= $scriptFile === 'broadcast.php' ? 'active' : '' ?>"><i class="bi bi-megaphone"></i><span class="side-text">Broadcast</span></a>
      <a href="banners.php" class="side-link <?= $scriptFile === 'banners.php' ? 'active' : '' ?>"><i class="bi bi-images"></i><span class="side-text">Hero &amp; Ticker</span></a>
      <a href="reviews.php" class="side-link <?= $scriptFile === 'reviews.php' ? 'active' : '' ?>"><i class="bi bi-star"></i><span class="side-text">Reviews</span></a>
      <a href="seasonal-effects.php" class="side-link <?= $scriptFile === 'seasonal-effects.php' ? 'active' : '' ?>"><i class="bi bi-snow2"></i><span class="side-text">Seasonal Effects</span></a>
      <a href="delivery-zones.php" class="side-link <?= $scriptFile === 'delivery-zones.php' ? 'active' : '' ?>"><i class="bi bi-geo-alt"></i><span class="side-text">Delivery Zones</span></a>
      <a href="payment-methods.php" class="side-link <?= $scriptFile === 'payment-methods.php' ? 'active' : '' ?>"><i class="bi bi-wallet2"></i><span class="side-text">Payment Config</span></a>
      <a href="app-releases.php" class="side-link <?= $scriptFile === 'app-releases.php' ? 'active' : '' ?>"><i class="bi bi-phone"></i><span class="side-text">App Releases</span></a>
      <a href="social-links.php" class="side-link <?= $scriptFile === 'social-links.php' ? 'active' : '' ?>"><i class="bi bi-share"></i><span class="side-text">Social Links</span></a>
      <a href="audit-logs.php" class="side-link <?= $scriptFile === 'audit-logs.php' ? 'active' : '' ?>"><i class="bi bi-journal-text"></i><span class="side-text">Audit Logs</span></a>
      <a href="settings.php" class="side-link <?= $scriptFile === 'settings.php' ? 'active' : '' ?>"><i class="bi bi-sliders"></i><span class="side-text">Settings</span></a>
    <?php else: ?>
      <a href="index.php" class="side-link <?= $scriptFile === 'index.php' ? 'active' : '' ?>"><i class="bi bi-speedometer2"></i><span class="side-text">Dashboard</span></a>
      <a href="orders.php" class="side-link <?= $scriptFile === 'orders.php' ? 'active' : '' ?>"><i class="bi bi-bag-check"></i><span class="side-text">Orders</span></a>
      <a href="products.php" class="side-link <?= $scriptFile === 'products.php' ? 'active' : '' ?>"><i class="bi bi-box-seam"></i><span class="side-text">Catalogue</span></a>
      <a href="product-upload.php" class="side-link <?= $scriptFile === 'product-upload.php' ? 'active' : '' ?>"><i class="bi bi-cloud-arrow-up"></i><span class="side-text">Upload Product</span></a>
      <a href="products-bulk.php" class="side-link <?= $scriptFile === 'products-bulk.php' ? 'active' : '' ?>"><i class="bi bi-filetype-csv"></i><span class="side-text">Bulk Wizard</span></a>
      <a href="inventory.php" class="side-link <?= $scriptFile === 'inventory.php' ? 'active' : '' ?>"><i class="bi bi-boxes"></i><span class="side-text">Inventory</span></a>
      <a href="earnings.php" class="side-link <?= $scriptFile === 'earnings.php' ? 'active' : '' ?>"><i class="bi bi-graph-up-arrow"></i><span class="side-text">Earnings</span></a>
      <a href="pricing.php" class="side-link <?= $scriptFile === 'pricing.php' ? 'active' : '' ?>"><i class="bi bi-tags"></i><span class="side-text">Pricing &amp; Rules</span></a>
      <a href="vouchers.php" class="side-link <?= $scriptFile === 'vouchers.php' ? 'active' : '' ?>"><i class="bi bi-ticket-perforated"></i><span class="side-text">Vouchers</span></a>
      <a href="settlements.php" class="side-link <?= str_starts_with($scriptFile, 'settlement') ? 'active' : '' ?>"><i class="bi bi-cash-coin"></i><span class="side-text">Settlements</span></a>
      <a href="reviews.php" class="side-link <?= $scriptFile === 'reviews.php' ? 'active' : '' ?>"><i class="bi bi-star"></i><span class="side-text">Reviews</span></a>
      <a href="activity.php" class="side-link <?= $scriptFile === 'activity.php' ? 'active' : '' ?>"><i class="bi bi-clock-history"></i><span class="side-text">My Activity</span></a>
      <a href="profile.php" class="side-link <?= $scriptFile === 'profile.php' ? 'active' : '' ?>"><i class="bi bi-person-badge"></i><span class="side-text">Profile &amp; Bank</span></a>
    <?php endif; ?>
  </aside>
  <div class="panel-main">
<?php endif; ?>

<main id="main-content" tabindex="-1">
<?php if ($flashes): ?>
  <div class="container-fluid px-3 px-lg-4 mt-3">
    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?= $f['type'] === 'error' ? 'danger' : 'success' ?> alert-dismissible fade show rounded-4" role="alert">
        <?= e($f['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
