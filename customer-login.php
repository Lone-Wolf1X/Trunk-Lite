<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';

if (!empty($_SESSION['customer_id'])) {
    redirect('customer-account.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identifier = strtolower(preg_replace('/\s+/', '', trim((string) ($_POST['identifier'] ?? ''))));
    $password = (string) ($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $error = 'Please enter your email/mobile and password.';
    } else {
        $stmt = db()->prepare(
            'SELECT * FROM customers
             WHERE (email = ? OR phone = ?) AND is_active = 1 AND deleted_at IS NULL AND password_hash IS NOT NULL
             LIMIT 1'
        );
        $stmt->execute([$identifier, $identifier]);
        $customer = $stmt->fetch();

        if ($customer && password_verify($password, (string) $customer['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['customer_id'] = (int) $customer['customer_id'];
            $_SESSION['customer_name'] = (string) $customer['full_name'];
            $_SESSION['customer_email'] = (string) ($customer['email'] ?? '');
            set_guest_identity((int) $customer['customer_id']);

            flash('success', 'Welcome back, ' . $customer['full_name'] . '!');
            redirect('customer-account.php');
        } else {
            $error = 'Invalid email/mobile or password.';
        }
    }
}

$pageTitle = 'Customer Login — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-5">
  <div class="container-fluid px-3" style="max-width:440px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <div class="text-center mb-4">
        <img src="assets/images/logo.png" alt="TRUNK" class="trunk-logo-img mb-2">
        <h1 class="h4 fw-bold mb-1">Login to TRUNK</h1>
        <p class="small text-muted mb-0">Sign in with your Email or Mobile Number</p>
      </div>

      <?php if ($error !== ''): ?>
        <div class="alert alert-danger small rounded-3"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="customer-login.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Email or Mobile</label>
          <input type="text" name="identifier" class="form-control rounded-3" placeholder="you@example.com or 98XXXXXXXX" required autofocus>
        </div>
        <div class="mb-4">
          <label class="form-label small fw-semibold">Password</label>
          <input type="password" name="password" class="form-control rounded-3" required>
        </div>
        <button type="submit" class="btn btn-trunk w-100">Login</button>
      </form>

      <div class="d-flex justify-content-between mt-3 small">
        <a href="customer-forgot.php" class="text-muted">Forgot password?</a>
        <span>New here? <a href="customer-register.php" class="fw-semibold">Create account</a></span>
      </div>
      <hr class="my-3">
      <div class="d-flex justify-content-between align-items-center small">
        <a href="index.php" class="text-decoration-none text-muted"><i class="bi bi-arrow-left me-1"></i>Back to Homepage</a>
        <a href="seller/login.php" class="text-decoration-none fw-semibold" style="color:var(--trunk-emerald);">Seller Login &rarr;</a>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
