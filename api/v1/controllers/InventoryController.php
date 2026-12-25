<?php
declare(strict_types=1);

class InventoryController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    private function sellerId(): int
    {
        require_api_auth('seller');
        return (int)get_current_user_id();
    }

    private function sellerUserId(): int
    {
        $user = $GLOBALS['API_AUTH_USER'] ?? [];
        return (int)($user['user_id'] ?? $user['sub'] ?? 0);
    }

    public function summary(): void
    {
        $vid = $this->sellerId();
        $kpiStmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_skus,
                COALESCE(SUM(stock_qty), 0) AS total_units,
                SUM(CASE WHEN stock_qty > 0 AND stock_qty <= COALESCE(low_stock_threshold, 5) THEN 1 ELSE 0 END) AS low_stock,
                SUM(CASE WHEN stock_qty <= 0 THEN 1 ELSE 0 END) AS out_of_stock,
                COALESCE(SUM(stock_qty * COALESCE(cost_price_npr, price_npr)), 0) AS total_value
             FROM products
             WHERE vendor_id = ? AND is_active = 1"
        );
        $kpiStmt->execute([$vid]);
        $kpi = $kpiStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $expStmt = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT product_id)
             FROM inventory_batches
             WHERE vendor_id = ? AND quantity > 0 AND expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)"
        );
        $expStmt->execute([$vid]);

        $alStmt = $this->pdo->prepare("SELECT COUNT(*) FROM inventory_alerts WHERE vendor_id = ? AND resolved_at IS NULL");
        $alStmt->execute([$vid]);

        json_success('Inventory summary fetched.', [
            'total_skus'        => (int)($kpi['total_skus'] ?? 0),
            'total_units'       => (int)($kpi['total_units'] ?? 0),
            'low_stock'         => (int)($kpi['low_stock'] ?? 0),
            'out_of_stock'      => (int)($kpi['out_of_stock'] ?? 0),
            'expiring_soon'     => (int)$expStmt->fetchColumn(),
            'total_value'       => round((float)($kpi['total_value'] ?? 0), 2),
            'unresolved_alerts' => (int)$alStmt->fetchColumn(),
        ]);
    }

    public function index(): void
    {
        $vid = $this->sellerId();
        $filter = trim((string)($_GET['filter'] ?? ''));
        if ($filter === '' && !empty($_GET['low_stock'])) {
            $filter = 'low';
        }
        if (!in_array($filter, ['all', 'low', 'out', 'expiring', ''], true)) {
            $filter = 'all';
        }
        if ($filter === '') {
            $filter = 'all';
        }

        $q = trim((string)($_GET['q'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        // KPIs
        $kpiStmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_products,
                COALESCE(SUM(stock_qty), 0) AS total_stock_units,
                SUM(CASE WHEN stock_qty > 0 AND stock_qty <= COALESCE(low_stock_threshold, 5) THEN 1 ELSE 0 END) AS low_stock_count,
                SUM(CASE WHEN stock_qty <= 0 THEN 1 ELSE 0 END) AS out_of_stock_count,
                COALESCE(SUM(GREATEST(stock_qty, 0) * COALESCE(cost_price_npr, price_npr)), 0) AS inventory_value_npr
             FROM products
             WHERE vendor_id = ? AND is_active = 1"
        );
        $kpiStmt->execute([$vid]);
        $kpiRow = $kpiStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $expStmt = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT b.product_id)
             FROM inventory_batches b
             JOIN products p ON p.product_id = b.product_id
             WHERE b.vendor_id = ? AND p.is_active = 1 AND b.quantity > 0
               AND b.expiry_date IS NOT NULL AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)"
        );
        $expStmt->execute([$vid]);
        $expiringCount = (int)$expStmt->fetchColumn();

        $alertStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM inventory_alerts WHERE vendor_id = ? AND resolved_at IS NULL"
        );
        $alertStmt->execute([$vid]);
        $openAlertsCount = (int)$alertStmt->fetchColumn();

        // Filter query
        $where = ['p.vendor_id = :vid', 'p.is_active = 1'];
        $params = [':vid' => $vid];

        if ($q !== '') {
            $where[] = '(p.name LIKE :q1 OR p.sku LIKE :q2)';
            $params[':q1'] = '%' . $q . '%';
            $params[':q2'] = '%' . $q . '%';
        }

        if ($filter === 'low') {
            $where[] = 'p.stock_qty > 0 AND p.stock_qty <= COALESCE(p.low_stock_threshold, 5)';
        } elseif ($filter === 'out') {
            $where[] = 'p.stock_qty <= 0';
        } elseif ($filter === 'expiring') {
            $where[] = "EXISTS (
                SELECT 1 FROM inventory_batches ib
                WHERE ib.product_id = p.product_id AND ib.quantity > 0
                  AND ib.expiry_date IS NOT NULL AND ib.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
            )";
        }

        $whereSql = implode(' AND ', $where);
        $cntStmt = $this->pdo->prepare("SELECT COUNT(*) FROM products p WHERE $whereSql");
        $cntStmt->execute($params);
        $total = (int)$cntStmt->fetchColumn();

        $sql = "SELECT p.product_id, p.name, p.sku, p.stock_qty,
                       COALESCE(p.low_stock_threshold, 5) AS low_stock_threshold,
                       COALESCE(p.reorder_point, 10) AS reorder_point,
                       p.price_npr, p.cost_price_npr,
                       COALESCE(p.track_inventory, 1) AS track_inventory,
                       COALESCE(p.allow_backorder, 0) AS allow_backorder,
                       (p.stock_qty <= COALESCE(p.low_stock_threshold, 5)) AS low_stock,
                       (p.stock_qty <= 0) AS out_of_stock,
                       (SELECT MIN(ib.expiry_date) FROM inventory_batches ib
                        WHERE ib.product_id = p.product_id AND ib.quantity > 0 AND ib.expiry_date IS NOT NULL) AS nearest_expiry,
                       (SELECT COUNT(*) FROM inventory_batches ib
                        WHERE ib.product_id = p.product_id AND ib.quantity > 0) AS batch_count,
                       (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                        WHERE pi.product_id = p.product_id
                        ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.image_id ASC LIMIT 1) AS primary_image
                FROM products p
                WHERE $whereSql
                ORDER BY p.stock_qty ASC, p.product_id DESC
                LIMIT :lim OFFSET :off";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['product_id'];
            $r['product_id'] = (int)$r['product_id'];
            $r['stock_qty'] = (int)$r['stock_qty'];
            $r['low_stock_threshold'] = (int)$r['low_stock_threshold'];
            $r['reorder_point'] = (int)$r['reorder_point'];
            $r['price_npr'] = (float)$r['price_npr'];
            $r['cost_price_npr'] = $r['cost_price_npr'] !== null ? (float)$r['cost_price_npr'] : null;
            $r['track_inventory'] = (bool)$r['track_inventory'];
            $r['allow_backorder'] = (bool)$r['allow_backorder'];
            $r['low_stock'] = (bool)$r['low_stock'];
            $r['out_of_stock'] = (bool)$r['out_of_stock'];
            $r['batch_count'] = (int)$r['batch_count'];
            $r['primary_image'] = image_full_url($r['primary_image'] ?? null);
        }
        unset($r);

        json_success('Inventory fetched.', [
            'kpis' => [
                'total_products'      => (int)($kpiRow['total_products'] ?? 0),
                'total_stock_units'   => (int)($kpiRow['total_stock_units'] ?? 0),
                'low_stock_count'     => (int)($kpiRow['low_stock_count'] ?? 0),
                'out_of_stock_count'  => (int)($kpiRow['out_of_stock_count'] ?? 0),
                'expiring_soon_count' => $expiringCount,
                'open_alerts_count'   => $openAlertsCount,
                'inventory_value_npr' => round((float)($kpiRow['inventory_value_npr'] ?? 0), 2),
            ],
            'products'   => $rows,
            'pagination' => [
                'total'    => $total,
                'pages'    => max(1, (int)ceil($total / $perPage)),
                'page'     => $page,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function restock(): void
    {
        $vid = $this->sellerId();
        $data = get_json_input();
        $pid = (int)($data['product_id'] ?? 0);
        $qty = (int)($data['quantity'] ?? 0);
        $batchNo = trim((string)($data['batch_no'] ?? ''));
        $costPrice = isset($data['cost_price_npr']) && $data['cost_price_npr'] !== '' ? (float)$data['cost_price_npr'] : null;
        $expiryDate = trim((string)($data['expiry_date'] ?? ''));
        $notes = trim((string)($data['notes'] ?? ($data['reason'] ?? 'Seller restock via API')));

        if ($pid <= 0 || $qty <= 0) {
            json_error('Validation failed.', 422, ['quantity' => 'Valid product_id and positive quantity are required.']);
        }
        if ($expiryDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiryDate)) {
            json_error('Validation failed.', 422, ['expiry_date' => 'expiry_date must be YYYY-MM-DD.']);
        }
        if ($batchNo === '') {
            $batchNo = 'BATCH-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT product_id, name, stock_qty, COALESCE(low_stock_threshold, 5) AS low_stock_threshold
                 FROM products WHERE product_id = ? AND vendor_id = ? FOR UPDATE'
            );
            $stmt->execute([$pid, $vid]);
            $prod = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$prod) {
                $this->pdo->rollBack();
                json_error('Product not found.', 404);
            }

            $before = (int)$prod['stock_qty'];
            $after = $before + $qty;
            $threshold = (int)$prod['low_stock_threshold'];

            if ($costPrice !== null && $costPrice > 0) {
                $this->pdo->prepare('UPDATE products SET stock_qty = ?, cost_price_npr = ? WHERE product_id = ?')
                    ->execute([$after, $costPrice, $pid]);
            } else {
                $this->pdo->prepare('UPDATE products SET stock_qty = ? WHERE product_id = ?')
                    ->execute([$after, $pid]);
            }

            $this->pdo->prepare(
                'INSERT INTO inventory_batches (product_id, vendor_id, batch_no, quantity, cost_price_npr, expiry_date, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $pid,
                $vid,
                $batchNo,
                $qty,
                $costPrice,
                $expiryDate !== '' ? $expiryDate : null,
                $notes !== '' ? $notes : null,
            ]);
            $batchId = (int)$this->pdo->lastInsertId();

            $this->pdo->prepare(
                "INSERT INTO inventory_logs (product_id, vendor_id, change_type, quantity_before, quantity_change, quantity_after, reason, created_by)
                 VALUES (?, ?, 'restock', ?, ?, ?, ?, ?)"
            )->execute([$pid, $vid, $before, $qty, $after, $notes !== '' ? $notes : 'Restock', $this->sellerUserId()]);

            if ($after > 0) {
                $this->pdo->prepare(
                    "UPDATE inventory_alerts SET resolved_at = NOW()
                     WHERE product_id = ? AND vendor_id = ? AND alert_type = 'out_of_stock' AND resolved_at IS NULL"
                )->execute([$pid, $vid]);
            }
            if ($after > $threshold) {
                $this->pdo->prepare(
                    "UPDATE inventory_alerts SET resolved_at = NOW()
                     WHERE product_id = ? AND vendor_id = ? AND alert_type = 'low_stock' AND resolved_at IS NULL"
                )->execute([$pid, $vid]);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        json_success('Restocked.', [
            'product' => ['id' => $pid, 'name' => $prod['name'], 'stock_qty' => $after],
            'batch'   => [
                'id'             => $batchId,
                'batch_no'       => $batchNo,
                'quantity'       => $qty,
                'cost_price_npr' => $costPrice,
                'expiry_date'    => $expiryDate !== '' ? $expiryDate : null,
            ],
        ]);
    }

    public function adjust(): void
    {
        $vid = $this->sellerId();
        $data = get_json_input();
        $pid = (int)($data['product_id'] ?? 0);
        $qty = (int)($data['quantity'] ?? ($data['quantity_change'] ?? 0));
        $reason = trim((string)($data['reason'] ?? 'Manual stock adjustment'));

        if ($pid <= 0 || $qty === 0) {
            json_error('Validation failed.', 422, ['quantity' => 'Valid product_id and non-zero quantity are required.']);
        }
        if ($reason === '') {
            $reason = 'Manual stock adjustment';
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT product_id, name, stock_qty, COALESCE(low_stock_threshold, 5) AS low_stock_threshold,
                        COALESCE(allow_backorder, 0) AS allow_backorder
                 FROM products WHERE product_id = ? AND vendor_id = ? FOR UPDATE'
            );
            $stmt->execute([$pid, $vid]);
            $prod = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$prod) {
                $this->pdo->rollBack();
                json_error('Product not found.', 404);
            }

            $before = (int)$prod['stock_qty'];
            $after = $before + $qty;
            if ($after < 0 && !(bool)$prod['allow_backorder']) {
                $this->pdo->rollBack();
                json_error('Insufficient stock for adjustment.', 422, ['quantity' => 'Resulting stock cannot be negative.']);
            }
            $after = max(0, $after);
            $threshold = (int)$prod['low_stock_threshold'];

            $this->pdo->prepare('UPDATE products SET stock_qty = ? WHERE product_id = ?')->execute([$after, $pid]);
            $this->pdo->prepare(
                "INSERT INTO inventory_logs (product_id, vendor_id, change_type, quantity_before, quantity_change, quantity_after, reason, created_by)
                 VALUES (?, ?, 'manual_adjust', ?, ?, ?, ?, ?)"
            )->execute([$pid, $vid, $before, $qty, $after, $reason, $this->sellerUserId()]);

            // Sync alerts
            if ($after <= 0) {
                $this->ensureAlert($pid, $vid, 'out_of_stock', $threshold);
            } elseif ($after <= $threshold) {
                $this->ensureAlert($pid, $vid, 'low_stock', $threshold);
            } else {
                $this->pdo->prepare(
                    "UPDATE inventory_alerts SET resolved_at = NOW()
                     WHERE product_id = ? AND vendor_id = ? AND alert_type IN ('low_stock', 'out_of_stock') AND resolved_at IS NULL"
                )->execute([$pid, $vid]);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        json_success('Stock adjusted.', [
            'product' => ['id' => $pid, 'name' => $prod['name'], 'stock_qty' => $after],
        ]);
    }

    private function ensureAlert(int $productId, int $vendorId, string $alertType, int $threshold): void
    {
        $chk = $this->pdo->prepare(
            "SELECT id FROM inventory_alerts
             WHERE product_id = ? AND vendor_id = ? AND alert_type = ? AND resolved_at IS NULL
             LIMIT 1"
        );
        $chk->execute([$productId, $vendorId, $alertType]);
        if (!$chk->fetchColumn()) {
            $this->pdo->prepare(
                "INSERT INTO inventory_alerts (product_id, vendor_id, alert_type, threshold)
                 VALUES (?, ?, ?, ?)"
            )->execute([$productId, $vendorId, $alertType, $threshold]);
        }
    }

    public function history(int $productId): void
    {
        $vid = $this->sellerId();
        $pStmt = $this->pdo->prepare(
            'SELECT product_id, name, sku, stock_qty, COALESCE(low_stock_threshold, 5) AS low_stock_threshold
             FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1'
        );
        $pStmt->execute([$productId, $vid]);
        $prod = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            json_error('Product not found.', 404);
        }

        $logStmt = $this->pdo->prepare(
            'SELECT log_id AS id, change_type, quantity_before, quantity_change, quantity_after, reason, created_at
             FROM inventory_logs
             WHERE product_id = ?
             ORDER BY created_at DESC, log_id DESC
             LIMIT 50'
        );
        $logStmt->execute([$productId]);

        $batchStmt = $this->pdo->prepare(
            'SELECT id, batch_no, quantity, cost_price_npr, expiry_date, received_at, notes
             FROM inventory_batches
             WHERE product_id = ?
             ORDER BY received_at DESC, id DESC
             LIMIT 50'
        );
        $batchStmt->execute([$productId]);

        json_success('Inventory history fetched.', [
            'product' => [
                'id'                  => (int)$prod['product_id'],
                'name'                => $prod['name'],
                'sku'                 => $prod['sku'],
                'stock_qty'           => (int)$prod['stock_qty'],
                'low_stock_threshold' => (int)$prod['low_stock_threshold'],
            ],
            'logs'    => $logStmt->fetchAll(PDO::FETCH_ASSOC),
            'batches' => $batchStmt->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    public function alerts(): void
    {
        $vid = $this->sellerId();
        $status = trim((string)($_GET['status'] ?? 'open'));
        $where = 'a.vendor_id = ?';
        if ($status === 'open') {
            $where .= ' AND a.resolved_at IS NULL';
        } elseif ($status === 'resolved') {
            $where .= ' AND a.resolved_at IS NOT NULL';
        }

        $stmt = $this->pdo->prepare(
            "SELECT a.id, a.product_id, a.alert_type, a.threshold, a.triggered_at, a.resolved_at,
                    p.name AS product_name, p.sku, p.stock_qty
             FROM inventory_alerts a
             JOIN products p ON p.product_id = a.product_id
             WHERE $where
             ORDER BY a.resolved_at IS NULL DESC, a.triggered_at DESC
             LIMIT 100"
        );
        $stmt->execute([$vid]);
        $alerts = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($alerts as &$a) {
            $a['id'] = (int)$a['id'];
            $a['product_id'] = (int)$a['product_id'];
            $a['threshold'] = (int)$a['threshold'];
            $a['stock_qty'] = (int)$a['stock_qty'];
            $a['is_resolved'] = $a['resolved_at'] !== null;
        }
        unset($a);

        json_success('Inventory alerts fetched.', ['alerts' => $alerts]);
    }

    public function resolveAlert(int $alertId): void
    {
        $vid = $this->sellerId();
        $upd = $this->pdo->prepare(
            'UPDATE inventory_alerts SET resolved_at = NOW() WHERE id = ? AND vendor_id = ? AND resolved_at IS NULL'
        );
        $upd->execute([$alertId, $vid]);
        if ($upd->rowCount() === 0) {
            json_error('Alert not found or already resolved.', 404);
        }
        json_success('Alert resolved.');
    }

    public function updateThreshold(int $productId): void
    {
        $vid = $this->sellerId();
        $data = get_json_input();
        $threshold = isset($data['low_stock_threshold']) ? max(0, (int)$data['low_stock_threshold']) : null;
        $reorderPoint = isset($data['reorder_point']) ? max(0, (int)$data['reorder_point']) : null;

        if ($threshold === null && $reorderPoint === null) {
            json_error('Validation failed.', 422, ['low_stock_threshold' => 'Provide low_stock_threshold or reorder_point.']);
        }

        $chk = $this->pdo->prepare('SELECT product_id, low_stock_threshold, reorder_point FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1');
        $chk->execute([$productId, $vid]);
        $prod = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            json_error('Product not found.', 404);
        }

        $newThreshold = $threshold ?? (int)$prod['low_stock_threshold'];
        $newReorder = $reorderPoint ?? (int)$prod['reorder_point'];

        $this->pdo->prepare(
            'UPDATE products SET low_stock_threshold = ?, reorder_point = ? WHERE product_id = ? AND vendor_id = ?'
        )->execute([$newThreshold, $newReorder, $productId, $vid]);

        json_success('Threshold updated.', [
            'product_id'          => $productId,
            'low_stock_threshold' => $newThreshold,
            'reorder_point'       => $newReorder,
        ]);
    }
}
