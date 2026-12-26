<?php
declare(strict_types=1);
$base = base_prefix();
$isAdminArea = $base !== '';
$seasonalEffect = $seasonalEffect ?? null;
?>
</main>

<?php if (!empty($showSidebar)): ?>
  </div><!-- /.panel-main -->
</div><!-- /.panel-shell -->
<?php endif; ?>

<footer class="trunk-footer pt-5 pb-4 <?= $isAdminArea ? '' : 'mt-5' ?>">
  <div class="container-fluid px-3 px-lg-4">
    <div class="row g-4">
      <div class="col-lg-4">
        <div class="d-flex align-items-center gap-2 mb-2">
          <img src="<?= e($base) ?>assets/images/logo.png" alt="TRUNK" class="trunk-logo-img">
          <span class="fs-4 fw-bold text-white brand-font">TRUNK<span style="color:var(--trunk-emerald-2);">.</span></span>
          <span class="badge rounded-pill bg-white bg-opacity-10 border border-white border-opacity-25 text-white fw-semibold" style="font-size:.7rem;">Made in Nepal 🇳🇵</span>
        </div>
        <p class="small mb-2"><?= e(app_config('company')) ?><br><?= e(app_config('address')) ?></p>
        <p class="small text-secondary mb-2">Curated gift hampers, beauty &amp; essentials delivered across Nepal.</p>
        <p class="small mb-2">
          <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener" class="text-white-50 text-decoration-none">
            Trunk E-Commerce Platform · Developed &amp; Managed by <span class="text-white fw-semibold">NextGen Innovations</span> <i class="bi bi-box-arrow-up-right ms-1" style="font-size:.72rem;"></i>
          </a>
        </p>
        <?php $footerSocials = function_exists('social_links') ? social_links() : []; ?>
        <?php if ($footerSocials): ?>
          <div class="d-flex flex-wrap gap-2 mt-2">
            <?php foreach ($footerSocials as $soc): ?>
              <a href="<?= e($soc['url']) ?>" target="_blank" rel="noopener" aria-label="<?= e($soc['label']) ?>" title="<?= e($soc['label']) ?>"
                 class="btn btn-sm btn-outline-light rounded-circle d-inline-grid" style="width:34px;height:34px;place-items:center;border-color:rgba(255,255,255,.25);">
                <i class="bi <?= e($soc['icon']) ?>"></i>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="col-6 col-lg-2">
        <h6 class="text-white fw-bold mb-3">Shop</h6>
        <ul class="list-unstyled small d-grid gap-2">
          <li><a href="<?= e($base) ?>shop.php">All Products</a></li>
          <li><a href="<?= e($base) ?>shop.php?category=gifts-crafts-handmade">Gifts &amp; Handmade</a></li>
          <li><a href="<?= e($base) ?>shop.php?category=beauty-personal-care">Beauty &amp; Care</a></li>
          <li><a href="<?= e($base) ?>track.php">Track Order</a></li>
          <li><a href="<?= e($base) ?>cart.php">Shopping Bag</a></li>
          <li><a href="<?= e($base) ?>download-app.php"><i class="bi bi-android2 me-1"></i>Download Android App</a></li>
        </ul>
      </div>

      <div class="col-6 col-lg-3">
        <h6 class="text-white fw-bold mb-3">Policies (Act 2081)</h6>
        <ul class="list-unstyled small d-grid gap-2">
          <li><a href="<?= e($base) ?>legal/index.php">Legal Hub</a></li>
          <li><a href="<?= e($base) ?>legal/about.php">About Trunk</a></li>
          <li><a href="<?= e($base) ?>legal/terms.php">Terms &amp; Conditions</a></li>
          <li><a href="<?= e($base) ?>legal/privacy.php">Privacy Policy</a></li>
          <li><a href="<?= e($base) ?>legal/cookies.php">Cookie Policy</a></li>
          <li><a href="<?= e($base) ?>legal/seller-agreement.php">Seller Agreement</a></li>
          <li><a href="<?= e($base) ?>legal/returns.php">Return &amp; Refund Policy</a></li>
          <li><a href="<?= e($base) ?>legal/shipping.php">Shipping Policy</a></li>
          <li><a href="<?= e($base) ?>unsubscribe.php">Unsubscribe Emails</a></li>
          <li><a href="<?= e($base) ?>customer-account.php#privacy">Delete Account / Data</a></li>
          <li><a href="<?= e($base) ?>seller/onboarding.php">Become a Seller (KYC)</a></li>
        </ul>
      </div>

      <div class="col-lg-3">
        <h6 class="text-white fw-bold mb-3">Support &amp; Grievance</h6>
        <p class="small mb-3">15-day written resolution SLA under Nepal's Electronic Commerce Act, 2081.</p>
        <div class="d-flex flex-wrap gap-2">
          <a href="<?= e($base) ?>contact.php" class="btn btn-trunk btn-sm"><i class="bi bi-chat-dots me-1"></i>Contact / Complaint</a>
          <a href="<?= e($base) ?>contact.php" class="btn btn-outline-light btn-sm rounded-pill"><i class="bi bi-flag me-1"></i>Report an issue</a>
        </div>
      </div>
    </div>

    <hr class="border-secondary border-opacity-25 my-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center small text-secondary gap-2">
      <span>
        &copy; <?= date('Y') ?> Trunk. Made in Nepal.
        <?php if ($isAdminArea): ?>
          &middot; <span class="text-white-50">Trunk Admin — Made in Nepal &middot; NextGen Innovations</span>
        <?php endif; ?>
      </span>
      <span>
        <i class="bi bi-qr-code me-1"></i>No Hidden Fees &middot;
        <i class="bi bi-shield-check me-1"></i>Act 2081 Compliant &middot;
        <button type="button" class="btn btn-link btn-sm p-0 text-secondary text-decoration-none align-baseline" data-bs-toggle="modal" data-bs-target="#trunkConsentModal">Cookie Settings</button> &middot;
        <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener" class="text-secondary text-decoration-none">NextGen Innovations</a>
      </span>
    </div>
  </div>
