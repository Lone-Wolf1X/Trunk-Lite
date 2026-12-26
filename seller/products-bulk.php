<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/bulk_validator.php';
require_once __DIR__ . '/../includes/pagination_helper.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$allowedCats = get_vendor_allowed_categories($pdo, $vid);

$preview = $_SESSION['bulk_preview'] ?? null;
$result = $_SESSION['bulk_result'] ?? null;
$step = max(1, min(5, (int) ($_GET['step'] ?? ($result ? 5 : ($preview ? 4 : 1)))));
if ($step === 5 && $result) {
    unset($_SESSION['bulk_result']);
}

$pageTitle = 'Guided Bulk Upload — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Seller Tools</div>
        <h1 class="h3 fw-bold mb-0">Guided Bulk <span class="text-trunk-gradient">Product Upload</span></h1>
      </div>
      <a href="products.php" class="btn btn-trunk-outline btn-sm">&larr; Back to Products</a>
    </div>

    <!-- 5-Step Indicator -->
    <div class="bg-white border rounded-4 p-3 mb-4 shadow-sm">
      <div class="row g-2 text-center small fw-semibold">
        <?php
          $steps = [1 => '1. Template', 2 => '2. Fill Data', 3 => '3. Upload CSV', 4 => '4. Preview & Validate', 5 => '5. Summary'];
          foreach ($steps as $n => $lbl):
            $active = $n === $step;
            $done = $n < $step;
        ?>
          <div class="col">
            <button type="button" onclick="wizardGo(<?= $n ?>)" class="btn btn-sm w-100 rounded-pill <?= $active ? 'btn-trunk' : ($done ? 'btn-success' : 'btn-light text-muted border') ?>">
              <?= e($lbl) ?>
            </button>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- STEP 1: Template -->
    <div class="wizard-panel <?= $step === 1 ? '' : 'd-none' ?>" data-step="1">
      <div class="bg-white border rounded-4 p-4 shadow-sm">
        <h2 class="h5 fw-bold mb-2">Step 1: Download CSV Template</h2>
        <p class="small text-muted">Download the pre-formatted CSV template with 2 example rows (Retail &amp; Wholesale) using your assigned categories.</p>
        <div class="d-flex flex-wrap gap-2 mb-3">
          <a href="../api/download-template.php" class="btn btn-trunk"><i class="bi bi-download me-1"></i>Download CSV Template</a>
          <button type="button" class="btn btn-trunk-outline" data-bs-toggle="modal" data-bs-target="#columnGuideModal" onclick="loadColumnGuide()">
            <i class="bi bi-table me-1"></i>View Column Guide
          </button>
        </div>
        <div class="alert alert-info small rounded-3">
          <strong>Tip:</strong> Keep the header row intact. New products go into <strong>Pending Admin Approval</strong> automatically.
        </div>
        <button type="button" class="btn btn-trunk btn-sm" onclick="wizardGo(2)">Next: Fill Data Guide &rarr;</button>
      </div>
    </div>

    <!-- STEP 2: Fill Data Guide -->
    <div class="wizard-panel <?= $step === 2 ? '' : 'd-none' ?>" data-step="2">
      <div class="bg-white border rounded-4 p-4 shadow-sm">
        <h2 class="h5 fw-bold mb-3">Step 2: Fill Data Rules &amp; Assigned Categories</h2>
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <div class="border rounded-3 p-3 h-100" style="background:var(--trunk-mint-bg);">
              <h3 class="h6 fw-bold text-success">Do's</h3>
              <ul class="small mb-0">
                <li>Use a unique <code>sku</code> for every product</li>
                <li>Use only your assigned <code>category_slug</code> values below</li>
                <li>Enter numeric prices only (no "NPR" or commas)</li>
                <li>Keep <code>offer_price_npr &lt; price_npr</code></li>
                <li>Use direct public image URLs (not Google Drive share links)</li>
              </ul>
            </div>
          </div>
          <div class="col-md-6">
            <div class="border rounded-3 p-3 h-100 bg-light">
              <h3 class="h6 fw-bold text-danger">Don'ts</h3>
              <ul class="small mb-0">
                <li>Do not leave <code>name</code>, <code>sku</code>, or <code>price_npr</code> empty</li>
                <li>Do not use negative <code>stock_qty</code></li>
                <li>Do not set <code>type=wholesale</code> without MOQ &amp; wholesale price</li>
                <li>Do not rename CSV header columns</li>
              </ul>
            </div>
          </div>
        </div>

        <div class="border rounded-3 p-3 mb-3 small">
          <strong>Your Assigned Category Slugs:</strong>
          <?php if (!$allowedCats): ?>
            <span class="text-danger">None assigned yet — contact Admin.</span>
          <?php else: ?>
            <?php foreach ($allowedCats as $ac): ?>
              <span class="badge bg-light text-dark border me-1"><code><?= e($ac['slug']) ?></code> (<?= e($ac['name']) ?> · <?= e($ac['allowed_type']) ?>)</span>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <div class="d-flex gap-2">
          <button type="button" class="btn btn-trunk-outline btn-sm" onclick="wizardGo(1)">&larr; Back</button>
          <button type="button" class="btn btn-trunk btn-sm" onclick="wizardGo(3)">Next: Upload CSV &rarr;</button>
        </div>
      </div>
    </div>

    <!-- STEP 3: Upload CSV -->
    <div class="wizard-panel <?= $step === 3 ? '' : 'd-none' ?>" data-step="3">
      <div class="bg-white border rounded-4 p-4 shadow-sm" style="max-width:640px;">
        <h2 class="h5 fw-bold mb-2">Step 3: Upload CSV for Preview</h2>
        <p class="small text-muted mb-3">We validate every row first before saving anything to the database.</p>
        <form method="post" action="../api/bulk-preview.php" enctype="multipart/form-data" id="bulkUploadForm">
          <?= csrf_field() ?>
          <input type="file" name="csv" id="csvFileInput" accept=".csv" class="form-control rounded-3 mb-3" required>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-trunk-outline btn-sm" onclick="wizardGo(2)">&larr; Back</button>
            <button type="submit" class="btn btn-trunk btn-sm" id="previewSubmitBtn">
              <i class="bi bi-eye me-1"></i>Upload &amp; Preview
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- STEP 4: Preview & Validation -->
    <div class="wizard-panel <?= $step === 4 ? '' : 'd-none' ?>" data-step="4">
      <?php if (!$preview): ?>
        <div class="alert alert-warning rounded-4">No preview loaded. Please upload a CSV in Step 3.</div>
      <?php else: ?>
        <div class="row g-3 mb-4">
          <div class="col-4"><div class="bg-white border rounded-4 p-3"><div class="small text-muted">Total Rows</div><div class="fs-4 fw-bold"><?= (int) $preview['summary']['total'] ?></div></div></div>
          <div class="col-4"><div class="bg-white border rounded-4 p-3"><div class="small text-muted">Valid (Ready)</div><div class="fs-4 fw-bold text-success"><?= (int) $preview['summary']['valid'] ?></div></div></div>
          <div class="col-4"><div class="bg-white border rounded-4 p-3"><div class="small text-muted">Invalid (Skipped)</div><div class="fs-4 fw-bold text-danger"><?= (int) $preview['summary']['invalid'] ?></div></div></div>
        </div>

        <?php
          $previewPg = trunk_paginate(count($preview['rows']), (int) ($_GET['p'] ?? 1), 20);
          $pagedPreviewRows = array_slice($preview['rows'], $previewPg['offset'], $previewPg['per_page']);
        ?>
        <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm mb-4">
          <div class="table-responsive">
            <table class="table table-sm align-middle small mb-0">
              <thead><tr><th>Row</th><th>SKU</th><th>Name</th><th>Category</th><th>Price</th><th>Stock</th><th>Status &amp; Suggestions</th></tr></thead>
              <tbody>
                <?php foreach ($pagedPreviewRows as $r): $d = $r['data']; $rf = (string) ($r['review_flag'] ?? 'none'); ?>
                  <tr class="<?= !$r['valid'] ? 'table-danger' : ($rf !== 'none' ? 'table-warning' : '') ?>">
                    <td><?= (int) $r['row'] ?></td>
                    <td><code><?= e($d['sku'] ?? '') ?></code></td>
                    <td class="fw-semibold"><?= e($d['name'] ?? '') ?></td>
                    <td>
                      <?= e($d['category_slug'] ?? '') ?>
                      <?php if (!empty($r['suggested_category']['name'])): ?>
                        <div class="text-primary" style="font-size:.7rem;">Auto-detected: <?= e((string) $r['suggested_category']['name']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td><?= e($d['price_npr'] ?? '') ?></td>
                    <td><?= e($d['stock_qty'] ?? '') ?></td>
                    <td>
                      <?php if (!$r['valid']): ?>
                        <?php foreach ($r['errors'] as $er): ?>
                          <span class="badge bg-danger me-1"><?= e($er) ?></span>
                        <?php endforeach; ?>
                      <?php elseif ($rf !== 'none'): ?>
                        <span class="badge bg-warning text-dark me-1">Needs Review (<?= e(str_replace('_', ' ', $rf)) ?>)</span>
                        <?php if (!empty($r['review_note'])): ?>
                          <div class="text-muted mt-1" style="font-size:.72rem;"><?= e((string) $r['review_note']) ?></div>
                        <?php endif; ?>
                      <?php else: ?>
                        <span class="badge bg-success">Valid</span>
                      <?php endif; ?>
                      <?php foreach ($r['suggestions'] as $sg): ?>
                        <div class="text-muted mt-1" style="font-size:.72rem;"><i class="bi bi-lightbulb text-warning me-1"></i><?= e($sg['msg']) ?></div>
                      <?php endforeach; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?= trunk_render_pagination($previewPg, 'p', ['step' => 4]) ?>
        </div>

        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn btn-trunk-outline btn-sm" onclick="wizardGo(3)">Fix &amp; Re-upload</button>
          <?php if ((int) $preview['summary']['invalid'] > 0): ?>
            <a href="../api/download-error-report.php" class="btn btn-outline-danger btn-sm"><i class="bi bi-download me-1"></i>Download Error Report</a>
          <?php endif; ?>
          <?php if ((int) $preview['summary']['valid'] > 0): ?>
            <form method="post" action="../api/bulk-import.php" class="d-flex flex-wrap gap-2 m-0">
              <?= csrf_field() ?>
              <button type="submit" name="submit_mode" value="draft" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark me-1"></i>Import as Drafts (<?= (int) $preview['summary']['valid'] ?>)</button>
              <button type="submit" name="submit_mode" value="pending" class="btn btn-trunk btn-sm"><i class="bi bi-send-check me-1"></i>Import &amp; Submit for Review (<?= (int) $preview['summary']['valid'] ?>)</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- STEP 5: Summary -->
    <div class="wizard-panel <?= $step === 5 ? '' : 'd-none' ?>" data-step="5">
      <?php if (!$result): ?>
        <div class="alert alert-info rounded-4">Complete Steps 1–4 to see your import summary.</div>
      <?php else: ?>
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h4 fw-bold text-success mb-2"><i class="bi bi-check-circle-fill me-2"></i>Import Complete!</h2>
          <p class="small text-muted mb-3">
            <strong><?= (int) $result['imported'] ?></strong> product(s) imported as
            <strong><?= ($result['target_status'] ?? 'pending') === 'draft' ? 'Draft (submit anytime from My Products)' : 'Pending Admin Review' ?></strong> &middot;
            <strong><?= (int) $result['skipped'] ?></strong> skipped.
          </p>
          <?php if (!empty($result['items'])): ?>
            <ul class="small mb-3">
              <?php foreach ($result['items'] as $it): ?>
                <li><code><?= e($it['sku']) ?></code> — <?= e($it['name']) ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <div class="d-flex gap-2">
            <a href="products-bulk.php?step=1" class="btn btn-trunk-outline btn-sm">Upload More</a>
            <a href="products.php" class="btn btn-trunk btn-sm">View My Products</a>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<div class="modal fade" id="columnGuideModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content rounded-4">
      <div class="modal-header"><h5 class="modal-title">CSV Column Guide</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body" id="columnGuideBody">Loading...</div>
    </div>
  </div>
</div>

<script>
function wizardGo(step) {
  document.querySelectorAll('.wizard-panel').forEach(p => {
    p.classList.toggle('d-none', parseInt(p.dataset.step, 10) !== step);
  });
}

function loadColumnGuide() {
  const body = document.getElementById('columnGuideBody');
  fetch('../api/column-guide.php')
    .then(r => r.json())
    .then(res => {
      if (!res.ok) return;
      let html = '<div class="table-responsive"><table class="table table-sm small"><thead><tr><th>Column</th><th>Required</th><th>Example</th><th>Help</th></tr></thead><tbody>';
      res.data.forEach(c => {
        html += `<tr><td><code>${c.column}</code></td><td>${c.required ? '<span class="badge bg-danger">Yes</span>' : 'No'}</td><td>${c.example}</td><td>${c.help}</td></tr>`;
      });
      html += '</tbody></table></div>';
      body.innerHTML = html;
    });
}

document.getElementById('bulkUploadForm')?.addEventListener('submit', e => {
  const f = document.getElementById('csvFileInput')?.files?.[0];
  if (!f) { e.preventDefault(); alert('Please select a CSV file.'); return; }
  if (f.size > 5 * 1024 * 1024) { e.preventDefault(); alert('File must be under 5MB.'); return; }
  document.getElementById('previewSubmitBtn').disabled = true;
  document.getElementById('previewSubmitBtn').textContent = 'Validating...';
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
