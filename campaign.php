<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/product_helpers.php';

$slug = trim((string) ($_GET['slug'] ?? ''));

if ($slug !== '') {
    $campaign = get_season_campaign_by_slug($slug);
    $campaigns = $campaign ? [$campaign] : [];
} else {
    $campaigns = get_active_season_campaigns();
}

$pageTitle = ($slug !== '' && $campaigns) ? $campaigns[0]['name'] . ' — TRUNK' : 'Season Campaigns — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4">
    <?php if (!$campaigns): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
        <h1 class="h4 fw-bold mb-2">No active season campaigns</h1>
        <p class="text-muted small mb-3">Explore our full collection in the shop.</p>
        <a href="shop.php" class="btn btn-trunk">Browse Shop</a>
      </div>
    <?php else: ?>
      <div class="d-grid gap-5">
        <?php foreach ($campaigns as $camp):
          $products = get_season_campaign_products((int) $camp['id'], 48);
          $isLive = strtotime($camp['start_at']) <= time() && strtotime($camp['end_at']) >= time();
        ?>
          <div>
            <div class="bg-white border rounded-4 overflow-hidden shadow-sm mb-4">
              <?php if (!empty($camp['banner_url'])): ?>
                <img src="<?= e($camp['banner_url']) ?>" alt="<?= e($camp['name']) ?>" class="w-100" style="max-height:300px;object-fit:cover;">
              <?php endif; ?>
              <div class="p-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                  <span class="badge rounded-pill" style="background:<?= e($camp['theme_color']) ?>;"><?= e(strtoupper(str_replace('_', ' ', $camp['season_tag']))) ?></span>
                  <h1 class="h3 fw-bold mt-2 mb-1"><?= e($camp['name']) ?></h1>
                  <?php if (!empty($camp['description'])): ?><p class="text-muted mb-0"><?= e($camp['description']) ?></p><?php endif; ?>
                </div>
                <?php if ($isLive): ?>
                  <div class="text-end">
                    <span class="badge bg-danger fs-6">&#9200; <?= e(countdown_text($camp['end_at'])) ?></span>
                    <div class="small text-muted mt-1"><?= e(date('M d', strtotime($camp['start_at']))) ?> – <?= e(date('M d, Y', strtotime($camp['end_at']))) ?></div>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <?php if (!empty($camp['video_url'])): ?>
              <div class="mb-4">
                <video controls playsinline class="w-100 rounded-4 shadow-sm" style="max-height:420px;background:#000;">
                  <source src="<?= e($camp['video_url']) ?>" type="video/mp4">
                </video>
              </div>
            <?php endif; ?>

            <h2 class="h4 fw-bold mb-3">&#128293; Campaign Deals (<?= count($products) ?>)</h2>
            <?php if (!$products): ?>
              <div class="alert alert-info rounded-4">No deals added to this campaign yet.</div>
            <?php else: ?>
              <div class="product-grid">
                <?php foreach ($products as $p): ?>
                  <?= render_product_card($p) ?>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
