<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/product_helpers.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

$body = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
$itemsIn = $body['items'] ?? [];
$shipName = trim((string) ($body['ship_name'] ?? ''));
$shipPhone = preg_replace('/\s+/', '', trim((string) ($body['ship_phone'] ?? '')));
$shipCity = trim((string) ($body['ship_city'] ?? ''));
$shipAddress = trim((string) ($body['ship_address'] ?? ''));
$landmark = trim((string) ($body['landmark'] ?? ''));
$giftMsg = trim((string) ($body['gift_message'] ?? ''));
$zone = ($body['delivery_zone'] ?? 'valley') === 'outside' ? 'outside' : 'valley';
$reqPay = ($body['payment_type'] ?? 'pay_first') === 'cod' ? 'cod' : 'pay_first';

if ($shipName === '' || $shipPhone === '' || $shipCity === '' || $shipAddress === '' || !is_array($itemsIn) || !$itemsIn) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Missing required shipping details or items.']);
    exit;
}

$pdo = db();
$ids = array_values(array_unique(array_filter(array_map(static fn ($x) => (int) ($x['product_id'] ?? 0), $itemsIn))));
if (!$ids) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'No valid product IDs.']);
    exit;
}

$in = implode(',', array_fill(0, count($ids), '?'));
$stmt = $pdo->prepare(
    "SELECT p.* FROM products p
     JOIN categories c ON p.category_id = c.category_id
     WHERE p.product_id IN ($in) AND p.is_active = 1 AND p.approval_status = 'approved' AND c.is_active = 1"
);
$stmt->execute($ids);
$dbProds = [];
foreach ($stmt->fetchAll() as $r) {
    $dbProds[(int) $r['product_id']] = $r;
}

$lines = [];
$subtotal = 0.0;
$anyPayFirst = false;

foreach ($itemsIn as $it) {
    $pid = (int) ($it['product_id'] ?? 0);
    $qty = max(1, (int) ($it['qty'] ?? 1));
    if (!isset($dbProds[$pid])) {
        continue;
    }
    $p = $dbProds[$pid];
    $lineTotal = (float) $p['price_npr'] * $qty;
    $subtotal += $lineTotal;
    if ($p['payment_mode'] === 'pay_first') {
        $anyPayFirst = true;
    }
    $lines[] = ['product' => $p, 'qty' => $qty, 'line_total' => $lineTotal];
}

if (!$lines) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Selected products are unavailable.']);
    exit;
}

$codAllowed = setting('cod_enabled', '0') === '1' && !$anyPayFirst;
$paymentType = ($reqPay === 'cod' && $codAllowed) ? 'cod' : 'pay_first';
$valleyFee = (float) setting('delivery_fee_valley', '120');
$deliveryFee = $zone === 'outside' ? 250.0 : ($subtotal >= 2000 ? 0.0 : $valleyFee);
$total = $subtotal + $deliveryFee;

$pdo->beginTransaction();
try {
    $cStmt = $pdo->prepare('SELECT customer_id FROM customers WHERE phone = ? AND deleted_at IS NULL LIMIT 1');
    $cStmt->execute([$shipPhone]);
    $customerId = $cStmt->fetchColumn();
    if (!$customerId) {
        $pdo->prepare('INSERT INTO customers (full_name, phone) VALUES (?, ?)')->execute([$shipName, $shipPhone]);
        $customerId = (int) $pdo->lastInsertId();
    } else {
        $customerId = (int) $customerId;
    }

    $orderNumber = 'TRK-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $paymentStatus = $paymentType === 'pay_first' ? 'awaiting_proof' : 'cod_pending';

    $pdo->prepare(
        'INSERT INTO orders
         (order_number, customer_id, order_source, ship_name, ship_phone, ship_city, ship_address, landmark, gift_message,
          subtotal_npr, discount_npr, delivery_fee_npr, total_npr, payment_type, payment_status, order_status)
         VALUES (?, ?, "app", ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, "pending")'
    )->execute([
        $orderNumber, $customerId, $shipName, $shipPhone, $shipCity, $shipAddress,
        $landmark !== '' ? $landmark : null, $giftMsg !== '' ? $giftMsg : null,
        $subtotal, $deliveryFee, $total, $paymentType, $paymentStatus,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    $insItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price_npr, line_total_npr) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($lines as $line) {
        $p = $line['product'];
        $insItem->execute([$orderId, (int) $p['product_id'], $p['name'], $line['qty'], (float) $p['price_npr'], $line['line_total']]);
    }

    deduct_order_stock($pdo, $lines);
    $pdo->prepare('INSERT INTO order_logs (order_id, note) VALUES (?, ?)')
        ->execute([$orderId, 'Order placed via app (' . guest_code($customerId) . ')']);

    $pdo->commit();
    echo json_encode([
        'ok' => true,
        'data' => [
            'order_number' => $orderNumber,
            'guest_id' => guest_code($customerId),
            'total_npr' => $total,
            'payment_type' => $paymentType,
            'payment_status' => $paymentStatus,
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $pdo->rollBack();
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
