<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_seller') {
        $biz = trim((string) ($_POST['business_name'] ?? ''));
        $owner = trim((string) ($_POST['owner_name'] ?? ''));
        $phone = preg_replace('/\s+/', '', trim((string) ($_POST['phone'] ?? '')));
        $pan = trim((string) ($_POST['pan_no'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $pass = (string) ($_POST['password'] ?? '');
        $catIds = $_POST['categories'] ?? [];
        $maxProds = max(1, (int) ($_POST['max_products'] ?? 20));

        if ($biz === '' || $owner === '' || $phone === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
            flash('error', 'Business name, owner, phone, valid email, and password (6+ chars) are required.');
            redirect('sellers.php');
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO vendors (business_name, owner_name, phone, pan_no, status, kyc_status) VALUES (?, ?, ?, ?, "approved", "verified")')
                ->execute([$biz, $owner, $phone, $pan !== '' ? $pan : null]);
            $vid = (int) $pdo->lastInsertId();

            $pdo->prepare('INSERT INTO vendor_users (vendor_id, email, password_hash) VALUES (?, ?, ?)')
                ->execute([$vid, $email, password_hash($pass, PASSWORD_DEFAULT)]);

            if (is_array($catIds)) {
                $insCat = $pdo->prepare('INSERT IGNORE INTO vendor_categories (vendor_id, category_id, max_products) VALUES (?, ?, ?)');
                foreach ($catIds as $cid) {
                    $insCat->execute([$vid, (int) $cid, $maxProds]);
                }
            }
            log_audit('admin', $adminId, 'seller_created', "Onboarded seller {$biz} (#{$vid})");
            $pdo->commit();
            flash('success', "Seller '{$biz}' onboarded and approved.");
        } catch (PDOException $e) {
            $pdo->rollBack();
            flash('error', 'Could not create seller (email may already exist).');
        }
        redirect('sellers.php');
    }

    if ($action === 'set_status') {
        $vid = (int) ($_POST['vendor_id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['pending', 'approved', 'suspended'], true) ? $_POST['status'] : 'pending';
        $pdo->prepare('UPDATE vendors SET status = ? WHERE vendor_id = ?')->execute([$status, $vid]);
        log_audit('admin', $adminId, 'seller_status', "Vendor #{$vid} -> {$status}");
        flash('success', "Seller status updated to {$status}.");
        redirect('sellers.php');
    }
}

$filter = (string) ($_GET['filter'] ?? 'all');
$q = trim((string) ($_GET['q'] ?? ''));
$sql = 'SELECT v.*, vu.email FROM vendors v LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id WHERE 1=1';
$params = [];
if (in_array($filter, ['pending', 'approved', 'suspended'], true)) {
    $sql .= ' AND v.status = ?';
    $params[] = $filter;
} elseif ($filter === 'kyc_pending') {
    $sql .= ' AND v.kyc_status = "pending"';
}
if ($q !== '') {
    $sql .= ' AND (v.business_name LIKE ? OR v.owner_name LIKE ? OR vu.email LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY v.vendor_id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sellers = $stmt->fetchAll();

$allCategories = $pdo->query('SELECT category_id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC')->fetchAll();

$pageTitle = 'Sellers Management — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Multi-Vendor</div>
        <h1 class="h3 fw-bold mb-0">Sellers &amp; <span class="text-trunk-gradient">Onboarding</span></h1>
      </div>
      <form method="get" action="sellers.php" class="d-flex gap-2">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search shop, owner, email..." class="form-control form-control-sm rounded-pill px-3">
        <button type="submit" class="btn btn-trunk btn-sm">Search</button>
      </form>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-4">
      <?php foreach (['all' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'suspended' => 'Suspended', 'kyc_pending' => 'KYC Pending'] as $fk => $fl): ?>
        <a href="sellers.php?filter=<?= e($fk) ?>" class="btn btn-sm rounded-pill <?= $filter === $fk ? 'btn-trunk' : 'btn-trunk-outline' ?>"><?= e($fl) ?></a>
      <?php endforeach; ?>
    </div>

    <div class="row g-4">
      <div class="col-lg-4">
        <form method="post" action="sellers.php" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create_seller">
          <h2 class="h5 fw-bold mb-3">Onboard New Seller</h2>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Shop / Business Name *</label>
            <input type="text" name="business_name" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Owner Name *</label>
              <input type="text" name="owner_name" class="form-control form-control-sm rounded-3" required>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Phone *</label>
              <input type="tel" name="phone" class="form-control form-control-sm rounded-3" required>
            </div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">PAN No.</label>
              <input type="text" name="pan_no" class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Max Products / Cat</label>
              <input type="number" name="max_products" value="25" min="1" class="form-control form-control-sm rounded-3">
            </div>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Login Email *</label>
            <input type="email" name="email" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Login Password *</label>
            <input type="password" name="password" minlength="6" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Allowed Categories</label>
            <div class="border rounded-3 p-2" style="max-height:130px;overflow-y:auto;">
              <?php foreach ($allCategories as $c): ?>
                <label class="form-check small">
                  <input type="checkbox" name="categories[]" value="<?= (int) $c['category_id'] ?>" class="form-check-input">
                  <span><?= e($c['name']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
          <button type="submit" class="btn btn-trunk w-100">Onboard &amp; Approve Seller</button>
        </form>
      </div>

      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
          <div class="table-responsive">
            <table class="table align-middle mb-0 small">
              <thead>
                <tr>
                  <th>Shop / Owner</th>
                  <th>Status &amp; KYC</th>
                  <th>Pending Balance</th>
                  <th>Total Settled</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($sellers as $s): ?>
                  <tr>
                    <td>
                      <div class="fw-bold"><?= e($s['business_name']) ?></div>
                      <div class="text-muted"><?= e($s['owner_name']) ?> &middot; <?= e($s['phone']) ?></div>
                      <div class="text-muted" style="font-size:.75rem;"><?= e($s['email'] ?? '') ?></div>
                    </td>
                    <td>
                      <span class="badge <?= $s['status'] === 'approved' ? 'bg-success' : ($s['status'] === 'suspended' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= e($s['status']) ?></span>
                      <span class="badge bg-light text-dark border">KYC: <?= e($s['kyc_status']) ?></span>
                    </td>
                    <td class="fw-bold" style="color:var(--trunk-emerald);"><?= money($s['pending_balance']) ?></td>
                    <td><?= money($s['total_settled']) ?></td>
                    <td>
                      <div class="d-flex gap-1 flex-wrap">
                        <a href="seller-view.php?id=<?= (int) $s['vendor_id'] ?>" class="btn btn-trunk-outline btn-sm py-0 px-2">View</a>
                        <?php if ($s['status'] !== 'approved'): ?>
                          <form method="post" action="sellers.php" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="set_status">
                            <input type="hidden" name="vendor_id" value="<?= (int) $s['vendor_id'] ?>">
                            <input type="hidden" name="status" value="approved">
                            <button type="submit" class="btn btn-success btn-sm py-0 px-2 rounded-pill">Approve</button>
                          </form>
                        <?php endif; ?>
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
