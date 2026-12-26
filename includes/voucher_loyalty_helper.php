<?php
declare(strict_types=1);

const LOYALTY_POINTS_PER_NPR = 1000;
const LOYALTY_SIGNUP_BONUS = 1000;
const LOYALTY_BASE_CHECKIN = 100;
const LOYALTY_MAX_DAILY_CHECKIN = 6400;

function loyalty_streak_points(int $streakDay): int
{
    $day = max(1, min(10, $streakDay));
    $pts = LOYALTY_BASE_CHECKIN * (1 << ($day - 1));
    return min(LOYALTY_MAX_DAILY_CHECKIN, $pts);
}

function loyalty_get_status(PDO $pdo, int $customerId): array
{
    $st = $pdo->prepare(
        'SELECT points_balance, login_streak, last_checkin_date, signup_bonus_claimed, last_spin_streak
         FROM customers WHERE customer_id = ? LIMIT 1'
    );
    $st->execute([$customerId]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: [
        'points_balance' => 0,
        'login_streak' => 0,
        'last_checkin_date' => null,
        'signup_bonus_claimed' => 0,
        'last_spin_streak' => 0,
    ];

    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $lastDate = $row['last_checkin_date'] ?: null;
    $streak = (int) ($row['login_streak'] ?? 0);
    $checkedToday = ($lastDate === $today);

    if ($checkedToday) {
        $nextStreak = $streak + 1;
    } elseif ($lastDate === $yesterday) {
        $nextStreak = $streak + 1;
    } else {
        $nextStreak = 1;
    }

    $logsStmt = $pdo->prepare(
        'SELECT id, points_change, balance_after, reason, order_id, created_at
         FROM loyalty_point_logs WHERE customer_id = ? ORDER BY id DESC LIMIT 20'
    );
    $logsStmt->execute([$customerId]);
    $logs = $logsStmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($logs as &$l) {
        $l['id'] = (int) $l['id'];
        $l['points_change'] = (int) $l['points_change'];
        $l['balance_after'] = (int) $l['balance_after'];
        $l['order_id'] = $l['order_id'] !== null ? (int) $l['order_id'] : null;
    }

    $balance = (int) ($row['points_balance'] ?? 0);
    $lastSpin = (int) ($row['last_spin_streak'] ?? 0);
    $milestone = (int) (floor($streak / 3) * 3);
    $spinEligible = ($streak >= 3 && $milestone > $lastSpin);
    $nextSpinAt = $milestone > $lastSpin ? $milestone : ($milestone + 3);

    return [
        'points_balance'       => $balance,
        'npr_value'            => round($balance / LOYALTY_POINTS_PER_NPR, 2),
        'points_per_npr'       => LOYALTY_POINTS_PER_NPR,
        'login_streak'         => $streak,
        'last_checkin_date'    => $lastDate,
        'checked_in_today'     => $checkedToday,
        'signup_bonus_claimed' => !empty($row['signup_bonus_claimed']),
        'next_checkin_points'  => loyalty_streak_points($nextStreak) + (empty($row['signup_bonus_claimed']) ? LOYALTY_SIGNUP_BONUS : 0),
        'spin_eligible'        => $spinEligible,
        'last_spin_streak'     => $lastSpin,
        'next_spin_streak'     => $nextSpinAt,
        'logs'                 => $logs,
    ];
}

function loyalty_spin_and_win(PDO $pdo, int $customerId): array
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT points_balance, login_streak, last_spin_streak FROM customers WHERE customer_id = ? FOR UPDATE');
        $st->execute([$customerId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Customer not found.'];
        }

        $streak = (int) ($row['login_streak'] ?? 0);
        $lastSpin = (int) ($row['last_spin_streak'] ?? 0);
        $milestone = (int) (floor($streak / 3) * 3);
        if ($streak < 3 || $milestone <= $lastSpin) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Maintain a 3-day login streak to unlock Spin & Win!'];
        }

        // Check if an uncollected active voucher is available to award
        $now = date('Y-m-d H:i:s');
        $vStmt = $pdo->prepare(
            "SELECT v.voucher_id, v.code, v.title
             FROM vouchers v
             WHERE v.is_active = 1
               AND (v.starts_at IS NULL OR v.starts_at <= ?)
               AND (v.ends_at IS NULL OR v.ends_at >= ?)
               AND (v.usage_limit IS NULL OR v.used_count < v.usage_limit)
               AND v.voucher_id NOT IN (SELECT voucher_id FROM customer_vouchers WHERE customer_id = ?)
             ORDER BY RAND() LIMIT 1"
        );
        $vStmt->execute([$now, $now, $customerId]);
        $bonusVoucher = $vStmt->fetch(PDO::FETCH_ASSOC);

        $roll = random_int(1, 100);
        $rewardType = 'points';
        $rewardLabel = '+300 Bonus Points';
        $ptsAwarded = 300;
        $voucherId = null;

        if ($bonusVoucher && $roll <= 35) {
            $rewardType = 'voucher';
            $voucherId = (int) $bonusVoucher['voucher_id'];
            $ptsAwarded = 100;
            $rewardLabel = 'Voucher ' . $bonusVoucher['code'] . ' + 100 pts!';
            $pdo->prepare('INSERT IGNORE INTO customer_vouchers (voucher_id, customer_id) VALUES (?, ?)')->execute([$voucherId, $customerId]);
        } elseif ($roll <= 55) {
            $ptsAwarded = 1000;
            $rewardLabel = 'Jackpot +1,000 Points!';
        } elseif ($roll <= 80) {
            $ptsAwarded = 500;
            $rewardLabel = '+500 Bonus Points!';
        } else {
            $ptsAwarded = 250;
            $rewardLabel = '+250 Bonus Points!';
        }

        $newBalance = (int) $row['points_balance'] + $ptsAwarded;
        $pdo->prepare('UPDATE customers SET points_balance = ?, last_spin_streak = ? WHERE customer_id = ?')
            ->execute([$newBalance, $milestone, $customerId]);

        $pdo->prepare('INSERT INTO loyalty_point_logs (customer_id, points_change, balance_after, reason) VALUES (?, ?, ?, ?)')
            ->execute([$customerId, $ptsAwarded, $newBalance, "Day-{$milestone} Streak Spin & Win: {$rewardLabel}"]);

        $pdo->prepare(
            'INSERT INTO spin_wins (customer_id, streak_milestone, reward_type, reward_label, points_awarded, voucher_id)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$customerId, $milestone, $rewardType, $rewardLabel, $ptsAwarded, $voucherId]);

        $pdo->commit();
        return [
            'ok'           => true,
            'message'      => "You won: {$rewardLabel}",
            'reward_type'  => $rewardType,
            'reward_label' => $rewardLabel,
            'points_won'   => $ptsAwarded,
            'status'       => loyalty_get_status($pdo, $customerId),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'message' => 'Spin failed. Please try again.'];
    }
}