</footer>

<?php if (!$isAdminArea): ?>
<div id="trunkConsentBanner" class="trunk-consent-banner d-none" role="dialog" aria-label="Cookie and Privacy Consent">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div class="small" style="max-width:640px;">
      <strong>Your Privacy Matters (Made in Nepal 🇳🇵):</strong> We only use essential cookies for your bag, security, and language. Optional preferences are off by default.
      <a href="<?= e($base) ?>legal/cookies.php" class="text-success fw-semibold">Cookie Policy</a>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <button type="button" class="btn btn-trunk-outline btn-sm" id="consentEssentialBtn">Essential Only</button>
      <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill" data-bs-toggle="modal" data-bs-target="#trunkConsentModal">Preferences</button>
      <button type="button" class="btn btn-trunk btn-sm" id="consentAcceptAllBtn">Accept All</button>
    </div>
  </div>
</div>

<div class="modal fade" id="trunkConsentModal" tabindex="-1" aria-labelledby="consentModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="consentModalLabel">Cookie &amp; Privacy Preferences</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body d-grid gap-3">
        <div class="p-3 rounded-3 border bg-light">
          <div class="d-flex justify-content-between align-items-center">
            <strong class="small">Essential Cookies (Always Active)</strong>
            <span class="badge bg-success-subtle text-success">Required</span>
          </div>
          <div class="small text-muted mt-1">Session security, CSRF protection, shopping bag, and your consent choice.</div>
        </div>
        <div class="p-3 rounded-3 border">
          <div class="form-check form-switch m-0">
            <input class="form-check-input" type="checkbox" id="consentPrefSwitch" data-ui="squash">
            <label class="form-check-label small fw-bold" for="consentPrefSwitch">Optional UI &amp; Seasonal Preferences</label>
          </div>
          <div class="small text-muted mt-1">Remembers seasonal visual preferences and recently used shop filters. No ad tracking.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-trunk-outline btn-sm" id="consentModalEssential">Essential Only</button>
        <button type="button" class="btn btn-trunk btn-sm" id="consentModalSave">Save Preferences</button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if (!$isAdminArea): ?>
