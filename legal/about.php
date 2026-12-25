<?php
declare(strict_types=1);
$pageTitle = 'About TRUNK — Made in Nepal';
require __DIR__ . '/../includes/header.php';
?>
<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:920px;">
    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <span class="badge rounded-pill" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);">MADE IN NEPAL 🇳🇵</span>
        <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener" class="small fw-semibold text-decoration-none" style="color:var(--trunk-emerald);">
          Trunk E-Commerce Platform · Developed &amp; Managed by NextGen Innovations <i class="bi bi-box-arrow-up-right ms-1"></i>
        </a>
      </div>

      <h1 class="h2 fw-bold mb-2">About <span class="text-trunk-gradient">TRUNK</span></h1>
      <p class="text-muted mb-4">Curated gift hampers, fashion, beauty, electronics, and everyday essentials — proudly built in Nepal for Nepali shoppers and local sellers.</p>

      <div class="row g-3 mb-4">
        <div class="col-md-4">
          <div class="border rounded-4 p-3 h-100 bg-light bg-opacity-50">
            <i class="bi bi-award fs-4" style="color:var(--trunk-emerald);"></i>
            <h2 class="h6 fw-bold mt-2 mb-1">Made in Nepal</h2>
            <p class="small text-muted mb-0">Supporting Nepali artisans, local brands, and verified KYC-compliant sellers across all 7 provinces.</p>
          </div>
        </div>
        <div class="col-md-4">
          <div class="border rounded-4 p-3 h-100 bg-light bg-opacity-50">
            <i class="bi bi-cpu fs-4" style="color:var(--trunk-emerald);"></i>
            <h2 class="h6 fw-bold mt-2 mb-1">NextGen Innovations</h2>
            <p class="small text-muted mb-0">Engineered and operated by <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener">NextGen Innovations</a> with transparent pricing and Act 2081 compliance.</p>
          </div>
        </div>
        <div class="col-md-4">
          <div class="border rounded-4 p-3 h-100 bg-light bg-opacity-50">
            <i class="bi bi-shield-check fs-4" style="color:var(--trunk-emerald);"></i>
            <h2 class="h6 fw-bold mt-2 mb-1">Trusted Delivery</h2>
            <p class="small text-muted mb-0">Fast Kathmandu Valley dispatch via Pathao and nationwide delivery via NCM with order tracking.</p>
          </div>
        </div>
      </div>

      <div class="text-secondary small" style="line-height:1.75;">
        <h2 class="h6 fw-bold text-dark">Our Mission</h2>
        <p>TRUNK bridges thoughtful gifting, retail shopping, and B2B wholesale supply on a single platform tailored for Nepal. Every seller undergoes Nepal-law KYC verification, and every Pay First order is verified before packing.</p>
        <h2 class="h6 fw-bold text-dark">Company Details</h2>
        <p class="mb-0">
          <strong><?= e(app_config('company')) ?></strong><br>
          <?= e(app_config('address')) ?><br>
          Website: <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener">https://nextgeninnovations.com.np/</a>
        </p>
      </div>

      <div class="d-flex flex-wrap gap-2 mt-4">
        <a href="../shop.php" class="btn btn-trunk btn-sm">Explore Shop</a>
        <a href="contact.php" class="btn btn-trunk-outline btn-sm">Contact &amp; Support</a>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
