<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';

$pdo = db();
$done = false;
$error = '';
$email = strtolower(trim((string) ($_GET['email'] ?? $_POST['email'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $pdo->prepare('UPDATE customers SET marketing_opt_in = 0, unsubscribed_at = NOW() WHERE email = ? AND deleted_at IS NULL')
            ->execute([$email]);
        $done = true;
    }
}

$pageTitle = 'Unsubscribe — TRUNK';
require __DIR__ . '/includes/header.php';
?>
<section class="py-5">
  <div class="container-fluid px-3" style="max-width:480px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <h1 class="h4 fw-bold mb-2">Email &amp; Marketing Unsubscribe</h1>
      <p class="small text-muted mb-4">We respect your inbox. Enter your email below to opt out of promotional emails from TRUNK. Essential order &amp; delivery updates will still be sent.</p>

      <?php if ($done): ?>
        <div class="alert alert-success small rounded-3">
          You have been unsubscribed (<strong><?= e($email) ?></strong>) from promotional messages.
        </div>
        <a href="index.php" class="btn btn-trunk-outline btn-sm">Back to Storefront</a>
      <?php else: ?>
        <?php if ($error !== ''): ?>
          <div class="alert alert-danger small rounded-3"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post" action="unsubscribe.php">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label small fw-semibold" for="unsubEmail">Email Address</label>
            <input type="email" id="unsubEmail" name="email" value="<?= e($email) ?>" class="form-control rounded-3" required>
          </div>
          <button type="submit" class="btn btn-trunk w-100 btn-progress">Unsubscribe</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
