<?php
declare(strict_types=1);
$pageTitle = 'Seller Agreement — TRUNK';
require __DIR__ . '/../includes/header.php';
?>
<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:900px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="badge rounded-pill" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);">SELLER AGREEMENT v1.0</span>
        <button onclick="window.print()" class="btn btn-trunk-outline btn-sm d-print-none"><i class="bi bi-printer me-1"></i>Print</button>
      </div>
      <h1 class="h2 fw-bold mb-1">TRUNK Seller Agreement</h1>
      <p class="small text-muted mb-4">Last updated: <?= date('F d, Y') ?> · Made in Nepal 🇳🇵 · Developed &amp; Managed by <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener">NextGen Innovations</a></p>
      <div class="text-secondary small" style="line-height:1.75;">
        <h2 class="h6 fw-bold text-dark">1. Eligibility &amp; Nepal Law KYC</h2>
        <p>Sellers must be Nepali citizens or legally registered businesses in Nepal and submit valid PAN, Citizenship (or Company Registration &amp; VAT where turnover exceeds NPR 50 Lakh/year), address proof, and verified bank account details under the Inland Revenue Act, 2074.</p>
        <h2 class="h6 fw-bold text-dark">2. Strict Category Assignment &amp; Product Approval</h2>
        <p>Sellers may only list products within admin-assigned categories and retail/wholesale limits. All new products undergo admin approval before appearing on the storefront.</p>
        <h2 class="h6 fw-bold text-dark">3. Commissions &amp; Manual Settlements</h2>
        <p>Category-wise platform commissions (8%–12%) apply on delivered orders. TRUNK settles net earnings manually via verified Bank Transfer, Cheque, ConnectIPS, eSewa, or Khalti with uploaded proof. Sellers can confirm receipt or raise a dispute in the Seller Portal.</p>
        <h2 class="h6 fw-bold text-dark">4. Prohibited Items, Termination &amp; Governing Law</h2>
        <p>Counterfeit goods, illegal items, weapons, and expired cosmetics are strictly prohibited and result in immediate account suspension and legal reporting. This agreement is governed by the laws of Nepal.</p>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
