<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $name = trim((string) ($_POST['name'] ?? ''));
    $phone = preg_replace('/\s+/', '', trim((string) ($_POST['phone'] ?? '')));
    $orderNo = trim((string) ($_POST['order_number'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));

    if ($name === '' || $phone === '' || $description === '') {
        flash('error', 'Name, phone number, and message are required.');
        redirect('contact.php');
    }

    $deadline = (new DateTimeImmutable('+15 days'))->format('Y-m-d');
    db()->prepare(
        'INSERT INTO grievances (name, phone, order_number, description, deadline_date)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([$name, $phone, $orderNo !== '' ? $orderNo : null, $description, $deadline]);

    flash('success', "Your message/complaint has been logged. Our Grievance Officer will respond within 15 days (by {$deadline}).");
    redirect('contact.php');
}

$pageTitle = 'Contact & Support — TRUNK';
require __DIR__ . '/../includes/header.php';
?>
<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:920px;">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Support &amp; Act 2081 SLA</div>
      <h1 class="h2 fw-bold mb-1">Contact &amp; <span class="text-trunk-gradient">Support</span></h1>
      <p class="text-muted small mb-0">Made in Nepal 🇳🇵 · Developed &amp; Managed by <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener">NextGen Innovations</a></p>
    </div>

    <div class="row g-4">
      <div class="col-lg-7">
        <form method="post" action="contact.php" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <h2 class="h5 fw-bold mb-3">Send a Message or Report an Issue</h2>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Full Name *</label>
              <input type="text" name="name" class="form-control rounded-3" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Phone Number *</label>
              <input type="tel" name="phone" placeholder="98XXXXXXXX" class="form-control rounded-3" required>
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold">Order Number (optional)</label>
              <input type="text" name="order_number" placeholder="TRK-..." class="form-control rounded-3">
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold">Message / Issue Details *</label>
              <textarea name="description" rows="4" class="form-control rounded-3" required placeholder="Describe your inquiry or issue..."></textarea>
            </div>
          </div>
          <button type="submit" class="btn btn-trunk mt-3">Submit Message</button>
        </form>
      </div>

      <div class="col-lg-5">
        <div class="bg-white border rounded-4 p-4 shadow-sm mb-3">
          <h2 class="h5 fw-bold mb-3">Nepal Office &amp; Support</h2>
          <p class="small text-muted mb-3">
            <strong><?= e(app_config('company')) ?></strong><br>
            <?= e(app_config('address')) ?><br>
            Resolution SLA: 15 days written response under Nepal's Electronic Commerce Act, 2081.<br>
            Developer: <a href="https://nextgeninnovations.com.np/" target="_blank" rel="noopener">NextGen Innovations</a>
          </p>
          <a href="<?= e(whatsapp_url('Hi TRUNK! I need customer support.')) ?>" target="_blank" rel="noopener" class="btn btn-trunk w-100">
            <i class="bi bi-whatsapp me-1"></i>Chat on WhatsApp
          </a>
          <?php $contactSocials = function_exists('social_links') ? social_links() : []; ?>
          <?php if ($contactSocials): ?>
            <div class="border-top mt-3 pt-3">
              <div class="small fw-bold text-muted mb-2">Follow TRUNK</div>
              <div class="d-flex flex-wrap gap-2">
                <?php foreach ($contactSocials as $soc): ?>
                  <a href="<?= e($soc['url']) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                    <i class="bi <?= e($soc['icon']) ?> me-1"></i><?= e($soc['label']) ?>
                  </a>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
