<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/pricing_helpers.php';
require_admin();

$pdo = db();
$ruleTypes = ['category_discount', 'bulk_discount', 'season_discount', 'first_order', 'loyalty'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $ruleType = (string) ($_POST['rule_type'] ?? 'category_discount');
        if (!in_array($ruleType, $ruleTypes, true)) {
            $ruleType = 'category_discount';
        }
        $catId = !empty($_POST['category_id']) ? (int) $_POST['category_id'] : null;
        $discountPct = max(0.0, min(99.0, (float) ($_POST['discount_pct'] ?? 0)));
        $minQty = max(1, (int) ($_POST['min_qty'] ?? 1));
        $maxQty = !empty($_POST['max_qty']) ? max($minQty, (int) $_POST['max_qty']) : null;
        $startAt = trim((string) ($_POST['start_at'] ?? ''));
        $endAt = trim((string) ($_POST['end_at'] ?? ''));
        $startSql = $startAt !== '' ? str_replace('T', ' ', $startAt) : null;
        $endSql = $endAt !== '' ? str_replace('T', ' ', $endAt) : null;
        $priority = (int) ($_POST['priority'] ?? 10);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '' || $discountPct <= 0) {
            flash('error', 'Rule name and positive discount % are required.');
            redirect('pricing-rules.php');
        }

        if ($id > 0) {
            $pdo->prepare(
                'UPDATE pricing_rules
                 SET name = ?, rule_type = ?, category_id = ?, discount_pct = ?, min_qty = ?, max_qty = ?, start_at = ?, end_at = ?, priority = ?, is_active = ?
                 WHERE id = ?'
            )->execute([$name, $ruleType, $catId, $discountPct, $minQty, $maxQty, $startSql, $endSql, $priority, $isActive, $id]);
            flash('success', 'Pricing rule updated.');
        } else {
            $pdo->prepare(
                'INSERT INTO pricing_rules (name, rule_type, category_id, discount_pct, min_qty, max_qty, start_at, end_at, priority, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$name, $ruleType, $catId, $discountPct, $minQty, $maxQty, $startSql, $endSql, $priority, $isActive]);
            flash('success', 'Pricing rule created.');
        }
        redirect('pricing-rules.php');
    }

    if ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('UPDATE pricing_rules SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
            flash('success', 'Rule status toggled.');
        }
        redirect('pricing-rules.php');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('DELETE FROM pricing_rules WHERE id = ?')->execute([$id]);
            flash('success', 'Pricing rule deleted.');
        }
        redirect('pricing-rules.php');
    }
}

$editRule = null;
if (!empty($_GET['edit'])) {
    $eStmt = $pdo->prepare('SELECT * FROM pricing_rules WHERE id = ? LIMIT 1');
    $eStmt->execute([(int) $_GET['edit']]);
    $editRule = $eStmt->fetch() ?: null;
}

$categories = $pdo->query('SELECT category_id, name FROM categories WHERE is_active = 1 ORDER BY name ASC')->fetchAll();
$rules = $pdo->query(
    'SELECT pr.*, c.name AS category_name
     FROM pricing_rules pr
     LEFT JOIN categories c ON c.category_id = pr.category_id
     ORDER BY pr.is_active DESC, pr.priority ASC, pr.id DESC'
)->fetchAll();

