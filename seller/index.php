<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/app_release_helper.php';
require_seller();

$pdo = db();
$sellerAppRelease = get_latest_app_release($pdo, 'seller');
$vid = (int) $_SESSION['vendor_id'];

$vStmt = $pdo->prepare('SELECT * FROM vendors WHERE vendor_id = ? LIMIT 1');
$vStmt->execute([$vid]);
$vendor = $vStmt->fetch();

$stepStmt = $pdo->prepare('SELECT step FROM seller_onboarding_steps WHERE vendor_id = ? ORDER BY step ASC');
$stepStmt->execute([$vid]);
$completedSteps = array_map('intval', $stepStmt->fetchAll(PDO::FETCH_COLUMN));
$stepTitles = [
    1 => 'Account & Email OTP',
    2 => 'Shop Info & Mandatory Logo',
    3 => 'Selling Categories',
    4 => 'Business & KYC Documents',
    5 => 'Bank & Payout Details',
    6 => 'Seller Agreement',
];
$nextIncompleteStep = null;
foreach ($stepTitles as $sNum => $sTitle) {
    if (!in_array($sNum, $completedSteps, true)) {
        $nextIncompleteStep = $sNum;
        break;
    }
}

$prodLive = $pdo->prepare('SELECT COUNT(*) FROM products WHERE vendor_id = ? AND is_active = 1 AND approval_status = "approved"');
$prodLive->execute([$vid]);
$activeProds = (int) $prodLive->fetchColumn();

$ordCount = $pdo->prepare('SELECT COUNT(DISTINCT order_id) FROM order_items WHERE vendor_id = ?');
$ordCount->execute([$vid]);
$totalOrders = (int) $ordCount->fetchColumn();

$revStmt = $pdo->prepare('SELECT COALESCE(AVG(r.rating), 0) AS avg_r, COUNT(*) AS cnt FROM product_reviews r JOIN products p ON r.product_id = p.product_id WHERE p.vendor_id = ? AND r.status = "approved"');
$revStmt->execute([$vid]);
$revData = $revStmt->fetch();

$salesStmt = $pdo->prepare(
    'SELECT DATE(o.created_at) AS d, SUM(oi.seller_earning_npr) AS total
     FROM order_items oi
     JOIN orders o ON oi.order_id = o.order_id
     WHERE oi.vendor_id = ? AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
     GROUP BY DATE(o.created_at)
     ORDER BY d ASC'
);
$salesStmt->execute([$vid]);
$salesRows = $salesStmt->fetchAll();

$statusStmt = $pdo->prepare('SELECT approval_status, COUNT(*) AS cnt FROM products WHERE vendor_id = ? GROUP BY approval_status');
$statusStmt->execute([$vid]);
$prodStatusRows = $statusStmt->fetchAll();

$recentStl = $pdo->prepare('SELECT * FROM settlements WHERE vendor_id = ? ORDER BY created_at DESC LIMIT 5');
$recentStl->execute([$vid]);
$settlements = $recentStl->fetchAll();

