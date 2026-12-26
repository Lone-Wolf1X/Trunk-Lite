<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/mail_helper.php';
if (is_file(__DIR__ . '/../api/v1/helpers/fcm_helper.php')) {
    require_once __DIR__ . '/../api/v1/helpers/fcm_helper.php';
}
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $audience = in_array($_POST['audience'] ?? '', ['customer', 'seller', 'both'], true)
        ? (string) $_POST['audience']
        : 'customer';
    $title = trim((string) ($_POST['title'] ?? ''));
    $body = trim((string) ($_POST['body'] ?? ''));
    $link = trim((string) ($_POST['link'] ?? ''));
    $sendPush = !empty($_POST['send_push']);
    $sendEmail = !empty($_POST['send_email']);

    if ($title === '' || $body === '') {
        flash('error', 'Broadcast Title and Message are required.');
        redirect('broadcast.php');
    }

    $targets = $audience === 'both' ? ['customer', 'seller'] : [$audience];
    $panelSent = 0;
    $emailSent = 0;

    foreach ($targets as $role) {
        if ($role === 'customer') {
            $ids = $pdo->query("SELECT customer_id, full_name, email FROM customers WHERE is_active = 1")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($ids as $c) {
                $cid = (int) $c['customer_id'];
                notify_panel('customer', $cid, 'broadcast', $title, $body, $link !== '' ? $link : '/');
                $panelSent++;
                if ($sendEmail && !empty($c['email'])) {
                    if (@send_mail((string) $c['email'], (string) ($c['full_name'] ?? 'Customer'), $title, nl2br(e($body)))) {
                        $emailSent++;
                    }
                }
            }
            if ($sendPush && function_exists('send_fcm_to_role')) {
                @send_fcm_to_role($pdo, 'customer', $title, $body, [
                    'type' => 'broadcast',
                    'link' => $link !== '' ? $link : '/',
                ]);
            }
        } elseif ($role === 'seller') {
            $sIds = $pdo->query(
                "SELECT v.vendor_id, v.business_name, vu.email
                 FROM vendors v
                 LEFT JOIN vendor_users vu ON vu.vendor_id = v.vendor_id
                 WHERE v.status = 'approved'"
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($sIds as $s) {
                $vid = (int) $s['vendor_id'];
                notify_panel('seller', $vid, 'broadcast', $title, $body, $link !== '' ? $link : '/seller/index.php');
                $panelSent++;
                if ($sendEmail && !empty($s['email'])) {
                    if (@send_mail((string) $s['email'], (string) ($s['business_name'] ?? 'Seller'), $title, nl2br(e($body)))) {
                        $emailSent++;
                    }
                }
            }
            if ($sendPush && function_exists('send_fcm_to_role')) {
                @send_fcm_to_role($pdo, 'seller', $title, $body, [
                    'type' => 'broadcast',
                    'link' => $link !== '' ? $link : '/seller',
                ]);
            }
        }
    }

    log_audit('admin', $adminId, 'admin_broadcast', "Broadcast '{$title}' to {$audience} (panel={$panelSent}, email={$emailSent})", 'broadcast', null);
    flash('success', "Broadcast sent to {$panelSent} account(s)" . ($sendEmail ? " & {$emailSent} email(s)." : '.'));
    redirect('broadcast.php');
}

$history = $pdo->query(
    "SELECT details, created_at FROM audit_logs WHERE action = 'admin_broadcast' ORDER BY log_id DESC LIMIT 20"
)->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Broadcast Center — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Announcements</div>
      <h1 class="h3 fw-bold mb-0">Broadcast <span class="text-trunk-gradient">Notifications &amp; Alerts</span></h1>
      <p class="small text-muted mb-0">Send instant in-app, push (FCM), or email announcements to Customers &amp; Sellers.</p>
    </div>

    <div class="row g-4">
      <div class="col-lg-6">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3"><i class="bi bi-megaphone text-success me-2"></i>New Broadcast</h2>
          <form method="post" action="broadcast.php" class="d-grid gap-3">
            <?= csrf_field() ?>
            <div>
              <label class="form-label small fw-semibold mb-1">Target Audience *</label>
              <select name="audience" class="form-select form-select-sm">
                <option value="customer">All Customers</option>
                <option value="seller">All Approved Sellers</option>
                <option value="both">Both (Customers + Sellers)</option>
              </select>
            </div>
            <div>
              <label class="form-label small fw-semibold mb-1">Title *</label>
              <input type="text" name="title" required placeholder="e.g. Valentine Flash Sale Live Now!" class="form-control form-control-sm">
            </div>
            <div>
              <label class="form-label small fw-semibold mb-1">Message *</label>
              <textarea name="body" rows="4" required placeholder="Write your announcement..." class="form-control form-control-sm"></textarea>
            </div>
            <div>
              <label class="form-label small fw-semibold mb-1">Deep Link / Route (optional)</label>
              <input type="text" name="link" placeholder="e.g. /rewards or /shop" class="form-control form-control-sm">
            </div>
            <div class="d-flex flex-wrap gap-3 small">
              <label class="d-flex align-items-center gap-2">
                <input type="checkbox" name="send_push" value="1" checked>
                <span>Send Mobile Push (FCM)</span>
              </label>
              <label class="d-flex align-items-center gap-2">
                <input type="checkbox" name="send_email" value="1">
                <span>Also Send Email</span>
              </label>
            </div>
            <button type="submit" class="btn btn-trunk rounded-pill">
              <i class="bi bi-send me-1"></i>Send Broadcast Now
            </button>
          </form>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3">Recent Broadcasts</h2>
          <?php if (!$history): ?>
            <p class="small text-muted mb-0">No broadcasts sent yet.</p>
          <?php else: ?>
            <ul class="list-unstyled d-grid gap-2 mb-0 small">
              <?php foreach ($history as $h): ?>
                <li class="border-start border-2 ps-3 py-1" style="border-color:var(--trunk-emerald) !important;">
                  <div class="fw-semibold"><?= e((string) $h['details']) ?></div>
                  <div class="text-muted" style="font-size:11px;"><?= e((string) $h['created_at']) ?></div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
