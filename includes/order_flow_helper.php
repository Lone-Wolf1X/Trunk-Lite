<?php
declare(strict_types=1);

require_once __DIR__ . '/product_helpers.php';
require_once __DIR__ . '/tracking_helper.php';

$fcmHelperPath = dirname(__DIR__) . '/api/v1/helpers/fcm_helper.php';
if (file_exists($fcmHelperPath) && !function_exists('send_fcm_to_user')) {
    require_once $fcmHelperPath;
}

function order_flow_notify_customer(PDO $pdo, array $order, string $type, string $title, string $body): void
{
    if (empty($order['customer_id'])) {
        return;
    }
    $customerId = (int) $order['customer_id'];
    $orderId = (int) $order['order_id'];
    $link = '/order/' . $orderId;
    try {
        $pdo->prepare(
            "INSERT INTO notifications (user_id, role, type, title, body, link)
             VALUES (?, 'customer', ?, ?, ?, ?)"
        )->execute([$customerId, $type, $title, $body, $link]);

        if (function_exists('send_fcm_to_user')) {
            send_fcm_to_user($pdo, $customerId, 'customer', $title, $body, [
                'type'     => $type,
                'order_id' => (string) $orderId,
                'link'     => $link,
            ]);
        }
    } catch (Throwable $e) {
        error_log('order_flow_notify_customer error: ' . $e->getMessage());
    }
}

function order_flow_notify_sellers(PDO $pdo, int $orderId, string $type, string $title, string $body): void
{
    try {
        $stmt = $pdo->prepare('SELECT DISTINCT vendor_id FROM order_items WHERE order_id = ? AND vendor_id IS NOT NULL');
        $stmt->execute([$orderId]);
        $vendorIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $link = '/seller/order-view.php?id=' . $orderId;

        $ins = $pdo->prepare(
            "INSERT INTO notifications (user_id, role, type, title, body, link)
             VALUES (?, 'seller', ?, ?, ?, ?)"
        );
        foreach ($vendorIds as $vid) {
            $vid = (int) $vid;
            $ins->execute([$vid, $type, $title, $body, $link]);
            if (function_exists('send_fcm_to_user')) {
                send_fcm_to_user($pdo, $vid, 'seller', $title, $body, [
                    'type'     => $type,
                    'order_id' => (string) $orderId,
                    'link'     => $link,
                ]);
            }
        }
    } catch (Throwable $e) {
        error_log('order_flow_notify_sellers error: ' . $e->getMessage());
    }
}

