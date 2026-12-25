<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/campaign_helpers.php';

class CartController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    private function buildCartPayload(int $customerId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT ac.cart_id, ac.quantity, p.*, c.name AS category_name, c.slug AS category_slug,
                    (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                     WHERE pi.product_id = p.product_id
                     ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.image_id ASC LIMIT 1) AS primary_image
             FROM api_carts ac
             JOIN products p ON p.product_id = ac.product_id
             JOIN categories c ON c.category_id = p.category_id
             WHERE ac.customer_id = ?
               AND p.is_active = 1
               AND p.approval_status = 'approved'
               AND c.is_active = 1
             ORDER BY ac.added_at DESC"
        );
        $stmt->execute([$customerId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        $subtotal = 0.0;
        $itemCount = 0;

        foreach ($rows as $p) {
            attach_campaign_deal($p);
            $qty = (int)$p['quantity'];
            $effPrice = effective_price($p, $qty);
            $lineSubtotal = round($effPrice * $qty, 2);
            $subtotal += $lineSubtotal;
            $itemCount += $qty;

            $wholesaleApplied = !empty($p['is_wholesale'])
                && !empty($p['wholesale_price_npr'])
                && $qty >= (int)($p['wholesale_min_qty'] ?? 10)
                && abs($effPrice - (float)$p['wholesale_price_npr']) < 0.01;
            $dealApplied = !empty($p['campaign_deal'])
                && abs($effPrice - (float)$p['campaign_deal']['deal_price_npr']) < 0.01;

            $items[] = [
                'cart_id'           => (int)$p['cart_id'],
                'product_id'        => (int)$p['product_id'],
                'name'              => $p['name'],
                'slug'              => $p['slug'],
                'image'             => image_full_url($p['primary_image']),
                'quantity'          => $qty,
                'unit_price'        => (float)$p['price_npr'],
                'effective_price'   => $effPrice,
                'subtotal'          => $lineSubtotal,
                'stock_qty'         => (int)$p['stock_qty'],
                'wholesale_applied' => $wholesaleApplied,
                'deal_applied'      => $dealApplied,
                'category'          => [
                    'id'   => (int)$p['category_id'],
                    'name' => $p['category_name'],
                    'slug' => $p['category_slug'],
                ],
            ];
        }

        require_once __DIR__ . '/../../../includes/delivery_helpers.php';
        $subtotal = round($subtotal, 2);
        $threshold = global_free_delivery_threshold();
        $shipping = $subtotal === 0.0 ? 0.0 : ($subtotal >= $threshold ? 0.0 : default_delivery_fee());
        $total = round($subtotal + $shipping, 2);

        return [
            'items'   => $items,
            'summary' => [
                'subtotal'   => $subtotal,
                'shipping'   => $shipping,
                'total'      => $total,
                'item_count' => $itemCount,
            ],
        ];
    }

    public function index(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();
        json_response(['ok' => true, 'cart' => $this->buildCartPayload($customerId)]);
    }

    public function add(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();
        $data = get_json_input();

        $productId = (int)($data['product_id'] ?? 0);
        $qty = (int)($data['quantity'] ?? 1);

        if ($productId <= 0 || $qty <= 0) {
            json_error('Validation failed.', 422, ['product_id' => 'Valid product_id and positive quantity are required.']);
        }

        $stmt = $this->pdo->prepare(
            "SELECT product_id, stock_qty FROM products WHERE product_id = ? AND is_active = 1 AND approval_status = 'approved' LIMIT 1"
        );
        $stmt->execute([$productId]);
        $prod = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            json_error('Product not found or unavailable.', 400);
        }

        $existing = $this->pdo->prepare("SELECT cart_id, quantity FROM api_carts WHERE customer_id = ? AND product_id = ? LIMIT 1");
        $existing->execute([$customerId, $productId]);
        $row = $existing->fetch(PDO::FETCH_ASSOC);

        $newQty = $row ? ((int)$row['quantity'] + $qty) : $qty;
        if ($newQty > (int)$prod['stock_qty']) {
            json_error('Requested quantity exceeds available stock (' . (int)$prod['stock_qty'] . ').', 400);
        }

        if ($row) {
            $this->pdo->prepare("UPDATE api_carts SET quantity = ? WHERE cart_id = ?")->execute([$newQty, (int)$row['cart_id']]);
        } else {
            $this->pdo->prepare("INSERT INTO api_carts (customer_id, product_id, quantity) VALUES (?, ?, ?)")
                ->execute([$customerId, $productId, $newQty]);
        }

        json_response(['ok' => true, 'cart' => $this->buildCartPayload($customerId)]);
    }

    public function update(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();
        $data = get_json_input();

        $cartId = (int)($data['cart_id'] ?? 0);
        $qty = isset($data['quantity']) ? (int)$data['quantity'] : -1;
        if ($cartId <= 0 || $qty < 0) {
            json_error('Validation failed.', 422, ['quantity' => 'Valid cart_id and non-negative quantity are required.']);
        }

        $stmt = $this->pdo->prepare(
            "SELECT ac.cart_id, p.stock_qty
             FROM api_carts ac
             JOIN products p ON p.product_id = ac.product_id
             WHERE ac.cart_id = ? AND ac.customer_id = ?
             LIMIT 1"
        );
        $stmt->execute([$cartId, $customerId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            json_error('Cart item not found.', 404);
        }

        if ($qty === 0) {
            $this->pdo->prepare("DELETE FROM api_carts WHERE cart_id = ?")->execute([$cartId]);
        } else {
            if ($qty > (int)$row['stock_qty']) {
                json_error('Requested quantity exceeds available stock (' . (int)$row['stock_qty'] . ').', 400);
            }
            $this->pdo->prepare("UPDATE api_carts SET quantity = ? WHERE cart_id = ?")->execute([$qty, $cartId]);
        }

        json_response(['ok' => true, 'cart' => $this->buildCartPayload($customerId)]);
    }

    public function remove(int $cartId): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();

        $del = $this->pdo->prepare("DELETE FROM api_carts WHERE cart_id = ? AND customer_id = ?");
        $del->execute([$cartId, $customerId]);
        if ($del->rowCount() === 0) {
            json_error('Cart item not found.', 404);
        }

        json_response(['ok' => true, 'cart' => $this->buildCartPayload($customerId)]);
    }

    public function clear(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();
        $this->pdo->prepare("DELETE FROM api_carts WHERE customer_id = ?")->execute([$customerId]);
        json_response(['ok' => true, 'message' => 'Cart cleared']);
    }
}
