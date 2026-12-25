<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/tracking_helper.php';

class TrackingController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function show(int $orderId): void
    {
        $auth = require_api_auth();
        $role = (string) ($auth['role'] ?? 'customer');
        $uid = (int) ($auth['sub'] ?? 0);

        $stmt = $this->pdo->prepare('SELECT * FROM orders WHERE order_id = ? LIMIT 1');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            json_error('Order not found.', 404);
        }

        if ($role === 'customer' && (int) $order['customer_id'] !== $uid) {
            json_error('Forbidden.', 403);
        }
        if ($role === 'seller') {
            $chk = $this->pdo->prepare('SELECT 1 FROM order_items WHERE order_id = ? AND vendor_id = ? LIMIT 1');
            $chk->execute([$orderId, $uid]);
            if (!$chk->fetchColumn()) {
                json_error('Forbidden.', 403);
            }
        }

        $events = get_tracking_events($this->pdo, $orderId);

        $histStmt = $this->pdo->prepare(
            'SELECT id, old_status, new_status, changed_by, changed_by_role, reason, created_at
             FROM order_status_history
             WHERE order_id = ?
             ORDER BY created_at ASC, id ASC'
        );
        $histStmt->execute([$orderId]);
        $history = $histStmt->fetchAll(PDO::FETCH_ASSOC);

        json_success('Tracking details fetched.', [
            'order_id'              => (int) $order['order_id'],
            'order_number'          => $order['order_number'],
            'order_status'          => $order['order_status'],
            'payment_status'        => $order['payment_status'],
            'courier_name'          => $order['courier_name'],
            'tracking_code'         => $order['tracking_code'],
            'tracking_url'          => $order['tracking_url'],
            'tracking_type'         => $order['tracking_type'],
            'delivery_estimate'     => $order['delivery_estimate'],
            'last_tracking_sync_at' => $order['last_tracking_sync_at'],
            'tracking_events'       => $events,
            'status_history'        => $history,
        ]);
    }

    public function sync(): void
    {
        $auth = require_api_auth();
        $role = (string) ($auth['role'] ?? 'customer');
        $uid = (int) ($auth['sub'] ?? 0);

        $data = get_json_input();
        $orderId = (int) ($data['order_id'] ?? $_GET['order_id'] ?? 0);
        if ($orderId <= 0) {
            json_error('order_id is required.', 422);
        }

        $stmt = $this->pdo->prepare('SELECT order_id, customer_id FROM orders WHERE order_id = ? LIMIT 1');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            json_error('Order not found.', 404);
        }

        if ($role === 'customer' && (int) $order['customer_id'] !== $uid) {
            json_error('Forbidden.', 403);
        }
        if ($role === 'seller') {
            $chk = $this->pdo->prepare('SELECT 1 FROM order_items WHERE order_id = ? AND vendor_id = ? LIMIT 1');
            $chk->execute([$orderId, $uid]);
            if (!$chk->fetchColumn()) {
                json_error('Forbidden.', 403);
            }
        }

        $res = sync_tracking_from_api($this->pdo, $orderId);
        json_response([
            'ok'           => (bool) $res['ok'],
            'message'      => (string) $res['message'],
            'events_added' => (int) ($res['events_added'] ?? 0),
        ], $res['ok'] ? 200 : 400);
    }
}
