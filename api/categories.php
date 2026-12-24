<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/product_helpers.php';
header('Content-Type: application/json; charset=utf-8');

echo json_encode(['ok' => true, 'data' => get_categories()], JSON_UNESCAPED_UNICODE);
