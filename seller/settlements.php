<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_seller();

$vid = (int) $_SESSION['vendor_id'];
$stmt = db()->prepare('SELECT * FROM settlements WHERE vendor_id = ? ORDER BY created_at DESC');
$stmt->execute([$vid]);
$settlements = $stmt->fetchAll();

$pageTitle = 'My Settlements — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <h1 class="h3 fw-bold mb-4">My <span class="text-trunk-gradient">Settlements</span></h1>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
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