function order_transition(
    PDO $pdo,
    int $orderId,
    string $newStatus,
    ?int $changedBy,
    string $role,
    ?string $reason = null,
    array $extra = []
): array {
    $newStatus = strtolower(trim($newStatus));
    if ($newStatus === 'shipped') {
        $newStatus = 'dispatched';
    } elseif ($newStatus === 'returned') {
        $newStatus = 'rto';
    }

    $allowedStatuses = ['pending', 'confirmed', 'packed', 'dispatched', 'delivered', 'cancelled', 'rto'];
    if (!in_array($newStatus, $allowedStatuses, true)) {
        return ['ok' => false, 'status' => '', 'message' => 'Invalid target order status.'];
    }

    $role = in_array($role, ['customer', 'seller', 'admin', 'system'], true) ? $role : 'system';

    $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_id = ? LIMIT 1');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return ['ok' => false, 'status' => '', 'message' => 'Order not found.'];
    }

    $oldStatus = (string) $order['order_status'];
    $confirmPayment = !empty($extra['confirm_payment']) || ($role === 'admin' && $newStatus === 'confirmed' && $order['payment_type'] === 'pay_first' && $order['payment_status'] !== 'verified');

    if ($oldStatus === $newStatus && !$confirmPayment) {
        return ['ok' => false, 'status' => $oldStatus, 'message' => "Order is already {$newStatus}."];
    }

    $transitions = [
        'pending'    => ['confirmed', 'packed', 'cancelled'],
        'confirmed'  => ['packed', 'dispatched', 'cancelled'],
        'packed'     => ['dispatched', 'cancelled'],
        'dispatched' => ['delivered', 'rto', 'cancelled'],
        'delivered'  => ['rto'],
        'cancelled'  => [],
        'rto'        => [],
    ];

    if ($oldStatus !== $newStatus && !in_array($newStatus, $transitions[$oldStatus] ?? [], true)) {
        return ['ok' => false, 'status' => $oldStatus, 'message' => "Cannot transition order from {$oldStatus} to {$newStatus}."];
    }

    $effectivePaymentStatus = $confirmPayment ? 'verified' : (string) $order['payment_status'];
    if (
        $order['payment_type'] === 'pay_first'
        && in_array($newStatus, ['packed', 'dispatched', 'delivered'], true)
        && $effectivePaymentStatus !== 'verified'
    ) {
        return ['ok' => false, 'status' => $oldStatus, 'message' => 'Payment must be verified before ' . $newStatus . '.'];
    }

    $courier = trim((string) ($extra['courier_name'] ?? $extra['courier'] ?? $order['courier_name'] ?? ''));
    $trackingCode = trim((string) ($extra['tracking_code'] ?? $extra['tracking_id'] ?? $order['tracking_code'] ?? ''));
    $manualUrl = trim((string) ($extra['tracking_url'] ?? $order['tracking_url'] ?? ''));
    $deliveryEstimate = trim((string) ($extra['delivery_estimate'] ?? $order['delivery_estimate'] ?? ''));

    if ($newStatus === 'dispatched') {
        if ($courier === '' || $trackingCode === '') {
            return ['ok' => false, 'status' => $oldStatus, 'message' => 'Courier name and tracking code are required to dispatch.'];
        }
        if ($manualUrl === '') {
            $manualUrl = build_tracking_url($courier, $trackingCode, '');
        }
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }

    try {
        $sets = ['order_status = ?'];
        $params = [$newStatus];

        if ($confirmPayment) {
            $sets[] = "payment_status = 'verified'";
            $sets[] = 'payment_confirmed_at = NOW()';
            $sets[] = 'payment_confirmed_by = ?';
            $params[] = $changedBy;
        }

        if ($courier !== '') {
            $sets[] = 'courier_name = ?';
            $params[] = $courier;
        }
        if ($trackingCode !== '') {
            $sets[] = 'tracking_code = ?';
            $params[] = $trackingCode;
        }
        if ($manualUrl !== '') {
            $sets[] = 'tracking_url = ?';
            $params[] = $manualUrl;
        }
        if ($deliveryEstimate !== '') {
            $sets[] = 'delivery_estimate = ?';
            $params[] = $deliveryEstimate;
        }

        if ($newStatus === 'packed') {
            $sets[] = 'packed_at = NOW()';
            $sets[] = 'packed_by = ?';
            $params[] = $changedBy;
        } elseif ($newStatus === 'dispatched') {
            $sets[] = 'shipped_at = NOW()';
            $sets[] = 'shipped_by = ?';
            $params[] = $changedBy;
        } elseif ($newStatus === 'delivered') {
            $sets[] = 'delivered_at = NOW()';
            $sets[] = 'delivered_by = ?';
            $params[] = $changedBy;
        } elseif ($newStatus === 'cancelled') {
            $sets[] = 'cancelled_at = NOW()';
            $sets[] = 'cancelled_by = ?';
            $params[] = $changedBy;
            $sets[] = 'cancellation_reason = ?';
            $params[] = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
            if ($order['payment_status'] === 'verified') {
                $sets[] = "payment_status = 'refunded'";
            }
        }

        $params[] = $orderId;
        $sql = 'UPDATE orders SET ' . implode(', ', $sets) . ' WHERE order_id = ?';
        $pdo->prepare($sql)->execute($params);

        $orderNo = (string) $order['order_number'];

        // Side effects per status
        if ($newStatus === 'confirmed') {
            order_flow_notify_customer($pdo, $order, 'order_status', 'Order Confirmed', "Your order {$orderNo} has been confirmed.");
            order_flow_notify_sellers($pdo, $orderId, 'order_confirmed', 'Order Confirmed', "Order {$orderNo} is confirmed and ready to pack.");
            if (is_file(__DIR__ . '/sms_helper.php')) {
                require_once __DIR__ . '/sms_helper.php';
                @send_trunk_sms((string) ($order['ship_phone'] ?? ''), "TRUNK: Your order {$orderNo} is confirmed! Track: https://nextgeninnovations.com.np/trunk/track.php");
            }
        } elseif ($newStatus === 'packed') {
            order_flow_notify_customer($pdo, $order, 'order_status', 'Order Packed', "Your order {$orderNo} has been packed and is ready for dispatch.");
        } elseif ($newStatus === 'dispatched') {
            add_tracking_event(
                $pdo,
                $orderId,
                'picked',
                'Dispatched via ' . $courier,
                'Tracking ID: ' . $trackingCode,
                null,
                'manual',
                null
            );
            order_flow_notify_customer($pdo, $order, 'order_status', 'Order Dispatched', "Your order {$orderNo} was dispatched via {$courier} (Tracking: {$trackingCode}).");
            if (is_file(__DIR__ . '/sms_helper.php')) {
                require_once __DIR__ . '/sms_helper.php';
                @send_trunk_sms((string) ($order['ship_phone'] ?? ''), "TRUNK: Order {$orderNo} shipped via {$courier}. Tracking: {$trackingCode}");
            }
        } elseif ($newStatus === 'delivered') {
            // Guard earnings credit with order_events_log
            $chkLog = $pdo->prepare("SELECT 1 FROM order_events_log WHERE order_id = ? AND event_type = 'earnings_credited' LIMIT 1");
            $chkLog->execute([$orderId]);
            if (!$chkLog->fetchColumn()) {
                $eStmt = $pdo->prepare(
                    'SELECT vendor_id, COALESCE(SUM(seller_earning_npr), 0) AS total_earn
                     FROM order_items
                     WHERE order_id = ? AND vendor_id IS NOT NULL AND earnings_credited = 0
                     GROUP BY vendor_id'
                );
                $eStmt->execute([$orderId]);
                $vendorRows = $eStmt->fetchAll(PDO::FETCH_ASSOC);

                $updVendor = $pdo->prepare('UPDATE vendors SET total_earnings = total_earnings + ?, pending_balance = pending_balance + ? WHERE vendor_id = ?');
                foreach ($vendorRows as $vr) {
                    $amt = (float) $vr['total_earn'];
                    if ($amt > 0) {
                        $updVendor->execute([$amt, $amt, (int) $vr['vendor_id']]);
                    }
                }
                $pdo->prepare('UPDATE order_items SET earnings_credited = 1 WHERE order_id = ? AND vendor_id IS NOT NULL')
                    ->execute([$orderId]);

                $pdo->prepare("INSERT INTO order_events_log (order_id, event_type, event_data, created_by) VALUES (?, 'earnings_credited', ?, ?)")
                    ->execute([$orderId, json_encode(['vendors' => $vendorRows], JSON_UNESCAPED_UNICODE), $changedBy]);
            }

            add_tracking_event(
                $pdo,
                $orderId,
                'delivered',
                'Order Delivered',
                "Order {$orderNo} marked as delivered.",
                null,
                'manual',
                null
            );
            order_flow_notify_customer($pdo, $order, 'order_status', 'Order Delivered', "Your order {$orderNo} has been delivered! Thank you for shopping with TRUNK.");
            order_flow_notify_sellers($pdo, $orderId, 'order_delivered', 'Order Delivered', "Order {$orderNo} has been delivered and earnings credited.");
            if (is_file(__DIR__ . '/sms_helper.php')) {
                require_once __DIR__ . '/sms_helper.php';
                @send_trunk_sms((string) ($order['ship_phone'] ?? ''), "TRUNK: Order {$orderNo} delivered! Thank you for shopping Made in Nepal.");
            }
        } elseif (($newStatus === 'cancelled' || $newStatus === 'rto') && !in_array($oldStatus, ['cancelled', 'rto'], true)) {
            // Restore stock and log inventory_logs
            $itemsStmt = $pdo->prepare(
                'SELECT oi.product_id, oi.vendor_id, oi.quantity, p.stock_qty, p.product_type
                 FROM order_items oi
                 JOIN products p ON p.product_id = oi.product_id
                 WHERE oi.order_id = ?'
            );
            $itemsStmt->execute([$orderId]);
            $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

            restore_order_stock($pdo, $orderId);

            $insInv = $pdo->prepare(
                "INSERT INTO inventory_logs (product_id, vendor_id, change_type, quantity_before, quantity_change, quantity_after, reason, created_by)
                 VALUES (?, ?, 'return', ?, ?, ?, ?, ?)"
            );
            foreach ($items as $it) {
                if ($it['product_type'] === 'hamper') {
                    continue;
                }
                $before = (int) $it['stock_qty'];
                $qty = (int) $it['quantity'];
                $insInv->execute([
                    (int) $it['product_id'],
                    $it['vendor_id'] !== null ? (int) $it['vendor_id'] : null,
                    $before,
                    $qty,
                    $before + $qty,
                    ucfirst($newStatus) . ' order ' . $orderNo,
                    $changedBy,
                ]);
            }

            $title = $newStatus === 'cancelled' ? 'Order Cancelled' : 'Order Returned (RTO)';
            $body = "Order {$orderNo} was {$newStatus}" . ($reason ? ": {$reason}" : '.');
            order_flow_notify_customer($pdo, $order, 'order_status', $title, $body);
            order_flow_notify_sellers($pdo, $orderId, 'order_' . $newStatus, $title, $body);
        }

        // Record status history
        $pdo->prepare(
            'INSERT INTO order_status_history (order_id, old_status, new_status, changed_by, changed_by_role, reason)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$orderId, $oldStatus, $newStatus, $changedBy, $role, $reason]);

        // Record event log
        $pdo->prepare(
            "INSERT INTO order_events_log (order_id, event_type, event_data, created_by)
             VALUES (?, 'status_changed', ?, ?)"
        )->execute([
            $orderId,
            json_encode([
                'old_status'      => $oldStatus,
                'new_status'      => $newStatus,
                'role'            => $role,
                'reason'          => $reason,
                'confirm_payment' => $confirmPayment,
            ], JSON_UNESCAPED_UNICODE),
            $changedBy,
        ]);

        // Backward-compatible order_logs entry
        $logNote = ucfirst($role) . " updated status to {$newStatus}" . ($reason ? " ({$reason})" : '');
        $pdo->prepare('INSERT INTO order_logs (order_id, admin_id, note) VALUES (?, ?, ?)')
            ->execute([$orderId, $role === 'admin' ? $changedBy : null, $logNote]);

        if ($ownTx) {
            $pdo->commit();
        }

        return ['ok' => true, 'status' => $newStatus, 'message' => "Order {$orderNo} updated to {$newStatus}."];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('order_transition error: ' . $e->getMessage());
        return ['ok' => false, 'status' => $oldStatus, 'message' => $e->getMessage()];
    }
}

