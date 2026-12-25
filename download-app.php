<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/includes/app_release_helper.php';

$pdo = db();
$customerApk = get_latest_app_release($pdo, 'customer');
$sellerApk = get_latest_app_release($pdo, 'seller');
$focusApp = ($_GET['app'] ?? '') === 'seller' ? 'seller' : 'customer';

$pageTitle = 'Download TRUNK Android Apps — Made in Nepal';
require __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container" style="max-width:980px;">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Mobile Apps · Direct APK Download</div>
      <h1 class="h2 fw-bold mb-1">Download <span class="text-trunk-gradient">TRUNK Android Apps</span></h1>
      <p class="text-muted small mb-0">Official verified Android packages hosted directly on TRUNK (Made in Nepal). Install directly without a USB cable.</p>
    </div>

    <div class="rounded-4 overflow-hidden border shadow-sm mb-4 bg-white">
      <img src="assets/images/branding/grand-opening-banner.jpg" alt="TRUNK — Your Everything Store" class="w-100" style="max-height:260px;object-fit:cover;object-position:center 28%;">
    </div>

    <div class="row g-4 mb-4">
      <?php if ($focusApp === 'seller' && $sellerApk): ?>
        <?php /* Show Seller card first when ?app=seller is opened from Seller email */ ?>
      <?php endif; ?>

      <div class="col-lg-8 d-grid gap-4">
        <?php if ($focusApp !== 'seller'): ?>
          <?php /* CUSTOMER CARD FIRST */ ?>
          <div id="customer" class="bg-white border rounded-4 p-4 shadow-sm">
            <div class="d-flex align-items-center gap-3 mb-3">
              <img src="assets/images/logo.png" alt="TRUNK Shopping" width="56" height="56" class="rounded-3 border p-1 bg-white">
              <div>
                <span class="badge bg-success-subtle text-success mb-1">Customer App</span>
                <h2 class="h5 fw-bold mb-0">TRUNK Shopping (Android APK)</h2>
              </div>
            </div>

            <?php if ($customerApk): ?>
              <div class="rounded-3 p-3 border mb-3" style="background:var(--trunk-mint-bg);border-color:#c6e6d2 !important;">
                <div class="d-flex flex-wrap justify-content-between gap-2 small">
                  <span><strong>Version:</strong> v<?= e((string) $customerApk['version_name']) ?> (Build <?= (int) $customerApk['version_code'] ?>)</span>
                  <span><strong>Size:</strong> <?= e(format_bytes_human((int) $customerApk['file_size_bytes'])) ?></span>
                </div>
                <div class="small text-muted mt-2">
                  <strong>SHA-256 Checksum:</strong>
                  <div class="d-flex align-items-center gap-2 mt-1">
                    <code class="small text-break bg-white px-2 py-1 rounded border flex-grow-1"><?= e((string) $customerApk['sha256_hash']) ?></code>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-hash-btn" data-copy="<?= e((string) $customerApk['sha256_hash']) ?>">Copy</button>
                  </div>
                </div>
                <?php if (!empty($customerApk['release_notes'])): ?>
                  <div class="small mt-2"><strong>What's New:</strong> <?= nl2br(e((string) $customerApk['release_notes'])) ?></div>
                <?php endif; ?>
              </div>
              <a href="<?= e((string) $customerApk['apk_path']) ?>" download="trunk-customer-v<?= e((string) $customerApk['version_name']) ?>.apk" class="btn btn-trunk w-100 py-2">
                <i class="bi bi-android2 me-1"></i>Download Customer APK (v<?= e((string) $customerApk['version_name']) ?>)
              </a>
            <?php else: ?>
              <div class="alert alert-light border rounded-3 small mb-0">
                Customer APK not uploaded yet. Upload from <strong>Admin &rarr; App Releases</strong>.
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <div id="seller" class="bg-white border rounded-4 p-4 shadow-sm <?= $focusApp === 'seller' ? 'border-primary border-2' : '' ?>">
          <div class="d-flex align-items-center gap-3 mb-3">
            <img src="assets/images/logo.png" alt="TRUNK Seller" width="56" height="56" class="rounded-3 border p-1 bg-white">
            <div>
              <span class="badge bg-primary-subtle text-primary mb-1">Seller App · Registered Partners</span>
              <h2 class="h5 fw-bold mb-0">TRUNK Seller Hub (Android APK)</h2>
            </div>
          </div>

          <?php if ($sellerApk): ?>
            <div class="rounded-3 p-3 border mb-3" style="background:#f5f8ff;border-color:#cfe0ff !important;">
              <div class="d-flex flex-wrap justify-content-between gap-2 small">
                <span><strong>Version:</strong> v<?= e((string) $sellerApk['version_name']) ?> (Build <?= (int) $sellerApk['version_code'] ?>)</span>
                <span><strong>Size:</strong> <?= e(format_bytes_human((int) $sellerApk['file_size_bytes'])) ?></span>
              </div>
              <div class="small text-muted mt-2">
                <strong>SHA-256 Checksum:</strong>
                <div class="d-flex align-items-center gap-2 mt-1">
                  <code class="small text-break bg-white px-2 py-1 rounded border flex-grow-1"><?= e((string) $sellerApk['sha256_hash']) ?></code>
                  <button type="button" class="btn btn-sm btn-outline-secondary copy-hash-btn" data-copy="<?= e((string) $sellerApk['sha256_hash']) ?>">Copy</button>
                </div>
              </div>
              <?php if (!empty($sellerApk['release_notes'])): ?>
                <div class="small mt-2"><strong>What's New:</strong> <?= nl2br(e((string) $sellerApk['release_notes'])) ?></div>
              <?php endif; ?>
            </div>
            <a href="<?= e((string) $sellerApk['apk_path']) ?>" download="trunk-seller-v<?= e((string) $sellerApk['version_name']) ?>.apk" class="btn btn-primary w-100 py-2 rounded-pill fw-semibold">
              <i class="bi bi-android2 me-1"></i>Download Seller APK (v<?= e((string) $sellerApk['version_name']) ?>)
            </a>
          <?php else: ?>
            <div class="alert alert-light border rounded-3 small mb-0">
              Seller APK is not published yet.
            </div>
          <?php endif; ?>
        </div>

        <?php if ($focusApp === 'seller'): ?>
          <div id="customer" class="bg-white border rounded-4 p-4 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
              <div>
                <span class="badge bg-success-subtle text-success mb-1">Customer App</span>
                <h2 class="h6 fw-bold mb-0">TRUNK Shopping (Android APK)</h2>
                <?php if ($customerApk): ?>
                  <div class="small text-muted">v<?= e((string) $customerApk['version_name']) ?> (Build <?= (int) $customerApk['version_code'] ?>) · <?= e(format_bytes_human((int) $customerApk['file_size_bytes'])) ?></div>
                <?php endif; ?>
              </div>
              <?php if ($customerApk): ?>
                <a href="<?= e((string) $customerApk['apk_path']) ?>" download="trunk-customer-v<?= e((string) $customerApk['version_name']) ?>.apk" class="btn btn-outline-success btn-sm rounded-pill">
                  <i class="bi bi-download me-1"></i>Download Customer APK
                </a>
              <?php else: ?>
                <span class="small text-muted">Not uploaded yet</span>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <div class="col-lg-4">
        <div class="bg-white border rounded-4 p-4 shadow-sm h-100">
          <h2 class="h6 fw-bold mb-3"><i class="bi bi-shield-check text-success me-1"></i>Install &amp; Update Guide</h2>
          <ol class="small text-muted ps-3 d-grid gap-2 mb-3">
            <li>Tap <strong>Download APK</strong> above on your Android phone.</li>
            <li>Open the downloaded <code>.apk</code> file from notifications or your Downloads folder.</li>
            <li>When prompted, tap <strong>Settings &rarr; Allow from this source</strong> for your browser, then tap <strong>Install</strong>.</li>
            <li>Sign in using your registered email &amp; password.</li>
          </ol>
          <div class="alert alert-light border small rounded-3 mb-0">
            <strong>Security Note:</strong> Always verify the URL is <code>https://nextgeninnovations.com.np/trunk/</code>. Customer app also supports verified in-app updates via <strong>Profile &rarr; Check for App Updates</strong>.
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<script>
document.querySelectorAll('.copy-hash-btn').forEach(function (btn) {
  btn.addEventListener('click', function () {
    const val = btn.getAttribute('data-copy') || '';
    if (!val || !navigator.clipboard?.writeText) return;
    navigator.clipboard.writeText(val).then(function () {
      const prev = btn.textContent;
      btn.textContent = 'Copied';
      setTimeout(function () { btn.textContent = prev; }, 1600);
    });
  });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
