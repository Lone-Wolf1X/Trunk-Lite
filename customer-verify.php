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
$retryAfter = 0;

if (isset($_GET['send']) || empty($_SESSION['otp_sent'])) {
    $limit = can_send_otp_detailed($pdo, (string) $pending['email']);
    if (!$limit['allowed']) {
        $error = (string) $limit['message'];
        $retryAfter = (int) $limit['retry_after'];
    } else {
        $otp = create_otp($pdo, (string) $pending['email'], $pending['phone'] ?? null);
        $name = (string) ($pending['name'] ?? 'Customer');
        $ok = send_mail(
            (string) $pending['email'],
            $name,
            'Verify your email — TRUNK Store',
            otp_email_html($otp, $name),
            otp_email_text($otp, $name)
        );
        if ($ok) {
            $_SESSION['otp_sent'] = true;
            $_SESSION['otp_sent_at'] = time();
            $sent = true;
            $retryAfter = OTP_RESEND_COOLDOWN;
        } else {
            $error = 'Could not send verification email. Please check your email address or try again.';
        }
    }
} else {
    $elapsed = time() - (int) ($_SESSION['otp_sent_at'] ?? 0);
    $retryAfter = max(0, OTP_RESEND_COOLDOWN - $elapsed);
}

$expiresRemaining = max(0, OTP_VALIDITY_SECONDS - (time() - (int) ($_SESSION['otp_sent_at'] ?? time())));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['otp'])) {
    verify_csrf();
    $otpInput = preg_replace('/\D/', '', trim((string) ($_POST['otp'] ?? '')));
    $vRes = verify_otp_detailed($pdo, (string) $pending['email'], $otpInput);
    if ($vRes['ok']) {
        $_SESSION['otp_verified'] = true;
        redirect('customer-set-password.php');
    } else {
        $error = (string) $vRes['message'];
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
        <p class="small text-muted mb-2">We sent a 6-digit code to <strong><?= e($pending['email']) ?></strong></p>
        <span class="badge bg-light text-dark border rounded-pill px-3 py-1" id="webOtpExpiryBadge">
          Expires in <span id="webOtpExpiryTimer">--:--</span>
        </span>
      </div>

      <?php if ($error !== ''): ?>
        <div class="alert alert-danger small rounded-3"><?= e($error) ?></div>
      <?php endif; ?>
      <?php if ($sent): ?>
        <div class="alert alert-success small rounded-3">Verification code sent (valid for 10 minutes). Check your inbox.</div>
      <?php endif; ?>

      <form method="post" action="customer-verify.php" id="webOtpForm">
        <?= csrf_field() ?>
        <input type="hidden" name="otp" id="webOtpHidden">
        <label class="form-label small fw-semibold d-block text-center mb-2">Enter 6-Digit OTP (Paste supported)</label>
        <div class="d-flex justify-content-center gap-2 mb-3" id="webOtpBoxes">
          <?php for ($i = 0; $i < 6; $i++): ?>
            <input type="text" inputmode="numeric" maxlength="6" class="form-control form-control-lg text-center fw-bold rounded-3 p-0 js-otp-box" style="width:44px;height:52px;" <?= $i === 0 ? 'autofocus' : '' ?>>
          <?php endfor; ?>
        </div>
        <button type="submit" class="btn btn-trunk w-100">Verify Email</button>
      </form>

      <div class="d-flex justify-content-between align-items-center mt-3 small">
        <a href="customer-verify.php?send=1" id="webOtpResendLink" class="<?= $retryAfter > 0 ? 'disabled text-muted text-decoration-none pe-none' : 'fw-semibold' ?>">
          <?= $retryAfter > 0 ? "Resend code in {$retryAfter}s" : 'Resend code' ?>
        </a>
        <?php if (!empty($pending['order_number'])): ?>
          <a href="track.php?order_no=<?= urlencode($pending['order_number']) ?>&phone=<?= urlencode($pending['phone']) ?>" class="text-muted">Skip &amp; Track as Guest &rarr;</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const boxes = Array.from(document.querySelectorAll('.js-otp-box'));
  const hidden = document.getElementById('webOtpHidden');
  const form = document.getElementById('webOtpForm');

  const syncHidden = () => {
    hidden.value = boxes.map(b => b.value.replace(/\D/g, '').slice(0, 1)).join('');
  };

  boxes.forEach((box, idx) => {
    box.addEventListener('input', () => {
      const digits = box.value.replace(/\D/g, '');
      if (digits.length > 1) {
        digits.slice(0, 6).split('').forEach((d, k) => {
          if (boxes[k]) boxes[k].value = d;
        });
        boxes[Math.min(digits.length, 5)].focus();
      } else {
        box.value = digits;
        if (digits && idx < 5) boxes[idx + 1].focus();
      }
      syncHidden();
    });
    box.addEventListener('keydown', (e) => {
      if (e.key === 'Backspace' && !box.value && idx > 0) {
        boxes[idx - 1].value = '';
        boxes[idx - 1].focus();
        syncHidden();
      }
    });
  });

  form?.addEventListener('submit', (e) => {
    syncHidden();
    if (hidden.value.length !== 6) {
      e.preventDefault();
      boxes[0].focus();
    }
  });

  let expLeft = <?= (int) $expiresRemaining ?>;
  let resendLeft = <?= (int) $retryAfter ?>;
  const expEl = document.getElementById('webOtpExpiryTimer');
  const expBadge = document.getElementById('webOtpExpiryBadge');
  const resendEl = document.getElementById('webOtpResendLink');

  const fmt = (s) => String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
  const tick = () => {
    if (expEl) expEl.textContent = fmt(Math.max(0, expLeft));
    if (expLeft <= 0 && expBadge) {
      expBadge.className = 'badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-3 py-1';
      expBadge.textContent = 'Code expired — please resend';
    }
    if (resendEl) {
      if (resendLeft > 0) {
        resendEl.textContent = 'Resend code in ' + resendLeft + 's';
      } else {
        resendEl.textContent = 'Resend code';
        resendEl.className = 'fw-semibold';
      }
    }
  };
  tick();
  setInterval(() => {
    if (expLeft > 0) expLeft--;
    if (resendLeft > 0) resendLeft--;
    tick();
  }, 1000);
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
