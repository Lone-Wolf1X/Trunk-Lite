<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];

$vStmt = $pdo->prepare('SELECT business_name, total_earnings, total_settled, pending_balance FROM vendors WHERE vendor_id = ? LIMIT 1');
$vStmt->execute([$vid]);
$vendor = $vStmt->fetch(PDO::FETCH_ASSOC) ?: ['business_name' => 'Seller', 'total_earnings' => 0, 'total_settled' => 0, 'pending_balance' => 0];
$pendingBal = (float) ($vendor['pending_balance'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'request_payout') {
        $reqAmount = round((float) ($_POST['amount_npr'] ?? 0), 2);
        $medium = trim((string) ($_POST['medium'] ?? 'bank_transfer'));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $allowedMed = ['bank_transfer', 'esewa', 'khalti', 'connect_ips', 'cheque', 'cash'];
        if (!in_array($medium, $allowedMed, true)) {
            $medium = 'bank_transfer';
        }
        if ($reqAmount <= 0) {
            flash('error', 'Please enter a valid settlement amount greater than 0.');
            redirect('settlements.php');
        }
        if ($reqAmount > $pendingBal + 0.01) {
            flash('error', 'Requested amount exceeds your available pending balance (' . money($pendingBal) . ').');
            redirect('settlements.php');
        }
        $pdo->prepare(
            'INSERT INTO settlement_requests (vendor_id, amount_npr, medium, notes, status)
             VALUES (?, ?, ?, ?, "pending")'
        )->execute([$vid, $reqAmount, $medium, $notes !== '' ? $notes : null]);

        $reqId = (int) $pdo->lastInsertId();
        notify_panel('admin', null, 'settlement_request', 'Seller Payout Request', ($vendor['business_name'] ?? 'Seller') . ' requested ' . money($reqAmount) . ' (' . strtoupper($medium) . ')', '/admin/settlements.php');
        log_audit('seller', $vid, 'seller_settlement_requested', "Requested payout #{$reqId} for " . money($reqAmount), 'settlement_requests', $reqId);
        flash('success', 'Instant settlement request submitted (' . money($reqAmount) . '). Admin will process your payout shortly!');
        redirect('settlements.php');
    }
}

$reqRows = [];
try {
    $rSt = $pdo->prepare('SELECT * FROM settlement_requests WHERE vendor_id = ? ORDER BY request_id DESC');
    $rSt->execute([$vid]);
    $reqRows = $rSt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$stmt = $pdo->prepare('SELECT * FROM settlements WHERE vendor_id = ? ORDER BY created_at DESC');
$stmt->execute([$vid]);
$settlements = $stmt->fetchAll();

$pageTitle = 'My Settlements — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Zero Waiting Days</div>
        <h1 class="h3 fw-bold mb-0">My <span class="text-trunk-gradient">Settlements &amp; Payouts</span></h1>
      </div>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-md-4">
        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <div class="small text-muted">Available Pending Balance</div>
          <div class="fs-4 fw-bold text-success"><?= money($pendingBal) ?></div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <div class="small text-muted">Total Earnings (Delivered)</div>
          <div class="fs-4 fw-bold" style="color:var(--trunk-blue);"><?= money((float) ($vendor['total_earnings'] ?? 0)) ?></div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="bg-white border rounded-4 p-3 shadow-sm">
          <div class="small text-muted">Total Settled</div>
          <div class="fs-4 fw-bold text-dark"><?= money((float) ($vendor['total_settled'] ?? 0)) ?></div>
        </div>
      </div>
    </div>

    <div class="row g-4 mb-4">
      <div class="col-lg-5">
        <form method="post" action="settlements.php" class="bg-white border rounded-4 p-4 shadow-sm d-grid gap-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="request_payout">
          <h2 class="h5 fw-bold mb-0">Request Instant Settlement</h2>
          <p class="small text-muted mb-0">Request payout anytime for delivered orders — no mandatory waiting days.</p>
          <div>
            <label class="form-label small fw-semibold">Amount (NPR) *</label>
            <input type="number" step="0.01" min="1" max="<?= e(number_format($pendingBal, 2, '.', '')) ?>" name="amount_npr" value="<?= e(number_format($pendingBal, 2, '.', '')) ?>" class="form-control rounded-3" <?= $pendingBal <= 0 ? 'disabled' : 'required' ?>>
          </div>
          <div>
            <label class="form-label small fw-semibold">Preferred Payout Medium</label>
            <select name="medium" class="form-select rounded-3">
              <option value="bank_transfer">Bank Transfer</option>
              <option value="esewa">eSewa</option>
              <option value="khalti">Khalti</option>
              <option value="connect_ips">ConnectIPS</option>
            </select>
          </div>
          <div>
            <label class="form-label small fw-semibold">Note (optional)</label>
            <input type="text" name="notes" placeholder="e.g. Urgent stock restock payout" class="form-control rounded-3">
          </div>
          <button type="submit" class="btn btn-trunk" <?= $pendingBal <= 0 ? 'disabled' : '' ?>>
            <i class="bi bi-send-check me-1"></i>Request Payout Now
          </button>
        </form>
      </div>

      <div class="col-lg-7">
        <div class="bg-white border rounded-4 p-4 shadow-sm h-100">
          <h2 class="h5 fw-bold mb-3">My Payout Requests</h2>
          <?php if (!$reqRows): ?>
            <div class="text-muted small py-4 text-center">No payout requests submitted yet.</div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table align-middle small mb-0">
                <thead><tr><th>#</th><th>Amount</th><th>Medium</th><th>Status</th><th>Date</th></tr></thead>
                <tbody>
                  <?php foreach ($reqRows as $rq): ?>
                    <tr>
                      <td>#<?= (int) $rq['request_id'] ?></td>
                      <td class="fw-bold"><?= money($rq['amount_npr']) ?></td>
                      <td><?= e(str_replace('_', ' ', strtoupper((string) $rq['medium']))) ?></td>
                      <td>
                        <span class="badge <?= $rq['status'] === 'paid' ? 'bg-success' : ($rq['status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?>">
                          <?= e(ucfirst((string) $rq['status'])) ?>
                        </span>
                      </td>
                      <td><?= e(date('M d, Y', strtotime((string) $rq['created_at']))) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <h2 class="h5 fw-bold mb-3">Received Settlements</h2>
      <div class="table-responsive">
        <table class="table align-middle small mb-0">
          <thead><tr><th>Settlement No</th><th>Amount</th><th>Medium</th><th>Ref No</th><th>Status</th><th>Date</th><th>Proof</th><th></th></tr></thead>
          <tbody>
            <?php if (!$settlements): ?>
              <tr><td colspan="8" class="text-center text-muted py-4">No settlements received yet.</td></tr>
            <?php else: ?>
              <?php foreach ($settlements as $s): ?>
                <tr>
                  <td class="fw-bold"><?= e($s['settlement_no']) ?></td>
                  <td class="fw-bold"><?= money($s['amount_npr']) ?></td>
                  <td><?= e(str_replace('_', ' ', ucfirst($s['medium']))) ?></td>
                  <td><code><?= e($s['reference_no'] ?: '-') ?></code></td>
                  <td><span class="badge bg-primary"><?= e(ucfirst($s['status'])) ?></span></td>
                  <td><?= e(date('M d, Y', strtotime($s['created_at']))) ?></td>
                  <td><a href="../<?= e($s['proof_path']) ?>" target="_blank" rel="noopener">View Proof</a></td>
                  <td><a href="settlement-view.php?id=<?= (int) $s['settlement_id'] ?>" class="btn btn-trunk-outline btn-sm py-0 px-2">Open</a></td>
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