$pageTitle = 'Dynamic Pricing Rules — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h1 class="h3 fw-bold mb-0">Dynamic <span class="text-trunk-gradient">Pricing Rules</span></h1>
        <small class="text-muted">Automated category, bulk, seasonal, first-order &amp; loyalty discounts</small>
      </div>
      <a href="pricing-overview.php" class="btn btn-trunk-outline btn-sm"><i class="bi bi-table me-1"></i>Pricing Overview</a>
    </div>

    <div class="row g-4">
      <div class="col-lg-4">
        <form method="post" action="pricing-rules.php" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= (int) ($editRule['id'] ?? 0) ?>">
          <h2 class="h5 fw-bold mb-3"><?= $editRule ? 'Edit Rule' : 'Create Pricing Rule' ?></h2>

          <div class="mb-2">
            <label class="form-label small fw-semibold">Rule Name *</label>
            <input type="text" name="name" value="<?= e($editRule['name'] ?? '') ?>" placeholder="e.g. Bulk 10+ 8% Off" class="form-control form-control-sm" required>
          </div>

          <div class="row g-2 mb-2">
            <div class="col-7">
              <label class="form-label small fw-semibold">Rule Type *</label>
              <select name="rule_type" class="form-select form-select-sm" required>
                <?php foreach ($ruleTypes as $rt): ?>
                  <option value="<?= e($rt) ?>" <?= ($editRule['rule_type'] ?? '') === $rt ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $rt))) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-5">
              <label class="form-label small fw-semibold">Discount % *</label>
              <input type="number" step="0.01" min="0.1" max="99" name="discount_pct" value="<?= e((string) ($editRule['discount_pct'] ?? '5')) ?>" class="form-control form-control-sm" required>
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold">Category (Optional)</label>
            <select name="category_id" class="form-select form-select-sm">
              <option value="">All Categories</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['category_id'] ?>" <?= (int) ($editRule['category_id'] ?? 0) === (int) $c['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="row g-2 mb-2">
            <div class="col-4">
              <label class="form-label small fw-semibold">Min Qty</label>
              <input type="number" min="1" name="min_qty" value="<?= (int) ($editRule['min_qty'] ?? 1) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-4">
              <label class="form-label small fw-semibold">Max Qty</label>
              <input type="number" min="1" name="max_qty" value="<?= e((string) ($editRule['max_qty'] ?? '')) ?>" placeholder="Any" class="form-control form-control-sm">
            </div>
            <div class="col-4">
              <label class="form-label small fw-semibold">Priority</label>
              <input type="number" name="priority" value="<?= (int) ($editRule['priority'] ?? 10) ?>" class="form-control form-control-sm">
            </div>
          </div>

          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Start At</label>
              <input type="datetime-local" name="start_at" value="<?= !empty($editRule['start_at']) ? e(str_replace(' ', 'T', substr((string) $editRule['start_at'], 0, 16))) : '' ?>" class="form-control form-control-sm">
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">End At</label>
              <input type="datetime-local" name="end_at" value="<?= !empty($editRule['end_at']) ? e(str_replace(' ', 'T', substr((string) $editRule['end_at'], 0, 16))) : '' ?>" class="form-control form-control-sm">
            </div>
          </div>

          <div class="form-check mb-3">
            <input type="checkbox" name="is_active" value="1" id="ruleActive" class="form-check-input" <?= !isset($editRule) || !empty($editRule['is_active']) ? 'checked' : '' ?>>
            <label for="ruleActive" class="form-check-label small fw-semibold">Active</label>
          </div>

          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-trunk btn-sm flex-grow-1"><?= $editRule ? 'Update Rule' : 'Save Rule' ?></button>
            <?php if ($editRule): ?>
              <a href="pricing-rules.php" class="btn btn-light btn-sm">Cancel</a>
            <?php endif; ?>
          </div>
        </form>
      </div>

      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
          <div class="table-responsive">
            <table class="table align-middle small mb-0">
              <thead>
                <tr>
                  <th>Rule</th>
                  <th>Type</th>
                  <th>Category</th>
                  <th>Discount</th>
                  <th>Qty Range</th>
                  <th>Priority</th>
                  <th>Status</th>
                  <th class="text-end">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php if (!$rules): ?>
                  <tr><td colspan="8" class="text-center text-muted py-4">No pricing rules configured yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($rules as $r): ?>
                  <tr>
                    <td>
                      <div class="fw-bold"><?= e($r['name']) ?></div>
                      <?php if (!empty($r['start_at']) || !empty($r['end_at'])): ?>
                        <small class="text-muted"><?= e($r['start_at'] ?? 'Now') ?> &rarr; <?= e($r['end_at'] ?? 'Forever') ?></small>
                      <?php endif; ?>
                    </td>
                    <td><span class="badge bg-light text-dark border"><?= e(ucwords(str_replace('_', ' ', $r['rule_type']))) ?></span></td>
                    <td><?= e($r['category_name'] ?? 'All') ?></td>
                    <td class="fw-bold text-success"><?= number_format((float) $r['discount_pct'], 2) ?>%</td>
                    <td><?= (int) $r['min_qty'] ?> &ndash; <?= $r['max_qty'] !== null ? (int) $r['max_qty'] : '&infin;' ?></td>
                    <td><?= (int) $r['priority'] ?></td>
                    <td>
                      <?php if ((int) $r['is_active'] === 1): ?>
                        <span class="badge bg-success">Active</span>
                      <?php else: ?>
                        <span class="badge bg-secondary">Inactive</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-end">
                      <div class="d-inline-flex gap-1">
                        <a href="pricing-rules.php?edit=<?= (int) $r['id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-2">Edit</a>
                        <form method="post" action="pricing-rules.php" class="d-inline m-0">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="toggle">
                          <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                          <button type="submit" class="btn btn-outline-secondary btn-sm py-0 px-2">Toggle</button>
                        </form>
                        <form method="post" action="pricing-rules.php" class="d-inline m-0" onsubmit="return confirm('Delete this rule?');">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete">
                          <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                          <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="bi bi-trash"></i></button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
