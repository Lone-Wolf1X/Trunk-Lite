<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/bulk_suggestions.php';
require_seller();

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true, 'data' => get_csv_column_guide()], JSON_UNESCAPED_UNICODE);
