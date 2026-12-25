<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/bulk_validator.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$allowed = get_vendor_allowed_categories($pdo, $vid);
$tax = resolve_seller_tax($pdo, $vid, '');
$defaultTax = $tax['tax_type'];
$sampleSlug = $allowed[0]['slug'] ?? 'beauty';
$sampleSlug2 = $allowed[1]['slug'] ?? $sampleSlug;

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="trunk-bulk-template-' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fputcsv($out, [
    'name', 'sku', 'category_slug', 'type', 'price_npr', 'mrp_npr', 'offer_price_npr',
    'offer_start', 'offer_end', 'stock_qty', 'description',
    'image_url_1', 'image_url_2', 'image_url_3',
    'wholesale_price_npr', 'wholesale_min_qty', 'deal_tag', 'gender', 'payment_mode', 'tax_type',
]);

fputcsv($out, [
    'Himalayan Rose Glow Mist', 'TRK-DEMO-101', $sampleSlug, 'retail', '1200', '1500', '999',
    date('Y-m-d'), date('Y-m-d', strtotime('+30 days')), '25',
    'Pure distilled Himalayan rose water mist for daily hydration and natural glow.',
    '', '', '', '', '', 'valentine', 'women', 'both', $defaultTax,
]);

fputcsv($out, [
    'Bulk Artisanal Gift Box Pack', 'TRK-DEMO-102', $sampleSlug2, 'wholesale', '950', '1200', '',
    '', '', '100',
    'Wholesale gift box pack ideal for corporate events, weddings, and festive gifting.',
    '', '', '', '780', '10', 'new_year', 'unisex', 'pay_first', $defaultTax,
]);

fclose($out);
