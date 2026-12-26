<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/campaign_helpers.php';

class ProductController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function index(): void
    {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(48, (int)($_GET['per_page'] ?? 24)));
        $minPrice = $_GET['min_price'] ?? '';
        $maxPrice = $_GET['max_price'] ?? '';

        if (($minPrice !== '' && !is_numeric($minPrice)) || ($maxPrice !== '' && !is_numeric($maxPrice))) {
            json_error('Invalid price filter.', 400);
        }

        $opts = [
            'category'  => trim((string)($_GET['category'] ?? '')),
            'q'         => trim((string)($_GET['q'] ?? '')),
            'gender'    => trim((string)($_GET['gender'] ?? '')),
            'min_price' => $minPrice,
            'max_price' => $maxPrice,
            'on_sale'   => !empty($_GET['on_sale']) ? 1 : 0,
            'sort'      => trim((string)($_GET['sort'] ?? 'newest')),
            'page'      => $page,
            'per_page'  => $perPage,
        ];

        $res = search_products_paginated($opts);
        $items = array_map(
            fn(array $p): array => format_api_product($this->pdo, $p, true),
            $res['products']
        );

        $pages = (int)$res['pages'];
        json_success('Products fetched.', [
            'products'   => $items,
            'pagination' => [
                'total'     => (int)$res['total'],
                'pages'     => $pages,
                'page'      => (int)$res['page'],
                'per_page'  => (int)$res['per_page'],
                'next_page' => $res['page'] < $pages ? $res['page'] + 1 : null,
                'prev_page' => $res['page'] > 1 ? $res['page'] - 1 : null,
            ],
        ]);
    }

    public function show(string $slug): void
    {
        $product = get_product_by_slug($slug);
        if (!$product) {
            json_error('Product not found.', 404);
        }

        $productId = (int)$product['product_id'];
        $formatted = format_api_product($this->pdo, $product, true, true);
        $formatted['description'] = $product['description'] ?? '';
        $formatted['vendor_id'] = isset($product['vendor_id']) ? (int)$product['vendor_id'] : null;
        $formatted['vendor_name'] = $product['vendor_name'] ?? 'TRUNK Official';
        $formatted['vendor_logo'] = null;
        if (!empty($formatted['vendor_id'])) {
            $vLogoStmt = $this->pdo->prepare("SELECT COALESCE(NULLIF(logo_webp, ''), logo_url) FROM vendors WHERE vendor_id = ? LIMIT 1");
            $vLogoStmt->execute([$formatted['vendor_id']]);
            $vLogoPath = $vLogoStmt->fetchColumn();
            $formatted['vendor_logo'] = $vLogoPath ? image_full_url((string)$vLogoPath) : null;
        }

        $revStmt = $this->pdo->prepare(
            "SELECT review_id AS id, customer_name, rating, title, review, images_json, is_verified_purchase, created_at
             FROM product_reviews
             WHERE product_id = ? AND status = 'approved'
             ORDER BY created_at DESC
             LIMIT 10"
        );
        $revStmt->execute([$productId]);
        $reviews = array_map(static function (array $rv): array {
            $imgs = json_decode((string) ($rv['images_json'] ?? ''), true);
            $rv['images'] = is_array($imgs) ? array_map(static fn ($p) => image_full_url((string) $p), $imgs) : [];
            $rv['is_verified_purchase'] = !empty($rv['is_verified_purchase']);
            unset($rv['images_json']);
            return $rv;
        }, $revStmt->fetchAll(PDO::FETCH_ASSOC));

        $statStmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS cnt, AVG(rating) AS avg_r FROM product_reviews WHERE product_id = ? AND status = 'approved'"
        );
        $statStmt->execute([$productId]);
        $stat = $statStmt->fetch(PDO::FETCH_ASSOC);

        $relatedRaw = get_related_products((int)$product['category_id'], $productId, 4);
        $related = array_map(
            fn(array $rp): array => format_api_product($this->pdo, $rp, false),
            $relatedRaw
        );

        json_success('Product fetched.', [
            'product'      => $formatted,
            'images'       => $formatted['images'],
            'reviews'      => $reviews,
            'avg_rating'   => $stat && $stat['avg_r'] !== null ? round((float)$stat['avg_r'], 2) : 0.0,
            'review_count' => (int)($stat['cnt'] ?? 0),
            'related'      => $related,
        ]);
    }

    public function reviews(int $productId): void
    {
        $exists = $this->pdo->prepare("SELECT 1 FROM products WHERE product_id = ? AND is_active = 1 LIMIT 1");
        $exists->execute([$productId]);
        if (!$exists->fetchColumn()) {
            json_error('Product not found.', 404);
        }

        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 10)));
        $offset = ($page - 1) * $perPage;

        $statStmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS total, AVG(rating) AS avg_rating
             FROM product_reviews
             WHERE product_id = ? AND status = 'approved'"
        );
        $statStmt->execute([$productId]);
        $stat = $statStmt->fetch(PDO::FETCH_ASSOC);
        $total = (int)($stat['total'] ?? 0);
        $pages = $total > 0 ? (int)ceil($total / $perPage) : 1;

        $stmt = $this->pdo->prepare(
            "SELECT review_id AS id, customer_name, rating, title, review, images_json, is_verified_purchase, created_at
             FROM product_reviews
             WHERE product_id = ? AND status = 'approved'
             ORDER BY created_at DESC
             LIMIT ? OFFSET ?"
        );
        $stmt->bindValue(1, $productId, PDO::PARAM_INT);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = array_map(static function (array $rv): array {
            $imgs = json_decode((string) ($rv['images_json'] ?? ''), true);
            $rv['images'] = is_array($imgs) ? array_map(static fn ($p) => image_full_url((string) $p), $imgs) : [];
            $rv['is_verified_purchase'] = !empty($rv['is_verified_purchase']);
            unset($rv['images_json']);
            return $rv;
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));

        json_success('Reviews fetched.', [
            'reviews'    => $rows,
            'avg_rating' => $stat && $stat['avg_rating'] !== null ? round((float)$stat['avg_rating'], 2) : 0.0,
            'pagination' => [
                'total'     => $total,
                'pages'     => $pages,
                'page'      => $page,
                'per_page'  => $perPage,
                'next_page' => $page < $pages ? $page + 1 : null,
                'prev_page' => $page > 1 ? $page - 1 : null,
            ],
        ]);
    }

    public function submitReview(int $productId): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();

        $prodStmt = $this->pdo->prepare("SELECT product_id, name FROM products WHERE product_id = ? AND is_active = 1 LIMIT 1");
        $prodStmt->execute([$productId]);
        $prod = $prodStmt->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            json_error('Product not found.', 404);
        }

        $isMultipart = !empty($_POST) || !empty($_FILES);
        $data = $isMultipart ? $_POST : get_json_input();
        $rating = $data['rating'] ?? null;
        $title = trim((string)($data['title'] ?? ''));
        $review = trim((string)($data['review'] ?? ''));
        $orderId = !empty($data['order_id']) ? (int)$data['order_id'] : null;

        $errors = [];
        if (!is_numeric($rating) || (int)$rating < 1 || (int)$rating > 5) {
            $errors['rating'] = 'Rating must be between 1 and 5.';
        }
        if (mb_strlen($review) < 10) {
            $errors['review'] = 'Review must be at least 10 characters.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $custStmt = $this->pdo->prepare("SELECT full_name, email FROM customers WHERE customer_id = ? LIMIT 1");
        $custStmt->execute([$customerId]);
        $cust = $custStmt->fetch(PDO::FETCH_ASSOC) ?: ['full_name' => 'Customer', 'email' => null];

        require_once __DIR__ . '/../../../includes/review_helpers.php';
        $rawFiles = $_FILES['images'] ?? $_FILES['review_images'] ?? [];
        $res = save_product_review($this->pdo, [
            'product_id'     => $productId,
            'customer_id'    => $customerId,
            'order_id'       => $orderId,
            'customer_name'  => (string)($cust['full_name'] ?? 'Customer'),
            'customer_email' => (string)($cust['email'] ?? ''),
            'rating'         => (int)$rating,
            'title'          => $title,
            'review'         => $review,
        ], is_array($rawFiles) ? $rawFiles : []);

        if (empty($res['ok'])) {
            json_error((string)($res['message'] ?? 'Could not submit review.'), 422);
        }

        $isApproved = !empty($res['approved']);
        send_fcm_to_role(
            $this->pdo,
            'admin',
            $isApproved ? 'New Verified Review' : 'New Review Pending',
            "{$prod['name']} — {$rating} stars",
            [
                'type' => $isApproved ? 'review_submitted' : 'review_pending',
                'link' => '/admin/reviews',
            ]
        );

        json_success((string)($res['message'] ?? 'Review submitted.'), [
            'approved' => $isApproved,
        ], 201);
    }
}
