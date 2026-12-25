<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();
$totalRev = (float) $pdo->query('SELECT COALESCE(SUM(total_npr), 0) FROM orders WHERE order_status <> "cancelled"')->fetchColumn();
$ordersCount = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$pendingVerify = (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE payment_status = "under_verification"')->fetchColumn();
$pendingProducts = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE approval_status = "pending"')->fetchColumn();
$disputedStl = (int) $pdo->query('SELECT COUNT(*) FROM settlements WHERE status = "disputed"')->fetchColumn();
$pendingStlAmt = (float) $pdo->query('SELECT COALESCE(SUM(amount_npr), 0) FROM settlements WHERE status IN ("pending","processing")')->fetchColumn();
$pendingReviews = (int) $pdo->query('SELECT COUNT(*) FROM product_reviews WHERE status IN ("pending","flagged")')->fetchColumn();
$activeCampaigns = (int) $pdo->query('SELECT COUNT(*) FROM campaigns WHERE is_active = 1')->fetchColumn();
$pendingSellers = (int) $pdo->query('SELECT COUNT(*) FROM vendors WHERE status = "pending"')->fetchColumn();
$pendingKyc = (int) $pdo->query('SELECT COUNT(*) FROM vendors WHERE kyc_status = "pending"')->fetchColumn();
$netComm = (float) $pdo->query('SELECT COALESCE(SUM(commission_npr), 0) FROM order_items WHERE earnings_credited = 1')->fetchColumn();

$revTrend = $pdo->query('SELECT DATE(created_at) d, SUM(total_npr) t FROM orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY d ASC')->fetchAll();
$ordDist = $pdo->query('SELECT order_status s, COUNT(*) c FROM orders GROUP BY order_status')->fetchAll();

$pageTitle = 'Admin Dashboard — TRUNK';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Admin Panel</div>
        <h1 class="h3 fw-bold mb-0">TRUNK <span class="text-trunk-gradient">Command Center</span></h1>
      </div>
      <div class="d-flex gap-2">
        <a href="settlement-new.php" class="btn btn-trunk btn-sm">+ New Settlement</a>
        <a href="campaigns.php" class="btn btn-trunk-outline btn-sm">+ Campaign</a>
      </div>
    </div>

    <?php if ($disputedStl > 0): ?>
      <div class="alert alert-danger rounded-4 d-flex justify-content-between align-items-center mb-4">
        <span><i class="bi bi-exclamation-octagon-fill me-2"></i><strong><?= $disputedStl ?> Disputed Settlement(s)</strong> need immediate resolution!</span>
        <a href="settlements.php?status=disputed" class="btn btn-danger btn-sm rounded-pill">Resolve</a>
      </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3"><div class="bg-white border rounded-4 p-3 shadow-sm"><div class="small text-muted">Total Revenue</div><div class="fs-4 fw-bold" style="color:var(--trunk-blue);"><?= money($totalRev) ?></div></div></div>
      <div class="col-6 col-lg-3"><div class="bg-white border rounded-4 p-3 shadow-sm"><div class="small text-muted">Orders / Verify Queue</div><div class="fs-4 fw-bold"><?= $ordersCount ?> <span class="badge bg-warning text-dark fs-6"><?= $pendingVerify ?></span></div></div></div>
      <div class="col-6 col-lg-3"><div class="bg-white border rounded-4 p-3 shadow-sm"><div class="small text-muted">Net Commission</div><div class="fs-4 fw-bold text-success"><?= money($netComm) ?></div></div></div>
      <div class="col-6 col-lg-3"><div class="bg-white border rounded-4 p-3 shadow-sm"><div class="small text-muted">Processing Payouts</div><div class="fs-4 fw-bold" style="color:var(--trunk-emerald);"><?= money($pendingStlAmt) ?></div></div></div>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-6 col-md-3">
        <a href="products.php?status=pending" class="card border rounded-4 p-3 text-decoration-none shadow-sm">
          <div class="small text-muted">Pending Product Reviews</div>
          <div class="fs-4 fw-bold text-warning"><?= $pendingProducts ?></div>
        </a>
      </div>
      <div class="col-6 col-md-3">
        <a href="reviews.php" class="card border rounded-4 p-3 text-decoration-none shadow-sm">
          <div class="small text-muted">Pending Customer Reviews</div>
          <div class="fs-4 fw-bold" style="color:var(--trunk-blue);"><?= $pendingReviews ?></div>
        </a>
      </div>
      <div class="col-6 col-md-3">
        <a href="campaigns.php" class="card border rounded-4 p-3 text-decoration-none shadow-sm">
          <div class="small text-muted">Active Campaigns</div>
          <div class="fs-4 fw-bold text-success"><?= $activeCampaigns ?></div>
        </a>
      </div>
      <div class="col-6 col-md-3">
        <a href="seller-hub.php#pending" class="card border rounded-4 p-3 text-decoration-none shadow-sm">
          <div class="small text-muted">Seller Hub (Pending / KYC)</div>
          <div class="fs-4 fw-bold" style="color:var(--trunk-emerald);"><?= $pendingSellers ?> <span class="fs-6 text-muted fw-normal">/ <?= $pendingKyc ?> KYC</span></div>
        </a>
      </div>
    </div>

    <div class="row g-4">
      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-4 shadow-sm h-100">
          <h2 class="h6 fw-bold mb-3">Revenue (Last 30 Days)</h2>
          <canvas id="adminRevChart" height="110"></canvas>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="bg-white border rounded-4 p-4 shadow-sm h-100">
          <h2 class="h6 fw-bold mb-3">Order Status Distribution</h2>
          <canvas id="adminOrdChart" height="200"></canvas>
        </div>
      </div>
    </div>
  </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(() => {
  const rev = <?= json_encode($revTrend) ?>;
  new Chart(document.getElementById('adminRevChart'), {
    type: 'line',
    data: {
      labels: rev.length ? rev.map(r => r.d) : ['No Data'],
      datasets: [{ label: 'Revenue (NPR)', data: rev.length ? rev.map(r => Number(r.t)) : [0], borderColor: '#2E8B57', backgroundColor: 'rgba(46,139,87,.12)', fill: true, tension: .3 }]
    },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
  });

  const dist = <?= json_encode($ordDist) ?>;
  new Chart(document.getElementById('adminOrdChart'), {
    type: 'doughnut',
    data: {
      labels: dist.length ? dist.map(r => r.s) : ['none'],
      datasets: [{ data: dist.length ? dist.map(r => Number(r.c)) : [1], backgroundColor: ['#F59E0B', '#3B82F6', '#8B5CF6', '#10B981', '#2E8B57', '#EF4444', '#6B7280'] }]
    }
  });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
