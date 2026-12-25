<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];
$vid = (int) ($_GET['id'] ?? $_POST['vendor_id'] ?? 0);

$stmt = $pdo->prepare('SELECT v.*, vu.email FROM vendors v LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id WHERE v.vendor_id = ? LIMIT 1');
$stmt->execute([$vid]);
$seller = $stmt->fetch();

if (!$seller) {
    flash('error', 'Seller not found.');
    redirect('sellers.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_kyc') {
        $kyc = in_array($_POST['kyc_status'] ?? '', ['pending', 'verified', 'rejected'], true) ? $_POST['kyc_status'] : 'pending';
        $status = in_array($_POST['status'] ?? '', ['pending', 'approved', 'suspended'], true) ? $_POST['status'] : $seller['status'];
        $pdo->prepare('UPDATE vendors SET kyc_status = ?, status = ? WHERE vendor_id = ?')->execute([$kyc, $status, $vid]);
        log_audit('admin', $adminId, 'seller_kyc', "Vendor #{$vid}: status={$status}, kyc={$kyc}");
        flash('success', 'Seller status & KYC updated.');
        redirect('seller-view.php?id=' . $vid);
    }

    if ($action === 'save_categories') {
        $selected = array_map('intval', $_POST['categories'] ?? []);
        $limits = $_POST['limits'] ?? [];

        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM vendor_categories WHERE vendor_id = ?')->execute([$vid]);
            $ins = $pdo->prepare('INSERT INTO vendor_categories (vendor_id, category_id, max_products) VALUES (?, ?, ?)');
            foreach ($selected as $cid) {
                $lim = max(1, (int) ($limits[$cid] ?? 20));
                $ins->execute([$vid, $cid, $lim]);
            }
            // Hide (don't delete) seller products in categories no longer assigned
            if ($selected) {
                $in = implode(',', array_fill(0, count($selected), '?'));
                $hStmt = $pdo->prepare("UPDATE products SET is_active = 0 WHERE vendor_id = ? AND category_id NOT IN ($in)");
                $hStmt->execute(array_merge([$vid], $selected));
            } else {
                $pdo->prepare('UPDATE products SET is_active = 0 WHERE vendor_id = ?')->execute([$vid]);
            }
            log_audit('admin', $adminId, 'vendor_categories', "Updated categories for vendor #{$vid}");
            $pdo->commit();
            flash('success', 'Assigned categories updated (unassigned category products hidden).');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Failed to update categories.');
        }
        redirect('seller-view.php?id=' . $vid);
    }

    if ($action === 'approve_product') {
        $pid = (int) ($_POST['product_id'] ?? 0);
        $ap = in_array($_POST['approval_status'] ?? '', ['approved', 'rejected'], true) ? $_POST['approval_status'] : 'approved';
        $pdo->prepare('UPDATE products SET approval_status = ?, is_active = ? WHERE product_id = ? AND vendor_id = ?')
            ->execute([$ap, $ap === 'approved' ? 1 : 0, $pid, $vid]);
        flash('success', "Product #{$pid} marked {$ap}.");
        redirect('seller-view.php?id=' . $vid);
    }
}

$allCategories = $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC, name ASC')->fetchAll();
$assignedRows = $pdo->prepare('SELECT category_id, max_products FROM vendor_categories WHERE vendor_id = ?');
$assignedRows->execute([$vid]);
$assignedMap = [];
foreach ($assignedRows->fetchAll() as $r) {
    $assignedMap[(int) $r['category_id']] = (int) $r['max_products'];
}

$sellerProds = $pdo->prepare('SELECT p.*, c.name AS cat_name FROM products p JOIN categories c ON p.category_id = c.category_id WHERE p.vendor_id = ? ORDER BY p.product_id DESC');
$sellerProds->execute([$vid]);
$products = $sellerProds->fetchAll();

$stStmt = $pdo->prepare('SELECT * FROM settlements WHERE vendor_id = ? ORDER BY created_at DESC');
$stStmt->execute([$vid]);
$settlements = $stStmt->fetchAll();

$docStmt = $pdo->prepare('SELECT doc_type, doc_url, uploaded_at FROM seller_documents WHERE vendor_id = ? ORDER BY id DESC');
$docStmt->execute([$vid]);
$sellerDocs = $docStmt->fetchAll();

