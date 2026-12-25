<?php
declare(strict_types=1);

/**
 * Fetch quantity pricing tiers for a product ordered by min_qty ascending.
 */
if (!function_exists('get_product_pricing_tiers')) {
    function get_product_pricing_tiers(PDO $pdo, int $productId): array
    {
        if ($productId <= 0) {
            return [];
        }
        try {
            $stmt = $pdo->prepare(
                'SELECT * FROM pricing_tiers
                 WHERE product_id = ?
                 ORDER BY min_qty ASC, id ASC'
            );
            $stmt->execute([$productId]);
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            return [];
        }
    }
}

/**
 * Fetch active admin pricing rules (optionally filtered for a category).
 */
function get_active_pricing_rules(PDO $pdo, ?int $categoryId = null): array
{
    try {
        if ($categoryId !== null) {
            $stmt = $pdo->prepare(
                'SELECT * FROM pricing_rules
                 WHERE is_active = 1
                   AND (start_at IS NULL OR start_at <= NOW())
                   AND (end_at IS NULL OR end_at >= NOW())
                   AND (category_id IS NULL OR category_id = ?)
                 ORDER BY priority ASC, id ASC'
            );
            $stmt->execute([$categoryId]);
        } else {
            $stmt = $pdo->prepare(
                'SELECT * FROM pricing_rules
                 WHERE is_active = 1
                   AND (start_at IS NULL OR start_at <= NOW())
                   AND (end_at IS NULL OR end_at >= NOW())
                 ORDER BY priority ASC, id ASC'
            );
            $stmt->execute();
        }
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Compute effective unit price for a product & quantity, respecting:
 * 1. Active campaign deal
 * 2. Product pricing_tiers
 * 3. Wholesale tier (is_wholesale + wholesale_min_qty)
 * 4. Offer price (within offer_start / offer_end)
 * 5. Base retail price
 * Plus active admin pricing_rules, clamped by min_price_npr floor if set.
 */
function get_effective_price(PDO $pdo, array $product, int $qty = 1, ?int $customerId = null): float
{
    $qty = max(1, $qty);
    $baseRetail = (float) ($product['price_npr'] ?? 0);
    $minFloor = isset($product['min_price_npr']) && $product['min_price_npr'] !== null && (float) $product['min_price_npr'] > 0
        ? (float) $product['min_price_npr']
        : 0.0;

    // 1. Active Campaign Deal takes highest priority
    if (!empty($product['deal_price_npr']) && !empty($product['deal_ends_at']) && strtotime((string) $product['deal_ends_at']) > time()) {
        $dealPrice = (float) $product['deal_price_npr'];
        return $minFloor > 0 ? max($minFloor, $dealPrice) : $dealPrice;
    }

    $price = $baseRetail;
    $pid = (int) ($product['product_id'] ?? 0);
    $tierApplied = false;

    // 2. Quantity Pricing Tiers
    if ($pid > 0) {
        $tiers = get_product_pricing_tiers($pdo, $pid);
        if ($tiers) {
            $matchedTier = null;
            foreach ($tiers as $t) {
                $minQ = (int) $t['min_qty'];
                $maxQ = $t['max_qty'] !== null ? (int) $t['max_qty'] : null;
                if ($qty >= $minQ && ($maxQ === null || $qty <= $maxQ)) {
                    $matchedTier = $t;
                }
            }
            if ($matchedTier !== null && (float) $matchedTier['price_npr'] > 0) {
                $price = (float) $matchedTier['price_npr'];
                $tierApplied = true;
            }
        }
    }

    // 3. Wholesale tier (if no pricing_tier matched)
    if (!$tierApplied) {
        $wsPrice = isset($product['wholesale_price_npr']) ? (float) $product['wholesale_price_npr'] : 0.0;
        $wsMoq = max(1, (int) ($product['wholesale_min_qty'] ?? 10));
        if (!empty($product['is_wholesale']) && $wsPrice > 0 && $qty >= $wsMoq) {
            $price = $wsPrice;
            $tierApplied = true;
        }
    }

    // 4. Offer price (if no tier/wholesale matched)
    if (!$tierApplied) {
        $offer = isset($product['offer_price_npr']) ? (float) $product['offer_price_npr'] : 0.0;
        if ($offer > 0 && $offer < $baseRetail) {
            $today = ktm_today();
            $startOk = empty($product['offer_start']) || $product['offer_start'] <= $today;
            $endOk = empty($product['offer_end']) || $product['offer_end'] >= $today;
            if ($startOk && $endOk) {
                $price = $offer;
            }
        }
    }

    // 5. Active Admin Pricing Rules (apply best matching rule by priority)
    $catId = isset($product['category_id']) ? (int) $product['category_id'] : null;
    $rules = get_active_pricing_rules($pdo, $catId);
    if ($rules) {
        foreach ($rules as $rule) {
            $discPct = (float) ($rule['discount_pct'] ?? 0);
            if ($discPct <= 0 || $discPct >= 100) {
                continue;
            }
            $rMinQ = max(1, (int) ($rule['min_qty'] ?? 1));
            $rMaxQ = $rule['max_qty'] !== null ? (int) $rule['max_qty'] : null;
            if ($qty < $rMinQ || ($rMaxQ !== null && $qty > $rMaxQ)) {
                continue;
            }

            $rType = (string) $rule['rule_type'];
            $applies = false;

            if ($rType === 'category_discount' || $rType === 'bulk_discount' || $rType === 'season_discount') {
                $applies = true;
            } elseif ($rType === 'first_order' && $customerId !== null && $customerId > 0) {
                $applies = _is_customer_first_order($pdo, $customerId);
            } elseif ($rType === 'loyalty' && $customerId !== null && $customerId > 0) {
                $applies = _is_customer_loyal($pdo, $customerId);
            }

            if ($applies) {
                $price = round($price * (1 - ($discPct / 100)), 2);
                break; // Highest priority matching rule applied
            }
        }
    }

    if ($minFloor > 0) {
        $price = max($minFloor, $price);
    }

    return max(0.0, round($price, 2));
}

function _is_customer_first_order(PDO $pdo, int $customerId): bool
{
    static $cache = [];
    if (array_key_exists($customerId, $cache)) {
        return $cache[$customerId];
    }
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE customer_id = ? AND order_status <> "cancelled"');
        $st->execute([$customerId]);
        $cache[$customerId] = ((int) $st->fetchColumn()) === 0;
    } catch (Throwable $e) {
        $cache[$customerId] = false;
    }
    return $cache[$customerId];
}

function _is_customer_loyal(PDO $pdo, int $customerId): bool
{
    static $cache = [];
    if (array_key_exists($customerId, $cache)) {
        return $cache[$customerId];
    }
    try {
        $loy = get_customer_loyalty($pdo, $customerId);
        if (in_array((string) ($loy['tier'] ?? 'bronze'), ['silver', 'gold', 'platinum'], true)) {
            $cache[$customerId] = true;
            return true;
        }
        $st = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE customer_id = ? AND order_status IN ("delivered", "dispatched", "packed", "confirmed")');
        $st->execute([$customerId]);
        $cache[$customerId] = ((int) $st->fetchColumn()) >= 3;
    } catch (Throwable $e) {
        $cache[$customerId] = false;
    }
    return $cache[$customerId];
}

/**
 * Record a price change in price_history.
 */
function log_price_change(
    PDO $pdo,
    int $productId,
    ?int $vendorId,
    float $oldPrice,
    float $newPrice,
    ?float $oldMrp,
    ?float $newMrp,
    string $changedBy,
    string $reason
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO price_history (product_id, vendor_id, old_price, new_price, old_mrp, new_mrp, changed_by, reason)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $productId,
        $vendorId,
        $oldPrice,
        $newPrice,
        $oldMrp,
        $newMrp,
        $changedBy !== '' ? $changedBy : null,
        $reason !== '' ? $reason : null,
    ]);
}