<?php $waChannels = function_exists('whatsapp_channels') ? whatsapp_channels() : []; ?>
<?php if (count($waChannels) > 1): ?>
  <div class="dropup" style="position:fixed;right:18px;bottom:18px;z-index:1035;">
    <button type="button" class="wa-float position-static border-0 dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Chat on WhatsApp">
      <i class="bi bi-whatsapp fs-5"></i>
      <span>WhatsApp Support</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-4 p-2 mb-2" style="min-width:250px;">
      <li class="dropdown-header small fw-bold text-uppercase" style="color:var(--trunk-emerald);">Choose Department</li>
      <?php foreach ($waChannels as $ch): ?>
        <li>
          <a class="dropdown-item small rounded-3 py-2" href="<?= e(whatsapp_url($ch['msg'], $ch['num'])) ?>" target="_blank" rel="noopener">
            <i class="bi <?= e($ch['icon']) ?> me-2 text-success"></i><?= e($ch['label']) ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php else: ?>
  <a href="<?= e(whatsapp_url('Hi TRUNK! I need help with an order or gift hamper.')) ?>" target="_blank" rel="noopener" class="wa-float" aria-label="Chat on WhatsApp">
    <i class="bi bi-whatsapp fs-5"></i>
    <span>Chat on WhatsApp</span>
  </a>
<?php endif; ?>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e($base) ?>assets/js/main.js"></script>
<?php if ($seasonalEffect): ?>
<script src="<?= e($base) ?>assets/js/seasonal.js?v=3" data-config="<?= e((string) json_encode($seasonalEffect)) ?>" defer></script>
<?php endif; ?>

