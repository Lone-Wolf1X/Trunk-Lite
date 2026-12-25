<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/sms_helper.php';
require_admin();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (($_POST['action'] ?? '') === 'test_sms') {
        $testPhone = trim((string) ($_POST['test_sms_phone'] ?? ''));
        $err = null;
        $ok = send_trunk_sms($testPhone, 'TRUNK Test SMS: Bulk SMS gateway is working!', $err);
        if ($ok) {
            flash('success', 'Test SMS sent to ' . $testPhone . '!');
        } else {
            flash('error', 'Test SMS failed: ' . ($err ?: 'Unknown error'));
        }
        redirect('settings.php');
    }

    $updates = [
        'cod_enabled' => isset($_POST['cod_enabled']) ? '1' : '0',
        'whatsapp_number' => preg_replace('/\D/', '', (string) ($_POST['whatsapp_number'] ?? '')),
        'whatsapp_seller_number' => preg_replace('/\D/', '', (string) ($_POST['whatsapp_seller_number'] ?? '')),
        'whatsapp_grievance_number' => preg_replace('/\D/', '', (string) ($_POST['whatsapp_grievance_number'] ?? '')),
        'whatsapp_route_to_seller' => isset($_POST['whatsapp_route_to_seller']) ? '1' : '0',
        'delivery_fee_valley' => (string) max(0, (int) ($_POST['delivery_fee_valley'] ?? 120)),
        'esewa_number' => trim((string) ($_POST['esewa_number'] ?? '')),
        'khalti_number' => trim((string) ($_POST['khalti_number'] ?? '')),
        'unpaid_expiry_hours' => (string) max(1, (int) ($_POST['unpaid_expiry_hours'] ?? 24)),
        'sms_enabled' => isset($_POST['sms_enabled']) ? '1' : '0',
        'sms_provider' => in_array($_POST['sms_provider'] ?? 'sparrow', ['sparrow', 'aakash', 'custom'], true) ? (string) $_POST['sms_provider'] : 'sparrow',
        'sms_sender_id' => trim((string) ($_POST['sms_sender_id'] ?? 'TRUNK')),
        'sms_custom_endpoint' => trim((string) ($_POST['sms_custom_endpoint'] ?? '')),
    ];

    $newSmsToken = trim((string) ($_POST['sms_api_token'] ?? ''));
    if ($newSmsToken !== '') {
        $updates['sms_api_token'] = $newSmsToken;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    foreach ($updates as $k => $v) {
        $stmt->execute([$k, $v]);
    }

    flash('success', 'Store settings saved.');
    redirect('settings.php');
}

