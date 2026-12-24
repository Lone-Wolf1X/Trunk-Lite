<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$id = (int) ($_GET['id'] ?? $_POST['settlement_id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM settlements WHERE settlement_id = ? AND vendor_id = ? LIMIT 1');
$stmt->execute([$id, $vid]);
$stl = $stmt->fetch();

if (!$stl) {
    flash('error', 'Settlement not found.');
    redirect('settlements.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'confirm' && $stl['status'] === 'processing') {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE settlements SET status = "completed", seller_confirmed_at = NOW() WHERE settlement_id = ? AND vendor_id = ?')
            ->execute([$id, $vid]);
        $pdo->prepare('UPDATE vendors SET total_settled = total_settled + ? WHERE vendor_id = ?')
            ->execute([(float) $stl['amount_npr'], $vid]);
        log_audit('seller', $vid, 'settlement_confirmed', "Seller confirmed {$stl['settlement_no']}");
        $pdo->commit();
        flash('success', 'Thank you! Settlement confirmed as received.');
        redirect('settlement-view.php?id=' . $id);
    }

    if ($action === 'dispute' && $stl['status'] === 'processing') {
        $reason = trim((string) ($_POST['dispute_reason'] ?? ''));
        if ($reason === '') {
            flash('error', 'Please enter a reason for the dispute.');
            redirect('settlement-view.php?id=' . $id);
        }
        $pdo->prepare('UPDATE settlements SET status = "disputed", dispute_reason = ? WHERE settlement_id = ? AND vendor_id = ?')
            ->execute([$reason, $id, $vid]);
        log_audit('seller', $vid, 'settlement_disputed', "Seller disputed {$stl['settlement_no']}: {$reason}");
        flash('error', 'Dispute raised. TRUNK Admin has been notified.');
        redirect('settlement-view.php?id=' . $id);
    }
}

$isPdf = str_ends_with(strtolower($stl['proof_path']), '.pdf');
$pageTitle = $stl['settlement_no'] . ' — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4" style="max-width:920px;">
    <p class="small mb-2"><a href="settlements.php" class="text-decoration-none">&larr; Back to Settlements</a></p>

    <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 pb-3 border-bottom">
        <div>
          <h1 class="h4 fw-bold mb-1"><?= e($stl['settlement_no']) ?></h1>
          <div class="small text-muted">Medium: <?= e(str_replace('_', ' ', ucfirst($stl['medium']))) ?> &middot; Ref: <code><?= e($stl['reference_no'] ?: '-') ?></code></div>
        </div>
        <div class="text-end">
          <div class="fs-4 fw-bold" style="color:var(--trunk-emerald);"><?= money($stl['amount_npr']) ?></div>
          <span class="badge bg-primary text-uppercase"><?= e($stl['status']) ?></span>
        </div>
      </div>

      <?php if ($stl['status'] === 'processing'): ?>
        <div class="mt-3 d-flex flex-wrap gap-2">
          <form method="post" action="settlement-view.php" class="m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="settlement_id" value="<?= $id ?>">
            <input type="hidden" name="action" value="confirm">
            <button type="submit" class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>Confirm Payment Received</button>
          </form>
          <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#disputeModal">Raise Dispute</button>
        </div>
      <?php endif; ?>
    </div>

    <div class="bg-white border rounded-4 p-4 shadow-sm">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 fw-bold mb-0">Admin Payment Proof</h2>
        <a href="../<?= e($stl['proof_path']) ?>" download class="btn btn-trunk-outline btn-sm"><i class="bi bi-download me-1"></i>Download Proof</a>
      </div>
      <?php if ($isPdf): ?>
        <iframe src="../<?= e($stl['proof_path']) ?>" class="w-100 rounded-3 border" style="height:480px;"></iframe>
      <?php else: ?>
        <img src="../<?= e($stl['proof_path']) ?>" alt="Settlement Proof" class="img-fluid rounded-3 border">
      <?php endif; ?>
    </div>
  </div>
</section>

<div class="modal fade" id="disputeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="settlement-view.php" class="modal-content rounded-4">
      <?= csrf_field() ?>
      <input type="hidden" name="settlement_id" value="<?= $id ?>">
      <input type="hidden" name="action" value="dispute">
      <div class="modal-header"><h5 class="modal-title">Raise Settlement Dispute</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <textarea name="dispute_reason" rows="3" class="form-control" placeholder="Explain the issue (e.g. amount not received, wrong account)..." required></textarea>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-danger">Submit Dispute</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
