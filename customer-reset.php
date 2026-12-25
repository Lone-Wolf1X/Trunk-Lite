<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/includes/otp_helper.php';

$email = (string) ($_SESSION['reset_email'] ?? '');
if ($email === '') {
    redirect('customer-forgot.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $otp = trim((string) ($_POST['otp'] ?? ''));
    $pass = (string) ($_POST['password'] ?? '');
    $pass2 = (string) ($_POST['password_confirm'] ?? '');

    if (strlen($pass) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($pass !== $pass2) {
        $error = 'Passwords do not match.';
    } else {
        $vRes = verify_otp_detailed(db(), $email, $otp, 'password_reset');
        if (!$vRes['ok']) {
            $error = (string) $vRes['message'];
        } else {
            db()->prepare('UPDATE customers SET password_hash = ? WHERE email = ?')
                ->execute([password_hash($pass, PASSWORD_DEFAULT), $email]);
            unset($_SESSION['reset_email']);
            flash('success', 'Password reset successfully! Please login with your new password.');
            redirect('customer-login.php');
        }
    }
}

$pageTitle = 'Reset Password — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-5">
  <div class="container-fluid px-3" style="max-width:460px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <h1 class="h4 fw-bold mb-1">Reset Password</h1>
      <p class="small text-muted mb-3">Enter the 6-digit OTP sent to <strong><?= e($email) ?></strong></p>
      <?php if ($error !== ''): ?><div class="alert alert-danger small rounded-3"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="customer-reset.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label small fw-semibold">6-Digit OTP</label>
          <input type="text" name="otp" maxlength="6" pattern="\d{6}" inputmode="numeric" class="form-control text-center rounded-3" required autofocus>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">New Password (min 8 chars)</label>
          <input type="password" name="password" minlength="8" class="form-control rounded-3" required>
        </div>
        <div class="mb-4">
          <label class="form-label small fw-semibold">Confirm New Password</label>
          <input type="password" name="password_confirm" minlength="8" class="form-control rounded-3" required>
        </div>
        <button type="submit" class="btn btn-trunk w-100">Update Password</button>
      </form>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
