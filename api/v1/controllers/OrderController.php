<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/campaign_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/order_flow_helper.php';
require_once dirname(__DIR__, 3) . '/includes/payment_methods_helper.php';
require_once dirname(__DIR__, 3) . '/includes/queue_and_breaker_helper.php';

class OrderController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    private function optionalCustomerId(): ?int
    {
        $token = get_token_from_header();
        if (!$token) {
            return null;
        }
        $payload = verify_token($token);
        if (!$payload || empty($payload['sub']) || ($payload['role'] ?? '') !== 'customer') {
            json_error('Invalid or expired token.', 401);
        }
        return (int)$payload['sub'];
    }

    private function generateUniqueOrderNumber(): string
    {
        $year = date('Y');
        for ($i = 0; $i < 10; $i++) {
            $candidate = 'TRK-' . $year . '-' . str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $chk = $this->pdo->prepare('SELECT 1 FROM orders WHERE order_number = ? LIMIT 1');
            $chk->execute([$candidate]);
            if (!$chk->fetchColumn()) {
                return $candidate;
            }
        }
        return 'TRK-' . $year . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function create(): void
    {
        $customerId = $this->optionalCustomerId();
        $idemKey = trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''));
        $idemScope = $customerId !== null ? ('c_' . $customerId) : ('ip_' . ($_SERVER['REMOTE_ADDR'] ?? '0'));
        if ($idemKey !== '') {
            $replayed = idempotency_replay($this->pdo, $idemKey, 'POST /orders', $idemScope);
            if ($replayed !== null) {
                json_response($replayed['body'], (int) $replayed['status']);
            }
        }
        $data = get_json_input();

        $shipping = is_array($data['shipping'] ?? null) ? $data['shipping'] : $data;
        $fullName = trim((string)($shipping['full_name'] ?? $shipping['name'] ?? $data['customer_name'] ?? ''));
        $phone = trim((string)($shipping['phone'] ?? $shipping['mobile'] ?? $data['customer_phone'] ?? ''));
        $addressLine1 = trim((string)($shipping['address_line1'] ?? $shipping['address'] ?? ''));
        $addressLine2 = trim((string)($shipping['address_line2'] ?? $shipping['landmark'] ?? ''));
        $city = trim((string)($shipping['city'] ?? $shipping['municipality'] ?? ''));
        $province = trim((string)($shipping['province'] ?? ''));
        $paymentMode = strtolower(trim((string)($data['payment_mode'] ?? 'cod')));
        $notes = trim((string)($data['notes'] ?? ''));

        $errors = [];
        if ($fullName === '') {
            $errors['full_name'] = 'Shipping full_name is required.';
        }
        if ($phone === '') {
            $errors['phone'] = 'Shipping phone is required.';
        }
        if ($addressLine1 === '') {
            $errors['address_line1'] = 'Shipping address_line1 is required.';
        }
        if ($city === '') {
            $errors['city'] = 'Shipping city is required.';
        }
        $allowedPaymentModes = ['cod', 'pay_first', 'esewa', 'khalti', 'connect_ips', 'bank_transfer'];
        if (!in_array($paymentMode, $allowedPaymentModes, true)) {
            $errors['payment_mode'] = 'Invalid payment_mode.';
        }

        $rawItems = is_array($data['items'] ?? null) ? $data['items'] : [];
        if ($rawItems === [] && $customerId !== null) {
            $cartStmt = $this->pdo->prepare('SELECT product_id, quantity FROM api_carts WHERE customer_id = ?');
            $cartStmt->execute([$customerId]);
            $rawItems = $cartStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        if ($rawItems === []) {
            $errors['items'] = 'Order items cannot be empty.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $resolvedItems = [];
        $subtotal = 0.0;
        $stockLines = [];
        $anyPayFirstOnly = false;

        $prodStmt = $this->pdo->prepare(
            "SELECT p.*, c.commission_pct
             FROM products p
             JOIN categories c ON c.category_id = p.category_id
             WHERE p.product_id = ? AND p.is_active = 1 AND p.approval_status = 'approved' AND c.is_active = 1
             LIMIT 1"
        );

        foreach ($rawItems as $item) {
            $pid = (int)($item['product_id'] ?? 0);
            $qty = (int)($item['quantity'] ?? 0);
            if ($pid <= 0 || $qty <= 0) {
                json_error('Invalid product_id or quantity in items.', 400);
            }

            $prodStmt->execute([$pid]);
            $prod = $prodStmt->fetch(PDO::FETCH_ASSOC);
            if (!$prod) {
                json_error("Product #{$pid} not found or unavailable.", 400);
            }
            if ((int)$prod['stock_qty'] < $qty) {
                json_error("Insufficient stock for {$prod['name']}.", 400);
            }

            attach_campaign_deal($prod);
            if (($prod['payment_mode'] ?? '') === 'pay_first') {
                $anyPayFirstOnly = true;
            }
            $unitPrice = effective_price($prod, $qty);
            $lineTotal = round($unitPrice * $qty, 2);
            $commPct = (float)($prod['commission_pct'] ?? 10.0);
            $commission = round($lineTotal * ($commPct / 100.0), 2);
            $sellerEarning = round($lineTotal - $commission, 2);

            $subtotal += $lineTotal;
            $resolvedItems[] = [
                'product'        => $prod,
                'quantity'       => $qty,
                'unit_price'     => $unitPrice,
                'line_total'     => $lineTotal,
                'commission'     => $commission,
                'seller_earning' => $sellerEarning,
            ];
            $stockLines[] = [
                'product' => $prod,
                'qty'     => $qty,
            ];
        }

        require_once __DIR__ . '/../../../includes/delivery_helpers.php';
        require_once __DIR__ . '/../../../includes/voucher_loyalty_helper.php';
        $subtotal = round($subtotal, 2);
        $cartPids = array_map(static fn (array $ri): int => (int) $ri['product']['product_id'], $resolvedItems);
        $quote = calculate_delivery_quote($this->pdo, $subtotal, $province, $city, $city, $cartPids);
        if (!$quote['deliverable']) {
            json_error((string) $quote['reason'], 422);
        }
        $deliveryFee = (float) $quote['fee'];

        $paymentType = $paymentMode === 'cod' ? 'cod' : 'pay_first';
        $codEnabledGlobal = function_exists('setting') ? (setting('cod_enabled', '0') === '1') : false;
        $allProductsAllowCod = true;
        foreach ($resolvedItems as $ri) {
            if (!in_array(($ri['product']['payment_mode'] ?? 'pay_first'), ['cod', 'both'], true)) {
                $allProductsAllowCod = false;
                break;
            }
        }
        if ($paymentType === 'cod' && ($anyPayFirstOnly || (!$codEnabledGlobal && !$allProductsAllowCod))) {
            json_error('Cash on Delivery is unavailable for one or more selected items. Please choose Prepayment.', 422, [
                'payment_mode' => 'Cash on Delivery is unavailable for this selection.',
            ]);
        }

        // Voucher validation (must be collected by customer)
        $voucherId = null;
        $voucherCode = null;
        $voucherDiscount = 0.0;
        $rawVoucherCode = trim((string)($data['voucher_code'] ?? ''));
        if ($rawVoucherCode !== '') {
            if ($customerId === null) {
                json_error('Please login to use a collected voucher.', 401);
            }
            $vItems = array_map(static fn (array $ri): array => [
                'product_id' => (int) $ri['product']['product_id'],
                'line_total' => (float) $ri['line_total'],
            ], $resolvedItems);
            $vRes = voucher_validate_for_items($this->pdo, $customerId, $rawVoucherCode, $vItems, $paymentType);
            if (empty($vRes['ok'])) {
                json_error((string) ($vRes['message'] ?? 'Invalid voucher.'), 422);
            }
            $voucherId = (int) $vRes['voucher_id'];
            $voucherCode = (string) $vRes['code'];
            $voucherDiscount = (float) $vRes['discount_npr'];
        }

        // Targeted Loyalty Points redemption (1000 points = 1 NPR)
        $pointsRedeemed = 0;
        $pointsDiscount = 0.0;
        $reqPoints = max(0, (int)($data['redeem_points'] ?? 0));
        if ($reqPoints > 0) {
            if ($customerId === null) {
                json_error('Please login to redeem loyalty points.', 401);
            }
            $targetedSubtotal = 0.0;
            foreach ($resolvedItems as $ri) {
                if (!empty($ri['product']['allow_points_redemption'])) {
                    $targetedSubtotal += (float) $ri['line_total'];
                }
            }
            if ($targetedSubtotal <= 0) {
                json_error('Points can only be redeemed on eligible targeted products.', 422);
            }
            $cBalStmt = $this->pdo->prepare('SELECT points_balance FROM customers WHERE customer_id = ? LIMIT 1');
            $cBalStmt->execute([$customerId]);
            $availPts = (int) ($cBalStmt->fetchColumn() ?: 0);
            $maxPtsForSubtotal = (int) floor(max(0.0, $targetedSubtotal - $voucherDiscount) * LOYALTY_POINTS_PER_NPR);
            $pointsRedeemed = min($reqPoints, $availPts, $maxPtsForSubtotal);
            $pointsDiscount = round($pointsRedeemed / LOYALTY_POINTS_PER_NPR, 2);
            if ($pointsRedeemed < 1000 || $pointsDiscount <= 0) {
                $pointsRedeemed = 0;
                $pointsDiscount = 0.0;
            }
        }

        $totalDiscount = round($voucherDiscount + $pointsDiscount, 2);
        $total = round(max(0.0, $subtotal - $totalDiscount) + $deliveryFee, 2);

        $paymentStatus = $paymentType === 'cod' ? 'cod_pending' : 'awaiting_proof';
        $shipAddress = trim($addressLine1 . ($province !== '' ? ', ' . $province : ''));

        $this->pdo->beginTransaction();
        try {
            $orderNo = $this->generateUniqueOrderNumber();
            $insOrder = $this->pdo->prepare(
                "INSERT INTO orders (
                    order_number, customer_id, order_source, ship_name, ship_phone,
                    ship_city, ship_address, landmark, gift_message,
                    subtotal_npr, discount_npr, delivery_fee_npr, total_npr,
                    voucher_id, voucher_code, voucher_discount_npr,
                    points_redeemed, points_discount_npr,
                    payment_type, payment_status, order_status
                 ) VALUES (?, ?, 'app', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
            );
            $insOrder->execute([
                $orderNo,
                $customerId,
                $fullName,
                $phone,
                $city,
                $shipAddress,
                $addressLine2 !== '' ? $addressLine2 : null,
                $notes !== '' ? $notes : null,
                $subtotal,
                $totalDiscount,
                $deliveryFee,
                $total,
                $voucherId,
                $voucherCode,
                $voucherDiscount,
                $pointsRedeemed,
                $pointsDiscount,
                $paymentType,
                $paymentStatus,
            ]);
            $orderId = (int)$this->pdo->lastInsertId();

            if ($voucherId !== null && $customerId !== null) {
                $this->pdo->prepare('UPDATE customer_vouchers SET used_order_id = ?, used_at = NOW() WHERE voucher_id = ? AND customer_id = ?')
                    ->execute([$orderId, $voucherId, $customerId]);
                $this->pdo->prepare('UPDATE vouchers SET used_count = used_count + 1 WHERE voucher_id = ?')
                    ->execute([$voucherId]);
            }
            if ($pointsRedeemed > 0 && $customerId !== null) {
                $this->pdo->prepare('UPDATE customers SET points_balance = GREATEST(0, points_balance - ?) WHERE customer_id = ?')
                    ->execute([$pointsRedeemed, $customerId]);
                $balNow = (int) $this->pdo->query("SELECT points_balance FROM customers WHERE customer_id = " . (int)$customerId)->fetchColumn();
                $this->pdo->prepare('INSERT INTO loyalty_point_logs (customer_id, points_change, balance_after, reason, order_id) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$customerId, -$pointsRedeemed, $balNow, "Redeemed on Order {$orderNo}", $orderId]);
            }

            $insItem = $this->pdo->prepare(
                "INSERT INTO order_items (
                    order_id, product_id, vendor_id, product_name, quantity,
                    unit_price_npr, line_total_npr, commission_npr, seller_earning_npr
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $insLog = $this->pdo->prepare(
                "INSERT INTO inventory_logs (
                    product_id, vendor_id, change_type, quantity_before,
                    quantity_change, quantity_after, reason, created_by
                 ) VALUES (?, ?, 'order', ?, ?, ?, ?, ?)"
            );

            foreach ($resolvedItems as $ri) {
                $p = $ri['product'];
                $pid = (int)$p['product_id'];
                $qty = (int)$ri['quantity'];
                $before = (int)$p['stock_qty'];
                $after = max(0, $before - $qty);

                $insItem->execute([
                    $orderId,
                    $pid,
                    $p['vendor_id'] !== null ? (int)$p['vendor_id'] : null,
                    $p['name'],
                    $qty,
                    $ri['unit_price'],
                    $ri['line_total'],
                    $ri['commission'],
                    $ri['seller_earning'],
                ]);

                $insLog->execute([
                    $pid,
                    $p['vendor_id'] !== null ? (int)$p['vendor_id'] : null,
                    $before,
                    -$qty,
                    $after,
                    'Order ' . $orderNo,
                    $customerId,
                ]);
            }

            deduct_order_stock($this->pdo, $stockLines);

            $this->pdo->prepare("INSERT INTO order_logs (order_id, note) VALUES (?, ?)")
                ->execute([$orderId, 'Order placed via mobile API (' . $paymentMode . ').']);

            if ($customerId !== null) {
                $this->pdo->prepare("DELETE FROM api_carts WHERE customer_id = ?")->execute([$customerId]);
                if (!empty($data['save_address'])) {
                    $this->pdo->prepare(
                        "INSERT INTO customer_addresses (
                            customer_id, label, recipient_name, phone, province,
                            district, municipality, ward_no, location_brief, is_default
                         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)"
                    )->execute([
                        $customerId,
                        trim((string)($shipping['label'] ?? 'Home')),
                        $fullName,
                        $phone,
                        $province !== '' ? $province : $city,
                        trim((string)($shipping['district'] ?? $city)),
                        $city,
                        max(1, (int)($shipping['ward_no'] ?? 1)),
                        $addressLine1,
                    ]);
                }
            }

            $this->pdo->commit();
            if ($customerId !== null && $customerId > 0 && is_file(dirname(__DIR__, 3) . '/includes/pricing_helpers.php')) {
                require_once dirname(__DIR__, 3) . '/includes/pricing_helpers.php';
                if (function_exists('update_customer_loyalty')) {
                    @update_customer_loyalty($this->pdo, $customerId, $total);
                }
            }
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $notifiedSellers = [];
        foreach ($resolvedItems as $ri) {
            $vid = $ri['product']['vendor_id'] ?? null;
            if ($vid !== null && !isset($notifiedSellers[(int)$vid])) {
                $notifiedSellers[(int)$vid] = true;
                $this->pdo->prepare(
                    "INSERT INTO notifications (user_id, role, type, title, body, link)
                     VALUES (?, 'seller', 'order_status', 'New Order Received', ?, ?)"
                )->execute([(int)$vid, "Order {$orderNo} placed.", "/seller/orders/{$orderId}"]);
                send_fcm_to_user($this->pdo, (int)$vid, 'seller', 'New Order', "Order #{$orderNo} placed", [
                    'type'     => 'order_status',
                    'order_id' => (string)$orderId,
                    'order_no' => $orderNo,
                    'link'     => "/seller/orders/{$orderId}",
                ]);
            }
        }

        $responseBody = [
            'ok'    => true,
            'order' => [
                'order_id'       => $orderId,
                'order_no'       => $orderNo,
                'subtotal_npr'   => $subtotal,
                'shipping_npr'   => $deliveryFee,
                'total_npr'      => $total,
                'payment_type'   => $paymentType,
                'payment_status' => $paymentStatus,
                'order_status'   => 'pending',
                'created_at'     => date('Y-m-d H:i:s'),
            ],
        ];
        if ($idemKey !== '') {
            idempotency_store($this->pdo, $idemKey, 'POST /orders', $idemScope, 201, $responseBody);
        }
        json_response($responseBody, 201);
    }

    public function index(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();

        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 10)));
        $offset = ($page - 1) * $perPage;

        $cntStmt = $this->pdo->prepare('SELECT COUNT(*) FROM orders WHERE customer_id = ?');
        $cntStmt->execute([$customerId]);
        $total = (int)$cntStmt->fetchColumn();
        $pages = $total > 0 ? (int)ceil($total / $perPage) : 1;

        $stmt = $this->pdo->prepare(
            "SELECT order_id, order_number AS order_no, total_npr, order_status, payment_type, payment_status, created_at,
                    (SELECT COALESCE(SUM(quantity), 0) FROM order_items oi WHERE oi.order_id = orders.order_id) AS item_count
             FROM orders
             WHERE customer_id = ?
             ORDER BY created_at DESC
             LIMIT ? OFFSET ?"
        );
        $stmt->bindValue(1, $customerId, PDO::PARAM_INT);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Batched thumbnail fetch (fixes N+1 query per order)
        $thumbsByOrder = [];
        $orderIds = array_map(static fn (array $o): int => (int) $o['order_id'], $orders);
        if ($orderIds) {
            $in = implode(',', array_fill(0, count($orderIds), '?'));
            $tStmt = $this->pdo->prepare(
                "SELECT oi.order_id, COALESCE(pi.thumb_url, pi.image_path) AS img
                 FROM order_items oi
                 LEFT JOIN product_images pi ON pi.product_id = oi.product_id AND pi.is_primary = 1
                 WHERE oi.order_id IN ({$in})
                 GROUP BY oi.order_item_id"
            );
            $tStmt->execute($orderIds);
            foreach ($tStmt->fetchAll(PDO::FETCH_ASSOC) as $tr) {
                $oidKey = (int) $tr['order_id'];
                if (!isset($thumbsByOrder[$oidKey])) {
                    $thumbsByOrder[$oidKey] = [];
                }
                if (count($thumbsByOrder[$oidKey]) < 3 && !empty($tr['img'])) {
                    $url = image_full_url((string) $tr['img']);
                    if ($url !== null) {
                        $thumbsByOrder[$oidKey][] = $url;
                    }
                }
            }
        }
        foreach ($orders as &$o) {
            $oidKey = (int) $o['order_id'];
            $o['thumbnails'] = $thumbsByOrder[$oidKey] ?? [];
            $o['order_id'] = $oidKey;
            $o['total_npr'] = (float) $o['total_npr'];
            $o['item_count'] = (int) $o['item_count'];
        }
        unset($o);

        json_success('Orders fetched.', [
            'orders'     => $orders,
            'pagination' => [
                'total'    => $total,
                'pages'    => $pages,
                'page'     => $page,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function show(int $orderId): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();

        $stmt = $this->pdo->prepare('SELECT * FROM orders WHERE order_id = ? AND customer_id = ? LIMIT 1');
        $stmt->execute([$orderId, $customerId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            json_error('Order not found.', 404);
        }

        $order['order_id'] = (int) $order['order_id'];
        $order['customer_id'] = $order['customer_id'] !== null ? (int) $order['customer_id'] : null;
        $order['subtotal_npr'] = (float) ($order['subtotal_npr'] ?? 0);
        $order['discount_npr'] = (float) ($order['discount_npr'] ?? 0);
        $order['delivery_fee_npr'] = (float) ($order['delivery_fee_npr'] ?? 0);
        $order['total_npr'] = (float) ($order['total_npr'] ?? 0);

        $itemsStmt = $this->pdo->prepare(
            "SELECT oi.order_item_id, oi.product_id, oi.product_name, oi.quantity,
                    oi.unit_price_npr, oi.line_total_npr, v.business_name AS seller_name,
                    (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                     WHERE pi.product_id = oi.product_id
                     ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS image
             FROM order_items oi
             LEFT JOIN vendors v ON v.vendor_id = oi.vendor_id
             WHERE oi.order_id = ?"
        );
        $itemsStmt->execute([$orderId]);
        $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($items as &$it) {
            $it['order_item_id'] = (int) $it['order_item_id'];
            $it['product_id'] = (int) $it['product_id'];
            $it['quantity'] = (int) $it['quantity'];
            $it['unit_price_npr'] = (float) $it['unit_price_npr'];
            $it['line_total_npr'] = (float) $it['line_total_npr'];
            $it['image'] = image_full_url($it['image']);
            $it['seller_name'] = $it['seller_name'] ?: 'TRUNK Official';
        }
        unset($it);

        $trackingEvents = get_tracking_events($this->pdo, $orderId);
        foreach ($trackingEvents as &$te) {
            if (isset($te['id'])) {
                $te['id'] = (int) $te['id'];
            }
        }
        unset($te);
        $histStmt = $this->pdo->prepare(
            'SELECT id, old_status, new_status, changed_by, changed_by_role, reason, created_at
             FROM order_status_history WHERE order_id = ? ORDER BY created_at ASC, id ASC'
        );
        $histStmt->execute([$orderId]);
        $statusHistory = $histStmt->fetchAll(PDO::FETCH_ASSOC);

        $payments = [];
        try {
            $payStmt = $this->pdo->prepare(
                "SELECT payment_id, method_id, method, COALESCE(method_label, method) AS method_label,
                        amount_npr, txn_ref, proof_path, verified_by, verified_at, created_at
                 FROM payments
                 WHERE order_id = ?
                 ORDER BY created_at DESC, payment_id DESC"
            );
            $payStmt->execute([$orderId]);
            $payments = $payStmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $colErr) {
            $payStmt = $this->pdo->prepare(
                "SELECT payment_id, method, amount_npr, txn_ref, proof_path, verified_by, verified_at, created_at
                 FROM payments
                 WHERE order_id = ?
                 ORDER BY created_at DESC, payment_id DESC"
            );
            $payStmt->execute([$orderId]);
            $payments = $payStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        $orderPayStatus = (string) ($order['payment_status'] ?? 'pending');
        foreach ($payments as &$payRow) {
            $payRow['payment_id'] = (int) $payRow['payment_id'];
            $payRow['method_id'] = isset($payRow['method_id']) && $payRow['method_id'] !== null ? (int) $payRow['method_id'] : null;
            $payRow['method_label'] = (string) ($payRow['method_label'] ?? strtoupper(str_replace('_', ' ', (string) ($payRow['method'] ?? 'bank_qr'))));
            $payRow['amount_npr'] = (float) $payRow['amount_npr'];
            $payRow['proof_url'] = !empty($payRow['proof_path']) ? image_full_url((string) $payRow['proof_path']) : null;
            $payRow['status'] = !empty($payRow['verified_at'])
                ? 'verified'
                : ($orderPayStatus === 'rejected' ? 'rejected' : 'under_verification');
            $payRow['rejection_reason'] = null;
        }
        unset($payRow);

        $invTok = urlencode(payment_token($order));
        $order['invoice_url'] = image_full_url("invoice.php?order_id={$orderId}&token={$invTok}");

        $returnRequest = null;
        try {
            $retStmt = $this->pdo->prepare(
                'SELECT return_id, return_type, reason, item_condition, status, refund_amount_npr, refund_status, refund_ref, created_at, updated_at
                 FROM order_returns
                 WHERE order_id = ?
                 ORDER BY return_id DESC
                 LIMIT 1'
            );
            $retStmt->execute([$orderId]);
            $retRow = $retStmt->fetch(PDO::FETCH_ASSOC);
            if ($retRow) {
                $returnRequest = [
                    'return_id'         => (int) $retRow['return_id'],
                    'return_type'       => (string) $retRow['return_type'],
                    'reason'            => (string) $retRow['reason'],
                    'item_condition'    => (string) $retRow['item_condition'],
                    'status'            => (string) $retRow['status'],
                    'refund_amount_npr' => (float) $retRow['refund_amount_npr'],
                    'refund_status'     => (string) $retRow['refund_status'],
                    'refund_ref'        => !empty($retRow['refund_ref']) ? (string) $retRow['refund_ref'] : null,
                    'created_at'        => (string) $retRow['created_at'],
                    'updated_at'        => (string) $retRow['updated_at'],
                ];
            }
        } catch (Throwable $e) {
            $returnRequest = null;
        }

        $returnEligible = false;
        if (($order['order_status'] ?? '') === 'delivered' && $returnRequest === null) {
            $refTs = !empty($order['updated_at']) ? strtotime((string) $order['updated_at']) : time();
            $returnEligible = ($refTs === false) || ((time() - $refTs) <= (7 * 86400));
        }

        json_success('Order fetched.', [
            'order'           => $order,
            'items'           => $items,
            'payments'        => $payments,
            'tracking_events' => $trackingEvents,
            'status_history'  => $statusHistory,
            'return_request'  => $returnRequest,
            'return_eligible' => $returnEligible,
        ]);
    }

    public function paymentMethods(): void
    {
        $codEnabled = function_exists('setting') ? (setting('cod_enabled', '0') === '1') : false;
        $rows = get_payment_methods($this->pdo, true);
        $methods = array_map(static function (array $m): array {
            $qr = trim((string) ($m['qr_image_path'] ?? ''));
            return [
                'method_id'      => (int) $m['method_id'],
                'type'           => (string) ($m['type'] ?? 'wallet'),
                'code'           => (string) ($m['code'] ?? 'bank_qr'),
                'title'          => (string) ($m['title'] ?? ''),
                'account_name'   => (string) ($m['account_name'] ?? ''),
                'account_number' => (string) ($m['account_number'] ?? ''),
                'branch_name'    => !empty($m['branch_name']) ? (string) $m['branch_name'] : null,
                'qr_image_url'   => $qr !== '' ? image_full_url($qr) : null,
                'instructions'   => !empty($m['instructions']) ? (string) $m['instructions'] : null,
            ];
        }, $rows);

        json_success('Payment methods loaded.', [
            'cod_enabled' => $codEnabled,
            'methods'     => $methods,
        ]);
    }

    public function uploadProof(int $orderId): void
    {
        require_api_auth('customer');
        $customerId = (int) get_current_user_id();

        $stmt = $this->pdo->prepare('SELECT * FROM orders WHERE order_id = ? AND customer_id = ? LIMIT 1');
        $stmt->execute([$orderId, $customerId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            json_error('Order not found.', 404);
        }
        if (($order['payment_type'] ?? '') === 'cod') {
            json_error('Cash on Delivery orders do not require prepayment proof.', 400);
        }

        $res = submit_order_payment_proof(
            $this->pdo,
            $order,
            [
                'method_id'    => (int) ($_POST['method_id'] ?? 0),
                'method'       => (string) ($_POST['method'] ?? 'bank_qr'),
                'method_label' => (string) ($_POST['method_label'] ?? ''),
                'txn_ref'      => (string) ($_POST['txn_ref'] ?? $_POST['transaction_ref'] ?? ''),
            ],
            $_FILES['proof_image'] ?? $_FILES['proof'] ?? [],
            true
        );

        if (empty($res['ok'])) {
            json_error((string) ($res['message'] ?? 'Failed to upload payment proof.'), (int) ($res['status'] ?? 422));
        }

        json_success((string) $res['message'], [
            'payment_status' => (string) $res['payment_status'],
            'txn_ref'        => (string) $res['txn_ref'],
            'method_label'   => (string) $res['method_label'],
            'proof_url'      => !empty($res['proof_path']) ? image_full_url((string) $res['proof_path']) : null,
        ], 201);
    }

    public function cancel(int $orderId): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();

        $stmt = $this->pdo->prepare('SELECT order_id, order_number, order_status FROM orders WHERE order_id = ? AND customer_id = ? LIMIT 1');
        $stmt->execute([$orderId, $customerId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            json_error('Order not found.', 404);
        }
        if ($order['order_status'] !== 'pending') {
            json_error('Only pending orders can be cancelled.', 400);
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE orders SET order_status = 'cancelled' WHERE order_id = ?")
                ->execute([$orderId]);

            $itemsStmt = $this->pdo->prepare(
                "SELECT oi.product_id, oi.vendor_id, oi.quantity, p.stock_qty
                 FROM order_items oi
                 JOIN products p ON p.product_id = oi.product_id
                 WHERE oi.order_id = ?"
            );
            $itemsStmt->execute([$orderId]);
            $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

            restore_order_stock($this->pdo, $orderId);

            $insLog = $this->pdo->prepare(
                "INSERT INTO inventory_logs (
                    product_id, vendor_id, change_type, quantity_before,
                    quantity_change, quantity_after, reason, created_by
                 ) VALUES (?, ?, 'return', ?, ?, ?, ?, ?)"
            );
            foreach ($items as $it) {
                $before = (int)$it['stock_qty'];
                $qty = (int)$it['quantity'];
                $insLog->execute([
                    (int)$it['product_id'],
                    $it['vendor_id'] !== null ? (int)$it['vendor_id'] : null,
                    $before,
                    $qty,
                    $before + $qty,
                    'Cancelled order ' . $order['order_number'],
                    $customerId,
                ]);
            }

            $this->pdo->prepare("INSERT INTO order_logs (order_id, note) VALUES (?, 'Order cancelled by customer via API.')")
                ->execute([$orderId]);

            $this->pdo->commit();
            if ($customerId !== null && $customerId > 0 && is_file(dirname(__DIR__, 3) . '/includes/pricing_helpers.php')) {
                require_once dirname(__DIR__, 3) . '/includes/pricing_helpers.php';
                if (function_exists('update_customer_loyalty')) {
                    @update_customer_loyalty($this->pdo, $customerId, $total);
                }
            }
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        json_response(['ok' => true, 'message' => 'Order cancelled']);
    }

    public function track(): void
    {
        $orderNo = trim((string)($_GET['order_no'] ?? ''));
        $email = strtolower(trim((string)($_GET['email'] ?? '')));
        $phone = trim((string)($_GET['phone'] ?? ''));

        if ($orderNo === '' || ($email === '' && $phone === '')) {
            json_error('order_no and either email or phone are required.', 422);
        }

        $stmt = $this->pdo->prepare(
            "SELECT o.*, c.email AS customer_email
             FROM orders o
             LEFT JOIN customers c ON c.customer_id = o.customer_id
             WHERE o.order_number = ?
             LIMIT 1"
        );
        $stmt->execute([$orderNo]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            json_error('Order not found.', 404);
        }

        $matchesEmail = $email !== '' && strtolower((string)($order['customer_email'] ?? '')) === $email;
        $matchesPhone = $phone !== '' && trim((string)$order['ship_phone']) === $phone;
        if (!$matchesEmail && !$matchesPhone) {
            json_error('Order not found.', 404);
        }

        $logsStmt = $this->pdo->prepare('SELECT note, created_at FROM order_logs WHERE order_id = ? ORDER BY created_at ASC');
        $logsStmt->execute([(int)$order['order_id']]);

        $itemsStmt = $this->pdo->prepare('SELECT product_name, quantity, unit_price_npr, line_total_npr FROM order_items WHERE order_id = ?');
        $itemsStmt->execute([(int)$order['order_id']]);

        $trackingEvents = get_tracking_events($this->pdo, (int)$order['order_id']);
        $histStmt = $this->pdo->prepare(
            'SELECT id, old_status, new_status, changed_by, changed_by_role, reason, created_at
             FROM order_status_history WHERE order_id = ? ORDER BY created_at ASC, id ASC'
        );
        $histStmt->execute([(int)$order['order_id']]);

        json_success('Order tracking fetched.', [
            'order_no'          => $order['order_number'],
            'order_status'      => $order['order_status'],
            'payment_status'    => $order['payment_status'],
            'courier_name'      => $order['courier_name'],
            'tracking_code'     => $order['tracking_code'],
            'tracking_url'      => $order['tracking_url'],
            'tracking_type'     => $order['tracking_type'],
            'delivery_estimate' => $order['delivery_estimate'],
            'tracking_events'   => $trackingEvents,
            'status_history'    => $histStmt->fetchAll(PDO::FETCH_ASSOC),
            'timeline'          => $logsStmt->fetchAll(PDO::FETCH_ASSOC),
            'items'             => $itemsStmt->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    public function invoice(int $orderId): void
    {
        require_api_auth('customer');
        $customerId = (int) get_current_user_id();

        $stmt = $this->pdo->prepare('SELECT order_id, order_status FROM orders WHERE order_id = ? AND customer_id = ? LIMIT 1');
        $stmt->execute([$orderId, $customerId]);
        $owned = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$owned) {
            json_error('Order not found.', 404);
        }

        require_once __DIR__ . '/../../../includes/invoice_helper.php';
        $bundle = build_order_invoices($this->pdo, $orderId);
        if (!$bundle || empty($bundle['order'])) {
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

        json_success('Invoice loaded.', [
            'platform' => [
                'name'          => 'TRUNK Platform',
                'tagline'       => 'Made in Nepal • Curated Marketplace',
                'support_email' => 'support@trunk.com.np',
                'website'       => 'https://nextgeninnovations.com.np/trunk/',
            ],
            'order' => [
                'order_id'            => (int) $ord['order_id'],
                'order_number'        => (string) $ord['order_number'],
                'order_status'        => (string) $ord['order_status'],
                'payment_type'        => (string) ($ord['payment_type'] ?? 'pay_first'),
                'payment_status'      => (string) ($ord['payment_status'] ?? 'pending'),
                'created_at'          => (string) ($ord['created_at'] ?? ''),
                'ship_name'           => (string) ($ord['ship_name'] ?? ''),
                'ship_phone'          => (string) ($ord['ship_phone'] ?? ''),
                'ship_address'        => (string) ($ord['ship_address'] ?? ''),
                'ship_city'           => (string) ($ord['ship_city'] ?? ''),
                'ship_district'       => (string) ($ord['ship_district'] ?? ''),
                'subtotal_npr'        => round((float) ($ord['subtotal_npr'] ?? 0), 2),
                'delivery_charge_npr' => round((float) ($ord['delivery_charge_npr'] ?? 0), 2),
                'discount_npr'        => round((float) ($ord['discount_npr'] ?? 0), 2),
                'total_npr'           => round((float) ($ord['total_npr'] ?? 0), 2),
            ],
            'invoices' => $invoices,
        ]);
    }

    public function requestReturn(int $orderId): void
    {
        require_api_auth('customer');
        $customerId = (int) get_current_user_id();

        $stmt = $this->pdo->prepare('SELECT * FROM orders WHERE order_id = ? AND customer_id = ? LIMIT 1');
        $stmt->execute([$orderId, $customerId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            json_error('Order not found.', 404);
        }

        if (($order['order_status'] ?? '') !== 'delivered') {
            json_error('Return or refund can only be requested for delivered orders.', 422);
        }

        $chk = $this->pdo->prepare('SELECT return_id, status FROM order_returns WHERE order_id = ? LIMIT 1');
        $chk->execute([$orderId]);
        if ($chk->fetch(PDO::FETCH_ASSOC)) {
            json_error('A return or refund request already exists for this order.', 422);
        }

        $body = json_decode(file_get_contents('php://input') ?: '[]', true);
        if (!is_array($body)) {
            $body = $_POST;
        }

        $reason = trim((string) ($body['reason'] ?? ''));
        $details = trim((string) ($body['details'] ?? ''));
        if ($reason === '') {
            json_error('Please select or enter a return reason.', 422);
        }
        $fullReason = $details !== '' ? ($reason . ' — ' . $details) : $reason;

        require_once __DIR__ . '/../../../includes/returns_helper.php';
        $res = create_return_case($this->pdo, $orderId, [
            'return_type'       => 'customer_return',
            'reason'            => $fullReason,
            'refund_amount_npr' => (float) ($order['total_npr'] ?? 0),
        ], $customerId, 'customer');

        if (empty($res['ok'])) {
            json_error((string) ($res['message'] ?? 'Failed to submit return request.'), 422);
        }

        $retStmt = $this->pdo->prepare(
            'SELECT return_id, return_type, reason, item_condition, status, refund_amount_npr, refund_status, refund_ref, created_at, updated_at
             FROM order_returns WHERE return_id = ? LIMIT 1'
        );
        $retStmt->execute([(int) $res['return_id']]);
        $retRow = $retStmt->fetch(PDO::FETCH_ASSOC);

        json_success('Return request submitted successfully.', [
            'return_request' => $retRow ? [
                'return_id'         => (int) $retRow['return_id'],
                'return_type'       => (string) $retRow['return_type'],
                'reason'            => (string) $retRow['reason'],
                'item_condition'    => (string) $retRow['item_condition'],
                'status'            => (string) $retRow['status'],
                'refund_amount_npr' => (float) $retRow['refund_amount_npr'],
                'refund_status'     => (string) $retRow['refund_status'],
                'refund_ref'        => !empty($retRow['refund_ref']) ? (string) $retRow['refund_ref'] : null,
                'created_at'        => (string) $retRow['created_at'],
                'updated_at'        => (string) $retRow['updated_at'],
            ] : null,
        ]);
    }
}
