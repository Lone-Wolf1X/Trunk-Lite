<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $kycId = (int) ($_POST['kyc_id'] ?? 0);
    $vid = (int) ($_POST['vendor_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'verify' && $kycId > 0 && $vid > 0) {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE seller_kyc SET status = "verified", verified_by = ?, verified_at = NOW(), rejection_reason = NULL WHERE kyc_id = ?')
            ->execute([$adminId, $kycId]);
        $pdo->prepare('UPDATE vendors SET kyc_status = "verified", status = "approved" WHERE vendor_id = ?')
            ->execute([$vid]);
        notify_panel('seller', $vid, 'kyc_verified', 'KYC Verified & Account Approved', 'You can now login and list products in your assigned categories.', '/seller/login.php');
        log_audit('admin', $adminId, 'kyc_verified', "Verified KYC #{$kycId} and approved vendor #{$vid}");
        $pdo->commit();
        flash('success', 'KYC verified and Seller approved!');
    } elseif ($action === 'reject' && $kycId > 0 && $vid > 0) {
        $reason = trim((string) ($_POST['rejection_reason'] ?? 'Incomplete KYC documents'));
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE seller_kyc SET status = "rejected", verified_by = ?, verified_at = NOW(), rejection_reason = ? WHERE kyc_id = ?')
            ->execute([$adminId, $reason, $kycId]);
        $pdo->prepare('UPDATE vendors SET kyc_status = "rejected" WHERE vendor_id = ?')
            ->execute([$vid]);
        log_audit('admin', $adminId, 'kyc_rejected', "Rejected KYC #{$kycId}: {$reason}");
        $pdo->commit();
        flash('error', 'KYC rejected.');
    }
    redirect('kyc-review.php');
}

$rows = $pdo->query(
    'SELECT k.*, v.business_name, v.owner_name, v.phone, v.status AS vendor_status,
            saa.accepted_at, saa.ip_address
     FROM seller_kyc k
     JOIN vendors v ON k.vendor_id = v.vendor_id
     LEFT JOIN seller_agreement_acceptance saa ON saa.vendor_id = v.vendor_id
     ORDER BY FIELD(k.status, "submitted", "pending", "verified", "rejected"), k.created_at DESC'
)->fetchAll();

$pageTitle = 'Seller KYC Review — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <h1 class="h3 fw-bold mb-4">Seller KYC <span class="text-trunk-gradient">Compliance Review</span></h1>

    <?php if (!$rows): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm"><p class="text-muted mb-0">No KYC submissions yet.</p></div>
    <?php else: ?>
      <div class="d-grid gap-3">
        <?php foreach ($rows as $r): ?>
          <div class="bg-white border rounded-4 p-4 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 pb-3 border-bottom">
              <div>
                <div class="fw-bold fs-5"><?= e($r['business_name']) ?> <span class="badge bg-light text-dark border text-uppercase"><?= e($r['seller_type']) ?></span></div>
                <div class="small text-muted"><?= e($r['owner_name']) ?> &middot; <?= e($r['phone']) ?> &middot; PAN: <code><?= e($r['pan_no']) ?></code></div>
                <div class="small text-muted">Bank: <?= e($r['bank_name']) ?> (<?= e($r['bank_account_no']) ?>) &middot; Agreement accepted: <?= e($r['accepted_at'] ?? 'N/A') ?> (IP: <?= e($r['ip_address'] ?? '-') ?>)</div>
              </div>
              <span class="badge <?= $r['status'] === 'verified' ? 'bg-success' : ($r['status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?> text-uppercase"><?= e($r['status']) ?></span>
            </div>

            <div class="d-flex flex-wrap gap-2 my-3 small">
              <?php foreach (['pan_doc' => 'PAN Card', 'citizenship_front' => 'Citizenship Front', 'citizenship_back' => 'Citizenship Back', 'company_reg_doc' => 'Company Reg', 'vat_cert_doc' => 'VAT Cert', 'address_proof_url' => 'Address Proof', 'photo_url' => 'Photo'] as $col => $lbl): ?>
                <?php if (!empty($r[$col])): ?>
                  <a href="../<?= e($r[$col]) ?>" target="_blank" rel="noopener" class="btn btn-trunk-outline btn-sm py-0 px-2"><i class="bi bi-file-earmark-check me-1"></i><?= e($lbl) ?></a>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>

            <?php if ($r['status'] !== 'verified'): ?>
              <div class="d-flex flex-wrap gap-2">
                <form method="post" action="kyc-review.php" class="m-0">
                  <?= csrf_field() ?>
                  <input type="hidden" name="kyc_id" value="<?= (int) $r['kyc_id'] ?>">
                  <input type="hidden" name="vendor_id" value="<?= (int) $r['vendor_id'] ?>">
                  <input type="hidden" name="action" value="verify">
                  <button type="submit" class="btn btn-success btn-sm">Verify KYC &amp; Approve Seller</button>
                </form>
                <form method="post" action="kyc-review.php" class="d-flex gap-2 m-0">
                  <?= csrf_field() ?>
                  <input type="hidden" name="kyc_id" value="<?= (int) $r['kyc_id'] ?>">
                  <input type="hidden" name="vendor_id" value="<?= (int) $r['vendor_id'] ?>">
                  <input type="hidden" name="action" value="reject">
                  <input type="text" name="rejection_reason" placeholder="Rejection reason..." class="form-control form-control-sm" required>
                  <button type="submit" class="btn btn-outline-danger btn-sm">Reject</button>
                </form>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
