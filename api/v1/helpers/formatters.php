<?php
declare(strict_types=1);

function api_base_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/v1/index.php'));
    $rootPath = preg_replace('#/api/v1/?$#', '', $scriptDir);
    $rootPath = rtrim((string)$rootPath, '/');
    return $scheme . '://' . $host . $rootPath;
}

function image_full_url(?string $path): ?string
{
    if ($path === null || trim($path) === '') {
        return null;
    }
    $path = trim($path);
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $clean = ltrim($path, '/');
    return api_base_url() . '/' . $clean;
}

function format_api_product_images(PDO $pdo, int $productId): array
{
    $stmt = $pdo->prepare(
        'SELECT image_id, image_path, image_webp, thumb_url, is_primary, sort_order
         FROM product_images
         WHERE product_id = ?
         ORDER BY is_primary DESC, sort_order ASC, image_id ASC'
    );
    $stmt->execute([$productId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return array_map(static function (array $img): array {
        $rel = $img['image_webp'] ?: $img['image_path'];
        $thumb = $img['thumb_url'] ?: $img['image_path'];
        return [
            'id'         => (int)$img['image_id'],
            'path'       => $rel,
            'url'        => image_full_url($rel),
            'thumb'      => image_full_url($thumb),
            'is_primary' => (bool)$img['is_primary'],
        ];
    }, $rows);
}

function format_api_product(PDO $pdo, array $p, bool $withImages = true): array
{
    attach_campaign_deal($p);
    $effective = effective_price($p, 1);
    $productId = (int)$p['product_id'];

    $images = $withImages
        ? format_api_product_images($pdo, $productId)
        : (!empty($p['primary_image']) ? [[
            'id'         => null,
            'path'       => $p['primary_image'],
            'url'        => image_full_url((string)$p['primary_image']),
            'thumb'      => image_full_url((string)$p['primary_image']),
            'is_primary' => true,
        ]] : []);

    $deal = null;
    if (!empty($p['campaign_deal'])) {
        $d = $p['campaign_deal'];
        $deal = [
            'campaign_name' => $d['campaign_name'] ?? ($p['campaign_name'] ?? null),
            'campaign_slug' => $d['campaign_slug'] ?? null,
            'deal_price'    => isset($d['deal_price_npr']) ? (float)$d['deal_price_npr'] : null,
            'ends_at'       => $d['end_at'] ?? ($p['deal_ends_at'] ?? null),
            'theme_color'   => $d['theme_color'] ?? null,
        ];
    }

    return [
        'id'                  => $productId,
        'sku'                 => $p['sku'] ?? null,
        'name'                => $p['name'],
        'slug'                => $p['slug'],
        'price_npr'           => (float)$p['price_npr'],
        'mrp_npr'             => isset($p['mrp_npr']) ? (float)$p['mrp_npr'] : null,
        'offer_price_npr'     => isset($p['offer_price_npr']) ? (float)$p['offer_price_npr'] : null,
        'effective_price'     => $effective,
        'stock_qty'           => (int)($p['stock_qty'] ?? 0),
        'gender'              => $p['gender'] ?? 'unisex',
        'payment_mode'        => $p['payment_mode'] ?? 'both',
        'is_wholesale'        => (bool)($p['is_wholesale'] ?? false),
        'wholesale_price_npr' => isset($p['wholesale_price_npr']) ? (float)$p['wholesale_price_npr'] : null,
        'wholesale_min_qty'   => isset($p['wholesale_min_qty']) ? (int)$p['wholesale_min_qty'] : null,
        'deal_tag'            => $p['deal_tag'] ?? null,
        'deal_ends_at'        => $p['deal_ends_at'] ?? null,
        'category'            => [
            'id'   => isset($p['category_id']) ? (int)$p['category_id'] : null,
            'name' => $p['category_name'] ?? null,
            'slug' => $p['category_slug'] ?? null,
        ],
        'images'              => $images,
        'avg_rating'          => isset($p['avg_rating']) && $p['avg_rating'] !== null ? round((float)$p['avg_rating'], 2) : 0.0,
        'review_count'        => (int)($p['review_count'] ?? 0),
        'deal'                => $deal,
    ];
}