<?php
$curPageScript = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$isSellerScript = strpos((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/seller/') !== false;
if (!$isAdminArea && !$isSellerScript && !empty($_SESSION['customer_id']) && in_array($curPageScript, ['customer-account.php', 'track.php'], true)) {
    $rvCid = (int) $_SESSION['customer_id'];
    if ($rvCid > 0) {
        require_once __DIR__ . '/review_helpers.php';
        $pendingDeliveredReviews = get_pending_delivered_review_items(db(), $rvCid, 6);
        if ($pendingDeliveredReviews):
            $rvCustStmt = db()->prepare('SELECT full_name, email FROM customers WHERE customer_id = ? LIMIT 1');
            $rvCustStmt->execute([$rvCid]);
            $rvCust = $rvCustStmt->fetch(PDO::FETCH_ASSOC) ?: [];
?>
<!-- Delivered Order Review Floating Pill + Popup -->
<button type="button"
        id="drvFloatingTrigger"
        class="btn btn-warning text-dark fw-bold btn-sm rounded-pill shadow-lg px-3 py-2 d-inline-flex align-items-center gap-2"
        style="position:fixed;left:18px;bottom:18px;z-index:1035;"
        onclick="window.openDeliveredReviewModal && window.openDeliveredReviewModal()">
  <i class="bi bi-star-fill"></i>
  <span>Rate Delivered Order (<?= count($pendingDeliveredReviews) ?>)</span>
</button>

<div class="modal fade" id="deliveredReviewModal" tabindex="-1" aria-labelledby="deliveredReviewModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
      <div class="modal-header border-0 text-white" style="background:linear-gradient(135deg,var(--trunk-blue),var(--trunk-emerald));">
        <div>
          <div class="small text-uppercase fw-bold opacity-75" style="letter-spacing:.08em;">Order Delivered!</div>
          <h5 class="modal-title fw-bold mb-0" id="deliveredReviewModalLabel">Rate &amp; Review Your Product</h5>
        </div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close" id="drvCloseBtn"></button>
      </div>
      <div class="modal-body p-4">
        <div id="drvAlert" class="alert d-none small rounded-3 py-2 mb-3"></div>
        <form id="deliveredReviewForm" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="order_id" id="drvOrderId" value="<?= (int) $pendingDeliveredReviews[0]['order_id'] ?>">
          <input type="hidden" name="product_id" id="drvProductId" value="<?= (int) $pendingDeliveredReviews[0]['product_id'] ?>">
          <input type="hidden" name="rating" id="drvRatingInput" value="5">

          <?php if (count($pendingDeliveredReviews) > 1): ?>
            <div class="mb-3">
              <label class="form-label small fw-semibold mb-1">Delivered Product to Review</label>
              <select id="drvItemSelect" class="form-select form-select-sm rounded-3">
                <?php foreach ($pendingDeliveredReviews as $idx => $pdi): ?>
                  <option value="<?= $idx ?>"><?= e($pdi['product_name']) ?> (<?= e($pdi['order_number']) ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>

          <div class="d-flex align-items-center gap-3 p-2 rounded-3 border bg-light mb-3">
            <img id="drvProductThumb" src="<?= e($pendingDeliveredReviews[0]['thumb']) ?>" alt="" class="rounded-3 border bg-white" style="width:54px;height:54px;object-fit:cover;">
            <div class="min-w-0">
              <div id="drvOrderBadge" class="small fw-bold" style="color:var(--trunk-emerald);">
                <i class="bi bi-patch-check-fill me-1"></i>Delivered · <?= e($pendingDeliveredReviews[0]['order_number']) ?>
              </div>
              <div id="drvProductName" class="fw-bold small text-truncate"><?= e($pendingDeliveredReviews[0]['product_name']) ?></div>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold d-block mb-1">Your Rating *</label>
            <div id="drvStarPicker" class="d-flex align-items-center gap-1">
              <?php for ($s = 1; $s <= 5; $s++): ?>
                <button type="button" class="btn btn-link p-0 text-decoration-none fs-3 lh-1 drv-star-btn text-warning" data-val="<?= $s ?>" aria-label="<?= $s ?> stars">&#9733;</button>
              <?php endfor; ?>
              <span class="small text-muted ms-2 fw-semibold" id="drvRatingLabel">5 / 5 Excellent</span>
            </div>
          </div>

          <div class="row g-2 mb-2">
            <div class="col-6">
              <input type="text" name="customer_name" value="<?= e((string) ($rvCust['full_name'] ?? '')) ?>" placeholder="Your Name *" class="form-control form-control-sm rounded-3" required>
            </div>
            <div class="col-6">
              <input type="email" name="customer_email" value="<?= e((string) ($rvCust['email'] ?? '')) ?>" placeholder="Email (optional)" class="form-control form-control-sm rounded-3">
            </div>
          </div>

          <div class="mb-2">
            <input type="text" name="title" placeholder="Headline (e.g. Loved the quality!)" class="form-control form-control-sm rounded-3">
          </div>
          <div class="mb-2">
            <textarea name="review" rows="3" placeholder="Tell other buyers about quality, look, and delivery..." class="form-control form-control-sm rounded-3" required></textarea>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold mb-1"><i class="bi bi-camera me-1"></i>Upload Product Photos (optional, max 4)</label>
            <input type="file" name="review_images[]" id="drvPhotoInput" accept="image/jpeg,image/png,image/webp" multiple class="form-control form-control-sm rounded-3">
            <div id="drvPhotoPreview" class="d-flex flex-wrap gap-2 mt-2"></div>
          </div>

          <div class="d-flex justify-content-between align-items-center gap-2 pt-1">
            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" id="drvLaterBtn">Remind Me Later</button>
            <button type="submit" class="btn btn-trunk btn-sm rounded-pill px-4" id="drvSubmitBtn">Submit Review &amp; Photos</button>
          </div>
        </form>
        <div id="drvSuccessBox" class="d-none text-center py-3">
          <i class="bi bi-check-circle-fill text-success fs-1 d-block mb-2"></i>
          <h6 class="fw-bold mb-1" id="drvSuccessMsg">Review published!</h6>
          <p class="small text-muted mb-3">Thank you for helping shoppers across Nepal.</p>
          <div class="d-flex justify-content-center gap-2">
            <a href="#" id="drvViewProductLink" class="btn btn-trunk btn-sm rounded-pill px-3">View on Product Page &rarr;</a>
            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Close</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  const items = <?= json_encode($pendingDeliveredReviews, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  const modalEl = document.getElementById('deliveredReviewModal');
  if (!modalEl || !items.length) return;

  const form = document.getElementById('deliveredReviewForm');
  const alertEl = document.getElementById('drvAlert');
  const successBox = document.getElementById('drvSuccessBox');
  const viewLink = document.getElementById('drvViewProductLink');
  const successMsg = document.getElementById('drvSuccessMsg');
  const starBtns = modalEl.querySelectorAll('.drv-star-btn');
  const ratingInp = document.getElementById('drvRatingInput');
  const ratingLbl = document.getElementById('drvRatingLabel');
  const labels = {1: '1 / 5 Poor', 2: '2 / 5 Fair', 3: '3 / 5 Average', 4: '4 / 5 Good', 5: '5 / 5 Excellent'};

  const setStars = (val) => {
    ratingInp.value = String(val);
    ratingLbl.textContent = labels[val] || (val + ' / 5');
    starBtns.forEach(b => {
      const active = Number(b.dataset.val) <= val;
      b.classList.toggle('text-warning', active);
      b.classList.toggle('text-secondary', !active);
      b.classList.toggle('opacity-50', !active);
    });
  };
  starBtns.forEach(b => b.addEventListener('click', () => setStars(Number(b.dataset.val || 5))));

  const applyItem = (item) => {
    if (!item) return;
    document.getElementById('drvOrderId').value = String(item.order_id);
    document.getElementById('drvProductId').value = String(item.product_id);
    document.getElementById('drvProductThumb').src = item.thumb || 'assets/images/banner.png';
    document.getElementById('drvOrderBadge').innerHTML = '<i class="bi bi-patch-check-fill me-1"></i>Delivered · ' + (item.order_number || '');
    document.getElementById('drvProductName').textContent = item.product_name || '';
  };

  document.getElementById('drvItemSelect')?.addEventListener('change', (e) => {
    applyItem(items[Number(e.target.value)] || items[0]);
  });

  const photoInp = document.getElementById('drvPhotoInput');
  const photoPrev = document.getElementById('drvPhotoPreview');
  photoInp?.addEventListener('change', () => {
    if (!photoPrev) return;
    photoPrev.innerHTML = '';
    Array.from(photoInp.files || []).slice(0, 4).forEach(file => {
      const img = document.createElement('img');
      img.className = 'rounded-3 border';
      img.style.cssText = 'width:52px;height:52px;object-fit:cover;';
      const reader = new FileReader();
      reader.onload = ev => { img.src = ev.target.result; };
      reader.readAsDataURL(file);
      photoPrev.appendChild(img);
    });
  });

  window.openDeliveredReviewModal = (customItem) => {
    if (customItem) applyItem(customItem);
    form.classList.remove('d-none');
    successBox.classList.add('d-none');
    alertEl.classList.add('d-none');
    setStars(5);
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  };

  const snoozeKey = 'trunk_review_snooze_' + items[0].order_id + '_' + items[0].product_id;
  const snoozeUntil = Number(localStorage.getItem(snoozeKey) || '0');
  const snooze = () => localStorage.setItem(snoozeKey, String(Date.now() + 12 * 3600 * 1000));

  document.getElementById('drvLaterBtn')?.addEventListener('click', () => {
    snooze();
    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
  });
  document.getElementById('drvCloseBtn')?.addEventListener('click', snooze);

  form?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('drvSubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Submitting...';
    alertEl.classList.add('d-none');
    try {
      const res = await fetch('<?= e($base) ?>api/review-submit.php', {
        method: 'POST',
        body: new FormData(form),
      });
      const data = await res.json();
      if (!res.ok || !data.ok) {
        throw new Error(data.error || 'Could not submit review.');
      }
      form.classList.add('d-none');
      successBox.classList.remove('d-none');
      successMsg.textContent = data.message || 'Thank you for your review!';
      viewLink.href = data.product_url || '#';
      localStorage.removeItem(snoozeKey);
    } catch (err) {
      alertEl.className = 'alert alert-danger small rounded-3 py-2 mb-3';
      alertEl.textContent = err.message;
      alertEl.classList.remove('d-none');
    } finally {
      btn.disabled = false;
      btn.textContent = 'Submit Review & Photos';
    }
  });

  if (Date.now() > snoozeUntil) {
    setTimeout(() => {
      if (!document.querySelector('.modal.show')) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
      }
    }, 900);
  }
})();
</script>
<?php
        endif;
    }
}
?>
<!-- Global Web Loader & Anti-Double-Click Protection -->
<div id="trunkTopBar" style="position:fixed;top:0;left:0;height:3px;width:0;background:linear-gradient(90deg,#0F766E,#10B981);z-index:99999;transition:width .25s ease;display:none;"></div>
<div id="trunkGlobalLoader" style="position:fixed;inset:0;background:rgba(15,61,94,0.28);backdrop-filter:blur(2px);z-index:99998;display:none;align-items:center;justify-content:center;">
  <div class="bg-white rounded-4 px-4 py-3 shadow-lg d-flex align-items-center gap-3 border">
    <div class="spinner-border text-success" role="status" style="width:1.6rem;height:1.6rem;">
      <span class="visually-hidden">Loading...</span>
    </div>
    <div class="small fw-semibold text-dark" id="trunkLoaderText">Processing, please wait...</div>
  </div>
