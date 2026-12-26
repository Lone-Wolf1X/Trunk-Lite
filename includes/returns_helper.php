<?php
declare(strict_types=1);

require_once __DIR__ . '/product_helpers.php';

function create_return_case(PDO $pdo, int $orderId, array $data, int $actorId, string $actorRole = 'admin'): array
{
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_id = ? LIMIT 1');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return ['ok' => false, 'message' => 'Order not found.'];
    }

    $returnType = ($data['return_type'] ?? 'customer_return') === 'rto' ? 'rto' : 'customer_return';
    $reason = trim((string) ($data['reason'] ?? ''));
    if ($reason === '') {
        return ['ok' => false, 'message' => 'Return reason is required.'];
    }

    $refundAmount = max(0.0, round((float) ($data['refund_amount_npr'] ?? $order['total_npr']), 2));
    $vendorStmt = $pdo->prepare('SELECT vendor_id FROM order_items WHERE order_id = ? AND vendor_id IS NOT NULL LIMIT 1');
    $vendorStmt->execute([$orderId]);
    $vendorId = $vendorStmt->fetchColumn();

    $ins = $pdo->prepare(
        'INSERT INTO order_returns
         (order_id, vendor_id, customer_id, return_type, reason, status, refund_amount_npr, refund_status, admin_notes)
         VALUES (?, ?, ?, ?, ?, "requested", ?, ?, ?)'
    );
    $ins->execute([
        $orderId,
        $vendorId ? (int) $vendorId : null,
        !empty($order['customer_id']) ? (int) $order['customer_id'] : null,
        $returnType,
        $reason,
        $refundAmount,
        $refundAmount > 0 ? 'pending' : 'none',
        trim((string) ($data['admin_notes'] ?? '')) ?: null,
    ]);
    $returnId = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO order_logs (order_id, admin_id, note) VALUES (?, ?, ?)')
        ->execute([$orderId, $actorRole === 'admin' ? $actorId : null, "Return case #{$returnId} opened ({$returnType}): {$reason}"]);

    if (function_exists('audit_log')) {
        @audit_log($pdo, $actorId, $actorRole, 'return_case_created', 'order_returns', $returnId, "Order {$order['order_number']} return opened");
    }

    return ['ok' => true, 'return_id' => $returnId, 'message' => "Return case #{$returnId} created."];
}

