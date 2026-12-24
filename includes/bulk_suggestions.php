<?php
declare(strict_types=1);

function get_upload_suggestions(array $product, array $category = []): array
{
    $tips = [];
    $desc = trim((string) ($product['description'] ?? ''));
    if (strlen($desc) < 50) {
        $tips[] = ['type' => 'warning', 'msg' => 'Short description (< 50 chars) — add details for better SEO & buyer trust.'];
    }
    if (empty($product['offer_price_npr']) && !empty($category['season_tag'])) {
        $tips[] = ['type' => 'info', 'msg' => "Category has '{$category['season_tag']}' season tag — adding an offer price can boost sales."];
    }
    if ((int) ($product['stock_qty'] ?? 0) < 10) {
        $tips[] = ['type' => 'warning', 'msg' => 'Low stock (< 10) — consider keeping higher stock for campaigns/wholesale.'];
    }
    $imgCount = 0;
    foreach (['image_url_1', 'image_url_2', 'image_url_3'] as $k) {
        if (!empty(trim((string) ($product[$k] ?? '')))) {
            $imgCount++;
        }
    }
    if ($imgCount < 2) {
        $tips[] = ['type' => 'info', 'msg' => 'Add 2+ product images to improve conversion rate.'];
    }
    if (($product['type'] ?? '') === 'wholesale' && empty($product['wholesale_price_npr'])) {
        $tips[] = ['type' => 'warning', 'msg' => 'Wholesale product missing wholesale_price_npr.'];
    }
    if (!empty($product['deal_tag']) && empty($product['offer_price_npr'])) {
        $tips[] = ['type' => 'info', 'msg' => 'deal_tag set without offer_price_npr — add an offer price so discount shows.'];
    }
    return $tips;
}

function get_csv_column_guide(): array
{
    return [
        ['column' => 'name', 'required' => true, 'example' => 'Himalayan Rose Mist', 'help' => 'Product title shown to customers'],
        ['column' => 'sku', 'required' => true, 'example' => 'HIM-001', 'help' => 'Unique SKU code (no duplicates)'],
        ['column' => 'category_slug', 'required' => true, 'example' => 'beauty', 'help' => 'Must be one of your assigned category slugs'],
        ['column' => 'type', 'required' => false, 'example' => 'retail / wholesale', 'help' => 'Defaults to retail'],
        ['column' => 'price_npr', 'required' => true, 'example' => '1500', 'help' => 'Selling price in NPR (numbers only)'],
        ['column' => 'mrp_npr', 'required' => false, 'example' => '2000', 'help' => 'Original MRP for strikethrough badge'],
        ['column' => 'offer_price_npr', 'required' => false, 'example' => '1299', 'help' => 'Must be less than price_npr'],
        ['column' => 'offer_start', 'required' => false, 'example' => '2026-12-25', 'help' => 'YYYY-MM-DD (optional)'],
        ['column' => 'offer_end', 'required' => false, 'example' => '2027-01-31', 'help' => 'YYYY-MM-DD (optional)'],
        ['column' => 'stock_qty', 'required' => true, 'example' => '50', 'help' => 'Available inventory (>= 0)'],
        ['column' => 'description', 'required' => false, 'example' => 'Refreshing floral face mist...', 'help' => 'Recommended 50+ characters'],
        ['column' => 'image_url_1', 'required' => false, 'example' => 'https://example.com/1.jpg', 'help' => 'Direct public image URL'],
        ['column' => 'image_url_2', 'required' => false, 'example' => 'https://example.com/2.jpg', 'help' => 'Optional 2nd image URL'],
        ['column' => 'image_url_3', 'required' => false, 'example' => '', 'help' => 'Optional 3rd image URL'],
        ['column' => 'wholesale_price_npr', 'required' => false, 'example' => '900', 'help' => 'Required if type = wholesale'],
        ['column' => 'wholesale_min_qty', 'required' => false, 'example' => '10', 'help' => 'Minimum order qty for wholesale (>= 2)'],
        ['column' => 'deal_tag', 'required' => false, 'example' => 'valentine', 'help' => 'new_year, valentine, dashain, tihar'],
        ['column' => 'gender', 'required' => false, 'example' => 'unisex', 'help' => 'men, women, or unisex'],
        ['column' => 'payment_mode', 'required' => false, 'example' => 'both', 'help' => 'cod, pay_first, or both'],
    ];
}
