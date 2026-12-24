<?php
declare(strict_types=1);
$pageTitle = 'Legal & Compliance Hub — TRUNK';
require __DIR__ . '/../includes/header.php';
?>
<section class="py-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:960px;">
    <h1 class="h2 fw-bold mb-2">TRUNK <span class="text-trunk-gradient">Legal &amp; Compliance Hub</span></h1>
    <p class="text-muted small mb-4">Operated by <?= e(app_config('company')) ?>, <?= e(app_config('address')) ?> · Last updated: <?= date('F d, Y') ?></p>
    <div class="row g-3">
      <?php
        $docs = [
            ['terms.php', 'Terms & Conditions', 'Platform usage, pricing, payments, orders, and governing law of Nepal.'],
            ['privacy.php', 'Privacy Policy', 'Data collection, OTP/KYC retention, cookies, and user rights.'],
            ['seller-agreement.php', 'Seller Agreement', 'KYC compliance, strict categories, commissions, and manual settlements.'],
            ['returns.php', 'Return & Refund Policy', '7-day return window, hygiene exclusions, and refund timelines.'],
            ['shipping.php', 'Shipping Policy', 'Kathmandu Valley & nationwide delivery timelines, charges, and tracking.'],
        ];
        foreach ($docs as [$file, $title, $desc]):
      ?>
        <div class="col-md-6">
          <a href="<?= e($file) ?>" class="card h-100 border rounded-4 p-4 text-decoration-none shadow-sm">
            <h2 class="h5 fw-bold text-dark mb-1"><?= e($title) ?></h2>
            <p class="small text-muted mb-0"><?= e($desc) ?></p>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
