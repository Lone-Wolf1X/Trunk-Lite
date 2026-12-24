<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

$body = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
$name = trim((string) ($body['name'] ?? ''));
$phone = preg_replace('/\s+/', '', trim((string) ($body['phone'] ?? '')));
$orderNo = trim((string) ($body['order_number'] ?? ''));
$desc = trim((string) ($body['description'] ?? ''));

if ($name === '' || $phone === '' || $desc === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'name, phone, and description are required.']);
    exit;
}

$deadline = (new DateTimeImmutable('+15 days'))->format('Y-m-d');
db()->prepare('INSERT INTO grievances (name, phone, order_number, description, deadline_date) VALUES (?, ?, ?, ?, ?)')
    ->execute([$name, $phone, $orderNo !== '' ? $orderNo : null, $desc, $deadline]);

echo json_encode(['ok' => true, 'deadline_date' => $deadline]);
