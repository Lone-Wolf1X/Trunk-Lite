<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/review_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

$token = (string) ($_POST['_csrf'] ?? '');
if ($token === '' || !hash_equals($_SESSION['_csrf'] ?? '', $token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Session expired. Please refresh and try again.']);
    exit;
}

$pdo = db();
$cid = current_guest_id();
$name = trim((string) ($_POST['customer_name'] ?? ''));
$email = trim((string) ($_POST['customer_email'] ?? ''));

if ($cid !== null && ($name === '' || $email === '')) {
    $cStmt = $pdo->prepare('SELECT full_name, email FROM customers WHERE customer_id = ? LIMIT 1');
    $cStmt->execute([$cid]);
    if ($cRow = $cStmt->fetch(PDO::FETCH_ASSOC)) {
        if ($name === '') {
            $name = (string) ($cRow['full_name'] ?? '');
        }
        if ($email === '') {
            $email = (string) ($cRow['email'] ?? '');
        }
    }
}

$res = save_product_review($pdo, [
    'product_id'     => (int) ($_POST['product_id'] ?? 0),
    'order_id'       => (int) ($_POST['order_id'] ?? 0),
    'customer_id'    => $cid,
    'customer_name'  => $name,
    'customer_email' => $email,
    'rating'         => (int) ($_POST['rating'] ?? 5),
    'title'          => (string) ($_POST['title'] ?? ''),
    'review'         => (string) ($_POST['review'] ?? ''),
], $_FILES['review_images'] ?? []);

if (!$res['ok']) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => $res['message']]);
    exit;
}

echo json_encode([
    'ok'           => true,
    'approved'     => !empty($res['approved']),
    'message'      => $res['message'],
    'product_url'  => 'product.php?slug=' . urlencode((string) $res['product_slug']) . '#reviews-section',
    'images'       => $res['images'] ?? [],
], JSON_UNESCAPED_SLASHES);
