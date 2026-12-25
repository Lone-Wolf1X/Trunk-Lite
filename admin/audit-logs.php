<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();

$actorFilter = in_array($_GET['actor'] ?? '', ['admin', 'seller', 'customer', 'system'], true) ? (string) $_GET['actor'] : '';
$q = trim((string) ($_GET['q'] ?? ''));
$dateFrom = trim((string) ($_GET['from'] ?? ''));
$dateTo = trim((string) ($_GET['to'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;
$offset = ($page - 1) * $perPage;

$where = ['1=1'];
$params = [];
if ($actorFilter !== '') {
    $where[] = 'a.actor_type = ?';
    $params[] = $actorFilter;
}
if ($q !== '') {
    $where[] = '(a.action LIKE ? OR a.details LIKE ? OR a.actor_name LIKE ? OR a.ip_address LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($dateFrom !== '') {
    $where[] = 'DATE(a.created_at) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'DATE(a.created_at) <= ?';
    $params[] = $dateTo;
}
$whereSql = implode(' AND ', $where);

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="trunk-audit-logs-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Actor Type', 'Actor ID', 'Actor Name', 'Action', 'Entity', 'Details', 'IP Address', 'Date']);
    $exp = $pdo->prepare("SELECT a.* FROM audit_logs a WHERE {$whereSql} ORDER BY a.log_id DESC LIMIT 2000");
    $exp->execute($params);
    foreach ($exp->fetchAll() as $r) {
        fputcsv($out, [
            $r['log_id'], $r['actor_type'], $r['actor_id'], $r['actor_name'] ?? '',
            $r['action'], ($r['entity_type'] ?? '') . ($r['entity_id'] ? '#' . $r['entity_id'] : ''),
            $r['details'] ?? '', $r['ip_address'] ?? '', $r['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

$cnt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a WHERE {$whereSql}");
$cnt->execute($params);
$total = (int) $cnt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));

$sql = "SELECT a.*,
               COALESCE(a.actor_name,
                 CASE a.actor_type
                   WHEN 'admin' THEN (SELECT username FROM admins WHERE admin_id = a.actor_id LIMIT 1)
                   WHEN 'seller' THEN (SELECT business_name FROM vendors WHERE vendor_id = a.actor_id LIMIT 1)
                   WHEN 'customer' THEN (SELECT full_name FROM customers WHERE customer_id = a.actor_id LIMIT 1)
                   ELSE 'System'
                 END
               ) AS resolved_actor
        FROM audit_logs a
        WHERE {$whereSql}
        ORDER BY a.log_id DESC
        LIMIT {$perPage} OFFSET {$offset}";
$st = $pdo->prepare($sql);
$st->execute($params);
$logs = $st->fetchAll();

$pageTitle = 'Audit Logs — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Security &amp; Accountability</div>
        <h1 class="h3 fw-bold mb-0">Platform <span class="text-trunk-gradient">Audit Logs</span></h1>
      </div>
      <a href="audit-logs.php?export=csv&amp;actor=<?= urlencode($actorFilter) ?>&amp;q=<?= urlencode($q) ?>&amp;from=<?= urlencode($dateFrom) ?>&amp;to=<?= urlencode($dateTo) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-download me-1"></i>Export CSV
      </a>
    </div>

    <form method="get" action="audit-logs.php" class="bg-white border rounded-4 p-3 mb-4 shadow-sm row g-2 align-items-end">
      <div class="col-md-2">
        <label class="form-label small fw-semibold mb-1">Actor</label>
        <select name="actor" class="form-select form-select-sm rounded-3">
          <option value="">All Actors</option>
          <option value="admin" <?= $actorFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
          <option value="seller" <?= $actorFilter === 'seller' ? 'selected' : '' ?>>Seller</option>
          <option value="customer" <?= $actorFilter === 'customer' ? 'selected' : '' ?>>Customer</option>
          <option value="system" <?= $actorFilter === 'system' ? 'selected' : '' ?>>System</option>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label small fw-semibold mb-1">Search Action / Details / IP</label>
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="e.g. approve_product, vendor #3, IP..." class="form-control form-control-sm rounded-3">
      </div>
      <div class="col-md-2">
        <label class="form-label small fw-semibold mb-1">From</label>
        <input type="date" name="from" value="<?= e($dateFrom) ?>" class="form-control form-control-sm rounded-3">
      </div>
      <div class="col-md-2">
        <label class="form-label small fw-semibold mb-1">To</label>
        <input type="date" name="to" value="<?= e($dateTo) ?>" class="form-control form-control-sm rounded-3">
      </div>
      <div class="col-md-2 d-flex gap-1">
        <button type="submit" class="btn btn-trunk btn-sm flex-fill">Filter</button>
        <a href="audit-logs.php" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>

    <div class="bg-white border rounded-4 p-3 shadow-sm">
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>When (KTM)</th>
              <th>Who</th>
              <th>Action</th>
              <th>Details</th>
              <th>IP</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$logs): ?>
              <tr><td colspan="5" class="text-center text-muted py-4">No audit entries match your filters.</td></tr>
            <?php endif; ?>
            <?php foreach ($logs as $row): ?>
              <?php
                $badgeCls = $row['actor_type'] === 'admin' ? 'bg-primary-subtle text-primary' : ($row['actor_type'] === 'seller' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary');
              ?>
              <tr>
                <td class="small text-nowrap text-muted"><?= e((string) $row['created_at']) ?></td>
                <td class="small">
                  <span class="badge <?= $badgeCls ?> text-uppercase"><?= e((string) $row['actor_type']) ?></span>
                  <span class="fw-semibold ms-1"><?= e((string) ($row['resolved_actor'] ?? ('#' . (int) $row['actor_id']))) ?></span>
                </td>
                <td class="small"><code class="text-dark"><?= e((string) $row['action']) ?></code></td>
                <td class="small text-secondary"><?= e((string) ($row['details'] ?? '—')) ?></td>
                <td class="small text-muted"><?= e((string) ($row['ip_address'] ?? '—')) ?></td>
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
                <a class="page-link" href="audit-logs.php?page=<?= $p ?>&amp;actor=<?= urlencode($actorFilter) ?>&amp;q=<?= urlencode($q) ?>&amp;from=<?= urlencode($dateFrom) ?>&amp;to=<?= urlencode($dateTo) ?>"><?= $p ?></a>
              </li>
            <?php endfor; ?>
          </ul>
        </nav>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
