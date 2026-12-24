<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];

$vStmt = $pdo->prepare('SELECT total_earnings, total_settled, pending_balance FROM vendors WHERE vendor_id = ? LIMIT 1');
$vStmt->execute([$vid]);
$vendor = $vStmt->fetch();

$rows = $pdo->prepare(
    'SELECT oi.*, o.order_number, o.order_status, o.created_at
     FROM order_items oi
     JOIN orders o ON oi.order_id = o.order_id
     WHERE oi.vendor_id = ?
     ORDER BY oi.order_item_id DESC'
);
$rows->execute([$vid]);
$items = $rows->fetchAll();

$pageTitle = 'My Earnings — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <h1 class="h3 fw-bold mb-4">My <span class="text-trunk-gradient">Earnings</span></h1>

    <div class="row g-3 mb-4">
      <div class="col-md-4"><div class="bg-white border rounded-4 p-3"><div class="small text-muted">Total Credited Earnings</div><div class="fs-4 fw-bold"><?= money($vendor['total_earnings']) ?></div></div></div>
      <div class="col-md-4"><div class="bg-white border rounded-4 p-3"><div class="small text-muted">Pending Balance</div><div class="fs-4 fw-bold" style="color:var(--trunk-blue);"><?= money($vendor['pending_balance']) ?></div></div></div>
      <div class="col-md-4"><div class="bg-white border rounded-4 p-3"><div class="small text-muted">Total Settled</div><div class="fs-4 fw-bold text-success"><?= money($vendor['total_settled']) ?></div></div></div>
    </div>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <div class="table-responsive">
        <table class="table align-middle small mb-0">
          <thead><tr><th>Order No</th><th>Product</th><th>Qty</th><th>Total</th><th>Commission</th><th>Your Earning</th><th>Status</th><th>Settled?</th></tr></thead>
          <tbody>
            <?php if (!$items): ?>
              <tr><td colspan="8" class="text-center text-muted py-4">No earnings recorded yet.</td></tr>
            <?php else: ?>
              <?php foreach ($items as $it): ?>
                <tr>
                  <td class="fw-bold"><?= e($it['order_number']) ?></td>
                  <td><?= e($it['product_name']) ?></td>
                  <td><?= (int) $it['quantity'] ?></td>
                  <td><?= money($it['line_total_npr']) ?></td>
                  <td class="text-danger">-<?= money($it['commission_npr']) ?></td>
                  <td class="fw-bold text-success"><?= money($it['seller_earning_npr']) ?></td>
                  <td><span class="badge bg-light text-dark border"><?= e($it['order_status']) ?></span></td>
                  <td><?= (int) $it['is_settled'] === 1 ? '<span class="badge bg-success">Settled</span>' : ((int) $it['earnings_credited'] === 1 ? '<span class="badge bg-warning text-dark">Pending Payout</span>' : '<span class="badge bg-secondary">On Delivery</span>') ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
