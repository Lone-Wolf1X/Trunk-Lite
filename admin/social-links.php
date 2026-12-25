<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();
$platforms = [
    'social_facebook'  => ['label' => 'Facebook Page URL',   'icon' => 'bi-facebook',  'placeholder' => 'https://facebook.com/trunknepal'],
    'social_instagram' => ['label' => 'Instagram Profile URL', 'icon' => 'bi-instagram', 'placeholder' => 'https://instagram.com/trunknepal'],
    'social_tiktok'    => ['label' => 'TikTok Profile URL',  'icon' => 'bi-tiktok',    'placeholder' => 'https://tiktok.com/@trunknepal'],
    'social_youtube'   => ['label' => 'YouTube Channel URL', 'icon' => 'bi-youtube',   'placeholder' => 'https://youtube.com/@trunknepal'],
    'social_x'         => ['label' => 'X (Twitter) URL',     'icon' => 'bi-twitter-x', 'placeholder' => 'https://x.com/trunknepal'],
    'social_linkedin'  => ['label' => 'LinkedIn Page URL',   'icon' => 'bi-linkedin',  'placeholder' => 'https://linkedin.com/company/trunknepal'],
    'social_threads'   => ['label' => 'Threads Profile URL', 'icon' => 'bi-threads',   'placeholder' => 'https://threads.net/@trunknepal'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $upd = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );

    $saved = 0;
    foreach ($platforms as $key => $meta) {
        $raw = trim((string) ($_POST[$key] ?? ''));
        if ($raw !== '' && !preg_match('#^https?://#i', $raw)) {
            $raw = 'https://' . $raw;
        }
        $clean = $raw !== '' ? safe_url($raw, '') : '';
        if ($raw !== '' && $clean === '') {
            flash('error', "Invalid URL for {$meta['label']}. Please enter a valid http/https link.");
            redirect('social-links.php');
        }
        $upd->execute([$key, $clean]);
        if ($clean !== '') {
            $saved++;
        }
    }

    log_audit('admin', (int) $_SESSION['admin_id'], 'social_links_updated', "active_links={$saved}", 'settings', null);
    flash('success', "Social media links updated ({$saved} active links shown on storefront).");
    redirect('social-links.php');
}

$pageTitle = 'Social Media Links — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Brand Presence</div>
        <h1 class="h3 fw-bold mb-0">Social Media <span class="text-trunk-gradient">Links</span></h1>
        <p class="small text-muted mb-0">Save TRUNK official social profiles — active links appear automatically in the website footer and Contact page.</p>
      </div>
      <a href="settings.php" class="btn btn-trunk-outline btn-sm">Store Settings &rarr;</a>
    </div>

    <form method="post" action="social-links.php" class="bg-white border rounded-4 p-4 shadow-sm">
      <?= csrf_field() ?>
      <div class="row g-3">
        <?php foreach ($platforms as $key => $meta): $val = setting($key, ''); ?>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">
              <i class="bi <?= e($meta['icon']) ?> me-1 text-success"></i><?= e($meta['label']) ?>
            </label>
            <input type="url" name="<?= e($key) ?>" value="<?= e($val) ?>" placeholder="<?= e($meta['placeholder']) ?>" class="form-control rounded-3">
          </div>
        <?php endforeach; ?>
      </div>

      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 pt-3 border-top">
        <span class="small text-muted">Leave any field blank to hide that platform icon from the website.</span>
        <button type="submit" class="btn btn-trunk px-4">Save Social Links</button>
      </div>
    </form>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
