<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/includes/otp_helper.php';
require_once __DIR__ . '/includes/mail_helper.php';
require_once __DIR__ . '/includes/email_templates.php';

if (!empty($_SESSION['customer_id'])) {
    redirect('customer-account.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone = preg_replace('/\s+/', '', trim((string) ($_POST['phone'] ?? '')));
    $agreeConsent = isset($_POST['agree_consent']);
    $ageConfirmed = isset($_POST['age_confirmed']);
    $marketingOptIn = isset($_POST['marketing_opt_in']) ? 1 : 0;

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Valid full name and email address are required.';
    } elseif (!preg_match('/^9[78]\d{8}$/', $phone)) {
        $error = 'Mobile number must be 10 digits starting with 98 or 97.';
    } elseif (!$agreeConsent || !$ageConfirmed) {
        $error = 'Please accept the Terms & Privacy Policy and confirm age/guardian consent.';
    } else {
        $pdo = db();
        $mChk = $pdo->prepare('SELECT customer_id, password_hash FROM customers WHERE phone = ? AND deleted_at IS NULL LIMIT 1');
        $mChk->execute([$phone]);
        $mRow = $mChk->fetch();
        if ($mRow && !empty($mRow['password_hash'])) {
            $error = 'This mobile number is already registered. Please login instead.';
        } else {
            $eChk = $pdo->prepare('SELECT customer_id, password_hash FROM customers WHERE email = ? AND deleted_at IS NULL LIMIT 1');
            $eChk->execute([$email]);
            $eRow = $eChk->fetch();
            if ($eRow && !empty($eRow['password_hash'])) {
                $error = 'This email is already registered. Please login instead.';
            } else {
                $_SESSION['pending_customer'] = [
                    'customer_id' => $mRow['customer_id'] ?? ($eRow['customer_id'] ?? null),
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'order_id' => null,
                    'age_confirmed' => 1,
                    'marketing_opt_in' => $marketingOptIn,
                ];
                unset($_SESSION['otp_sent'], $_SESSION['otp_verified']);
                redirect('customer-verify.php');
            }
        }
    }
}

$pageTitle = 'Create Account — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-5">
  <div class="container-fluid px-3" style="max-width:460px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <h1 class="h4 fw-bold mb-1">Create TRUNK Account</h1>
      <p class="small text-muted mb-3">Verify your email via OTP to track orders &amp; manage addresses.</p>

      <?php if ($error !== ''): ?>
        <div class="alert alert-danger small rounded-3"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="customer-register.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Full Name *</label>
          <input type="text" name="name" class="form-control rounded-3" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Email *</label>
          <input type="email" name="email" class="form-control rounded-3" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Mobile Number *</label>
          <input type="tel" name="phone" placeholder="98XXXXXXXX" class="form-control rounded-3" required>
        </div>
        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" name="agree_consent" id="regConsent" required>
          <label class="form-check-label small" for="regConsent">
            I agree to the <a href="legal/terms.php" target="_blank">Terms of Service</a> &amp; <a href="legal/privacy.php" target="_blank">Privacy Policy</a> (minimal data collected only for orders).
          </label>
        </div>
        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" name="age_confirmed" id="regAge" required>
          <label class="form-check-label small" for="regAge">
            I am 18+ years old, or registering with parent/guardian consent.
          </label>
        </div>
        <div class="form-check mb-4">
          <input class="form-check-input" type="checkbox" name="marketing_opt_in" id="regMkt">
          <label class="form-check-label small text-muted" for="regMkt">
            Send me seasonal offers (optional — unsubscribe anytime).
          </label>
        </div>
        <button type="submit" class="btn btn-trunk w-100 btn-progress">Send Verification OTP</button>
      </form>

      <div class="text-center mt-3 small">
        Already have an account? <a href="customer-login.php" class="fw-semibold">Login</a>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
