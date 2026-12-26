<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    session_start();
    flash('success', 'Logged out from Seller Portal.');
    redirect('login.php');
}

if (is_seller()) {
    redirect('index.php');
}

// IP + Email Rate Limiter: max 5 failed attempts per 15 minutes
function seller_rl_file(string $email = ''): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    return rtrim(sys_get_temp_dir(), '/\\') . '/trunk_seller_rl_' . hash('sha256', $ip . '|' . strtolower(trim($email))) . '.json';
}

function seller_rl_attempts(string $email = ''): array
{
    $file = seller_rl_file($email);
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data)) {
        return [];
    }
    $cutoff = time() - 900;
    return array_values(array_filter($data, static fn ($ts) => is_int($ts) && $ts >= $cutoff));
}

function seller_rl_record(string $email = ''): void
{
    $attempts = seller_rl_attempts($email);
    $attempts[] = time();
    file_put_contents(seller_rl_file($email), json_encode($attempts), LOCK_EX);
}

function seller_rl_clear(string $email = ''): void
{
    $file = seller_rl_file($email);
    if (is_file($file)) {
        @unlink($file);
    }
}

$ipAttempts = seller_rl_attempts('');
$isIpLocked = count($ipAttempts) >= 8;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $pass = (string) ($_POST['password'] ?? '');

    $emailAttempts = seller_rl_attempts($email);
    if ($isIpLocked || count($emailAttempts) >= 5) {
        $baseTs = $isIpLocked ? ($ipAttempts[0] ?? time()) : ($emailAttempts[0] ?? time());
        $retryMins = max(1, (int) ceil((($baseTs + 900) - time()) / 60));
        flash('error', "Too many failed login attempts. Try again in {$retryMins} minute(s).");
        redirect('login.php');
    }

    $stmt = db()->prepare(
        'SELECT vu.vendor_user_id, vu.vendor_id, vu.password_hash,
                v.business_name, v.status, v.kyc_status, v.kyc_progress, v.kyc_stage, v.status_reason
         FROM vendor_users vu
         JOIN vendors v ON vu.vendor_id = v.vendor_id
         WHERE LOWER(vu.email) = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $u = $stmt->fetch();

    if ($u && password_verify($pass, (string) $u['password_hash'])) {
        seller_rl_clear($email);
        seller_rl_clear('');

        $vid = (int) $u['vendor_id'];
        $stepStmt = db()->prepare('SELECT COUNT(DISTINCT step) FROM seller_onboarding_steps WHERE vendor_id = ?');
        $stepStmt->execute([$vid]);
        $stepsDone = (int) $stepStmt->fetchColumn();

        if ($u['status'] === 'suspended') {
            flash('error', 'Your seller account is suspended.' . (!empty($u['status_reason']) ? ' Reason: ' . $u['status_reason'] : ''));
            redirect('login.php');
        }

        // Returned for category update / KYC rejected / incomplete onboarding -> allow onboarding.php ONLY
        $kycStage = (string) ($u['kyc_stage'] ?? 'submitted');
        if ($u['status'] === 'pending' && ($kycStage === 'returned' || $u['kyc_status'] === 'rejected' || $stepsDone < 6)) {
            session_regenerate_id(true);
            $_SESSION['vendor_user_id'] = (int) $u['vendor_user_id'];
            $_SESSION['vendor_id'] = $vid;
            $_SESSION['vendor_name'] = (string) $u['business_name'];
            $_SESSION['seller_ua_hash'] = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'cli'));
            $_SESSION['seller_last_activity'] = time();

            if ($kycStage === 'returned') {
                flash('error', 'Action required: ' . ($u['status_reason'] ?: 'Please update your requested categories to match your PAN/business nature.'));
                redirect('onboarding.php?step=3');
            }
            if ($u['kyc_status'] === 'rejected') {
                flash('error', 'KYC rejected: ' . ($u['status_reason'] ?: 'Please re-upload valid KYC documents.'));
                redirect('onboarding.php?step=4');
            }
            redirect('onboarding.php?step=' . min(6, $stepsDone + 1));
        }

        if ($u['status'] !== 'approved' || $u['kyc_status'] !== 'verified') {
            $prog = (int) ($u['kyc_progress'] ?? 0);
            $stageLabel = $prog >= 50 ? 'Documents verified (KYC 50% complete) — category verification in progress.' : 'Profile & KYC documents are currently under review.';
            flash('error', $stageLabel . ' You will receive an email once fully approved.');
            redirect('login.php');
        }

        session_regenerate_id(true);
        $_SESSION['vendor_user_id'] = (int) $u['vendor_user_id'];
        $_SESSION['vendor_id'] = $vid;
        $_SESSION['vendor_name'] = (string) $u['business_name'];
        $_SESSION['seller_ua_hash'] = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'cli'));
        $_SESSION['seller_last_activity'] = time();

        db()->prepare('UPDATE vendor_users SET last_login = NOW() WHERE vendor_user_id = ?')
            ->execute([(int) $u['vendor_user_id']]);
        log_audit('seller', $vid, 'seller_login', 'Signed in to Seller Admin Portal');
        flash('success', 'Welcome, ' . $u['business_name'] . '!');
        redirect('index.php');
    }

    seller_rl_record($email);
    seller_rl_record('');
    $remaining = max(0, 5 - count(seller_rl_attempts($email)));
    flash('error', $remaining > 0
        ? "Invalid email or password. ({$remaining} attempt(s) remaining)"
        : 'Invalid email or password. Account temporarily locked for 15 minutes.');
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
        <p class="small text-muted mb-0">Protected Seller Admin Access</p>
      </div>
      <form method="post" action="login.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Registered Email</label>
          <input type="email" name="email" class="form-control rounded-3" autocomplete="username" required>
        </div>
        <div class="mb-4">
          <label class="form-label small fw-semibold">Password</label>
          <input type="password" name="password" class="form-control rounded-3" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-trunk w-100"><i class="bi bi-shield-lock me-1"></i>Sign In Securely</button>
      </form>
      <div class="text-center small text-muted mt-3">
        Want to sell on TRUNK? <a href="onboarding.php" class="fw-semibold">Apply &amp; Submit KYC</a>
      </div>
      <hr class="my-3">
      <div class="d-flex justify-content-between align-items-center small">
        <a href="../index.php" class="text-decoration-none text-muted"><i class="bi bi-arrow-left me-1"></i>Back to Homepage</a>
        <a href="../customer-login.php" class="text-decoration-none fw-semibold" style="color:var(--trunk-emerald);">Customer Login &rarr;</a>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