function loyalty_checkin(PDO $pdo, int $customerId): array
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            'SELECT points_balance, login_streak, last_checkin_date, signup_bonus_claimed
             FROM customers WHERE customer_id = ? FOR UPDATE'
        );
        $st->execute([$customerId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Customer not found.'];
        }

        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $lastDate = $row['last_checkin_date'] ?: null;
        if ($lastDate === $today) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Already checked in today! Come back tomorrow for 2x points.'];
        }

        $oldStreak = (int) ($row['login_streak'] ?? 0);
        $newStreak = ($lastDate === $yesterday) ? ($oldStreak + 1) : 1;
        $dailyPts = loyalty_streak_points($newStreak);
        $welcomePts = empty($row['signup_bonus_claimed']) ? LOYALTY_SIGNUP_BONUS : 0;
        $totalEarned = $dailyPts + $welcomePts;
        $newBalance = (int) $row['points_balance'] + $totalEarned;

        $pdo->prepare(
            'UPDATE customers
             SET points_balance = ?, login_streak = ?, last_checkin_date = ?, signup_bonus_claimed = 1
             WHERE customer_id = ?'
        )->execute([$newBalance, $newStreak, $today, $customerId]);

        $logStmt = $pdo->prepare(
            'INSERT INTO loyalty_point_logs (customer_id, points_change, balance_after, reason)
             VALUES (?, ?, ?, ?)'
        );
        if ($welcomePts > 0) {
            $logStmt->execute([$customerId, $welcomePts, (int) $row['points_balance'] + $welcomePts, 'First Login Welcome Bonus']);
        }
        $logStmt->execute([$customerId, $dailyPts, $newBalance, "Daily Check-in (Day {$newStreak} Streak)"]);

        $pdo->commit();
        return [
            'ok'            => true,
            'message'       => $welcomePts > 0
                ? "Welcome! +{$welcomePts} bonus + {$dailyPts} Day-{$newStreak} points!"
                : "Checked in! +{$dailyPts} points (Day {$newStreak} Streak)!",
            'earned_points' => $totalEarned,
            'status'        => loyalty_get_status($pdo, $customerId),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'message' => 'Check-in failed.'];
    }
}

