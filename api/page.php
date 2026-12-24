<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
header('Content-Type: application/json; charset=utf-8');

$slug = trim((string) ($_GET['slug'] ?? 'about'));
$stmt = db()->prepare('SELECT slug, title, body, updated_at FROM pages WHERE slug = ? LIMIT 1');
$stmt->execute([$slug]);
$page = $stmt->fetch();

if (!$page) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Page not found']);
    exit;
}

echo json_encode(['ok' => true, 'data' => $page], JSON_UNESCAPED_UNICODE);
