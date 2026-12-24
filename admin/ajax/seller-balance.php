<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/helpers.php';
require_admin();

header('Content-Type: application/json; charset=utf-8');
$vid = (int) ($_GET['vendor_id'] ?? 0);
$stmt = db()->prepare(
    'SELECT vendor_id, business_name, total_earnings, total_settled, pending_balance, bank_name, bank_account_no, esewa_id, connectips_id
     FROM vendors WHERE vendor_id = ? LIMIT 1'
);
$stmt->execute([$vid]);
$row = $stmt->fetch();

if (!$row) {
    echo json_encode(['ok' => false]);
    exit;
}
echo json_encode(['ok' => true, 'data' => $row]);