$pageTitle = $seller['business_name'] . ' — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <p class="small mb-2"><a href="sellers.php" class="text-decoration-none">&larr; Back to Sellers</a></p>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
      <div>
        <h1 class="h3 fw-bold mb-0"><?= e($seller['business_name']) ?>
          <?php if (($seller['onboarding_source'] ?? 'self') === 'admin'): ?>
            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle fs-6 align-middle ms-1">Admin Onboarded &middot; Introducer: <?= e((string) ($seller['introducer_name'] ?? '-')) ?> (<?= e((string) ($seller['introducer_agent_id'] ?? '-')) ?>)</span>
          <?php else: ?>
            <span class="badge bg-light text-dark border fs-6 align-middle ms-1">Self-Enrolled</span>
          <?php endif; ?>
        </h1>
        <div class="small text-muted"><?= e($seller['owner_name']) ?> &middot; <?= e($seller['phone']) ?> &middot; <?= e($seller['email'] ?? '') ?></div>
      </div>
      <a href="settlement-new.php?vendor_id=<?= $vid ?>" class="btn btn-trunk btn-sm">+ Create Settlement</a>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-md-4"><div class="bg-white border rounded-4 p-3"><div class="small text-muted">Total Earnings</div><div class="fs-4 fw-bold"><?= money($seller['total_earnings']) ?></div></div></div>
      <div class="col-md-4"><div class="bg-white border rounded-4 p-3"><div class="small text-muted">Total Settled</div><div class="fs-4 fw-bold text-success"><?= money($seller['total_settled']) ?></div></div></div>
      <div class="col-md-4"><div class="bg-white border rounded-4 p-3" style="background:var(--trunk-mint-bg) !important;"><div class="small text-muted">Pending Balance</div><div class="fs-4 fw-bold" style="color:var(--trunk-blue);"><?= money($seller['pending_balance']) ?></div></div></div>
    </div>

    <div class="row g-4">
      <div class="col-lg-5">
        <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
          <h2 class="h5 fw-bold mb-3">Status, KYC &amp; Bank Details</h2>
          <div class="small mb-3">
            <div><strong>Type:</strong> <span class="text-uppercase"><?= e($seller['business_type'] ?? 'individual') ?></span> &middot; <strong>PAN:</strong> <?= e($seller['pan_no'] ?? '-') ?></div>
            <div><strong>Citizenship:</strong> <?= e($seller['citizenship_no'] ?? '-') ?> &middot; <strong>Reg No:</strong> <?= e($seller['registration_no'] ?? '-') ?> &middot; <strong>VAT:</strong> <?= e($seller['vat_no'] ?? '-') ?></div>
            <div><strong>Address:</strong> <?= e(implode(', ', array_filter([$seller['address_line1'] ?? '', $seller['address_city'] ?? '', $seller['address_province'] ?? ''])) ?: '-') ?></div>
            <div><strong>Contact Person:</strong> <?= e($seller['contact_person'] ?? '-') ?> (<?= e($seller['contact_person_phone'] ?? '-') ?>)</div>
            <div><strong>Bank:</strong> <?= e($seller['bank_name'] ?? '-') ?> (<?= e($seller['bank_account_no'] ?? '-') ?>, <?= e($seller['bank_branch'] ?? '-') ?>)</div>
            <div><strong>eSewa:</strong> <?= e($seller['esewa_id'] ?? '-') ?> &middot; <strong>ConnectIPS:</strong> <?= e($seller['connectips_id'] ?? '-') ?></div>
            <?php if ($sellerDocs): ?>
              <div class="mt-3">
                <div class="fw-bold mb-2">Uploaded Documents (<?= count($sellerDocs) ?>)</div>
                <div class="d-flex flex-wrap gap-2">
                  <?php foreach ($sellerDocs as $sd):
                    $ext = strtolower(pathinfo((string) $sd['doc_url'], PATHINFO_EXTENSION));
                    $lbl = ucwords(str_replace('_', ' ', (string) $sd['doc_type']));
                  ?>
                    <?php if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)): ?>
                      <a href="../<?= e($sd['doc_url']) ?>" target="_blank" rel="noopener" class="border rounded-3 p-1 bg-light text-decoration-none text-center" style="width:105px;">
                        <img src="../<?= e($sd['doc_url']) ?>" alt="<?= e($lbl) ?>" class="rounded-2 d-block mx-auto mb-1" style="width:92px;height:64px;object-fit:cover;">
                        <span class="d-block text-truncate text-dark" style="font-size:11px;"><?= e($lbl) ?></span>
                      </a>
                    <?php else: ?>
                      <a href="../<?= e($sd['doc_url']) ?>" target="_blank" rel="noopener" class="btn btn-trunk-outline btn-sm"><?= e($lbl) ?> &nearr;</a>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php elseif (!empty($seller['kyc_doc'])): ?>
              <div class="mt-1"><a href="../<?= e($seller['kyc_doc']) ?>" target="_blank" rel="noopener">View KYC Document &rarr;</a></div>
            <?php endif; ?>
          </div>
          <form method="post" action="seller-view.php" class="row g-2">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_kyc">
            <input type="hidden" name="vendor_id" value="<?= $vid ?>">
            <div class="col-6">
              <label class="form-label small fw-semibold">Account Status</label>
              <select name="status" class="form-select form-select-sm rounded-3">
                <?php foreach (['pending', 'approved', 'suspended'] as $st): ?>
                  <option value="<?= e($st) ?>" <?= $seller['status'] === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">KYC Status</label>
              <select name="kyc_status" class="form-select form-select-sm rounded-3">
                <?php foreach (['pending', 'verified', 'rejected'] as $ky): ?>
                  <option value="<?= e($ky) ?>" <?= $seller['kyc_status'] === $ky ? 'selected' : '' ?>><?= e(ucfirst($ky)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 mt-2"><button type="submit" class="btn btn-trunk btn-sm">Update Status</button></div>
          </form>
        </div>

        <form method="post" action="seller-view.php" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_categories">
          <input type="hidden" name="vendor_id" value="<?= $vid ?>">
          <h2 class="h5 fw-bold mb-3">Assigned Categories &amp; Limits</h2>
          <div class="d-grid gap-2 mb-3">
            <?php foreach ($allCategories as $c): $cid = (int) $c['category_id']; ?>
              <div class="d-flex justify-content-between align-items-center border rounded-3 px-3 py-2 small">
                <label class="form-check m-0">
                  <input type="checkbox" name="categories[]" value="<?= $cid ?>" class="form-check-input" <?= isset($assignedMap[$cid]) ? 'checked' : '' ?>>
                  <span><?= e($c['name']) ?></span>
                </label>
                <input type="number" name="limits[<?= $cid ?>]" value="<?= $assignedMap[$cid] ?? 20 ?>" min="1" class="form-control form-control-sm text-center" style="width:74px;" title="Max products">
              </div>
            <?php endforeach; ?>
          </div>
          <button type="submit" class="btn btn-trunk-outline btn-sm w-100">Save Category Permissions</button>
        </form>
      </div>

      <div class="col-lg-7">
        <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
          <h2 class="h5 fw-bold mb-3">Seller Products (<?= count($products) ?>)</h2>
          <?php if (!$products): ?>
            <p class="small text-muted mb-0">No products uploaded by this seller yet.</p>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm align-middle small mb-0">
                <thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Approval</th><th></th></tr></thead>
                <tbody>
                  <?php foreach ($products as $p): ?>
                    <tr>
                      <td class="fw-semibold"><?= e($p['name']) ?></td>
                      <td><?= e($p['cat_name']) ?></td>
                      <td><?= money($p['price_npr']) ?></td>
                      <td><span class="badge <?= $p['approval_status'] === 'approved' ? 'bg-success' : ($p['approval_status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= e($p['approval_status']) ?></span></td>
                      <td>
                        <?php if ($p['approval_status'] !== 'approved'): ?>
                          <form method="post" action="seller-view.php" class="d-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="approve_product">
                            <input type="hidden" name="vendor_id" value="<?= $vid ?>">
                            <input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                            <input type="hidden" name="approval_status" value="approved">
                            <button type="submit" class="btn btn-success btn-sm py-0 px-2 rounded-pill">Approve</button>
                          </form>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3">Settlement History (<?= count($settlements) ?>)</h2>
          <?php if (!$settlements): ?>
            <p class="small text-muted mb-0">No settlements created yet.</p>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm align-middle small mb-0">
                <thead><tr><th>No.</th><th>Amount</th><th>Medium</th><th>Status</th><th>Date</th><th></th></tr></thead>
                <tbody>
                  <?php foreach ($settlements as $st): ?>
                    <tr>
                      <td class="fw-bold"><?= e($st['settlement_no']) ?></td>
                      <td><?= money($st['amount_npr']) ?></td>
                      <td><?= e(str_replace('_', ' ', $st['medium'])) ?></td>
                      <td><span class="badge bg-primary"><?= e($st['status']) ?></span></td>
                      <td><?= e(date('M d, Y', strtotime($st['created_at']))) ?></td>
                      <td><a href="settlement-view.php?id=<?= (int) $st['settlement_id'] ?>" class="btn btn-trunk-outline btn-sm py-0 px-2">View</a></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
