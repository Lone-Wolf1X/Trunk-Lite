<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
if (is_file(__DIR__ . '/../api/v1/helpers/fcm_helper.php')) {
    require_once __DIR__ . '/../api/v1/helpers/fcm_helper.php';
}
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $kycId = (int) ($_POST['kyc_id'] ?? 0);
    $vid = (int) ($_POST['vendor_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    if ($vid > 0 && $action === 'approve') {
        $pdo->beginTransaction();
        try {
            if ($kycId > 0) {
                $pdo->prepare('UPDATE seller_kyc SET status = "verified", verified_by = ?, verified_at = NOW(), rejection_reason = NULL WHERE kyc_id = ?')
                    ->execute([$adminId, $kycId]);
            }
            $pdo->prepare('UPDATE vendors SET kyc_status = "verified", status = "approved", status_reason = NULL WHERE vendor_id = ?')
                ->execute([$vid]);
            notify_panel('seller', $vid, 'kyc_verified', 'KYC Verified & Account Approved', 'Your KYC is verified and your seller account is now active!', '/seller/index.php');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'KYC Approved!', 'Your seller account is now active on TRUNK.', ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'kyc_verified', "Verified KYC and approved vendor #{$vid}");
            $pdo->commit();
            flash('success', 'KYC verified and Seller approved!');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Failed to approve KYC.');
        }
    } elseif ($vid > 0 && $action === 'reject') {
        $reason = trim((string) ($_POST['rejection_reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Incomplete or invalid KYC documents.';
        }
        $pdo->beginTransaction();
        try {
            if ($kycId > 0) {
                $pdo->prepare('UPDATE seller_kyc SET status = "rejected", verified_by = ?, verified_at = NOW(), rejection_reason = ? WHERE kyc_id = ?')
                    ->execute([$adminId, $reason, $kycId]);
            }
            $pdo->prepare('UPDATE vendors SET kyc_status = "rejected", status_reason = ? WHERE vendor_id = ?')
                ->execute([$reason, $vid]);
            notify_panel('seller', $vid, 'kyc_rejected', 'KYC Rejected', "Reason: {$reason}", '/seller/onboarding.php?step=4');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'KYC Rejected', "Reason: {$reason}", ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'kyc_rejected', "Rejected KYC for vendor #{$vid}: {$reason}");
            $pdo->commit();
            flash('error', 'KYC rejected and seller notified.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Failed to reject KYC.');
        }
    } elseif ($vid > 0 && $action === 'request_changes') {
        $reason = trim((string) ($_POST['changes_reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Please update your shop details or re-upload clearer KYC documents.';
        }
        $pdo->beginTransaction();
        try {
            if ($kycId > 0) {
                $pdo->prepare('UPDATE seller_kyc SET status = "pending", rejection_reason = ? WHERE kyc_id = ?')
                    ->execute([$reason, $kycId]);
            }
            $pdo->prepare('UPDATE vendors SET kyc_status = "pending", status = "pending", status_reason = ? WHERE vendor_id = ?')
                ->execute([$reason, $vid]);
            notify_panel('seller', $vid, 'kyc_changes_requested', 'Changes Requested on Your Application', $reason, '/seller/onboarding.php?step=4');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'Changes Requested on Application', $reason, ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'kyc_request_changes', "Requested changes for vendor #{$vid}: {$reason}");
            $pdo->commit();
            flash('success', 'Change request sent to seller.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Failed to send change request.');
        }
    }
    redirect('kyc-review.php?tab=' . urlencode((string) ($_POST['tab'] ?? 'pending')));
}

$tab = in_array($_GET['tab'] ?? '', ['pending', 'verified', 'rejected', 'all'], true)
    ? (string) $_GET['tab']
    : 'pending';

$rows = $pdo->query(
    'SELECT v.*, vu.email,
            k.kyc_id, k.seller_type, k.status AS kyc_row_status, k.citizenship_front, k.citizenship_back,
            k.company_reg_no, k.company_reg_doc, k.vat_cert_doc, k.pan_doc, k.photo_url, k.address_proof_url, k.rejection_reason,
            saa.accepted_at, saa.ip_address
     FROM vendors v
     LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id
     LEFT JOIN seller_kyc k ON v.vendor_id = k.vendor_id
     LEFT JOIN seller_agreement_acceptance saa ON saa.vendor_id = v.vendor_id
     ORDER BY FIELD(v.kyc_status, "pending", "rejected", "verified"), v.vendor_id DESC'
)->fetchAll();

// Preload all seller_documents grouped by vendor_id
$docsByVendor = [];
$docRows = $pdo->query('SELECT vendor_id, doc_type, doc_url, uploaded_at FROM seller_documents ORDER BY id DESC')->fetchAll();
foreach ($docRows as $dr) {
    $docsByVendor[(int) $dr['vendor_id']][] = $dr;
}

$counts = ['pending' => 0, 'verified' => 0, 'rejected' => 0, 'all' => count($rows)];
$filtered = [];
foreach ($rows as $r) {
    $ks = (string) ($r['kyc_status'] ?? 'pending');
    if (isset($counts[$ks])) {
        $counts[$ks]++;
    }
    if ($tab === 'all' || $ks === $tab) {
        $filtered[] = $r;
    }
}

$pageTitle = 'Seller KYC Review — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Compliance</div>
        <h1 class="h3 fw-bold mb-0">Seller KYC <span class="text-trunk-gradient">Compliance Review</span></h1>
      </div>
      <a href="seller-hub.php#kyc" class="btn btn-trunk-outline btn-sm"><i class="bi bi-grid-1x2 me-1"></i>Open Seller Hub</a>
    </div>

    <ul class="nav nav-pills gap-2 mb-4">
      <?php foreach (['pending' => 'Pending', 'verified' => 'Verified', 'rejected' => 'Rejected', 'all' => 'All'] as $tk => $tl): ?>
        <li class="nav-item">
          <a href="kyc-review.php?tab=<?= e($tk) ?>" class="nav-link rounded-pill <?= $tab === $tk ? 'active bg-success' : 'bg-white border text-dark' ?>">
            <?= e($tl) ?> <span class="badge bg-light text-dark ms-1"><?= $counts[$tk] ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>

    <?php if (!$filtered): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
        <p class="text-muted mb-0">No seller KYC records in this tab.</p>
      </div>
    <?php else: ?>
      <div class="d-grid gap-4">
        <?php foreach ($filtered as $r):
          $vid = (int) $r['vendor_id'];
          $logoSrc = !empty($r['logo_url']) ? '../' . $r['logo_url'] : avatar_data_uri((string) $r['business_name']);
          $gallery = $docsByVendor[$vid] ?? [];
          $seenUrls = [];
          foreach ($gallery as $g) {
              $seenUrls[$g['doc_url']] = true;
          }
          // Include legacy seller_kyc / kyc_doc paths if not already in seller_documents
          $legacyCols = [
              'pan' => $r['pan_doc'] ?? ($r['kyc_doc'] ?? ''),
              'citizenship_front' => $r['citizenship_front'] ?? '',
              'citizenship_back' => $r['citizenship_back'] ?? '',
              'business_reg' => $r['company_reg_doc'] ?? '',
              'vat' => $r['vat_cert_doc'] ?? '',
              'address_proof' => $r['address_proof_url'] ?? '',
              'photo' => $r['photo_url'] ?? '',
          ];
          foreach ($legacyCols as $lt => $lu) {
              if (!empty($lu) && empty($seenUrls[$lu])) {
                  $gallery[] = ['doc_type' => $lt, 'doc_url' => $lu];
                  $seenUrls[$lu] = true;
              }
          }
          $ks = (string) ($r['kyc_status'] ?? 'pending');
        ?>
          <div class="bg-white border rounded-4 p-4 shadow-sm">
            <?php if (!empty($r['banner_url'])): ?>
              <div class="mb-3 rounded-3 overflow-hidden border" style="max-height:140px;">
                <img src="../<?= e((string) $r['banner_url']) ?>" alt="Shop Banner" class="w-100" style="height:140px;object-fit:cover;">
              </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 pb-3 border-bottom">
              <div class="d-flex align-items-center gap-3">
                <img src="<?= e($logoSrc) ?>" alt="Logo" class="rounded-3 border" style="width:64px;height:64px;object-fit:cover;">
                <div>
                  <div class="fw-bold fs-5">
                    <?= e((string) $r['business_name']) ?>
                    <span class="badge bg-light text-dark border text-uppercase ms-1"><?= e((string) ($r['business_type'] ?: ($r['seller_type'] ?: 'individual'))) ?></span>
                  </div>
                  <div class="small text-muted">
                    <?= e((string) $r['owner_name']) ?> &middot; <?= e((string) $r['phone']) ?> &middot; <?= e((string) ($r['email'] ?? '-')) ?>
                  </div>
                  <div class="small text-muted">
                    Agreement: <?= e((string) ($r['accepted_at'] ?? 'Not accepted')) ?> (IP: <?= e((string) ($r['ip_address'] ?? '-')) ?>)
                  </div>
                </div>
              </div>
              <div class="text-end">
                <span class="badge <?= $ks === 'verified' ? 'bg-success' : ($ks === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?> text-uppercase"><?= e($ks) ?></span>
                <div class="small text-muted mt-1">Account: <strong class="text-uppercase"><?= e((string) $r['status']) ?></strong></div>
              </div>
            </div>

            <div class="row g-3 my-2 small">
              <div class="col-md-6">
                <div class="p-3 bg-light rounded-3 h-100">
                  <div class="fw-bold text-dark mb-1">Business &amp; Tax Details</div>
                  <div><strong>PAN:</strong> <code><?= e((string) ($r['pan_no'] ?? '-')) ?></code> &middot; <strong>Citizenship:</strong> <?= e((string) ($r['citizenship_no'] ?? '-')) ?></div>
                  <div><strong>Reg No:</strong> <?= e((string) ($r['registration_no'] ?: ($r['company_reg_no'] ?? '-'))) ?> &middot; <strong>VAT:</strong> <?= e((string) ($r['vat_no'] ?? '-')) ?></div>
                  <div><strong>Address:</strong> <?= e(trim(($r['address_line1'] ?? '') . ', ' . ($r['address_city'] ?? '') . ', ' . ($r['address_province'] ?? ''), ', ') ?: '-') ?></div>
                  <div><strong>Contact:</strong> <?= e((string) ($r['contact_person'] ?? '-')) ?> (<?= e((string) ($r['contact_person_phone'] ?? '-')) ?>) <?= !empty($r['contact_person_role']) ? '— ' . e((string) $r['contact_person_role']) : '' ?></div>
                </div>
              </div>
              <div class="col-md-6">
                <div class="p-3 bg-light rounded-3 h-100">
                  <div class="fw-bold text-dark mb-1">Bank &amp; Payout Details</div>
                  <div><strong>Bank:</strong> <?= e((string) ($r['bank_name'] ?? '-')) ?> (<?= e((string) ($r['bank_branch'] ?? '-')) ?>)</div>
                  <div><strong>Account Holder:</strong> <?= e((string) ($r['bank_account_name'] ?? '-')) ?></div>
                  <div><strong>Account No:</strong> <code><?= e((string) ($r['bank_account_no'] ?? '-')) ?></code></div>
                  <div><strong>ConnectIPS:</strong> <?= e((string) ($r['connectips_id'] ?? '-')) ?> &middot; <strong>eSewa:</strong> <?= e((string) ($r['esewa_id'] ?? '-')) ?></div>
                </div>
              </div>
            </div>

            <?php if (!empty($r['status_reason']) || !empty($r['rejection_reason'])): ?>
              <div class="alert alert-warning py-2 px-3 small rounded-3 mb-3">
                <strong>Note / Reason:</strong> <?= e((string) ($r['status_reason'] ?: $r['rejection_reason'])) ?>
              </div>
            <?php endif; ?>

            <!-- Document Gallery -->
            <div class="my-3">
              <div class="small fw-bold mb-2">Uploaded Documents (<?= count($gallery) ?>)</div>
              <?php if (!$gallery): ?>
                <div class="small text-muted">No documents uploaded yet.</div>
              <?php else: ?>
                <div class="d-flex flex-wrap gap-2">
                  <?php foreach ($gallery as $doc):
                    $url = (string) $doc['doc_url'];
                    $label = ucwords(str_replace('_', ' ', (string) $doc['doc_type']));
                    $ext = strtolower(pathinfo($url, PATHINFO_EXTENSION));
                    $isImg = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
                  ?>
                    <?php if ($isImg): ?>
                      <button type="button" class="btn btn-light border p-1 rounded-3 text-center kyc-zoom-btn" data-src="../<?= e($url) ?>" data-title="<?= e((string) $r['business_name'] . ' — ' . $label) ?>" style="width:110px;">
                        <img src="../<?= e($url) ?>" alt="<?= e($label) ?>" class="rounded-2 d-block mx-auto mb-1" style="width:98px;height:68px;object-fit:cover;">
                        <span class="d-block text-truncate" style="font-size:11px;"><?= e($label) ?></span>
                      </button>
                    <?php else: ?>
                      <a href="../<?= e($url) ?>" target="_blank" rel="noopener" class="btn btn-trunk-outline btn-sm d-flex align-items-center gap-1">
                        <i class="bi bi-file-earmark-pdf"></i> <?= e($label) ?>
                      </a>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- Actions -->
            <div class="d-flex flex-wrap gap-2 pt-2 border-top">
              <form method="post" action="kyc-review.php" class="m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <input type="hidden" name="kyc_id" value="<?= (int) ($r['kyc_id'] ?? 0) ?>">
                <input type="hidden" name="vendor_id" value="<?= $vid ?>">
                <input type="hidden" name="action" value="approve">
                <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-check-circle me-1"></i>Approve &amp; Verify KYC</button>
              </form>

              <form method="post" action="kyc-review.php" class="d-flex gap-1 m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <input type="hidden" name="kyc_id" value="<?= (int) ($r['kyc_id'] ?? 0) ?>">
                <input type="hidden" name="vendor_id" value="<?= $vid ?>">
                <input type="hidden" name="action" value="request_changes">
                <input type="text" name="changes_reason" placeholder="Changes needed..." class="form-control form-control-sm" style="width:180px;" required>
                <button type="submit" class="btn btn-outline-warning btn-sm text-dark">Request Changes</button>
              </form>

              <form method="post" action="kyc-review.php" class="d-flex gap-1 m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <input type="hidden" name="kyc_id" value="<?= (int) ($r['kyc_id'] ?? 0) ?>">
                <input type="hidden" name="vendor_id" value="<?= $vid ?>">
                <input type="hidden" name="action" value="reject">
                <input type="text" name="rejection_reason" placeholder="Rejection reason..." class="form-control form-control-sm" style="width:180px;" required>
                <button type="submit" class="btn btn-outline-danger btn-sm">Reject</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- Zoom Modal -->
<div class="modal fade" id="kycZoomModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content rounded-4">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="kycZoomTitle">Document Preview</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body text-center bg-light">
        <img id="kycZoomImg" src="" alt="Document" class="img-fluid rounded-3" style="max-height:75vh;">
      </div>
    </div>
  </div>
</div>

<script>
document.querySelectorAll('.kyc-zoom-btn').forEach(function (btn) {
  btn.addEventListener('click', function () {
    document.getElementById('kycZoomImg').src = btn.getAttribute('data-src');
    document.getElementById('kycZoomTitle').textContent = btn.getAttribute('data-title');
    new bootstrap.Modal(document.getElementById('kycZoomModal')).show();
  });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
