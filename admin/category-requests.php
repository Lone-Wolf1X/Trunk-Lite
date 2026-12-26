<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/pagination_helper.php';
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $reqId = (int) ($_POST['request_id'] ?? 0);
    $comment = trim((string) ($_POST['admin_comment'] ?? ''));

    $st = $pdo->prepare(
        'SELECT r.*, v.business_name, c.name AS category_name
         FROM vendor_category_requests r
         JOIN vendors v ON v.vendor_id = r.vendor_id
         JOIN categories c ON c.category_id = r.category_id
         WHERE r.request_id = ? LIMIT 1'
    );
    $st->execute([$reqId]);
    $req = $st->fetch(PDO::FETCH_ASSOC);

    if ($req) {
        $vid = (int) $req['vendor_id'];
        $cid = (int) $req['category_id'];

        if ($action === 'approve') {
            $maxProds = max(1, (int) ($_POST['max_products'] ?? 25));
            $allowedType = in_array($_POST['allowed_type'] ?? '', ['retail', 'wholesale', 'both'], true)
                ? (string) $_POST['allowed_type']
                : 'both';

            $pdo->prepare(
                'INSERT INTO vendor_categories (vendor_id, category_id, allowed_type, max_products)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE allowed_type = VALUES(allowed_type), max_products = GREATEST(max_products, VALUES(max_products))'
            )->execute([$vid, $cid, $allowedType, $maxProds]);

            $pdo->prepare(
                'UPDATE products
                 SET category_id = ?,
                     bulk_review_flag = CASE WHEN bulk_review_flag = "both" THEN "extreme_stock" ELSE "none" END,
                     bulk_review_note = CASE WHEN bulk_review_flag = "both" THEN bulk_review_note ELSE NULL END
                 WHERE vendor_id = ? AND (suggested_category_id = ? OR category_id = ?) AND bulk_review_flag IN ("unassigned_category", "both")'
            )->execute([$cid, $vid, $cid, $cid]);

            $pdo->prepare(
                'UPDATE vendor_category_requests
                 SET status = "approved", admin_comment = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE request_id = ?'
            )->execute([$comment !== '' ? $comment : 'Category assigned & unlocked.', $adminId, $reqId]);

            notify_panel('seller', $vid, 'category_approved', 'Category Assigned: ' . $req['category_name'], 'Admin approved your request for ' . $req['category_name'] . '. You can now submit your products!', '/seller/products.php?status=draft');
            log_audit('admin', $adminId, 'approve_category_request', "Approved category #{$cid} for vendor #{$vid}", 'vendor_category_requests', $reqId);
            flash('success', "Category '{$req['category_name']}' assigned to {$req['business_name']}.");
        } elseif ($action === 'needs_info') {
            if ($comment === '') {
                $comment = 'Please upload your business registration / brand authorization document for this category.';
            }
            $pdo->prepare(
                'UPDATE vendor_category_requests
                 SET status = "needs_info", admin_comment = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE request_id = ?'
            )->execute([$comment, $adminId, $reqId]);

            notify_panel('seller', $vid, 'category_needs_info', 'Category Request Needs Info: ' . $req['category_name'], $comment, '/seller/products.php?status=needs_review');
            log_audit('admin', $adminId, 'hold_category_request', "Requested info on category request #{$reqId}", 'vendor_category_requests', $reqId);
            flash('info', 'Request marked Needs Info with your comment.');
        } elseif ($action === 'reject') {
            if ($comment === '') {
                $comment = 'Category request rejected — business profile does not match this category.';
            }
            $pdo->prepare(
                'UPDATE vendor_category_requests
                 SET status = "rejected", admin_comment = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE request_id = ?'
            )->execute([$comment, $adminId, $reqId]);

            notify_panel('seller', $vid, 'category_rejected', 'Category Request Rejected: ' . $req['category_name'], $comment, '/seller/products.php?status=needs_review');
            log_audit('admin', $adminId, 'reject_category_request', "Rejected category request #{$reqId}", 'vendor_category_requests', $reqId);
            flash('warning', 'Category request rejected.');
        }
    }
    redirect('category-requests.php' . (!empty($_GET['status']) ? '?status=' . urlencode((string) $_GET['status']) : ''));
}

$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
$where = '';
$params = [];
if (in_array($statusFilter, ['pending', 'needs_info', 'approved', 'rejected'], true)) {
    $where = ' WHERE r.status = ?';
    $params[] = $statusFilter;
}

$cntStmt = $pdo->prepare('SELECT COUNT(*) FROM vendor_category_requests r' . $where);
$cntStmt->execute($params);
$pg = trunk_paginate((int) $cntStmt->fetchColumn(), (int) ($_GET['page'] ?? 1), 15);

