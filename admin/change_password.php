<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$adminId = (int) $_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $current = (string) ($_POST['current_password'] ?? '');
    $newPw = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    $stmt = db()->prepare('SELECT password_hash FROM admins WHERE admin_id = ? LIMIT 1');
    $stmt->execute([$adminId]);
    $hash = (string) $stmt->fetchColumn();

    if (!password_verify($current, $hash)) {
        flash('error', 'Current password is incorrect.');
        redirect('change_password.php');
    }
    if (strlen($newPw) < 8) {
        flash('error', 'New password must be at least 8 characters long.');
        redirect('change_password.php');
    }
    if ($newPw === 'admin123' || $newPw === $current) {
        flash('error', 'Please choose a strong, new password (not admin123).');
        redirect('change_password.php');
    }
    if ($newPw !== $confirm) {
        flash('error', 'New password and confirmation do not match.');
        redirect('change_password.php');
    }

    db()->prepare('UPDATE admins SET password_hash = ? WHERE admin_id = ?')
        ->execute([password_hash($newPw, PASSWORD_DEFAULT), $adminId]);

    unset($_SESSION['force_pw_change']);
    session_regenerate_id(true);
    flash('success', 'Password updated successfully.');
    redirect('orders.php');
}

$pageTitle = 'Change Password — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:460px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <h1 class="h4 fw-bold mb-1">Change Admin Password</h1>
      <p class="small text-muted mb-4">For security, default passwords must be replaced with a strong password (min 8 chars).</p>
      <form method="post" action="change_password.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Current Password</label>
          <input type="password" name="current_password" class="form-control rounded-3" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">New Password (min 8 chars)</label>
          <input type="password" name="new_password" minlength="8" class="form-control rounded-3" required>
        </div>
        <div class="mb-4">
          <label class="form-label small fw-semibold">Confirm New Password</label>
          <input type="password" name="confirm_password" minlength="8" class="form-control rounded-3" required>
        </div>
        <button type="submit" class="btn btn-trunk w-100">Update Password</button>
      </form>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
