<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/emoji_helper.php';
require_once __DIR__ . '/../includes/pagination_helper.php';
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];
$vendorId = (int) ($_GET['vendor_id'] ?? $_POST['vendor_id'] ?? 0);
$batchId = (int) ($_GET['batch_id'] ?? $_POST['batch_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $rawIds = $_POST['product_ids'] ?? [];
    $pids = [];
    if (is_array($rawIds)) {
        foreach ($rawIds as $rid) {
            $id = (int) $rid;
            if ($id > 0) {
                $pids[] = $id;
            }
        }
    }
    $pids = array_values(array_unique($pids));

    if (!$pids) {
        flash('error', 'Please tick at least one product first.');
        redirect('bulk-review.php?vendor_id=' . $vendorId . ($batchId > 0 ? '&batch_id=' . $batchId : ''));
    }

    $reason = trim((string) ($_POST['bulk_reason'] ?? ''));

    if ($action === 'bulk_approve') {
        $assignedSet = [];
        if ($vendorId > 0) {
            $acSt = $pdo->prepare('SELECT category_id FROM vendor_categories WHERE vendor_id = ?');
            $acSt->execute([$vendorId]);
            foreach ($acSt->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                $assignedSet[(int) $cid] = true;
            }
        }

        $placeholders = implode(',', array_fill(0, count($pids), '?'));
        $pSt = $pdo->prepare("SELECT product_id, vendor_id, category_id, name FROM products WHERE product_id IN ({$placeholders})");
        $pSt->execute($pids);
        $rows = $pSt->fetchAll(PDO::FETCH_ASSOC);

        $approvedCount = 0;
        $skippedUnassigned = 0;
        $upd = $pdo->prepare('UPDATE products SET approval_status = "approved", is_active = 1, rejection_reason = NULL, approved_by = ?, approved_at = NOW() WHERE product_id = ?');

        foreach ($rows as $r) {
            $vidRow = (int) ($r['vendor_id'] ?? 0);
            $cidRow = (int) ($r['category_id'] ?? 0);
            if ($vidRow > 0) {
                if ($vendorId > 0 && $vidRow === $vendorId) {
                    if (!isset($assignedSet[$cidRow])) {
                        $skippedUnassigned++;
                        continue;
                    }
                } else {
                    $chk = $pdo->prepare('SELECT 1 FROM vendor_categories WHERE vendor_id = ? AND category_id = ? LIMIT 1');
                    $chk->execute([$vidRow, $cidRow]);
                    if (!$chk->fetchColumn()) {
                        $skippedUnassigned++;
                        continue;
                    }
                }
            }
            $upd->execute([$adminId, (int) $r['product_id']]);
            $approvedCount++;
        }

        if ($approvedCount > 0 && $vendorId > 0) {
            notify_panel('seller', $vendorId, 'product_approved', 'Bulk Products Approved & Live', "{$approvedCount} submitted product(s) are now live on TRUNK!", '/seller/products.php?status=approved');
        }
        log_audit('admin', $adminId, 'bulk_approve_products', "Bulk approved {$approvedCount} product(s) for vendor #{$vendorId}", 'vendor', $vendorId);

        if ($approvedCount > 0 && $skippedUnassigned > 0) {
            flash('warning', "Approved {$approvedCount} product(s). Skipped {$skippedUnassigned} product(s) whose category is not assigned to the seller.");
        } elseif ($approvedCount > 0) {
            flash('success', "Approved {$approvedCount} product(s) — now live on TRUNK!");
        } else {
            flash('error', 'No products approved: selected products belong to unassigned categories.');
        }
    } elseif ($action === 'bulk_return' || $action === 'bulk_reject') {
        $targetSt = $action === 'bulk_return' ? 'returned' : 'rejected';
        if ($reason === '') {
            $reason = $targetSt === 'returned'
                ? 'Please review product details / category and resubmit.'
                : 'Product rejected during bulk review.';
        }
        $placeholders = implode(',', array_fill(0, count($pids), '?'));
        $upd = $pdo->prepare("UPDATE products SET approval_status = ?, rejection_reason = ? WHERE product_id IN ({$placeholders})");
        $upd->execute(array_merge([$targetSt, $reason], $pids));
        $cnt = count($pids);
        if ($vendorId > 0) {
            notify_panel('seller', $vendorId, 'product_' . $targetSt, ucfirst($targetSt) . " ({$cnt} Products)", $reason, '/seller/products.php?status=' . $targetSt);
        }
        log_audit('admin', $adminId, 'bulk_' . $targetSt . '_products', "Bulk {$targetSt} {$cnt} product(s) for vendor #{$vendorId}", 'vendor', $vendorId);
        flash('info', ucfirst($targetSt) . " {$cnt} selected product(s).");
    }

    redirect('bulk-review.php?vendor_id=' . $vendorId . ($batchId > 0 ? '&batch_id=' . $batchId : ''));
}

$pageTitle = 'Bulk Product Review — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Admin Catalog Review</div>
        <h1 class="h3 fw-bold mb-0">Bulk Product <span class="text-trunk-gradient">Review Queue</span></h1>
        <p class="small text-muted mb-0">See who submitted products, open their submission queue, and tick to bulk-approve in one click.</p>
      </div>
      <div class="d-flex gap-2">
        <?php if ($vendorId > 0): ?>
          <a href="bulk-review.php" class="btn btn-trunk-outline btn-sm">&larr; All Seller Submissions</a>
        <?php endif; ?>
        <a href="products.php" class="btn btn-trunk-outline btn-sm">Products List</a>
        <a href="category-requests.php" class="btn btn-trunk-outline btn-sm">Category Requests</a>
      </div>
    </div>

    <?php if ($vendorId <= 0): ?>
      <?php
        $sellerQueue = $pdo->query(
            'SELECT v.vendor_id, v.business_name, v.owner_name, v.pan_no, v.vat_no,
                    COUNT(p.product_id) AS pending_count,
                    SUM(CASE WHEN p.bulk_review_flag != "none" THEN 1 ELSE 0 END) AS flagged_count,
                    MAX(p.created_at) AS latest_submitted_at
             FROM products p
             JOIN vendors v ON v.vendor_id = p.vendor_id
             WHERE p.approval_status = "pending"
             GROUP BY v.vendor_id
             ORDER BY pending_count DESC, latest_submitted_at DESC'
        )->fetchAll(PDO::FETCH_ASSOC);

        $batchCnt = (int) $pdo->query('SELECT COUNT(*) FROM bulk_upload_logs')->fetchColumn();
        $batchPg = trunk_paginate($batchCnt, (int) ($_GET['page'] ?? 1), 15);
        $batches = $pdo->query(
            'SELECT b.*, v.business_name, v.owner_name,
                    (SELECT COUNT(*) FROM products p WHERE p.bulk_upload_id = b.id AND p.approval_status = "pending") AS still_pending
             FROM bulk_upload_logs b
             LEFT JOIN vendors v ON v.vendor_id = b.seller_id
             ORDER BY b.id DESC
             LIMIT ' . (int) $batchPg['per_page'] . ' OFFSET ' . (int) $batchPg['offset']
        )->fetchAll(PDO::FETCH_ASSOC);
      ?>

      <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm mb-4">
        <h2 class="h6 fw-bold mb-3"><i class="bi bi-people text-primary me-1"></i>Pending Submissions by Seller</h2>
        <?php if (!$sellerQueue): ?>
          <div class="text-center text-muted py-4">All seller submissions are reviewed! No pending products right now.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle small mb-0">
              <thead>
                <tr>
                  <th>Submitted By (Seller)</th>
                  <th>Tax Info</th>
                  <th>Pending Products</th>
                  <th>Latest Submitted</th>
                  <th class="text-end">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($sellerQueue as $sq): ?>
                  <tr>
                    <td>
                      <div class="fw-bold"><?= e((string) $sq['business_name']) ?></div>
                      <div class="text-muted" style="font-size:.74rem;"><?= e((string) $sq['owner_name']) ?></div>
                    </td>
                    <td>
                      <span class="badge bg-light text-dark border"><?= !empty($sq['vat_no']) ? 'VAT: ' . e((string) $sq['vat_no']) : 'PAN: ' . e((string) ($sq['pan_no'] ?: 'N/A')) ?></span>
                    </td>
                    <td>
                      <span class="badge bg-warning text-dark"><?= (int) $sq['pending_count'] ?> pending</span>
                      <?php if ((int) $sq['flagged_count'] > 0): ?>
                        <span class="badge bg-danger ms-1"><?= (int) $sq['flagged_count'] ?> flagged</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-muted"><?= e((string) $sq['latest_submitted_at']) ?></td>
                    <td class="text-end">
                      <a href="bulk-review.php?vendor_id=<?= (int) $sq['vendor_id'] ?>" class="btn btn-trunk btn-sm py-1 px-3">Review Products &rarr;</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
        <h2 class="h6 fw-bold mb-3"><i class="bi bi-filetype-csv text-success me-1"></i>Recent Bulk CSV Upload Batches</h2>
        <?php if (!$batches): ?>
          <div class="text-center text-muted py-4">No bulk CSV uploads recorded yet.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-sm table-hover align-middle small mb-0">
              <thead>
                <tr>
                  <th>Batch #</th>
                  <th>Submitted By</th>
                  <th>CSV File</th>
                  <th>Imported / Skipped</th>
                  <th>Pending Left</th>
                  <th>Uploaded At</th>
                  <th class="text-end">Open</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($batches as $b): ?>
                  <tr>
                    <td>#<?= (int) $b['id'] ?></td>
                    <td class="fw-semibold"><?= e((string) ($b['business_name'] ?? 'Seller #' . $b['seller_id'])) ?></td>
                    <td><code><?= e((string) $b['filename']) ?></code></td>
                    <td>
                      <span class="badge bg-success"><?= (int) $b['imported'] ?> imported</span>
                      <?php if ((int) $b['skipped'] > 0): ?>
                        <span class="badge bg-secondary ms-1"><?= (int) $b['skipped'] ?> skipped</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if ((int) $b['still_pending'] > 0): ?>
                        <span class="badge bg-warning text-dark"><?= (int) $b['still_pending'] ?> pending</span>
                      <?php else: ?>
                        <span class="text-muted">0</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-muted"><?= e((string) $b['created_at']) ?></td>
                    <td class="text-end">
                      <a href="bulk-review.php?vendor_id=<?= (int) $b['seller_id'] ?>&batch_id=<?= (int) $b['id'] ?>" class="btn btn-trunk-outline btn-sm py-0 px-2">Open</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?= trunk_render_pagination($batchPg) ?>
        <?php endif; ?>
      </div>

    <?php else: ?>
      <?php
        $vSt = $pdo->prepare('SELECT vendor_id, business_name, owner_name, pan_no, vat_no FROM vendors WHERE vendor_id = ? LIMIT 1');
        $vSt->execute([$vendorId]);
        $seller = $vSt->fetch(PDO::FETCH_ASSOC);

        $acSt = $pdo->prepare('SELECT c.category_id, c.name FROM vendor_categories vc JOIN categories c ON c.category_id = vc.category_id WHERE vc.vendor_id = ? ORDER BY c.name ASC');
        $acSt->execute([$vendorId]);
        $assignedCats = $acSt->fetchAll(PDO::FETCH_ASSOC);
        $assignedIds = [];
        foreach ($assignedCats as $ac) {
            $assignedIds[(int) $ac['category_id']] = true;
        }

        $where = ' WHERE p.vendor_id = ? AND p.approval_status = "pending"';
        $params = [$vendorId];
        if ($batchId > 0) {
            $where .= ' AND p.bulk_upload_id = ?';
            $params[] = $batchId;
        }

        $cSt = $pdo->prepare('SELECT COUNT(*) FROM products p' . $where);
        $cSt->execute($params);
        $pg = trunk_paginate((int) $cSt->fetchColumn(), (int) ($_GET['page'] ?? 1), 25);

        $pSql = 'SELECT p.*, c.name AS category_name,
                        (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi WHERE pi.product_id = p.product_id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
                 FROM products p
                 JOIN categories c ON p.category_id = c.category_id'
            . $where
            . ' ORDER BY p.product_id DESC LIMIT ' . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset'];
        $pSt = $pdo->prepare($pSql);
        $pSt->execute($params);
        $pendingProds = $pSt->fetchAll(PDO::FETCH_ASSOC);
      ?>

      <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <div class="small text-muted">Submitted By</div>
            <h2 class="h5 fw-bold mb-1"><?= e((string) ($seller['business_name'] ?? 'Seller #' . $vendorId)) ?></h2>
            <div class="small text-muted">
              Owner: <?= e((string) ($seller['owner_name'] ?? '—')) ?>
              &middot; <?= !empty($seller['vat_no']) ? 'VAT: ' . e((string) $seller['vat_no']) : 'PAN: ' . e((string) ($seller['pan_no'] ?? 'N/A')) ?>
              <?php if ($batchId > 0): ?> &middot; <strong>Batch #<?= $batchId ?></strong><?php endif; ?>
            </div>
          </div>
          <div class="text-end">
            <div class="small text-muted mb-1">Assigned Categories (<?= count($assignedCats) ?>)</div>
            <div class="d-flex flex-wrap justify-content-end gap-1" style="max-width:460px;">
              <?php foreach ($assignedCats as $ac): ?>
                <span class="badge bg-light text-dark border"><?= e((string) $ac['name']) ?></span>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>

      <form method="post" action="bulk-review.php?vendor_id=<?= $vendorId ?><?= $batchId > 0 ? '&batch_id=' . $batchId : '' ?>" id="bulkReviewForm">
        <?= csrf_field() ?>
        <input type="hidden" name="vendor_id" value="<?= $vendorId ?>">
        <?php if ($batchId > 0): ?><input type="hidden" name="batch_id" value="<?= $batchId ?>"><?php endif; ?>

        <div class="bg-white border rounded-4 p-3 shadow-sm mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div class="d-flex align-items-center gap-2">
            <label class="form-check-label small fw-bold d-flex align-items-center gap-2 m-0">
              <input type="checkbox" id="selectAllPending" class="form-check-input"> Select All on Page (<?= count($pendingProds) ?>)
            </label>
            <span class="badge bg-light text-dark border" id="selectedCountBadge">0 selected</span>
          </div>
          <div class="d-flex flex-wrap align-items-center gap-2">
            <input type="text" name="bulk_reason" placeholder="Reason if returning / rejecting..." class="form-control form-control-sm" style="width:230px;">
            <button type="submit" name="action" value="bulk_approve" class="btn btn-success btn-sm">
              <i class="bi bi-check2-all me-1"></i>Approve Selected
            </button>
            <button type="submit" name="action" value="bulk_return" class="btn btn-outline-info btn-sm">Return Selected</button>
            <button type="submit" name="action" value="bulk_reject" class="btn btn-outline-danger btn-sm">Reject Selected</button>
          </div>
        </div>

        <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
          <?php if (!$pendingProds): ?>
            <div class="text-center text-muted py-5">No pending products in this queue.</div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-hover align-middle small mb-0">
                <thead>
                  <tr>
                    <th style="width:34px;">Tick</th>
                    <th>Product</th>
                    <th>Category Match</th>
                    <th>Price &amp; Stock</th>
                    <th>Flags</th>
                    <th class="text-end">Single View</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($pendingProds as $p):
                    $pid = (int) $p['product_id'];
                    $catOk = isset($assignedIds[(int) $p['category_id']]);
                    $pMedia = $p;
                    if (!empty($pMedia['primary_image'])) {
                        $pMedia['primary_image'] = '../' . ltrim((string) $pMedia['primary_image'], '/');
                    }
                  ?>
                    <tr>
                      <td>
                        <input type="checkbox" name="product_ids[]" value="<?= $pid ?>" class="form-check-input br-check">
                      </td>
                      <td>
                        <div class="d-flex align-items-center gap-2">
                          <div class="rounded-2 border overflow-hidden flex-shrink-0" style="width:46px;height:46px;">
                            <?= trunk_render_product_media($pMedia, 'w-100 h-100 object-fit-cover', 'sm') ?>
                          </div>
                          <div>
                            <div class="fw-bold"><?= e((string) $p['name']) ?></div>
                            <div class="text-muted" style="font-size:.74rem;">SKU: <?= e((string) $p['sku']) ?></div>
                            <?php if (!empty($p['description'])): ?>
                              <div class="text-muted text-truncate" style="max-width:280px;font-size:.72rem;"><?= e((string) $p['description']) ?></div>
                            <?php endif; ?>
                          </div>
                        </div>
                      </td>
                      <td>
                        <div><?= e((string) $p['category_name']) ?></div>
                        <?php if ($catOk): ?>
                          <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size:.68rem;">Assigned &check;</span>
                        <?php else: ?>
                          <span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size:.68rem;">Not Assigned!</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <div class="fw-semibold"><?= money((float) $p['price_npr']) ?></div>
                        <div class="text-muted" style="font-size:.74rem;">Stock: <?= (int) $p['stock_qty'] ?></div>
                      </td>
                      <td>
                        <?php if (!empty($p['use_emoji_image'])): ?>
                          <span class="badge bg-light text-dark border">Emoji Display</span>
                        <?php endif; ?>
                        <?php if (!empty($p['bulk_review_flag']) && $p['bulk_review_flag'] !== 'none'): ?>
                          <span class="badge bg-warning text-dark"><?= e(str_replace('_', ' ', (string) $p['bulk_review_flag'])) ?></span>
                        <?php endif; ?>
                      </td>
                      <td class="text-end">
                        <a href="product-review.php?id=<?= $pid ?>" class="btn btn-trunk-outline btn-sm py-0 px-2">Inspect</a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?= trunk_render_pagination($pg) ?>
          <?php endif; ?>
        </div>
      </form>

      <script>
      (function(){
        var allCb = document.getElementById('selectAllPending');
        var checks = document.querySelectorAll('.br-check');
        var badge = document.getElementById('selectedCountBadge');
        function refreshCount() {
          var cnt = 0;
          checks.forEach(function(c){ if (c.checked) cnt++; });
          if (badge) badge.textContent = cnt + ' selected';
        }
        if (allCb) {
          allCb.addEventListener('change', function(){
            checks.forEach(function(c){ c.checked = allCb.checked; });
            refreshCount();
          });
        }
        checks.forEach(function(c){ c.addEventListener('change', refreshCount); });
      })();
      </script>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
