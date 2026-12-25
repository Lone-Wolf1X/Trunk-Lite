<?php
declare(strict_types=1);

/**
 * Check stock levels and batch expirations for a product and create/resolve inventory alerts.
 */
function check_and_trigger_inventory_alerts(PDO $pdo, int $productId): void
{
    $stmt = $pdo->prepare(
        'SELECT product_id, vendor_id, stock_qty, low_stock_threshold, track_inventory
         FROM products
         WHERE product_id = ?
         LIMIT 1'
    );
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if (!$product || (int) $product['track_inventory'] === 0) {
        return;
    }

    $vendorId = $product['vendor_id'] !== null ? (int) $product['vendor_id'] : null;
    $stock = (int) $product['stock_qty'];
    $threshold = max(1, (int) $product['low_stock_threshold']);

    if ($stock <= 0) {
        _resolve_open_alert($pdo, $productId, 'low_stock');
        _ensure_open_alert($pdo, $productId, $vendorId, 'out_of_stock', 0);
    } elseif ($stock <= $threshold) {
        _resolve_open_alert($pdo, $productId, 'out_of_stock');
        _ensure_open_alert($pdo, $productId, $vendorId, 'low_stock', $threshold);
    } else {
        _resolve_open_alert($pdo, $productId, 'out_of_stock');
        _resolve_open_alert($pdo, $productId, 'low_stock');
    }

    // Check expiring batches within 30 days
    $expStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM inventory_batches
         WHERE product_id = ?
           AND quantity > 0
           AND expiry_date IS NOT NULL
           AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)'
    );
    $expStmt->execute([$productId]);
    $expCount = (int) $expStmt->fetchColumn();

    if ($expCount > 0) {
        _ensure_open_alert($pdo, $productId, $vendorId, 'expiry_soon', 30);
    } else {
        _resolve_open_alert($pdo, $productId, 'expiry_soon');
    }
}

function _ensure_open_alert(PDO $pdo, int $productId, ?int $vendorId, string $alertType, int $threshold): void
{
    $chk = $pdo->prepare(
        'SELECT id FROM inventory_alerts
         WHERE product_id = ? AND alert_type = ? AND resolved_at IS NULL
         LIMIT 1'
    );
    $chk->execute([$productId, $alertType]);
    if ($chk->fetchColumn()) {
        return;
    }

    $ins = $pdo->prepare(
        'INSERT INTO inventory_alerts (product_id, vendor_id, alert_type, threshold, triggered_at)
         VALUES (?, ?, ?, ?, NOW())'
    );
    $ins->execute([$productId, $vendorId, $alertType, $threshold]);

    if ($vendorId !== null && $vendorId > 0) {
        $pStmt = $pdo->prepare('SELECT name, stock_qty FROM products WHERE product_id = ? LIMIT 1');
        $pStmt->execute([$productId]);
        $pRow = $pStmt->fetch();
        $pName = $pRow ? (string) $pRow['name'] : "Product #{$productId}";
        $qty = $pRow ? (int) $pRow['stock_qty'] : 0;

        if ($alertType === 'out_of_stock') {
            $title = 'Out of Stock Alert';
            $body = "{$pName} is out of stock.";
        } elseif ($alertType === 'expiry_soon') {
            $title = 'Batch Expiring Soon';
            $body = "{$pName} has a batch expiring within 30 days.";
        } else {
            $title = 'Low Stock Alert';
            $body = "{$pName} is low on stock ({$qty} left).";
        }

        if (function_exists('notify_panel')) {
            @notify_panel('seller', $vendorId, 'inventory_alert', $title, $body, '/seller/inventory-alerts.php');
        }
        if (is_file(__DIR__ . '/../api/v1/helpers/fcm_helper.php')) {
            require_once __DIR__ . '/../api/v1/helpers/fcm_helper.php';
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vendorId, 'seller', $title, $body, ['link' => '/seller/inventory/alerts']);
            }
        }
    }
}

function _resolve_open_alert(PDO $pdo, int $productId, string $alertType): void
{
    $upd = $pdo->prepare(
        'UPDATE inventory_alerts
         SET resolved_at = NOW()
         WHERE product_id = ? AND alert_type = ? AND resolved_at IS NULL'
    );
    $upd->execute([$productId, $alertType]);
}

/**
 * Transactionally adjust product stock, record inventory_logs, optionally add an inventory_batch,
 * and trigger/resolve inventory alerts.
 */
function adjust_product_stock(
    PDO $pdo,
    int $productId,
    ?int $vendorId,
    int $delta,
    string $changeType,
    string $reason,
    ?int $createdBy,
    ?array $batchData = null
): array {
    $allowedTypes = ['restock', 'order', 'manual_adjust', 'return'];
    if (!in_array($changeType, $allowedTypes, true)) {
        $changeType = $delta >= 0 ? 'restock' : 'manual_adjust';
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }

    try {
        if ($vendorId !== null) {
            $st = $pdo->prepare('SELECT product_id, vendor_id, name, stock_qty FROM products WHERE product_id = ? AND vendor_id = ? FOR UPDATE');
            $st->execute([$productId, $vendorId]);
        } else {
            $st = $pdo->prepare('SELECT product_id, vendor_id, name, stock_qty FROM products WHERE product_id = ? FOR UPDATE');
            $st->execute([$productId]);
        }
        $prod = $st->fetch();
        if (!$prod) {
            throw new RuntimeException('Product not found or access denied.');
        }

        $actualVendorId = $prod['vendor_id'] !== null ? (int) $prod['vendor_id'] : $vendorId;
        $before = (int) $prod['stock_qty'];
        $after = max(0, $before + $delta);
        $actualChange = $after - $before;

        $pdo->prepare('UPDATE products SET stock_qty = ? WHERE product_id = ?')
            ->execute([$after, $productId]);

        if ($batchData !== null && isset($batchData['cost_price_npr']) && (float) $batchData['cost_price_npr'] > 0) {
            $pdo->prepare('UPDATE products SET cost_price_npr = ? WHERE product_id = ?')
                ->execute([(float) $batchData['cost_price_npr'], $productId]);
        }

        $pdo->prepare(
            'INSERT INTO inventory_logs (product_id, vendor_id, change_type, quantity_before, quantity_change, quantity_after, reason, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $productId,
            $actualVendorId,
            $changeType,
            $before,
            $actualChange,
            $after,
            $reason !== '' ? $reason : null,
            $createdBy,
        ]);

        if ($batchData !== null && $actualChange > 0 && !empty($batchData['batch_no'])) {
            $costPrice = isset($batchData['cost_price_npr']) && $batchData['cost_price_npr'] !== ''
                ? (float) $batchData['cost_price_npr']
                : null;
            $expiryDate = !empty($batchData['expiry_date']) ? (string) $batchData['expiry_date'] : null;
            $notes = !empty($batchData['notes']) ? (string) $batchData['notes'] : null;

            $pdo->prepare(
                'INSERT INTO inventory_batches (product_id, vendor_id, batch_no, quantity, cost_price_npr, expiry_date, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $productId,
                $actualVendorId,
                trim((string) $batchData['batch_no']),
                $actualChange,
                $costPrice,
                $expiryDate,
                $notes,
            ]);
        }

        check_and_trigger_inventory_alerts($pdo, $productId);

        if ($ownTx) {
            $pdo->commit();
        }

        return [
            'product_id' => $productId,
            'name' => (string) $prod['name'],
            'before' => $before,
            'after' => $after,
            'change' => $actualChange,
        ];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
