<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

$orderNo = trim((string) ($_POST['order_no'] ?? ''));
$phone = preg_replace('/\s+/', '', trim((string) ($_POST['phone'] ?? '')));
$method = (string) ($_POST['method'] ?? 'bank_qr');
if (!in_array($method, ['bank_qr', 'esewa', 'khalti', 'bank_transfer'], true)) {
    $method = 'bank_qr';
}
$txnRef = trim((string) ($_POST['txn_ref'] ?? ''));

$pdo = db();
$stmt = $pdo->prepare('SELECT * FROM orders WHERE order_number = ? AND ship_phone = ? LIMIT 1');
$stmt->execute([$orderNo, $phone]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Order not found.']);
    exit;
}

$hasUpload = !empty($_FILES['proof_image']['name']);
$proofPath = $hasUpload ? safe_upload_image($_FILES['proof_image'], 'proofs') : null;
if ($hasUpload && $proofPath === null) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid image file (JPG/PNG/WebP max 5MB).']);
    exit;
}

if ($txnRef === '' && $proofPath === null) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Provide txn_ref or proof_image.']);
    exit;
}

if ($txnRef !== '') {
    $dup = $pdo->prepare('SELECT payment_id FROM payments WHERE txn_ref = ? LIMIT 1');
    $dup->execute([$txnRef]);
    if ($dup->fetchColumn()) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'Duplicate transaction reference.']);
        exit;
    }
}

$pdo->prepare('INSERT INTO payments (order_id, method, amount_npr, txn_ref, proof_path) VALUES (?, ?, ?, ?, ?)')
    ->execute([(int) $order['order_id'], $method, (float) $order['total_npr'], $txnRef !== '' ? $txnRef : null, $proofPath]);

$pdo->prepare('UPDATE orders SET payment_status = "under_verification" WHERE order_id = ? AND payment_status IN ("awaiting_proof", "rejected")')
    ->execute([(int) $order['order_id']]);

echo json_encode(['ok' => true, 'message' => 'Payment proof submitted.']);