$sql = 'SELECT r.*, v.business_name, v.owner_name, v.pan_no, c.name AS category_name, c.slug AS category_slug,
               p.name AS product_name, p.sku AS product_sku
        FROM vendor_category_requests r
        JOIN vendors v ON v.vendor_id = r.vendor_id
        JOIN categories c ON c.category_id = r.category_id
        LEFT JOIN products p ON p.product_id = r.product_id'
    . $where
    . ' ORDER BY FIELD(r.status, "pending", "needs_info", "approved", "rejected"), r.request_id DESC LIMIT '
    . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset'];
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Seller Category Requests — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Admin Review</div>
        <h1 class="h3 fw-bold mb-0">Seller Category <span class="text-trunk-gradient">Requests</span></h1>
        <p class="small text-muted mb-0">Approve auto-detected categories from bulk uploads, or request business documents with comments.</p>
      </div>
      <div class="d-flex gap-2">
        <a href="products.php" class="btn btn-trunk-outline btn-sm">&larr; Products</a>
        <a href="categories.php" class="btn btn-trunk-outline btn-sm">Categories</a>
      </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3">
      <?php foreach (['all' => 'All', 'pending' => 'Pending', 'needs_info' => 'Needs Info / Hold', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $k => $lbl): ?>
        <a href="category-requests.php?status=<?= e($k) ?>" class="btn btn-sm rounded-pill <?= $statusFilter === $k ? 'btn-trunk' : 'btn-trunk-outline' ?>"><?= e($lbl) ?></a>
      <?php endforeach; ?>
    </div>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <?php if (!$requests): ?>
        <div class="text-center text-muted py-5">No category requests found.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle small mb-0">
            <thead>
              <tr>
                <th>Seller</th>
                <th>Requested Category</th>
                <th>Triggering Product / Detection</th>
                <th>Seller Note / Document</th>
                <th>Status &amp; Admin Comment</th>
                <th class="text-end">Review Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($requests as $r):
                $st = (string) $r['status'];
                $badge = $st === 'approved' ? 'bg-success' : ($st === 'rejected' ? 'bg-danger' : ($st === 'needs_info' ? 'bg-info text-dark' : 'bg-warning text-dark'));
              ?>
                <tr>
                  <td>
                    <div class="fw-bold"><?= e((string) $r['business_name']) ?></div>
                    <div class="text-muted" style="font-size:.74rem;"><?= e((string) $r['owner_name']) ?> &middot; PAN: <?= e((string) ($r['pan_no'] ?: 'N/A')) ?></div>
                  </td>
                  <td>
                    <span class="badge bg-light text-dark border"><?= e((string) $r['category_name']) ?></span>
                  </td>
                  <td>
                    <?php if (!empty($r['product_name'])): ?>
                      <div class="fw-semibold"><?= e((string) $r['product_name']) ?></div>
                      <div class="text-muted" style="font-size:.72rem;">SKU: <?= e((string) $r['product_sku']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($r['detected_reason'])): ?>
                      <div class="text-primary" style="font-size:.72rem;"><?= e((string) $r['detected_reason']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if (!empty($r['seller_note'])): ?>
                      <div><?= nl2br(e((string) $r['seller_note'])) ?></div>
                    <?php else: ?>
                      <span class="text-muted">—</span>
                    <?php endif; ?>
                    <?php if (!empty($r['document_path'])): ?>
                      <div class="mt-1"><a href="../<?= e(ltrim((string) $r['document_path'], '/')) ?>" target="_blank" class="badge bg-primary text-decoration-none">View Uploaded Doc</a></div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="badge <?= $badge ?> text-uppercase"><?= e(str_replace('_', ' ', $st)) ?></span>
                    <?php if (!empty($r['admin_comment'])): ?>
                      <div class="text-muted mt-1" style="font-size:.74rem;"><?= e((string) $r['admin_comment']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="text-end" style="min-width:250px;">
                    <form method="post" action="category-requests.php?status=<?= urlencode($statusFilter) ?>" class="d-flex flex-column gap-1">
                      <?= csrf_field() ?>
                      <input type="hidden" name="request_id" value="<?= (int) $r['request_id'] ?>">
                      <input type="text" name="admin_comment" value="<?= e((string) ($r['admin_comment'] ?? '')) ?>" placeholder="Comment (e.g. Upload business doc)..." class="form-control form-control-sm">
                      <div class="d-flex justify-content-end gap-1">
                        <button type="submit" name="action" value="approve" class="btn btn-success btn-sm py-0 px-2">Approve</button>
                        <button type="submit" name="action" value="needs_info" class="btn btn-outline-info btn-sm py-0 px-2">Hold / Doc</button>
                        <button type="submit" name="action" value="reject" class="btn btn-outline-danger btn-sm py-0 px-2">Reject</button>
                      </div>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?= trunk_render_pagination($pg) ?>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
