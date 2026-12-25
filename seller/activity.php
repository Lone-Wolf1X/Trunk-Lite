<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$q = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;
$offset = ($page - 1) * $perPage;

$where = ['a.actor_type = "seller" AND a.actor_id = ?'];
$params = [$vid];
if ($q !== '') {
    $where[] = '(a.action LIKE ? OR a.details LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$whereSql = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a WHERE {$whereSql}");
$cnt->execute($params);
$total = (int) $cnt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));

$st = $pdo->prepare("SELECT a.* FROM audit_logs a WHERE {$whereSql} ORDER BY a.log_id DESC LIMIT {$perPage} OFFSET {$offset}");
$st->execute($params);
$logs = $st->fetchAll();

$pageTitle = 'My Activity — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Seller Audit Trail</div>
        <h1 class="h3 fw-bold mb-0">My <span class="text-trunk-gradient">Activity</span></h1>
      </div>
      <form method="get" action="activity.php" class="d-flex gap-2">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search action or details..." class="form-control form-control-sm rounded-3">
        <button type="submit" class="btn btn-trunk btn-sm">Search</button>
      </form>
    </div>

    <div class="bg-white border rounded-4 p-3 shadow-sm">
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Date &amp; Time</th>
              <th>Action</th>
              <th>Details</th>
              <th>IP Address</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$logs): ?>
              <tr><td colspan="4" class="text-center text-muted py-4">No activity recorded yet for your shop.</td></tr>
            <?php endif; ?>
            <?php foreach ($logs as $r): ?>
              <tr>
                <td class="small text-muted text-nowrap"><?= e((string) $r['created_at']) ?></td>
                <td class="small"><code><?= e((string) $r['action']) ?></code></td>
                <td class="small text-secondary"><?= e((string) ($r['details'] ?? '—')) ?></td>
                <td class="small text-muted"><?= e((string) ($r['ip_address'] ?? '—')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($pages > 1): ?>
        <nav class="mt-3">
          <ul class="pagination pagination-sm mb-0 justify-content-end">
            <?php for ($p = 1; $p <= min($pages, 15); $p++): ?>
              <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                <a class="page-link" href="activity.php?page=<?= $p ?>&amp;q=<?= urlencode($q) ?>"><?= $p ?></a>
              </li>
            <?php endfor; ?>
          </ul>
        </nav>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
