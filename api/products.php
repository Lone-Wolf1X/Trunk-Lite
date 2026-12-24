<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/product_helpers.php';
header('Content-Type: application/json; charset=utf-8');

$cat = trim((string) ($_GET['category'] ?? ''));
$q = trim((string) ($_GET['q'] ?? ''));
$gender = trim((string) ($_GET['gender'] ?? ''));

echo json_encode(['ok' => true, 'data' => get_products($cat, $q, $gender, 80)], JSON_UNESCAPED_UNICODE);
