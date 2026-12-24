<?php
declare(strict_types=1);
$pageTitle = 'Shipping Policy — TRUNK';
require __DIR__ . '/../includes/header.php';
?>
<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:900px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <h1 class="h2 fw-bold mb-1">Shipping &amp; Delivery Policy</h1>
      <p class="small text-muted mb-4">Last updated: <?= date('F d, Y') ?></p>
      <div class="text-secondary small" style="line-height:1.75;">
        <h2 class="h6 fw-bold text-dark">1. Delivery Zones &amp; Timelines</h2>
        <p><strong>Kathmandu Valley:</strong> 1–5 business days (same-day/next-day via Pathao where available).<br><strong>Outside Valley (Nationwide):</strong> 3–7 business days via NCM Courier.</p>
        <h2 class="h6 fw-bold text-dark">2. Shipping Charges</h2>
        <p>Free delivery inside Kathmandu Valley on orders of NPR 2,000 and above; otherwise NPR 120 (Valley) and NPR 250 (Outside Valley).</p>
        <h2 class="h6 fw-bold text-dark">3. Tracking &amp; Dispatch Rule</h2>
        <p>Pay First orders are dispatched only after payment verification. Once dispatched, courier name, tracking ID, and live tracking link appear on <a href="../track.php">Track Order</a>.</p>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
