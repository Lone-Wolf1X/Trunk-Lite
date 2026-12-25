<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/pricing_helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="seller-pricing-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['SKU', 'Product', 'Pricing Type', 'Retail NPR', 'MRP NPR', 'Offer NPR', 'Min Floor NPR', 'Tiers']);
    $st = $pdo->prepare(
        'SELECT p.*, (SELECT COUNT(*) FROM pricing_tiers pt WHERE pt.product_id = p.product_id) AS tier_cnt
         FROM products p WHERE p.vendor_id = ? ORDER BY p.product_id DESC'
    );
    $st->execute([$vid]);
    foreach ($st->fetchAll() as $r) {
        fputcsv($out, [
            $r['sku'], $r['name'], $r['pricing_type'] ?? 'fixed',
            $r['price_npr'], $r['mrp_npr'], $r['offer_price_npr'],
            $r['min_price_npr'], $r['tier_cnt'],
        ]);
    }
    fclose($out);
    exit;
}

$pStmt = $pdo->prepare(
    'SELECT p.*, c.name AS category_name,
            (SELECT COUNT(*) FROM pricing_tiers pt WHERE pt.product_id = p.product_id) AS tier_cnt
     FROM products p
     LEFT JOIN categories c ON c.category_id = p.category_id
     WHERE p.vendor_id = ?
     ORDER BY p.product_id DESC'
);
$pStmt->execute([$vid]);
$products = $pStmt->fetchAll();

$rules = get_active_pricing_rules($pdo, null);

$hStmt = $pdo->prepare(
    'SELECT ph.*, p.name AS product_name, p.sku
     FROM price_history ph
     JOIN products p ON p.product_id = ph.product_id
     WHERE ph.vendor_id = ?
     ORDER BY ph.id DESC LIMIT 40'
);
$hStmt->execute([$vid]);
$history = $hStmt->fetchAll();

$pageTitle = 'Pricing & Rules — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Seller Pricing</div>
        <h1 class="h3 fw-bold mb-0">Dynamic <span class="text-trunk-gradient">Pricing &amp; History</span></h1>
      </div>
      <div class="d-flex gap-2">
        <a href="pricing.php?export=csv" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download me-1"></i>Export CSV</a>
        <a href="products.php" class="btn btn-trunk btn-sm"><i class="bi bi-box-seam me-1"></i>Manage Products</a>
      </div>
    </div>

    <!-- Active Platform Rules -->
    <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
      <h2 class="h6 fw-bold mb-3"><i class="bi bi-tags me-2 text-success"></i>Active Platform Pricing Rules (<?= count($rules) ?>)</h2>
      <?php if (!$rules): ?>
        <div class="small text-muted">No global platform discount rules active right now.</div>
      <?php else: ?>
        <div class="row g-2">
          <?php foreach ($rules as $r): ?>
            <div class="col-md-4">
              <div class="border rounded-3 p-3 bg-light">
                <div class="fw-semibold small"><?= e((string) $r['name']) ?></div>
                <div class="small text-muted"><?= e((string) $r['rule_type']) ?> &middot; <?= e((string) $r['discount_pct']) ?>% OFF &middot; Min Qty <?= (int) $r['min_qty'] ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Products Pricing Table -->
    <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
      <h2 class="h6 fw-bold mb-3">Your Products Pricing (<?= count($products) ?>)</h2>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Product</th>
              <th>Type</th>
              <th>Retail</th>
              <th>Offer</th>
              <th>Min Floor</th>
              <th>Tiers</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($products as $p): ?>
              <tr>
                <td>
                  <div class="fw-semibold small"><?= e((string) $p['name']) ?></div>
                  <div class="text-muted" style="font-size:11px;"><?= e((string) $p['sku']) ?> &middot; <?= e((string) ($p['category_name'] ?? '')) ?></div>
                </td>
                <td><span class="badge bg-light text-dark border"><?= e(ucfirst((string) ($p['pricing_type'] ?? 'fixed'))) ?></span></td>
                <td class="small fw-semibold"><?= money($p['price_npr']) ?></td>
                <td class="small"><?= $p['offer_price_npr'] ? money($p['offer_price_npr']) : '—' ?></td>
                <td class="small"><?= $p['min_price_npr'] ? money($p['min_price_npr']) : '—' ?></td>
                <td class="small"><?= (int) $p['tier_cnt'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Price History -->
    <div class="bg-white border rounded-4 p-4 shadow-sm">
      <h2 class="h6 fw-bold mb-3"><i class="bi bi-clock-history me-2 text-success"></i>Recent Price History</h2>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead class="table-light">
            <tr><th>Product</th><th>Old Price</th><th>New Price</th><th>Changed By</th><th>Reason</th><th>Date</th></tr>
          </thead>
          <tbody>
            <?php if (!$history): ?>
              <tr><td colspan="6" class="text-center text-muted py-3">No price changes recorded yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($history as $h): ?>
              <tr>
                <td class="small fw-semibold"><?= e((string) $h['product_name']) ?></td>
                <td class="small text-muted"><?= money($h['old_price'] ?? 0) ?></td>
                <td class="small fw-bold text-success"><?= money($h['new_price'] ?? 0) ?></td>
                <td class="small"><?= e((string) ($h['changed_by'] ?? 'seller')) ?></td>
                <td class="small"><?= e((string) ($h['reason'] ?? '—')) ?></td>
                <td class="small text-muted"><?= e((string) $h['created_at']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
