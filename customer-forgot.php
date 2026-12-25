<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/includes/otp_helper.php';
require_once __DIR__ . '/includes/mail_helper.php';
require_once __DIR__ . '/includes/email_templates.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT customer_id, full_name FROM customers WHERE email = ? AND password_hash IS NOT NULL AND is_active = 1 AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$email]);
        $cust = $stmt->fetch();

        if ($cust && can_send_otp($pdo, $email)) {
            $otp = create_otp($pdo, $email, null, 'password_reset');
            send_mail(
                $email,
                $cust['full_name'],
                'Reset your password — TRUNK Store',
                otp_email_html($otp, $cust['full_name']),
                otp_email_text($otp, $cust['full_name'])
            );
        }

        $_SESSION['reset_email'] = $email;
        flash('success', 'If an account exists for that email, a 6-digit reset OTP has been sent.');
        redirect('customer-reset.php');
    }
}

$pageTitle = 'Forgot Password — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-5">
  <div class="container-fluid px-3" style="max-width:440px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <h1 class="h4 fw-bold mb-1">Forgot Password</h1>
      <p class="small text-muted mb-3">Enter your registered email to receive a 6-digit reset OTP.</p>
      <?php if ($error !== ''): ?><div class="alert alert-danger small rounded-3"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="customer-forgot.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Registered Email</label>
          <input type="email" name="email" class="form-control rounded-3" required autofocus>
        </div>
        <button type="submit" class="btn btn-trunk w-100">Send Reset OTP</button>
      </form>
      <div class="text-center mt-3 small"><a href="customer-login.php">Back to Login</a></div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
