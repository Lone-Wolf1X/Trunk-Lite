<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/i18n.php';

$base = base_prefix();
$scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$scriptFile = basename($scriptPath);
$inAdmin = str_contains($scriptPath, '/admin/');
$inSeller = str_contains($scriptPath, '/seller/');
$isPanel = $inAdmin || $inSeller;
$showSidebar = ($inAdmin && is_admin()) || ($inSeller && is_seller());

$pageTitle = $pageTitle ?? 'TRUNK — Curated Gift Hampers & Essentials';
$seasonalMode = setting('seasonal_mode', 'none');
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
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= e($base) ?>assets/css/style.css">
</head>
<body data-seasonal-mode="<?= e($seasonalMode) ?>">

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
  } catch (Throwable) {}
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
      <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#trunkNav" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>

      <div class="collapse navbar-collapse" id="trunkNav">
        <?php
          $navCats = [];
          try {
              $navCats = db()->query('SELECT name, slug FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC')->fetchAll();
          } catch (Throwable) {}
        ?>
        <ul class="navbar-nav me-auto mb-2 mb-lg-0">
          <li class="nav-item"><a class="nav-link" href="<?= e($base) ?>index.php"><?= e(__('home')) ?></a></li>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Categories</a>
            <ul class="dropdown-menu shadow-sm">
              <?php foreach ($navCats as $nc): ?>
                <li><a class="dropdown-item small" href="<?= e($base) ?>shop.php?category=<?= urlencode((string) $nc['slug']) ?>"><?= e($nc['name']) ?></a></li>
              <?php endforeach; ?>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item small fw-bold" href="<?= e($base) ?>shop.php">View All Products</a></li>
            </ul>
          </li>
          <li class="nav-item"><a class="nav-link" href="<?= e($base) ?>shop.php"><?= e(__('shop')) ?></a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e($base) ?>campaign.php">Campaigns</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e($base) ?>track.php"><?= e(__('track_order')) ?></a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e($base) ?>profile.php"><?= e(__('profile')) ?></a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e($base) ?>contact.php"><?= e(__('contact')) ?></a></li>
        </ul>

        <form class="d-flex me-lg-2 my-2 my-lg-0" action="<?= e($base) ?>shop.php" method="get" role="search">
          <div class="input-group input-group-sm">
            <input class="form-control rounded-start-pill border-end-0 ps-3" type="search" name="q" value="<?= e((string) ($_GET['q'] ?? '')) ?>" placeholder="<?= e(__('search_placeholder')) ?>">
            <button class="btn btn-trunk rounded-end-pill px-3" type="submit" aria-label="Search"><i class="bi bi-search"></i></button>
          </div>
        </form>

        <div class="d-flex align-items-center gap-2">
          <div class="btn-group btn-group-sm" role="group" aria-label="Language">
            <a href="<?= e(lang_switch_url('en')) ?>" class="btn <?= $lang === 'en' ? 'btn-trunk' : 'btn-trunk-outline' ?> py-1 px-2">EN</a>
            <a href="<?= e(lang_switch_url('ne')) ?>" class="btn <?= $lang === 'ne' ? 'btn-trunk' : 'btn-trunk-outline' ?> py-1 px-2">ने</a>
          </div>
          <a href="<?= e($base . (!empty($_SESSION['customer_id']) ? 'customer-account.php' : 'customer-login.php')) ?>" class="btn btn-trunk-outline btn-sm">
            <i class="bi bi-person me-1"></i><?= !empty($_SESSION['customer_id']) ? 'Account' : 'Login' ?>
          </a>
          <a href="<?= e($base) ?>cart.php" class="btn btn-trunk-outline btn-sm position-relative">
            <i class="bi bi-bag me-1"></i><?= e(__('bag')) ?>
            <span class="badge rounded-pill ms-1" style="background:var(--trunk-emerald-2);"><?= cart_count() ?></span>
          </a>
        </div>
      </div>
    <?php endif; ?>
  </div>
</nav>