function order_verify_payment(
    PDO $pdo,
    int $paymentId,
    int $adminId,
    string $note = '',
    bool $alsoConfirmOrder = false,
    ?int $expectedOrderId = null
): array {
    $sql = 'SELECT p.*, o.order_id, o.customer_id, o.order_number, o.order_status, o.payment_status, o.total_npr AS order_total_npr
            FROM payments p
            JOIN orders o ON p.order_id = o.order_id
            WHERE p.payment_id = ?';
    $params = [$paymentId];
    if ($expectedOrderId !== null) {
        $sql .= ' AND p.order_id = ?';
        $params[] = $expectedOrderId;
    }
    $sql .= ' LIMIT 1';

    $pStmt = $pdo->prepare($sql);
    $pStmt->execute($params);
    $pay = $pStmt->fetch(PDO::FETCH_ASSOC);
    if (!$pay) {
        return ['ok' => false, 'order_id' => 0, 'message' => 'Payment record not found.'];
    }

    $orderId = (int) $pay['order_id'];
    $orderNo = (string) $pay['order_number'];

    if (abs((float) $pay['amount_npr'] - (float) $pay['order_total_npr']) > 0.01) {
        return [
            'ok'       => false,
            'order_id' => $orderId,
            'message'  => sprintf(
                'Amount mismatch: Paid %s does not equal Order Total %s. Cannot verify.',
                money($pay['amount_npr']),
                money($pay['order_total_npr'])
            ),
        ];
    }

    $txnRef = trim((string) ($pay['txn_ref'] ?? ''));
    if ($txnRef !== '') {
        $dupStmt = $pdo->prepare(
            'SELECT p.payment_id, o.order_number
             FROM payments p
             JOIN orders o ON p.order_id = o.order_id
             WHERE p.txn_ref = ? AND p.payment_id <> ?
             LIMIT 1'
        );
        $dupStmt->execute([$txnRef, $paymentId]);
        $dup = $dupStmt->fetch(PDO::FETCH_ASSOC);
        if ($dup) {
            return [
                'ok'       => false,
                'order_id' => $orderId,
                'message'  => "Duplicate transaction reference '{$txnRef}' detected! Already used on Order {$dup['order_number']}. Verification blocked.",
            ];
        }
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE payments SET verified_by = ?, verified_at = NOW() WHERE payment_id = ?')
            ->execute([$adminId, $paymentId]);
        $pdo->prepare("UPDATE orders SET payment_status = 'verified', payment_confirmed_at = NOW(), payment_confirmed_by = ? WHERE order_id = ?")
            ->execute([$adminId, $orderId]);

        $logNote = 'Payment #' . $paymentId . ' verified' . ($txnRef !== '' ? " (ref: {$txnRef})" : '') . ($note !== '' ? " — {$note}" : '');
        $pdo->prepare('INSERT INTO order_logs (order_id, admin_id, note) VALUES (?, ?, ?)')
            ->execute([$orderId, $adminId, $logNote]);

        $pdo->prepare("INSERT INTO order_events_log (order_id, event_type, event_data, created_by) VALUES (?, 'payment_verified', ?, ?)")
            ->execute([$orderId, json_encode(['payment_id' => $paymentId, 'txn_ref' => $txnRef, 'note' => $note], JSON_UNESCAPED_UNICODE), $adminId]);

        order_flow_notify_customer($pdo, $pay, 'payment_verified', 'Payment Verified', "Payment for order {$orderNo} has been verified.");

        if ($alsoConfirmOrder && $pay['order_status'] === 'pending') {
            $res = order_transition($pdo, $orderId, 'confirmed', $adminId, 'admin', $note !== '' ? $note : 'Payment verified & order confirmed');
            if (!$res['ok']) {
                throw new RuntimeException($res['message']);
            }
            $pdo->commit();
            return ['ok' => true, 'order_id' => $orderId, 'confirmed' => true, 'message' => "Payment verified and Order {$orderNo} confirmed! Customer & seller notified."];
        }

        $pdo->commit();
        return ['ok' => true, 'order_id' => $orderId, 'confirmed' => false, 'message' => "Payment verified for Order {$orderNo}. Next step: Confirm order to notify customer & seller."];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('order_verify_payment error: ' . $e->getMessage());
        return ['ok' => false, 'order_id' => $orderId, 'message' => 'Failed to verify payment.'];
    }
}

