<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';

$slug = trim((string) ($_GET['slug'] ?? 'about'));
$stmt = db()->prepare('SELECT * FROM pages WHERE slug = ? LIMIT 1');
$stmt->execute([$slug]);
$page = $stmt->fetch();

$defaults = [
    'about' => [
        'title' => 'About Us & Business Info',
        'body' => '<p><strong>' . e(app_config('company')) . '</strong> operates TRUNK from ' . e(app_config('address')) . '.</p>'
            . '<p>TRUNK curates eco-conscious gift hampers, beauty essentials, and accessories delivered across Kathmandu Valley via Pathao and nationwide via NCM.</p>'
            . '<p>We operate in compliance with Nepal\'s Electronic Commerce Act, 2081, with transparent product-level payment rules and a 15-day written grievance resolution SLA.</p>',
    ],
    'terms' => [
        'title' => 'Terms & Conditions',
        'body' => '<p>All prices are listed in Nepalese Rupees (NPR). Orders are confirmed based on stock availability and product-level payment rules (Pay First QR verification or COD where enabled).</p>'
            . '<p>A Pay First order is never packed or dispatched until payment proof is verified by our team.</p>',
    ],
    'privacy' => [
        'title' => 'Privacy Policy',
        'body' => '<p>We collect only the information needed to deliver your order and maintain your Guest ID order history (name, phone number, delivery address, and optional email).</p>'
            . '<p>Under Section 12 of the Electronic Commerce Act, 2081, you may request access, correction, or anonymization/deletion of your personal records anytime via our <a href="contact.php">Contact &amp; Grievance</a> page.</p>',
    ],
    'refund' => [
        'title' => 'Return & Refund Policy',
        'body' => '<p><strong>Hygiene &amp; Custom Hamper Policy:</strong> Opened cosmetics, personal care items, and dispatched custom gift hampers are non-returnable for change of mind.</p>'
            . '<p><strong>Damaged or Misdescribed Items:</strong> Please report any damaged, leaking, or wrong item within 7 days of delivery with photo/video proof for a prompt replacement or refund.</p>',
    ],
    'delivery' => [
        'title' => 'Delivery Policy',
        'body' => '<p><strong>Kathmandu Valley:</strong> Same-day or next-day delivery via Pathao.</p>'
            . '<p><strong>Outside Valley (Nationwide):</strong> 2–5 business days via NCM Courier.</p>'
            . '<p>Pay First orders are dispatched immediately after payment verification.</p>',
    ],
    'cancellation' => [
        'title' => 'Cancellation Policy',
        'body' => '<p>Orders may be cancelled before they are packed and handed over to our courier partner. Once packed or dispatched, cancellation is closed.</p>'
            . '<p>To request a pre-dispatch cancellation, message us on WhatsApp with your Order Number.</p>',
    ],
];

if (!$page && !isset($defaults[$slug])) {
    $slug = 'about';
}

$title = $page['title'] ?? $defaults[$slug]['title'];
$body = !empty($page['body']) ? nl2br(e($page['body'])) : ($defaults[$slug]['body'] ?? '');

$pageTitle = $title . ' — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container" style="max-width:820px;">
    <nav aria-label="breadcrumb" class="mb-3 small">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Home</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= e($title) ?></li>
      </ol>
    </nav>

    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <div class="small fw-bold text-uppercase mb-1" style="color:var(--trunk-emerald);letter-spacing:.12em;">Electronic Commerce Act, 2081</div>
      <h1 class="h2 fw-bold mb-4"><?= e($title) ?></h1>
      <div class="text-secondary" style="line-height:1.75;"><?= $body ?></div>
      <hr class="my-4">
      <div class="d-flex flex-wrap gap-2">
        <a href="contact.php" class="btn btn-trunk btn-sm">Need Help? Contact Us</a>
        <a href="shop.php" class="btn btn-trunk-outline btn-sm">Back to Shop</a>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
