<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/product_helpers.php';

$vendorId = (int) ($_GET['id'] ?? 0);
$pdo = db();
$vStmt = $pdo->prepare(
    "SELECT vendor_id, business_name, short_description, logo_url, logo_webp, banner_url,
            address_city, address_province, established_year, kyc_status, status
     FROM vendors WHERE vendor_id = ? AND status = 'approved' LIMIT 1"
);
$vStmt->execute([$vendorId]);
$seller = $vStmt->fetch(PDO::FETCH_ASSOC) ?: null;

$customerId = !empty($_SESSION['customer_id']) ? (int) $_SESSION['customer_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $seller && $customerId > 0) {
    verify_csrf();
    $msg = trim((string) ($_POST['message'] ?? ''));
    if ($msg !== '' && strlen($msg) <= 1000) {
        $pdo->prepare(
            "INSERT INTO seller_messages (vendor_id, customer_id, sender_role, message) VALUES (?, ?, 'customer', ?)"
        )->execute([$vendorId, $customerId, $msg]);
        flash('success', 'Message sent to ' . $seller['business_name'] . '!');
    } else {
        flash('error', 'Please enter a valid message (1-1000 chars).');
    }
    redirect('store.php?id=' . $vendorId . '#chat');
}

$products = [];
$ratingStats = ['avg_rating' => 0, 'review_count' => 0];
$chatHistory = [];