function voucher_list_for_customer(PDO $pdo, ?int $customerId): array
{
    $now = date('Y-m-d H:i:s');
    $sql = "SELECT v.*,
                   (SELECT COUNT(*) FROM voucher_products vp WHERE vp.voucher_id = v.voucher_id) AS product_count";
    if ($customerId !== null && $customerId > 0) {
        $sql .= ",
                   cv.collected_at,
                   cv.used_at";
    }
    $sql .= " FROM vouchers v";
    if ($customerId !== null && $customerId > 0) {
        $sql .= " LEFT JOIN customer_vouchers cv ON cv.voucher_id = v.voucher_id AND cv.customer_id = ?";
    }
    $sql .= " WHERE v.is_active = 1
              AND (v.starts_at IS NULL OR v.starts_at <= ?)
              AND (v.ends_at IS NULL OR v.ends_at >= ?)
              AND (v.usage_limit IS NULL OR v.used_count < v.usage_limit)
              ORDER BY v.voucher_id DESC";

    $st = $pdo->prepare($sql);
    $params = [];
    if ($customerId !== null && $customerId > 0) {
        $params[] = $customerId;
    }
    $params[] = $now;
    $params[] = $now;
    $st->execute($params);

    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['voucher_id'] = (int) $r['voucher_id'];
        $r['discount_value'] = (float) $r['discount_value'];
        $r['min_order_npr'] = (float) $r['min_order_npr'];
        $r['max_discount_npr'] = $r['max_discount_npr'] !== null ? (float) $r['max_discount_npr'] : null;
        $r['product_count'] = (int) $r['product_count'];
        $r['is_collected'] = !empty($r['collected_at']);
        $r['is_used'] = !empty($r['used_at']);
    }
    return $rows;
}

function voucher_collect(PDO $pdo, int $voucherId, int $customerId): array
{
    $now = date('Y-m-d H:i:s');
    $st = $pdo->prepare(
        "SELECT * FROM vouchers
         WHERE voucher_id = ? AND is_active = 1
           AND (starts_at IS NULL OR starts_at <= ?)
           AND (ends_at IS NULL OR ends_at >= ?)
         LIMIT 1"
    );
    $st->execute([$voucherId, $now, $now]);
    $v = $st->fetch(PDO::FETCH_ASSOC);
    if (!$v) {
        return ['ok' => false, 'message' => 'Voucher not found or expired.'];
    }
    if ($v['usage_limit'] !== null && (int) $v['used_count'] >= (int) $v['usage_limit']) {
        return ['ok' => false, 'message' => 'Voucher usage limit reached.'];
    }

    $chk = $pdo->prepare('SELECT id FROM customer_vouchers WHERE voucher_id = ? AND customer_id = ? LIMIT 1');
    $chk->execute([$voucherId, $customerId]);
    if ($chk->fetchColumn()) {
        return ['ok' => true, 'message' => 'Voucher already in your wallet.'];
    }

    $pdo->prepare('INSERT INTO customer_vouchers (voucher_id, customer_id) VALUES (?, ?)')->execute([$voucherId, $customerId]);
    return ['ok' => true, 'message' => 'Voucher collected! Apply it at checkout.'];
}

/**
 * Validate a collected voucher against cart items.
 * $items: array of ['product_id' => int, 'line_total' => float]
 */
