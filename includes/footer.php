<?php
declare(strict_types=1);
$base = base_prefix();
$isAdminArea = $base !== '';
$seasonalMode = setting('seasonal_mode', 'none');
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
        </div>
        <p class="small mb-2"><?= e(app_config('company')) ?><br><?= e(app_config('address')) ?></p>
        <p class="small text-secondary mb-0">Curated gift hampers, beauty &amp; accessories delivered across Nepal.</p>
      </div>

      <div class="col-6 col-lg-2">
        <h6 class="text-white fw-bold mb-3">Shop</h6>
        <ul class="list-unstyled small d-grid gap-2">
          <li><a href="<?= e($base) ?>shop.php">All Products</a></li>
          <li><a href="<?= e($base) ?>shop.php?category=hampers">Gift Hampers</a></li>
          <li><a href="<?= e($base) ?>shop.php?category=beauty">Beauty</a></li>
          <li><a href="<?= e($base) ?>track.php">Track Order</a></li>
          <li><a href="<?= e($base) ?>cart.php">Shopping Bag</a></li>
        </ul>
      </div>

      <div class="col-6 col-lg-3">
        <h6 class="text-white fw-bold mb-3">Policies (Act 2081)</h6>
        <ul class="list-unstyled small d-grid gap-2">
          <li><a href="<?= e($base) ?>legal/index.php">Legal Hub</a></li>
          <li><a href="<?= e($base) ?>legal/terms.php">Terms &amp; Conditions</a></li>
          <li><a href="<?= e($base) ?>legal/privacy.php">Privacy Policy</a></li>
          <li><a href="<?= e($base) ?>legal/seller-agreement.php">Seller Agreement</a></li>
          <li><a href="<?= e($base) ?>legal/returns.php">Return &amp; Refund Policy</a></li>
          <li><a href="<?= e($base) ?>legal/shipping.php">Shipping Policy</a></li>
          <li><a href="<?= e($base) ?>seller/onboarding.php">Become a Seller (KYC)</a></li>
        </ul>
      </div>

      <div class="col-lg-3">
        <h6 class="text-white fw-bold mb-3">Support &amp; Grievance</h6>
        <p class="small mb-3">15-day written resolution SLA under Nepal's Electronic Commerce Act, 2081.</p>
        <a href="<?= e($base) ?>contact.php" class="btn btn-trunk btn-sm"><i class="bi bi-chat-dots me-1"></i>Contact / Complaint</a>
      </div>
    </div>

    <hr class="border-secondary border-opacity-25 my-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center small text-secondary gap-2">
      <span>&copy; <?= date('Y') ?> <?= e(app_config('company')) ?>. All rights reserved.</span>
      <span><i class="bi bi-qr-code me-1"></i>Pay First Verified &middot; <i class="bi bi-shield-check me-1"></i>Act 2081 Compliant</span>
    </div>
  </div>
</footer>

<?php if (!$isAdminArea): ?>
<a href="<?= e(whatsapp_url('Hi TRUNK! I need help with an order or gift hamper.')) ?>" target="_blank" rel="noopener" class="wa-float" aria-label="Chat on WhatsApp">
  <i class="bi bi-whatsapp fs-5"></i>
  <span>Chat on WhatsApp</span>
</a>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e($base) ?>assets/js/main.js"></script>
<script src="<?= e($base) ?>assets/js/seasonal.js" data-mode="<?= e($seasonalMode) ?>" defer></script>
</body>
</html>
