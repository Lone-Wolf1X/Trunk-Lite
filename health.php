<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
header('Content-Type: application/json; charset=utf-8');

$dbOk = false;
try {
    $dbOk = (int) db()->query('SELECT 1')->fetchColumn() === 1;
} catch (Throwable $e) {
}
$uploadsWritable = is_writable(__DIR__ . '/assets/uploads');
$ok = $dbOk && $uploadsWritable;
http_response_code($ok ? 200 : 503);
echo json_encode([
    'ok' => $ok,
    'db' => $dbOk ? 'up' : 'down',
    'uploads_writable' => $uploadsWritable,
    'php' => PHP_VERSION,
    'time' => date('c'),
]);
