<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/image_helper.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];

$stmt = $pdo->prepare('SELECT * FROM vendors WHERE vendor_id = ? LIMIT 1');
$stmt->execute([$vid]);
$v = $stmt->fetch();
if (!$v) {
    flash('error', 'Seller profile not found.');
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $bizName = trim((string) ($_POST['business_name'] ?? ''));
    $shortDesc = trim((string) ($_POST['short_description'] ?? ''));
    $estYearRaw = trim((string) ($_POST['established_year'] ?? ''));
    $estYear = ($estYearRaw !== '' && ctype_digit($estYearRaw)) ? (int) $estYearRaw : null;
    $website = trim((string) ($_POST['website_url'] ?? ''));
    $fb = trim((string) ($_POST['social_facebook'] ?? ''));
    $ig = trim((string) ($_POST['social_instagram'] ?? ''));
    $tt = trim((string) ($_POST['social_tiktok'] ?? ''));

    $addrLine1 = trim((string) ($_POST['address_line1'] ?? ''));
    $addrCity = trim((string) ($_POST['address_city'] ?? ''));
    $addrProv = trim((string) ($_POST['address_province'] ?? ''));
    $contactPerson = trim((string) ($_POST['contact_person'] ?? ''));
    $contactPhone = preg_replace('/\s+/', '', trim((string) ($_POST['contact_person_phone'] ?? '')));
    $contactRole = trim((string) ($_POST['contact_person_role'] ?? ''));

    $bankName = trim((string) ($_POST['bank_name'] ?? ''));
    $accName = trim((string) ($_POST['bank_account_name'] ?? ''));
    $accNo = trim((string) ($_POST['bank_account_no'] ?? ''));
    $branch = trim((string) ($_POST['bank_branch'] ?? ''));
    $cips = trim((string) ($_POST['connectips_id'] ?? ''));
    $esewa = trim((string) ($_POST['esewa_id'] ?? ''));
    $cit = trim((string) ($_POST['citizenship_no'] ?? ''));

    if ($bizName === '') {
        flash('error', 'Shop / Business Name is required.');
        redirect('profile.php');
    }
    if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
        flash('error', 'Website URL must be a valid URL (including https://).');
        redirect('profile.php');
    }

    // Mandatory logo: cannot remove if exists; if missing, must upload one
    $logoUrl = (string) ($v['logo_url'] ?? '');
    $logoWebp = (string) ($v['logo_webp'] ?? '');
    if (!empty($_FILES['logo']['name'])) {
        if (($_FILES['logo']['size'] ?? 0) > 2 * 1024 * 1024) {
            flash('error', 'Shop logo must be 2MB or smaller (JPG, PNG, or WebP).');
            redirect('profile.php');
        }
        try {
            $uploadedLogo = upload_and_optimize_image($_FILES['logo'], 'sellers', 800, 300, 82);
            $logoUrl = $uploadedLogo['path'];
            $logoWebp = $uploadedLogo['thumb'];
            $pdo->prepare('DELETE FROM seller_documents WHERE vendor_id = ? AND doc_type = "logo"')->execute([$vid]);
            $pdo->prepare('INSERT INTO seller_documents (vendor_id, doc_type, doc_url) VALUES (?, "logo", ?)')->execute([$vid, $logoUrl]);
        } catch (Throwable $e) {
            flash('error', 'Logo upload failed: ' . $e->getMessage());
            redirect('profile.php');
        }
    }
    if ($logoUrl === '') {
        flash('error', 'Shop Logo is mandatory and cannot be removed.');
        redirect('profile.php');
    }

    $bannerUrl = (string) ($v['banner_url'] ?? '');
    if (!empty($_FILES['banner']['name'])) {
        try {
            $uploadedBanner = upload_and_optimize_image($_FILES['banner'], 'sellers', 1600, 400, 82);
            $bannerUrl = $uploadedBanner['path'];
            $pdo->prepare('DELETE FROM seller_documents WHERE vendor_id = ? AND doc_type = "banner"')->execute([$vid]);
            $pdo->prepare('INSERT INTO seller_documents (vendor_id, doc_type, doc_url) VALUES (?, "banner", ?)')->execute([$vid, $bannerUrl]);
        } catch (Throwable $e) {
            flash('error', 'Banner upload failed: ' . $e->getMessage());
            redirect('profile.php');
        }
    }

    $kycDoc = !empty($_FILES['kyc_doc']['name']) ? safe_upload_proof($_FILES['kyc_doc'], 'kyc') : null;
    if (!empty($_FILES['kyc_doc']['name']) && $kycDoc === null) {
        flash('error', 'Invalid KYC document file (JPG/PNG/WebP/PDF max 5MB).');
        redirect('profile.php');
    }

    $pdo->prepare(
        'UPDATE vendors
         SET business_name = ?, short_description = ?, established_year = ?,
             website_url = ?, social_facebook = ?, social_instagram = ?, social_tiktok = ?,
             logo_url = ?, logo_webp = ?, banner_url = ?,
             address_line1 = ?, address_city = ?, address_province = ?,
             contact_person = ?, contact_person_phone = ?, contact_person_role = ?,
             bank_name = ?, bank_account_name = ?, bank_account_no = ?, bank_branch = ?,
             connectips_id = ?, esewa_id = ?, citizenship_no = ?,
             kyc_doc = COALESCE(?, kyc_doc)
         WHERE vendor_id = ?'
    )->execute([
        $bizName,
        $shortDesc !== '' ? mb_substr($shortDesc, 0, 255) : null,
        $estYear,
        $website !== '' ? $website : null,
        $fb !== '' ? $fb : null,
        $ig !== '' ? $ig : null,
        $tt !== '' ? $tt : null,
        $logoUrl,
        $logoWebp !== '' ? $logoWebp : null,
        $bannerUrl !== '' ? $bannerUrl : null,
        $addrLine1 !== '' ? $addrLine1 : null,
        $addrCity !== '' ? $addrCity : null,
        $addrProv !== '' ? $addrProv : null,
        $contactPerson !== '' ? $contactPerson : null,
        $contactPhone !== '' ? $contactPhone : null,
        $contactRole !== '' ? $contactRole : null,
        $bankName !== '' ? $bankName : null,
        $accName !== '' ? $accName : null,
        $accNo !== '' ? $accNo : null,
        $branch !== '' ? $branch : null,
        $cips !== '' ? $cips : null,
        $esewa !== '' ? $esewa : null,
        $cit !== '' ? $cit : null,
        $kycDoc,
        $vid,
    ]);

    $_SESSION['vendor_name'] = $bizName;
    log_audit('seller', $vid, 'seller_profile_update', 'Updated shop profile, branding & bank details');
    flash('success', 'Shop profile, branding & bank details updated.');
    redirect('profile.php');
}

