<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();
$adminId = (int) ($_SESSION['admin_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $reqId = (int) ($_POST['request_id'] ?? 0);
    if ($reqId > 0 && in_array($action, ['approve_req', 'reject_req', 'mark_paid_req'], true)) {
        $newStatus = $action === 'approve_req' ? 'approved' : ($action === 'mark_paid_req' ? 'paid' : 'rejected');
        $pdo->prepare('UPDATE settlement_requests SET status = ?, admin_notes = ?, processed_by = ?, processed_at = NOW() WHERE request_id = ?')
            ->execute([$newStatus, trim((string) ($_POST['admin_notes'] ?? '')) ?: null, $adminId, $reqId]);
        log_audit('admin', $adminId, 'settlement_request_' . $newStatus, "Updated seller payout request #{$reqId} to {$newStatus}", 'settlement_requests', $reqId);
        flash('success', "Seller payout request #{$reqId} marked as {$newStatus}.");
        redirect('settlements.php');
    }
}

$pendingRequests = [];
try {
    $pendingRequests = $pdo->query(
        "SELECT sr.*, v.business_name, v.pending_balance
         FROM settlement_requests sr
         JOIN vendors v ON v.vendor_id = sr.vendor_id
         WHERE sr.status IN ('pending', 'approved')
         ORDER BY sr.request_id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
$status = trim((string) ($_GET['status'] ?? ''));
$medium = trim((string) ($_GET['medium'] ?? ''));
$vendorId = (int) ($_GET['vendor_id'] ?? 0);

$sql = 'SELECT s.*, v.business_name FROM settlements s JOIN vendors v ON s.vendor_id = v.vendor_id WHERE 1=1';
$params = [];
if ($status !== '') {
    $sql .= ' AND s.status = ?';
    $params[] = $status;
}
if ($medium !== '') {
    $sql .= ' AND s.medium = ?';
    $params[] = $medium;
}
if ($vendorId > 0) {
    $sql .= ' AND s.vendor_id = ?';
    $params[] = $vendorId;
}
$sql .= ' ORDER BY s.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$settlements = $stmt->fetchAll();

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="trunk_settlements_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Settlement No', 'Seller', 'Amount NPR', 'Medium', 'Status', 'Reference No', 'Created At']);
    foreach ($settlements as $s) {
        fputcsv($out, [$s['settlement_no'], $s['business_name'], $s['amount_npr'], $s['medium'], $s['status'], $s['reference_no'], $s['created_at']]);
    }
    fclose($out);
    exit;
}

$sellers = $pdo->query('SELECT vendor_id, business_name FROM vendors ORDER BY business_name ASC')->fetchAll();
$disputedCount = (int) $pdo->query('SELECT COUNT(*) FROM settlements WHERE status = "disputed"')->fetchColumn();

$badgeMap = [
    'pending' => 'bg-warning text-dark',
    'processing' => 'bg-primary',
    'completed' => 'bg-success',
    'failed' => 'bg-danger',
    'rejected' => 'bg-danger',
    'disputed' => 'bg-dark',
];

$pageTitle = 'Settlements — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Funds &amp; Payouts</div>
        <h1 class="h3 fw-bold mb-0">Manual <span class="text-trunk-gradient">Settlements</span></h1>
      </div>
      <div class="d-flex gap-2">
        <a href="settlements.php?export=csv&status=<?= urlencode($status) ?>&medium=<?= urlencode($medium) ?>&vendor_id=<?= $vendorId ?>" class="btn btn-trunk-outline btn-sm">
          <i class="bi bi-download me-1"></i>Export CSV
        </a>
        <a href="settlement-new.php" class="btn btn-trunk btn-sm"><i class="bi bi-plus-lg me-1"></i>New Settlement</a>
      </div>
    </div>

    <?php if ($disputedCount > 0): ?>
      <div class="alert alert-danger rounded-4 d-flex justify-content-between align-items-center">
        <span><i class="bi bi-exclamation-triangle-fill me-2"></i><strong><?= $disputedCount ?> Disputed Settlement(s)</strong> require admin attention!</span>
        <a href="settlements.php?status=disputed" class="btn btn-danger btn-sm rounded-pill">View Disputed</a>
      </div>
    <?php endif; ?>

    <?php if ($pendingRequests): ?>
      <div class="bg-white border border-success-subtle rounded-4 p-4 shadow-sm mb-4">
        <h2 class="h6 fw-bold text-success mb-3"><i class="bi bi-lightning-charge-fill me-1"></i>Instant Seller Payout Requests (<?= count($pendingRequests) ?>)</h2>
        <div class="table-responsive">
          <table class="table align-middle small mb-0">
            <thead><tr><th>#</th><th>Seller</th><th>Requested</th><th>Medium</th><th>Status</th><th class="text-end">Action</th></tr></thead>
            <tbody>
              <?php foreach ($pendingRequests as $pr): ?>
                <tr>
                  <td>#<?= (int) $pr['request_id'] ?></td>
                  <td class="fw-semibold"><?= e((string) $pr['business_name']) ?> <span class="text-muted">(Bal: <?= money($pr['pending_balance']) ?>)</span></td>
                  <td class="fw-bold text-success"><?= money($pr['amount_npr']) ?></td>
                  <td><?= e(str_replace('_', ' ', strtoupper((string) $pr['medium']))) ?></td>
                  <td><span class="badge bg-warning text-dark"><?= e(ucfirst((string) $pr['status'])) ?></span></td>
                  <td class="text-end">
                    <a href="settlement-new.php?vendor_id=<?= (int) $pr['vendor_id'] ?>&amount=<?= urlencode((string) $pr['amount_npr']) ?>" class="btn btn-sm btn-trunk rounded-pill py-0 px-2">Pay Now</a>
                    <form method="post" action="settlements.php" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="request_id" value="<?= (int) $pr['request_id'] ?>">
                      <button type="submit" name="action" value="mark_paid_req" class="btn btn-sm btn-outline-success rounded-pill py-0 px-2">Mark Paid</button>
                      <button type="submit" name="action" value="reject_req" class="btn btn-sm btn-outline-danger rounded-pill py-0 px-2">Reject</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <form method="get" action="settlements.php" class="bg-white border rounded-4 p-3 mb-4 d-flex flex-wrap gap-2 shadow-sm">
      <select name="vendor_id" class="form-select form-select-sm rounded-pill" style="width:auto;">
        <option value="0">All Sellers</option>
        <?php foreach ($sellers as $sl): ?>
          <option value="<?= (int) $sl['vendor_id'] ?>" <?= $vendorId === (int) $sl['vendor_id'] ? 'selected' : '' ?>><?= e($sl['business_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="medium" class="form-select form-select-sm rounded-pill" style="width:auto;">
        <option value="">All Mediums</option>
        <?php foreach (['cheque', 'online_transfer', 'connect_ips', 'esewa', 'khalti', 'bank_deposit', 'cash'] as $m): ?>
          <option value="<?= e($m) ?>" <?= $medium === $m ? 'selected' : '' ?>><?= e(str_replace('_', ' ', ucfirst($m))) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="status" class="form-select form-select-sm rounded-pill" style="width:auto;">
        <option value="">All Status</option>
        <?php foreach (['pending', 'processing', 'completed', 'failed', 'rejected', 'disputed'] as $st): ?>
          <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-trunk btn-sm">Filter</button>
    </form>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <div class="table-responsive">
        <table class="table align-middle mb-0 small">
          <thead>
            <tr>
              <th>Settlement No</th>
              <th>Seller</th>
              <th>Amount</th>
              <th>Medium</th>
              <th>Reference</th>
              <th>Status</th>
              <th>Date</th>
              <th>Proof</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$settlements): ?>
              <tr><td colspan="9" class="text-center text-muted py-4">No settlements found.</td></tr>
            <?php else: ?>
              <?php foreach ($settlements as $s): ?>
                <tr>
                  <td class="fw-bold" style="color:var(--trunk-blue);"><?= e($s['settlement_no']) ?></td>
                  <td><?= e($s['business_name']) ?></td>
                  <td class="fw-bold"><?= money($s['amount_npr']) ?></td>
                  <td><span class="badge bg-light text-dark border text-uppercase"><?= e(str_replace('_', ' ', $s['medium'])) ?></span></td>
                  <td><code><?= e($s['reference_no'] ?: '-') ?></code></td>
                  <td><span class="badge <?= $badgeMap[$s['status']] ?? 'bg-secondary' ?>"><?= e(ucfirst($s['status'])) ?></span></td>
                  <td><?= e(date('M d, Y', strtotime($s['created_at']))) ?></td>
                  <td><a href="../<?= e($s['proof_path']) ?>" target="_blank" rel="noopener">View Proof</a></td>
                  <td><a href="settlement-view.php?id=<?= (int) $s['settlement_id'] ?>" class="btn btn-trunk-outline btn-sm py-0 px-2">Details</a></td>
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
