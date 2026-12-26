<?php
declare(strict_types=1);

/**
 * Free curated Emoji Kit for products without photos + auto category detection.
 */
function trunk_emoji_kit(): array
{
    return [
        'Electronics & Gadgets' => ['📱', '💻', '🎧', '⌚', '📷', '🔌', '🔋', '🖥️', '🎮', '💡'],
        'Fashion & Apparel'     => ['👕', '👗', '👖', '🧥', '👟', '👠', '👜', '🧢', '🕶️', '🧣'],
        'Beauty & Personal Care'=> ['💄', '🧴', '🧼', '💅', '🪞', '🌸', '✨', '🪥', '🫧', '💆'],
        'Home, Kitchen & Living'=> ['🛋️', '🛏️', '🍳', '☕', '🪴', '🕯️', '🧺', '🧹', '🍽️', '🏺'],
        'Baby, Kids & Toys'     => ['🧸', '🍼', '🚗', '🪁', '🧩', '🎨', '👶', '🎈', '⚽', '🎲'],
        'Food, Snacks & Grocery'=> ['🍯', '🍵', '🍫', '🍪', '🥜', '🌶️', '🍚', '🥛', '🍓', '🥐'],
        'Books, Gifts & Crafts' => ['🎁', '📚', '📓', '💐', '🎀', '🖼️', '✒️', '🪷', '🪔', '🎊'],
        'Jewellery & Watches'   => ['💍', '📿', '💎', '👑', '⌚', '🪙', '✨', '🧿'],
        'Sports & Outdoors'     => ['🏋️', '🧘', '🚴', '🎒', '⛺', '👟', '🏀', '🏸'],
    ];
}

function trunk_all_emojis(): array
{
    $all = [];
    foreach (trunk_emoji_kit() as $list) {
        foreach ($list as $e) {
            $all[] = $e;
        }
    }
    return array_values(array_unique($all));
}

function trunk_default_emoji_for_text(string $text): string
{
    $t = strtolower($text);
    $map = [
        'phone|mobile|iphone|android|case|charger|earbud|headphone|laptop|watch|smart' => '📱',
        'shirt|tshirt|hoodie|kurta|saree|dress|jeans|jacket|shoe|sneaker|bag|cap' => '👕',
        'cream|serum|lipstick|perfume|soap|shampoo|lotion|cosmetic|beauty|makeup' => '💄',
        'toy|car|plane|baby|doll|lego|puzzle|kids|diaper' => '🧸',
        'tea|coffee|honey|chocolate|snack|spice|masala|rice|pickle|achar|food' => '🍯',
        'book|diary|notebook|pen|gift|hamper|bouquet|flower|candle' => '🎁',
        'ring|necklace|earring|bangle|gold|silver|jewel' => '💍',
        'plant|pot|mug|cup|lamp|chair|table|bed|pillow|kitchen' => '🪴',
        'gym|yoga|mat|bottle|bag|backpack|cycle|sports' => '🎒',
    ];
    foreach ($map as $pattern => $emoji) {
        if (preg_match('/\b(' . $pattern . ')/i', $t)) {
            return $emoji;
        }
    }
    return '📦';
}

/**
 * Render product thumbnail: real image or Emoji card when use_emoji_image is enabled or image missing.
 */
function trunk_render_product_media(array $product, string $imgClass = 'w-100 h-100 object-fit-cover', string $size = 'md'): string
{
    $useEmoji = !empty($product['use_emoji_image']);
    $emoji = trim((string) ($product['display_emoji'] ?? ''));
    $imgPath = trim((string) ($product['thumb'] ?? $product['primary_image'] ?? $product['image_path'] ?? ''));

    if (!$useEmoji && $imgPath !== '') {
        $src = htmlspecialchars($imgPath, ENT_QUOTES, 'UTF-8');
        $alt = htmlspecialchars((string) ($product['name'] ?? 'Product'), ENT_QUOTES, 'UTF-8');
        return '<img src="' . $src . '" alt="' . $alt . '" class="' . htmlspecialchars($imgClass, ENT_QUOTES, 'UTF-8') . '" loading="lazy">';
    }

    if ($emoji === '') {
        $emoji = trunk_default_emoji_for_text((string) ($product['name'] ?? ''));
    }
    $fontSize = $size === 'lg' ? '4.5rem' : ($size === 'sm' ? '1.6rem' : '2.75rem');
    return '<div class="d-flex align-items-center justify-content-center w-100 h-100" style="background:linear-gradient(135deg,#ecfdf5,#f0fdf4);font-size:' . $fontSize . ';line-height:1;user-select:none;" title="Emoji Product Display">'
        . htmlspecialchars($emoji, ENT_QUOTES, 'UTF-8')
        . '</div>';
}