<?php if ($showSidebar): ?>
<div class="panel-shell">
  <aside class="panel-sidebar">
    <?php if ($inAdmin): ?>
      <a href="index.php" class="side-link <?= $scriptFile === 'index.php' ? 'active' : '' ?>"><i class="bi bi-speedometer2"></i><span class="side-text">Dashboard</span></a>
      <a href="orders.php" class="side-link <?= $scriptFile === 'orders.php' ? 'active' : '' ?>"><i class="bi bi-receipt"></i><span class="side-text">Orders &amp; Verify</span></a>
      <a href="products.php" class="side-link <?= in_array($scriptFile, ['products.php', 'product-review.php'], true) ? 'active' : '' ?>"><i class="bi bi-box-seam"></i><span class="side-text">Products &amp; Review</span></a>
      <a href="categories.php" class="side-link <?= $scriptFile === 'categories.php' ? 'active' : '' ?>"><i class="bi bi-tags"></i><span class="side-text">Categories</span></a>
      <a href="sellers.php" class="side-link <?= in_array($scriptFile, ['sellers.php', 'seller-view.php'], true) ? 'active' : '' ?>"><i class="bi bi-shop"></i><span class="side-text">Sellers</span></a>
      <a href="kyc-review.php" class="side-link <?= $scriptFile === 'kyc-review.php' ? 'active' : '' ?>"><i class="bi bi-shield-check"></i><span class="side-text">KYC Review</span></a>
      <a href="customers.php" class="side-link <?= $scriptFile === 'customers.php' ? 'active' : '' ?>"><i class="bi bi-people"></i><span class="side-text">Customers</span></a>
      <a href="settlements.php" class="side-link <?= str_starts_with($scriptFile, 'settlement') ? 'active' : '' ?>"><i class="bi bi-cash-stack"></i><span class="side-text">Settlements</span></a>
      <a href="campaigns.php" class="side-link <?= $scriptFile === 'campaigns.php' ? 'active' : '' ?>"><i class="bi bi-camera-reels"></i><span class="side-text">Campaigns</span></a>
      <a href="banners.php" class="side-link <?= $scriptFile === 'banners.php' ? 'active' : '' ?>"><i class="bi bi-images"></i><span class="side-text">Hero &amp; Ticker</span></a>
      <a href="reviews.php" class="side-link <?= $scriptFile === 'reviews.php' ? 'active' : '' ?>"><i class="bi bi-star"></i><span class="side-text">Reviews</span></a>
      <a href="settings.php" class="side-link <?= $scriptFile === 'settings.php' ? 'active' : '' ?>"><i class="bi bi-sliders"></i><span class="side-text">Settings</span></a>
    <?php else: ?>
      <a href="index.php" class="side-link <?= $scriptFile === 'index.php' ? 'active' : '' ?>"><i class="bi bi-speedometer2"></i><span class="side-text">Dashboard</span></a>
      <a href="orders.php" class="side-link <?= $scriptFile === 'orders.php' ? 'active' : '' ?>"><i class="bi bi-bag-check"></i><span class="side-text">Orders</span></a>
      <a href="products.php" class="side-link <?= $scriptFile === 'products.php' ? 'active' : '' ?>"><i class="bi bi-box-seam"></i><span class="side-text">Products</span></a>
      <a href="products-bulk.php" class="side-link <?= $scriptFile === 'products-bulk.php' ? 'active' : '' ?>"><i class="bi bi-filetype-csv"></i><span class="side-text">Bulk Upload</span></a>
      <a href="inventory.php" class="side-link <?= $scriptFile === 'inventory.php' ? 'active' : '' ?>"><i class="bi bi-boxes"></i><span class="side-text">Inventory</span></a>
      <a href="earnings.php" class="side-link <?= $scriptFile === 'earnings.php' ? 'active' : '' ?>"><i class="bi bi-graph-up-arrow"></i><span class="side-text">Earnings</span></a>
      <a href="settlements.php" class="side-link <?= str_starts_with($scriptFile, 'settlement') ? 'active' : '' ?>"><i class="bi bi-cash-coin"></i><span class="side-text">Settlements</span></a>
      <a href="reviews.php" class="side-link <?= $scriptFile === 'reviews.php' ? 'active' : '' ?>"><i class="bi bi-star"></i><span class="side-text">Reviews</span></a>
      <a href="profile.php" class="side-link <?= $scriptFile === 'profile.php' ? 'active' : '' ?>"><i class="bi bi-person-badge"></i><span class="side-text">Profile &amp; Bank</span></a>
    <?php endif; ?>
  </aside>
  <div class="panel-main">
<?php endif; ?>

<main>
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