function voucher_validate_for_items(PDO $pdo, int $customerId, string $code, array $items, string $paymentType = 'pay_first'): array
{
    $code = strtoupper(trim($code));
    if ($code === '') {
        return ['ok' => false, 'message' => 'Voucher code is required.'];
    }

    $now = date('Y-m-d H:i:s');
    $st = $pdo->prepare(
        "SELECT v.*, cv.collected_at, cv.used_at
         FROM vouchers v
         LEFT JOIN customer_vouchers cv ON cv.voucher_id = v.voucher_id AND cv.customer_id = ?
         WHERE UPPER(v.code) = ? AND v.is_active = 1
           AND (v.starts_at IS NULL OR v.starts_at <= ?)
           AND (v.ends_at IS NULL OR v.ends_at >= ?)
         LIMIT 1"
    );
    $st->execute([$customerId, $code, $now, $now]);
    $v = $st->fetch(PDO::FETCH_ASSOC);
    if (!$v) {
        return ['ok' => false, 'message' => 'Invalid or expired voucher code.'];
    }
    if (empty($v['collected_at'])) {
        return ['ok' => false, 'message' => 'Please collect this voucher in Rewards & Vouchers before using it.'];
    }
    if (!empty($v['used_at'])) {
        return ['ok' => false, 'message' => 'You have already used this voucher.'];
    }
    if ($v['usage_limit'] !== null && (int) $v['used_count'] >= (int) $v['usage_limit']) {
        return ['ok' => false, 'message' => 'Voucher usage limit reached.'];
    }

    // Rule 1: Customer eligibility scope
    $scope = (string) ($v['customer_scope'] ?? 'all');
    if ($scope === 'new_users') {
        $ordCntStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE customer_id = ? AND order_status NOT IN ('cancelled','rto')");
        $ordCntStmt->execute([$customerId]);
        if ((int) $ordCntStmt->fetchColumn() > 0) {
            return ['ok' => false, 'message' => 'This voucher is valid for first-time orders only.'];
        }
    } elseif ($scope === 'min_streak') {
        $minDays = max(1, (int) ($v['min_streak_days'] ?? 1));
        $stStmt = $pdo->prepare('SELECT login_streak FROM customers WHERE customer_id = ? LIMIT 1');
        $stStmt->execute([$customerId]);
        if ((int) $stStmt->fetchColumn() < $minDays) {
            return ['ok' => false, 'message' => "Requires at least a {$minDays}-day daily login streak to use this voucher."];
        }
    }

    // Rule 2: Payment method rule
    $payRule = (string) ($v['payment_rule'] ?? 'any');
    if ($payRule === 'prepaid_only' && $paymentType === 'cod') {
        return ['ok' => false, 'message' => 'This voucher is only valid on Prepayment (QR / Wallet / Bank) orders.'];
    }
    if ($payRule === 'cod_only' && $paymentType !== 'cod') {
        return ['ok' => false, 'message' => 'This voucher is only valid on Cash on Delivery (COD) orders.'];
    }

    $vpStmt = $pdo->prepare('SELECT product_id FROM voucher_products WHERE voucher_id = ?');
    $vpStmt->execute([(int) $v['voucher_id']]);
    $allowedPids = array_map('intval', $vpStmt->fetchAll(PDO::FETCH_COLUMN));

    $eligibleSubtotal = 0.0;
    foreach ($items as $it) {
        $pid = (int) ($it['product_id'] ?? 0);
        if (!$allowedPids || in_array($pid, $allowedPids, true)) {
            $eligibleSubtotal += (float) ($it['line_total'] ?? 0);
        }
    }
    if ($eligibleSubtotal <= 0) {
        return ['ok' => false, 'message' => 'This voucher is not applicable to the products in your bag.'];
    }
    if ($eligibleSubtotal < (float) $v['min_order_npr']) {
        return ['ok' => false, 'message' => 'Minimum eligible spend of NPR ' . number_format((float) $v['min_order_npr'], 0) . ' required.'];
    }

    if ($v['discount_type'] === 'percent') {
        $discount = round($eligibleSubtotal * ((float) $v['discount_value'] / 100.0), 2);
        if ($v['max_discount_npr'] !== null && $discount > (float) $v['max_discount_npr']) {
            $discount = (float) $v['max_discount_npr'];
        }
    } else {
        $discount = min($eligibleSubtotal, (float) $v['discount_value']);
    }

    return [
        'ok'           => true,
        'voucher_id'   => (int) $v['voucher_id'],
        'code'         => (string) $v['code'],
        'discount_npr' => round($discount, 2),
    ];
}
