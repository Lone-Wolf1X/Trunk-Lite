<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$q = trim((string) ($_GET['q'] ?? ''));
$sql = 'SELECT c.*, COUNT(o.order_id) AS order_count, COALESCE(SUM(o.total_npr), 0) AS total_spent
        FROM customers c
        LEFT JOIN orders o ON c.customer_id = o.customer_id
        WHERE c.deleted_at IS NULL';
$params = [];
if ($q !== '') {
    $sql .= ' AND (c.full_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like];
}
$sql .= ' GROUP BY c.customer_id ORDER BY c.customer_id DESC LIMIT 100';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

$pageTitle = 'Customers — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <h1 class="h3 fw-bold mb-0">Registered &amp; Guest <span class="text-trunk-gradient">Customers</span></h1>
      <form method="get" action="customers.php" class="d-flex gap-2">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, email, phone..." class="form-control form-control-sm rounded-pill px-3">
        <button type="submit" class="btn btn-trunk btn-sm">Search</button>
      </form>
    </div>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <div class="table-responsive">
        <table class="table align-middle small mb-0">
          <thead><tr><th>Guest ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Account</th><th>Orders</th><th>Spent</th></tr></thead>
          <tbody>
            <?php foreach ($customers as $c): ?>
              <tr>
                <td><code><?= e(guest_code((int) $c['customer_id'])) ?></code></td>
                <td class="fw-bold"><?= e($c['full_name']) ?></td>
                <td><?= e($c['email'] ?: '-') ?></td>
                <td><?= e($c['phone'] ?: '-') ?></td>
                <td>
                  <?php if (!empty($c['password_hash'])): ?>
                    <span class="badge bg-success">Registered</span>
                  <?php else: ?>
                    <span class="badge bg-light text-dark border">Guest</span>
                  <?php endif; ?>
                </td>
                <td><?= (int) $c['order_count'] ?></td>
                <td class="fw-bold"><?= money($c['total_spent']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
