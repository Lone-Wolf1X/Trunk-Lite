<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/review_helpers.php';
require_admin();

$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $rid = (int) ($_POST['review_id'] ?? 0);
    $st = in_array($_POST['status'] ?? '', ['approved', 'rejected'], true) ? $_POST['status'] : 'approved';
    $pdo->prepare('UPDATE product_reviews SET status = ? WHERE review_id = ?')->execute([$st, $rid]);
    flash('success', "Review #{$rid} marked {$st}.");
    redirect('reviews.php');
}

$reviews = $pdo->query(
    'SELECT r.*, p.name AS product_name
     FROM product_reviews r
     JOIN products p ON r.product_id = p.product_id
     ORDER BY FIELD(r.status, "flagged", "pending", "approved", "rejected"), r.created_at DESC'
)->fetchAll();

$pageTitle = 'Customer Reviews — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <h1 class="h3 fw-bold mb-4">Customer <span class="text-trunk-gradient">Reviews Moderation</span></h1>
    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <?php if (!$reviews): ?>
        <p class="small text-muted mb-0">No customer reviews submitted yet.</p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table align-middle small mb-0">
            <thead><tr><th>Product</th><th>Customer</th><th>Rating</th><th>Review &amp; Photos</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
              <?php foreach ($reviews as $r):
                $rImgs = decode_review_images($r['images_json'] ?? null);
              ?>
                <tr>
                  <td class="fw-bold"><?= e($r['product_name']) ?></td>
                  <td>
                    <?= e($r['customer_name']) ?>
                    <?php if (!empty($r['is_verified_purchase'])): ?>
                      <div><span class="badge bg-success-subtle text-success border border-success-subtle">Verified Buyer</span></div>
                    <?php endif; ?>
                  </td>
                  <td class="text-warning fw-bold"><?= (int) $r['rating'] ?> &#9733;</td>
                  <td>
                    <strong><?= e($r['title'] ?? '') ?></strong>
                    <div><?= e($r['review'] ?? '') ?></div>
                    <?php if ($rImgs): ?>
                      <div class="d-flex flex-wrap gap-1 mt-1">
                        <?php foreach ($rImgs as $img): ?>
                          <a href="../<?= e($img) ?>" target="_blank" rel="noopener">
                            <img src="../<?= e($img) ?>" alt="Review photo" class="rounded border" style="width:44px;height:44px;object-fit:cover;">
                          </a>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td><span class="badge <?= $r['status'] === 'approved' ? 'bg-success' : ($r['status'] === 'flagged' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= e($r['status']) ?></span></td>
                  <td>
                    <div class="d-flex gap-1">
                      <form method="post" action="reviews.php" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="review_id" value="<?= (int) $r['review_id'] ?>">
                        <input type="hidden" name="status" value="approved">
                        <button type="submit" class="btn btn-success btn-sm py-0 px-2 rounded-pill">Approve</button>
                      </form>
                      <form method="post" action="reviews.php" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="review_id" value="<?= (int) $r['review_id'] ?>">
                        <input type="hidden" name="status" value="rejected">
                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2 rounded-pill">Reject</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
