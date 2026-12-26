<?php
declare(strict_types=1);
$pageTitle = 'Terms & Conditions — TRUNK';
require __DIR__ . '/../includes/header.php';
?>
<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:900px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="badge rounded-pill" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);">LEGAL</span>
        <button onclick="window.print()" class="btn btn-trunk-outline btn-sm d-print-none"><i class="bi bi-printer me-1"></i>Print</button>
      </div>
      <h1 class="h2 fw-bold mb-1">Terms &amp; Conditions</h1>
      <p class="small text-muted mb-4">Last updated: <?= date('F d, Y') ?> · <?= e(app_config('company')) ?> · Made in Nepal 🇳🇵 · Developed &amp; Managed by <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener">NextGen Innovations</a></p>

      <div class="mb-4 p-3 rounded-3 bg-light small d-print-none">
        <strong>Contents:</strong>
        <a href="#acceptance" class="ms-2">1. Acceptance</a> ·
        <a href="#accounts" class="ms-1">2. Accounts</a> ·
        <a href="#pricing" class="ms-1">3. Pricing &amp; Payments</a> ·
        <a href="#delivery" class="ms-1">4. Delivery &amp; Returns</a> ·
        <a href="#sellers" class="ms-1">5. Sellers &amp; Liability</a> ·
        <a href="#law" class="ms-1">6. Governing Law</a>
      </div>

      <div class="text-secondary small" style="line-height:1.75;">
        <h2 id="acceptance" class="h6 fw-bold text-dark">1. Acceptance of Terms</h2>
        <p>By accessing or placing an order on TRUNK (Made in Nepal), a project by <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener">NextGen Innovations</a> operated by <?= e(app_config('company')) ?> (<?= e(app_config('address')) ?>), you agree to these Terms &amp; Conditions in accordance with Nepal's Electronic Transactions Act, 2063 and Electronic Commerce Act, 2081.</p>

        <h2 id="accounts" class="h6 fw-bold text-dark">2. Customer &amp; Seller Accounts</h2>
        <p>Customers may order as guests or create a verified account via email OTP. Each mobile number may be registered once. Sellers must complete Nepal-law KYC verification before listing products.</p>

        <h2 id="pricing" class="h6 fw-bold text-dark">3. Pricing, Offers &amp; Payments</h2>
        <p>All prices are in Nepalese Rupees (NPR). Campaign deals, offer prices, and wholesale tier pricing are computed server-side. Pay First orders (QR, eSewa, Khalti, ConnectIPS, Bank Transfer) are never packed or dispatched until payment proof is verified.</p>

        <h2 id="delivery" class="h6 fw-bold text-dark">4. Delivery &amp; Returns</h2>
        <p>Kathmandu Valley deliveries take 1–5 business days (via Pathao); nationwide deliveries take 3–7 business days (via NCM). Damaged or misdescribed items may be claimed within 7 days of delivery.</p>

        <h2 id="sellers" class="h6 fw-bold text-dark">5. Seller Obligations, Commissions &amp; Liability</h2>
        <p>Sellers are responsible for product authenticity, stock accuracy, and timely dispatch. Platform commissions apply per category and settlements are processed manually with proof upload. TRUNK's liability is limited to the order value.</p>

        <h2 id="vouchers" class="h6 fw-bold text-dark">6. Vouchers, Promo Codes &amp; Loyalty Points</h2>
        <ul>
          <li><strong>Voucher Collection &amp; Eligibility:</strong> Customers must collect a voucher in the app before applying it at checkout. Vouchers only apply to participating seller products and are subject to minimum spend, date windows, payment-mode rules (e.g., Prepayment Only / COD Only), and customer eligibility (e.g., First Order or Daily Streak).</li>
          <li><strong>Single Use &amp; Non-Transferable:</strong> Each voucher is limited to one redemption per customer unless stated otherwise and cannot be exchanged for cash.</li>
          <li><strong>Daily Login Streak &amp; Points:</strong> First-time verified login grants 1,000 welcome points; daily check-ins earn 100 base points with a 2&times; consecutive streak multiplier (capped daily). Points convert at <strong>1,000 points = NPR 1</strong> and can only be redeemed on eligible targeted products.</li>
          <li><strong>Abuse &amp; Cancellation:</strong> TRUNK reserves the right to cancel orders or revoke points/vouchers in case of duplicate accounts, fraudulent check-ins, or abuse.</li>
        </ul>

        <h2 id="law" class="h6 fw-bold text-dark">7. Governing Law &amp; Contact</h2>
        <p>These terms are governed by the laws of Nepal, with exclusive jurisdiction in the courts of Nepal. For disputes or grievances (15-day SLA), contact us via <a href="contact.php">Contact &amp; Grievance</a>.</p>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
