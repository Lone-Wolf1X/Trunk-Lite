<?php
declare(strict_types=1);

function get_active_season_campaigns(): array
{
    try {
        $stmt = db()->prepare(
            'SELECT * FROM season_campaigns
             WHERE is_active = 1 AND start_at <= NOW() AND end_at >= NOW()
             ORDER BY start_at DESC'
        );
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function get_season_campaign_by_slug(string $slug): ?array
{
    $stmt = db()->prepare('SELECT * FROM season_campaigns WHERE slug = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$slug]);
    return $stmt->fetch() ?: null;
}

function get_product_campaign_deal(int $productId): ?array
{
    try {
        $stmt = db()->prepare(
            'SELECT cd.*, sc.name AS campaign_name, sc.slug AS campaign_slug, sc.season_tag, sc.theme_color
             FROM campaign_deals cd
             JOIN season_campaigns sc ON sc.id = cd.campaign_id
             WHERE cd.product_id = ?
               AND cd.is_active = 1
               AND sc.is_active = 1
               AND cd.start_at <= NOW()
               AND cd.end_at >= NOW()
               AND sc.start_at <= NOW()
               AND sc.end_at >= NOW()
             ORDER BY cd.deal_price_npr ASC
             LIMIT 1'
        );
        $stmt->execute([$productId]);
        return $stmt->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function get_season_campaign_products(int $campaignId, int $limit = 48): array
{
    $stmt = db()->prepare(
        'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                cd.deal_type, cd.deal_value, cd.deal_price_npr, cd.end_at AS deal_ends_at,
                sc.name AS campaign_name, sc.slug AS campaign_slug, sc.theme_color AS campaign_color,
                (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                 WHERE pi.product_id = p.product_id
                 ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.image_id ASC LIMIT 1) AS primary_image,
                (SELECT AVG(r.rating) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = "approved") AS avg_rating,
                (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = "approved") AS review_count
         FROM campaign_deals cd
         JOIN season_campaigns sc ON sc.id = cd.campaign_id
         JOIN products p ON p.product_id = cd.product_id
         JOIN categories c ON c.category_id = p.category_id
         WHERE cd.campaign_id = ?
           AND cd.is_active = 1
           AND p.is_active = 1
           AND p.approval_status = "approved"
           AND c.is_active = 1
         ORDER BY cd.deal_price_npr ASC
         LIMIT ?'
    );
    $stmt->bindValue(1, $campaignId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function calculate_deal_price(float $basePrice, string $dealType, float $dealValue): float
{
    if ($dealType === 'percent') {
        return max(1.0, round($basePrice * (1 - $dealValue / 100), 2));
    }
    if ($dealType === 'flat') {
        return max(1.0, round($basePrice - $dealValue, 2));
    }
    if ($dealType === 'price_override') {
        return max(1.0, round($dealValue, 2));
    }
    return $basePrice;
}

function countdown_text(string $endAt): string
{
    $diff = strtotime($endAt) - time();
    if ($diff <= 0) {
        return 'Ended';
    }
    $days = (int) floor($diff / 86400);
    $hours = (int) floor(($diff % 86400) / 3600);
    $mins = (int) floor(($diff % 3600) / 60);
    if ($days > 0) {
        return "{$days}d {$hours}h left";
    }
    if ($hours > 0) {
        return "{$hours}h {$mins}m left";
    }
    return "{$mins}m left";
}
