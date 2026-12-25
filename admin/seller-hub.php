<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="trunk-sellers-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Shop Name', 'Owner', 'Email', 'Phone', 'Business Type', 'Source', 'Introducer Name', 'Agent ID', 'Status', 'KYC Status', 'Pending Balance', 'Total Settled', 'Total Earnings', 'Created']);
    $expStmt = $pdo->query('SELECT v.*, vu.email FROM vendors v LEFT JOIN vendor_users vu ON vu.vendor_id = v.vendor_id ORDER BY v.vendor_id DESC');
    foreach ($expStmt->fetchAll() as $r) {
        fputcsv($out, [
            $r['vendor_id'], $r['business_name'], $r['owner_name'], $r['email'] ?? '', $r['phone'],
            $r['business_type'] ?? 'individual', $r['onboarding_source'] ?? 'self',
            $r['introducer_name'] ?? '', $r['introducer_agent_id'] ?? '',
            $r['status'], $r['kyc_status'],
            $r['pending_balance'], $r['total_settled'], $r['total_earnings'], $r['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

// KPIs
$kpi = [
    'total' => (int) $pdo->query('SELECT COUNT(*) FROM vendors')->fetchColumn(),
    'approved' => (int) $pdo->query('SELECT COUNT(*) FROM vendors WHERE status = "approved"')->fetchColumn(),
    'pending' => (int) $pdo->query('SELECT COUNT(*) FROM vendors WHERE status = "pending"')->fetchColumn(),
    'suspended' => (int) $pdo->query('SELECT COUNT(*) FROM vendors WHERE status = "suspended"')->fetchColumn(),
    'kyc_pending' => (int) $pdo->query('SELECT COUNT(*) FROM vendors WHERE kyc_status = "pending"')->fetchColumn(),
    'seller_products' => (int) $pdo->query('SELECT COUNT(*) FROM products WHERE vendor_id IS NOT NULL')->fetchColumn(),
    'pending_settlements' => (float) $pdo->query('SELECT COALESCE(SUM(pending_balance), 0) FROM vendors')->fetchColumn(),
];

// Charts data
$signupRows = $pdo->query(
    'SELECT DATE_FORMAT(created_at, "%Y-%m") AS ym, COUNT(*) AS cnt
     FROM vendors
     WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     GROUP BY DATE_FORMAT(created_at, "%Y-%m")
     ORDER BY ym ASC'
)->fetchAll();

// Recent seller-related audit activity
$recentLogs = $pdo->query(
    'SELECT actor_type, actor_id, action, details, created_at
     FROM audit_logs
     WHERE actor_type = "seller" OR action LIKE "%seller%" OR action LIKE "%kyc%" OR action LIKE "%categor%" OR action LIKE "%verify_docs%"
     ORDER BY log_id DESC LIMIT 6'
)->fetchAll();

// Preload categories per vendor
$vcRows = $pdo->query(
    'SELECT vc.vendor_id, vc.category_id, vc.max_products, vc.allowed_type, c.name
     FROM vendor_categories vc
     JOIN categories c ON vc.category_id = c.category_id
     ORDER BY c.name ASC'
)->fetchAll();
$catsByVendor = [];
foreach ($vcRows as $vc) {
    $catsByVendor[(int) $vc['vendor_id']][] = $vc;
}

// Preload document counts per vendor
$docCountRows = $pdo->query('SELECT vendor_id, COUNT(*) AS cnt FROM seller_documents GROUP BY vendor_id')->fetchAll();
$docCounts = [];
foreach ($docCountRows as $dc) {
    $docCounts[(int) $dc['vendor_id']] = (int) $dc['cnt'];
}

// Pending Onboarding list
$pendingSellers = $pdo->query(
    'SELECT v.*, vu.email
     FROM vendors v
     LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id
     WHERE v.status = "pending"
     ORDER BY v.vendor_id DESC'
)->fetchAll();

// All Sellers (Searchable, Filterable, 20/page)
$q = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$kycFilter = (string) ($_GET['kyc'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(v.business_name LIKE ? OR v.owner_name LIKE ? OR vu.email LIKE ? OR v.phone LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if (in_array($statusFilter, ['pending', 'approved', 'suspended'], true)) {
    $where[] = 'v.status = ?';
    $params[] = $statusFilter;
}
if (in_array($kycFilter, ['pending', 'verified', 'rejected'], true)) {
    $where[] = 'v.kyc_status = ?';
    $params[] = $kycFilter;
}
$whereSql = implode(' AND ', $where);

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM vendors v LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id WHERE {$whereSql}");
$cntStmt->execute($params);
$totalAllFiltered = (int) $cntStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalAllFiltered / $perPage));

$allStmt = $pdo->prepare(
    "SELECT v.*, vu.email,
            (SELECT COUNT(*) FROM products p WHERE p.vendor_id = v.vendor_id) AS prod_count
     FROM vendors v
     LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id
     WHERE {$whereSql}
     ORDER BY v.vendor_id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$allStmt->execute($params);
$allSellers = $allStmt->fetchAll();

// KYC Review list
$kycSellers = $pdo->query(
    'SELECT v.*, vu.email, k.status AS kyc_row_status
     FROM vendors v
     LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id
     LEFT JOIN seller_kyc k ON v.vendor_id = k.vendor_id
     ORDER BY FIELD(v.kyc_status, "pending", "rejected", "verified"), v.vendor_id DESC'
)->fetchAll();

// Suspended / Rejected list
$suspendedSellers = $pdo->query(
    'SELECT v.*, vu.email
     FROM vendors v
     LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id
     WHERE v.status = "suspended" OR v.kyc_status = "rejected"
     ORDER BY v.vendor_id DESC'
)->fetchAll();

// Active categories for Edit Categories modal
$allActiveCategories = $pdo->query('SELECT category_id, parent_id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC')->fetchAll();

$pageTitle = 'Seller Hub — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Admin Control Center</div>
        <h1 class="h3 fw-bold mb-0">Single-Page <span class="text-trunk-gradient">Seller Hub</span></h1>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-trunk btn-sm" data-bs-toggle="modal" data-bs-target="#manualOnboardModal"><i class="bi bi-person-plus me-1"></i>Manual Onboard</button>
        <a href="seller-hub.php?export=csv" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download me-1"></i>CSV</a>
        <a href="kyc-review.php" class="btn btn-trunk-outline btn-sm"><i class="bi bi-shield-check me-1"></i>Full KYC</a>
        <a href="settlement-new.php" class="btn btn-trunk-outline btn-sm"><i class="bi bi-cash-stack me-1"></i>Settlement</a>
      </div>
    </div>

    <div id="hubAlertBox" class="d-none alert rounded-4 mb-3" role="alert"></div>

    <!-- 5 Tabs -->
    <ul class="nav nav-pills gap-2 mb-4" id="sellerHubTabs" role="tablist">
      <li class="nav-item" role="presentation">
        <button class="nav-link active fw-semibold" id="tab-overview" data-bs-toggle="tab" data-bs-target="#overview" type="button" role="tab">
          <i class="bi bi-speedometer2 me-1"></i>Overview
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold" id="tab-pending" data-bs-toggle="tab" data-bs-target="#pending" type="button" role="tab">
          <i class="bi bi-hourglass-split me-1"></i>Pending Onboarding
          <?php if ($kpi['pending'] > 0): ?><span class="badge bg-warning text-dark ms-1"><?= $kpi['pending'] ?></span><?php endif; ?>
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold" id="tab-all" data-bs-toggle="tab" data-bs-target="#all" type="button" role="tab">
          <i class="bi bi-shop me-1"></i>All Sellers <span class="badge bg-light text-dark border ms-1"><?= $kpi['total'] ?></span>
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold" id="tab-kyc" data-bs-toggle="tab" data-bs-target="#kyc" type="button" role="tab">
          <i class="bi bi-file-earmark-check me-1"></i>KYC Review
          <?php if ($kpi['kyc_pending'] > 0): ?><span class="badge bg-danger ms-1"><?= $kpi['kyc_pending'] ?></span><?php endif; ?>
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold" id="tab-suspended" data-bs-toggle="tab" data-bs-target="#suspended" type="button" role="tab">
          <i class="bi bi-slash-circle me-1"></i>Suspended / Rejected
          <?php if (count($suspendedSellers) > 0): ?><span class="badge bg-secondary ms-1"><?= count($suspendedSellers) ?></span><?php endif; ?>
        </button>
      </li>
    </ul>

    <div class="tab-content" id="sellerHubTabContent">
      <!-- TAB 1: OVERVIEW -->
      <div class="tab-pane fade show active" id="overview" role="tabpanel">
        <div class="row g-2 mb-3">
          <div class="col-6 col-md-4 col-xl"><div class="bg-white border rounded-3 p-2 px-3 shadow-sm"><div class="small text-muted">Total</div><div class="fs-5 fw-bold"><?= $kpi['total'] ?></div></div></div>
          <div class="col-6 col-md-4 col-xl"><div class="bg-white border rounded-3 p-2 px-3 shadow-sm"><div class="small text-muted">Approved</div><div class="fs-5 fw-bold text-success"><?= $kpi['approved'] ?></div></div></div>
          <div class="col-6 col-md-4 col-xl"><div class="bg-white border rounded-3 p-2 px-3 shadow-sm"><div class="small text-muted">Pending</div><div class="fs-5 fw-bold text-warning"><?= $kpi['pending'] ?></div></div></div>
          <div class="col-6 col-md-4 col-xl"><div class="bg-white border rounded-3 p-2 px-3 shadow-sm"><div class="small text-muted">KYC Pending</div><div class="fs-5 fw-bold text-info"><?= $kpi['kyc_pending'] ?></div></div></div>
          <div class="col-6 col-md-4 col-xl"><div class="bg-white border rounded-3 p-2 px-3 shadow-sm"><div class="small text-muted">Products</div><div class="fs-5 fw-bold"><?= $kpi['seller_products'] ?></div></div></div>
          <div class="col-6 col-md-4 col-xl"><div class="bg-white border rounded-3 p-2 px-3 shadow-sm"><div class="small text-muted">Pending Payout</div><div class="fs-6 fw-bold" style="color:var(--trunk-blue);"><?= money($kpi['pending_settlements']) ?></div></div></div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-lg-7">
            <div class="bg-white border rounded-4 p-3 shadow-sm h-100">
              <h2 class="h6 fw-bold mb-2">Seller Signups (6 Months)</h2>
              <canvas id="hubSignupsChart" height="85"></canvas>
            </div>
          </div>
          <div class="col-lg-5">
            <div class="bg-white border rounded-4 p-3 shadow-sm h-100">
              <h2 class="h6 fw-bold mb-2">Status Breakdown</h2>
              <canvas id="hubStatusChart" height="125"></canvas>
            </div>
          </div>
        </div>

        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <h2 class="h6 fw-bold mb-2">Recent Seller &amp; KYC Activity</h2>
          <?php if (!$recentLogs): ?>
            <p class="small text-muted mb-0">No recent seller activity recorded.</p>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm align-middle small mb-0">
                <thead><tr><th>Actor</th><th>Action</th><th>Details</th><th>Time</th></tr></thead>
                <tbody>
                  <?php foreach ($recentLogs as $lg): ?>
                    <tr>
                      <td><span class="badge bg-light text-dark border text-uppercase"><?= e((string) $lg['actor_type']) ?> #<?= (int) ($lg['actor_id'] ?? 0) ?></span></td>
                      <td class="fw-semibold"><?= e((string) $lg['action']) ?></td>
                      <td class="text-muted"><?= e((string) ($lg['details'] ?? '-')) ?></td>
                      <td class="text-muted"><?= e(date('M d, H:i', strtotime((string) $lg['created_at']))) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- TAB 2: PENDING ONBOARDING -->
      <div class="tab-pane fade" id="pending" role="tabpanel">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h5 fw-bold mb-0">Pending Seller Applications (<?= count($pendingSellers) ?>)</h2>
            <div class="d-flex align-items-center gap-2">
              <span class="badge bg-success bg-opacity-10 text-success border border-success-subtle">2-Step KYC: 50% Docs &rarr; 100% Categories</span>
              <button type="button" class="btn btn-outline-danger btn-sm" id="bulkRejectBtn"><i class="bi bi-x-circle me-1"></i>Bulk Reject</button>
            </div>
          </div>
          <?php if (!$pendingSellers): ?>
            <p class="text-muted small mb-0">No pending seller applications.</p>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-hover align-middle small mb-0">
                <thead>
                  <tr>
                    <th style="width:32px;"><input type="checkbox" class="form-check-input" id="selectAllPending"></th>
                    <th>Shop</th>
                    <th>Source / Introducer</th>
                    <th>Requested Categories</th>
                    <th>KYC Step</th>
                    <th class="text-end">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($pendingSellers as $ps):
                    $pvid = (int) $ps['vendor_id'];
                    $logo = !empty($ps['logo_url']) ? '../' . $ps['logo_url'] : avatar_data_uri((string) $ps['business_name']);
                    $vcList = $catsByVendor[$pvid] ?? [];
                    $isAdminSrc = ($ps['onboarding_source'] ?? 'self') === 'admin';
                    $kycProg = (int) ($ps['kyc_progress'] ?? 0);
                    $kycStage = (string) ($ps['kyc_stage'] ?? 'submitted');
                    $isDocsDone = ($kycProg >= 50 || $kycStage === 'docs_verified' || ($ps['kyc_status'] ?? '') === 'verified');
                  ?>
                    <tr>
                      <td><input type="checkbox" class="form-check-input pending-chk" value="<?= $pvid ?>"></td>
                      <td>
                        <div class="d-flex align-items-center gap-2">
                          <img src="<?= e($logo) ?>" alt="Logo" class="rounded-2 border" style="width:36px;height:36px;object-fit:cover;">
                          <div>
                            <div class="fw-bold"><?= e((string) $ps['business_name']) ?></div>
                            <div class="text-muted"><?= e((string) $ps['owner_name']) ?> &middot; <?= e((string) ($ps['email'] ?? $ps['phone'])) ?></div>
                          </div>
                        </div>
                      </td>
                      <td>
                        <?php if ($isAdminSrc): ?>
                          <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle">Admin</span>
                          <div class="text-muted" style="font-size:11px;"><?= e((string) ($ps['introducer_name'] ?? '-')) ?> (<?= e((string) ($ps['introducer_agent_id'] ?? '-')) ?>)</div>
                        <?php else: ?>
                          <span class="badge bg-light text-dark border">Self-Enrolled</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if (!$vcList): ?>
                          <span class="text-muted">None</span>
                        <?php else: ?>
                          <?php foreach (array_slice($vcList, 0, 2) as $cItem): ?>
                            <span class="badge bg-success bg-opacity-10 text-success border border-success-subtle"><?= e((string) $cItem['name']) ?></span>
                          <?php endforeach; ?>
                          <?php if (count($vcList) > 2): ?><span class="text-muted">+<?= count($vcList) - 2 ?></span><?php endif; ?>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($kycStage === 'returned'): ?>
                          <span class="badge bg-warning text-dark">Returned (<?= $kycProg ?>%)</span>
                        <?php elseif ($isDocsDone): ?>
                          <span class="badge bg-info text-dark">KYC 50% &rarr; Step 2 Categories</span>
                        <?php else: ?>
                          <span class="badge bg-secondary">KYC 0% &rarr; Step 1 Verify Docs</span>
                        <?php endif; ?>
                      </td>
                      <td class="text-end">
                        <div class="btn-group btn-group-sm">
                          <button type="button" class="btn btn-trunk view-detail-btn" data-vid="<?= $pvid ?>"><i class="bi bi-shield-check me-1"></i><?= $isDocsDone ? 'Step 2: Match Categories' : 'Step 1: Verify Docs' ?></button>
                          <a href="seller-view.php?id=<?= $pvid ?>" class="btn btn-light border" title="Full Seller Page"><i class="bi bi-box-arrow-up-right"></i></a>
                          <button type="button" class="btn btn-outline-warning text-dark reason-action-btn" data-action="request_changes" data-vid="<?= $pvid ?>">Changes</button>
                          <button type="button" class="btn btn-outline-danger reason-action-btn" data-action="reject_seller" data-vid="<?= $pvid ?>">Reject</button>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- TAB 3: ALL SELLERS -->
      <div class="tab-pane fade" id="all" role="tabpanel">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <form method="get" action="seller-hub.php" class="row g-2 align-items-center mb-3">
            <input type="hidden" name="tab" value="all">
            <div class="col-md-4">
              <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search shop, owner, email, phone..." class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-md-3">
              <select name="status" class="form-select form-select-sm rounded-3">
                <option value="">All Statuses</option>
                <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Approved</option>
                <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspended</option>
              </select>
            </div>
            <div class="col-md-3">
              <select name="kyc" class="form-select form-select-sm rounded-3">
                <option value="">All KYC</option>
                <option value="verified" <?= $kycFilter === 'verified' ? 'selected' : '' ?>>KYC Verified</option>
                <option value="pending" <?= $kycFilter === 'pending' ? 'selected' : '' ?>>KYC Pending</option>
                <option value="rejected" <?= $kycFilter === 'rejected' ? 'selected' : '' ?>>KYC Rejected</option>
              </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
              <button type="submit" class="btn btn-trunk btn-sm flex-grow-1">Filter</button>
              <a href="seller-hub.php#all" class="btn btn-trunk-outline btn-sm">Reset</a>
            </div>
          </form>

          <div class="table-responsive">
            <table class="table table-hover align-middle small mb-0">
              <thead>
                <tr>
                  <th>Seller</th>
                  <th>Source / Introducer</th>
                  <th>Status</th>
                  <th>KYC</th>
                  <th>Products</th>
                  <th>Earnings / Pending</th>
                  <th class="text-end">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php if (!$allSellers): ?>
                  <tr><td colspan="7" class="text-center text-muted py-4">No sellers match your filter.</td></tr>
                <?php else: ?>
                  <?php foreach ($allSellers as $as):
                    $avid = (int) $as['vendor_id'];
                    $logo = !empty($as['logo_url']) ? '../' . $as['logo_url'] : avatar_data_uri((string) $as['business_name']);
                    $vcList = $catsByVendor[$avid] ?? [];
                    $vcJson = htmlspecialchars(json_encode($vcList), ENT_QUOTES, 'UTF-8');
                    $isAdminSrc = ($as['onboarding_source'] ?? 'self') === 'admin';
                  ?>
                    <tr>
                      <td>
                        <div class="d-flex align-items-center gap-2">
                          <img src="<?= e($logo) ?>" alt="Logo" class="rounded-2 border" style="width:36px;height:36px;object-fit:cover;">
                          <div>
                            <div class="fw-bold"><?= e((string) $as['business_name']) ?></div>
                            <div class="text-muted"><?= e((string) $as['owner_name']) ?> &middot; <?= e((string) ($as['email'] ?? $as['phone'])) ?></div>
                          </div>
                        </div>
                      </td>
                      <td>
                        <?php if ($isAdminSrc): ?>
                          <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle">Admin</span>
                          <div class="text-muted" style="font-size:11px;"><?= e((string) ($as['introducer_name'] ?? '-')) ?> (<?= e((string) ($as['introducer_agent_id'] ?? '-')) ?>)</div>
                        <?php else: ?>
                          <span class="badge bg-light text-dark border">Self</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <span class="badge <?= $as['status'] === 'approved' ? 'bg-success' : ($as['status'] === 'suspended' ? 'bg-danger' : 'bg-warning text-dark') ?> text-uppercase"><?= e((string) $as['status']) ?></span>
                      </td>
                      <td>
                        <span class="badge <?= $as['kyc_status'] === 'verified' ? 'bg-success' : ($as['kyc_status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?> text-uppercase"><?= e((string) $as['kyc_status']) ?></span>
                      </td>
                      <td><?= (int) $as['prod_count'] ?></td>
                      <td>
                        <div><?= money($as['total_earnings']) ?></div>
                        <div class="text-muted">Pend: <?= money($as['pending_balance']) ?></div>
                      </td>
                      <td class="text-end">
                        <div class="btn-group btn-group-sm">
                          <button type="button" class="btn btn-trunk-outline view-detail-btn" data-vid="<?= $avid ?>">View</button>
                          <button type="button" class="btn btn-outline-primary edit-cats-btn" data-vid="<?= $avid ?>" data-name="<?= e((string) $as['business_name']) ?>" data-cats="<?= $vcJson ?>">Categories</button>
                          <?php if ($as['status'] === 'approved'): ?>
                            <button type="button" class="btn btn-outline-danger reason-action-btn" data-action="suspend_seller" data-vid="<?= $avid ?>">Suspend</button>
                          <?php else: ?>
                            <button type="button" class="btn btn-success quick-action-btn" data-action="activate_seller" data-vid="<?= $avid ?>">Activate</button>
                          <?php endif; ?>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>

          <?php if ($totalPages > 1): ?>
            <nav class="mt-3">
              <ul class="pagination pagination-sm justify-content-end mb-0">
                <?php for ($p = 1; $p <= $totalPages; $p++):
                  $qs = http_build_query(['q' => $q, 'status' => $statusFilter, 'kyc' => $kycFilter, 'page' => $p]);
                ?>
                  <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                    <a class="page-link" href="seller-hub.php?<?= e($qs) ?>#all"><?= $p ?></a>
                  </li>
                <?php endfor; ?>
              </ul>
            </nav>
          <?php endif; ?>
        </div>
      </div>

      <!-- TAB 4: KYC REVIEW -->
      <div class="tab-pane fade" id="kyc" role="tabpanel">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3">KYC Verification Queue</h2>
          <div class="table-responsive">
            <table class="table table-hover align-middle small mb-0">
              <thead>
                <tr>
                  <th>Shop</th>
                  <th>Type</th>
                  <th>PAN</th>
                  <th>Docs</th>
                  <th>KYC Status</th>
                  <th class="text-end">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($kycSellers as $ksRow):
                  $kvid = (int) $ksRow['vendor_id'];
                  $logo = !empty($ksRow['logo_url']) ? '../' . $ksRow['logo_url'] : avatar_data_uri((string) $ksRow['business_name']);
                  $dCnt = $docCounts[$kvid] ?? 0;
                  $kst = (string) ($ksRow['kyc_status'] ?? 'pending');
                ?>
                  <tr>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <img src="<?= e($logo) ?>" alt="Logo" class="rounded-2 border" style="width:38px;height:38px;object-fit:cover;">
                        <div>
                          <div class="fw-bold"><?= e((string) $ksRow['business_name']) ?></div>
                          <div class="text-muted"><?= e((string) $ksRow['owner_name']) ?> &middot; <?= e((string) ($ksRow['email'] ?? $ksRow['phone'])) ?></div>
                        </div>
                      </div>
                    </td>
                    <td><span class="badge bg-light text-dark border text-uppercase"><?= e((string) ($ksRow['business_type'] ?? 'individual')) ?></span></td>
                    <td><code><?= e((string) ($ksRow['pan_no'] ?? '-')) ?></code></td>
                    <td><span class="badge bg-light text-dark border"><?= $dCnt ?> files</span></td>
                    <td><span class="badge <?= $kst === 'verified' ? 'bg-success' : ($kst === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?> text-uppercase"><?= e($kst) ?></span></td>
                    <td class="text-end">
                      <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-trunk view-detail-btn" data-vid="<?= $kvid ?>"><i class="bi bi-shield-check me-1"></i>2-Step Review</button>
                        <a href="seller-view.php?id=<?= $kvid ?>" class="btn btn-light border" title="Full Seller Page"><i class="bi bi-box-arrow-up-right"></i></a>
                        <button type="button" class="btn btn-outline-warning text-dark reason-action-btn" data-action="request_changes" data-vid="<?= $kvid ?>">Changes</button>
                        <button type="button" class="btn btn-outline-danger reason-action-btn" data-action="reject_kyc" data-vid="<?= $kvid ?>">Reject</button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- TAB 5: SUSPENDED / REJECTED -->
      <div class="tab-pane fade" id="suspended" role="tabpanel">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3">Suspended &amp; Rejected Sellers (<?= count($suspendedSellers) ?>)</h2>
          <?php if (!$suspendedSellers): ?>
            <p class="text-muted small mb-0">No suspended or rejected sellers.</p>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-hover align-middle small mb-0">
                <thead>
                  <tr>
                    <th>Shop</th>
                    <th>Status / KYC</th>
                    <th>Reason</th>
                    <th class="text-end">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($suspendedSellers as $ss):
                    $svid = (int) $ss['vendor_id'];
                    $logo = !empty($ss['logo_url']) ? '../' . $ss['logo_url'] : avatar_data_uri((string) $ss['business_name']);
                  ?>
                    <tr>
                      <td>
                        <div class="d-flex align-items-center gap-2">
                          <img src="<?= e($logo) ?>" alt="Logo" class="rounded-2 border" style="width:38px;height:38px;object-fit:cover;">
                          <div>
                            <div class="fw-bold"><?= e((string) $ss['business_name']) ?></div>
                            <div class="text-muted"><?= e((string) $ss['owner_name']) ?> &middot; <?= e((string) ($ss['email'] ?? $ss['phone'])) ?></div>
                          </div>
                        </div>
                      </td>
                      <td>
                        <span class="badge bg-danger text-uppercase"><?= e((string) $ss['status']) ?></span>
                        <span class="badge bg-light text-dark border text-uppercase">KYC: <?= e((string) $ss['kyc_status']) ?></span>
                      </td>
                      <td class="text-muted"><?= e((string) ($ss['status_reason'] ?? '-')) ?></td>
                      <td class="text-end">
                        <div class="btn-group btn-group-sm">
                          <button type="button" class="btn btn-trunk-outline view-detail-btn" data-vid="<?= $svid ?>">Details</button>
                          <button type="button" class="btn btn-success quick-action-btn" data-action="activate_seller" data-vid="<?= $svid ?>">Reactivate</button>
                          <button type="button" class="btn btn-outline-danger quick-action-btn" data-action="soft_delete_seller" data-vid="<?= $svid ?>" data-confirm="Archive this seller and hide all their products?">Soft-Delete</button>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Seller 2-Step Review & Document Modal -->
<div class="modal fade" id="sellerDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content rounded-4">
      <div class="modal-header pb-2">
        <div>
          <h5 class="modal-title fw-bold mb-1" id="detailModalTitle">Seller Details</h5>
          <ul class="nav nav-pills nav-pills-sm gap-2 small" id="reviewWizardTabs">
            <li class="nav-item">
              <button type="button" class="nav-link py-1 px-3 active" id="revStep1Btn">1. Verify Docs (0% &rarr; 50%)</button>
            </li>
            <li class="nav-item">
              <button type="button" class="nav-link py-1 px-3" id="revStep2Btn">2. Match Categories &amp; PAN (50% &rarr; 100%)</button>
            </li>
          </ul>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="detailModalBody">
        <div id="revStep1Pane">
          <div class="text-center py-4 text-muted">Loading...</div>
        </div>
        <form id="revStep2Pane" class="d-none">
          <input type="hidden" name="vendor_id" id="revStep2Vid" value="">
          <div id="revStep2BizBox" class="p-3 bg-light border rounded-3 small mb-3"></div>
          <div class="alert alert-info small rounded-3 py-2 mb-2">
            <i class="bi bi-shield-check me-1"></i>
            Check whether the requested categories match the seller's <strong>PAN &amp; Business Nature</strong> above. If they don't match, click <strong>Return for Categories</strong>.
          </div>
          <input type="search" id="revCatSearch" class="form-control form-control-sm rounded-3 mb-2" placeholder="Search categories...">
          <div class="row g-2" id="revCatList" style="max-height:300px;overflow-y:auto;"></div>
        </form>
      </div>
      <div class="modal-footer justify-content-between flex-wrap gap-2" id="detailModalFooter">
        <a href="#" id="detailFullPageLink" class="btn btn-trunk-outline btn-sm">Full Page &rarr;</a>
        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn btn-outline-danger btn-sm d-none" id="modalRejectBtn">Reject</button>
          <button type="button" class="btn btn-outline-warning text-dark btn-sm d-none" id="modalChangesBtn">Request Changes</button>
          <button type="button" class="btn btn-warning text-dark btn-sm d-none" id="modalReturnCatBtn"><i class="bi bi-arrow-return-left me-1"></i>Return (Category Mismatch)</button>
          <button type="button" class="btn btn-success btn-sm d-none" id="modalVerifyDocsBtn"><i class="bi bi-file-earmark-check me-1"></i>Step 1: Verify Docs (50%) &rarr;</button>
          <button type="button" class="btn btn-trunk btn-sm d-none" id="modalActivateSellerBtn"><i class="bi bi-check2-circle me-1"></i>Step 2: Approve &amp; Activate (100%)</button>
          <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Manual Seller Onboard Modal (Admin) -->
<div class="modal fade" id="manualOnboardModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content rounded-4" id="manualOnboardForm">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-person-plus me-2 text-success"></i>Manual Seller Onboard (Admin)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="p-3 rounded-3 bg-success bg-opacity-10 border border-success-subtle mb-3">
          <div class="small fw-bold text-success mb-2">Introducer / Agent Tracking (Mandatory)</div>
          <div class="row g-2">
            <div class="col-md-6">
              <label class="form-label small fw-semibold mb-1">Introducer Name *</label>
              <input type="text" name="introducer_name" class="form-control form-control-sm rounded-3" placeholder="e.g. Ram Sharma" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold mb-1">Agent ID *</label>
              <input type="text" name="introducer_agent_id" class="form-control form-control-sm rounded-3" placeholder="e.g. AGT-104" required>
            </div>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold mb-1">Shop / Business Name *</label>
            <input type="text" name="business_name" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold mb-1">Owner Full Name *</label>
            <input type="text" name="owner_name" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Phone *</label>
            <input type="text" name="phone" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Email *</label>
            <input type="email" name="email" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Password (6+ chars) *</label>
            <input type="password" name="password" minlength="6" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Business Type</label>
            <select name="business_type" class="form-select form-select-sm rounded-3">
              <option value="individual">Individual</option>
              <option value="business">Registered Business</option>
              <option value="company">Pvt. Ltd. / Company</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">PAN Number</label>
            <input type="text" name="pan_no" class="form-control form-control-sm rounded-3">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Initial Status</label>
            <select name="initial_status" class="form-select form-select-sm rounded-3">
              <option value="pending">Pending KYC Review</option>
              <option value="approved">Approved &amp; Active</option>
            </select>
          </div>
        </div>
        <div class="small fw-bold mb-1">Assign Selling Categories *</div>
        <input type="search" id="manualCatSearch" class="form-control form-control-sm rounded-3 mb-2" placeholder="Search categories...">
        <div class="row g-2" style="max-height:210px;overflow-y:auto;">
          <?php foreach ($allActiveCategories as $cat): $cid = (int) $cat['category_id']; ?>
            <div class="col-md-6 manual-cat-item" data-name="<?= e(strtolower((string) $cat['name'])) ?>">
              <div class="border rounded-3 p-2 d-flex justify-content-between align-items-center gap-2 small">
                <label class="form-check m-0 text-truncate">
                  <input type="checkbox" name="categories[]" value="<?= $cid ?>" class="form-check-input">
                  <span><?= e((string) $cat['name']) ?></span>
                </label>
                <div class="d-flex gap-1">
                  <select name="allowed_types[<?= $cid ?>]" class="form-select form-select-sm py-0" style="width:86px;">
                    <option value="both">Both</option>
                    <option value="retail">Retail</option>
                    <option value="wholesale">Wholesale</option>
                  </select>
                  <input type="number" name="limits[<?= $cid ?>]" value="30" min="1" class="form-control form-control-sm py-0" style="width:52px;" title="Max Products">
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-trunk-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-trunk btn-sm"><i class="bi bi-check2-circle me-1"></i>Onboard Seller</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Categories Modal -->
<div class="modal fade" id="editCatsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content rounded-4" id="editCatsForm">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Edit Categories — <span id="editCatsSellerName"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="vendor_id" id="editCatsVid" value="">
        <input type="search" id="editCatsSearch" class="form-control form-control-sm rounded-3 mb-2" placeholder="Search categories...">
        <div class="row g-2" style="max-height:380px;overflow-y:auto;">
          <?php foreach ($allActiveCategories as $cat): $cid = (int) $cat['category_id']; ?>
            <div class="col-md-6 edit-cat-item" data-name="<?= e(strtolower((string) $cat['name'])) ?>">
              <div class="border rounded-3 p-2 d-flex justify-content-between align-items-center gap-2 small">
                <label class="form-check m-0">
                  <input type="checkbox" name="categories[]" value="<?= $cid ?>" class="form-check-input edit-cat-chk" data-cid="<?= $cid ?>">
                  <span><?= e((string) $cat['name']) ?></span>
                </label>
                <div class="d-flex gap-1">
                  <select name="allowed_types[<?= $cid ?>]" class="form-select form-select-sm py-0 edit-cat-type" data-cid="<?= $cid ?>" style="width:92px;">
                    <option value="both">Both</option>
                    <option value="retail">Retail</option>
                    <option value="wholesale">Wholesale</option>
                  </select>
                  <input type="number" name="limits[<?= $cid ?>]" value="30" min="1" class="form-control form-control-sm py-0 edit-cat-limit" data-cid="<?= $cid ?>" style="width:58px;" title="Max Products">
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-trunk-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-trunk btn-sm">Save Categories</button>
      </div>
    </form>
  </div>
</div>

<!-- Reason Modal (Reject / Suspend / Request Changes) -->
<div class="modal fade" id="reasonModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4" id="reasonForm">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="reasonModalTitle">Provide Reason</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="reasonAction" value="">
        <input type="hidden" id="reasonVids" value="">
        <label class="form-label small fw-semibold">Reason / Note for Seller *</label>
        <textarea id="reasonText" rows="3" class="form-control rounded-3" required placeholder="Enter clear reason or instructions..."></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-trunk-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger btn-sm">Confirm</button>
      </div>
    </form>
  </div>
</div>

<!-- Image Zoom Modal -->
<div class="modal fade" id="hubZoomModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content rounded-4">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="hubZoomTitle">Document</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body text-center bg-light">
        <img id="hubZoomImg" src="" alt="Preview" class="img-fluid rounded-3" style="max-height:75vh;">
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var csrfToken = <?= json_encode(csrf_token()) ?>;

  // URL hash & ?tab= persistence for Bootstrap tabs
  function activateTabFromHash() {
    var urlTab = new URLSearchParams(window.location.search).get('tab');
    var hash = urlTab ? ('#' + urlTab) : (window.location.hash || '#overview');
    var trigger = document.querySelector('#sellerHubTabs button[data-bs-target="' + hash + '"]');
    if (trigger) {
      new bootstrap.Tab(trigger).show();
    }
  }
  activateTabFromHash();
  window.addEventListener('hashchange', activateTabFromHash);
  document.querySelectorAll('#sellerHubTabs button[data-bs-toggle="tab"]').forEach(function (btn) {
    btn.addEventListener('shown.bs.tab', function (e) {
      var target = e.target.getAttribute('data-bs-target');
      if (target && window.location.hash !== target) {
        history.replaceState(null, '', target);
      }
    });
  });

  // Charts (guarded so CDN failure never breaks buttons/modals)
  var signups = <?= json_encode($signupRows) ?>;
  if (typeof Chart !== 'undefined') {
    try {
      new Chart(document.getElementById('hubSignupsChart'), {
        type: 'bar',
        data: {
          labels: signups.length ? signups.map(function (r) { return r.ym; }) : ['No Data'],
          datasets: [{ label: 'New Sellers', data: signups.length ? signups.map(function (r) { return Number(r.cnt); }) : [0], backgroundColor: '#2E8B57', borderRadius: 6 }]
        },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
      });

      new Chart(document.getElementById('hubStatusChart'), {
        type: 'doughnut',
        data: {
          labels: ['Approved', 'Pending', 'Suspended'],
          datasets: [{ data: [<?= $kpi['approved'] ?>, <?= $kpi['pending'] ?>, <?= $kpi['suspended'] ?>], backgroundColor: ['#198754', '#F59E0B', '#DC3545'] }]
        }
      });
    } catch (e) {
      console.error('Chart init error:', e);
    }
  }

  function showAlert(ok, msg) {
    var box = document.getElementById('hubAlertBox');
    box.className = 'alert rounded-4 mb-3 ' + (ok ? 'alert-success' : 'alert-danger');
    box.textContent = msg;
    box.classList.remove('d-none');
  }

  function postAction(formData) {
    formData.append('_csrf', csrfToken);
    return fetch('ajax/seller-actions.php', { method: 'POST', body: formData })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data.ok) {
          showAlert(false, data.error || 'Action failed.');
          return;
        }
        showAlert(true, data.message || 'Done.');
        setTimeout(function () { window.location.reload(); }, 650);
      })
      .catch(function () { showAlert(false, 'Network error.'); });
  }

  // Quick actions
  document.querySelectorAll('.quick-action-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var confirmMsg = btn.getAttribute('data-confirm');
      if (confirmMsg && !window.confirm(confirmMsg)) return;
      var fd = new FormData();
      fd.append('action', btn.getAttribute('data-action'));
      fd.append('vendor_id', btn.getAttribute('data-vid'));
      postAction(fd);
    });
  });

  // Reason modal actions
  var reasonModalEl = document.getElementById('reasonModal');
  var reasonModal = new bootstrap.Modal(reasonModalEl);
  document.querySelectorAll('.reason-action-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var act = btn.getAttribute('data-action');
      document.getElementById('reasonAction').value = act;
      document.getElementById('reasonVids').value = btn.getAttribute('data-vid');
      document.getElementById('reasonText').value = '';
      document.getElementById('reasonModalTitle').textContent = act.replace('_', ' ').toUpperCase();
      reasonModal.show();
    });
  });
  document.getElementById('reasonForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var fd = new FormData();
    fd.append('action', document.getElementById('reasonAction').value);
    var vids = document.getElementById('reasonVids').value.split(',');
    vids.forEach(function (v) { if (v) fd.append('vendor_ids[]', v); });
    fd.append('reason', document.getElementById('reasonText').value);
    reasonModal.hide();
    postAction(fd);
  });

  // Bulk pending
  var selectAll = document.getElementById('selectAllPending');
  if (selectAll) {
    selectAll.addEventListener('change', function () {
      document.querySelectorAll('.pending-chk').forEach(function (c) { c.checked = selectAll.checked; });
    });
  }
  function getSelectedPending() {
    var ids = [];
    document.querySelectorAll('.pending-chk:checked').forEach(function (c) { ids.push(c.value); });
    return ids;
  }
  var bulkApprove = document.getElementById('bulkApproveBtn');
  if (bulkApprove) {
    bulkApprove.addEventListener('click', function () {
      var ids = getSelectedPending();
      if (!ids.length) { showAlert(false, 'Select at least one pending seller.'); return; }
      var fd = new FormData();
      fd.append('action', 'approve_seller');
      ids.forEach(function (v) { fd.append('vendor_ids[]', v); });
      postAction(fd);
    });
  }
  var bulkReject = document.getElementById('bulkRejectBtn');
  if (bulkReject) {
    bulkReject.addEventListener('click', function () {
      var ids = getSelectedPending();
      if (!ids.length) { showAlert(false, 'Select at least one pending seller.'); return; }
      document.getElementById('reasonAction').value = 'reject_seller';
      document.getElementById('reasonVids').value = ids.join(',');
      document.getElementById('reasonText').value = '';
      document.getElementById('reasonModalTitle').textContent = 'BULK REJECT SELLERS (' + ids.length + ')';
      reasonModal.show();
    });
  }

  // Edit Categories modal
  var editCatsModal = new bootstrap.Modal(document.getElementById('editCatsModal'));
  document.querySelectorAll('.edit-cats-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var vid = btn.getAttribute('data-vid');
      var name = btn.getAttribute('data-name');
      var cats = JSON.parse(btn.getAttribute('data-cats') || '[]');
      var map = {};
      cats.forEach(function (c) { map[String(c.category_id)] = c; });

      document.getElementById('editCatsVid').value = vid;
      document.getElementById('editCatsSellerName').textContent = name;
      document.querySelectorAll('.edit-cat-chk').forEach(function (chk) {
        var cid = chk.getAttribute('data-cid');
        chk.checked = !!map[cid];
        var typeEl = document.querySelector('.edit-cat-type[data-cid="' + cid + '"]');
        var limEl = document.querySelector('.edit-cat-limit[data-cid="' + cid + '"]');
        if (map[cid]) {
          typeEl.value = map[cid].allowed_type || 'both';
          limEl.value = map[cid].max_products || 30;
        } else {
          typeEl.value = 'both';
          limEl.value = 30;
        }
      });
      editCatsModal.show();
    });
  });
  document.getElementById('editCatsForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var fd = new FormData(e.target);
    fd.append('action', 'update_categories');
    editCatsModal.hide();
    postAction(fd);
  });

  // Category search filters
  var editCatsSearch = document.getElementById('editCatsSearch');
  if (editCatsSearch) {
    editCatsSearch.addEventListener('input', function () {
      var q = editCatsSearch.value.trim().toLowerCase();
      document.querySelectorAll('.edit-cat-item').forEach(function (el) {
        el.classList.toggle('d-none', q !== '' && el.getAttribute('data-name').indexOf(q) === -1);
      });
    });
  }
  var manualCatSearch = document.getElementById('manualCatSearch');
  if (manualCatSearch) {
    manualCatSearch.addEventListener('input', function () {
      var q = manualCatSearch.value.trim().toLowerCase();
      document.querySelectorAll('.manual-cat-item').forEach(function (el) {
        el.classList.toggle('d-none', q !== '' && el.getAttribute('data-name').indexOf(q) === -1);
      });
    });
  }
  var manualOnboardForm = document.getElementById('manualOnboardForm');
  if (manualOnboardForm) {
    manualOnboardForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(manualOnboardForm);
      fd.append('action', 'manual_onboard_seller');
      var m = bootstrap.Modal.getInstance(document.getElementById('manualOnboardModal'));
      if (m) m.hide();
      postAction(fd);
    });
  }

  // Seller 2-Step Review & Document Modal
  var allCatsCatalog = <?= json_encode(array_map(static function ($c) {
      return ['id' => (int) $c['category_id'], 'name' => (string) $c['name']];
  }, $allActiveCategories)) ?>;
  var detailModal = new bootstrap.Modal(document.getElementById('sellerDetailModal'));
  var zoomModal = new bootstrap.Modal(document.getElementById('hubZoomModal'));
  var modalVid = 0;
  var currentKycVerified = false;
  var currentSellerStatus = 'pending';
  var revStep1Btn = document.getElementById('revStep1Btn');
  var revStep2Btn = document.getElementById('revStep2Btn');
  var revStep1Pane = document.getElementById('revStep1Pane');
  var revStep2Pane = document.getElementById('revStep2Pane');
  var modalVerifyDocsBtn = document.getElementById('modalVerifyDocsBtn');
  var modalActivateSellerBtn = document.getElementById('modalActivateSellerBtn');
  var modalReturnCatBtn = document.getElementById('modalReturnCatBtn');
  var modalChangesBtn = document.getElementById('modalChangesBtn');
  var modalRejectBtn = document.getElementById('modalRejectBtn');
  var detailFullPageLink = document.getElementById('detailFullPageLink');

  function switchReviewStep(stepNum) {
    if (stepNum === 2 && !currentKycVerified) {
      showAlert(false, 'Complete Step 1 (Verify Documents — 50% KYC) before Step 2.');
      return;
    }
    revStep1Btn.classList.toggle('active', stepNum === 1);
    revStep2Btn.classList.toggle('active', stepNum === 2);
    revStep1Pane.classList.toggle('d-none', stepNum !== 1);
    revStep2Pane.classList.toggle('d-none', stepNum !== 2);
    if (modalVerifyDocsBtn) modalVerifyDocsBtn.classList.toggle('d-none', !(stepNum === 1 && !currentKycVerified));
    if (modalActivateSellerBtn) modalActivateSellerBtn.classList.toggle('d-none', !(stepNum === 2 && currentKycVerified && currentSellerStatus !== 'approved'));
    if (modalReturnCatBtn) modalReturnCatBtn.classList.toggle('d-none', !(stepNum === 2 && currentKycVerified && currentSellerStatus !== 'approved'));
  }
  revStep1Btn.addEventListener('click', function () { switchReviewStep(1); });
  revStep2Btn.addEventListener('click', function () { switchReviewStep(2); });

  if (modalVerifyDocsBtn) {
    modalVerifyDocsBtn.addEventListener('click', function () {
      if (!modalVid) return;
      var fd = new FormData();
      fd.append('action', 'verify_docs');
      fd.append('vendor_id', modalVid);
      fd.append('_csrf', csrfToken);
      fetch('ajax/seller-actions.php', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (!data.ok) { showAlert(false, data.error || 'Failed.'); return; }
          currentKycVerified = true;
          revStep2Btn.disabled = false;
          showAlert(true, data.message);
          switchReviewStep(2);
        })
        .catch(function () { showAlert(false, 'Network error.'); });
    });
  }
  if (modalActivateSellerBtn) {
    modalActivateSellerBtn.addEventListener('click', function () {
      if (!modalVid) return;
      var fd = new FormData(revStep2Pane);
      fd.append('action', 'approve_categories_activate');
      detailModal.hide();
      postAction(fd);
    });
  }
  if (modalReturnCatBtn) {
    modalReturnCatBtn.addEventListener('click', function () {
      if (!modalVid) return;
      detailModal.hide();
      document.getElementById('reasonAction').value = 'return_for_categories';
      document.getElementById('reasonVids').value = String(modalVid);
      document.getElementById('reasonText').value = 'Requested categories do not match your PAN or registered business nature. Please update your categories in Step 3.';
      document.getElementById('reasonModalTitle').textContent = 'RETURN TO SELLER (CATEGORY MISMATCH)';
      reasonModal.show();
    });
  }
  if (modalChangesBtn) {
    modalChangesBtn.addEventListener('click', function () {
      if (!modalVid) return;
      detailModal.hide();
      document.getElementById('reasonAction').value = 'request_changes';
      document.getElementById('reasonVids').value = String(modalVid);
      document.getElementById('reasonText').value = '';
      document.getElementById('reasonModalTitle').textContent = 'REQUEST CHANGES';
      reasonModal.show();
    });
  }
  if (modalRejectBtn) {
    modalRejectBtn.addEventListener('click', function () {
      if (!modalVid) return;
      detailModal.hide();
      document.getElementById('reasonAction').value = 'reject_seller';
      document.getElementById('reasonVids').value = String(modalVid);
      document.getElementById('reasonText').value = '';
      document.getElementById('reasonModalTitle').textContent = 'REJECT SELLER';
      reasonModal.show();
    });
  }

  var revCatSearch = document.getElementById('revCatSearch');
  if (revCatSearch) {
    revCatSearch.addEventListener('input', function () {
      var q = revCatSearch.value.trim().toLowerCase();
      document.querySelectorAll('.rev-cat-item').forEach(function (el) {
        el.classList.toggle('d-none', q !== '' && el.getAttribute('data-name').indexOf(q) === -1);
      });
    });
  }

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  function renderStep2Categories(requestedCats) {
    var reqMap = {};
    (requestedCats || []).forEach(function (c) { reqMap[String(c.category_id)] = c; });
    var sorted = allCatsCatalog.slice().sort(function (a, b) {
      var ar = !!reqMap[String(a.id)];
      var br = !!reqMap[String(b.id)];
      if (ar !== br) return ar ? -1 : 1;
      return a.name.localeCompare(b.name);
    });
    var html = '';
    sorted.forEach(function (cat) {
      var cid = String(cat.id);
      var req = reqMap[cid] || null;
      var checked = req ? 'checked' : '';
      var at = req ? (req.allowed_type || 'both') : 'both';
      var lim = req ? (req.max_products || 30) : 30;
      html += '<div class="col-md-6 rev-cat-item" data-name="' + esc(cat.name.toLowerCase()) + '">'
        + '<div class="border rounded-3 p-2 d-flex justify-content-between align-items-center gap-2 small ' + (req ? 'border-success bg-success bg-opacity-10' : '') + '">'
        + '<label class="form-check m-0 text-truncate">'
        + '<input type="checkbox" name="categories[]" value="' + cid + '" class="form-check-input" ' + checked + '>'
        + '<span>' + esc(cat.name) + '</span>'
        + (req ? ' <span class="badge bg-success ms-1" style="font-size:9px;">Requested</span>' : '')
        + '</label>'
        + '<div class="d-flex gap-1">'
        + '<select name="allowed_types[' + cid + ']" class="form-select form-select-sm py-0" style="width:86px;">'
        + '<option value="both"' + (at === 'both' ? ' selected' : '') + '>Both</option>'
        + '<option value="retail"' + (at === 'retail' ? ' selected' : '') + '>Retail</option>'
        + '<option value="wholesale"' + (at === 'wholesale' ? ' selected' : '') + '>Wholesale</option>'
        + '</select>'
        + '<input type="number" name="limits[' + cid + ']" value="' + esc(lim) + '" min="1" class="form-control form-control-sm py-0" style="width:52px;" title="Max Products">'
        + '</div></div></div>';
    });
    document.getElementById('revCatList').innerHTML = html;
    if (revCatSearch) revCatSearch.value = '';
  }

  document.querySelectorAll('.view-detail-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var vid = btn.getAttribute('data-vid');
      modalVid = Number(vid) || 0;
      document.getElementById('revStep2Vid').value = String(modalVid);
      if (detailFullPageLink) detailFullPageLink.href = 'seller-view.php?id=' + encodeURIComponent(vid);
      if (modalVerifyDocsBtn) modalVerifyDocsBtn.classList.add('d-none');
      if (modalActivateSellerBtn) modalActivateSellerBtn.classList.add('d-none');
      if (modalReturnCatBtn) modalReturnCatBtn.classList.add('d-none');
      if (modalChangesBtn) modalChangesBtn.classList.add('d-none');
      if (modalRejectBtn) modalRejectBtn.classList.add('d-none');
      document.getElementById('detailModalTitle').textContent = 'Seller #' + vid;
      revStep1Pane.innerHTML = '<div class="text-center py-4 text-muted">Loading...</div>';
      revStep1Pane.classList.remove('d-none');
      revStep2Pane.classList.add('d-none');
      revStep1Btn.classList.add('active');
      revStep2Btn.classList.remove('active');
      detailModal.show();

      fetch('ajax/seller-actions.php?action=get_seller_detail&vendor_id=' + encodeURIComponent(vid))
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res.ok) {
            revStep1Pane.innerHTML = '<div class="alert alert-danger">' + esc(res.error) + '</div>';
            return;
          }
          var v = res.vendor;
          currentKycVerified = (Number(v.kyc_progress || 0) >= 50 || v.kyc_stage === 'docs_verified' || v.kyc_status === 'verified');
          currentSellerStatus = v.status || 'pending';
          revStep2Btn.disabled = !currentKycVerified;
          document.getElementById('detailModalTitle').textContent = v.business_name;

          var bizBox = document.getElementById('revStep2BizBox');
          if (bizBox) {
            bizBox.innerHTML = '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">'
              + '<div><strong>PAN &amp; Business Nature Check:</strong> <span class="badge bg-success bg-opacity-10 text-success border border-success-subtle text-uppercase">' + esc(v.business_type || 'individual') + '</span></div>'
              + '<span class="badge bg-info text-dark">KYC Progress: ' + esc(currentKycVerified ? (currentSellerStatus === 'approved' ? '100%' : '50% (Docs Verified)') : '0%') + '</span>'
              + '</div>'
              + '<div><strong>PAN:</strong> <code>' + esc(v.pan_no || '-') + '</code> &middot; <strong>Reg No:</strong> ' + esc(v.registration_no || v.company_reg_no || '-') + ' &middot; <strong>VAT:</strong> ' + esc(v.vat_no || '-') + '</div>'
              + (v.short_description ? '<div class="text-muted mt-1"><strong>Nature / Desc:</strong> ' + esc(v.short_description) + '</div>' : '');
          }

          if (currentSellerStatus !== 'approved') {
            if (modalChangesBtn) modalChangesBtn.classList.remove('d-none');
            if (modalRejectBtn) modalRejectBtn.classList.remove('d-none');
          }

          var srcBadge = (v.onboarding_source === 'admin')
            ? '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle">Admin Onboarded &middot; Introducer: ' + esc(v.introducer_name || '-') + ' (Agent ID: ' + esc(v.introducer_agent_id || '-') + ')</span>'
            : '<span class="badge bg-light text-dark border">Self-Enrolled Seller</span>';

          var html = '';
          if (v.banner_url) {
            html += '<div class="mb-2 rounded-3 overflow-hidden border"><img src="../' + esc(v.banner_url) + '" style="width:100%;height:110px;object-fit:cover;"></div>';
          }
          html += '<div class="d-flex align-items-center gap-3 mb-2">';
          if (v.logo_url) {
            html += '<img src="../' + esc(v.logo_url) + '" class="rounded-3 border" style="width:54px;height:54px;object-fit:cover;">';
          }
          html += '<div><div class="fw-bold fs-5">' + esc(v.business_name) + ' ' + srcBadge + '</div>'
            + '<div class="small text-muted">' + esc(v.owner_name) + ' &middot; ' + esc(v.phone) + ' &middot; ' + esc(v.email || '-') + '</div>'
            + '<div class="small text-muted">Type: <strong class="text-uppercase">' + esc(v.business_type || 'individual') + '</strong> &middot; Status: <strong class="text-uppercase">' + esc(v.status) + '</strong> &middot; KYC: <strong class="text-uppercase">' + esc(v.kyc_status) + '</strong></div>'
            + (v.short_description ? '<div class="small text-muted mt-1">' + esc(v.short_description) + '</div>' : '')
            + '</div></div>';

          html += '<div class="row g-2 small mb-2">'
            + '<div class="col-md-6"><div class="p-2 px-3 bg-light rounded-3 h-100">'
            + '<div class="fw-bold mb-1">Business, Tax &amp; Contact</div>'
            + '<div>PAN: <code>' + esc(v.pan_no || '-') + '</code> &middot; Cit: ' + esc(v.citizenship_no || '-') + '</div>'
            + '<div>Reg: ' + esc(v.registration_no || v.company_reg_no || '-') + ' &middot; VAT: ' + esc(v.vat_no || '-') + '</div>'
            + '<div>Address: ' + esc([v.address_line1, v.address_city, v.address_province].filter(Boolean).join(', ') || '-') + '</div>'
            + '<div>Contact: ' + esc(v.contact_person || '-') + ' (' + esc(v.contact_person_phone || '-') + ')</div>'
            + (v.accepted_at ? '<div class="text-success"><i class="bi bi-check-circle me-1"></i>Agreement: ' + esc(v.accepted_at) + '</div>' : '')
            + '</div></div>'
            + '<div class="col-md-6"><div class="p-2 px-3 bg-light rounded-3 h-100">'
            + '<div class="fw-bold mb-1">Bank &amp; Payout</div>'
            + '<div>Bank: ' + esc(v.bank_name || '-') + ' (' + esc(v.bank_branch || '-') + ')</div>'
            + '<div>Holder: ' + esc(v.bank_account_name || '-') + '</div>'
            + '<div>Account: <code>' + esc(v.bank_account_no || '-') + '</code></div>'
            + '<div>ConnectIPS: ' + esc(v.connectips_id || '-') + ' &middot; eSewa: ' + esc(v.esewa_id || '-') + '</div>'
            + '</div></div></div>';

          html += '<div class="small fw-bold mb-2">Uploaded Documents (' + (res.documents ? res.documents.length : 0) + ') — Click to Zoom</div>';
          if (!res.documents || !res.documents.length) {
            html += '<p class="small text-muted mb-0">No documents uploaded.</p>';
          } else {
            html += '<div class="d-flex flex-wrap gap-2">';
            res.documents.forEach(function (d) {
              var ext = (d.doc_url || '').split('.').pop().toLowerCase();
              var lbl = (d.doc_type || 'doc').replace(/_/g, ' ');
              if (['jpg', 'jpeg', 'png', 'webp', 'gif'].indexOf(ext) !== -1) {
                html += '<div class="border rounded-3 p-1 bg-light text-center" style="width:115px;">'
                  + '<button type="button" class="btn btn-link p-0 text-decoration-none hub-zoom-trigger w-100" data-src="../' + esc(d.doc_url) + '" data-title="' + esc(lbl) + '">'
                  + '<img src="../' + esc(d.doc_url) + '" class="rounded-2 d-block mx-auto mb-1" style="width:100px;height:68px;object-fit:cover;">'
                  + '<span class="d-block text-truncate text-capitalize text-dark" style="font-size:11px;">' + esc(lbl) + '</span></button>'
                  + '<a href="../' + esc(d.doc_url) + '" target="_blank" rel="noopener" class="d-block text-muted" style="font-size:10px;">Open full &nearr;</a>'
                  + '</div>';
              } else {
                html += '<a href="../' + esc(d.doc_url) + '" target="_blank" rel="noopener" class="btn btn-trunk-outline btn-sm text-capitalize"><i class="bi bi-file-earmark-pdf me-1"></i>' + esc(lbl) + '</a>';
              }
            });
            html += '</div>';
          }

          revStep1Pane.innerHTML = html;
          renderStep2Categories(res.categories);
          document.querySelectorAll('.hub-zoom-trigger').forEach(function (zb) {
            zb.addEventListener('click', function () {
              document.getElementById('hubZoomImg').src = zb.getAttribute('data-src');
              document.getElementById('hubZoomTitle').textContent = zb.getAttribute('data-title');
              zoomModal.show();
            });
          });

          if (currentKycVerified && currentSellerStatus !== 'approved') {
            switchReviewStep(2);
          } else {
            switchReviewStep(1);
          }
        });
    });
  });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
