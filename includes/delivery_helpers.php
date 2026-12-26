<?php
declare(strict_types=1);

function global_free_delivery_threshold(): float
{
    $v = (float) setting('free_delivery_threshold', '5000');
    return $v > 0 ? $v : 5000.0;
}

function default_delivery_fee(): float
{
    $v = (float) setting('default_delivery_fee', '150');
    return $v >= 0 ? $v : 150.0;
}

function is_delivery_restricted_to_zones(): bool
{
    return setting('restrict_delivery_to_zones', '0') === '1';
}

function is_product_delivery_zones_enforced(): bool
{
    return setting('enforce_product_delivery_zones', '0') === '1';
}

function is_seller_order_delegation_enabled(): bool
{
    return setting('delegate_orders_to_sellers', '0') === '1';
}

function get_product_delivery_zone_ids(PDO $pdo, int $productId): array
{
    if ($productId <= 0) {
        return [];
    }
    try {
        $st = $pdo->prepare('SELECT zone_id FROM product_delivery_zones WHERE product_id = ?');
        $st->execute([$productId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        return [];
    }
}

function save_product_delivery_zones(PDO $pdo, int $productId, string $scope, array $zoneIds): void
{
    if ($productId <= 0) {
        return;
    }
    $cleanScope = $scope === 'zones_only' ? 'zones_only' : 'global';
    try {
        $pdo->prepare('UPDATE products SET delivery_scope = ? WHERE product_id = ?')
            ->execute([$cleanScope, $productId]);
        $pdo->prepare('DELETE FROM product_delivery_zones WHERE product_id = ?')
            ->execute([$productId]);
        if ($cleanScope === 'zones_only' && $zoneIds) {
            $ins = $pdo->prepare('INSERT IGNORE INTO product_delivery_zones (product_id, zone_id) VALUES (?, ?)');
            foreach (array_unique(array_map('intval', $zoneIds)) as $zid) {
                if ($zid > 0) {
                    $ins->execute([$productId, $zid]);
                }
            }
        }
    } catch (Throwable $e) {
        error_log('save_product_delivery_zones error: ' . $e->getMessage());
    }
}

function canonical_location_variants(PDO $pdo, string $province, string $district = '', string $municipality = ''): array
{
    $clean = static fn (string $s): string => preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', trim($s));
    $p = $clean($province);
    $d = $clean($district);
    $m = $clean($municipality);

    $provs = $p !== '' ? [$p] : [''];
    $dists = $d !== '' ? [$d] : [''];
    $muns  = $m !== '' ? [$m] : [''];

    try {
        if ($p !== '') {
            $st = $pdo->prepare('SELECT DISTINCT province_np, province_en FROM nepal_locations WHERE province_np = ? OR province_en = ? LIMIT 3');
            $st->execute([$p, $p]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (!empty($r['province_np'])) {
                    $provs[] = $clean((string) $r['province_np']);
                }
                if (!empty($r['province_en'])) {
                    $provs[] = $clean((string) $r['province_en']);
                }
            }
        }
        if ($d !== '') {
            $st = $pdo->prepare('SELECT DISTINCT district_np, district_en FROM nepal_locations WHERE district_np = ? OR district_en = ? LIMIT 3');
            $st->execute([$d, $d]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (!empty($r['district_np'])) {
                    $dists[] = $clean((string) $r['district_np']);
                }
                if (!empty($r['district_en'])) {
                    $dists[] = $clean((string) $r['district_en']);
                }
            }
        }
        if ($m !== '') {
            $st = $pdo->prepare('SELECT DISTINCT municipality_vdc_np, municipality_vdc_en FROM nepal_locations WHERE municipality_vdc_np = ? OR municipality_vdc_en = ? LIMIT 3');
            $st->execute([$m, $m]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (!empty($r['municipality_vdc_np'])) {
                    $muns[] = $clean((string) $r['municipality_vdc_np']);
                }
                if (!empty($r['municipality_vdc_en'])) {
                    $muns[] = $clean((string) $r['municipality_vdc_en']);
                }
            }
        }
    } catch (Throwable $e) {
        // Ignore if table not present
    }

    return [
        'provinces'      => array_values(array_unique(array_filter($provs, static fn ($v) => $v !== ''))),
        'districts'      => array_values(array_unique(array_filter($dists, static fn ($v) => $v !== ''))),
        'municipalities' => array_values(array_unique(array_filter($muns, static fn ($v) => $v !== ''))),
    ];
}

function find_matching_delivery_zone(PDO $pdo, string $province, string $district = '', string $municipality = ''): ?array
{
    $vars = canonical_location_variants($pdo, $province, $district, $municipality);
    if (!$vars['provinces']) {
        return null;
    }

    try {
        $pIn = implode(',', array_fill(0, count($vars['provinces']), '?'));
        $stmt = $pdo->prepare("SELECT * FROM delivery_zones WHERE province IN ({$pIn})");
        $stmt->execute($vars['provinces']);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return null;
    }

    if (!$rows) {
        return null;
    }

    $distSet = array_flip(array_map('strtolower', $vars['districts']));
    $munSet = array_flip(array_map('strtolower', $vars['municipalities']));

    // Pick most specific match: (1) province+district+municipality, (2) province+district, (3) province only
    $best = null;
    $bestScore = -1;
    foreach ($rows as $r) {
        $rDist = strtolower(trim((string) $r['district']));
        $rMun = strtolower(trim((string) $r['municipality']));

        if ($rDist !== '' && !isset($distSet[$rDist])) {
            continue;
        }
        if ($rMun !== '' && !isset($munSet[$rMun])) {
            continue;
        }

        $score = 1;
        if ($rDist !== '') {
            $score += 2;
        }
        if ($rMun !== '') {
            $score += 4;
        }
        if ($score > $bestScore) {
            $bestScore = $score;
            $best = $r;
        }
    }

    return $best;
}

function is_zone_free_date_active(array $zone): bool
{
    $start = trim((string) ($zone['free_start_date'] ?? ''));
    $end = trim((string) ($zone['free_end_date'] ?? ''));
    if ($start === '' && $end === '') {
        return true;
    }
    $today = ktm_today();
    if ($start !== '' && $today < $start) {
        return false;
    }
    if ($end !== '' && $today > $end) {
        return false;
    }
    return true;
}

function calculate_delivery_quote(PDO $pdo, float $subtotal, string $province, string $district = '', string $municipality = '', array $productIds = []): array
{
    $subtotal = max(0.0, round($subtotal, 2));
    $globalThreshold = global_free_delivery_threshold();
    $restricted = is_delivery_restricted_to_zones();
    $zone = trim($province) !== '' ? find_matching_delivery_zone($pdo, $province, $district, $municipality) : null;

    if (is_product_delivery_zones_enforced() && trim($province) !== '' && $productIds) {
        $pids = array_values(array_unique(array_filter(array_map('intval', $productIds), static fn (int $v): bool => $v > 0)));
        if ($pids) {
            try {
                $in = implode(',', array_fill(0, count($pids), '?'));
                $pSt = $pdo->prepare("SELECT product_id, name, delivery_scope FROM products WHERE product_id IN ({$in})");
                $pSt->execute($pids);
                $matchedZoneId = $zone ? (int) $zone['zone_id'] : 0;
                foreach ($pSt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                    if (($pr['delivery_scope'] ?? 'global') === 'zones_only') {
                        $allowedIds = get_product_delivery_zone_ids($pdo, (int) $pr['product_id']);
                        if ($matchedZoneId <= 0 || !in_array($matchedZoneId, $allowedIds, true)) {
                            return [
                                'deliverable'        => false,
                                'location_selected'  => true,
                                'fee'                => 0.0,
                                'is_free'            => false,
                                'threshold'          => $globalThreshold,
                                'remaining_for_free' => 0.0,
                                'reason'             => '"' . $pr['name'] . '" is not deliverable to this location.',
                                'zone'               => $zone,
                            ];
                        }
                    }
                }
            } catch (Throwable $e) {
                // Keep checkout smooth if column not migrated yet
            }
        }
    }

    if ($restricted) {
        if (trim($province) === '') {
            $fallback = default_delivery_fee();
            $isFree = $subtotal >= $globalThreshold;
            return [
                'deliverable'        => true,
                'location_selected'  => false,
                'fee'                => $isFree ? 0.0 : $fallback,
                'is_free'            => $isFree,
                'threshold'          => $globalThreshold,
                'remaining_for_free' => max(0.0, round($globalThreshold - $subtotal, 2)),
                'reason'             => 'Select Province, District & Municipality to check delivery availability (Free on NPR ' . number_format($globalThreshold, 0) . '+).',
                'zone'               => null,
            ];
        }
        if (!$zone || (int) $zone['is_allowed'] !== 1) {
            return [
                'deliverable'        => false,
                'location_selected'  => true,
                'fee'                => 0.0,
                'is_free'            => false,
                'threshold'          => $globalThreshold,
                'remaining_for_free' => 0.0,
                'reason'             => 'Delivery is currently unavailable in this location. We are serving selected areas only.',
                'zone'               => $zone,
            ];
        }
    } elseif ($zone && (int) $zone['is_allowed'] !== 1) {
        return [
            'deliverable'        => false,
            'location_selected'  => true,
            'fee'                => 0.0,
            'is_free'            => false,
            'threshold'          => $globalThreshold,
            'remaining_for_free' => 0.0,
            'reason'             => 'Delivery is temporarily paused for this location.',
            'zone'               => $zone,
        ];
    }

    $baseFee = $zone ? round((float) $zone['charge_npr'], 2) : default_delivery_fee();
    $rule = $zone ? (string) $zone['free_rule'] : 'free_above';
    $threshold = ($zone && $zone['free_above_npr'] !== null && (float) $zone['free_above_npr'] > 0)
        ? (float) $zone['free_above_npr']
        : $globalThreshold;
    $dateActive = $zone ? is_zone_free_date_active($zone) : true;
    $hasDateWindow = $zone && (trim((string) ($zone['free_start_date'] ?? '')) !== '' || trim((string) ($zone['free_end_date'] ?? '')) !== '');

    if ($rule === 'always_free') {
        if ($dateActive) {
            return [
                'deliverable'        => true,
                'location_selected'  => true,
                'fee'                => 0.0,
                'is_free'            => true,
                'threshold'          => 0.0,
                'remaining_for_free' => 0.0,
                'reason'             => $hasDateWindow ? 'Free delivery offer active for this location' : 'Free delivery for this location',
                'zone'               => $zone,
            ];
        }
        return [
            'deliverable'        => true,
            'location_selected'  => true,
            'fee'                => $baseFee,
            'is_free'            => false,
            'threshold'          => $threshold,
            'remaining_for_free' => 0.0,
            'reason'             => 'Calculated delivery charge (free delivery period not active)',
            'zone'               => $zone,
        ];
    }

    if ($rule === 'always_paid') {
        if ($hasDateWindow && $dateActive) {
            return [
                'deliverable'        => true,
                'location_selected'  => true,
                'fee'                => 0.0,
                'is_free'            => true,
                'threshold'          => 0.0,
                'remaining_for_free' => 0.0,
                'reason'             => 'Promotional free delivery active for this location',
                'zone'               => $zone,
            ];
        }
        return [
            'deliverable'        => true,
            'location_selected'  => true,
            'fee'                => $baseFee,
            'is_free'            => false,
            'threshold'          => 0.0,
            'remaining_for_free' => 0.0,
            'reason'             => 'Calculated delivery charge applies for this location',
            'zone'               => $zone,
        ];
    }

    // free_above (default: NPR 5,000+)
    if ($subtotal >= $threshold && $dateActive) {
        return [
            'deliverable'        => true,
            'location_selected'  => true,
            'fee'                => 0.0,
            'is_free'            => true,
            'threshold'          => $threshold,
            'remaining_for_free' => 0.0,
            'reason'             => 'Free delivery unlocked (Order NPR ' . number_format($threshold, 0) . '+)',
            'zone'               => $zone,
        ];
    }

    $reason = ($hasDateWindow && !$dateActive)
        ? 'Calculated delivery charge (free delivery date window not active)'
        : 'Calculated delivery charge (Free on NPR ' . number_format($threshold, 0) . '+)';

    return [
        'deliverable'        => true,
        'location_selected'  => true,
        'fee'                => $baseFee,
        'is_free'            => false,
        'threshold'          => $threshold,
        'remaining_for_free' => max(0.0, round($threshold - $subtotal, 2)),
        'reason'             => $reason,
        'zone'               => $zone,
    ];
}