function process_return_reconciliation(PDO $pdo, int $returnId, array $input, int $adminId): array
{
    $st = $pdo->prepare(
        'SELECT r.*, o.order_number, o.order_status, o.payment_status, o.total_npr
         FROM order_returns r
         JOIN orders o ON o.order_id = r.order_id
         WHERE r.return_id = ? LIMIT 1'
    );
    $st->execute([$returnId]);
    $ret = $st->fetch(PDO::FETCH_ASSOC);
    if (!$ret) {
        return ['ok' => false, 'message' => 'Return case not found.'];
    }

    $condition = (string) ($input['item_condition'] ?? $ret['item_condition']);
    $allowedCond = ['pending_inspection', 'resellable', 'damaged', 'not_returned', 'invalid_claim'];
    if (!in_array($condition, $allowedCond, true)) {
        $condition = 'pending_inspection';
    }

    $status = (string) ($input['status'] ?? $ret['status']);
    $allowedStatus = ['requested', 'approved', 'item_received', 'rejected', 'refunded', 'closed'];
    if (!in_array($status, $allowedStatus, true)) {
        $status = $ret['status'];
    }

    $refundStatus = (string) ($input['refund_status'] ?? $ret['refund_status']);
    $allowedRefund = ['none', 'pending', 'processed', 'rejected'];
    if (!in_array($refundStatus, $allowedRefund, true)) {
        $refundStatus = $ret['refund_status'];
    }

    $refundAmount = max(0.0, round((float) ($input['refund_amount_npr'] ?? $ret['refund_amount_npr']), 2));
    $refundRef = trim((string) ($input['refund_ref'] ?? $ret['refund_ref'] ?? ''));
    $adminNotes = trim((string) ($input['admin_notes'] ?? $ret['admin_notes'] ?? ''));
    $wantRestock = !empty($input['restock_inventory']) && $condition === 'resellable';
    $wantReverseEarning = !empty($input['reverse_seller_earning']) && !in_array($condition, ['not_returned', 'invalid_claim'], true);

    if (in_array($condition, ['not_returned', 'invalid_claim'], true)) {
        $status = 'rejected';
        $refundStatus = 'rejected';
        $refundAmount = 0.0;
        $wantRestock = false;
        $wantReverseEarning = false;
    } elseif ($refundStatus === 'processed' && $status !== 'refunded') {
        $status = 'refunded';
    }

    $orderId = (int) $ret['order_id'];
    $orderNo = (string) $ret['order_number'];

    $pdo->beginTransaction();
    try {
        $restocked = (int) $ret['inventory_restocked'];
        if ($wantRestock && $restocked === 0) {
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
                if (($it['product_type'] ?? '') === 'hamper') {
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
                    "Return #{$returnId} ({$orderNo}) restocked as resellable",
                    $adminId,
                ]);
            }
            $restocked = 1;
        }

        $reversed = (int) $ret['seller_earning_reversed'];
        if ($wantReverseEarning && $reversed === 0) {
            $eStmt = $pdo->prepare(
                'SELECT vendor_id, COALESCE(SUM(seller_earning_npr), 0) AS earn
                 FROM order_items
                 WHERE order_id = ? AND vendor_id IS NOT NULL AND earnings_credited = 1
                 GROUP BY vendor_id'
            );
            $eStmt->execute([$orderId]);
            $vRows = $eStmt->fetchAll(PDO::FETCH_ASSOC);
            $updV = $pdo->prepare(
                'UPDATE vendors
                 SET pending_balance = GREATEST(0, pending_balance - ?),
                     total_earnings = GREATEST(0, total_earnings - ?)
                 WHERE vendor_id = ?'
            );
            foreach ($vRows as $vr) {
                $amt = (float) $vr['earn'];
                if ($amt > 0) {
                    $updV->execute([$amt, $amt, (int) $vr['vendor_id']]);
                }
            }
            $reversed = 1;
        }

        if ($refundStatus === 'processed') {
            $pdo->prepare("UPDATE orders SET payment_status = 'refunded' WHERE order_id = ? AND payment_status = 'verified'")
                ->execute([$orderId]);
        }

        $pdo->prepare(
            'UPDATE order_returns
             SET item_condition = ?, status = ?, refund_amount_npr = ?, refund_status = ?, refund_ref = ?,
                 inventory_restocked = ?, seller_earning_reversed = ?, admin_notes = ?,
                 inspected_by = ?, inspected_at = NOW()
             WHERE return_id = ?'
        )->execute([
            $condition,
            $status,
            $refundAmount,
            $refundStatus,
            $refundRef !== '' ? $refundRef : null,
            $restocked,
            $reversed,
            $adminNotes !== '' ? $adminNotes : null,
            $adminId,
            $returnId,
        ]);

        $note = "Return #{$returnId} reconciled: condition={$condition}, status={$status}, refund={$refundStatus}"
            . ($restocked ? ', stock_restocked' : '')
            . ($reversed ? ', seller_earning_reversed' : '');
        $pdo->prepare('INSERT INTO order_logs (order_id, admin_id, note) VALUES (?, ?, ?)')
            ->execute([$orderId, $adminId, $note]);

        if (function_exists('audit_log')) {
            @audit_log($pdo, $adminId, 'admin', 'return_reconciled', 'order_returns', $returnId, $note);
        }

        $pdo->commit();
        return ['ok' => true, 'message' => "Return #{$returnId} updated ({$condition} · {$status})."];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('process_return_reconciliation error: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not update return reconciliation: ' . $e->getMessage()];
    }
}