$nepalProvinces = ['Koshi', 'Madhesh', 'Bagmati', 'Gandaki', 'Lumbini', 'Karnali', 'Sudurpashchim'];

$pageTitle = 'Seller Profile & Bank — TRUNK';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Seller Settings</div>
        <h1 class="h3 fw-bold mb-0">Shop, Branding &amp; <span class="text-trunk-gradient">Bank Profile</span></h1>
      </div>
      <a href="index.php" class="btn btn-trunk-outline btn-sm">&larr; Dashboard</a>
    </div>

    <form method="post" action="profile.php" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 shadow-sm d-grid gap-4">
      <?= csrf_field() ?>

      <!-- Shop Info & Branding -->
      <div>
        <h2 class="h5 fw-bold mb-3">Shop Information &amp; Branding</h2>
        <div class="row g-3">
          <div class="col-md-8">
            <label class="form-label small fw-semibold">Shop / Business Name *</label>
            <input type="text" name="business_name" value="<?= e((string) ($v['business_name'] ?? '')) ?>" class="form-control rounded-3" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Established Year</label>
            <input type="number" name="established_year" min="1900" max="<?= date('Y') ?>" value="<?= e((string) ($v['established_year'] ?? '')) ?>" class="form-control rounded-3">
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Short Description</label>
            <input type="text" name="short_description" maxlength="255" value="<?= e((string) ($v['short_description'] ?? '')) ?>" class="form-control rounded-3">
          </div>

          <div class="col-md-6">
            <label class="form-label small fw-semibold">Shop Logo (Mandatory, JPG/PNG/WebP max 2MB) *</label>
            <div class="d-flex align-items-center gap-3 mb-2">
              <?php if (!empty($v['logo_url'])): ?>
                <img src="../<?= e((string) $v['logo_url']) ?>" alt="Shop Logo" class="rounded-3 border" style="width:64px;height:64px;object-fit:cover;">
                <span class="small text-muted">Mandatory logo active (upload new file to replace; cannot be removed).</span>
              <?php else: ?>
                <span class="small text-danger fw-semibold">No logo uploaded yet. Please upload a logo.</span>
              <?php endif; ?>
            </div>
            <input type="file" name="logo" accept=".jpg,.jpeg,.png,.webp" class="form-control rounded-3" <?= empty($v['logo_url']) ? 'required' : '' ?>>
          </div>

          <div class="col-md-6">
            <label class="form-label small fw-semibold">Shop Banner (Optional, JPG/PNG/WebP)</label>
            <?php if (!empty($v['banner_url'])): ?>
              <div class="mb-2">
                <img src="../<?= e((string) $v['banner_url']) ?>" alt="Shop Banner" class="rounded-3 border" style="height:64px;width:160px;object-fit:cover;">
              </div>
            <?php endif; ?>
            <input type="file" name="banner" accept=".jpg,.jpeg,.png,.webp" class="form-control rounded-3">
          </div>
        </div>
      </div>

      <!-- Social & Website -->
      <div class="border-top pt-4">
        <h2 class="h5 fw-bold mb-3">Website &amp; Social Links</h2>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label small fw-semibold">Website URL</label><input type="url" name="website_url" value="<?= e((string) ($v['website_url'] ?? '')) ?>" placeholder="https://..." class="form-control rounded-3"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Facebook</label><input type="text" name="social_facebook" value="<?= e((string) ($v['social_facebook'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Instagram</label><input type="text" name="social_instagram" value="<?= e((string) ($v['social_instagram'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">TikTok</label><input type="text" name="social_tiktok" value="<?= e((string) ($v['social_tiktok'] ?? '')) ?>" class="form-control rounded-3"></div>
        </div>
      </div>

      <!-- Address & Contact -->
      <div class="border-top pt-4">
        <h2 class="h5 fw-bold mb-3">Address &amp; Contact Person</h2>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label small fw-semibold">Address Line 1</label><input type="text" name="address_line1" value="<?= e((string) ($v['address_line1'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">City</label><input type="text" name="address_city" value="<?= e((string) ($v['address_city'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Province</label>
            <select name="address_province" class="form-select rounded-3">
              <option value="">Select Province</option>
              <?php foreach ($nepalProvinces as $prov): ?>
                <option value="<?= e($prov) ?>" <?= ($v['address_province'] ?? '') === $prov ? 'selected' : '' ?>><?= e($prov) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Contact Person</label><input type="text" name="contact_person" value="<?= e((string) ($v['contact_person'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Contact Phone</label><input type="text" name="contact_person_phone" value="<?= e((string) ($v['contact_person_phone'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Role</label><input type="text" name="contact_person_role" value="<?= e((string) ($v['contact_person_role'] ?? '')) ?>" class="form-control rounded-3"></div>
        </div>
      </div>

      <!-- Bank & KYC -->
      <div class="border-top pt-4">
        <h2 class="h5 fw-bold mb-3">Bank &amp; Payout Details</h2>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label small fw-semibold">Bank Name</label><input type="text" name="bank_name" value="<?= e((string) ($v['bank_name'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Account Holder Name</label><input type="text" name="bank_account_name" value="<?= e((string) ($v['bank_account_name'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Bank Account No.</label><input type="text" name="bank_account_no" value="<?= e((string) ($v['bank_account_no'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Branch</label><input type="text" name="bank_branch" value="<?= e((string) ($v['bank_branch'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">ConnectIPS ID</label><input type="text" name="connectips_id" value="<?= e((string) ($v['connectips_id'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">eSewa ID</label><input type="text" name="esewa_id" value="<?= e((string) ($v['esewa_id'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Citizenship No.</label><input type="text" name="citizenship_no" value="<?= e((string) ($v['citizenship_no'] ?? '')) ?>" class="form-control rounded-3"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Upload Additional KYC Doc (JPG/PNG/WebP/PDF)</label><input type="file" name="kyc_doc" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3"></div>
        </div>
      </div>

      <div>
        <button type="submit" class="btn btn-trunk px-4">Save Shop &amp; Payout Profile</button>
      </div>
    </form>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
