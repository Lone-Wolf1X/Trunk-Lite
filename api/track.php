<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
header('Content-Type: application/json; charset=utf-8');

$orderNo = trim((string) ($_GET['order_no'] ?? ''));
$guestId = trim((string) ($_GET['guest_id'] ?? ''));
$phone = preg_replace('/\s+/', '', trim((string) ($_GET['phone'] ?? '')));

if ($phone === '' || ($orderNo === '' && $guestId === '')) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Provide phone and either order_no or guest_id.']);
    exit;
}

$pdo = db();
if ($orderNo !== '') {
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_number = ? AND ship_phone = ? LIMIT 1');
    $stmt->execute([$orderNo, $phone]);
    $orders = $stmt->fetchAll();
} else {
    $cid = parse_guest_code($guestId);
    if ($cid === null) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid guest_id format.']);
        exit;
    }
    $cStmt = $pdo->prepare('SELECT customer_id FROM customers WHERE customer_id = ? AND phone = ? AND deleted_at IS NULL LIMIT 1');
    $cStmt->execute([$cid, $phone]);
    if (!$cStmt->fetchColumn()) {
        $orders = [];
    } else {
        $oStmt = $pdo->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC');
        $oStmt->execute([$cid]);
        $orders = $oStmt->fetchAll();
    }
}

if (!$orders) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'No matching order found.']);
    exit;
}

$iStmt = $pdo->prepare('SELECT product_name, quantity, unit_price_npr, line_total_npr FROM order_items WHERE order_id = ?');
foreach ($orders as &$o) {
    $iStmt->execute([(int) $o['order_id']]);
    $o['items'] = $iStmt->fetchAll();
    $o['guest_code'] = !empty($o['customer_id']) ? guest_code((int) $o['customer_id']) : null;
}

echo json_encode(['ok' => true, 'data' => $orders], JSON_UNESCAPED_UNICODE);
