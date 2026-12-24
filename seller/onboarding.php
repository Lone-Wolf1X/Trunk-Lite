<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';

$pdo = db();
$categories = $pdo->query('SELECT category_id, name, category_type, is_seasonal FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone = preg_replace('/\s+/', '', trim((string) ($_POST['phone'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $shopName = trim((string) ($_POST['business_name'] ?? ''));
    $sellerType = ($_POST['seller_type'] ?? 'individual') === 'business' ? 'business' : 'individual';
    $catIds = array_map('intval', $_POST['categories'] ?? []);
    $catTypes = $_POST['cat_types'] ?? [];

    $panNo = trim((string) ($_POST['pan_no'] ?? ''));
    $citNo = trim((string) ($_POST['citizenship_no'] ?? ''));
    $compRegNo = trim((string) ($_POST['company_reg_no'] ?? ''));
    $vatNo = trim((string) ($_POST['vat_no'] ?? ''));
    $addrText = trim((string) ($_POST['address_text'] ?? ''));

    $bankName = trim((string) ($_POST['bank_name'] ?? ''));
    $accName = trim((string) ($_POST['bank_account_name'] ?? ''));
    $accNo = trim((string) ($_POST['bank_account_no'] ?? ''));
    $branch = trim((string) ($_POST['bank_branch'] ?? ''));
    $acceptTerms = ($_POST['accept_terms'] ?? '') === '1';

    $errors = [];
    if ($ownerName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^9[78]\d{8}$/', $phone)) {
        $errors[] = 'Valid owner name, email, and 10-digit Nepal mobile (98/97) are required.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if ($shopName === '' || !$catIds) {
        $errors[] = 'Business/Shop name and at least 1 category are required.';
    }
    if ($panNo === '' || $bankName === '' || $accName === '' || $accNo === '') {
        $errors[] = 'PAN number and full Bank Account details are required for settlement.';
    }
    if (!$acceptTerms) {
        $errors[] = 'You must read and accept the TRUNK Seller Agreement.';
    }

    // Check duplicate email
    $dup = $pdo->prepare('SELECT vendor_user_id FROM vendor_users WHERE email = ? LIMIT 1');
    $dup->execute([$email]);
    if ($dup->fetchColumn()) {
        $errors[] = 'This email is already registered as a seller. Please login.';
    }

    // Upload mandatory PAN doc + optional docs
    $panDoc = !empty($_FILES['pan_doc']['name']) ? safe_upload_proof($_FILES['pan_doc'], 'kyc') : null;
    if ($panDoc === null) {
        $errors[] = 'PAN Card document (JPG/PNG/WebP/PDF max 5MB) is mandatory.';
    }
    $citFront = !empty($_FILES['citizenship_front']['name']) ? safe_upload_proof($_FILES['citizenship_front'], 'kyc') : null;
    $citBack = !empty($_FILES['citizenship_back']['name']) ? safe_upload_proof($_FILES['citizenship_back'], 'kyc') : null;
    $compDoc = !empty($_FILES['company_reg_doc']['name']) ? safe_upload_proof($_FILES['company_reg_doc'], 'kyc') : null;
    $vatDoc = !empty($_FILES['vat_cert_doc']['name']) ? safe_upload_proof($_FILES['vat_cert_doc'], 'kyc') : null;
    $photoUrl = !empty($_FILES['photo_url']['name']) ? safe_upload_proof($_FILES['photo_url'], 'kyc') : null;
    $addrDoc = !empty($_FILES['address_proof_url']['name']) ? safe_upload_proof($_FILES['address_proof_url'], 'kyc') : null;

    if ($errors) {
        foreach ($errors as $err) {
            flash('error', $err);
        }
        redirect('onboarding.php');
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO vendors (business_name, owner_name, phone, pan_no, status, kyc_status, citizenship_no, kyc_doc, bank_name, bank_account_name, bank_account_no, bank_branch)
             VALUES (?, ?, ?, ?, "pending", "pending", ?, ?, ?, ?, ?, ?)'
        )->execute([$shopName, $ownerName, $phone, $panNo, $citNo ?: null, $panDoc, $bankName, $accName, $accNo, $branch ?: null]);
        $vid = (int) $pdo->lastInsertId();

        $pdo->prepare('INSERT INTO vendor_users (vendor_id, email, password_hash) VALUES (?, ?, ?)')
            ->execute([$vid, $email, password_hash($password, PASSWORD_DEFAULT)]);

        $insCat = $pdo->prepare('INSERT IGNORE INTO vendor_categories (vendor_id, category_id, max_products, allowed_type) VALUES (?, ?, 30, ?)');
        foreach ($catIds as $cid) {
            $at = in_array($catTypes[$cid] ?? 'both', ['retail', 'wholesale', 'both'], true) ? $catTypes[$cid] : 'both';
            $insCat->execute([$vid, $cid, $at]);
        }

        $pdo->prepare(
            'INSERT INTO seller_kyc
             (vendor_id, seller_type, citizenship_no, citizenship_front, citizenship_back, company_reg_no, company_reg_doc, vat_no, vat_cert_doc, pan_no, pan_doc, photo_url, address_proof_url, address_text, bank_name, bank_account_name, bank_account_no, bank_branch, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "submitted")'
        )->execute([
            $vid, $sellerType, $citNo ?: null, $citFront, $citBack,
            $compRegNo ?: null, $compDoc, $vatNo ?: null, $vatDoc,
            $panNo, $panDoc, $photoUrl, $addrDoc, $addrText ?: null,
            $bankName, $accName, $accNo, $branch ?: null,
        ]);

        $pdo->prepare('INSERT INTO seller_agreement_acceptance (vendor_id, agreement_version, ip_address, user_agent) VALUES (?, "1.0", ?, ?)')
            ->execute([$vid, $_SERVER['REMOTE_ADDR'] ?? null, substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250)]);

        notify_panel('admin', null, 'seller_kyc', 'New Seller KYC Submitted', "{$shopName} submitted onboarding & KYC for review.", '/admin/kyc-review.php');
        log_audit('seller', $vid, 'seller_onboarding', "Submitted KYC ({$sellerType})");
        $pdo->commit();

        flash('success', 'Application & KYC submitted! Our team will verify your documents and approve your seller account shortly.');
        redirect('login.php');
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('Seller onboarding error: ' . $e->getMessage());
        flash('error', 'Could not complete onboarding. Please check your details and try again.');
        redirect('onboarding.php');
    }
}

