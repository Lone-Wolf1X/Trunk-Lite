<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];
$id = (int) ($_GET['id'] ?? $_POST['settlement_id'] ?? 0);

$stmt = $pdo->prepare('SELECT s.*, v.business_name, v.owner_name, v.phone FROM settlements s JOIN vendors v ON s.vendor_id = v.vendor_id WHERE s.settlement_id = ? LIMIT 1');
$stmt->execute([$id]);
$stl = $stmt->fetch();

if (!$stl) {
    flash('error', 'Settlement not found.');
    redirect('settlements.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'mark_completed' && $stl['status'] !== 'completed') {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE settlements SET status = "completed" WHERE settlement_id = ?')->execute([$id]);
        $pdo->prepare('UPDATE vendors SET total_settled = total_settled + ? WHERE vendor_id = ?')->execute([(float) $stl['amount_npr'], (int) $stl['vendor_id']]);
        log_audit('admin', $adminId, 'settlement_completed', "Marked {$stl['settlement_no']} completed");
        $pdo->commit();
        flash('success', 'Settlement marked completed.');
    } elseif ($action === 'mark_failed' && !in_array($stl['status'], ['completed', 'failed'], true)) {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE settlements SET status = "failed" WHERE settlement_id = ?')->execute([$id]);
        // Restore pending_balance & unsettle items
        $pdo->prepare('UPDATE vendors SET pending_balance = pending_balance + ? WHERE vendor_id = ?')->execute([(float) $stl['amount_npr'], (int) $stl['vendor_id']]);
        $pdo->prepare('UPDATE order_items SET is_settled = 0, settlement_id = NULL WHERE settlement_id = ?')->execute([$id]);
        log_audit('admin', $adminId, 'settlement_failed', "Marked {$stl['settlement_no']} failed and restored pending balance");
        $pdo->commit();
        flash('success', 'Settlement marked failed and pending balance restored.');
    }
    redirect('settlement-view.php?id=' . $id);
}

$isPdf = str_ends_with(strtolower($stl['proof_path']), '.pdf');
$pageTitle = $stl['settlement_no'] . ' — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4" style="max-width:960px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <a href="settlements.php" class="text-decoration-none small">&larr; Back to Settlements</a>
      <button onclick="window.print()" class="btn btn-trunk-outline btn-sm"><i class="bi bi-printer me-1"></i>Print Receipt</button>
    </div>

    <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 pb-3 border-bottom">
        <div>
          <h1 class="h4 fw-bold mb-1"><?= e($stl['settlement_no']) ?></h1>
          <div class="small text-muted"><?= e($stl['business_name']) ?> (<?= e($stl['owner_name']) ?> &middot; <?= e($stl['phone']) ?>)</div>
        </div>
        <div class="text-end">
          <div class="fs-4 fw-bold" style="color:var(--trunk-emerald);"><?= money($stl['amount_npr']) ?></div>
          <span class="badge bg-primary text-uppercase"><?= e($stl['status']) ?></span>
        </div>
      </div>

      <div class="row g-3 mt-2 small">
        <div class="col-md-6">
          <div><strong>Medium:</strong> <?= e(str_replace('_', ' ', ucfirst($stl['medium']))) ?></div>
          <div><strong>Reference No:</strong> <code><?= e($stl['reference_no'] ?: '-') ?></code></div>
          <div><strong>Bank:</strong> <?= e($stl['bank_name'] ?: '-') ?></div>
          <div><strong>Transaction Date:</strong> <?= e($stl['transaction_date'] ?: '-') ?></div>
          <?php if (!empty($stl['dispute_reason'])): ?>
            <div class="alert alert-danger mt-2 mb-0"><strong>Seller Dispute:</strong> <?= e($stl['dispute_reason']) ?></div>
          <?php endif; ?>
        </div>
        <div class="col-md-6">
          <div><strong>Notes:</strong> <?= e($stl['notes'] ?: '-') ?></div>
          <div><strong>Seller Confirmed At:</strong> <?= e($stl['seller_confirmed_at'] ?: 'Pending') ?></div>
          <div class="mt-3 d-flex gap-2">
            <?php if (in_array($stl['status'], ['processing', 'disputed'], true)): ?>
              <form method="post" action="settlement-view.php" class="m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="settlement_id" value="<?= $id ?>">
                <input type="hidden" name="action" value="mark_completed">
                <button type="submit" class="btn btn-success btn-sm">Mark Completed</button>
              </form>
              <form method="post" action="settlement-view.php" class="m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="settlement_id" value="<?= $id ?>">
                <input type="hidden" name="action" value="mark_failed">
                <button type="submit" class="btn btn-outline-danger btn-sm">Mark Failed (Restore Balance)</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

    <div class="bg-white border rounded-4 p-4 shadow-sm">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 fw-bold mb-0">Settlement Proof</h2>
        <a href="../<?= e($stl['proof_path']) ?>" download class="btn btn-trunk-outline btn-sm"><i class="bi bi-download me-1"></i>Download</a>
      </div>
      <?php if ($isPdf): ?>
        <iframe src="../<?= e($stl['proof_path']) ?>" class="w-100 rounded-3 border" style="height:480px;"></iframe>
      <?php else: ?>
        <img src="../<?= e($stl['proof_path']) ?>" alt="Settlement Proof" class="img-fluid rounded-3 border">
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