function order_reject_payment(
    PDO $pdo,
    int $paymentId,
    int $adminId,
    string $note = '',
    ?int $expectedOrderId = null
): array {
    $sql = 'SELECT p.*, o.order_id, o.customer_id, o.order_number
            FROM payments p
            JOIN orders o ON p.order_id = o.order_id
            WHERE p.payment_id = ?';
    $params = [$paymentId];
    if ($expectedOrderId !== null) {
        $sql .= ' AND p.order_id = ?';
        $params[] = $expectedOrderId;
    }
    $sql .= ' LIMIT 1';

    $pStmt = $pdo->prepare($sql);
    $pStmt->execute($params);
    $pay = $pStmt->fetch(PDO::FETCH_ASSOC);
    if (!$pay) {
        return ['ok' => false, 'order_id' => 0, 'message' => 'Payment record not found.'];
    }

    $orderId = (int) $pay['order_id'];
    $orderNo = (string) $pay['order_number'];

    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE payments SET verified_by = ?, verified_at = NOW() WHERE payment_id = ?')
            ->execute([$adminId, $paymentId]);
        $pdo->prepare("UPDATE orders SET payment_status = 'rejected' WHERE order_id = ?")
            ->execute([$orderId]);

        $logNote = 'Payment #' . $paymentId . ' rejected' . ($note !== '' ? " — {$note}" : '');
        $pdo->prepare('INSERT INTO order_logs (order_id, admin_id, note) VALUES (?, ?, ?)')
            ->execute([$orderId, $adminId, $logNote]);

        $pdo->prepare("INSERT INTO order_events_log (order_id, event_type, event_data, created_by) VALUES (?, 'payment_rejected', ?, ?)")
            ->execute([$orderId, json_encode(['payment_id' => $paymentId, 'note' => $note], JSON_UNESCAPED_UNICODE), $adminId]);

        order_flow_notify_customer($pdo, $pay, 'payment_rejected', 'Payment Proof Rejected', "Payment proof for order {$orderNo} was rejected" . ($note !== '' ? ": {$note}" : '. Please re-upload a valid voucher.'));

        $pdo->commit();
        return ['ok' => true, 'order_id' => $orderId, 'message' => "Payment rejected for Order {$orderNo}."];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('order_reject_payment error: ' . $e->getMessage());
        return ['ok' => false, 'order_id' => $orderId, 'message' => 'Failed to reject payment.'];
    }
}
