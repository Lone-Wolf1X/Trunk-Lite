<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    session_start();
    flash('success', 'Logged out from Seller Portal.');
    redirect('login.php');
}

if (is_seller()) {
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim((string) ($_POST['email'] ?? ''));
    $pass = (string) ($_POST['password'] ?? '');

    $stmt = db()->prepare(
        'SELECT vu.vendor_user_id, vu.vendor_id, vu.password_hash, v.business_name, v.status
         FROM vendor_users vu
         JOIN vendors v ON vu.vendor_id = v.vendor_id
         WHERE vu.email = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $u = $stmt->fetch();

    if ($u && password_verify($pass, (string) $u['password_hash'])) {
        if ($u['status'] !== 'approved') {
            flash('error', 'Your seller account is currently ' . $u['status'] . '. Please contact TRUNK Admin.');
            redirect('login.php');
        }
        session_regenerate_id(true);
        $_SESSION['vendor_user_id'] = (int) $u['vendor_user_id'];
        $_SESSION['vendor_id'] = (int) $u['vendor_id'];
        $_SESSION['vendor_name'] = (string) $u['business_name'];
        db()->prepare('UPDATE vendor_users SET last_login = NOW() WHERE vendor_user_id = ?')
            ->execute([(int) $u['vendor_user_id']]);
        flash('success', 'Welcome, ' . $u['business_name'] . '!');
        redirect('index.php');
    }

    flash('error', 'Invalid email or password.');
    redirect('login.php');
}

$pageTitle = 'Seller Login — TRUNK';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-5">
  <div class="container-fluid px-3" style="max-width:420px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <div class="text-center mb-4">
        <img src="../assets/images/logo.png" alt="TRUNK" class="trunk-logo-img mb-2">
        <h1 class="h4 fw-bold mb-1">TRUNK Seller Portal</h1>
        <p class="small text-muted mb-0">Sign in to manage products, orders &amp; settlements</p>
      </div>
      <form method="post" action="login.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Email</label>
          <input type="email" name="email" class="form-control rounded-3" required>
        </div>
        <div class="mb-4">
          <label class="form-label small fw-semibold">Password</label>
          <input type="password" name="password" class="form-control rounded-3" required>
        </div>
        <button type="submit" class="btn btn-trunk w-100">Sign In</button>
      </form>
      <div class="text-center small text-muted mt-3">
        Want to sell on TRUNK? <a href="onboarding.php" class="fw-semibold">Apply &amp; Submit KYC</a><br>
        Demo: <code>seller@trunk.com</code> / <code>seller123</code>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
