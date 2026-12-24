<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $bankName = trim((string) ($_POST['bank_name'] ?? ''));
    $accName = trim((string) ($_POST['bank_account_name'] ?? ''));
    $accNo = trim((string) ($_POST['bank_account_no'] ?? ''));
    $branch = trim((string) ($_POST['bank_branch'] ?? ''));
    $cips = trim((string) ($_POST['connectips_id'] ?? ''));
    $esewa = trim((string) ($_POST['esewa_id'] ?? ''));
    $cit = trim((string) ($_POST['citizenship_no'] ?? ''));
    $kycDoc = !empty($_FILES['kyc_doc']['name']) ? safe_upload_proof($_FILES['kyc_doc'], 'kyc') : null;

    $pdo->prepare(
        'UPDATE vendors SET bank_name = ?, bank_account_name = ?, bank_account_no = ?, bank_branch = ?, connectips_id = ?, esewa_id = ?, citizenship_no = ?, kyc_doc = COALESCE(?, kyc_doc) WHERE vendor_id = ?'
    )->execute([$bankName, $accName, $accNo, $branch, $cips, $esewa, $cit, $kycDoc, $vid]);

    flash('success', 'Bank & KYC profile updated.');
    redirect('profile.php');
}

$stmt = $pdo->prepare('SELECT * FROM vendors WHERE vendor_id = ? LIMIT 1');
$stmt->execute([$vid]);
$v = $stmt->fetch();

$pageTitle = 'Seller Profile & Bank — TRUNK';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4" style="max-width:760px;">
    <h1 class="h3 fw-bold mb-4">Shop, Bank &amp; <span class="text-trunk-gradient">KYC Profile</span></h1>

    <form method="post" action="profile.php" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 shadow-sm">
      <?= csrf_field() ?>
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Bank Name</label><input type="text" name="bank_name" value="<?= e($v['bank_name'] ?? '') ?>" class="form-control rounded-3"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Account Holder Name</label><input type="text" name="bank_account_name" value="<?= e($v['bank_account_name'] ?? '') ?>" class="form-control rounded-3"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Bank Account No.</label><input type="text" name="bank_account_no" value="<?= e($v['bank_account_no'] ?? '') ?>" class="form-control rounded-3"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Branch</label><input type="text" name="bank_branch" value="<?= e($v['bank_branch'] ?? '') ?>" class="form-control rounded-3"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">ConnectIPS ID</label><input type="text" name="connectips_id" value="<?= e($v['connectips_id'] ?? '') ?>" class="form-control rounded-3"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">eSewa ID</label><input type="text" name="esewa_id" value="<?= e($v['esewa_id'] ?? '') ?>" class="form-control rounded-3"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Citizenship No.</label><input type="text" name="citizenship_no" value="<?= e($v['citizenship_no'] ?? '') ?>" class="form-control rounded-3"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Upload KYC Doc (JPG/PNG/PDF)</label><input type="file" name="kyc_doc" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3"></div>
      </div>
      <button type="submit" class="btn btn-trunk mt-4">Save Payout &amp; KYC Details</button>
    </form>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