$pageTitle = 'Seller Onboarding & KYC — TRUNK';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:980px;">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Nepal Law Compliant Onboarding</div>
      <h1 class="h2 fw-bold mb-1">Become a <span class="text-trunk-gradient">TRUNK Seller</span></h1>
      <p class="small text-muted mb-0">Complete all 6 sections below. Your account will be activated after KYC &amp; category verification.</p>
    </div>

    <form method="post" action="onboarding.php" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 p-md-5 shadow-sm d-grid gap-4">
      <?= csrf_field() ?>

      <!-- 1. Account -->
      <div>
        <h2 class="h5 fw-bold mb-3">1. Account Credentials</h2>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label small fw-semibold">Owner Full Name *</label><input type="text" name="owner_name" class="form-control rounded-3" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Login Email *</label><input type="email" name="email" class="form-control rounded-3" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Mobile Number (98/97XXXXXXXX) *</label><input type="tel" name="phone" class="form-control rounded-3" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Password (min 8 chars) *</label><input type="password" name="password" minlength="8" class="form-control rounded-3" required></div>
        </div>
      </div>

      <!-- 2. Shop & Strict Categories -->
      <div class="border-top pt-4">
        <h2 class="h5 fw-bold mb-3">2. Shop &amp; Allowed Categories (Strict)</h2>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Business / Shop Name *</label>
          <input type="text" name="business_name" class="form-control rounded-3" required>
        </div>
        <label class="form-label small fw-semibold">Select Categories You Want to Sell In *</label>
        <div class="row g-2">
          <?php foreach ($categories as $c): $cid = (int) $c['category_id']; ?>
            <div class="col-md-6">
              <div class="border rounded-3 p-2 px-3 d-flex justify-content-between align-items-center">
                <label class="form-check m-0 small">
                  <input type="checkbox" name="categories[]" value="<?= $cid ?>" class="form-check-input">
                  <span class="fw-semibold"><?= e($c['name']) ?></span>
                  <?php if ((int) $c['is_seasonal'] === 1): ?><span class="badge bg-info text-dark">Seasonal</span><?php endif; ?>
                </label>
                <select name="cat_types[<?= $cid ?>]" class="form-select form-select-sm" style="width:auto;">
                  <option value="both">Both</option>
                  <option value="retail">Retail</option>
                  <option value="wholesale">Wholesale</option>
                </select>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- 3. Seller Type & 4. KYC Docs -->
      <div class="border-top pt-4">
        <h2 class="h5 fw-bold mb-3">3. Seller Type &amp; Nepal Law KYC Documents</h2>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Seller Type *</label>
          <select name="seller_type" id="sellerTypeSel" class="form-select rounded-3" style="max-width:320px;">
            <option value="individual">Individual (Sole Proprietor)</option>
            <option value="business">Registered Business (Company / Firm)</option>
          </select>
        </div>

        <div class="row g-3">
          <div class="col-md-6"><label class="form-label small fw-semibold">PAN Number *</label><input type="text" name="pan_no" class="form-control rounded-3" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">PAN Card Upload (JPG/PNG/PDF) *</label><input type="file" name="pan_doc" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3" required></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Citizenship No.</label><input type="text" name="citizenship_no" class="form-control rounded-3"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Citizenship Front</label><input type="file" name="citizenship_front" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Citizenship Back</label><input type="file" name="citizenship_back" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3"></div>

          <div class="col-md-6 business-only d-none"><label class="form-label small fw-semibold">Company Reg. No.</label><input type="text" name="company_reg_no" class="form-control rounded-3"></div>
          <div class="col-md-6 business-only d-none"><label class="form-label small fw-semibold">Company Reg. Certificate</label><input type="file" name="company_reg_doc" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3"></div>
          <div class="col-md-6 business-only d-none"><label class="form-label small fw-semibold">VAT No. (if turnover &gt; 50L)</label><input type="text" name="vat_no" class="form-control rounded-3"></div>
          <div class="col-md-6 business-only d-none"><label class="form-label small fw-semibold">VAT Certificate</label><input type="file" name="vat_cert_doc" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3"></div>

          <div class="col-md-4"><label class="form-label small fw-semibold">Owner Photo</label><input type="file" name="photo_url" accept=".jpg,.jpeg,.png,.webp" class="form-control rounded-3"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Address Proof (Bill / Rent)</label><input type="file" name="address_proof_url" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Business Address</label><input type="text" name="address_text" placeholder="Municipality, Ward, District" class="form-control rounded-3"></div>
        </div>
      </div>

      <!-- 5. Bank Details -->
      <div class="border-top pt-4">
        <h2 class="h5 fw-bold mb-3">4. Bank Details (For Manual Settlements)</h2>
        <div class="row g-3">
          <div class="col-md-3"><label class="form-label small fw-semibold">Bank Name *</label><input type="text" name="bank_name" class="form-control rounded-3" required></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Account Holder Name *</label><input type="text" name="bank_account_name" class="form-control rounded-3" required></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Account Number *</label><input type="text" name="bank_account_no" class="form-control rounded-3" required></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Branch</label><input type="text" name="bank_branch" class="form-control rounded-3"></div>
        </div>
      </div>

      <!-- 6. Seller Agreement -->
      <div class="border-top pt-4">
        <h2 class="h5 fw-bold mb-2">5. TRUNK Seller Agreement (v1.0)</h2>
        <div class="border rounded-3 p-3 bg-light small text-secondary mb-3" style="max-height:150px;overflow-y:auto;">
          <p><strong>1. Compliance:</strong> Seller agrees to comply with Nepal's Electronic Commerce Act, 2081, Electronic Transactions Act, 2063, Inland Revenue Act, 2074 (PAN/VAT), and Consumer Protection Act, 2075.</p>
          <p><strong>2. Category &amp; Approval:</strong> Seller may only list products in admin-approved categories. All new products undergo admin review before going live.</p>
          <p><strong>3. Payments &amp; Settlement:</strong> Pay First orders are dispatched only after payment verification. Net seller earnings (after category commission) are settled manually via verified bank transfer, cheque, ConnectIPS, eSewa, or Khalti with proof upload.</p>
          <p class="mb-0"><strong>4. Accuracy:</strong> Providing forged KYC documents results in immediate suspension.</p>
        </div>
        <label class="form-check small fw-semibold">
          <input type="checkbox" name="accept_terms" value="1" class="form-check-input" required>
          <span>I have read and accept the <a href="../legal/seller-agreement.php" target="_blank" rel="noopener">TRUNK Seller Agreement</a>, <a href="../legal/privacy.php" target="_blank" rel="noopener">Privacy Policy</a>, and <a href="../legal/terms.php" target="_blank" rel="noopener">Terms &amp; Conditions</a>.</span>
        </label>
      </div>

      <button type="submit" class="btn btn-trunk py-2">Submit Seller Application &amp; KYC</button>
    </form>
  </div>
</section>

<script>
document.getElementById('sellerTypeSel')?.addEventListener('change', function () {
  const isBiz = this.value === 'business';
  document.querySelectorAll('.business-only').forEach(el => el.classList.toggle('d-none', !isBiz));
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
