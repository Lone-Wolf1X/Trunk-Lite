<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/mail_helper.php';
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
    $tabPost = (string) ($_POST['tab'] ?? 'pending');

    if ($vid > 0 && $action === 'verify_docs') {
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE vendors SET kyc_progress = 50, kyc_stage = "docs_verified", kyc_status = "pending", status_reason = NULL WHERE vendor_id = ?'
            )->execute([$vid]);
            if ($kycId > 0) {
                $pdo->prepare('UPDATE seller_kyc SET verified_by = ?, verified_at = NOW(), rejection_reason = NULL WHERE kyc_id = ?')
                    ->execute([$adminId, $kycId]);
            }
            notify_panel('seller', $vid, 'kyc_docs_verified', 'KYC Documents Verified (50%)', 'Your documents are verified. Category assignment & final approval is in progress.', '/seller/onboarding.php?submitted=1');
            log_audit('admin', $adminId, 'kyc_verify_docs', "Verified documents (50%) for vendor #{$vid}", 'vendor', $vid);
            $pdo->commit();
            flash('success', 'Step 1 complete: Documents verified (50%). Now verify requested categories & approve.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Failed to verify documents.');
        }
        redirect('kyc-review.php?tab=' . urlencode($tabPost) . '&open=' . $vid . '#seller-' . $vid);
    }

    if ($vid > 0 && ($action === 'approve_categories' || $action === 'approve')) {
        $vCheckStmt = $pdo->prepare('SELECT v.business_name, v.owner_name, v.kyc_progress, v.kyc_stage, vu.email FROM vendors v LEFT JOIN vendor_users vu ON vu.vendor_id = v.vendor_id WHERE v.vendor_id = ? LIMIT 1');
        $vCheckStmt->execute([$vid]);
        $vRow = $vCheckStmt->fetch(PDO::FETCH_ASSOC);
        if (!$vRow || ((int) ($vRow['kyc_progress'] ?? 0) < 50 && ($vRow['kyc_stage'] ?? '') !== 'docs_verified')) {
            flash('error', 'Please complete Step 1 (Verify Documents) before assigning categories & approving.');
            redirect('kyc-review.php?tab=' . urlencode($tabPost) . '&open=' . $vid . '#seller-' . $vid);
        }

        $selectedCats = array_map('intval', (array) ($_POST['category_ids'] ?? []));
        $maxProds = max(1, min(500, (int) ($_POST['max_products'] ?? 25)));

        $pdo->beginTransaction();
        try {
            if ($selectedCats) {
                $pdo->prepare('DELETE FROM vendor_categories WHERE vendor_id = ?')->execute([$vid]);
                $insCat = $pdo->prepare('INSERT INTO vendor_categories (vendor_id, category_id, allowed_type, max_products) VALUES (?, ?, ?, ?)');
                foreach ($selectedCats as $cid) {
                    if ($cid > 0) {
                        $cType = (string) ($_POST['cat_type_' . $cid] ?? 'retail');
                        if (!in_array($cType, ['retail', 'wholesale', 'both'], true)) {
                            $cType = 'retail';
                        }
                        $insCat->execute([$vid, $cid, $cType, $maxProds]);
                    }
                }
            }

            if ($kycId > 0) {
                $pdo->prepare('UPDATE seller_kyc SET status = "verified", verified_by = ?, verified_at = NOW(), rejection_reason = NULL WHERE kyc_id = ?')
                    ->execute([$adminId, $kycId]);
            }
            $pdo->prepare('UPDATE vendors SET kyc_status = "verified", kyc_progress = 100, kyc_stage = "approved", status = "approved", status_reason = NULL WHERE vendor_id = ?')
                ->execute([$vid]);

            notify_panel('seller', $vid, 'kyc_verified', 'KYC Verified & Account Approved (100%)', 'Congratulations! Your seller account is approved. You can now login and upload products.', '/seller/index.php');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'Congratulations! Seller Account Approved', 'Your KYC & categories are verified. Login to start selling on TRUNK.', ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'kyc_verified', "Completed Step 2 category approval (100%) for vendor #{$vid}", 'vendor', $vid);
            $pdo->commit();

            // Send Congratulation Email with Seller Portal Login Link
            if (!empty($vRow['email'])) {
                $sellerLoginUrl = 'https://nextgeninnovations.com.np/trunk/seller/login.php';
                $shopLabel = e((string) ($vRow['business_name'] ?: 'Your Shop'));
                $ownerLabel = e((string) ($vRow['owner_name'] ?: 'Seller'));
                $htmlBody = "<div style='font-family:sans-serif;max-width:560px;margin:0 auto;padding:24px;border:1px solid #e5e7eb;border-radius:16px;'>"
                    . "<h2 style='color:#0F766E;margin-top:0;'>Congratulations, {$ownerLabel}! 🎉</h2>"
                    . "<p>Your seller account <strong>{$shopLabel}</strong> on <strong>TRUNK (Made in Nepal)</strong> has passed KYC document &amp; category verification (100%).</p>"
                    . "<p>You can now sign in to your Seller Portal to upload products and manage orders:</p>"
                    . "<p style='margin:20px 0;'><a href='{$sellerLoginUrl}' style='background:#0F766E;color:#fff;padding:12px 24px;border-radius:99px;text-decoration:none;font-weight:bold;'>Open Seller Portal &rarr;</a></p>"
                    . "<p style='color:#6b7280;font-size:12px;'>Trunk E-Commerce Platform · Developed &amp; Managed by NextGen Innovations</p>"
                    . "</div>";
                @send_mail((string) $vRow['email'], (string) ($vRow['owner_name'] ?? 'Seller'), 'Congratulations! Your TRUNK Seller Account is Approved', $htmlBody);
            }

            flash('success', 'Seller KYC 100% verified, categories assigned, and congratulation email sent!');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Failed to approve seller & assign categories.');
        }
        redirect('kyc-review.php?tab=' . urlencode($tabPost));
    }

    if ($vid > 0 && $action === 'request_changes') {
        $reason = trim((string) ($_POST['changes_reason'] ?? ''));
        $returnTo = ($_POST['return_to'] ?? 'docs') === 'categories' ? 'categories' : 'docs';
        if ($reason === '') {
            $reason = $returnTo === 'categories'
                ? 'Requested categories do not match your PAN / business nature. Please update categories.'
                : 'Please update your shop details or re-upload clearer KYC documents.';
        }
        $stepLink = $returnTo === 'categories' ? '/seller/onboarding.php?step=3' : '/seller/onboarding.php?step=4';
        $pdo->beginTransaction();
        try {
            if ($kycId > 0) {
                $pdo->prepare('UPDATE seller_kyc SET status = "pending", rejection_reason = ? WHERE kyc_id = ?')
                    ->execute([$reason, $kycId]);
            }
            $pdo->prepare('UPDATE vendors SET kyc_status = "pending", kyc_stage = "returned", status = "pending", status_reason = ? WHERE vendor_id = ?')
                ->execute([$reason, $vid]);
            notify_panel('seller', $vid, 'kyc_changes_requested', 'Application Returned for Update', $reason, $stepLink);
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'Action Required on Seller Application', $reason, ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'kyc_request_changes', "Returned vendor #{$vid} ({$returnTo}): {$reason}", 'vendor', $vid);
            $pdo->commit();
            flash('success', 'Application returned to seller (' . ($returnTo === 'categories' ? 'Categories Step 3' : 'Documents Step 4') . ').');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Failed to return application.');
        }
        redirect('kyc-review.php?tab=' . urlencode($tabPost));
    }

    if ($vid > 0 && $action === 'reject') {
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
            $pdo->prepare('UPDATE vendors SET kyc_status = "rejected", kyc_stage = "rejected", status_reason = ? WHERE vendor_id = ?')
                ->execute([$reason, $vid]);
            notify_panel('seller', $vid, 'kyc_rejected', 'KYC Rejected', "Reason: {$reason}", '/seller/onboarding.php?step=4');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'KYC Rejected', "Reason: {$reason}", ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'kyc_rejected', "Rejected KYC for vendor #{$vid}: {$reason}", 'vendor', $vid);
            $pdo->commit();
            flash('error', 'KYC rejected and seller notified.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Failed to reject KYC.');
        }
        redirect('kyc-review.php?tab=' . urlencode($tabPost));
    }

    redirect('kyc-review.php?tab=' . urlencode($tabPost));
}

