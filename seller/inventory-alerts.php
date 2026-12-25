<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/inventory_helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'resolve') {
        $alertId = (int) ($_POST['alert_id'] ?? 0);
        if ($alertId > 0) {
            $pdo->prepare('UPDATE inventory_alerts SET resolved_at = NOW() WHERE id = ? AND vendor_id = ? AND resolved_at IS NULL')
                ->execute([$alertId, $vid]);
            flash('success', 'Alert marked as resolved.');
        }
    } elseif ($action === 'resolve_all') {
        $pdo->prepare('UPDATE inventory_alerts SET resolved_at = NOW() WHERE vendor_id = ? AND resolved_at IS NULL')
            ->execute([$vid]);
        flash('success', 'All open alerts marked as resolved.');
    }
    redirect('inventory-alerts.php');
}

$status = (string) ($_GET['status'] ?? 'open');
if (!in_array($status, ['open', 'resolved', 'all'], true)) {
    $status = 'open';
}
$typeFilter = (string) ($_GET['type'] ?? '');
if (!in_array($typeFilter, ['', 'low_stock', 'out_of_stock', 'expiry_soon'], true)) {
    $typeFilter = '';
}

$where = ['ia.vendor_id = ?'];
$params = [$vid];
if ($status === 'open') {
    $where[] = 'ia.resolved_at IS NULL';
} elseif ($status === 'resolved') {
    $where[] = 'ia.resolved_at IS NOT NULL';
}
if ($typeFilter !== '') {
    $where[] = 'ia.alert_type = ?';
    $params[] = $typeFilter;
}

$sql = 'SELECT ia.*, p.name AS product_name, p.sku, p.stock_qty, p.low_stock_threshold
        FROM inventory_alerts ia
        JOIN products p ON p.product_id = ia.product_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY ia.resolved_at IS NULL DESC, ia.triggered_at DESC
        LIMIT 200';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$alerts = $stmt->fetchAll();

$pageTitle = 'Inventory Alerts — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h1 class="h3 fw-bold mb-0">Inventory <span class="text-trunk-gradient">Alerts</span></h1>
        <small class="text-muted">Low stock, out-of-stock, and expiring batch notifications</small>
      </div>
      <div class="d-flex gap-2">
        <a href="inventory.php" class="btn btn-trunk-outline btn-sm"><i class="bi bi-arrow-left me-1"></i>Back to Inventory</a>
        <?php if ($status === 'open' && $alerts): ?>
          <form method="post" action="inventory-alerts.php" class="m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="resolve_all">
            <button type="submit" class="btn btn-trunk btn-sm">Resolve All Open</button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <ul class="nav nav-pills small gap-1">
          <li class="nav-item"><a class="nav-link <?= $status === 'open' ? 'active' : 'text-dark' ?>" href="inventory-alerts.php?status=open&type=<?= e($typeFilter) ?>">Open</a></li>
          <li class="nav-item"><a class="nav-link <?= $status === 'resolved' ? 'active' : 'text-dark' ?>" href="inventory-alerts.php?status=resolved&type=<?= e($typeFilter) ?>">Resolved</a></li>
          <li class="nav-item"><a class="nav-link <?= $status === 'all' ? 'active' : 'text-dark' ?>" href="inventory-alerts.php?status=all&type=<?= e($typeFilter) ?>">All</a></li>
        </ul>
        <form method="get" action="inventory-alerts.php" class="d-flex gap-2">
          <input type="hidden" name="status" value="<?= e($status) ?>">
          <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All Alert Types</option>
            <option value="out_of_stock" <?= $typeFilter === 'out_of_stock' ? 'selected' : '' ?>>Out of Stock</option>
            <option value="low_stock" <?= $typeFilter === 'low_stock' ? 'selected' : '' ?>>Low Stock</option>
            <option value="expiry_soon" <?= $typeFilter === 'expiry_soon' ? 'selected' : '' ?>>Expiring Soon</option>
          </select>
        </form>
      </div>

      <div class="table-responsive">
        <table class="table align-middle small mb-0">
          <thead>
            <tr>
              <th>Product</th>
              <th>Alert Type</th>
              <th>Current Stock</th>
              <th>Threshold</th>
              <th>Triggered</th>
              <th>Status</th>
              <th class="text-end">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$alerts): ?>
              <tr><td colspan="7" class="text-center text-muted py-4">No alerts found.</td></tr>
            <?php endif; ?>
            <?php foreach ($alerts as $a): ?>
              <tr>
                <td>
                  <div class="fw-bold"><?= e($a['product_name']) ?></div>
                  <code class="text-muted"><?= e($a['sku']) ?></code>
                </td>
                <td>
                  <?php if ($a['alert_type'] === 'out_of_stock'): ?>
                    <span class="badge bg-danger">Out of Stock</span>
                  <?php elseif ($a['alert_type'] === 'low_stock'): ?>
                    <span class="badge bg-warning text-dark">Low Stock</span>
                  <?php else: ?>
                    <span class="badge bg-info text-dark">Expiring Soon</span>
                  <?php endif; ?>
                </td>
                <td class="fw-bold"><?= (int) $a['stock_qty'] ?></td>
                <td><?= (int) $a['threshold'] ?></td>
                <td><?= e($a['triggered_at']) ?></td>
                <td>
                  <?php if ($a['resolved_at'] === null): ?>
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Open</span>
                  <?php else: ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">Resolved <?= e($a['resolved_at']) ?></span>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <?php if ($a['resolved_at'] === null): ?>
                    <form method="post" action="inventory-alerts.php" class="d-inline m-0">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="resolve">
                      <input type="hidden" name="alert_id" value="<?= (int) $a['id'] ?>">
                      <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2">Resolve</button>
                    </form>
                  <?php else: ?>
                    <span class="text-muted">—</span>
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