function get_customer_loyalty(PDO $pdo, int $customerId): array
{
    $st = $pdo->prepare('SELECT * FROM customer_loyalty WHERE customer_id = ? LIMIT 1');
    $st->execute([$customerId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        return $row;
    }
    $pdo->prepare('INSERT IGNORE INTO customer_loyalty (customer_id, tier) VALUES (?, "bronze")')->execute([$customerId]);
    $st->execute([$customerId]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: [
        'customer_id'     => $customerId,
        'total_orders'    => 0,
        'total_spent_npr' => 0.0,
        'loyalty_points'  => 0,
        'tier'            => 'bronze',
    ];
}

function update_customer_loyalty(PDO $pdo, int $customerId, float $orderTotal): array
{
    $loy = get_customer_loyalty($pdo, $customerId);
    $orders = (int) ($loy['total_orders'] ?? 0) + 1;
    $spent = (float) ($loy['total_spent_npr'] ?? 0) + max(0.0, $orderTotal);
    $points = (int) ($loy['loyalty_points'] ?? 0) + (int) floor(max(0.0, $orderTotal) / 100);
    $tier = 'bronze';
    if ($spent >= 200000) {
        $tier = 'platinum';
    } elseif ($spent >= 50000) {
        $tier = 'gold';
    } elseif ($spent >= 10000) {
        $tier = 'silver';
    }
    $pdo->prepare(
        'UPDATE customer_loyalty
         SET total_orders = ?, total_spent_npr = ?, loyalty_points = ?, tier = ?, last_order_at = NOW()
         WHERE customer_id = ?'
    )->execute([$orders, $spent, $points, $tier, $customerId]);
    return get_customer_loyalty($pdo, $customerId);
}
