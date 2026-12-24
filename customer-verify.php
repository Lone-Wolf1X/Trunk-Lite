<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/includes/otp_helper.php';
require_once __DIR__ . '/includes/mail_helper.php';
require_once __DIR__ . '/includes/email_templates.php';

$pending = $_SESSION['pending_customer'] ?? null;
if (!$pending || empty($pending['email'])) {
    redirect('index.php');
}

$pdo = db();
$error = '';
$sent = false;

if (isset($_GET['send']) || empty($_SESSION['otp_sent'])) {
    if (!can_send_otp($pdo, $pending['email'])) {
        $error = 'Please wait 60 seconds before requesting another verification code.';
    } else {
        $otp = create_otp($pdo, $pending['email'], $pending['phone'] ?? null);
        $ok = send_mail(
            $pending['email'],
            $pending['name'] ?? 'Customer',
            'Verify your email — TRUNK Store',
            otp_email_html($otp, $pending['name'] ?? 'Customer')
        );
        if ($ok) {
            $_SESSION['otp_sent'] = true;
            $sent = true;
        } else {
            $error = 'Could not send verification email. Please check your email address or try again.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['otp'])) {
    verify_csrf();
    $otpInput = trim((string) ($_POST['otp'] ?? ''));
    if (verify_otp($pdo, $pending['email'], $otpInput)) {
        $_SESSION['otp_verified'] = true;
        redirect('customer-set-password.php');
    } else {
        $error = 'Invalid or expired OTP code. Please try again.';
    }
}

$pageTitle = 'Verify Email — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-5">
  <div class="container-fluid px-3" style="max-width:480px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <div class="text-center mb-3">
        <i class="bi bi-envelope-check fs-1" style="color:var(--trunk-emerald);"></i>
        <h1 class="h4 fw-bold mt-2 mb-1">Verify Your Email</h1>
        <p class="small text-muted mb-0">We sent a 6-digit code to <strong><?= e($pending['email']) ?></strong></p>
      </div>

      <?php if ($error !== ''): ?>
        <div class="alert alert-danger small rounded-3"><?= e($error) ?></div>
      <?php endif; ?>
      <?php if ($sent): ?>
        <div class="alert alert-success small rounded-3">Verification code sent! Check your inbox (and spam folder).</div>
      <?php endif; ?>

      <form method="post" action="customer-verify.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Enter 6-Digit OTP</label>
          <input type="text" name="otp" class="form-control form-control-lg text-center rounded-3" maxlength="6" pattern="\d{6}" inputmode="numeric" placeholder="••••••" required autofocus>
        </div>
        <button type="submit" class="btn btn-trunk w-100">Verify Email</button>
      </form>

      <div class="d-flex justify-content-between align-items-center mt-3 small">
        <a href="customer-verify.php?send=1">Resend code</a>
        <?php if (!empty($pending['order_number'])): ?>
          <a href="track.php?order_no=<?= urlencode($pending['order_number']) ?>&phone=<?= urlencode($pending['phone']) ?>" class="text-muted">Skip &amp; Track as Guest &rarr;</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
