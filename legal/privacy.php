<?php
declare(strict_types=1);
$pageTitle = 'Privacy Policy — TRUNK';
require __DIR__ . '/../includes/header.php';
?>
<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:900px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="badge rounded-pill" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);">PRIVACY</span>
        <button onclick="window.print()" class="btn btn-trunk-outline btn-sm d-print-none"><i class="bi bi-printer me-1"></i>Print</button>
      </div>
      <h1 class="h2 fw-bold mb-1">Privacy Policy</h1>
      <p class="small text-muted mb-4">Last updated: <?= date('F d, Y') ?> · Made in Nepal 🇳🇵 · Developed &amp; Managed by <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener">NextGen Innovations</a></p>
      <div class="text-secondary small" style="line-height:1.75;">
        <h2 class="h6 fw-bold text-dark">1. Information We Collect</h2>
        <p>We collect your name, phone number, email address, delivery address (province, district, municipality, ward, landmark), payment proof references, and—for sellers—KYC documents (PAN, Citizenship, Company Registration, VAT, Bank details).</p>
        <h2 class="h6 fw-bold text-dark">2. How We Use &amp; Share Data</h2>
        <p>Your information is used strictly for order fulfillment, OTP verification, courier dispatch (Pathao/NCM), KYC compliance, and seller settlements. We do not sell personal data.</p>
        <h2 class="h6 fw-bold text-dark">3. Retention &amp; Security</h2>
        <p>Order records are retained for 5 years and seller KYC/tax records for 7 years as required by Nepal law. Passwords and OTPs are cryptographically hashed, and uploaded proofs are protected from script execution.</p>
        <h2 class="h6 fw-bold text-dark">4. Governing Law &amp; Your Rights</h2>
        <p>This Privacy Policy is governed by the laws of Nepal, including the Privacy Act, 2075 and Electronic Commerce Act, 2081. You may request access, correction, or deletion/anonymization of your personal data via <a href="contact.php">Contact &amp; Grievance</a>.</p>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