$tab = in_array($_GET['tab'] ?? '', ['pending', 'verified', 'rejected', 'all'], true)
    ? (string) $_GET['tab']
    : 'pending';
$openVid = (int) ($_GET['open'] ?? 0);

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

$docsByVendor = [];
foreach ($pdo->query('SELECT vendor_id, doc_type, doc_url, uploaded_at FROM seller_documents ORDER BY id DESC')->fetchAll() as $dr) {
    $docsByVendor[(int) $dr['vendor_id']][] = $dr;
}

$catsByVendor = [];
foreach ($pdo->query('SELECT vc.vendor_id, vc.category_id, vc.allowed_type, vc.max_products, c.name FROM vendor_categories vc JOIN categories c ON c.category_id = vc.category_id ORDER BY c.name ASC')->fetchAll() as $vcRow) {
    $catsByVendor[(int) $vcRow['vendor_id']][(int) $vcRow['category_id']] = $vcRow;
}

$allCategories = $pdo->query('SELECT category_id, name, level, full_path FROM categories WHERE is_active = 1 ORDER BY COALESCE(full_path, name) ASC')->fetchAll();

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
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">2-Step Compliance</div>
        <h1 class="h3 fw-bold mb-0">Seller KYC <span class="text-trunk-gradient">&amp; Category Verification</span></h1>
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
      <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light small text-uppercase text-muted">
              <tr>
                <th class="ps-4">Seller / Shop</th>
                <th>Type &amp; PAN</th>
                <th>Docs</th>
                <th>Categories</th>
                <th>Progress</th>
                <th class="text-end pe-4">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($filtered as $r):
                $vid = (int) $r['vendor_id'];
                $logoSrc = !empty($r['logo_url']) ? '../' . $r['logo_url'] : avatar_data_uri((string) $r['business_name']);
                $gallery = $docsByVendor[$vid] ?? [];
                $seenUrls = [];
                foreach ($gallery as $g) {
                    $seenUrls[$g['doc_url']] = true;
                }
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
                $kProg = (int) ($r['kyc_progress'] ?? 0);
                $kStage = (string) ($r['kyc_stage'] ?? 'submitted');
                $isDocsDone = ($kProg >= 50 || $kStage === 'docs_verified' || $ks === 'verified');
                $vCats = $catsByVendor[$vid] ?? [];
                $isOpen = ($openVid === $vid);
              ?>
                <tr id="seller-<?= $vid ?>">
                  <td class="ps-4">
                    <div class="d-flex align-items-center gap-2">
                      <img src="<?= e($logoSrc) ?>" alt="Logo" class="rounded-3 border" style="width:42px;height:42px;object-fit:cover;">
                      <div>
                        <div class="fw-bold small"><?= e((string) $r['business_name']) ?></div>
                        <div class="text-muted" style="font-size:12px;"><?= e((string) $r['owner_name']) ?> &middot; <?= e((string) $r['phone']) ?></div>
                      </div>
                    </div>
                  </td>
                  <td class="small">
                    <span class="badge bg-light text-dark border text-uppercase"><?= e((string) ($r['business_type'] ?: ($r['seller_type'] ?: 'individual'))) ?></span>
                    <div class="text-muted mt-1">PAN: <code><?= e((string) ($r['pan_no'] ?: '-')) ?></code></div>
                  </td>
                  <td class="small fw-semibold"><?= count($gallery) ?> file(s)</td>
                  <td class="small"><?= count($vCats) ?> requested</td>
                  <td>
                    <?php if ($ks === 'verified'): ?>
                      <span class="badge bg-success rounded-pill">100% Verified</span>
                    <?php elseif ($ks === 'rejected'): ?>
                      <span class="badge bg-danger rounded-pill">Rejected</span>
                    <?php elseif ($isDocsDone): ?>
                      <span class="badge bg-info text-dark rounded-pill">50% Docs Verified</span>
                    <?php else: ?>
                      <span class="badge bg-warning text-dark rounded-pill">0% Pending Docs</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end pe-4">
                    <button type="button" class="btn btn-sm btn-trunk rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#kyc-drawer-<?= $vid ?>">
                      <i class="bi bi-shield-check me-1"></i>Review
                    </button>
                  </td>
                </tr>
                <tr class="bg-light">
                  <td colspan="6" class="p-0 border-0">
                    <div id="kyc-drawer-<?= $vid ?>" class="collapse <?= $isOpen ? 'show' : '' ?>">
                      <div class="p-4 border-top">
                        <?php if (!empty($r['banner_url'])): ?>
                          <div class="mb-3 rounded-3 overflow-hidden border" style="max-height:130px;">
                            <img src="../<?= e((string) $r['banner_url']) ?>" alt="Shop Banner" class="w-100" style="height:130px;object-fit:cover;">
                          </div>
                        <?php endif; ?>

                        <div class="row g-3 small mb-3">
                          <div class="col-md-4">
                            <div class="p-3 bg-white border rounded-3 h-100">
                              <div class="fw-bold text-dark mb-1">Business &amp; Tax Info</div>
                              <div><strong>Email:</strong> <?= e((string) ($r['email'] ?? '-')) ?></div>
                              <div><strong>PAN:</strong> <code><?= e((string) ($r['pan_no'] ?? '-')) ?></code></div>
                              <div><strong>Citizenship:</strong> <?= e((string) ($r['citizenship_no'] ?? '-')) ?></div>
                              <div><strong>Reg No:</strong> <?= e((string) ($r['registration_no'] ?: ($r['company_reg_no'] ?? '-'))) ?></div>
                              <div><strong>VAT:</strong> <?= e((string) ($r['vat_no'] ?? '-')) ?></div>
                            </div>
                          </div>
                          <div class="col-md-4">
                            <div class="p-3 bg-white border rounded-3 h-100">
                              <div class="fw-bold text-dark mb-1">Address &amp; Contact</div>
                              <div><?= e(trim(($r['address_line1'] ?? '') . ', ' . ($r['address_city'] ?? '') . ', ' . ($r['address_province'] ?? ''), ', ') ?: '-') ?></div>
                              <div class="mt-1"><strong>Contact:</strong> <?= e((string) ($r['contact_person'] ?? '-')) ?> (<?= e((string) ($r['contact_person_phone'] ?? '-')) ?>)</div>
                              <div class="mt-1 text-muted">Agreement: <?= e((string) ($r['accepted_at'] ?? 'Not accepted')) ?> (<?= e((string) ($r['ip_address'] ?? '-')) ?>)</div>
                            </div>
                          </div>
                          <div class="col-md-4">
                            <div class="p-3 bg-white border rounded-3 h-100">
                              <div class="fw-bold text-dark mb-1">Bank &amp; Payout Details</div>
                              <div><strong>Bank:</strong> <?= e((string) ($r['bank_name'] ?? '-')) ?> (<?= e((string) ($r['bank_branch'] ?? '-')) ?>)</div>
                              <div><strong>Holder:</strong> <?= e((string) ($r['bank_account_name'] ?? '-')) ?></div>
                              <div><strong>Account No:</strong> <code><?= e((string) ($r['bank_account_no'] ?? '-')) ?></code></div>
                              <div><strong>eSewa / ConnectIPS:</strong> <?= e((string) ($r['esewa_id'] ?? '-')) ?> / <?= e((string) ($r['connectips_id'] ?? '-')) ?></div>
                            </div>
                          </div>
                        </div>

                        <?php if (!empty($r['status_reason']) || !empty($r['rejection_reason'])): ?>
                          <div class="alert alert-warning py-2 px-3 small rounded-3 mb-3">
                            <strong>Last Note:</strong> <?= e((string) ($r['status_reason'] ?: $r['rejection_reason'])) ?>
                          </div>
                        <?php endif; ?>

                        <!-- STEP 1: DOCUMENT GALLERY & VERIFICATION -->
                        <div class="bg-white border rounded-3 p-3 mb-3">
                          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div class="small fw-bold text-uppercase" style="color:var(--trunk-blue);">
                              Step 1: Verify Documents (<?= $isDocsDone ? 'Done — 50%' : 'Pending' ?>)
                            </div>
                            <?php if (!$isDocsDone && $ks !== 'verified'): ?>
                              <form method="post" action="kyc-review.php" class="m-0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                                <input type="hidden" name="kyc_id" value="<?= (int) ($r['kyc_id'] ?? 0) ?>">
                                <input type="hidden" name="vendor_id" value="<?= $vid ?>">
                                <input type="hidden" name="action" value="verify_docs">
                                <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3">
                                  <i class="bi bi-file-earmark-check me-1"></i>Verify Documents (50%)
                                </button>
                              </form>
                            <?php endif; ?>
                          </div>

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

                        <!-- STEP 2: CATEGORY VERIFICATION & FINAL APPROVAL -->
                        <div class="bg-white border rounded-3 p-3 mb-3">
                          <div class="small fw-bold text-uppercase mb-2" style="color:var(--trunk-emerald);">
                            Step 2: Verify Requested Categories Against PAN / Business Nature &amp; Final Approve (100%)
                          </div>
                          <?php if (!$isDocsDone): ?>
                            <div class="small text-muted">Complete Step 1 (Verify Documents) first to unlock Category Assignment &amp; Final Approval.</div>
                          <?php else: ?>
                            <form method="post" action="kyc-review.php" class="d-grid gap-3">
                              <?= csrf_field() ?>
                              <input type="hidden" name="tab" value="<?= e($tab) ?>">
                              <input type="hidden" name="kyc_id" value="<?= (int) ($r['kyc_id'] ?? 0) ?>">
                              <input type="hidden" name="vendor_id" value="<?= $vid ?>">
                              <input type="hidden" name="action" value="approve_categories">

                              <div class="row g-2 align-items-center">
                                <div class="col-md-8 small">
                                  <strong>Seller Requested:</strong>
                                  <?php if (!$vCats): ?>
                                    <span class="text-muted">None selected</span>
                                  <?php else: ?>
                                    <?php foreach ($vCats as $vc): ?>
                                      <span class="badge bg-success bg-opacity-10 text-success border border-success me-1"><?= e($vc['name']) ?> (<?= e($vc['allowed_type']) ?>)</span>
                                    <?php endforeach; ?>
                                  <?php endif; ?>
                                </div>
                                <div class="col-md-4 d-flex align-items-center gap-2 small">
                                  <label class="fw-semibold text-nowrap mb-0">Max Products/Cat:</label>
                                  <input type="number" name="max_products" value="25" min="1" max="500" class="form-control form-control-sm" style="width:80px;">
                                </div>
                              </div>

                              <div class="border rounded-3 p-2 bg-light" style="max-height:170px;overflow-y:auto;">
                                <div class="row g-1">
                                  <?php foreach ($allCategories as $cat):
                                    $cid = (int) $cat['category_id'];
                                    $checked = isset($vCats[$cid]);
                                    $curType = $checked ? $vCats[$cid]['allowed_type'] : 'retail';
                                  ?>
                                    <div class="col-md-6 small d-flex align-items-center justify-content-between gap-1 px-2 py-1">
                                      <label class="d-flex align-items-center gap-1 mb-0 text-truncate">
                                        <input type="checkbox" name="category_ids[]" value="<?= $cid ?>" <?= $checked ? 'checked' : '' ?>>
                                        <span class="text-truncate"><?= e((string) ($cat['full_path'] ?: $cat['name'])) ?></span>
                                      </label>
                                      <select name="cat_type_<?= $cid ?>" class="form-select form-select-sm py-0" style="width:92px;font-size:11px;">
                                        <option value="retail" <?= $curType === 'retail' ? 'selected' : '' ?>>Retail</option>
                                        <option value="wholesale" <?= $curType === 'wholesale' ? 'selected' : '' ?>>Wholesale</option>
                                        <option value="both" <?= $curType === 'both' ? 'selected' : '' ?>>Both</option>
                                      </select>
                                    </div>
                                  <?php endforeach; ?>
                                </div>
                              </div>

                              <div>
                                <button type="submit" class="btn btn-success btn-sm rounded-pill px-4">
                                  <i class="bi bi-patch-check-fill me-1"></i>Assign Categories &amp; Final Approve (100%)
                                </button>
                              </div>
                            </form>
                          <?php endif; ?>
                        </div>

                        <!-- RETURN OR REJECT -->
                        <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                          <form method="post" action="kyc-review.php" class="d-flex flex-wrap gap-1 m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="tab" value="<?= e($tab) ?>">
                            <input type="hidden" name="kyc_id" value="<?= (int) ($r['kyc_id'] ?? 0) ?>">
                            <input type="hidden" name="vendor_id" value="<?= $vid ?>">
                            <input type="hidden" name="action" value="request_changes">
                            <select name="return_to" class="form-select form-select-sm" style="width:auto;">
                              <option value="docs">Return to Docs (Step 4)</option>
                              <option value="categories">Return to Categories (Step 3)</option>
                            </select>
                            <input type="text" name="changes_reason" placeholder="Reason for returning..." class="form-control form-control-sm" style="width:200px;" required>
                            <button type="submit" class="btn btn-outline-warning btn-sm text-dark rounded-pill">Return to Seller</button>
                          </form>

                          <form method="post" action="kyc-review.php" class="d-flex gap-1 m-0 ms-auto">
                            <?= csrf_field() ?>
                            <input type="hidden" name="tab" value="<?= e($tab) ?>">
                            <input type="hidden" name="kyc_id" value="<?= (int) ($r['kyc_id'] ?? 0) ?>">
                            <input type="hidden" name="vendor_id" value="<?= $vid ?>">
                            <input type="hidden" name="action" value="reject">
                            <input type="text" name="rejection_reason" placeholder="Rejection reason..." class="form-control form-control-sm" style="width:180px;" required>
                            <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill">Reject</button>
                          </form>
                        </div>
                      </div>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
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
