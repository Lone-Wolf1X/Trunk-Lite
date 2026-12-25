<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/product_helpers.php';
require_admin();

$pdo = db();

$vendorFilter = (int) ($_GET['vendor_id'] ?? 0);
$pricingType = (string) ($_GET['pricing_type'] ?? '');
if (!in_array($pricingType, ['', 'fixed', 'tiered', 'dynamic'], true)) {
    $pricingType = '';
}
$search = trim((string) ($_GET['q'] ?? ''));

$where = ['1=1'];
$params = [];
if ($vendorFilter > 0) {
    $where[] = 'p.vendor_id = ?';
    $params[] = $vendorFilter;
}
if ($pricingType !== '') {
    $where[] = 'p.pricing_type = ?';
    $params[] = $pricingType;
}
if ($search !== '') {
    $where[] = '(p.name LIKE ? OR p.sku LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}

$sql = 'SELECT p.*, v.business_name AS vendor_name, c.name AS category_name,
               (SELECT COUNT(*) FROM pricing_tiers pt WHERE pt.product_id = p.product_id) AS tier_count
        FROM products p
        LEFT JOIN vendors v ON v.vendor_id = p.vendor_id
        LEFT JOIN categories c ON c.category_id = p.category_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY p.product_id DESC
        LIMIT 500';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pricing-overview-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['SKU', 'Product', 'Seller', 'Category', 'Pricing Type', 'Base Price (NPR)', 'MRP (NPR)', 'Offer Price (NPR)', 'Min Floor (NPR)', 'Effective Price Qty 1 (NPR)', 'Tiers']);
    foreach ($products as $p) {
        attach_campaign_deal($p);
        $eff = get_effective_price($pdo, $p, 1, null);
        fputcsv($out, [
            $p['sku'],
            $p['name'],
            $p['vendor_name'] ?? 'TRUNK Official',
            $p['category_name'] ?? '',
            $p['pricing_type'] ?? 'fixed',
            number_format((float) $p['price_npr'], 2, '.', ''),
            $p['mrp_npr'] !== null ? number_format((float) $p['mrp_npr'], 2, '.', '') : '',
            $p['offer_price_npr'] !== null ? number_format((float) $p['offer_price_npr'], 2, '.', '') : '',
            $p['min_price_npr'] !== null ? number_format((float) $p['min_price_npr'], 2, '.', '') : '',
            number_format($eff, 2, '.', ''),
            (int) $p['tier_count'],
        ]);
    }
    fclose($out);
    exit;
}

$vendors = $pdo->query('SELECT vendor_id, business_name FROM vendors ORDER BY business_name ASC')->fetchAll();

$pageTitle = 'Pricing Overview — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h1 class="h3 fw-bold mb-0">Pricing <span class="text-trunk-gradient">Overview</span></h1>
        <small class="text-muted">All products effective pricing, tiers, floors &amp; active rule impact</small>
      </div>
      <div class="d-flex gap-2">
        <a href="pricing-rules.php" class="btn btn-trunk btn-sm"><i class="bi bi-sliders me-1"></i>Pricing Rules</a>
        <a href="pricing-overview.php?<?= http_build_query(['vendor_id' => $vendorFilter, 'pricing_type' => $pricingType, 'q' => $search, 'export' => 'csv']) ?>" class="btn btn-trunk-outline btn-sm">
          <i class="bi bi-download me-1"></i>Export CSV
        </a>
      </div>
    </div>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <form method="get" action="pricing-overview.php" class="row g-2 align-items-end mb-3">
        <div class="col-md-3">
          <label class="form-label small fw-semibold mb-1">Seller</label>
          <select name="vendor_id" class="form-select form-select-sm">
            <option value="0">All Sellers</option>
            <?php foreach ($vendors as $v): ?>
              <option value="<?= (int) $v['vendor_id'] ?>" <?= $vendorFilter === (int) $v['vendor_id'] ? 'selected' : '' ?>><?= e($v['business_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold mb-1">Pricing Type</label>
          <select name="pricing_type" class="form-select form-select-sm">
            <option value="">All Types</option>
            <option value="fixed" <?= $pricingType === 'fixed' ? 'selected' : '' ?>>Fixed</option>
            <option value="tiered" <?= $pricingType === 'tiered' ? 'selected' : '' ?>>Tiered</option>
            <option value="dynamic" <?= $pricingType === 'dynamic' ? 'selected' : '' ?>>Dynamic</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold mb-1">Search SKU / Name</label>
          <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search..." class="form-control form-control-sm">
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-trunk btn-sm w-100">Filter</button>
        </div>
      </form>

      <div class="table-responsive">
        <table class="table align-middle small mb-0">
          <thead>
            <tr>
              <th>Product</th>
              <th>Seller</th>
              <th>Type</th>
              <th>Base Price</th>
              <th>MRP</th>
              <th>Offer</th>
              <th>Min Floor</th>
              <th>Effective (1x)</th>
              <th>Tiers</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$products): ?>
              <tr><td colspan="9" class="text-center text-muted py-4">No products found.</td></tr>
            <?php endif; ?>
            <?php foreach ($products as $p):
              attach_campaign_deal($p);
              $eff = get_effective_price($pdo, $p, 1, null);
            ?>
              <tr>
                <td>
                  <div class="fw-bold"><?= e($p['name']) ?></div>
                  <code class="text-muted"><?= e($p['sku']) ?></code>
                </td>
                <td><?= e($p['vendor_name'] ?? 'TRUNK Official') ?></td>
                <td><span class="badge bg-light text-dark border text-uppercase"><?= e($p['pricing_type'] ?? 'fixed') ?></span></td>
                <td><?= money($p['price_npr']) ?></td>
                <td><?= $p['mrp_npr'] !== null ? money($p['mrp_npr']) : '—' ?></td>
                <td><?= $p['offer_price_npr'] !== null ? money($p['offer_price_npr']) : '—' ?></td>
                <td><?= $p['min_price_npr'] !== null ? money($p['min_price_npr']) : '—' ?></td>
                <td class="fw-bold" style="color:var(--trunk-blue);"><?= money($eff) ?></td>
                <td>
                  <?php if ((int) $p['tier_count'] > 0): ?>
                    <span class="badge bg-info text-dark"><?= (int) $p['tier_count'] ?> tiers</span>
                  <?php else: ?>
                    <span class="text-muted">0</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
