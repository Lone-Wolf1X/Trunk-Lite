<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/product_helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $voucherId = (int) ($_POST['voucher_id'] ?? 0);

    if ($action === 'respond_voucher' && $voucherId > 0) {
        $decision = ($_POST['decision'] ?? 'accepted') === 'declined' ? 'declined' : 'accepted';
        $pdo->prepare(
            "UPDATE voucher_seller_invites SET status = ?, responded_at = NOW() WHERE voucher_id = ? AND vendor_id = ?"
        )->execute([$decision, $voucherId, $vid]);

        if ($decision === 'accepted') {
            $selectedPids = array_map('intval', (array) ($_POST['product_ids'] ?? []));
            $pdo->prepare("DELETE FROM voucher_products WHERE voucher_id = ? AND vendor_id = ?")->execute([$voucherId, $vid]);
            $ins = $pdo->prepare("INSERT IGNORE INTO voucher_products (voucher_id, product_id, vendor_id) VALUES (?, ?, ?)");
            foreach ($selectedPids as $pid) {
                if ($pid > 0) {
                    $ins->execute([$voucherId, $pid, $vid]);
                }
            }
            flash('success', 'Voucher accepted and applied to ' . count($selectedPids) . ' product(s).');
        } else {
            $pdo->prepare("DELETE FROM voucher_products WHERE voucher_id = ? AND vendor_id = ?")->execute([$voucherId, $vid]);
            flash('success', 'Voucher invitation declined.');
        }
        redirect('vouchers.php');
    }
}

$invites = $pdo->prepare(
    "SELECT vsi.*, v.code, v.title, v.description, v.discount_type, v.discount_value, v.min_order_npr, v.ends_at, v.is_active
     FROM voucher_seller_invites vsi
     JOIN vouchers v ON v.voucher_id = vsi.voucher_id
     WHERE vsi.vendor_id = ?
     ORDER BY vsi.id DESC"
);
$invites->execute([$vid]);
$inviteRows = $invites->fetchAll();

$myProdsStmt = $pdo->prepare("SELECT product_id, name, price_npr FROM products WHERE vendor_id = ? AND is_active = 1 AND approval_status = 'approved' ORDER BY name ASC");
$myProdsStmt->execute([$vid]);
$myProducts = $myProdsStmt->fetchAll();

$linkedByVoucher = [];
$vpStmt = $pdo->prepare("SELECT voucher_id, product_id FROM voucher_products WHERE vendor_id = ?");
$vpStmt->execute([$vid]);
foreach ($vpStmt->fetchAll() as $vp) {
    $linkedByVoucher[(int) $vp['voucher_id']][] = (int) $vp['product_id'];
}

$pageTitle = 'Voucher Requests — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Promotions</div>
      <h1 class="h3 fw-bold mb-1">Admin <span class="text-trunk-gradient">Voucher Requests</span></h1>
      <p class="small text-muted mb-0">Accept voucher invitations from TRUNK Admin and choose which of your products participate.</p>
    </div>

    <?php if (!$inviteRows): ?>
      <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
        <i class="bi bi-ticket-perforated fs-1 text-muted d-block mb-2"></i>
        <p class="text-muted mb-0">No voucher invitations from Admin yet.</p>
      </div>
    <?php else: ?>
      <div class="row g-4">
        <?php foreach ($inviteRows as $inv):
          $vId = (int) $inv['voucher_id'];
          $linked = $linkedByVoucher[$vId] ?? [];
        ?>
          <div class="col-lg-6">
            <div class="bg-white border rounded-4 p-4 shadow-sm h-100">
              <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                <div>
                  <code class="fs-5 fw-bold text-primary"><?= e($inv['code']) ?></code>
                  <h2 class="h6 fw-bold mb-0 mt-1"><?= e($inv['title']) ?></h2>
                </div>
                <span class="badge <?= $inv['status'] === 'accepted' ? 'bg-success' : ($inv['status'] === 'declined' ? 'bg-danger' : 'bg-warning text-dark') ?> text-uppercase">
                  <?= e($inv['status']) ?>
                </span>
              </div>
              <p class="small text-muted mb-2">
                Discount: <strong><?= $inv['discount_type'] === 'percent' ? ((float) $inv['discount_value'] . '%') : money($inv['discount_value']) ?></strong>
                &middot; Min Order: <?= money($inv['min_order_npr']) ?>
              </p>

              <form method="post" action="vouchers.php" class="d-grid gap-3 mt-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="respond_voucher">
                <input type="hidden" name="voucher_id" value="<?= $vId ?>">
                <div>
                  <label class="form-label small fw-semibold mb-1">Select Products for This Voucher</label>
                  <div class="border rounded-3 p-2 bg-light" style="max-height:160px;overflow-y:auto;">
                    <?php if (!$myProducts): ?>
                      <div class="small text-muted">No approved products yet.</div>
                    <?php else: ?>
                      <?php foreach ($myProducts as $mp):
                        $pid = (int) $mp['product_id'];
                      ?>
                        <label class="d-flex align-items-center justify-content-between gap-2 small mb-1">
                          <span>
                            <input type="checkbox" name="product_ids[]" value="<?= $pid ?>" <?= in_array($pid, $linked, true) ? 'checked' : '' ?>>
                            <?= e($mp['name']) ?>
                          </span>
                          <span class="text-muted"><?= money($mp['price_npr']) ?></span>
                        </label>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </div>
                </div>
                <div class="d-flex gap-2">
                  <button type="submit" name="decision" value="accepted" class="btn btn-trunk btn-sm rounded-pill px-3">
                    <i class="bi bi-check2-circle me-1"></i>Apply to Selected Products
                  </button>
                  <button type="submit" name="decision" value="declined" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                    Decline
                  </button>
                </div>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
