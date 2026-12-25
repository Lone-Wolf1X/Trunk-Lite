<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/delivery_helpers.php';

header('Content-Type: application/json; charset=utf-8');

$province = trim((string) ($_GET['province'] ?? ''));
$district = trim((string) ($_GET['district'] ?? ''));
$municipality = trim((string) ($_GET['municipality'] ?? ''));
$subtotal = max(0.0, (float) ($_GET['subtotal'] ?? 0));

$quote = calculate_delivery_quote(db(), $subtotal, $province, $district, $municipality);

echo json_encode([
    'ok'                 => true,
    'deliverable'        => (bool) $quote['deliverable'],
    'location_selected'  => (bool) $quote['location_selected'],
    'fee'                => (float) $quote['fee'],
    'fee_formatted'      => $quote['fee'] <= 0 ? 'Free' : money($quote['fee']),
    'is_free'            => (bool) $quote['is_free'],
    'threshold'          => (float) $quote['threshold'],
    'remaining_for_free' => (float) $quote['remaining_for_free'],
    'reason'             => (string) $quote['reason'],
    'total'              => round($subtotal + (float) $quote['fee'], 2),
    'total_formatted'    => money($subtotal + (float) $quote['fee']),
], JSON_UNESCAPED_UNICODE);
