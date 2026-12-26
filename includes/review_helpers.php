<?php
declare(strict_types=1);

require_once __DIR__ . '/product_helpers.php';

function decode_review_images(?string $json): array
{
    if ($json === null || trim($json) === '') {
        return [];
    }
    $arr = json_decode($json, true);
    if (!is_array($arr)) {
        return [];
    }
    $out = [];
    foreach ($arr as $path) {
        $p = trim((string) $path);
        if ($p !== '' && strpos($p, '..') === false) {
            $out[] = ltrim($p, '/');
        }
    }
    return $out;
}

function normalize_review_files(?array $filesInput): array
{
    if (!$filesInput || !isset($filesInput['name'])) {
        return [];
    }
    $out = [];
    if (is_array($filesInput['name'])) {
        $count = count($filesInput['name']);
        for ($i = 0; $i < $count; $i++) {
            if (($filesInput['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = [
                'name'     => $filesInput['name'][$i] ?? '',
                'type'     => $filesInput['type'][$i] ?? '',
                'tmp_name' => $filesInput['tmp_name'][$i] ?? '',
                'error'    => $filesInput['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size'     => $filesInput['size'][$i] ?? 0,
            ];
        }
    } elseif (($filesInput['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $out[] = $filesInput;
    }
    return array_slice($out, 0, 4);
}

function get_pending_delivered_review_items(PDO $pdo, int $customerId, int $limit = 6): array
{
    if ($customerId <= 0) {
        return [];
    }
    try {
        $stmt = $pdo->prepare(
            "SELECT o.order_id, o.order_number, o.delivered_at, o.created_at,
                    oi.product_id, oi.product_name,
                    p.slug AS product_slug,
                    (SELECT COALESCE(pi.thumb_url, pi.image_path)
                     FROM product_images pi
                     WHERE pi.product_id = p.product_id
                     ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.image_id ASC
                     LIMIT 1) AS thumb
             FROM orders o
             JOIN order_items oi ON oi.order_id = o.order_id
             JOIN products p ON p.product_id = oi.product_id
             WHERE o.customer_id = ?
               AND o.order_status = 'delivered'
               AND p.is_active = 1
               AND NOT EXISTS (
                   SELECT 1 FROM product_reviews pr
                   WHERE pr.product_id = oi.product_id
                     AND (pr.order_id = o.order_id OR pr.customer_id = o.customer_id)
               )
             ORDER BY COALESCE(o.delivered_at, o.created_at) DESC, oi.order_item_id ASC
             LIMIT ?"
        );
        $stmt->bindValue(1, $customerId, PDO::PARAM_INT);
        $stmt->bindValue(2, max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $img = !empty($r['thumb']) ? (string) $r['thumb'] : '';
            $r['thumb'] = $img !== '' ? $img : 'assets/images/banner.png';
        }
        unset($r);
        return $rows;
    } catch (Throwable $e) {
        error_log('get_pending_delivered_review_items error: ' . $e->getMessage());
        return [];
    }
}

function find_delivered_order_for_review(PDO $pdo, int $customerId, int $productId, ?int $requestedOrderId = null): ?int
{
    if ($customerId <= 0 || $productId <= 0) {
        return null;
    }
    $sql = "SELECT o.order_id
            FROM orders o
            JOIN order_items oi ON oi.order_id = o.order_id
            WHERE o.customer_id = ?
              AND o.order_status = 'delivered'
              AND oi.product_id = ?";
    $params = [$customerId, $productId];
    if ($requestedOrderId !== null && $requestedOrderId > 0) {
        $sql .= ' AND o.order_id = ?';
        $params[] = $requestedOrderId;
    }
    $sql .= ' ORDER BY COALESCE(o.delivered_at, o.created_at) DESC LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $oid = $stmt->fetchColumn();
    return $oid ? (int) $oid : null;
}

function save_product_review(PDO $pdo, array $input, array $rawFiles = []): array
{
    $productId = (int) ($input['product_id'] ?? 0);
    $customerId = !empty($input['customer_id']) ? (int) $input['customer_id'] : null;
    $requestedOrderId = !empty($input['order_id']) ? (int) $input['order_id'] : null;
    $rName = trim((string) ($input['customer_name'] ?? ''));
    $rEmail = trim((string) ($input['customer_email'] ?? ''));
    $rating = max(1, min(5, (int) ($input['rating'] ?? 5)));
    $title = trim((string) ($input['title'] ?? ''));
    $reviewText = trim((string) ($input['review'] ?? ''));

    if ($productId <= 0) {
        return ['ok' => false, 'message' => 'Invalid product selected.'];
    }
    $pStmt = $pdo->prepare('SELECT product_id, name, slug FROM products WHERE product_id = ? AND is_active = 1 LIMIT 1');
    $pStmt->execute([$productId]);
    $product = $pStmt->fetch(PDO::FETCH_ASSOC);
    if (!$product) {
        return ['ok' => false, 'message' => 'Product not found.'];
    }

    if ($rName === '' || $reviewText === '') {
        return ['ok' => false, 'message' => 'Please enter your name and review message.'];
    }
    if ($rEmail !== '' && !filter_var($rEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'Please enter a valid email address.'];
    }

    // Check delivered purchase verification (customer-centric: only delivered buyers can review)
    $verifiedOrderId = $customerId !== null
        ? find_delivered_order_for_review($pdo, $customerId, $productId, $requestedOrderId)
        : null;
    if ($verifiedOrderId === null) {
        return ['ok' => false, 'message' => 'Only customers who have received a delivered order for this product can submit a review.'];
    }
    $isVerifiedPurchase = true;

    if ($verifiedOrderId !== null) {
        $dup = $pdo->prepare('SELECT review_id FROM product_reviews WHERE product_id = ? AND (order_id = ? OR (customer_id IS NOT NULL AND customer_id = ?)) LIMIT 1');
        $dup->execute([$productId, $verifiedOrderId, $customerId]);
        if ($dup->fetchColumn()) {
            return ['ok' => false, 'message' => 'You have already reviewed this delivered product.'];
        }
    }

    // Upload up to 4 review photos
    $files = normalize_review_files($rawFiles);
    $uploadedPaths = [];
    foreach ($files as $f) {
        $saved = safe_upload_image($f, 'reviews', 5242880);
        if ($saved === null) {
            return ['ok' => false, 'message' => 'Invalid review photo. Only JPG, PNG, or WebP images up to 5 MB are allowed.'];
        }
        $uploadedPaths[] = $saved;
    }

    $status = $isVerifiedPurchase ? 'approved' : 'pending';
    $imagesJson = $uploadedPaths ? json_encode($uploadedPaths, JSON_UNESCAPED_SLASHES) : null;

    $pdo->prepare(
        'INSERT INTO product_reviews
         (product_id, order_id, customer_id, customer_name, customer_email, rating, title, review, images_json, status, is_verified_purchase)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $productId,
        $verifiedOrderId,
        $customerId,
        $rName,
        $rEmail !== '' ? $rEmail : null,
        $rating,
        $title !== '' ? $title : null,
        $reviewText,
        $imagesJson,
        $status,
        $isVerifiedPurchase ? 1 : 0,
    ]);

    $notifTitle = $isVerifiedPurchase ? 'New verified buyer review' : 'New product review';
    notify_panel(
        'admin',
        null,
        $isVerifiedPurchase ? 'review_submitted' : 'review_pending',
        $notifTitle,
        "{$rName} rated {$product['name']} ({$rating}/5)" . ($uploadedPaths ? ' with ' . count($uploadedPaths) . ' photo(s)' : ''),
        '/admin/reviews.php'
    );

    $msg = $isVerifiedPurchase
        ? 'Thank you! Your verified review' . ($uploadedPaths ? ' & photos are' : ' is') . ' now live on the product page.'
        : 'Thank you! Your review has been submitted and will appear once approved.';

    return [
        'ok'           => true,
        'approved'     => $isVerifiedPurchase,
        'product_slug' => (string) $product['slug'],
        'images'       => $uploadedPaths,
        'message'      => $msg,
    ];
}
