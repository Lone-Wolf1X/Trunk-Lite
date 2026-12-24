<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $updates = [
        'cod_enabled' => isset($_POST['cod_enabled']) ? '1' : '0',
        'seasonal_mode' => in_array($_POST['seasonal_mode'] ?? 'none', ['none', 'snow', 'snow_love'], true) ? $_POST['seasonal_mode'] : 'none',
        'whatsapp_number' => preg_replace('/\D/', '', (string) ($_POST['whatsapp_number'] ?? '')),
        'delivery_fee_valley' => (string) max(0, (int) ($_POST['delivery_fee_valley'] ?? 120)),
        'esewa_number' => trim((string) ($_POST['esewa_number'] ?? '')),
        'khalti_number' => trim((string) ($_POST['khalti_number'] ?? '')),
        'unpaid_expiry_hours' => (string) max(1, (int) ($_POST['unpaid_expiry_hours'] ?? 24)),
    ];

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
  <div class="container-fluid px-3 px-lg-4" style="max-width:680px;">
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

      <div>
        <label class="form-label small fw-semibold">Seasonal Effect Mode</label>
        <select name="seasonal_mode" class="form-select rounded-3">
          <option value="none" <?= setting('seasonal_mode', 'none') === 'none' ? 'selected' : '' ?>>None (Off)</option>
          <option value="snow" <?= setting('seasonal_mode') === 'snow' ? 'selected' : '' ?>>Winter Snowfall + Snow Caps</option>
          <option value="snow_love" <?= setting('seasonal_mode') === 'snow_love' ? 'selected' : '' ?>>Valentine's Snowfall + Hearts</option>
        </select>
      </div>

      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label small fw-semibold">WhatsApp Number (with 977)</label>
          <input type="text" name="whatsapp_number" value="<?= e(setting('whatsapp_number', '9779800000000')) ?>" class="form-control rounded-3">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Valley Delivery Fee (NPR)</label>
          <input type="number" name="delivery_fee_valley" value="<?= e(setting('delivery_fee_valley', '120')) ?>" class="form-control rounded-3">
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

      <div class="d-flex justify-content-between align-items-center pt-2">
        <a href="change_password.php" class="small text-decoration-none">Change Admin Password &rarr;</a>
        <button type="submit" class="btn btn-trunk">Save Settings</button>
      </div>
    </form>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
