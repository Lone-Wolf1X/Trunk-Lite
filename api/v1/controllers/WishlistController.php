<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/campaign_helpers.php';

class WishlistController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function index(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();

        $stmt = $this->pdo->prepare(
            "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                    (SELECT AVG(r.rating) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = 'approved') AS avg_rating,
                    (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = 'approved') AS review_count
             FROM api_wishlists aw
             JOIN products p ON p.product_id = aw.product_id
             JOIN categories c ON c.category_id = p.category_id
             WHERE aw.customer_id = ? AND p.is_active = 1 AND p.approval_status = 'approved'
             ORDER BY aw.added_at DESC"
        );
        $stmt->execute([$customerId]);
        $items = array_map(
            fn(array $p): array => format_api_product($this->pdo, $p, true),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );

        json_response(['ok' => true, 'items' => $items]);
    }

    public function add(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();
        $data = get_json_input();

        $productId = (int)($data['product_id'] ?? 0);
        if ($productId <= 0) {
            json_error('Validation failed.', 422, ['product_id' => 'product_id is required.']);
        }

        $chk = $this->pdo->prepare("SELECT 1 FROM products WHERE product_id = ? AND is_active = 1 LIMIT 1");
        $chk->execute([$productId]);
        if (!$chk->fetchColumn()) {
            json_error('Product not found.', 404);
        }

        $this->pdo->prepare('INSERT IGNORE INTO api_wishlists (customer_id, product_id) VALUES (?, ?)')
            ->execute([$customerId, $productId]);

        json_response(['ok' => true, 'message' => 'Added to wishlist']);
    }

    public function remove(int $productId): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();

        $del = $this->pdo->prepare('DELETE FROM api_wishlists WHERE customer_id = ? AND product_id = ?');
        $del->execute([$customerId, $productId]);
        if ($del->rowCount() === 0) {
            json_error('Wishlist item not found.', 404);
        }

        json_response(['ok' => true, 'message' => 'Removed from wishlist']);
    }
}
