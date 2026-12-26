<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/image_helper.php';
require_once dirname(__DIR__, 3) . '/includes/order_flow_helper.php';
require_once dirname(__DIR__, 3) . '/includes/bulk_validator.php';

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

        $salesRows = $salesStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($salesRows as &$sr) {
            $sr['total'] = (float) ($sr['total'] ?? 0);
        }
        unset($sr);

        $psRows = $psStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($psRows as &$pr) {
            $pr['count'] = (int) ($pr['count'] ?? 0);
        }
        unset($pr);

        $setRows = $setStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($setRows as &$stRow) {
            $stRow['settlement_id'] = (int) ($stRow['settlement_id'] ?? 0);
            $stRow['amount_npr'] = (float) ($stRow['amount_npr'] ?? 0);
        }
        unset($stRow);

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
                'sales_last_30_days' => $salesRows,
                'product_status'     => $psRows,
            ],
            'recent_settlements' => $setRows,
        ]);
    }

    public function categories(): void
    {
        $vid = $this->sellerId();
        $cats = get_vendor_allowed_categories($this->pdo, $vid);
        $tax = resolve_seller_tax($this->pdo, $vid, '');
        json_success('Assigned categories fetched.', [
            'categories' => $cats,
            'tax_info' => [
                'is_vat_registered' => $tax['is_vat_registered'],
                'pan_no' => $tax['pan_no'],
                'vat_no' => $tax['vat_no'],
                'default_tax_type' => $tax['tax_type'],
                'default_vat_rate' => $tax['vat_rate'],
            ],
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
        if (in_array($status, ['draft', 'returned', 'pending', 'approved', 'rejected'], true)) {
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
        $prod['pricing_tiers'] = get_product_pricing_tiers($this->pdo, $productId);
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
        $targetStatus = (($in['approval_status'] ?? $in['submit_mode'] ?? 'pending') === 'draft') ? 'draft' : 'pending';
        $taxResolved = resolve_seller_tax($this->pdo, $vid, (string)($in['tax_type'] ?? ''));
        if (!empty($taxResolved['error'])) {
            json_error((string)$taxResolved['error'], 422);
        }
        if ($taxResolved['tax_type'] === 'vat_exclusive' && $price > 0) {
            $price = round($price * 1.13, 2);
        }

        $errors = [];
        if ($name === '') {
            $errors['name'] = 'Product name is required.';
        }
        if ($categoryId <= 0 && $targetStatus === 'draft') {
            $defCat = $this->pdo->prepare('SELECT category_id FROM vendor_categories WHERE vendor_id = ? LIMIT 1');
            $defCat->execute([$vid]);
            $categoryId = (int)($defCat->fetchColumn() ?: 0);
        }
        if ($categoryId <= 0) {
            $errors['category_id'] = 'category_id is required.';
        }
        if ($targetStatus !== 'draft') {
            if ($price <= 0) {
                $errors['price_npr'] = 'price_npr must be greater than 0 before submitting.';
            }
            $descCheck = trim((string)($in['description'] ?? ''));
            if ($descCheck === '') {
                $errors['description'] = 'Description is required before submitting for review.';
            }
            if ($isWholesale && ($wsPrice === null || $wsPrice <= 0 || $wsMinQty < 1)) {
                $errors['wholesale_price_npr'] = 'wholesale_price_npr and wholesale_min_qty are required for wholesale.';
            }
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
                stock_qty, payment_mode, tax_type, vat_rate, is_active, approval_status,
                is_wholesale, wholesale_price_npr, wholesale_min_qty, deal_tag, deal_ends_at
             ) VALUES (?, ?, ?, ?, ?, ?, 'item', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?)"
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
            $taxResolved['tax_type'],
            $taxResolved['vat_rate'],
            $targetStatus,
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

        if ($targetStatus === 'pending') {
            $this->pdo->prepare(
                "INSERT INTO notifications (role, type, title, body, link)
                 VALUES ('admin', 'product_pending', 'New seller product pending', ?, '/admin/product-review.php?id=' . ?)"
            )->execute(["Product '{$name}' submitted for approval.", $productId]);
        }

        $stmt = $this->pdo->prepare('SELECT * FROM products WHERE product_id = ? LIMIT 1');
        $stmt->execute([$productId]);

        json_response([
            'ok'      => true,
            'message' => $targetStatus === 'draft' ? 'Product saved as draft' : 'Product submitted for approval',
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
        $categoryId = isset($in['category_id']) ? (int)$in['category_id'] : (int)$existing['category_id'];
        if ($categoryId !== (int)$existing['category_id']) {
            $vcChk = $this->pdo->prepare('SELECT 1 FROM vendor_categories WHERE vendor_id = ? AND category_id = ? LIMIT 1');
            $vcChk->execute([$vid, $categoryId]);
            if (!$vcChk->fetchColumn()) {
                json_error('Category is not assigned to your seller account.', 403);
            }
        }
        $price = isset($in['price_npr']) ? (float)$in['price_npr'] : (float)$existing['price_npr'];
        $mrp = array_key_exists('mrp_npr', $in) ? ($in['mrp_npr'] !== '' && $in['mrp_npr'] !== null ? (float)$in['mrp_npr'] : null) : $existing['mrp_npr'];
        $offer = array_key_exists('offer_price_npr', $in) ? ($in['offer_price_npr'] !== '' && $in['offer_price_npr'] !== null ? (float)$in['offer_price_npr'] : null) : $existing['offer_price_npr'];
        $stockQty = isset($in['stock_qty']) ? max(0, (int)$in['stock_qty']) : (int)$existing['stock_qty'];
        $desc = array_key_exists('description', $in) ? trim((string)$in['description']) : (string)$existing['description'];
        $paymentRaw = (string)($in['payment_mode'] ?? $existing['payment_mode'] ?? 'both');
        $paymentMode = in_array($paymentRaw, ['cod', 'pay_first', 'both'], true) ? $paymentRaw : 'both';
        $taxType = (string)($in['tax_type'] ?? $existing['tax_type'] ?? 'non_vat');
        $taxResolved = resolve_seller_tax($this->pdo, $vid, $taxType);
        if (!empty($taxResolved['error'])) {
            json_error((string)$taxResolved['error'], 422);
        }
        $requestedStatus = (string)($in['approval_status'] ?? $in['submit_mode'] ?? '');
        if ($requestedStatus === 'draft' && in_array($existing['approval_status'], ['draft', 'returned', 'rejected'], true)) {
            $newStatus = 'draft';
        } elseif ($requestedStatus === 'pending' || in_array($existing['approval_status'], ['returned', 'rejected'], true)) {
            $newStatus = 'pending';
        } else {
            $newStatus = $existing['approval_status'];
        }

        $this->pdo->prepare(
            'UPDATE products SET category_id = ?, name = ?, description = ?, price_npr = ?, mrp_npr = ?, offer_price_npr = ?, stock_qty = ?, payment_mode = ?, tax_type = ?, vat_rate = ?, approval_status = ?, rejection_reason = IF(? = "pending", NULL, rejection_reason) WHERE product_id = ? AND vendor_id = ?'
        )->execute([$categoryId, $name, $desc, $price, $mrp, $offer, $stockQty, $paymentMode, $taxResolved['tax_type'], $taxResolved['vat_rate'], $newStatus, $newStatus, $productId, $vid]);

        if ($newStatus === 'pending' && $existing['approval_status'] !== 'pending') {
            $this->pdo->prepare(
                "INSERT INTO notifications (role, type, title, body, link)
                 VALUES ('admin', 'product_pending', 'Product submitted for review', ?, ?)"
            )->execute(["Product '{$name}' submitted for approval.", '/admin/product-review.php?id=' . $productId]);
        }

        $stmt->execute([$productId, $vid]);
        json_response(['ok' => true, 'message' => 'Product updated', 'product' => $stmt->fetch(PDO::FETCH_ASSOC)]);
    }

    public function submitProduct(int $productId): void
    {
        $vid = $this->sellerId();
        $stmt = $this->pdo->prepare('SELECT * FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1');
        $stmt->execute([$productId, $vid]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            json_error('Product not found.', 404);
        }
        if (!in_array($existing['approval_status'], ['draft', 'returned', 'rejected'], true)) {
            json_error('Only draft, returned, or rejected products can be submitted for review.', 400);
        }
        $vcChk = $this->pdo->prepare('SELECT 1 FROM vendor_categories WHERE vendor_id = ? AND category_id = ? LIMIT 1');
        $vcChk->execute([$vid, (int)$existing['category_id']]);
        if (!$vcChk->fetchColumn()) {
            json_error('Category is no longer assigned to your seller account.', 403);
        }
        $missing = [];
        if (trim((string)($existing['name'] ?? '')) === '') $missing[] = 'Product Name';
        if ((float)($existing['price_npr'] ?? 0) <= 0) $missing[] = 'Valid Price (> 0)';
        if (trim((string)($existing['description'] ?? '')) === '') $missing[] = 'Description';
        $imgChk = $this->pdo->prepare('SELECT 1 FROM product_images WHERE product_id = ? LIMIT 1');
        $imgChk->execute([$productId]);
        if (!$imgChk->fetchColumn()) $missing[] = 'At least 1 Product Image';
        if ($missing !== []) {
            json_error('Please complete required fields before submitting: ' . implode(', ', $missing), 422);
        }
        $this->pdo->prepare('UPDATE products SET approval_status = "pending", rejection_reason = NULL WHERE product_id = ? AND vendor_id = ?')
            ->execute([$productId, $vid]);
        $this->pdo->prepare(
            "INSERT INTO notifications (role, type, title, body, link)
             VALUES ('admin', 'product_pending', 'Product submitted for review', ?, ?)"
        )->execute(["Product '{$existing['name']}' submitted for approval.", '/admin/product-review.php?id=' . $productId]);
        log_audit('seller', $vid, 'seller_submit_product', "Submitted product #{$productId} for review via API", 'product', $productId);
        $stmt->execute([$productId, $vid]);
        json_success('Product submitted for Admin review.', ['product' => $stmt->fetch(PDO::FETCH_ASSOC)]);
    }

    public function csvTemplate(): void
    {
        $vid = $this->sellerId();
        $allowed = get_vendor_allowed_categories($this->pdo, $vid);
        $tax = resolve_seller_tax($this->pdo, $vid, '');
        $slug1 = $allowed[0]['slug'] ?? 'beauty';
        $slug2 = $allowed[1]['slug'] ?? $slug1;

        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, [
            'name', 'sku', 'category_slug', 'type', 'price_npr', 'mrp_npr', 'offer_price_npr',
            'offer_start', 'offer_end', 'stock_qty', 'description',
            'image_url_1', 'image_url_2', 'image_url_3',
            'wholesale_price_npr', 'wholesale_min_qty', 'deal_tag', 'gender', 'payment_mode', 'tax_type',
        ]);
        fputcsv($fp, [
            'Himalayan Rose Glow Mist', 'TRK-MOB-101', $slug1, 'retail', '1200', '1500', '999',
            date('Y-m-d'), date('Y-m-d', strtotime('+30 days')), '25',
            'Pure distilled Himalayan rose water mist.', '', '', '', '', '', 'valentine', 'women', 'both', $tax['tax_type'],
        ]);
        fputcsv($fp, [
            'Wholesale Artisanal Gift Pack', 'TRK-MOB-102', $slug2, 'wholesale', '950', '1200', '',
            '', '', '100',
            'Wholesale gift pack for events.', '', '', '', '780', '10', 'new_year', 'unisex', 'pay_first', $tax['tax_type'],
        ]);
        rewind($fp);
        $csv = (string)stream_get_contents($fp);
        fclose($fp);

        json_success('CSV template ready.', [
            'filename' => 'trunk-bulk-template-' . date('Y-m-d') . '.csv',
            'csv_content' => $csv,
            'assigned_categories' => $allowed,
            'tax_info' => $tax,
        ]);
    }

    public function bulkCsv(): void
    {
        $vid = $this->sellerId();
        $in = !empty($_POST) ? $_POST : get_json_input();
        $mode = (($in['mode'] ?? 'preview') === 'import') ? 'import' : 'preview';
        $submitMode = (($in['submit_mode'] ?? 'pending') === 'draft') ? 'draft' : 'pending';

        $allowed = get_vendor_allowed_categories($this->pdo, $vid);
        $tax = resolve_seller_tax($this->pdo, $vid, '');

        $tmpCreated = false;
        $filePath = '';
        $filename = 'mobile-upload.csv';

        if (!empty($_FILES['csv']['tmp_name']) && ($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            if (($_FILES['csv']['size'] ?? 0) > 5 * 1024 * 1024) {
                json_error('CSV file is too large (max 5MB).', 422);
            }
            $filePath = (string)$_FILES['csv']['tmp_name'];
            $filename = (string)($_FILES['csv']['name'] ?? $filename);
        } elseif (!empty($in['csv_content'])) {
            $tmpFile = tempnam(sys_get_temp_dir(), 'trkcsv_');
            file_put_contents($tmpFile, (string)$in['csv_content']);
            $filePath = $tmpFile;
            $filename = (string)($in['filename'] ?? $filename);
            $tmpCreated = true;
        } else {
            json_error('Please attach a CSV file.', 422);
        }

        $parsed = parse_csv_file_rows($filePath, $allowed, $this->pdo, (bool)$tax['is_vat_registered']);
        if ($tmpCreated && is_file($filePath)) {
            @unlink($filePath);
        }
        if (!empty($parsed['error'])) {
            json_error((string)$parsed['error'], 422);
        }
        if (empty($parsed['rows'])) {
            json_error('No data rows found in CSV.', 422);
        }

        if ($mode === 'preview') {
            $previewList = array_map(static function ($r) {
                return [
                    'row' => $r['row'],
                    'sku' => $r['data']['sku'] ?? '',
                    'name' => $r['data']['name'] ?? '',
                    'category_slug' => $r['data']['category_slug'] ?? '',
                    'price_npr' => $r['data']['price_npr'] ?? '',
                    'stock_qty' => $r['data']['stock_qty'] ?? '',
                    'tax_type' => $r['data']['tax_type'] ?? '',
                    'valid' => $r['valid'],
                    'errors' => $r['errors'],
                ];
            }, $parsed['rows']);

            json_success('CSV validated.', [
                'filename' => $filename,
                'summary' => $parsed['summary'],
                'rows' => $previewList,
            ]);
        }

        $vNameStmt = $this->pdo->prepare('SELECT business_name FROM vendors WHERE vendor_id = ? LIMIT 1');
        $vNameStmt->execute([$vid]);
        $vName = (string)($vNameStmt->fetchColumn() ?: 'Seller');

        $res = run_bulk_csv_import(
            $this->pdo,
            $vid,
            $vName,
            $parsed['rows'],
            $filename,
            $submitMode,
            (int)($parsed['summary']['total'] ?? count($parsed['rows']))
        );

        json_success(
            $res['imported'] > 0
                ? ($res['imported'] . ' product(s) imported as ' . $submitMode . '.')
                : 'No valid rows imported.',
            $res
        );
    }

    public function updateTiers(int $productId): void
    {
        $vid = $this->sellerId();
        $chk = $this->pdo->prepare('SELECT product_id, price_npr FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1');
        $chk->execute([$productId, $vid]);
        $prod = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            json_error('Product not found.', 404);
        }

        $in = get_json_input();
        $tiers = $in['tiers'] ?? [];
        if (!is_array($tiers)) {
            json_error('Validation failed.', 422, ['tiers' => 'tiers must be an array.']);
        }

        $cleanTiers = [];
        foreach ($tiers as $idx => $t) {
            if (!is_array($t)) {
                continue;
            }
            $minQty = (int)($t['min_qty'] ?? 0);
            $maxQty = isset($t['max_qty']) && $t['max_qty'] !== '' && $t['max_qty'] !== null ? (int)$t['max_qty'] : null;
            $price = (float)($t['price_npr'] ?? 0);
            $disc = isset($t['discount_pct']) && $t['discount_pct'] !== '' && $t['discount_pct'] !== null ? (float)$t['discount_pct'] : null;
            $label = trim((string)($t['label'] ?? ''));

            if ($minQty < 1 || $price <= 0 || ($maxQty !== null && $maxQty < $minQty)) {
                json_error('Validation failed.', 422, ["tiers.$idx" => 'Invalid min_qty, max_qty, or price_npr.']);
            }
            $cleanTiers[] = [
                'min_qty'      => $minQty,
                'max_qty'      => $maxQty,
                'price_npr'    => $price,
                'discount_pct' => $disc,
                'label'        => $label !== '' ? $label : null,
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM pricing_tiers WHERE product_id = ?')->execute([$productId]);
            $ins = $this->pdo->prepare(
                'INSERT INTO pricing_tiers (product_id, vendor_id, min_qty, max_qty, price_npr, discount_pct, label)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($cleanTiers as $ct) {
                $ins->execute([
                    $productId,
                    $vid,
                    $ct['min_qty'],
                    $ct['max_qty'],
                    $ct['price_npr'],
                    $ct['discount_pct'],
                    $ct['label'],
                ]);
            }
            $pricingType = count($cleanTiers) > 0 ? 'tiered' : 'fixed';
            $this->pdo->prepare('UPDATE products SET pricing_type = ? WHERE product_id = ? AND vendor_id = ?')
                ->execute([$pricingType, $productId, $vid]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        json_success('Pricing tiers updated.', [
            'product_id'    => $productId,
            'pricing_type'  => $pricingType,
            'pricing_tiers' => get_product_pricing_tiers($this->pdo, $productId),
        ]);
    }

    public function priceHistory(int $productId): void
    {
        $vid = $this->sellerId();
        $chk = $this->pdo->prepare('SELECT product_id, name, price_npr, mrp_npr, min_price_npr FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1');
        $chk->execute([$productId, $vid]);
        $prod = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            json_error('Product not found.', 404);
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, old_price, new_price, old_mrp, new_mrp, changed_by, reason, created_at
             FROM price_history
             WHERE product_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT 50'
        );
        $stmt->execute([$productId]);

        json_success('Price history fetched.', [
            'product' => [
                'id'            => (int)$prod['product_id'],
                'name'          => $prod['name'],
                'price_npr'     => (float)$prod['price_npr'],
                'mrp_npr'       => $prod['mrp_npr'] !== null ? (float)$prod['mrp_npr'] : null,
                'min_price_npr' => $prod['min_price_npr'] !== null ? (float)$prod['min_price_npr'] : null,
            ],
            'history' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    public function updatePrice(int $productId): void
    {
        $vid = $this->sellerId();
        $chk = $this->pdo->prepare(
            'SELECT product_id, price_npr, mrp_npr, offer_price_npr, min_price_npr, pricing_type
             FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1'
        );
        $chk->execute([$productId, $vid]);
        $existing = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            json_error('Product not found.', 404);
        }

        $in = get_json_input();
        $newPrice = isset($in['price_npr']) ? (float)$in['price_npr'] : (float)$existing['price_npr'];
        $newMrp = array_key_exists('mrp_npr', $in)
            ? ($in['mrp_npr'] !== null && $in['mrp_npr'] !== '' ? (float)$in['mrp_npr'] : null)
            : ($existing['mrp_npr'] !== null ? (float)$existing['mrp_npr'] : null);
        $newOffer = array_key_exists('offer_price_npr', $in)
            ? ($in['offer_price_npr'] !== null && $in['offer_price_npr'] !== '' ? (float)$in['offer_price_npr'] : null)
            : ($existing['offer_price_npr'] !== null ? (float)$existing['offer_price_npr'] : null);
        $minPrice = array_key_exists('min_price_npr', $in)
            ? ($in['min_price_npr'] !== null && $in['min_price_npr'] !== '' ? (float)$in['min_price_npr'] : null)
            : ($existing['min_price_npr'] !== null ? (float)$existing['min_price_npr'] : null);
        $reason = trim((string)($in['reason'] ?? 'Seller price update via API'));

        if ($newPrice <= 0) {
            json_error('Validation failed.', 422, ['price_npr' => 'price_npr must be greater than 0.']);
        }
        if ($minPrice !== null && $newPrice < $minPrice) {
            json_error('Validation failed.', 422, ['price_npr' => 'price_npr cannot be below min_price_npr.']);
        }

        $oldPrice = (float)$existing['price_npr'];
        $oldMrp = $existing['mrp_npr'] !== null ? (float)$existing['mrp_npr'] : null;

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'UPDATE products SET price_npr = ?, mrp_npr = ?, offer_price_npr = ?, min_price_npr = ?
                 WHERE product_id = ? AND vendor_id = ?'
            )->execute([$newPrice, $newMrp, $newOffer, $minPrice, $productId, $vid]);

            if ($oldPrice !== $newPrice || $oldMrp !== $newMrp) {
                $this->pdo->prepare(
                    'INSERT INTO price_history (product_id, vendor_id, old_price, new_price, old_mrp, new_mrp, changed_by, reason)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $productId,
                    $vid,
                    $oldPrice,
                    $newPrice,
                    $oldMrp,
                    $newMrp,
                    'seller:' . $vid,
                    $reason !== '' ? $reason : 'Seller price update',
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        json_success('Price updated.', [
            'product_id'      => $productId,
            'price_npr'       => $newPrice,
            'mrp_npr'         => $newMrp,
            'offer_price_npr' => $newOffer,
            'min_price_npr'   => $minPrice,
        ]);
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
                    o.total_npr, o.order_status, o.payment_status, o.courier_name, o.tracking_code,
                    o.tracking_url, o.tracking_type, o.delivery_estimate, o.created_at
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
            $o['order_id'] = (int) $o['order_id'];
            $o['total_npr'] = (float) ($o['total_npr'] ?? 0);
            $itemStmt->execute([$o['order_id'], $vid]);
            $oItems = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($oItems as &$oi) {
                $oi['order_item_id'] = (int) $oi['order_item_id'];
                $oi['product_id'] = (int) $oi['product_id'];
                $oi['quantity'] = (int) $oi['quantity'];
                $oi['unit_price_npr'] = (float) ($oi['unit_price_npr'] ?? 0);
                $oi['line_total_npr'] = (float) ($oi['line_total_npr'] ?? 0);
                $oi['seller_earning_npr'] = (float) ($oi['seller_earning_npr'] ?? 0);
            }
            unset($oi);
            $o['items'] = $oItems;
        }
        unset($o);

        json_success('Seller orders fetched.', [
            'orders'     => $orders,
            'pagination' => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function showOrder(int $orderId): void
    {
        $vid = $this->sellerId();
        $chk = $this->pdo->prepare(
            'SELECT o.* FROM orders o JOIN order_items oi ON oi.order_id = o.order_id
             WHERE o.order_id = ? AND oi.vendor_id = ? LIMIT 1'
        );
        $chk->execute([$orderId, $vid]);
        $order = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            json_error('Order not found.', 404);
        }

        $order['order_id'] = (int) $order['order_id'];
        $order['customer_id'] = isset($order['customer_id']) && $order['customer_id'] !== null ? (int) $order['customer_id'] : null;
        $order['subtotal_npr'] = (float) ($order['subtotal_npr'] ?? 0);
        $order['discount_npr'] = (float) ($order['discount_npr'] ?? 0);
        $order['delivery_fee_npr'] = (float) ($order['delivery_fee_npr'] ?? 0);
        $order['total_npr'] = (float) ($order['total_npr'] ?? 0);
        require_once dirname(__DIR__, 3) . '/includes/delivery_helpers.php';
        $delegationEnabled = is_seller_order_delegation_enabled();
        $isPaidOrCod = (($order['payment_mode'] ?? '') === 'cod') || (($order['payment_status'] ?? '') === 'verified');
        $order['delegation_enabled'] = $delegationEnabled;
        $order['can_process'] = $delegationEnabled && $isPaidOrCod;

        $itemStmt = $this->pdo->prepare(
            'SELECT order_item_id, product_id, product_name, quantity, unit_price_npr, line_total_npr, seller_earning_npr
             FROM order_items WHERE order_id = ? AND vendor_id = ?'
        );
        $itemStmt->execute([$orderId, $vid]);
        $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($items as &$it) {
            $it['order_item_id'] = (int) $it['order_item_id'];
            $it['product_id'] = (int) $it['product_id'];
            $it['quantity'] = (int) $it['quantity'];
            $it['unit_price_npr'] = (float) ($it['unit_price_npr'] ?? 0);
            $it['line_total_npr'] = (float) ($it['line_total_npr'] ?? 0);
            $it['seller_earning_npr'] = (float) ($it['seller_earning_npr'] ?? 0);
        }
        unset($it);

        $events = get_tracking_events($this->pdo, $orderId);
        $histStmt = $this->pdo->prepare(
            'SELECT id, old_status, new_status, changed_by, changed_by_role, reason, created_at
             FROM order_status_history WHERE order_id = ? ORDER BY created_at ASC, id ASC'
        );
        $histStmt->execute([$orderId]);

        $invTok = urlencode(payment_token($order));
        $order['invoice_url'] = image_full_url("invoice.php?order_id={$orderId}&vendor_id={$vid}&token={$invTok}");
        $order['label_url'] = image_full_url("shipping-label.php?order_id={$orderId}&vendor_id={$vid}&token={$invTok}");

        json_success('Seller order fetched.', [
            'order'           => $order,
            'items'           => $items,
            'tracking_events' => $events,
            'status_history'  => $histStmt->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    public function updateOrderStatus(int $orderId): void
    {
        $vid = $this->sellerId();
        $uid = $this->sellerUserId();
        require_once dirname(__DIR__, 3) . '/includes/delivery_helpers.php';
        if (!is_seller_order_delegation_enabled()) {
            json_error('Order processing is currently managed by TRUNK Admin.', 403);
        }
        $data = get_json_input();
        $newStatus = strtolower(trim((string)($data['status'] ?? '')));
        if ($newStatus === 'shipped') {
            $newStatus = 'dispatched';
        }
        $courier = trim((string)($data['courier_name'] ?? $data['courier'] ?? ''));
        $trackingId = trim((string)($data['tracking_code'] ?? $data['tracking_id'] ?? ''));
        $trackingUrl = trim((string)($data['tracking_url'] ?? ''));
        $deliveryEstimate = trim((string)($data['delivery_estimate'] ?? ''));
        $reason = trim((string)($data['reason'] ?? ''));

        $allowed = ['confirmed', 'packed', 'dispatched', 'delivered'];
        if (!in_array($newStatus, $allowed, true)) {
            json_error('Invalid status.', 422, ['status' => 'Allowed: confirmed, packed, dispatched/shipped, delivered.']);
        }

        $chk = $this->pdo->prepare(
            'SELECT o.order_id, o.payment_mode, o.payment_status FROM orders o
             JOIN order_items oi ON oi.order_id = o.order_id
             WHERE o.order_id = ? AND oi.vendor_id = ? LIMIT 1'
        );
        $chk->execute([$orderId, $vid]);
        $chkRow = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$chkRow) {
            json_error('Order not found.', 404);
        }
        if (($chkRow['payment_mode'] ?? '') !== 'cod' && ($chkRow['payment_status'] ?? '') !== 'verified') {
            json_error('Payment must be verified by TRUNK Admin before seller can process this order.', 403);
        }

        $res = order_transition($this->pdo, $orderId, $newStatus, $uid, 'seller', $reason !== '' ? $reason : null, [
            'courier_name'      => $courier,
            'tracking_code'     => $trackingId,
            'tracking_url'      => $trackingUrl,
            'delivery_estimate' => $deliveryEstimate,
        ]);

        if (!$res['ok']) {
            json_error($res['message'], 422);
        }

        json_response(['ok' => true, 'message' => $res['message'], 'order' => ['order_id' => $orderId, 'order_status' => $res['status']]]);
    }

    public function addTrackingEvent(int $orderId): void
    {
        $vid = $this->sellerId();
        $chk = $this->pdo->prepare(
            'SELECT o.order_id, o.payment_mode, o.payment_status FROM orders o
             JOIN order_items oi ON oi.order_id = o.order_id
             WHERE o.order_id = ? AND oi.vendor_id = ? LIMIT 1'
        );
        $chk->execute([$orderId, $vid]);
        $chkRow = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$chkRow) {
            json_error('Order not found.', 404);
        }
        if (($chkRow['payment_mode'] ?? '') !== 'cod' && ($chkRow['payment_status'] ?? '') !== 'verified') {
            json_error('Payment must be verified by TRUNK Admin before seller can process this order.', 403);
        }

        $data = get_json_input();
        $eventType = trim((string)($data['event_type'] ?? 'in_transit'));
        $title = trim((string)($data['title'] ?? $data['event_title'] ?? ''));
        $desc = trim((string)($data['description'] ?? $data['event_description'] ?? ''));
        $location = trim((string)($data['location'] ?? ''));

        if ($title === '') {
            json_error('Tracking event title is required.', 422);
        }

        $eventId = add_tracking_event(
            $this->pdo,
            $orderId,
            $eventType,
            $title,
            $desc !== '' ? $desc : null,
            $location !== '' ? $location : null,
            'manual'
        );

        json_response(['ok' => true, 'message' => 'Tracking event added.', 'event_id' => $eventId], 201);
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
            send_fcm_to_role($this->pdo, 'admin', 'Settlement Confirmed', "{$s['settlement_no']} confirmed by seller", [
                'type'          => 'settlement_confirmed',
                'settlement_id' => (string)$settlementId,
                'link'          => "/admin/settlements/{$settlementId}",
            ]);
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

    /**
     * GET /api/v1/seller/chats — list customer chat threads (or messages with ?customer_id=X)
     */
    public function chats(): void
    {
        $vid = $this->sellerId();
        $customerId = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : 0;

        if ($customerId > 0) {
            $this->pdo->prepare(
                "UPDATE seller_messages SET is_read = 1 WHERE vendor_id = ? AND customer_id = ? AND sender_role = 'customer'"
            )->execute([$vid, $customerId]);

            $stmt = $this->pdo->prepare(
                "SELECT m.message_id, m.vendor_id, m.customer_id, m.sender_role, m.product_id, m.message, m.is_read, m.created_at,
                        c.full_name AS customer_name
                 FROM seller_messages m
                 LEFT JOIN customers c ON c.customer_id = m.customer_id
                 WHERE m.vendor_id = ? AND m.customer_id = ?
                 ORDER BY m.created_at ASC, m.message_id ASC
                 LIMIT 200"
            );
            $stmt->execute([$vid, $customerId]);
            $rows = $stmt->fetchAll();
            foreach ($rows as &$r) {
                $r['message_id']  = (int)$r['message_id'];
                $r['vendor_id']   = (int)$r['vendor_id'];
                $r['customer_id'] = (int)$r['customer_id'];
                $r['product_id']  = $r['product_id'] !== null ? (int)$r['product_id'] : null;
                $r['is_read']     = (int)$r['is_read'];
            }
            json_response(['ok' => true, 'data' => ['messages' => $rows]]);
        }

        $stmt = $this->pdo->prepare(
            "SELECT m.customer_id,
                    COALESCE(c.full_name, CONCAT('Customer #', m.customer_id)) AS customer_name,
                    MAX(m.created_at) AS last_message_at,
                    SUBSTRING_INDEX(GROUP_CONCAT(m.message ORDER BY m.created_at DESC, m.message_id DESC SEPARATOR '|||'), '|||', 1) AS last_message,
                    SUM(CASE WHEN m.sender_role = 'customer' AND m.is_read = 0 THEN 1 ELSE 0 END) AS unread_count
             FROM seller_messages m
             LEFT JOIN customers c ON c.customer_id = m.customer_id
             WHERE m.vendor_id = ?
             GROUP BY m.customer_id, c.full_name
             ORDER BY last_message_at DESC"
        );
        $stmt->execute([$vid]);
        $threads = $stmt->fetchAll();
        foreach ($threads as &$t) {
            $t['customer_id']  = (int)$t['customer_id'];
            $t['unread_count'] = (int)$t['unread_count'];
        }
        json_response(['ok' => true, 'data' => ['threads' => $threads]]);
    }

    /**
     * POST /api/v1/seller/chats/{customerId} — seller sends reply to customer
     */
    public function replyChat(int $customerId): void
    {
        $vid = $this->sellerId();
        $in = get_json_input();
        $msg = trim((string)($in['message'] ?? ''));
        if ($msg === '') {
            json_error('Message cannot be empty.', 422);
        }
        if (mb_strlen($msg) > 1000) {
            json_error('Message too long (max 1000 chars).', 422);
        }

        $stmt = $this->pdo->prepare(
            "INSERT INTO seller_messages (vendor_id, customer_id, sender_role, message, is_read)
             VALUES (?, ?, 'seller', ?, 0)"
        );
        $stmt->execute([$vid, $customerId, $msg]);
        $id = (int)$this->pdo->lastInsertId();

        json_response([
            'ok' => true,
            'data' => [
                'message' => [
                    'message_id'  => $id,
                    'vendor_id'   => $vid,
                    'customer_id' => $customerId,
                    'sender_role' => 'seller',
                    'product_id'  => null,
                    'message'     => $msg,
                    'is_read'     => 0,
                    'created_at'  => date('Y-m-d H:i:s'),
                ],
            ],
        ], 201);
    }

    /**
     * GET /api/v1/seller/orders/{orderId}/invoice — seller-scoped TRUNK Tax Invoice JSON
     */
    public function orderInvoice(int $orderId): void
    {
        $vid = $this->sellerId();

        $chk = $this->pdo->prepare('SELECT COUNT(*) FROM order_items WHERE order_id = ? AND vendor_id = ?');
        $chk->execute([$orderId, $vid]);
        if ((int) $chk->fetchColumn() === 0) {
            json_error('Order not found for your store.', 404);
        }

        require_once __DIR__ . '/../../../includes/invoice_helper.php';
        $bundle = build_order_invoices($this->pdo, $orderId, $vid);
        if (!$bundle || empty($bundle['order']) || empty($bundle['invoices'])) {
            json_error('Invoice not available for this order.', 404);
        }

        $ord = $bundle['order'];
        $invoices = [];
        foreach ($bundle['invoices'] as $inv) {
            $items = [];
            foreach (($inv['items'] ?? []) as $it) {
                $items[] = [
                    'product_name'  => (string) ($it['product_name'] ?? ''),
                    'sku'           => !empty($it['sku']) ? (string) $it['sku'] : null,
                    'variant_label' => !empty($it['variant_label']) ? (string) $it['variant_label'] : null,
                    'quantity'      => (int) ($it['quantity'] ?? 1),
                    'unit_price'    => round((float) ($it['unit_price'] ?? $it['unit_price_npr'] ?? 0), 2),
                    'line_total'    => round((float) ($it['line_total'] ?? $it['line_total_npr'] ?? 0), 2),
                ];
            }
            $invoices[] = [
                'invoice_no'    => (string) $inv['invoice_no'],
                'seller_name'   => (string) $inv['seller_name'],
                'pan_no'        => !empty($inv['pan_no']) ? (string) $inv['pan_no'] : null,
                'vat_no'        => !empty($inv['vat_no']) ? (string) $inv['vat_no'] : null,
                'is_vat'        => !empty($inv['is_vat']),
                'taxable_total' => round((float) $inv['taxable_total'], 2),
                'vat_total'     => round((float) $inv['vat_total'], 2),
                'grand_total'   => round((float) $inv['grand_total'], 2),
                'items'         => $items,
            ];
        }

        json_success('Seller invoice loaded.', [
            'platform' => [
                'name'          => 'TRUNK Platform',
                'tagline'       => 'Made in Nepal • Seller Tax Invoice',
                'support_email' => 'support@trunk.com.np',
            ],
            'order' => [
                'order_id'       => (int) $ord['order_id'],
                'order_number'   => (string) $ord['order_number'],
                'order_status'   => (string) $ord['order_status'],
                'payment_type'   => (string) ($ord['payment_type'] ?? 'pay_first'),
                'payment_status' => (string) ($ord['payment_status'] ?? 'pending'),
                'created_at'     => (string) ($ord['created_at'] ?? ''),
                'ship_name'      => (string) ($ord['ship_name'] ?? ''),
                'ship_phone'     => (string) ($ord['ship_phone'] ?? ''),
                'ship_address'   => (string) ($ord['ship_address'] ?? ''),
                'ship_city'      => (string) ($ord['ship_city'] ?? ''),
                'ship_district'  => (string) ($ord['ship_district'] ?? ''),
            ],
            'invoices' => $invoices,
        ]);
    }
}