$pageTitle = 'Seller Dashboard — TRUNK';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div class="d-flex align-items-center gap-3">
        <?php if (!empty($vendor['logo_url'])): ?>
          <img src="../<?= e((string) $vendor['logo_url']) ?>" alt="Logo" class="rounded-circle border" style="width:48px;height:48px;object-fit:cover;">
        <?php endif; ?>
        <div>
          <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Seller Portal</div>
          <h1 class="h3 fw-bold mb-0"><?= e((string) $vendor['business_name']) ?></h1>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <a href="product-upload.php" class="btn btn-trunk btn-sm">+ Upload Product</a>
        <a href="product-upload.php?tab=bulk" class="btn btn-trunk-outline btn-sm"><i class="bi bi-filetype-csv me-1"></i>Bulk CSV</a>
        <a href="products.php" class="btn btn-trunk-outline btn-sm">Catalogue</a>
        <a href="inventory.php" class="btn btn-trunk-outline btn-sm">Inventory</a>
      </div>
    </div>

    <?php if (isset($_GET['pending']) || $vendor['status'] !== 'approved' || $vendor['kyc_status'] !== 'verified'): ?>
      <div class="alert <?= $vendor['kyc_status'] === 'rejected' || $vendor['status'] === 'suspended' ? 'alert-danger' : 'alert-warning' ?> rounded-4 border-0 shadow-sm mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <?php if ($vendor['kyc_status'] === 'rejected'): ?>
              <div class="fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i>KYC Rejected — Action Required</div>
              <div class="small">Reason: <?= e((string) ($vendor['status_reason'] ?: 'Please review and re-upload your KYC documents.')) ?></div>
            <?php elseif ($vendor['status'] === 'suspended'): ?>
              <div class="fw-bold"><i class="bi bi-slash-circle-fill me-2"></i>Account Suspended</div>
              <div class="small">Reason: <?= e((string) ($vendor['status_reason'] ?: 'Please contact TRUNK Admin for details.')) ?></div>
            <?php else: ?>
              <div class="fw-bold"><i class="bi bi-hourglass-split me-2"></i>Application Under Review &amp; KYC Pending</div>
              <div class="small">Our compliance team is reviewing your shop profile and KYC documents. You will be notified once approved.</div>
            <?php endif; ?>
          </div>
          <?php if ($nextIncompleteStep !== null): ?>
            <a href="onboarding.php?step=<?= $nextIncompleteStep ?>" class="btn btn-sm btn-dark rounded-pill px-3">Continue Onboarding</a>
          <?php elseif ($vendor['kyc_status'] === 'rejected'): ?>
            <a href="onboarding.php?step=4" class="btn btn-sm btn-danger rounded-pill px-3">Update KYC Docs</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($nextIncompleteStep !== null): ?>
      <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div>
            <h2 class="h6 fw-bold mb-0">Onboarding Checklist (<?= count($completedSteps) ?>/6 Completed)</h2>
            <div class="small text-muted">Finish all steps to submit your store for verification.</div>
          </div>
          <a href="onboarding.php?step=<?= $nextIncompleteStep ?>" class="btn btn-trunk btn-sm">Resume Step <?= $nextIncompleteStep ?> &rarr;</a>
        </div>
        <div class="row g-2">
          <?php foreach ($stepTitles as $sNum => $sTitle):
            $done = in_array($sNum, $completedSteps, true);
          ?>
            <div class="col-md-4 col-lg-2">
              <a href="<?= $sNum >= 2 ? 'onboarding.php?step=' . $sNum : '#' ?>" class="text-decoration-none">
                <div class="border rounded-3 p-2 small <?= $done ? 'bg-success bg-opacity-10 border-success-subtle text-success' : 'bg-light text-muted' ?>">
                  <i class="bi <?= $done ? 'bi-check-circle-fill' : 'bi-circle' ?> me-1"></i>
                  <span class="fw-semibold"><?= $sNum ?>. <?= e($sTitle) ?></span>
                </div>
              </a>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3"><div class="bg-white border rounded-4 p-3 shadow-sm"><div class="small text-muted">Pending Balance</div><div class="fs-4 fw-bold" style="color:var(--trunk-blue);"><?= money($vendor['pending_balance']) ?></div></div></div>
      <div class="col-6 col-lg-3"><div class="bg-white border rounded-4 p-3 shadow-sm"><div class="small text-muted">Total Settled</div><div class="fs-4 fw-bold text-success"><?= money($vendor['total_settled']) ?></div></div></div>
      <div class="col-6 col-lg-3"><div class="bg-white border rounded-4 p-3 shadow-sm"><div class="small text-muted">Orders / Live Products</div><div class="fs-4 fw-bold"><?= $totalOrders ?> / <?= $activeProds ?></div></div></div>
      <div class="col-6 col-lg-3"><div class="bg-white border rounded-4 p-3 shadow-sm"><div class="small text-muted">Store Rating</div><div class="fs-4 fw-bold text-warning"><?= number_format((float) $revData['avg_r'], 1) ?> &#9733; <span class="small text-muted fs-6">(<?= (int) $revData['cnt'] ?>)</span></div></div></div>
    </div>

    <div class="row g-4 mb-4">
      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-4 shadow-sm h-100">
          <h2 class="h6 fw-bold mb-3">Sales Trend (Last 30 Days)</h2>
          <canvas id="sellerSalesChart" height="110"></canvas>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="bg-white border rounded-4 p-4 shadow-sm h-100">
          <h2 class="h6 fw-bold mb-3">Product Approval Status</h2>
          <canvas id="sellerProdChart" height="200"></canvas>
        </div>
      </div>
    </div>

    <div class="bg-white border rounded-4 p-4 shadow-sm">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 fw-bold mb-0">Recent Settlements</h2>
        <a href="settlements.php" class="btn btn-trunk-outline btn-sm">View All</a>
      </div>
      <?php if (!$settlements): ?>
        <p class="small text-muted mb-0">No settlements yet.</p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm align-middle small mb-0">
            <thead><tr><th>No.</th><th>Amount</th><th>Medium</th><th>Status</th><th>Date</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($settlements as $s): ?>
                <tr>
                  <td class="fw-bold"><?= e($s['settlement_no']) ?></td>
                  <td><?= money($s['amount_npr']) ?></td>
                  <td><?= e(str_replace('_', ' ', ucfirst($s['medium']))) ?></td>
                  <td><span class="badge bg-primary"><?= e($s['status']) ?></span></td>
                  <td><?= e(date('M d, Y', strtotime($s['created_at']))) ?></td>
                  <td><a href="settlement-view.php?id=<?= (int) $s['settlement_id'] ?>" class="btn btn-trunk-outline btn-sm py-0 px-2">View</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <?php if (!empty($sellerAppRelease['apk_path'])): ?>
      <div class="bg-white border rounded-4 p-4 shadow-sm mt-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
          <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.08em;">Authenticated Seller Access Only</div>
          <h3 class="h6 fw-bold mb-1"><i class="bi bi-android2 text-success me-1"></i>Download TRUNK Seller Android App (v<?= e((string) $sellerAppRelease['version_name']) ?>)</h3>
          <div class="small text-muted">Manage products, inventory, buyer chats &amp; settlements directly from your phone.</div>
        </div>
        <a href="../<?= e(ltrim((string) $sellerAppRelease['apk_path'], '/')) ?>" download="trunk-seller-v<?= e((string) $sellerAppRelease['version_name']) ?>.apk" class="btn btn-trunk rounded-pill px-4">
          <i class="bi bi-download me-1"></i>Download Seller APK
        </a>
      </div>
    <?php endif; ?>
  </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(() => {
  const sales = <?= json_encode($salesRows) ?>;
  new Chart(document.getElementById('sellerSalesChart'), {
    type: 'line',
    data: {
      labels: sales.length ? sales.map(r => r.d) : ['No Data'],
      datasets: [{ label: 'Earnings (NPR)', data: sales.length ? sales.map(r => Number(r.total)) : [0], borderColor: '#2E8B57', backgroundColor: 'rgba(46,139,87,.12)', fill: true, tension: .3 }]
    },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
  });

  const pStat = <?= json_encode($prodStatusRows) ?>;
  new Chart(document.getElementById('sellerProdChart'), {
    type: 'doughnut',
    data: {
      labels: pStat.length ? pStat.map(r => r.approval_status) : ['none'],
      datasets: [{ data: pStat.length ? pStat.map(r => Number(r.cnt)) : [1], backgroundColor: ['#2E8B57', '#F59E0B', '#EF4444'] }]
    }
  });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
