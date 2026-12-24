<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/campaign_helpers.php';

class CampaignController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function index(): void
    {
        $campaigns = get_active_season_campaigns();
        $dealCountStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM campaign_deals WHERE campaign_id = ? AND is_active = 1 AND start_at <= NOW() AND end_at >= NOW()"
        );

        $items = [];
        foreach ($campaigns as $c) {
            $dealCountStmt->execute([(int)$c['id']]);
            $items[] = [
                'id'           => (int)$c['id'],
                'name'         => $c['name'],
                'slug'         => $c['slug'],
                'season_tag'   => $c['season_tag'],
                'description'  => $c['description'],
                'banner_url'   => image_full_url($c['banner_webp'] ?: $c['banner_url']),
                'video_url'    => image_full_url($c['video_url']),
                'start_at'     => $c['start_at'],
                'end_at'       => $c['end_at'],
                'theme_color'  => $c['theme_color'],
                'deal_count'   => (int)$dealCountStmt->fetchColumn(),
                'ends_in_text' => countdown_text((string)$c['end_at']),
            ];
        }

        json_success('Campaigns fetched.', ['campaigns' => $items]);
    }

    public function show(string $slug): void
    {
        $c = get_season_campaign_by_slug($slug);
        if (!$c) {
            json_error('Campaign not found.', 404);
        }

        $campaignId = (int)$c['id'];
        $rawProducts = get_season_campaign_products($campaignId, 48);
        $products = array_map(
            fn(array $p): array => format_api_product($this->pdo, $p, false),
            $rawProducts
        );

        json_success('Campaign fetched.', [
            'campaign' => [
                'id'           => $campaignId,
                'name'         => $c['name'],
                'slug'         => $c['slug'],
                'season_tag'   => $c['season_tag'],
                'description'  => $c['description'],
                'banner_url'   => image_full_url($c['banner_webp'] ?: $c['banner_url']),
                'video_url'    => image_full_url($c['video_url']),
                'start_at'     => $c['start_at'],
                'end_at'       => $c['end_at'],
                'theme_color'  => $c['theme_color'],
                'ends_in_text' => countdown_text((string)$c['end_at']),
            ],
            'products' => $products,
            'total'    => count($products),
        ]);
    }
}