$pageTitle = 'Store Settings — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Admin Panel</div>
      <h1 class="h3 fw-bold mb-1">Store <span class="text-trunk-gradient">Settings</span></h1>
    </div>

    <form method="post" action="settings.php" class="bg-white border rounded-4 p-4 shadow-sm d-grid gap-3">
      <?= csrf_field() ?>

      <div class="form-check form-switch p-3 rounded-3 border" style="background:var(--trunk-mint-bg);">
        <input class="form-check-input ms-0 me-2" type="checkbox" name="cod_enabled" value="1" id="codSwitch" <?= setting('cod_enabled', '0') === '1' ? 'checked' : '' ?>>
        <label class="form-check-label fw-bold" for="codSwitch">Enable Cash on Delivery (COD)</label>
        <div class="small text-muted">Default is OFF (`0`). Turn ON only when you want COD available for eligible products.</div>
      </div>

      <div class="p-3 rounded-3 border d-flex justify-content-between align-items-center" style="background:var(--trunk-mint-bg);">
        <div>
          <div class="fw-bold small">Nepal Seasonal &amp; Festival Effects</div>
          <div class="small text-muted">Snowfall, Valentine, Holi, Dashain, Tihar, Monsoon &amp; date schedules.</div>
        </div>
        <a href="seasonal-effects.php" class="btn btn-outline-success btn-sm rounded-3">Manage Effects &rarr;</a>
      </div>

      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Orders &amp; Delivery WhatsApp (with 977)</label>
          <input type="text" name="whatsapp_number" value="<?= e(setting('whatsapp_number', '9779800000000')) ?>" class="form-control rounded-3">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Seller &amp; KYC Support WhatsApp (optional)</label>
          <input type="text" name="whatsapp_seller_number" value="<?= e(setting('whatsapp_seller_number', '')) ?>" placeholder="97798XXXXXXXX" class="form-control rounded-3">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Complaints &amp; Refunds WhatsApp (optional)</label>
          <input type="text" name="whatsapp_grievance_number" value="<?= e(setting('whatsapp_grievance_number', '')) ?>" placeholder="97798XXXXXXXX" class="form-control rounded-3">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Valley Delivery Fee (NPR)</label>
          <input type="number" name="delivery_fee_valley" value="<?= e(setting('delivery_fee_valley', '120')) ?>" class="form-control rounded-3">
        </div>
        <div class="col-12">
          <div class="form-check form-switch p-3 rounded-3 border">
            <input class="form-check-input ms-0 me-2" type="checkbox" name="whatsapp_route_to_seller" value="1" id="waSellerSwitch" <?= setting('whatsapp_route_to_seller', '1') === '1' ? 'checked' : '' ?>>
            <label class="form-check-label small fw-bold" for="waSellerSwitch">Route Product "Ask on WhatsApp" directly to Product's Seller (falls back to Orders WhatsApp)</label>
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">eSewa Number</label>
          <input type="text" name="esewa_number" value="<?= e(setting('esewa_number', '9800000001')) ?>" class="form-control rounded-3">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Khalti Number</label>
          <input type="text" name="khalti_number" value="<?= e(setting('khalti_number', '9800000002')) ?>" class="form-control rounded-3">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Unpaid Order Expiry (Hours)</label>
          <input type="number" name="unpaid_expiry_hours" value="<?= e(setting('unpaid_expiry_hours', '24')) ?>" class="form-control rounded-3">
        </div>
      </div>

      <hr class="my-1">
      <div class="d-flex justify-content-between align-items-center">
        <div class="fw-bold small"><i class="bi bi-chat-left-text me-1 text-success"></i>Bulk SMS Gateway (Nepal)</div>
        <?php if (setting('sms_api_token', '') !== ''): ?>
          <span class="badge bg-success-subtle text-success">API Key Saved &#10003;</span>
        <?php endif; ?>
      </div>

      <div class="form-check form-switch p-3 rounded-3 border">
        <input class="form-check-input ms-0 me-2" type="checkbox" name="sms_enabled" value="1" id="smsSwitch" <?= setting('sms_enabled', '0') === '1' ? 'checked' : '' ?>>
        <label class="form-check-label small fw-bold" for="smsSwitch">Enable Automatic Order Status SMS</label>
        <div class="small text-muted">Sends SMS on Order Confirmed, Dispatched (with tracking), and Delivered.</div>
      </div>

      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label small fw-semibold">SMS Provider</label>
          <?php $smsProv = setting('sms_provider', 'sparrow'); ?>
          <select name="sms_provider" class="form-select rounded-3">
            <option value="sparrow" <?= $smsProv === 'sparrow' ? 'selected' : '' ?>>Sparrow SMS (Nepal)</option>
            <option value="aakash" <?= $smsProv === 'aakash' ? 'selected' : '' ?>>Aakash SMS (Nepal)</option>
            <option value="custom" <?= $smsProv === 'custom' ? 'selected' : '' ?>>Custom HTTP Endpoint</option>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Sender ID (Approved)</label>
          <input type="text" name="sms_sender_id" value="<?= e(setting('sms_sender_id', 'TRUNK')) ?>" placeholder="TRUNK" class="form-control rounded-3">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">API Key / Token</label>
          <input type="password" name="sms_api_token" placeholder="<?= setting('sms_api_token', '') !== '' ? 'Leave blank to keep existing key' : 'Paste API token here' ?>" class="form-control rounded-3" autocomplete="new-password">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Custom Endpoint (only if Custom)</label>
          <input type="url" name="sms_custom_endpoint" value="<?= e(setting('sms_custom_endpoint', '')) ?>" placeholder="https://..." class="form-control rounded-3">
        </div>
      </div>

      <div class="d-flex justify-content-between align-items-center pt-2">
        <a href="change_password.php" class="small text-decoration-none">Change Admin Password &rarr;</a>
        <button type="submit" class="btn btn-trunk">Save Settings</button>
      </div>
    </form>

    <form method="post" action="settings.php" class="bg-white border rounded-4 p-4 shadow-sm mt-3 d-flex flex-wrap gap-2 align-items-end">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="test_sms">
      <div class="flex-grow-1">
        <label class="form-label small fw-semibold mb-1">Test Bulk SMS Delivery</label>
        <input type="tel" name="test_sms_phone" placeholder="98XXXXXXXX" class="form-control form-control-sm rounded-3" required>
      </div>
      <button type="submit" class="btn btn-trunk-outline btn-sm">Send Test SMS</button>
    </form>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
