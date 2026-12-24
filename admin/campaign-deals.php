<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/campaign_helpers.php';
require_admin();

$pdo = db();
$campaignId = (int) ($_GET['id'] ?? $_POST['campaign_id'] ?? 0);
$cStmt = $pdo->prepare('SELECT * FROM season_campaigns WHERE id = ? LIMIT 1');
$cStmt->execute([$campaignId]);
$campaign = $cStmt->fetch();

if (!$campaign) {
    flash('error', 'Campaign not found.');
    redirect('campaigns.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add_deal') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $dealType = in_array($_POST['deal_type'] ?? '', ['percent', 'flat', 'price_override'], true) ? $_POST['deal_type'] : 'percent';
        $dealValue = (float) ($_POST['deal_value'] ?? 0);
        $maxQty = !empty($_POST['max_qty']) ? (int) $_POST['max_qty'] : null;

        $pStmt = $pdo->prepare('SELECT price_npr, offer_price_npr FROM products WHERE product_id = ? LIMIT 1');
        $pStmt->execute([$productId]);
        $priceRow = $pStmt->fetch();

        if ($priceRow && $dealValue > 0) {
            $basePrice = !empty($priceRow['offer_price_npr']) ? (float) $priceRow['offer_price_npr'] : (float) $priceRow['price_npr'];
            $dealPrice = calculate_deal_price($basePrice, $dealType, $dealValue);

            $pdo->prepare(
                'INSERT INTO campaign_deals (campaign_id, product_id, deal_type, deal_value, deal_price_npr, max_qty_per_customer, start_at, end_at, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE deal_type = VALUES(deal_type), deal_value = VALUES(deal_value), deal_price_npr = VALUES(deal_price_npr), max_qty_per_customer = VALUES(max_qty_per_customer), is_active = 1'
            )->execute([$campaignId, $productId, $dealType, $dealValue, $dealPrice, $maxQty, $campaign['start_at'], $campaign['end_at']]);
            flash('success', 'Deal added to campaign.');
        }
        redirect('campaign-deals.php?id=' . $campaignId);
    }

    if ($action === 'remove_deal') {
        $pdo->prepare('DELETE FROM campaign_deals WHERE id = ? AND campaign_id = ?')
            ->execute([(int) ($_POST['deal_id'] ?? 0), $campaignId]);
        flash('success', 'Deal removed.');
        redirect('campaign-deals.php?id=' . $campaignId);
    }
}

$catStmt = $pdo->prepare('SELECT category_id FROM campaign_categories WHERE campaign_id = ?');
$catStmt->execute([$campaignId]);
$assignedCatIds = $catStmt->fetchAll(PDO::FETCH_COLUMN);

if ($assignedCatIds) {
    $in = implode(',', array_fill(0, count($assignedCatIds), '?'));
    $pStmt = $pdo->prepare("SELECT product_id, name, sku, price_npr, offer_price_npr FROM products WHERE category_id IN ($in) AND is_active = 1 AND approval_status = 'approved' ORDER BY name ASC LIMIT 200");
    $pStmt->execute($assignedCatIds);
    $products = $pStmt->fetchAll();
} else {
    $products = $pdo->query("SELECT product_id, name, sku, price_npr, offer_price_npr FROM products WHERE is_active = 1 AND approval_status = 'approved' ORDER BY name ASC LIMIT 200")->fetchAll();
}

$dStmt = $pdo->prepare(
    'SELECT cd.*, p.name AS product_name, p.sku, p.price_npr,
            (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi WHERE pi.product_id = p.product_id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS image_path
     FROM campaign_deals cd
     JOIN products p ON p.product_id = cd.product_id
     WHERE cd.campaign_id = ?
     ORDER BY cd.created_at DESC'
);
$dStmt->execute([$campaignId]);
$deals = $dStmt->fetchAll();

$pageTitle = 'Deals: ' . $campaign['name'] . ' — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <p class="small mb-2"><a href="campaigns.php" class="text-decoration-none">&larr; Back to Campaigns</a></p>
    <h1 class="h3 fw-bold mb-4"><?= e($campaign['name']) ?> — <span class="text-trunk-gradient">Deals</span></h1>

    <div class="row g-4">
      <div class="col-lg-4">
        <form method="post" action="campaign-deals.php?id=<?= $campaignId ?>" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_deal">
          <h2 class="h5 fw-bold mb-3">Add Product Deal</h2>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Product *</label>
            <select name="product_id" class="form-select form-select-sm rounded-3" required>
              <option value="">-- Select Product --</option>
              <?php foreach ($products as $p): ?>
                <option value="<?= (int) $p['product_id'] ?>"><?= e($p['name']) ?> (<?= money($p['offer_price_npr'] ?: $p['price_npr']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Deal Type *</label>
            <select name="deal_type" class="form-select form-select-sm rounded-3" required>
              <option value="percent">Percent Off (%)</option>
              <option value="flat">Flat Off (NPR)</option>
              <option value="price_override">New Price Override (NPR)</option>
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Deal Value *</label>
            <input type="number" step="0.01" min="1" name="deal_value" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Max Qty / Customer (optional)</label>
            <input type="number" min="1" name="max_qty" class="form-control form-control-sm rounded-3">
          </div>
          <button type="submit" class="btn btn-trunk w-100">Add Deal</button>
        </form>
      </div>

      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
          <div class="table-responsive">
            <table class="table align-middle small mb-0">
              <thead><tr><th>Product</th><th>Original</th><th>Deal</th><th>Deal Price</th><th></th></tr></thead>
              <tbody>
                <?php if (!$deals): ?>
                  <tr><td colspan="5" class="text-center text-muted py-4">No deals added yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($deals as $d): ?>
                  <tr>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <img src="../<?= e($d['image_path'] ?: 'assets/images/banner.png') ?>" width="40" height="40" class="rounded-2" style="object-fit:cover;" alt="">
                        <div><div class="fw-bold"><?= e($d['product_name']) ?></div><code class="text-muted"><?= e($d['sku']) ?></code></div>
                      </div>
                    </td>
                    <td><?= money($d['price_npr']) ?></td>
                    <td><span class="badge bg-danger"><?= e($d['deal_type']) ?>: <?= e((string) $d['deal_value']) ?></span></td>
                    <td class="fw-bold text-success"><?= money($d['deal_price_npr']) ?></td>
                    <td>
                      <form method="post" action="campaign-deals.php?id=<?= $campaignId ?>" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="remove_deal">
                        <input type="hidden" name="deal_id" value="<?= (int) $d['id'] ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="bi bi-trash"></i></button>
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
