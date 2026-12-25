<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/inventory_helpers.php';
require_admin();

$pdo = db();

$vendorFilter = (int) ($_GET['vendor_id'] ?? 0);
$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'in_stock', 'low_stock', 'out_of_stock', 'expiring_soon'], true)) {
    $statusFilter = 'all';
}
$search = trim((string) ($_GET['q'] ?? ''));

$where = ['1=1'];
$params = [];

if ($vendorFilter > 0) {
    $where[] = 'p.vendor_id = ?';
    $params[] = $vendorFilter;
}
if ($statusFilter === 'in_stock') {
    $where[] = 'p.stock_qty > p.low_stock_threshold';
} elseif ($statusFilter === 'low_stock') {
    $where[] = 'p.stock_qty > 0 AND p.stock_qty <= p.low_stock_threshold';
} elseif ($statusFilter === 'out_of_stock') {
    $where[] = 'p.stock_qty <= 0';
} elseif ($statusFilter === 'expiring_soon') {
    $where[] = 'EXISTS (SELECT 1 FROM inventory_batches b WHERE b.product_id = p.product_id AND b.quantity > 0 AND b.expiry_date IS NOT NULL AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY))';
}
if ($search !== '') {
    $where[] = '(p.name LIKE ? OR p.sku LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}

$sql = 'SELECT p.product_id, p.name, p.sku, p.stock_qty, p.low_stock_threshold, p.reorder_point,
               p.price_npr, p.cost_price_npr, v.business_name AS vendor_name, c.name AS category_name,
               (SELECT COUNT(*) FROM inventory_batches b WHERE b.product_id = p.product_id AND b.quantity > 0 AND b.expiry_date IS NOT NULL AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)) AS expiring_batches
        FROM products p
        LEFT JOIN vendors v ON v.vendor_id = p.vendor_id
        LEFT JOIN categories c ON c.category_id = p.category_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY p.stock_qty ASC, p.product_id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="admin-inventory-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['SKU', 'Product', 'Seller', 'Category', 'Stock', 'Cost Price (NPR)', 'Retail Price (NPR)', 'Stock Value (NPR)', 'Threshold', 'Status']);
    foreach ($rows as $r) {
        $stk = (int) $r['stock_qty'];
        $thresh = max(1, (int) $r['low_stock_threshold']);
        $unitCost = $r['cost_price_npr'] !== null ? (float) $r['cost_price_npr'] : (float) $r['price_npr'];
        $val = max(0, $stk) * $unitCost;
        $status = $stk <= 0 ? 'Out of Stock' : ($stk <= $thresh ? 'Low Stock' : 'In Stock');
        fputcsv($out, [
            $r['sku'],
            $r['name'],
            $r['vendor_name'] ?? 'TRUNK Official',
            $r['category_name'] ?? '',
            $stk,
            $r['cost_price_npr'] !== null ? number_format((float) $r['cost_price_npr'], 2, '.', '') : '',
            number_format((float) $r['price_npr'], 2, '.', ''),
            number_format($val, 2, '.', ''),
            $thresh,
            $status,
        ]);
    }
    fclose($out);
    exit;
}

$vendors = $pdo->query('SELECT vendor_id, business_name FROM vendors ORDER BY business_name ASC')->fetchAll();

$totalSkus = count($rows);
$lowCount = 0;
$outCount = 0;
$totalValue = 0.0;
foreach ($rows as $r) {
    $stk = (int) $r['stock_qty'];
    $thresh = max(1, (int) $r['low_stock_threshold']);
    $unitCost = $r['cost_price_npr'] !== null ? (float) $r['cost_price_npr'] : (float) $r['price_npr'];
    $totalValue += max(0, $stk) * $unitCost;
    if ($stk <= 0) {
        $outCount++;
    } elseif ($stk <= $thresh) {
        $lowCount++;
    }
}

