<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/campaign_helpers.php';
if (is_file(dirname(__DIR__) . '/helpers/fcm_helper.php')) {
    require_once dirname(__DIR__) . '/helpers/fcm_helper.php';
}

class StoreController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function show(int $vendorId): void
    {
        $st = $this->pdo->prepare(
            "SELECT vendor_id, business_name, short_description, logo_url, logo_webp, banner_url,
                    address_city, address_province, established_year, status, kyc_status
             FROM vendors
             WHERE vendor_id = ? AND status = 'approved'
             LIMIT 1"
        );
        $st->execute([$vendorId]);
        $v = $st->fetch(PDO::FETCH_ASSOC);
        if (!$v) {
            json_error('Seller store not found.', 404);
        }

        $rat = $this->pdo->prepare(
            "SELECT COALESCE(AVG(r.rating), 0) AS avg_rating, COUNT(r.review_id) AS review_count
             FROM product_reviews r
             JOIN products p ON p.product_id = r.product_id
             WHERE p.vendor_id = ? AND r.status = 'approved'"
        );
        $rat->execute([$vendorId]);
        $rRow = $rat->fetch(PDO::FETCH_ASSOC) ?: ['avg_rating' => 0, 'review_count' => 0];

        $pStmt = $this->pdo->prepare(
            "SELECT p.*, c.name AS category_name, c.slug AS category_slug, v.business_name AS seller_name,
                    (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                     WHERE pi.product_id = p.product_id
                     ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image,
                    (SELECT COALESCE(AVG(pr.rating), 0) FROM product_reviews pr
                     WHERE pr.product_id = p.product_id AND pr.status = 'approved') AS avg_rating,
                    (SELECT COUNT(*) FROM product_reviews pr
                     WHERE pr.product_id = p.product_id AND pr.status = 'approved') AS review_count
             FROM products p
             JOIN categories c ON c.category_id = p.category_id
             LEFT JOIN vendors v ON v.vendor_id = p.vendor_id
             WHERE p.vendor_id = ? AND p.is_active = 1 AND p.approval_status = 'approved' AND c.is_active = 1
             ORDER BY p.created_at DESC
             LIMIT 40"
        );
        $pStmt->execute([$vendorId]);
        $products = $pStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($products as &$p) {
            $p = format_api_product($this->pdo, $p);
        }
        unset($p);

        json_success('Seller store fetched.', [
            'seller' => [
                'vendor_id'         => (int) $v['vendor_id'],
                'shop_name'         => (string) $v['business_name'],
                'short_description' => $v['short_description'],
                'logo_url'          => image_full_url(!empty($v['logo_webp']) ? (string) $v['logo_webp'] : ($v['logo_url'] ?? null)),
                'banner_url'        => image_full_url($v['banner_url'] ?? null),
                'city'              => $v['address_city'],
                'province'          => $v['address_province'],
                'established_year'  => $v['established_year'] !== null ? (int) $v['established_year'] : null,
                'is_verified'       => ($v['kyc_status'] ?? '') === 'verified',
                'avg_rating'        => round((float) ($rRow['avg_rating'] ?? 0), 2),
                'review_count'      => (int) ($rRow['review_count'] ?? 0),
                'product_count'     => count($products),
            ],
            'products' => $products,
        ]);
    }

    public function chatHistory(int $vendorId): void
    {
        require_api_auth('customer');
        $customerId = (int) get_current_user_id();

        $this->pdo->prepare(
            "UPDATE seller_messages SET is_read = 1
             WHERE vendor_id = ? AND customer_id = ? AND sender_role = 'seller' AND is_read = 0"
        )->execute([$vendorId, $customerId]);

        $st = $this->pdo->prepare(
            'SELECT message_id, vendor_id, customer_id, sender_role, product_id, message, is_read, created_at
             FROM seller_messages
             WHERE vendor_id = ? AND customer_id = ?
             ORDER BY message_id ASC
             LIMIT 100'
        );
        $st->execute([$vendorId, $customerId]);
        $msgs = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($msgs as &$m) {
            $m['message_id'] = (int) $m['message_id'];
            $m['vendor_id'] = (int) $m['vendor_id'];
            $m['customer_id'] = (int) $m['customer_id'];
            $m['product_id'] = $m['product_id'] !== null ? (int) $m['product_id'] : null;
        }
        unset($m);

        json_success('Chat messages loaded.', ['messages' => $msgs]);
    }

    public function sendMessage(int $vendorId): void
    {
        require_api_auth('customer');
        $customerId = (int) get_current_user_id();
        $data = get_json_input();
        $message = trim((string) ($data['message'] ?? ''));
        $productId = !empty($data['product_id']) ? (int) $data['product_id'] : null;

        if ($message === '' || strlen($message) > 1000) {
            json_error('Message must be between 1 and 1000 characters.', 422);
        }

        $vChk = $this->pdo->prepare("SELECT business_name FROM vendors WHERE vendor_id = ? AND status = 'approved' LIMIT 1");
        $vChk->execute([$vendorId]);
        if (!$vChk->fetchColumn()) {
            json_error('Seller not found.', 404);
        }

        $this->pdo->prepare(
            "INSERT INTO seller_messages (vendor_id, customer_id, sender_role, product_id, message)
             VALUES (?, ?, 'customer', ?, ?)"
        )->execute([$vendorId, $customerId, $productId, $message]);
        $msgId = (int) $this->pdo->lastInsertId();

        if (function_exists('send_fcm_to_user')) {
            @send_fcm_to_user($this->pdo, $vendorId, 'seller', 'New Customer Message', mb_substr($message, 0, 120), [
                'type'        => 'seller_chat',
                'customer_id' => (string) $customerId,
                'link'        => '/seller/chats',
            ]);
        }

        json_success('Message sent.', [
            'message' => [
                'message_id'  => $msgId,
                'vendor_id'   => $vendorId,
                'customer_id' => $customerId,
                'sender_role' => 'customer',
                'product_id'  => $productId,
                'message'     => $message,
                'created_at'  => date('Y-m-d H:i:s'),
            ],
        ], 201);
    }
}
