<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
header('X-Robots-Tag: noindex, nofollow');

// Logout handler
if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    session_start();
    flash('success', 'Logged out successfully.');
    redirect('../index.php');
}

$expectedGate = (string) (getenv('ADMIN_GATE_KEY') ?: setting('admin_gate_key', 'trk_adm_9f4k2x8m'));
if (isset($_GET['gate']) && hash_equals($expectedGate, (string) $_GET['gate'])) {
    $_SESSION['admin_gate_ok'] = true;
    redirect('login.php');
}

if (is_admin()) {
    redirect('orders.php');
}

if (empty($_SESSION['admin_gate_ok'])) {
    http_response_code(404);
    $pageTitle = '404 Not Found — TRUNK';
    require __DIR__ . '/../includes/header.php';
    ?>
    <section class="py-5">
      <div class="container-fluid px-3 text-center py-5" style="max-width:460px;">
        <div class="bg-white border rounded-4 p-5 shadow-sm">
          <div class="fs-1 fw-bold text-muted mb-2">404</div>
          <h1 class="h5 fw-bold mb-2">Page Not Found</h1>
          <p class="small text-muted mb-4">The page you are looking for does not exist.</p>
          <a href="../index.php" class="btn btn-trunk rounded-pill px-4"><i class="bi bi-arrow-left me-1"></i>Back to Homepage</a>
        </div>
      </div>
    </section>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

// Lightweight IP-based rate limiter: max 5 failed attempts per 15 minutes
function rate_limit_file(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    return rtrim(sys_get_temp_dir(), '/\\') . '/trunk_admin_rl_' . hash('sha256', $ip) . '.json';
}

function get_rate_limit_attempts(): array
{
    $file = rate_limit_file();
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data)) {
        return [];
    }
    $cutoff = time() - 900; // 15 minutes
    return array_values(array_filter($data, static fn ($ts) => is_int($ts) && $ts >= $cutoff));
}

function record_failed_attempt(): void
{
    $attempts = get_rate_limit_attempts();
    $attempts[] = time();
    file_put_contents(rate_limit_file(), json_encode($attempts), LOCK_EX);
}

function clear_rate_limit(): void
{
    $file = rate_limit_file();
    if (is_file($file)) {
        @unlink($file);
    }
}

$attempts = get_rate_limit_attempts();
$isLocked = count($attempts) >= 5;
$retryMins = $isLocked ? max(1, (int) ceil((($attempts[0] + 900) - time()) / 60)) : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if ($isLocked) {
        flash('error', "Too many failed login attempts. Please try again in {$retryMins} minute(s).");
        redirect('login.php');
    }

    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $stmt = db()->prepare('SELECT admin_id, username, password_hash, role FROM admins WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, (string) $admin['password_hash'])) {
        clear_rate_limit();
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['admin_id'];
        $_SESSION['admin_username'] = (string) $admin['username'];
        $_SESSION['admin_role'] = (string) $admin['role'];
        db()->prepare('UPDATE admins SET last_login = NOW() WHERE admin_id = ?')
            ->execute([(int) $admin['admin_id']]);

        if (password_verify('admin123', (string) $admin['password_hash'])) {
            $_SESSION['force_pw_change'] = true;
            flash('error', 'Default password detected. You must change your password before continuing.');
            redirect('change_password.php');
        }

        unset($_SESSION['force_pw_change']);
        flash('success', 'Welcome back, ' . $admin['username'] . '!');
        redirect('orders.php');
    }

    record_failed_attempt();
    $remaining = max(0, 5 - count(get_rate_limit_attempts()));
    flash('error', $remaining > 0
        ? "Invalid username or password. ({$remaining} attempt(s) remaining)"
        : 'Too many failed login attempts. Locked for 15 minutes.');
    redirect('login.php');
}

$pageTitle = 'Admin Login — TRUNK';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:420px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <div class="text-center mb-4">
        <img src="../assets/images/logo.png" alt="TRUNK" class="trunk-logo-img mb-2">
        <h1 class="h4 fw-bold mb-1">TRUNK Admin</h1>
        <p class="small text-muted mb-0">Sign in to manage orders &amp; payment verification</p>
      </div>

      <?php if ($isLocked): ?>
        <div class="alert alert-danger small rounded-3">
          <i class="bi bi-shield-lock me-1"></i>Too many failed attempts. Try again in <?= $retryMins ?> minute(s).
        </div>
      <?php endif; ?>

      <form method="post" action="login.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Username</label>
          <input type="text" name="username" class="form-control rounded-3" autocomplete="username" required <?= $isLocked ? 'disabled' : '' ?>>
        </div>
        <div class="mb-4">
          <label class="form-label small fw-semibold">Password</label>
          <input type="password" name="password" class="form-control rounded-3" autocomplete="current-password" required <?= $isLocked ? 'disabled' : '' ?>>
        </div>
        <button type="submit" class="btn btn-trunk w-100" <?= $isLocked ? 'disabled' : '' ?>>
          <i class="bi bi-box-arrow-in-right me-1"></i>Sign In
        </button>
      </form>
      <div class="text-center mt-4 pt-3 border-top">
        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1">
          🇳🇵 Made in Nepal &middot; Developed &amp; Managed by NextGen Innovations
        </span>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
