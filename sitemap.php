<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';
header('Content-Type: application/xml; charset=utf-8');

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$origin = $scheme . '://' . $host . $basePath;

$pdo = db();
$products = $pdo->query('SELECT slug, created_at FROM products WHERE is_active = 1 AND approval_status = "approved" ORDER BY product_id DESC LIMIT 500')->fetchAll();
$categories = $pdo->query('SELECT slug FROM categories WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN);
$campaigns = $pdo->query('SELECT slug FROM season_campaigns WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN);

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach (['/', '/shop.php', '/campaign.php', '/track.php', '/contact.php', '/legal/index.php', '/legal/terms.php', '/legal/privacy.php', '/legal/returns.php', '/legal/shipping.php'] as $path) {
    echo '  <url><loc>' . e($origin . $path) . "</loc></url>\n";
}
foreach ($categories as $c) {
    echo '  <url><loc>' . e($origin . '/shop.php?category=' . urlencode((string) $c)) . "</loc></url>\n";
}
foreach ($campaigns as $cp) {
    echo '  <url><loc>' . e($origin . '/campaign.php?slug=' . urlencode((string) $cp)) . "</loc></url>\n";
}
foreach ($products as $p) {
    echo '  <url><loc>' . e($origin . '/product.php?slug=' . urlencode((string) $p['slug'])) . "</loc></url>\n";
}
echo '</urlset>';
