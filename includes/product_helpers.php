<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/campaign_helpers.php';
require_once __DIR__ . '/pricing_helpers.php';

function get_categories(): array
{
    return db()->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC')->fetchAll();
}

function get_active_banners(string $position = 'hero'): array
{
    try {
        $today = ktm_today();
        $stmt = db()->prepare(
            'SELECT * FROM banners
             WHERE position = ? AND is_active = 1
               AND (start_date IS NULL OR start_date <= ?)
               AND (end_date IS NULL OR end_date >= ?)
             ORDER BY sort_order ASC, banner_id DESC'
        );
        $stmt->execute([$position, $today, $today]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function get_products(string $categorySlug = '', string $search = '', string $gender = '', int $limit = 60): array
{
    $sql = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                   (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                    WHERE pi.product_id = p.product_id
                    ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.image_id ASC LIMIT 1) AS primary_image,
                   (SELECT AVG(r.rating) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = "approved") AS avg_rating,
                   (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = "approved") AS review_count
            FROM products p
            JOIN categories c ON p.category_id = c.category_id
            WHERE p.is_active = 1 AND p.approval_status = "approved" AND c.is_active = 1';
    $params = [];

    if ($categorySlug !== '') {
        $sql .= ' AND c.slug = ?';
        $params[] = $categorySlug;
    }
    if ($search !== '') {
        $sql .= ' AND (p.name LIKE ? OR p.sku LIKE ? OR p.description LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    if (in_array($gender, ['men', 'women', 'unisex'], true)) {
        $sql .= ' AND p.gender = ?';
        $params[] = $gender;
    }

    $sql .= ' ORDER BY p.product_id DESC LIMIT ' . max(1, min(100, $limit));
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function search_products_paginated(array $opts = []): array
{
    $where = ['p.is_active = 1', 'p.approval_status = "approved"', 'c.is_active = 1'];
    $params = [];

    if (!empty($opts['category'])) {
        $where[] = 'c.slug = :category';
        $params[':category'] = (string) $opts['category'];
    }
    if (!empty($opts['q'])) {
        $where[] = '(p.name LIKE :q1 OR p.description LIKE :q2 OR p.sku LIKE :q3)';
        $like = '%' . (string) $opts['q'] . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }
    if (!empty($opts['gender']) && in_array($opts['gender'], ['men', 'women', 'unisex'], true)) {
        $where[] = 'p.gender = :gender';
        $params[':gender'] = (string) $opts['gender'];
    }
    if (!empty($opts['type']) && $opts['type'] === 'wholesale') {
        $where[] = '(p.is_wholesale = 1 OR c.category_type = "wholesale")';
    } elseif (!empty($opts['type']) && $opts['type'] === 'retail') {
        $where[] = 'c.category_type IN ("retail", "both")';
    }
    if (isset($opts['min_price']) && $opts['min_price'] !== '' && $opts['min_price'] !== null) {
        $where[] = 'COALESCE(p.offer_price_npr, p.price_npr) >= :min_price';
        $params[':min_price'] = (float) $opts['min_price'];
    }
    if (isset($opts['max_price']) && $opts['max_price'] !== '' && $opts['max_price'] !== null) {
        $where[] = 'COALESCE(p.offer_price_npr, p.price_npr) <= :max_price';
        $params[':max_price'] = (float) $opts['max_price'];
    }
    if (!empty($opts['on_sale'])) {
        $today = ktm_today();
        $where[] = 'p.offer_price_npr IS NOT NULL AND p.offer_price_npr < p.price_npr AND (p.offer_start IS NULL OR p.offer_start <= :t1) AND (p.offer_end IS NULL OR p.offer_end >= :t2)';
        $params[':t1'] = $today;
        $params[':t2'] = $today;
    }

    $whereSql = implode(' AND ', $where);
    $sortMap = [
        'newest' => 'p.product_id DESC',
        'price_asc' => 'COALESCE(p.offer_price_npr, p.price_npr) ASC',
        'price_desc' => 'COALESCE(p.offer_price_npr, p.price_npr) DESC',
        'name_asc' => 'p.name ASC',
        'popular' => '(SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = "approved") DESC, p.product_id DESC',
    ];
    $sort = $sortMap[$opts['sort'] ?? 'newest'] ?? $sortMap['newest'];

    $perPage = max(1, min(48, (int) ($opts['per_page'] ?? 24)));
    $page = max(1, (int) ($opts['page'] ?? 1));
    $offset = ($page - 1) * $perPage;

    $pdo = db();
    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM products p JOIN categories c ON c.category_id = p.category_id WHERE {$whereSql}");
    $cStmt->execute($params);
    $total = (int) $cStmt->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    if ($page > $pages) {
        $page = $pages;
        $offset = ($page - 1) * $perPage;
    }

    $sql = "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                   (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                    WHERE pi.product_id = p.product_id
                    ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.image_id ASC LIMIT 1) AS primary_image,
                   (SELECT AVG(r.rating) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = 'approved') AS avg_rating,
                   (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = 'approved') AS review_count
            FROM products p
            JOIN categories c ON c.category_id = p.category_id
            WHERE {$whereSql}
            ORDER BY {$sort}
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'products' => $stmt->fetchAll(),
        'total' => $total,
        'pages' => $pages,
        'page' => $page,
        'per_page' => $perPage,
    ];
}

function get_product_by_slug(string $slug): ?array
{
    $stmt = db()->prepare(
        'SELECT p.*, c.name AS category_name, c.slug AS category_slug, v.business_name AS vendor_name, v.phone AS vendor_phone, v.pan_no AS vendor_pan, v.vat_no AS vendor_vat
         FROM products p
         JOIN categories c ON p.category_id = c.category_id
         LEFT JOIN vendors v ON p.vendor_id = v.vendor_id
         WHERE p.slug = ? AND p.is_active = 1 AND p.approval_status = "approved" AND c.is_active = 1
         LIMIT 1'
    );
    $stmt->execute([$slug]);
    $product = $stmt->fetch();
    if (!$product) {
        return null;
    }

    $imgStmt = db()->prepare(
        'SELECT COALESCE(NULLIF(image_path, ""), image_webp, thumb_url) AS img
         FROM product_images
         WHERE product_id = ?
         ORDER BY is_primary DESC, sort_order ASC, image_id ASC'
    );
    $imgStmt->execute([(int) $product['product_id']]);
    $images = array_values(array_filter(array_unique($imgStmt->fetchAll(PDO::FETCH_COLUMN))));
    $product['images'] = $images ?: ['assets/images/banner.png'];

    $product['hamper_items'] = [];
    if ($product['product_type'] === 'hamper') {
        $hStmt = db()->prepare(
            'SELECT hi.quantity, p.product_id, p.name, p.slug, p.stock_qty
             FROM hamper_items hi
             JOIN products p ON hi.item_id = p.product_id
             WHERE hi.hamper_id = ?'
        );
        $hStmt->execute([(int) $product['product_id']]);
        $product['hamper_items'] = $hStmt->fetchAll();
    }

    return $product;
}

function get_related_products(int $categoryId, int $excludeId, int $limit = 4): array
{
    $stmt = db()->prepare(
        'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                 WHERE pi.product_id = p.product_id
                 ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.image_id ASC LIMIT 1) AS primary_image,
                (SELECT AVG(r.rating) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = "approved") AS avg_rating,
                (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = "approved") AS review_count
         FROM products p
         JOIN categories c ON p.category_id = c.category_id
         WHERE p.category_id = ? AND p.product_id <> ? AND p.is_active = 1 AND p.approval_status = "approved" AND c.is_active = 1
         ORDER BY p.product_id DESC
         LIMIT ?'
    );
    $stmt->bindValue(1, $categoryId, PDO::PARAM_INT);
    $stmt->bindValue(2, $excludeId, PDO::PARAM_INT);
    $stmt->bindValue(3, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function effective_stock(array $product): int
{
    if (($product['product_type'] ?? '') === 'hamper' && !empty($product['hamper_items'])) {
        $min = PHP_INT_MAX;
        foreach ($product['hamper_items'] as $hi) {
            $qty = max(1, (int) $hi['quantity']);
            $avail = intdiv((int) $hi['stock_qty'], $qty);
            if ($avail < $min) {
                $min = $avail;
            }
        }
        return $min === PHP_INT_MAX ? 0 : $min;
    }
    return (int) ($product['stock_qty'] ?? 0);
}

function deduct_order_stock(PDO $pdo, array $lines): void
{
    $decStmt = $pdo->prepare('UPDATE products SET stock_qty = stock_qty - ? WHERE product_id = ? AND stock_qty >= ?');
    $hStmt = $pdo->prepare('SELECT item_id, quantity FROM hamper_items WHERE hamper_id = ?');

    foreach ($lines as $line) {
        $p = $line['product'];
        $qty = (int) $line['qty'];
        if (($p['product_type'] ?? '') === 'hamper') {
            $hStmt->execute([(int) $p['product_id']]);
            $components = $hStmt->fetchAll();
            if ($components) {
                foreach ($components as $comp) {
                    $need = max(1, (int) $comp['quantity']) * $qty;
                    $decStmt->execute([$need, (int) $comp['item_id'], $need]);
                    if ($decStmt->rowCount() === 0) {
                        throw new RuntimeException('Insufficient component stock for hamper: ' . $p['name']);
                    }
                }
                continue;
            }
        }
        $decStmt->execute([$qty, (int) $p['product_id'], $qty]);
        if ($decStmt->rowCount() === 0) {
            throw new RuntimeException('Insufficient stock for: ' . $p['name']);
        }
        if (is_file(__DIR__ . '/inventory_helpers.php')) {
            require_once __DIR__ . '/inventory_helpers.php';
            check_and_trigger_inventory_alerts($pdo, (int) $p['product_id']);
        }
    }
}

function restore_order_stock(PDO $pdo, int $orderId): void
{
    $iStmt = $pdo->prepare(
        'SELECT oi.product_id, oi.quantity, p.product_type
         FROM order_items oi
         JOIN products p ON oi.product_id = p.product_id
         WHERE oi.order_id = ?'
    );
    $iStmt->execute([$orderId]);
    $items = $iStmt->fetchAll();

    $incStmt = $pdo->prepare('UPDATE products SET stock_qty = stock_qty + ? WHERE product_id = ?');
    $hStmt = $pdo->prepare('SELECT item_id, quantity FROM hamper_items WHERE hamper_id = ?');

    foreach ($items as $it) {
        $qty = (int) $it['quantity'];
        if ($it['product_type'] === 'hamper') {
            $hStmt->execute([(int) $it['product_id']]);
            $components = $hStmt->fetchAll();
            if ($components) {
                foreach ($components as $comp) {
                    $incStmt->execute([max(1, (int) $comp['quantity']) * $qty, (int) $comp['item_id']]);
                }
                continue;
            }
        }
        $incStmt->execute([$qty, (int) $it['product_id']]);
        if (is_file(__DIR__ . '/inventory_helpers.php')) {
            require_once __DIR__ . '/inventory_helpers.php';
            check_and_trigger_inventory_alerts($pdo, (int) $it['product_id']);
        }
    }
}

function credit_order_seller_earnings(PDO $pdo, int $orderId): void
{
    $items = $pdo->prepare(
        'SELECT order_item_id, vendor_id, seller_earning_npr
         FROM order_items
         WHERE order_id = ? AND vendor_id IS NOT NULL AND earnings_credited = 0'
    );
    $items->execute([$orderId]);
    $rows = $items->fetchAll();
    if (!$rows) {
        return;
    }
    $mark = $pdo->prepare('UPDATE order_items SET earnings_credited = 1 WHERE order_item_id = ?');
    $addBal = $pdo->prepare('UPDATE vendors SET total_earnings = total_earnings + ?, pending_balance = pending_balance + ? WHERE vendor_id = ?');
    foreach ($rows as $r) {
        $earn = (float) $r['seller_earning_npr'];
        $mark->execute([(int) $r['order_item_id']]);
        $addBal->execute([$earn, $earn, (int) $r['vendor_id']]);
    }
}

function product_image_url(?string $path): string
{
    $p = trim((string) $path);
    if ($p === '' || $p === 'assets/placeholder.svg') {
        return 'assets/images/banner.png';
    }
    if (preg_match('#^https?://#i', $p)) {
        return $p;
    }
    $clean = ltrim($p, '/');
    if (!is_file(dirname(__DIR__) . '/' . $clean)) {
        return 'assets/images/banner.png';
    }
    return $clean;
}

function payment_badge_html(string $mode): string
{
    $codEnabled = setting('cod_enabled', '0') === '1';
    if (!$codEnabled || $mode === 'pay_first') {
        return '<span class="pay-pill pay-first">Pay First</span>';
    }
    if ($mode === 'cod') {
        return '<span class="pay-pill cod">COD Available</span>';
    }
    return '<span class="pay-pill both">COD / Pay First</span>';
}

function attach_campaign_deal(array &$product): void
{
    if (!empty($product['deal_price_npr']) && !empty($product['deal_ends_at'])) {
        return;
    }
    $deal = get_product_campaign_deal((int) ($product['product_id'] ?? 0));
    if ($deal) {
        $product['deal_price_npr'] = (float) $deal['deal_price_npr'];
        $product['deal_ends_at'] = $deal['end_at'];
        $product['deal_type'] = $deal['deal_type'];
        $product['deal_value'] = (float) $deal['deal_value'];
        $product['campaign_name'] = $deal['campaign_name'];
        $product['campaign_slug'] = $deal['campaign_slug'];
        $product['season_tag'] = $deal['season_tag'];
        $product['campaign_color'] = $deal['theme_color'];
    }
}

function effective_price(array $p, int $qty = 1): float
{
    $customerId = !empty($_SESSION['customer_id']) ? (int) $_SESSION['customer_id'] : null;
    if (function_exists('get_effective_price')) {
        return get_effective_price(db(), $p, $qty, $customerId);
    }

    // Fallback if pricing_helpers.php is unavailable
    if (!empty($p['deal_price_npr']) && !empty($p['deal_ends_at']) && strtotime((string) $p['deal_ends_at']) > time()) {
        return (float) $p['deal_price_npr'];
    }
    $wsPrice = isset($p['wholesale_price_npr']) ? (float) $p['wholesale_price_npr'] : 0.0;
    $wsMoq = max(1, (int) ($p['wholesale_min_qty'] ?? 10));
    if (!empty($p['is_wholesale']) && $wsPrice > 0 && $qty >= $wsMoq) {
        return $wsPrice;
    }
    $price = (float) ($p['price_npr'] ?? 0);
    $offer = isset($p['offer_price_npr']) ? (float) $p['offer_price_npr'] : 0.0;
    if ($offer > 0 && $offer < $price) {
        $today = ktm_today();
        $startOk = empty($p['offer_start']) || $p['offer_start'] <= $today;
        $endOk = empty($p['offer_end']) || $p['offer_end'] >= $today;
        if ($startOk && $endOk) {
            return $offer;
        }
    }
    return $price;
}

require_once __DIR__ . '/emoji_helper.php';

function render_product_card(array $p): string
{
    attach_campaign_deal($p);
    $url = 'product.php?slug=' . rawurlencode((string) $p['slug']);
    $useEmoji = !empty($p['use_emoji_image']) || (empty($p['primary_image']) && !empty($p['display_emoji']));
    $img = product_image_url($p['primary_image'] ?? null);
    $stock = (int) ($p['stock_qty'] ?? 0);
    $effPrice = effective_price($p);
    $mrp = isset($p['mrp_npr']) ? (float) $p['mrp_npr'] : (float) $p['price_npr'];
    $discountPct = ($mrp > $effPrice && $mrp > 0) ? (int) round((($mrp - $effPrice) / $mrp) * 100) : 0;
    $hasDeal = !empty($p['deal_price_npr']) && !empty($p['deal_ends_at']) && strtotime((string) $p['deal_ends_at']) > time();

    $html = '<article class="product-card trunk-card-clean h-100">';
    $html .= '<a href="' . e($url) . '" class="img-wrap d-block">';
    if ($useEmoji) {
        $em = trim((string) ($p['display_emoji'] ?? '')) ?: trunk_default_emoji_for_text((string) ($p['name'] ?? ''));
        $html .= '<div class="d-flex align-items-center justify-content-center w-100 h-100" style="min-height:190px;background:linear-gradient(135deg,#ecfdf5,#f0fdf4);font-size:4.25rem;line-height:1;user-select:none;">' . e($em) . '</div>';
    } else {
        $html .= '<img src="' . e($img) . '" alt="' . e($p['name']) . '" loading="lazy" onerror="this.onerror=null;this.src=\'assets/images/banner.png\';">';
    }
    if ($hasDeal) {
        $cColor = e($p['campaign_color'] ?? '#2E8B57');
        $html .= '<span class="position-absolute top-0 start-0 m-2 badge rounded-pill" style="background:' . $cColor . ';font-weight:600;">' . e($p['campaign_name'] ?? 'Deal') . '</span>';
    } elseif ($discountPct > 0) {
        $html .= '<span class="position-absolute top-0 start-0 m-2 badge bg-dark bg-opacity-75 rounded-pill" style="font-weight:600;">-' . $discountPct . '%</span>';
    }
    $html .= '</a>';
    $html .= '<div class="p-3 d-flex flex-column flex-grow-1">';
    $html .= '<div class="small text-muted mb-1 text-truncate" style="font-size:.72rem;">' . e($p['category_name'] ?? 'TRUNK') . '</div>';
    $html .= '<h3 class="h6 fw-semibold mb-2 trunk-title-clamp"><a href="' . e($url) . '" class="text-decoration-none text-dark">' . e($p['name']) . '</a></h3>';
    $html .= '<div class="mt-auto d-flex align-items-center justify-content-between gap-2 pt-1">';
    $html .= '<div><div class="fw-bold" style="color:var(--trunk-blue);font-size:.98rem;">' . money($effPrice) . '</div>';
    if ($mrp > $effPrice) {
        $html .= '<div class="small text-muted text-decoration-line-through" style="font-size:.72rem;">' . money($mrp) . '</div>';
    }
    $html .= '</div>';
    if ($stock > 0 || ($p['product_type'] ?? '') === 'hamper') {
        $html .= '<form method="post" action="cart.php" class="m-0">';
        $html .= csrf_field();
        $html .= '<input type="hidden" name="action" value="add">';
        $html .= '<input type="hidden" name="product_id" value="' . (int) $p['product_id'] . '">';
        $html .= '<button type="submit" class="btn btn-trunk-icon" title="Add to Bag" aria-label="Add to Bag"><i class="bi bi-bag-plus"></i></button>';
        $html .= '</form>';
    } else {
        $html .= '<span class="badge bg-light text-muted border rounded-pill">Sold out</span>';
    }
    $html .= '</div></div></article>';
    return $html;
}
