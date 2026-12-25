<?php
declare(strict_types=1);

$fcmHelperPath = dirname(__DIR__) . '/api/v1/helpers/fcm_helper.php';
if (file_exists($fcmHelperPath) && !function_exists('send_fcm_to_user')) {
    require_once $fcmHelperPath;
}

function get_courier_providers(): array
{
    static $providers = null;
    if ($providers === null) {
        $path = dirname(__DIR__) . '/config/couriers.php';
        $providers = file_exists($path) ? (array) require $path : [];
    }
    return $providers;
}

function build_tracking_url(string $courier, string $trackingCode, string $manualUrl = ''): string
{
    $manualUrl = trim($manualUrl);
    if ($manualUrl !== '') {
        return $manualUrl;
    }

    $trackingCode = trim($trackingCode);
    $courier = trim($courier);
    if ($trackingCode === '' || $courier === '') {
        return '';
    }

    $providers = get_courier_providers();
    $matched = null;

    if (isset($providers[$courier])) {
        $matched = $providers[$courier];
    } else {
        $needle = strtolower($courier);
        foreach ($providers as $slug => $info) {
            if (strtolower($slug) === $needle || strtolower((string) ($info['name'] ?? '')) === $needle) {
                $matched = $info;
                break;
            }
        }
    }

    if (!$matched || empty($matched['tracking_url_template'])) {
        return '';
    }

    return str_replace('{tracking_number}', rawurlencode($trackingCode), (string) $matched['tracking_url_template']);
}

function tracking_notify_customer(PDO $pdo, int $orderId, string $type, string $title, string $body): void
{
    try {
        $stmt = $pdo->prepare('SELECT customer_id, order_number FROM orders WHERE order_id = ? LIMIT 1');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order || empty($order['customer_id'])) {
            return;
        }
        $customerId = (int) $order['customer_id'];
        $link = '/order/' . $orderId;

        $pdo->prepare(
            "INSERT INTO notifications (user_id, role, type, title, body, link)
             VALUES (?, 'customer', ?, ?, ?, ?)"
        )->execute([$customerId, $type, $title, $body, $link]);

        if (function_exists('send_fcm_to_user')) {
            send_fcm_to_user($pdo, $customerId, 'customer', $title, $body, [
                'type'     => $type,
                'order_id' => (string) $orderId,
                'link'     => $link,
            ]);
        }
    } catch (Throwable $e) {
        error_log('tracking_notify_customer error: ' . $e->getMessage());
    }
}

function add_tracking_event(
    PDO $pdo,
    int $orderId,
    string $eventType,
    string $title,
    ?string $desc = null,
    ?string $location = null,
    string $source = 'manual',
    ?array $apiPayload = null
): int {
    $allowedTypes = ['picked', 'in_transit', 'out_for_delivery', 'delivered', 'exception', 'other'];
    if (!in_array($eventType, $allowedTypes, true)) {
        $eventType = 'other';
    }
    $source = in_array($source, ['manual', 'api'], true) ? $source : 'manual';
    $payloadJson = $apiPayload !== null ? json_encode($apiPayload, JSON_UNESCAPED_UNICODE) : null;

    $stmt = $pdo->prepare(
        'INSERT INTO order_tracking_events (order_id, event_type, event_title, event_description, location, source, api_payload)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $orderId,
        $eventType,
        trim($title) !== '' ? trim($title) : ucfirst(str_replace('_', ' ', $eventType)),
        $desc !== null && trim($desc) !== '' ? trim($desc) : null,
        $location !== null && trim($location) !== '' ? trim($location) : null,
        $source,
        $payloadJson,
    ]);
    $eventId = (int) $pdo->lastInsertId();

    if ($eventType === 'out_for_delivery' || $eventType === 'delivered') {
        $ordStmt = $pdo->prepare('SELECT order_number FROM orders WHERE order_id = ? LIMIT 1');
        $ordStmt->execute([$orderId]);
        $orderNo = (string) ($ordStmt->fetchColumn() ?: ('#' . $orderId));
        $notifTitle = $eventType === 'out_for_delivery' ? 'Out for Delivery' : 'Order Delivered';
        $notifBody = $eventType === 'out_for_delivery'
            ? "Your order {$orderNo} is out for delivery" . ($location ? " ({$location})" : '') . '.'
            : "Your order {$orderNo} has been delivered.";
        tracking_notify_customer($pdo, $orderId, 'order_tracking', $notifTitle, $notifBody);
    }

    return $eventId;
}

function get_tracking_events(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, order_id, event_type, event_title, event_description, location, event_time, source
         FROM order_tracking_events
         WHERE order_id = ?
         ORDER BY event_time ASC, id ASC'
    );
    $stmt->execute([$orderId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function sync_tracking_from_api(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare('SELECT order_id, courier_name, tracking_code, courier_api_provider FROM orders WHERE order_id = ? LIMIT 1');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return ['ok' => false, 'message' => 'Order not found.', 'events_added' => 0];
    }

    $courier = trim((string) ($order['courier_api_provider'] ?? $order['courier_name'] ?? ''));
    $trackingCode = trim((string) ($order['tracking_code'] ?? ''));
    if ($courier === '' || $trackingCode === '') {
        return ['ok' => false, 'message' => 'Courier and tracking code are required to sync.', 'events_added' => 0];
    }

    $providers = get_courier_providers();
    $providerCfg = $providers[$courier] ?? null;
    if (!$providerCfg || empty($providerCfg['api_enabled'])) {
        return ['ok' => false, 'message' => 'Live API tracking is not enabled for this courier.', 'events_added' => 0];
    }

    $apiHelper = dirname(__DIR__) . '/api/v1/helpers/tracking_api_helper.php';
    if (file_exists($apiHelper) && !function_exists('call_courier_api')) {
        require_once $apiHelper;
    }
    if (!function_exists('call_courier_api')) {
        return ['ok' => false, 'message' => 'Courier API helper unavailable.', 'events_added' => 0];
    }

    $apiRes = call_courier_api((string) $providerCfg['api_provider'], $trackingCode);
    if (empty($apiRes['ok'])) {
        return ['ok' => false, 'message' => (string) ($apiRes['message'] ?? 'Courier API sync failed.'), 'events_added' => 0];
    }

    $added = 0;
    $events = is_array($apiRes['events'] ?? null) ? $apiRes['events'] : [];
    foreach ($events as $ev) {
        add_tracking_event(
            $pdo,
            $orderId,
            (string) ($ev['event_type'] ?? 'in_transit'),
            (string) ($ev['title'] ?? 'Tracking Update'),
            isset($ev['description']) ? (string) $ev['description'] : null,
            isset($ev['location']) ? (string) $ev['location'] : null,
            'api',
            $ev
        );
        $added++;
    }

    $pdo->prepare('UPDATE orders SET last_tracking_sync_at = NOW(), courier_api_data = ? WHERE order_id = ?')
        ->execute([json_encode($apiRes, JSON_UNESCAPED_UNICODE), $orderId]);

    return ['ok' => true, 'message' => 'Tracking synced.', 'events_added' => $added];
}
