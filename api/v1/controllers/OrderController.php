<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/campaign_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/order_flow_helper.php';
require_once dirname(__DIR__, 3) . '/includes/payment_methods_helper.php';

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
        $subtotal = round($subtotal, 2);
        $quote = calculate_delivery_quote($this->pdo, $subtotal, $province, $city, $city);
        if (!$quote['deliverable']) {
            json_error((string) $quote['reason'], 422);
        }
        $deliveryFee = (float) $quote['fee'];
        $total = round($subtotal + $deliveryFee, 2);

        $paymentType = $paymentMode === 'cod' ? 'cod' : 'pay_first';
        $codEnabledGlobal = function_exists('setting') ? (setting('cod_enabled', '0') === '1') : false;
        if ($paymentType === 'cod' && (!$codEnabledGlobal || $anyPayFirstOnly)) {
            json_error('Cash on Delivery is currently unavailable for your selection. Please choose Prepayment.', 422, [
                'payment_mode' => 'Cash on Delivery is currently disabled.',
            ]);
        }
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
                    payment_type, payment_status, order_status
                 ) VALUES (?, ?, 'app', ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, 'pending')"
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
                $deliveryFee,
                $total,
                $paymentType,
                $paymentStatus,
            ]);
            $orderId = (int)$this->pdo->lastInsertId();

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

        json_response([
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
        ], 201);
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

        $thumbStmt = $this->pdo->prepare(
            "SELECT COALESCE(pi.thumb_url, pi.image_path) AS img
             FROM order_items oi
             LEFT JOIN product_images pi ON pi.product_id = oi.product_id
             WHERE oi.order_id = ?
             GROUP BY oi.order_item_id
             LIMIT 3"
        );
        foreach ($orders as &$o) {
            $thumbStmt->execute([(int)$o['order_id']]);
            $o['thumbnails'] = array_values(array_filter(array_map(
                fn($r) => image_full_url($r['img']),
                $thumbStmt->fetchAll(PDO::FETCH_ASSOC)
            )));
            $o['order_id'] = (int)$o['order_id'];
            $o['total_npr'] = (float)$o['total_npr'];
            $o['item_count'] = (int)$o['item_count'];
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
            $it['image'] = image_full_url($it['image']);
            $it['seller_name'] = $it['seller_name'] ?: 'TRUNK Official';
        }
        unset($it);

        $trackingEvents = get_tracking_events($this->pdo, $orderId);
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

        json_success('Order fetched.', [
            'order'           => $order,
            'items'           => $items,
            'payments'        => $payments,
            'tracking_events' => $trackingEvents,
            'status_history'  => $statusHistory,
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
}
