<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}
require_once dirname(__DIR__, 2) . '/config/helpers.php';

$pdo = db();
$categories = $pdo->query('SELECT category_id, name, slug FROM categories ORDER BY sort_order ASC')->fetchAll();
$sellerId = (int) $pdo->query('SELECT vendor_id FROM vendors WHERE status = "approved" ORDER BY vendor_id ASC LIMIT 1')->fetchColumn();
if (!$sellerId) {
    exit("No approved seller found.\n");
}

$imgDir = dirname(__DIR__, 2) . '/assets/uploads/products/';
if (!is_dir($imgDir)) {
    mkdir($imgDir, 0777, true);
}

$adjectives = ['Classic', 'Premium', 'Deluxe', 'Elegant', 'Modern', 'Himalayan', 'Royal', 'Signature', 'Velvet', 'Luxury'];
$palette = ['#2E8B57', '#1F5B43', '#246A8C', '#3FA36C', '#1B5276'];

$insP = $pdo->prepare(
    'INSERT IGNORE INTO products
     (category_id, vendor_id, sku, name, slug, description, product_type, gender, price_npr, mrp_npr, offer_price_npr, offer_start, offer_end, stock_qty, payment_mode, is_active, approval_status, approved_at)
     VALUES (?, ?, ?, ?, ?, ?, "item", ?, ?, ?, ?, ?, ?, ?, ?, 1, "approved", NOW())'
);
$insImg = $pdo->prepare(
    'INSERT INTO product_images (product_id, image_path, image_webp, thumb_url, is_primary, sort_order) VALUES (?, ?, ?, ?, ?, ?)'
);

$ext = function_exists('imagewebp') ? 'webp' : 'jpg';

$cntP = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = ?');
foreach ($categories as $cat) {
    $cid = (int) $cat['category_id'];
    $cntP->execute([$cid]);
    $existing = (int) $cntP->fetchColumn();
    $needed = max(0, 10 - $existing);

    for ($i = 1; $i <= $needed; $i++) {
        $idx = $existing + $i;
        $adj = $adjectives[($idx - 1) % count($adjectives)];
        $name = $cat['name'] . ' ' . $adj . ' Edition ' . $idx;
        $sku = 'TRK-' . strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $cat['slug']), 0, 3)) . '-' . str_pad((string) $idx, 3, '0', STR_PAD_LEFT);
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-')) . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        $price = rand(650, 4500);
        $mrp = $price + rand(250, 900);
        $offer = ($idx % 3 === 0) ? round($price * 0.85, 2) : null;
        $gender = ['unisex', 'women', 'men'][$idx % 3];
        $payMode = $idx % 2 === 0 ? 'both' : 'pay_first';

        $insP->execute([
            $cid,
            $sellerId,
            $sku,
            $name,
            $slug,
            "Curated {$cat['name']} collection — {$name}. Handpicked by TRUNK.",
            $gender,
            $price,
            $mrp,
            $offer,
            $offer ? date('Y-m-d') : null,
            $offer ? date('Y-m-d', strtotime('+45 days')) : null,
            rand(12, 60),
            $payMode,
        ]);
        $pid = (int) $pdo->lastInsertId();
        if ($pid <= 0) {
            continue;
        }

        for ($k = 1; $k <= 2; $k++) {
            $hex = $palette[($idx + $k) % count($palette)];
            $im = imagecreatetruecolor(600, 600);
            $bg = imagecolorallocate($im, hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)));
            imagefill($im, 0, 0, $bg);
            $white = imagecolorallocate($im, 255, 255, 255);
            imagestring($im, 5, 180, 275, "TRUNK {$sku}", $white);
            imagestring($im, 4, 220, 305, "Photo {$k}", $white);

            $uname = "seed-{$pid}-{$k}-" . substr(bin2hex(random_bytes(3)), 0, 6);
            $mainRel = "assets/uploads/products/{$uname}.{$ext}";
            $thumbRel = "assets/uploads/products/{$uname}-thumb.{$ext}";

            if ($ext === 'webp') {
                imagewebp($im, __DIR__ . '/' . $mainRel, 80);
            } else {
                imagejpeg($im, __DIR__ . '/' . $mainRel, 82);
            }

            $th = imagecreatetruecolor(300, 300);
            imagecopyresampled($th, $im, 0, 0, 0, 0, 300, 300, 600, 600);
            if ($ext === 'webp') {
                imagewebp($th, __DIR__ . '/' . $thumbRel, 75);
            } else {
                imagejpeg($th, __DIR__ . '/' . $thumbRel, 75);
            }
            imagedestroy($im);
            imagedestroy($th);

            $insImg->execute([$pid, $mainRel, $mainRel, $thumbRel, $k === 1 ? 1 : 0, $k]);
        }
    }
    echo "Category {$cat['name']}: seeded (+{$needed})\n";
}
echo "Total active products: " . $pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn() . "\n";