if ($seller) {
    $rSt = $pdo->prepare(
        "SELECT COALESCE(AVG(r.rating), 0) AS avg_rating, COUNT(r.review_id) AS review_count
         FROM product_reviews r
         JOIN products p ON p.product_id = r.product_id
         WHERE p.vendor_id = ? AND r.status = 'approved'"
    );
    $rSt->execute([$vendorId]);
    $ratingStats = $rSt->fetch(PDO::FETCH_ASSOC) ?: $ratingStats;

    $pSt = $pdo->prepare(
        "SELECT p.*, c.name AS category_name,
                (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                 WHERE pi.product_id = p.product_id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
         FROM products p
         JOIN categories c ON c.category_id = p.category_id
         WHERE p.vendor_id = ? AND p.is_active = 1 AND p.approval_status = 'approved' AND c.is_active = 1
         ORDER BY p.created_at DESC"
    );
    $pSt->execute([$vendorId]);
    $products = $pSt->fetchAll(PDO::FETCH_ASSOC);

    if ($customerId > 0) {
        try {
            $cSt = $pdo->prepare('SELECT * FROM seller_messages WHERE vendor_id = ? AND customer_id = ? ORDER BY message_id ASC LIMIT 40');
            $cSt->execute([$vendorId, $customerId]);
            $chatHistory = $cSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {}
    }
}

$pageTitle = $seller ? ($seller['business_name'] . ' — TRUNK Storefront') : 'Seller Store Not Found';
require __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="trunk-shell">
    <?php if (!$seller): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
        <h1 class="h4 fw-bold mb-2">Seller Store Not Found</h1>
        <p class="text-muted small mb-3">This seller storefront is unavailable or pending approval.</p>
        <a href="shop.php" class="btn btn-trunk">Browse All Products</a>
      </div>
    <?php else: ?>
      <?php
        $logo = !empty($seller['logo_webp']) ? $seller['logo_webp'] : ($seller['logo_url'] ?: 'assets/images/logo.png');
        $avgRat = round((float) ($ratingStats['avg_rating'] ?? 0), 1);
        $revCnt = (int) ($ratingStats['review_count'] ?? 0);
      ?>
      <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
        <div class="row g-3 align-items-center">
          <div class="col-md-8 d-flex align-items-center gap-3">
            <img src="<?= e($logo) ?>" alt="<?= e($seller['business_name']) ?>" class="rounded-4 border bg-light" style="width:76px;height:76px;object-fit:cover;">
            <div>
              <div class="d-flex flex-wrap align-items-center gap-2">
                <h1 class="h3 fw-bold mb-0"><?= e($seller['business_name']) ?></h1>
                <?php if (($seller['kyc_status'] ?? '') === 'verified'): ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-patch-check-fill me-1"></i>Verified Seller</span>
                <?php endif; ?>
              </div>
              <div class="small text-muted mt-1">
                <?php if (!empty($seller['address_city'])): ?>
                  <i class="bi bi-geo-alt me-1"></i><?= e($seller['address_city']) ?>, <?= e($seller['address_province'] ?? 'Nepal') ?> &middot;
                <?php endif; ?>
                <span class="text-warning"><i class="bi bi-star-fill me-1"></i><?= number_format($avgRat, 1) ?></span> (<?= $revCnt ?> reviews) &middot; <?= count($products) ?> products
              </div>
              <?php if (!empty($seller['short_description'])): ?>
                <p class="small text-muted mt-2 mb-0"><?= e($seller['short_description']) ?></p>
              <?php endif; ?>
            </div>
          </div>
          <div class="col-md-4 text-md-end">
            <a href="#chat" class="btn btn-trunk rounded-pill px-4"><i class="bi bi-chat-dots me-1"></i>Chat with Seller</a>
          </div>
        </div>
      </div>

      <h2 class="h5 fw-bold mb-3">Products by <?= e($seller['business_name']) ?></h2>
      <?php if (!$products): ?>
        <div class="bg-white border rounded-4 p-4 text-center text-muted small mb-4">No active products listed yet.</div>
      <?php else: ?>
        <div class="row g-3 mb-5">
          <?php foreach ($products as $p):
            attach_campaign_deal($p);
            $eff = effective_price($p);
            $img = $p['primary_image'] ?: 'assets/images/banner.png';
          ?>
            <div class="col-6 col-md-4 col-lg-3">
              <div class="card trunk-card-clean h-100 overflow-hidden">
                <a href="product.php?slug=<?= urlencode((string) $p['slug']) ?>" class="text-decoration-none">
                  <img src="<?= e($img) ?>" alt="<?= e($p['name']) ?>" class="card-img-top" style="height:200px;object-fit:cover;" loading="lazy">
                </a>
                <div class="card-body d-flex flex-column">
                  <div class="small text-muted"><?= e($p['category_name']) ?></div>
                  <a href="product.php?slug=<?= urlencode((string) $p['slug']) ?>" class="fw-semibold text-dark text-decoration-none trunk-title-clamp mb-2"><?= e($p['name']) ?></a>
                  <div class="mt-auto fw-bold" style="color:var(--trunk-blue);"><?= money($eff) ?></div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div id="chat" class="bg-white border rounded-4 p-4 shadow-sm">
        <h2 class="h5 fw-bold mb-3"><i class="bi bi-chat-left-text text-success me-2"></i>Chat with <?= e($seller['business_name']) ?></h2>
        <?php if ($customerId <= 0): ?>
          <div class="alert alert-light border small rounded-3 mb-0">
            Please <a href="customer-login.php" class="fw-semibold">Login as Customer</a> to send a direct message to this seller.
          </div>
        <?php else: ?>
          <div class="border rounded-3 p-3 bg-light mb-3" style="max-height:260px;overflow:auto;">
            <?php if (!$chatHistory): ?>
              <div class="text-muted small text-center py-3">Start a conversation with <?= e($seller['business_name']) ?>!</div>
            <?php else: ?>
              <?php foreach ($chatHistory as $cm):
                $isMe = $cm['sender_role'] === 'customer';
              ?>
                <div class="d-flex <?= $isMe ? 'justify-content-end' : 'justify-content-start' ?> mb-2">
                  <div class="px-3 py-2 rounded-3 small <?= $isMe ? 'bg-primary text-white' : 'bg-white border text-dark' ?>" style="max-width:75%;">
                    <div><?= nl2br(e((string) $cm['message'])) ?></div>
                    <div style="font-size:10px;opacity:.75;" class="mt-1"><?= e(date('M d, H:i', strtotime((string) $cm['created_at']))) ?></div>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
          <form method="post" action="store.php?id=<?= $vendorId ?>" class="d-flex gap-2">
            <?= csrf_field() ?>
            <input type="text" name="message" required maxlength="1000" placeholder="Ask about sizing, stock, bulk price..." class="form-control rounded-pill">
            <button type="submit" class="btn btn-trunk rounded-pill px-4">Send</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
