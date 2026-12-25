<?php
declare(strict_types=1);
$pageTitle = 'Cookie Policy — TRUNK';
require __DIR__ . '/../includes/header.php';
?>
<section class="py-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:860px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <div class="small fw-bold text-uppercase mb-1" style="color:var(--trunk-emerald);letter-spacing:.1em;">Legal &amp; Privacy</div>
      <h1 class="h2 fw-bold mb-2">Cookie &amp; Consent Policy</h1>
      <p class="small text-muted mb-4">Last updated: <?= date('F d, Y') ?> · <?= e(app_config('company')) ?> · Made in Nepal 🇳🇵 · Developed &amp; Managed by <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener">NextGen Innovations</a></p>

      <h2 class="h5 fw-bold mt-4">1. What Cookies We Use (Minimal Data Only)</h2>
      <p class="small text-muted">We collect only the data strictly necessary to operate your shopping bag, checkout, order tracking, and security.</p>
      <ul class="small text-muted d-grid gap-2">
        <li><strong>Essential Cookies (Always Active):</strong> Session cookie (`trunk_sid`), CSRF security tokens, language preference (`EN`/`NE`), and consent choice (`trunk_consent`).</li>
        <li><strong>Preference Cookies (Optional):</strong> Remembers UI preferences such as seasonal visual effects or recently viewed filters.</li>
        <li><strong>No Invasive Ad Trackers:</strong> TRUNK does not sell your personal data or run third-party behavioral ad trackers.</li>
      </ul>

      <h2 class="h5 fw-bold mt-4">2. Third-Party Auth &amp; Services</h2>
      <p class="small text-muted">If you choose optional third-party sign-in or push notifications (Google Sign-In / Firebase Cloud Messaging), only your verified identifier and notification token are stored to deliver account access and order updates.</p>

      <h2 class="h5 fw-bold mt-4">3. Manage or Withdraw Consent Anytime</h2>
      <p class="small text-muted mb-3">You can change your cookie preferences at any time with zero dark patterns — "Essential Only" and "Accept All" are always equally accessible.</p>
      <button type="button" class="btn btn-trunk btn-sm" data-bs-toggle="modal" data-bs-target="#trunkConsentModal">
        <i class="bi bi-sliders me-1"></i>Manage Cookie Preferences
      </button>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
