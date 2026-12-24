<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/product_helpers.php';
header('Content-Type: application/json; charset=utf-8');

$slug = trim((string) ($_GET['slug'] ?? ''));
$product = $slug !== '' ? get_product_by_slug($slug) : null;
if (!$product) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Product not found']);
    exit;
}

echo json_encode(['ok' => true, 'data' => $product], JSON_UNESCAPED_UNICODE);
