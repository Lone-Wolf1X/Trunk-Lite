<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/product_helpers.php';
if (is_file(__DIR__ . '/../api/v1/helpers/fcm_helper.php')) {
    require_once __DIR__ . '/../api/v1/helpers/fcm_helper.php';
}
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_voucher') {
        $code = strtoupper(preg_replace('/[^A-Z0-9_-]/i', '', trim((string) ($_POST['code'] ?? ''))));
        $title = trim((string) ($_POST['title'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? ''));
        $type = ($_POST['discount_type'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed';
        $val = (float) ($_POST['discount_value'] ?? 0);
        $minOrder = max(0, (float) ($_POST['min_order_npr'] ?? 0));
        $maxDisc = !empty($_POST['max_discount_npr']) ? (float) $_POST['max_discount_npr'] : null;
        $limit = !empty($_POST['usage_limit']) ? max(1, (int) $_POST['usage_limit']) : null;
        $startsAt = !empty($_POST['starts_at']) ? str_replace('T', ' ', (string) $_POST['starts_at']) : null;
        $endsAt = !empty($_POST['ends_at']) ? str_replace('T', ' ', (string) $_POST['ends_at']) : null;
        $customerScope = in_array($_POST['customer_scope'] ?? '', ['all', 'new_users', 'min_streak'], true) ? (string) $_POST['customer_scope'] : 'all';
        $minStreakDays = $customerScope === 'min_streak' ? max(1, (int) ($_POST['min_streak_days'] ?? 3)) : 0;
        $paymentRule = in_array($_POST['payment_rule'] ?? '', ['any', 'prepaid_only', 'cod_only'], true) ? (string) $_POST['payment_rule'] : 'any';

        if ($code === '' || $title === '' || $val <= 0) {
            flash('error', 'Code, Title, and Discount Value (> 0) are required.');
            redirect('vouchers.php');
        }
        try {
            $pdo->prepare(
                "INSERT INTO vouchers (code, title, description, discount_type, discount_value, min_order_npr, max_discount_npr, usage_limit, starts_at, ends_at, customer_scope, min_streak_days, payment_rule, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$code, $title, $desc !== '' ? $desc : null, $type, $val, $minOrder, $maxDisc, $limit, $startsAt, $endsAt, $customerScope, $minStreakDays, $paymentRule, $adminId]);
            $vidNew = (int) $pdo->lastInsertId();

            // Invite selected sellers (or all approved sellers if 'all')
            $inviteMode = (string) ($_POST['invite_mode'] ?? 'all');
            if ($inviteMode === 'all') {
                $vIds = $pdo->query("SELECT vendor_id FROM vendors WHERE status = 'approved'")->fetchAll(PDO::FETCH_COLUMN);
            } else {
                $vIds = array_map('intval', (array) ($_POST['vendor_ids'] ?? []));
            }
            $invStmt = $pdo->prepare("INSERT IGNORE INTO voucher_seller_invites (voucher_id, vendor_id, status) VALUES (?, ?, 'invited')");
            foreach ($vIds as $vendorId) {
                if ((int) $vendorId > 0) {
                    $invStmt->execute([$vidNew, (int) $vendorId]);
                    notify_panel('seller', (int) $vendorId, 'voucher_invite', 'New Voucher Invitation: ' . $code, "Admin invited your store to apply voucher '{$title}' ({$code}) to your products.", '/seller/vouchers.php');
                    if (function_exists('send_fcm_to_user')) {
                        @send_fcm_to_user($pdo, (int) $vendorId, 'seller', 'New Voucher Invitation: ' . $code, "Apply '{$title}' ({$code}) to your products.", [
                            'type' => 'voucher_invite',
                            'link' => '/seller/vouchers',
                        ]);
                    }
                }
            }
            if (function_exists('send_fcm_to_role')) {
                $discLabel = $type === 'percent' ? "{$val}% OFF" : "NPR {$val} OFF";
                @send_fcm_to_role($pdo, 'customer', "New Offer Voucher: {$code}", "{$title} ({$discLabel}) — Collect now in TRUNK!", [
                    'type' => 'offer',
                    'link' => '/rewards',
                ]);
            }
            log_audit('admin', $adminId, 'voucher_created', "Created voucher {$code} and invited " . count($vIds) . " sellers", 'voucher', $vidNew);
            flash('success', "Voucher {$code} created and invited to " . count($vIds) . " seller(s).");
        } catch (Throwable $e) {
            flash('error', 'Could not create voucher (code may already exist).');
        }
        redirect('vouchers.php');
    }

    if ($action === 'toggle_voucher') {
        $vid = (int) ($_POST['voucher_id'] ?? 0);
        $pdo->prepare("UPDATE vouchers SET is_active = 1 - is_active WHERE voucher_id = ?")->execute([$vid]);
        flash('success', 'Voucher status updated.');
        redirect('vouchers.php');
    }

    if ($action === 'invite_sellers') {
        $vid = (int) ($_POST['voucher_id'] ?? 0);
        $vIds = array_map('intval', (array) ($_POST['vendor_ids'] ?? []));
        $invStmt = $pdo->prepare("INSERT IGNORE INTO voucher_seller_invites (voucher_id, vendor_id, status) VALUES (?, ?, 'invited')");
        foreach ($vIds as $vendorId) {
            if ($vendorId > 0) {
                $invStmt->execute([$vid, $vendorId]);
                notify_panel('seller', $vendorId, 'voucher_invite', 'Voucher Invitation', 'Admin invited your store to opt-in products for a voucher.', '/seller/vouchers.php');
            }
        }
        flash('success', 'Seller invitations sent.');
        redirect('vouchers.php');
    }

    if ($action === 'toggle_points_product') {
        $pid = (int) ($_POST['product_id'] ?? 0);
        $pdo->prepare("UPDATE products SET allow_points_redemption = 1 - allow_points_redemption WHERE product_id = ?")->execute([$pid]);
        flash('success', 'Targeted loyalty points eligibility updated.');
        redirect('vouchers.php#points-products');
    }
}

$vouchers = $pdo->query(
    "SELECT v.*,
            (SELECT COUNT(*) FROM voucher_seller_invites vsi WHERE vsi.voucher_id = v.voucher_id) AS invited_count,
            (SELECT COUNT(*) FROM voucher_seller_invites vsi WHERE vsi.voucher_id = v.voucher_id AND vsi.status = 'accepted') AS accepted_count,
            (SELECT COUNT(*) FROM voucher_products vp WHERE vp.voucher_id = v.voucher_id) AS product_count,
            (SELECT COUNT(*) FROM customer_vouchers cv WHERE cv.voucher_id = v.voucher_id) AS collected_count
     FROM vouchers v
     ORDER BY v.voucher_id DESC"
)->fetchAll();

$sellers = $pdo->query("SELECT vendor_id, business_name AS shop_name FROM vendors WHERE status = 'approved' ORDER BY business_name ASC")->fetchAll();
$products = $pdo->query(
    "SELECT p.product_id, p.name, p.price_npr, p.allow_points_redemption, v.business_name AS shop_name
     FROM products p
     LEFT JOIN vendors v ON v.vendor_id = p.vendor_id
     WHERE p.is_active = 1 AND p.approval_status = 'approved'
     ORDER BY p.allow_points_redemption DESC, p.product_id DESC
     LIMIT 120"
)->fetchAll();

$pageTitle = 'Vouchers & Loyalty Points — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Growth &amp; Retention</div>
        <h1 class="h3 fw-bold mb-0">Vouchers &amp; <span class="text-trunk-gradient">Targeted Points</span></h1>
      </div>
      <div class="small text-muted">
        <strong>Loyalty Rule:</strong> 1000 welcome pts + 100×2<sup>n</sup> daily streak • 1000 pts = NPR 1 (targeted products only)
      </div>
    </div>

    <div class="row g-4">
      <!-- Create Voucher Form -->
      <div class="col-lg-4">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3"><i class="bi bi-ticket-perforated text-success me-2"></i>Create Voucher &amp; Invite Sellers</h2>
          <form method="post" action="vouchers.php" class="d-grid gap-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_voucher">
            <div>
              <label class="form-label small fw-semibold mb-1">Voucher Code *</label>
              <input type="text" name="code" required placeholder="e.g. NEPAL100" class="form-control form-control-sm text-uppercase">
            </div>
            <div>
              <label class="form-label small fw-semibold mb-1">Title *</label>
              <input type="text" name="title" required placeholder="e.g. New Year NPR 100 Off" class="form-control form-control-sm">
            </div>
            <div>
              <label class="form-label small fw-semibold mb-1">Description</label>
              <textarea name="description" rows="2" class="form-control form-control-sm" placeholder="Short terms shown to customers..."></textarea>
            </div>
            <div class="row g-2">
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Type</label>
                <select name="discount_type" class="form-select form-select-sm">
                  <option value="fixed">Fixed (NPR)</option>
                  <option value="percent">Percent (%)</option>
                </select>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Value *</label>
                <input type="number" step="0.01" min="1" name="discount_value" required class="form-control form-control-sm">
              </div>
            </div>
            <div class="row g-2">
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Min Order (NPR)</label>
                <input type="number" step="1" min="0" name="min_order_npr" value="0" class="form-control form-control-sm">
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Max Discount (NPR)</label>
                <input type="number" step="1" min="0" name="max_discount_npr" placeholder="Optional" class="form-control form-control-sm">
              </div>
            </div>
            <div class="row g-2">
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Starts At</label>
                <input type="datetime-local" name="starts_at" class="form-control form-control-sm">
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Ends At</label>
                <input type="datetime-local" name="ends_at" class="form-control form-control-sm">
              </div>
            </div>
            <div class="row g-2">
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Customer Rule</label>
                <select name="customer_scope" class="form-select form-select-sm" onchange="document.getElementById('streakDaysBox').style.display=this.value==='min_streak'?'block':'none'">
                  <option value="all">All Customers</option>
                  <option value="new_users">First Order Only</option>
                  <option value="min_streak">Min Login Streak</option>
                </select>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Payment Rule</label>
                <select name="payment_rule" class="form-select form-select-sm">
                  <option value="any">Any Payment</option>
                  <option value="prepaid_only">Pay First (QR/Bank) Only</option>
                  <option value="cod_only">COD Only</option>
                </select>
              </div>
            </div>
            <div id="streakDaysBox" style="display:none;">
              <label class="form-label small fw-semibold mb-1">Required Streak Days</label>
              <input type="number" min="1" name="min_streak_days" value="3" class="form-control form-control-sm">
            </div>
            <div>
              <label class="form-label small fw-semibold mb-1">Invite Sellers to Apply Products</label>
              <select name="invite_mode" class="form-select form-select-sm mb-2" onchange="document.getElementById('selBox').style.display=this.value==='selected'?'block':'none'">
                <option value="all">Invite All Approved Sellers</option>
                <option value="selected">Select Specific Sellers</option>
              </select>
              <div id="selBox" style="display:none;max-height:130px;overflow-y:auto;" class="border rounded-3 p-2 bg-light">
                <?php foreach ($sellers as $s): ?>
                  <label class="d-flex align-items-center gap-2 small mb-1">
                    <input type="checkbox" name="vendor_ids[]" value="<?= (int) $s['vendor_id'] ?>">
                    <span><?= e($s['shop_name']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
            <button type="submit" class="btn btn-trunk rounded-pill">Create &amp; Send Seller Requests</button>
          </form>
        </div>
      </div>

      <!-- Vouchers List -->
      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
          <h2 class="h5 fw-bold mb-3">Active &amp; Past Vouchers (<?= count($vouchers) ?>)</h2>
          <?php if (!$vouchers): ?>
            <p class="text-muted small mb-0">No vouchers created yet.</p>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead class="table-light small text-uppercase text-muted">
                  <tr>
                    <th>Code &amp; Title</th>
                    <th>Discount</th>
                    <th>Sellers / Products</th>
                    <th>Collected / Used</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($vouchers as $v): ?>
                    <tr>
                      <td>
                        <code class="fw-bold fs-6 text-primary"><?= e($v['code']) ?></code>
                        <div class="small fw-semibold"><?= e($v['title']) ?></div>
                        <?php if ((float) $v['min_order_npr'] > 0): ?>
                          <div class="small text-muted">Min: <?= money($v['min_order_npr']) ?></div>
                        <?php endif; ?>
                      </td>
                      <td class="small fw-bold">
                        <?= $v['discount_type'] === 'percent' ? ((float) $v['discount_value'] . '%') : money($v['discount_value']) ?>
                      </td>
                      <td class="small">
                        <div><?= (int) $v['accepted_count'] ?>/<?= (int) $v['invited_count'] ?> sellers accepted</div>
                        <div class="text-muted"><?= (int) $v['product_count'] ?> products linked</div>
                      </td>
                      <td class="small">
                        <div><?= (int) $v['collected_count'] ?> collected</div>
                        <div class="text-muted"><?= (int) $v['used_count'] ?> used</div>
                      </td>
                      <td>
                        <span class="badge <?= !empty($v['is_active']) ? 'bg-success' : 'bg-secondary' ?>">
                          <?= !empty($v['is_active']) ? 'Active' : 'Paused' ?>
                        </span>
                      </td>
                      <td class="text-end">
                        <form method="post" action="vouchers.php" class="d-inline">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="toggle_voucher">
                          <input type="hidden" name="voucher_id" value="<?= (int) $v['voucher_id'] ?>">
                          <button type="submit" class="btn btn-sm btn-outline-secondary rounded-pill">
                            <?= !empty($v['is_active']) ? 'Pause' : 'Activate' ?>
                          </button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <!-- Targeted Loyalty Points Products -->
        <div id="points-products" class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h5 fw-bold mb-1">Targeted Products for Loyalty Points Redemption</h2>
          <p class="small text-muted mb-3">Enable loyalty point redemption (1000 pts = NPR 1) only on selected products.</p>
          <div class="table-responsive" style="max-height:360px;overflow-y:auto;">
            <table class="table table-sm align-middle mb-0">
              <thead class="table-light small text-uppercase text-muted">
                <tr>
                  <th>Product</th>
                  <th>Seller</th>
                  <th>Price</th>
                  <th>Points Allowed</th>
                  <th class="text-end">Toggle</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($products as $pr): ?>
                  <tr>
                    <td class="small fw-semibold"><?= e($pr['name']) ?></td>
                    <td class="small text-muted"><?= e($pr['shop_name'] ?? 'Official') ?></td>
                    <td class="small"><?= money($pr['price_npr']) ?></td>
                    <td>
                      <span class="badge <?= !empty($pr['allow_points_redemption']) ? 'bg-success' : 'bg-light text-dark border' ?>">
                        <?= !empty($pr['allow_points_redemption']) ? 'Targeted (Yes)' : 'No' ?>
                      </span>
                    </td>
                    <td class="text-end">
                      <form method="post" action="vouchers.php" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_points_product">
                        <input type="hidden" name="product_id" value="<?= (int) $pr['product_id'] ?>">
                        <button type="submit" class="btn btn-sm <?= !empty($pr['allow_points_redemption']) ? 'btn-outline-danger' : 'btn-outline-success' ?> rounded-pill">
                          <?= !empty($pr['allow_points_redemption']) ? 'Disable' : 'Enable Points' ?>
                        </button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