</div>
<script>
(function(){
  var overlay = document.getElementById('trunkGlobalLoader');
  var topBar = document.getElementById('trunkTopBar');
  var txt = document.getElementById('trunkLoaderText');

  function showOverlay(msg) {
    if (txt && msg) txt.textContent = msg;
    if (overlay) overlay.style.display = 'flex';
  }
  function showTopBar() {
    if (!topBar) return;
    topBar.style.display = 'block';
    topBar.style.width = '35%';
    setTimeout(function(){ if (topBar.style.display === 'block') topBar.style.width = '78%'; }, 250);
  }

  document.addEventListener('submit', function(e) {
    var form = e.target;
    if (!form || form.hasAttribute('data-no-loader')) return;
    if (form.id === 'trunkReviewSubmitForm') return;
    if (e.defaultPrevented) return;
    var btns = form.querySelectorAll('button[type="submit"], input[type="submit"]');
    btns.forEach(function(b) {
      b.dataset.origDisabled = b.disabled ? '1' : '0';
      setTimeout(function(){ b.disabled = true; }, 10);
    });
    showOverlay('Processing, please wait...');
  });

  document.addEventListener('click', function(e) {
    var a = e.target.closest ? e.target.closest('a[href]') : null;
    if (!a) return;
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var href = a.getAttribute('href') || '';
    if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) return;
    if (a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-bs-toggle')) return;
    showTopBar();
  });

  window.addEventListener('pageshow', function() {
    if (overlay) overlay.style.display = 'none';
    if (topBar) { topBar.style.display = 'none'; topBar.style.width = '0'; }
    document.querySelectorAll('button[data-orig-disabled="0"], input[data-orig-disabled="0"]').forEach(function(b) {
      b.disabled = false;
    });
  });
})();
</script>
</body>
</html>