/**
 * Auto-detect best matching active category for a product from its name, description, and SKU.
 */
function trunk_detect_category(PDO $pdo, string $name, string $description = '', string $sku = ''): ?array
{
    $cats = $pdo->query('SELECT category_id, name, slug FROM categories WHERE is_active = 1')->fetchAll(PDO::FETCH_ASSOC);
    if (!$cats) {
        return null;
    }

    $haystack = strtolower(trim($name . ' ' . $description . ' ' . $sku));
    $keywordGroups = [
        'electronics' => ['phone', 'mobile', 'smartphone', 'laptop', 'earbud', 'headphone', 'speaker', 'charger', 'cable', 'watch', 'smartwatch', 'camera', 'gadget', 'led', 'powerbank'],
        'fashion'     => ['shirt', 't-shirt', 'tshirt', 'hoodie', 'kurta', 'kurti', 'saree', 'dress', 'jeans', 'pant', 'jacket', 'sweater', 'shoe', 'sneaker', 'heel', 'sandal', 'bag', 'handbag', 'wallet'],
        'beauty'      => ['cream', 'serum', 'facewash', 'cleanser', 'lipstick', 'foundation', 'perfume', 'deo', 'soap', 'shampoo', 'hair oil', 'lotion', 'sunscreen', 'makeup', 'cosmetic'],
        'home'        => ['pillow', 'bedsheet', 'curtain', 'lamp', 'mug', 'bottle', 'pan', 'cooker', 'plate', 'decor', 'candle', 'vase', 'storage', 'organizer', 'towel'],
        'baby'        => ['toy', 'plane', 'car', 'doll', 'puzzle', 'lego', 'baby', 'diaper', 'stroller', 'kids', 'bablade', 'remote'],
        'food'        => ['tea', 'coffee', 'honey', 'chocolate', 'biscuit', 'snack', 'spice', 'masala', 'ghee', 'achar', 'pickle', 'noodle', 'organic'],
        'gift'        => ['gift', 'hamper', 'bouquet', 'flower', 'teddy', 'card', 'festive', 'valentine', 'combo'],
        'jewel'       => ['ring', 'necklace', 'earring', 'bracelet', 'bangle', 'pendant', 'gold', 'silver', 'choker'],
        'book'        => ['book', 'novel', 'diary', 'notebook', 'journal', 'pen', 'stationery'],
        'plant'       => ['plant', 'seed', 'succulent', 'pot', 'fertilizer', 'garden'],
        'sport'       => ['yoga', 'gym', 'dumbbell', 'football', 'cricket', 'badminton', 'fitness', 'cycling'],
    ];

    $bestCat = null;
    $bestScore = 0;
    $bestHits = [];

    foreach ($cats as $cat) {
        $score = 0;
        $hits = [];
        $catText = strtolower($cat['name'] . ' ' . $cat['slug']);
        $tokens = preg_split('/[^a-z0-9]+/', $catText, -1, PREG_SPLIT_NO_EMPTY);

        foreach ($tokens as $tok) {
            if (strlen($tok) >= 3 && strpos($haystack, $tok) !== false) {
                $score += 5;
                $hits[] = $tok;
            }
        }

        foreach ($keywordGroups as $groupKey => $words) {
            if (strpos($catText, $groupKey) !== false) {
                foreach ($words as $w) {
                    if (strpos($haystack, $w) !== false) {
                        $score += 3;
                        $hits[] = $w;
                    }
                }
            }
        }

        if ($score > $bestScore) {
            $bestScore = $score;
            $bestCat = $cat;
            $bestHits = array_values(array_unique($hits));
        }
    }

    if (!$bestCat || $bestScore <= 0) {
        return null;
    }

    $bestCat['score'] = $bestScore;
    $bestCat['detected_reason'] = 'Auto-matched keywords: ' . implode(', ', array_slice($bestHits, 0, 5));
    return $bestCat;
}

function trunk_check_extreme_stock(int $stockQty): ?string
{
    if ($stockQty <= 0) {
        return 'Very low / zero stock (' . $stockQty . ')';
    }
    if ($stockQty > 10000) {
        return 'Unusually high stock (' . number_format($stockQty) . ' units)';
    }
    return null;
}
