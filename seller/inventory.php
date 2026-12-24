<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pid = (int) ($_POST['product_id'] ?? 0);
    $qtyAdd = (int) ($_POST['qty_change'] ?? 0);
    $reason = trim((string) ($_POST['reason'] ?? 'Quick restock'));

    if ($pid > 0 && $qtyAdd !== 0) {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT stock_qty, name FROM products WHERE product_id = ? AND vendor_id = ? FOR UPDATE');
        $st->execute([$pid, $vid]);
        $prod = $st->fetch();
        if ($prod) {
            $before = (int) $prod['stock_qty'];
            $after = max(0, $before + $qtyAdd);
            $type = $qtyAdd > 0 ? 'restock' : 'manual_adjust';
            $pdo->prepare('UPDATE products SET stock_qty = ? WHERE product_id = ? AND vendor_id = ?')->execute([$after, $pid, $vid]);
            $pdo->prepare('INSERT INTO inventory_logs (product_id, vendor_id, change_type, quantity_before, quantity_change, quantity_after, reason, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$pid, $vid, $type, $before, $after - $before, $after, $reason, (int) $_SESSION['vendor_user_id']]);
            flash('success', "Stock updated for {$prod['name']}: {$before} -> {$after}.");
        }
        $pdo->commit();
    }
    redirect('inventory.php');
}

$prods = $pdo->prepare('SELECT product_id, name, sku, stock_qty FROM products WHERE vendor_id = ? ORDER BY stock_qty ASC');
$prods->execute([$vid]);
$products = $prods->fetchAll();

$logsStmt = $pdo->prepare(
    'SELECT il.*, p.name AS product_name, p.sku
     FROM inventory_logs il
     JOIN products p ON il.product_id = p.product_id
     WHERE il.vendor_id = ?
     ORDER BY il.log_id DESC LIMIT 30'
);
$logsStmt->execute([$vid]);
$logs = $logsStmt->fetchAll();

$pageTitle = 'Inventory Management — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <h1 class="h3 fw-bold mb-4">Inventory <span class="text-trunk-gradient">Management</span></h1>

    <div class="row g-4">
      <div class="col-lg-7">
        <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3">Stock Levels</h2>
          <div class="table-responsive">
            <table class="table align-middle small mb-0">
              <thead><tr><th>Product</th><th>Stock</th><th>Status</th><th>Quick Restock / Adjust</th></tr></thead>
              <tbody>
                <?php foreach ($products as $p): $stk = (int) $p['stock_qty']; ?>
                  <tr>
                    <td><div class="fw-bold"><?= e($p['name']) ?></div><code class="text-muted"><?= e($p['sku']) ?></code></td>
                    <td class="fw-bold"><?= $stk ?></td>
                    <td>
                      <?php if ($stk === 0): ?><span class="badge bg-danger">Out of Stock</span>
                      <?php elseif ($stk < 5): ?><span class="badge bg-warning text-dark">Low Stock</span>
                      <?php else: ?><span class="badge bg-success">In Stock</span><?php endif; ?>
                    </td>
                    <td>
                      <form method="post" action="inventory.php" class="d-flex gap-1 m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                        <input type="number" name="qty_change" placeholder="+10" class="form-control form-control-sm" style="width:74px;" required>
                        <input type="text" name="reason" placeholder="Reason" class="form-control form-control-sm" style="width:110px;">
                        <button type="submit" class="btn btn-trunk-outline btn-sm py-0 px-2">Apply</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="col-lg-5">
        <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3">Recent Inventory Logs</h2>
          <?php if (!$logs): ?>
            <p class="small text-muted mb-0">No stock changes logged yet.</p>
          <?php else: ?>
            <ul class="list-unstyled small d-grid gap-2 mb-0">
              <?php foreach ($logs as $lg): ?>
                <li class="border-bottom pb-2">
                  <div class="fw-semibold"><?= e($lg['product_name']) ?> (<?= $lg['quantity_change'] >= 0 ? '+' : '' ?><?= (int) $lg['quantity_change'] ?>)</div>
                  <div class="text-muted"><?= (int) $lg['quantity_before'] ?> &rarr; <?= (int) $lg['quantity_after'] ?> &middot; <?= e($lg['reason'] ?? $lg['change_type']) ?></div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
