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

function get_product_pricing_tiers(PDO $pdo, int $productId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, min_qty, max_qty, price_npr, discount_pct, label
         FROM pricing_tiers
         WHERE product_id = ?
         ORDER BY min_qty ASC, id ASC'
    );
    $stmt->execute([$productId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return array_map(static function (array $t): array {
        return [
            'id'           => (int)$t['id'],
            'min_qty'      => (int)$t['min_qty'],
            'max_qty'      => $t['max_qty'] !== null ? (int)$t['max_qty'] : null,
            'price_npr'    => (float)$t['price_npr'],
            'discount_pct' => $t['discount_pct'] !== null ? (float)$t['discount_pct'] : null,
            'label'        => $t['label'],
        ];
    }, $rows);
}

function apply_dynamic_pricing(PDO $pdo, array $p, float $baseEffective, int $qty = 1, array $tiers = []): float
{
    $effective = $baseEffective;
    $hasDeal = !empty($p['deal_price_npr']) && !empty($p['deal_ends_at']) && strtotime((string)$p['deal_ends_at']) > time();

    if (!$hasDeal) {
        if ($tiers === [] && !empty($p['product_id'])) {
            $tiers = get_product_pricing_tiers($pdo, (int)$p['product_id']);
        }
        foreach ($tiers as $tier) {
            $minQ = (int)$tier['min_qty'];
            $maxQ = $tier['max_qty'] !== null ? (int)$tier['max_qty'] : null;
            if ($qty >= $minQ && ($maxQ === null || $qty <= $maxQ)) {
                $tierPrice = (float)$tier['price_npr'];
                if ($tierPrice > 0 && $tierPrice < $effective) {
                    $effective = $tierPrice;
                }
            }
        }

        $catId = isset($p['category_id']) ? (int)$p['category_id'] : 0;
        $ruleStmt = $pdo->prepare(
            "SELECT discount_pct
             FROM pricing_rules
             WHERE is_active = 1
               AND (start_at IS NULL OR start_at <= NOW())
               AND (end_at IS NULL OR end_at >= NOW())
               AND min_qty <= ?
               AND (max_qty IS NULL OR max_qty >= ?)
               AND (category_id IS NULL OR category_id = ?)
             ORDER BY priority ASC, id ASC
             LIMIT 1"
        );
        $ruleStmt->execute([$qty, $qty, $catId]);
        $ruleDisc = $ruleStmt->fetchColumn();
        if ($ruleDisc !== false && (float)$ruleDisc > 0) {
            $discounted = round($effective * (1 - ((float)$ruleDisc / 100)), 2);
            if ($discounted > 0 && $discounted < $effective) {
                $effective = $discounted;
            }
        }
    }

    if (isset($p['min_price_npr']) && $p['min_price_npr'] !== null && (float)$p['min_price_npr'] > 0) {
        $floor = (float)$p['min_price_npr'];
        if ($effective < $floor) {
            $effective = $floor;
        }
    }

    return round($effective, 2);
}

function format_api_product(PDO $pdo, array $p, bool $withImages = true, bool $withTiers = false): array
{
    attach_campaign_deal($p);
    $productId = (int)$p['product_id'];
    $tiers = $withTiers ? get_product_pricing_tiers($pdo, $productId) : [];
    $effective = apply_dynamic_pricing($pdo, $p, effective_price($p, 1), 1, $tiers);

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
        'pricing_type'        => $p['pricing_type'] ?? 'fixed',
        'pricing_tiers'       => $tiers,
    ];
}
