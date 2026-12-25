<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';

$pending = $_SESSION['pending_customer'] ?? null;
if (!$pending || empty($_SESSION['otp_verified'])) {
    redirect('index.php');
}

$pdo = db();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pass = (string) ($_POST['password'] ?? '');
    $pass2 = (string) ($_POST['password_confirm'] ?? '');

    if (strlen($pass) < 8) {
        $error = 'Password must be at least 8 characters long.';
    } elseif ($pass !== $pass2) {
        $error = 'Passwords do not match.';
    } else {
        $email = (string) $pending['email'];
        $phone = (string) $pending['phone'];
        $name = (string) $pending['name'];
        $guestCid = !empty($pending['customer_id']) ? (int) $pending['customer_id'] : null;

        // Layer 1 duplicate mobile check (excluding current guest row if upgrading from checkout)
        $mStmt = $pdo->prepare('SELECT customer_id, password_hash FROM customers WHERE phone = ? AND deleted_at IS NULL LIMIT 1');
        $mStmt->execute([$phone]);
        $mRow = $mStmt->fetch();
        if ($mRow && (!empty($mRow['password_hash']) || ($guestCid !== null && (int) $mRow['customer_id'] !== $guestCid))) {
            $error = 'This mobile number is already registered. Please login instead.';
        } else {
            $eStmt = $pdo->prepare('SELECT customer_id, password_hash FROM customers WHERE email = ? AND deleted_at IS NULL LIMIT 1');
            $eStmt->execute([$email]);
            $eRow = $eStmt->fetch();
            if ($eRow && (!empty($eRow['password_hash']) || ($guestCid !== null && (int) $eRow['customer_id'] !== $guestCid))) {
                $error = 'This email is already registered. Please login instead.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $hash = password_hash($pass, PASSWORD_DEFAULT);

                    $ageConf = !empty($pending['age_confirmed']) ? 1 : 0;
                    $mktOpt = !empty($pending['marketing_opt_in']) ? 1 : 0;
                    if ($guestCid !== null) {
                        $pdo->prepare('UPDATE customers SET full_name = ?, email = ?, phone = ?, password_hash = ?, email_verified_at = NOW(), consent_terms_at = NOW(), consent_age_confirmed = ?, marketing_opt_in = ?, is_active = 1 WHERE customer_id = ?')
                            ->execute([$name, $email, $phone, $hash, $ageConf, $mktOpt, $guestCid]);
                        $customerId = $guestCid;
                    } else {
                        $pdo->prepare('INSERT INTO customers (full_name, email, phone, password_hash, email_verified_at, consent_terms_at, consent_age_confirmed, marketing_opt_in, is_active) VALUES (?, ?, ?, ?, NOW(), NOW(), ?, ?, 1)')
                            ->execute([$name, $email, $phone, $hash, $ageConf, $mktOpt]);
                        $customerId = (int) $pdo->lastInsertId();
                    }

                    if (!empty($pending['order_id'])) {
                        $pdo->prepare('UPDATE orders SET customer_id = ? WHERE order_id = ?')
                            ->execute([$customerId, (int) $pending['order_id']]);
                    }
                    // Also link any previous guest orders placed with the same phone
                    $pdo->prepare('UPDATE orders SET customer_id = ? WHERE ship_phone = ? AND customer_id IS NULL')
                        ->execute([$customerId, $phone]);

                    $pdo->commit();

                    session_regenerate_id(true);
                    $_SESSION['customer_id'] = $customerId;
                    $_SESSION['customer_name'] = $name;
                    $_SESSION['customer_email'] = $email;
                    set_guest_identity($customerId);

                    unset($_SESSION['pending_customer'], $_SESSION['otp_verified'], $_SESSION['otp_sent']);
                    flash('success', 'Welcome! Your TRUNK account is created and email verified.');
                    redirect('customer-account.php');
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    if ((string) $e->getCode() === '23000') {
                        $error = 'This email or mobile number is already registered. Please login instead.';
                    } else {
                        error_log('Customer set password error: ' . $e->getMessage());
                        $error = 'Something went wrong. Please try again.';
                    }
                }
            }
        }
    }
}

$pageTitle = 'Set Password — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-5">
  <div class="container-fluid px-3" style="max-width:480px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <h1 class="h4 fw-bold mb-1">Create Your Password</h1>
      <p class="small text-muted mb-3">Email verified &#10003; — set a password to access your orders anytime.</p>

      <?php if ($error !== ''): ?>
        <div class="alert alert-danger small rounded-3"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="customer-set-password.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Password (min 8 characters)</label>
          <input type="password" name="password" class="form-control rounded-3" minlength="8" required>
        </div>
        <div class="mb-4">
          <label class="form-label small fw-semibold">Confirm Password</label>
          <input type="password" name="password_confirm" class="form-control rounded-3" minlength="8" required>
        </div>
        <button type="submit" class="btn btn-trunk w-100">Create Account &amp; Continue</button>
      </form>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
