<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/image_helper.php';

class SellerController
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

    private function slugify(string $name, ?int $excludeId = null): string
    {
        $base = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-')) ?: 'product';
        $slug = $base;
        $i = 1;
        while (true) {
            $sql = 'SELECT 1 FROM products WHERE slug = ?' . ($excludeId ? ' AND product_id != ?' : '') . ' LIMIT 1';
            $stmt = $this->pdo->prepare($sql);
            $params = $excludeId ? [$slug, $excludeId] : [$slug];
            $stmt->execute($params);
            if (!$stmt->fetchColumn()) {
                return $slug;
            }
            $slug = $base . '-' . (++$i);
        }
    }

    public function dashboard(): void
    {
        $vid = $this->sellerId();

        $vStmt = $this->pdo->prepare('SELECT pending_balance, total_earnings, total_settled FROM vendors WHERE vendor_id = ? LIMIT 1');
        $vStmt->execute([$vid]);
        $v = $vStmt->fetch(PDO::FETCH_ASSOC) ?: ['pending_balance' => 0, 'total_earnings' => 0, 'total_settled' => 0];

        $ordCnt = $this->pdo->prepare('SELECT COUNT(DISTINCT order_id) FROM order_items WHERE vendor_id = ?');
        $ordCnt->execute([$vid]);

        $actProd = $this->pdo->prepare("SELECT COUNT(*) FROM products WHERE vendor_id = ? AND is_active = 1 AND approval_status = 'approved'");
        $actProd->execute([$vid]);

        $pendProd = $this->pdo->prepare("SELECT COUNT(*) FROM products WHERE vendor_id = ? AND approval_status = 'pending'");
        $pendProd->execute([$vid]);

        $ratStmt = $this->pdo->prepare(
            "SELECT AVG(r.rating) FROM product_reviews r
             JOIN products p ON p.product_id = r.product_id
             WHERE p.vendor_id = ? AND r.status = 'approved'"
        );
        $ratStmt->execute([$vid]);
        $avgRating = $ratStmt->fetchColumn();

        $salesStmt = $this->pdo->prepare(
            "SELECT DATE(o.created_at) AS date, SUM(oi.line_total_npr) AS total
             FROM order_items oi
             JOIN orders o ON o.order_id = oi.order_id
             WHERE oi.vendor_id = ? AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
               AND o.order_status != 'cancelled'
             GROUP BY DATE(o.created_at)
             ORDER BY date ASC"
        );
        $salesStmt->execute([$vid]);

        $psStmt = $this->pdo->prepare(
            "SELECT approval_status AS status, COUNT(*) AS count
             FROM products WHERE vendor_id = ? GROUP BY approval_status"
        );
        $psStmt->execute([$vid]);

        $setStmt = $this->pdo->prepare(
            'SELECT settlement_id, settlement_no, amount_npr, medium, status, created_at
             FROM settlements WHERE vendor_id = ? ORDER BY created_at DESC LIMIT 5'
        );
        $setStmt->execute([$vid]);

        json_success('Seller dashboard fetched.', [
            'kpis' => [
                'pending_balance_npr' => (float)$v['pending_balance'],
                'total_earnings_npr'  => (float)$v['total_earnings'],
                'total_settled_npr'   => (float)$v['total_settled'],
                'total_orders'        => (int)$ordCnt->fetchColumn(),
                'active_products'     => (int)$actProd->fetchColumn(),
                'pending_products'    => (int)$pendProd->fetchColumn(),
                'avg_rating'          => $avgRating !== null ? round((float)$avgRating, 2) : 0.0,
            ],
            'charts' => [
                'sales_last_30_days' => $salesStmt->fetchAll(PDO::FETCH_ASSOC),
                'product_status'     => $psStmt->fetchAll(PDO::FETCH_ASSOC),
            ],
            'recent_settlements' => $setStmt->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    public function products(): void
    {
        $vid = $this->sellerId();
        $status = trim((string)($_GET['approval_status'] ?? 'all'));
        $cat = trim((string)($_GET['category'] ?? ''));
        $q = trim((string)($_GET['q'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = ['p.vendor_id = :vid'];
        $params = [':vid' => $vid];
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $where[] = 'p.approval_status = :status';
            $params[':status'] = $status;
        }
        if ($cat !== '') {
            $where[] = '(c.slug = :cat OR c.category_id = :cat_id)';
            $params[':cat'] = $cat;
            $params[':cat_id'] = (int)$cat;
        }
        if ($q !== '') {
            $where[] = '(p.name LIKE :q OR p.sku LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        $whereSql = implode(' AND ', $where);

        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM products p JOIN categories c ON c.category_id = p.category_id WHERE $whereSql");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                    (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                     WHERE pi.product_id = p.product_id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
             FROM products p
             JOIN categories c ON c.category_id = p.category_id
             WHERE $whereSql
             ORDER BY p.created_at DESC
             LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $val) {
            $stmt->bindValue($k, $val);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['primary_image_url'] = image_full_url($r['primary_image']);
        }
        unset($r);

        json_success('Seller products fetched.', [
            'products'   => $rows,
            'pagination' => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function showProduct(int $productId): void
    {
        $vid = $this->sellerId();
        $stmt = $this->pdo->prepare(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug
             FROM products p JOIN categories c ON c.category_id = p.category_id
             WHERE p.product_id = ? AND p.vendor_id = ? LIMIT 1'
        );
        $stmt->execute([$productId, $vid]);
        $prod = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            json_error('Product not found.', 404);
        }
        $prod['images'] = format_api_product_images($this->pdo, $productId);
        json_success('Product fetched.', ['product' => $prod]);
    }

    public function createProduct(): void
    {
        $vid = $this->sellerId();
        $in = !empty($_POST) ? $_POST : get_json_input();

        $name = trim((string)($in['name'] ?? ''));
        $sku = trim((string)($in['sku'] ?? ''));
        $categoryId = (int)($in['category_id'] ?? 0);
        $price = (float)($in['price_npr'] ?? 0);
        $mrp = isset($in['mrp_npr']) && $in['mrp_npr'] !== '' ? (float)$in['mrp_npr'] : null;
        $offerPrice = isset($in['offer_price_npr']) && $in['offer_price_npr'] !== '' ? (float)$in['offer_price_npr'] : null;
        $stockQty = (int)($in['stock_qty'] ?? 0);
        $isWholesale = !empty($in['is_wholesale']) ? 1 : 0;
        $wsPrice = isset($in['wholesale_price_npr']) && $in['wholesale_price_npr'] !== '' ? (float)$in['wholesale_price_npr'] : null;
        $wsMinQty = (int)($in['wholesale_min_qty'] ?? 10);
        $genderRaw = (string)($in['gender'] ?? 'unisex');
        $gender = in_array($genderRaw, ['men', 'women', 'unisex'], true) ? $genderRaw : 'unisex';
        $paymentRaw = (string)($in['payment_mode'] ?? 'both');
        $paymentMode = in_array($paymentRaw, ['cod', 'pay_first', 'both'], true) ? $paymentRaw : 'both';

        $errors = [];
        if ($name === '') {
            $errors['name'] = 'name is required.';
        }
        if ($categoryId <= 0) {
            $errors['category_id'] = 'category_id is required.';
        }
        if ($price <= 0) {
            $errors['price_npr'] = 'price_npr must be greater than 0.';
        }
        if ($isWholesale && ($wsPrice === null || $wsPrice <= 0 || $wsMinQty < 1)) {
            $errors['wholesale_price_npr'] = 'wholesale_price_npr and wholesale_min_qty are required for wholesale.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $vcStmt = $this->pdo->prepare('SELECT * FROM vendor_categories WHERE vendor_id = ? AND category_id = ? LIMIT 1');
        $vcStmt->execute([$vid, $categoryId]);
        $vc = $vcStmt->fetch(PDO::FETCH_ASSOC);
        if (!$vc) {
            json_error('Category is not assigned to your seller account.', 403);
        }

        if ($vc['allowed_type'] === 'retail' && $isWholesale) {
            json_error('Only retail products are allowed in this category.', 400);
        }
        if ($vc['allowed_type'] === 'wholesale' && !$isWholesale) {
            json_error('Only wholesale products are allowed in this category.', 400);
        }

        $cntStmt = $this->pdo->prepare('SELECT COUNT(*) FROM products WHERE vendor_id = ? AND category_id = ? AND is_active = 1');
        $cntStmt->execute([$vid, $categoryId]);
        if ((int)$cntStmt->fetchColumn() >= (int)$vc['max_products']) {
            json_error('Maximum product limit (' . (int)$vc['max_products'] . ') reached for this category.', 400);
        }

        if ($sku !== '') {
            $skuChk = $this->pdo->prepare('SELECT 1 FROM products WHERE sku = ? LIMIT 1');
            $skuChk->execute([$sku]);
            if ($skuChk->fetchColumn()) {
                json_error('SKU already exists.', 409);
            }
        } else {
            $sku = 'TRK-' . strtoupper(bin2hex(random_bytes(4)));
        }

        $slug = $this->slugify($name);
        $this->pdo->prepare(
            "INSERT INTO products (
                vendor_id, category_id, sku, name, slug, description, product_type, gender,
                price_npr, mrp_npr, offer_price_npr, offer_start, offer_end,
                stock_qty, payment_mode, is_active, approval_status,
                is_wholesale, wholesale_price_npr, wholesale_min_qty, deal_tag, deal_ends_at
             ) VALUES (?, ?, ?, ?, ?, ?, 'item', ?, ?, ?, ?, ?, ?, ?, ?, 1, 'pending', ?, ?, ?, ?, ?)"
        )->execute([
            $vid,
            $categoryId,
            $sku,
            $name,
            $slug,
            trim((string)($in['description'] ?? '')),
            $gender,
            $price,
            $mrp,
            $offerPrice,
            !empty($in['offer_start']) ? $in['offer_start'] : null,
            !empty($in['offer_end']) ? $in['offer_end'] : null,
            max(0, $stockQty),
            $paymentMode,
            $isWholesale,
            $wsPrice,
            $wsMinQty,
            !empty($in['deal_tag']) ? trim((string)$in['deal_tag']) : null,
            !empty($in['deal_ends_at']) ? $in['deal_ends_at'] : null,
        ]);
        $productId = (int)$this->pdo->lastInsertId();

        if (!empty($_FILES['images'])) {
            $files = $_FILES['images'];
            $count = is_array($files['name']) ? min(5, count($files['name'])) : 1;
            for ($i = 0; $i < $count; $i++) {
                $f = is_array($files['name']) ? [
                    'name'     => $files['name'][$i],
                    'type'     => $files['type'][$i],
                    'tmp_name' => $files['tmp_name'][$i],
                    'error'    => $files['error'][$i],
                    'size'     => $files['size'][$i],
                ] : $files;
                if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    $up = upload_and_optimize_image($f, 'products');
                    $this->pdo->prepare(
                        'INSERT INTO product_images (product_id, image_path, image_webp, thumb_url, is_primary, sort_order)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    )->execute([$productId, $up['path'], $up['path'], $up['thumb'], $i === 0 ? 1 : 0, $i]);
                }
            }
        }

        $this->pdo->prepare(
            "INSERT INTO notifications (role, type, title, body, link)
             VALUES ('admin', 'product_pending', 'New seller product pending', ?, '/admin/product-review.php')"
        )->execute(["Product '{$name}' submitted for approval."]);

        $stmt = $this->pdo->prepare('SELECT * FROM products WHERE product_id = ? LIMIT 1');
        $stmt->execute([$productId]);

        json_response([
            'ok'      => true,
            'message' => 'Product submitted for approval',
            'product' => $stmt->fetch(PDO::FETCH_ASSOC),
        ], 201);
    }

    public function updateProduct(int $productId): void
    {
        $vid = $this->sellerId();
        $stmt = $this->pdo->prepare('SELECT * FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1');
        $stmt->execute([$productId, $vid]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            json_error('Product not found.', 404);
        }

        $in = !empty($_POST) ? $_POST : get_json_input();
        $name = trim((string)($in['name'] ?? $existing['name']));
        $price = isset($in['price_npr']) ? (float)$in['price_npr'] : (float)$existing['price_npr'];
        $stockQty = isset($in['stock_qty']) ? max(0, (int)$in['stock_qty']) : (int)$existing['stock_qty'];
        $desc = array_key_exists('description', $in) ? trim((string)$in['description']) : (string)$existing['description'];
        $newStatus = $existing['approval_status'] === 'rejected' ? 'pending' : $existing['approval_status'];

        $this->pdo->prepare(
            'UPDATE products SET name = ?, description = ?, price_npr = ?, stock_qty = ?, approval_status = ? WHERE product_id = ? AND vendor_id = ?'
        )->execute([$name, $desc, $price, $stockQty, $newStatus, $productId, $vid]);

        $stmt->execute([$productId, $vid]);
        json_response(['ok' => true, 'message' => 'Product updated', 'product' => $stmt->fetch(PDO::FETCH_ASSOC)]);
    }

    public function deleteProduct(int $productId): void
    {
        $vid = $this->sellerId();
        $upd = $this->pdo->prepare('UPDATE products SET is_active = 0 WHERE product_id = ? AND vendor_id = ?');
        $upd->execute([$productId, $vid]);
        if ($upd->rowCount() === 0) {
            json_error('Product not found.', 404);
        }
        json_response(['ok' => true, 'message' => 'Product deactivated']);
    }

    public function inventory(): void
    {
        $vid = $this->sellerId();
        $lowOnly = !empty($_GET['low_stock']);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = 'vendor_id = ?' . ($lowOnly ? ' AND stock_qty <= 5' : '');
        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM products WHERE $where");
        $cnt->execute([$vid]);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT product_id, name, sku, stock_qty, (stock_qty <= 5) AS low_stock
             FROM products WHERE $where ORDER BY stock_qty ASC LIMIT ? OFFSET ?"
        );
        $stmt->bindValue(1, $vid, PDO::PARAM_INT);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['low_stock'] = (bool)$r['low_stock'];
        }
        unset($r);

        json_success('Inventory fetched.', [
            'products'   => $rows,
            'pagination' => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function restock(): void
    {
        $vid = $this->sellerId();
        $data = get_json_input();
        $pid = (int)($data['product_id'] ?? 0);
        $qty = (int)($data['quantity'] ?? 0);
        $reason = trim((string)($data['reason'] ?? 'Seller restock via API'));

        if ($pid <= 0 || $qty <= 0) {
            json_error('Validation failed.', 422, ['quantity' => 'Valid product_id and positive quantity are required.']);
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT product_id, name, stock_qty FROM products WHERE product_id = ? AND vendor_id = ? FOR UPDATE');
            $stmt->execute([$pid, $vid]);
            $prod = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$prod) {
                $this->pdo->rollBack();
                json_error('Product not found.', 404);
            }

            $before = (int)$prod['stock_qty'];
            $after = $before + $qty;
            $this->pdo->prepare('UPDATE products SET stock_qty = ? WHERE product_id = ?')->execute([$after, $pid]);
            $this->pdo->prepare(
                "INSERT INTO inventory_logs (product_id, vendor_id, change_type, quantity_before, quantity_change, quantity_after, reason, created_by)
                 VALUES (?, ?, 'restock', ?, ?, ?, ?, ?)"
            )->execute([$pid, $vid, $before, $qty, $after, $reason, $this->sellerUserId()]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        json_response([
            'ok'      => true,
            'message' => 'Restocked',
            'product' => ['id' => $pid, 'name' => $prod['name'], 'stock_qty' => $after],
        ]);
    }

    public function orders(): void
    {
        $vid = $this->sellerId();
        $status = trim((string)($_GET['status'] ?? ''));
        if ($status === 'shipped') {
            $status = 'dispatched';
        }
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = 'oi.vendor_id = :vid';
        $params = [':vid' => $vid];
        if ($status !== '' && in_array($status, ['pending', 'confirmed', 'packed', 'dispatched', 'delivered', 'cancelled'], true)) {
            $where .= ' AND o.order_status = :st';
            $params[':st'] = $status;
        }

        $cnt = $this->pdo->prepare("SELECT COUNT(DISTINCT o.order_id) FROM orders o JOIN order_items oi ON oi.order_id = o.order_id WHERE $where");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT DISTINCT o.order_id, o.order_number AS order_no, o.ship_name AS customer_name,
                    o.total_npr, o.order_status, o.payment_status, o.courier_name, o.tracking_code, o.created_at
             FROM orders o
             JOIN order_items oi ON oi.order_id = o.order_id
             WHERE $where
             ORDER BY o.created_at DESC
             LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $itemStmt = $this->pdo->prepare(
            'SELECT order_item_id, product_id, product_name, quantity, unit_price_npr, line_total_npr, seller_earning_npr
             FROM order_items WHERE order_id = ? AND vendor_id = ?'
        );
        foreach ($orders as &$o) {
            $itemStmt->execute([(int)$o['order_id'], $vid]);
            $o['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($o);

        json_success('Seller orders fetched.', [
            'orders'     => $orders,
            'pagination' => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function updateOrderStatus(int $orderId): void
    {
        $vid = $this->sellerId();
        $data = get_json_input();
        $newStatus = strtolower(trim((string)($data['status'] ?? '')));
        if ($newStatus === 'shipped') {
            $newStatus = 'dispatched';
        }
        $courier = trim((string)($data['courier'] ?? ''));
        $trackingId = trim((string)($data['tracking_id'] ?? ''));

        $allowed = ['confirmed', 'packed', 'dispatched', 'delivered'];
        if (!in_array($newStatus, $allowed, true)) {
            json_error('Invalid status.', 422, ['status' => 'Allowed: confirmed, packed, dispatched/shipped, delivered.']);
        }

        $chk = $this->pdo->prepare(
            'SELECT o.order_id, o.order_status FROM orders o
             JOIN order_items oi ON oi.order_id = o.order_id
             WHERE o.order_id = ? AND oi.vendor_id = ? LIMIT 1'
        );
        $chk->execute([$orderId, $vid]);
        $order = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            json_error('Order not found.', 404);
        }

        $this->pdo->prepare(
            'UPDATE orders
             SET order_status = ?,
                 courier_name = COALESCE(NULLIF(?, ""), courier_name),
                 tracking_code = COALESCE(NULLIF(?, ""), tracking_code)
             WHERE order_id = ?'
        )->execute([$newStatus, $courier, $trackingId, $orderId]);

        if ($newStatus === 'delivered') {
            credit_order_seller_earnings($this->pdo, $orderId);
        }

        $this->pdo->prepare('INSERT INTO order_logs (order_id, note) VALUES (?, ?)')
            ->execute([$orderId, 'Status updated to ' . $newStatus . ' by seller.']);

        json_response(['ok' => true, 'message' => 'Status updated', 'order' => ['order_id' => $orderId, 'order_status' => $newStatus]]);
    }

    public function earnings(): void
    {
        $vid = $this->sellerId();
        $settled = isset($_GET['settled']) ? (int)$_GET['settled'] : null;
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = 'oi.vendor_id = :vid';
        $params = [':vid' => $vid];
        if ($settled === 0 || $settled === 1) {
            $where .= ' AND oi.is_settled = :set';
            $params[':set'] = $settled;
        }

        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM order_items oi WHERE $where");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT oi.*, o.order_number AS order_no, o.ship_name AS customer_name, o.created_at
             FROM order_items oi
             JOIN orders o ON o.order_id = oi.order_id
             WHERE $where ORDER BY o.created_at DESC LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $vStmt = $this->pdo->prepare('SELECT total_earnings, total_settled, pending_balance FROM vendors WHERE vendor_id = ? LIMIT 1');
        $vStmt->execute([$vid]);
        $v = $vStmt->fetch(PDO::FETCH_ASSOC) ?: ['total_earnings' => 0, 'total_settled' => 0, 'pending_balance' => 0];

        json_success('Earnings fetched.', [
            'items'      => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'summary'    => [
                'total_earnings'  => (float)$v['total_earnings'],
                'total_settled'   => (float)$v['total_settled'],
                'pending_balance' => (float)$v['pending_balance'],
            ],
            'pagination' => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function settlements(): void
    {
        $vid = $this->sellerId();
        $status = trim((string)($_GET['status'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = 'vendor_id = :vid';
        $params = [':vid' => $vid];
        if ($status !== '') {
            $where .= ' AND status = :st';
            $params[':st'] = $status;
        }

        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM settlements WHERE $where");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare("SELECT * FROM settlements WHERE $where ORDER BY created_at DESC LIMIT :lim OFFSET :off");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['proof_url'] = image_full_url($r['proof_path']);
        }
        unset($r);

        json_success('Settlements fetched.', [
            'settlements' => $rows,
            'pagination'  => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function showSettlement(int $settlementId): void
    {
        $vid = $this->sellerId();
        $stmt = $this->pdo->prepare('SELECT * FROM settlements WHERE settlement_id = ? AND vendor_id = ? LIMIT 1');
        $stmt->execute([$settlementId, $vid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            json_error('Settlement not found.', 404);
        }
        $row['proof_url'] = image_full_url($row['proof_path']);
        json_success('Settlement fetched.', ['settlement' => $row]);
    }

    public function confirmSettlement(int $settlementId): void
    {
        $vid = $this->sellerId();
        $stmt = $this->pdo->prepare('SELECT * FROM settlements WHERE settlement_id = ? AND vendor_id = ? LIMIT 1');
        $stmt->execute([$settlementId, $vid]);
        $s = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$s) {
            json_error('Settlement not found.', 404);
        }
        if ($s['status'] !== 'processing') {
            json_error('Only processing settlements can be confirmed.', 400);
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE settlements SET status = 'completed', seller_confirmed_at = NOW() WHERE settlement_id = ?")
                ->execute([$settlementId]);
            $this->pdo->prepare('UPDATE vendors SET total_settled = total_settled + ? WHERE vendor_id = ?')
                ->execute([(float)$s['amount_npr'], $vid]);
            $this->pdo->prepare("INSERT INTO notifications (role, type, title, body, link) VALUES ('admin', 'settlement_confirmed', 'Settlement confirmed', ?, '/admin/settlements.php')")
                ->execute(["Settlement {$s['settlement_no']} confirmed by seller."]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        json_response(['ok' => true, 'message' => 'Settlement confirmed']);
    }

    public function disputeSettlement(int $settlementId): void
    {
        $vid = $this->sellerId();
        $data = get_json_input();
        $reason = trim((string)($data['reason'] ?? ''));
        if ($reason === '') {
            json_error('Validation failed.', 422, ['reason' => 'reason is required.']);
        }

        $stmt = $this->pdo->prepare('SELECT * FROM settlements WHERE settlement_id = ? AND vendor_id = ? LIMIT 1');
        $stmt->execute([$settlementId, $vid]);
        $s = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$s) {
            json_error('Settlement not found.', 404);
        }
        if (!in_array($s['status'], ['processing', 'completed'], true)) {
            json_error('Cannot dispute settlement in current status.', 400);
        }

        $this->pdo->prepare("UPDATE settlements SET status = 'disputed', dispute_reason = ? WHERE settlement_id = ?")
            ->execute([$reason, $settlementId]);
        $this->pdo->prepare("INSERT INTO notifications (role, type, title, body, link) VALUES ('admin', 'settlement_disputed', 'Settlement disputed', ?, '/admin/settlements.php')")
            ->execute(["Settlement {$s['settlement_no']} disputed: {$reason}"]);

        json_response(['ok' => true, 'message' => 'Dispute raised']);
    }

    public function reviews(): void
    {
        $vid = $this->sellerId();
        $status = trim((string)($_GET['status'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = 'p.vendor_id = :vid';
        $params = [':vid' => $vid];
        if ($status !== '') {
            $where .= ' AND r.status = :st';
            $params[':st'] = $status;
        }

        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM product_reviews r JOIN products p ON p.product_id = r.product_id WHERE $where");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT r.*, p.name AS product_name FROM product_reviews r
             JOIN products p ON p.product_id = r.product_id
             WHERE $where ORDER BY r.created_at DESC LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        json_success('Seller reviews fetched.', [
            'reviews'    => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'pagination' => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function flagReview(int $reviewId): void
    {
        $vid = $this->sellerId();
        $data = get_json_input();
        $reason = trim((string)($data['reason'] ?? 'Flagged by seller'));

        $chk = $this->pdo->prepare(
            'SELECT r.review_id FROM product_reviews r JOIN products p ON p.product_id = r.product_id WHERE r.review_id = ? AND p.vendor_id = ? LIMIT 1'
        );
        $chk->execute([$reviewId, $vid]);
        if (!$chk->fetchColumn()) {
            json_error('Review not found.', 404);
        }

        $this->pdo->prepare("UPDATE product_reviews SET status = 'flagged' WHERE review_id = ?")->execute([$reviewId]);
        $this->pdo->prepare("INSERT INTO notifications (role, type, title, body, link) VALUES ('admin', 'review_flagged', 'Review flagged by seller', ?, '/admin/reviews.php')")
            ->execute(["Review #{$reviewId} flagged: {$reason}"]);

        json_response(['ok' => true, 'message' => 'Review flagged']);
    }

    public function profile(): void
    {
        $vid = $this->sellerId();
        $stmt = $this->pdo->prepare(
            'SELECT v.*, vu.email FROM vendors v JOIN vendor_users vu ON vu.vendor_id = v.vendor_id WHERE v.vendor_id = ? LIMIT 1'
        );
        $stmt->execute([$vid]);
        $vendor = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$vendor) {
            json_error('Vendor not found.', 404);
        }
        json_success('Profile fetched.', ['vendor' => $vendor]);
    }

    public function updateProfile(): void
    {
        $vid = $this->sellerId();
        $data = get_json_input();

        $stmt = $this->pdo->prepare('SELECT * FROM vendors WHERE vendor_id = ? LIMIT 1');
        $stmt->execute([$vid]);
        $v = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$v) {
            json_error('Vendor not found.', 404);
        }

        $this->pdo->prepare(
            'UPDATE vendors
             SET business_name = ?, bank_name = ?, bank_account_name = ?, bank_account_no = ?,
                 bank_branch = ?, connectips_id = ?, esewa_id = ?
             WHERE vendor_id = ?'
        )->execute([
            trim((string)($data['shop_name'] ?? $data['business_name'] ?? $v['business_name'])),
            trim((string)($data['bank_name'] ?? $v['bank_name'] ?? '')),
            trim((string)($data['bank_account_name'] ?? $v['bank_account_name'] ?? '')),
            trim((string)($data['bank_account_no'] ?? $v['bank_account_no'] ?? '')),
            trim((string)($data['bank_branch'] ?? $v['bank_branch'] ?? '')),
            trim((string)($data['connectips_id'] ?? $v['connectips_id'] ?? '')),
            trim((string)($data['esewa_id'] ?? $v['esewa_id'] ?? '')),
            $vid,
        ]);

        $stmt->execute([$vid]);
        json_response(['ok' => true, 'message' => 'Profile updated', 'vendor' => $stmt->fetch(PDO::FETCH_ASSOC)]);
    }

    public function notifications(): void
    {
        $vid = $this->sellerId();
        $uid = $this->sellerUserId();
        $unreadOnly = !empty($_GET['unread_only']);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = "(role = 'seller' AND (user_id IS NULL OR user_id = ? OR user_id = ?))" . ($unreadOnly ? ' AND is_read = 0' : '');
        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM notifications WHERE $where");
        $cnt->execute([$vid, $uid]);
        $total = (int)$cnt->fetchColumn();

        $unr = $this->pdo->prepare("SELECT COUNT(*) FROM notifications WHERE role = 'seller' AND (user_id IS NULL OR user_id = ? OR user_id = ?) AND is_read = 0");
        $unr->execute([$vid, $uid]);

        $stmt = $this->pdo->prepare("SELECT * FROM notifications WHERE $where ORDER BY created_at DESC LIMIT ? OFFSET ?");
        $stmt->bindValue(1, $vid, PDO::PARAM_INT);
        $stmt->bindValue(2, $uid, PDO::PARAM_INT);
        $stmt->bindValue(3, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(4, $offset, PDO::PARAM_INT);
        $stmt->execute();

        json_success('Notifications fetched.', [
            'notifications' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'unread_count'  => (int)$unr->fetchColumn(),
            'pagination'    => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function markNotificationRead(int $notificationId): void
    {
        $vid = $this->sellerId();
        $uid = $this->sellerUserId();
        $upd = $this->pdo->prepare(
            "UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND role = 'seller' AND (user_id IS NULL OR user_id = ? OR user_id = ?)"
        );
        $upd->execute([$notificationId, $vid, $uid]);
        if ($upd->rowCount() === 0) {
            json_error('Notification not found.', 404);
        }
        json_response(['ok' => true, 'message' => 'Marked as read']);
    }
}
