<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/delivery_helpers.php';
$freeThr = number_format(global_free_delivery_threshold(), 0);
$pageTitle = 'Shipping Policy — TRUNK';
require __DIR__ . '/../includes/header.php';
?>
<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <h1 class="h2 fw-bold mb-1">Shipping &amp; Delivery Policy</h1>
      <p class="small text-muted mb-4">Last updated: <?= date('F d, Y') ?></p>
      <div class="text-secondary small" style="line-height:1.75;">
        <h2 class="h6 fw-bold text-dark">1. Serviceable Locations</h2>
        <p>We currently deliver to selected serviceable areas in Nepal configured by TRUNK Admin. You can check exact delivery availability and charges at checkout by selecting your Province, District, and Municipality.</p>
        <h2 class="h6 fw-bold text-dark">2. Delivery Charges &amp; Free Delivery (NPR <?= e($freeThr) ?>+)</h2>
        <p>Orders of <strong>NPR <?= e($freeThr) ?> and above</strong> qualify for free delivery in eligible locations (unless a specific area rule or schedule applies). For orders below NPR <?= e($freeThr) ?>, delivery charges are calculated automatically based on your delivery location.</p>
        <h2 class="h6 fw-bold text-dark">3. Tracking &amp; Dispatch Rule</h2>
        <p>Pay First orders are processed once payment verification is complete. Dispatch details and tracking updates appear directly on <a href="../track.php">Track Order</a>.</p>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