$pageTitle = 'All-Sellers Inventory — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h1 class="h3 fw-bold mb-0">Platform <span class="text-trunk-gradient">Inventory</span></h1>
        <small class="text-muted">All-sellers stock overview, thresholds &amp; CSV export</small>
      </div>
      <a href="inventory.php?<?= http_build_query(['vendor_id' => $vendorFilter, 'status' => $statusFilter, 'q' => $search, 'export' => 'csv']) ?>" class="btn btn-trunk-outline btn-sm">
        <i class="bi bi-download me-1"></i>Export CSV
      </a>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <div class="small text-muted fw-semibold">Filtered SKUs</div>
          <div class="fs-3 fw-bold mt-1" style="color:var(--trunk-blue);"><?= $totalSkus ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <div class="small text-muted fw-semibold">Low Stock</div>
          <div class="fs-3 fw-bold text-warning mt-1"><?= $lowCount ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <div class="small text-muted fw-semibold">Out of Stock</div>
          <div class="fs-3 fw-bold text-danger mt-1"><?= $outCount ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <div class="small text-muted fw-semibold">Total Stock Value</div>
          <div class="fs-4 fw-bold mt-1" style="color:var(--trunk-emerald);"><?= money($totalValue) ?></div>
        </div>
      </div>
    </div>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <form method="get" action="inventory.php" class="row g-2 align-items-end mb-3">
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
          <label class="form-label small fw-semibold mb-1">Stock Status</label>
          <select name="status" class="form-select form-select-sm">
            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All</option>
            <option value="in_stock" <?= $statusFilter === 'in_stock' ? 'selected' : '' ?>>In Stock</option>
            <option value="low_stock" <?= $statusFilter === 'low_stock' ? 'selected' : '' ?>>Low Stock</option>
            <option value="out_of_stock" <?= $statusFilter === 'out_of_stock' ? 'selected' : '' ?>>Out of Stock</option>
            <option value="expiring_soon" <?= $statusFilter === 'expiring_soon' ? 'selected' : '' ?>>Expiring Soon</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold mb-1">Search SKU / Name</label>
          <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search..." class="form-control form-control-sm">
        </div>
        <div class="col-md-2 d-flex gap-2">
          <button type="submit" class="btn btn-trunk btn-sm w-100">Apply</button>
        </div>
      </form>

      <div class="table-responsive">
        <table class="table align-middle small mb-0">
          <thead>
            <tr>
              <th>SKU / Product</th>
              <th>Seller</th>
              <th>Category</th>
              <th>Stock</th>
              <th>Cost</th>
              <th>Value</th>
              <th>Threshold</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="8" class="text-center text-muted py-4">No inventory records match filters.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r):
              $stk = (int) $r['stock_qty'];
              $thresh = max(1, (int) $r['low_stock_threshold']);
              $cost = $r['cost_price_npr'] !== null ? (float) $r['cost_price_npr'] : null;
              $val = max(0, $stk) * ($cost !== null ? $cost : (float) $r['price_npr']);
            ?>
              <tr>
                <td>
                  <div class="fw-bold"><?= e($r['name']) ?></div>
                  <code class="text-muted"><?= e($r['sku']) ?></code>
                </td>
                <td><?= e($r['vendor_name'] ?? 'TRUNK Official') ?></td>
                <td><?= e($r['category_name'] ?? '') ?></td>
                <td class="fw-bold"><?= $stk ?></td>
                <td><?= $cost !== null ? money($cost) : '—' ?></td>
                <td><?= money($val) ?></td>
                <td><?= $thresh ?></td>
                <td>
                  <?php if ($stk <= 0): ?>
                    <span class="badge bg-danger">Out of Stock</span>
                  <?php elseif ($stk <= $thresh): ?>
                    <span class="badge bg-warning text-dark">Low Stock</span>
                  <?php else: ?>
                    <span class="badge bg-success">In Stock</span>
                  <?php endif; ?>
                  <?php if ((int) $r['expiring_batches'] > 0): ?>
                    <span class="badge bg-info text-dark">Expiring</span>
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
