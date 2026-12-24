<?php
declare(strict_types=1);

function get_vendor_allowed_categories(PDO $pdo, int $vendorId): array
{
    $stmt = $pdo->prepare(
        'SELECT c.category_id, c.name, c.slug, c.season_tag, c.category_type,
                vc.allowed_type, vc.max_products, vc.max_wholesale_products
         FROM vendor_categories vc
         JOIN categories c ON c.category_id = vc.category_id
         WHERE vc.vendor_id = ? AND c.is_active = 1
         ORDER BY c.sort_order ASC, c.name ASC'
    );
    $stmt->execute([$vendorId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function detect_csv_headers(array $firstRow): array
{
    $map = [];
    foreach ($firstRow as $idx => $col) {
        $clean = strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $col)));
        $clean = preg_replace('/[^a-z0-9_]+/', '_', $clean);
        if ($clean !== '') {
            $map[$clean] = $idx;
        }
    }
    return $map;
}

function validate_bulk_row(array $row, array $allowedCategories, PDO $pdo): array
{
    $errors = [];

    foreach (['name', 'sku', 'category_slug', 'price_npr', 'stock_qty'] as $req) {
        if (trim((string) ($row[$req] ?? '')) === '') {
            $errors[] = "{$req} is required";
        }
    }

    $catSlug = trim((string) ($row['category_slug'] ?? ''));
    $catBySlug = [];
    foreach ($allowedCategories as $ac) {
        $catBySlug[$ac['slug']] = $ac;
    }
    if ($catSlug !== '' && !isset($catBySlug[$catSlug])) {
        $errors[] = "Category '{$catSlug}' is not assigned to your seller account";
    }

    $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
    if ($sku !== '') {
        $st = $pdo->prepare('SELECT 1 FROM products WHERE sku = ? LIMIT 1');
        $st->execute([$sku]);
        if ($st->fetchColumn()) {
            $errors[] = "SKU '{$sku}' already exists";
        }
    }

    $price = $row['price_npr'] ?? '';
    if ($price !== '' && (!is_numeric($price) || (float) $price <= 0)) {
        $errors[] = 'price_npr must be a positive number';
    }

    $offer = $row['offer_price_npr'] ?? '';
    if ($offer !== '') {
        if (!is_numeric($offer) || (float) $offer <= 0) {
            $errors[] = 'offer_price_npr must be a positive number';
        } elseif (is_numeric($price) && (float) $offer >= (float) $price) {
            $errors[] = 'offer_price_npr must be less than price_npr';
        }
    }

    $stock = $row['stock_qty'] ?? '';
    if ($stock !== '' && (!is_numeric($stock) || (int) $stock < 0)) {
        $errors[] = 'stock_qty must be >= 0';
    }

    $type = strtolower(trim((string) ($row['type'] ?? 'retail')));
    if ($type === 'wholesale') {
        if (isset($catBySlug[$catSlug]) && ($catBySlug[$catSlug]['allowed_type'] ?? 'both') === 'retail') {
            $errors[] = "Wholesale is not allowed for your account in '{$catSlug}'";
        }
        if (empty($row['wholesale_price_npr']) || !is_numeric($row['wholesale_price_npr'])) {
            $errors[] = 'wholesale_price_npr is required for wholesale products';
        }
        if (empty($row['wholesale_min_qty']) || (int) $row['wholesale_min_qty'] < 2) {
            $errors[] = 'wholesale_min_qty (>= 2) is required for wholesale products';
        }
    }

    $payMode = strtolower(trim((string) ($row['payment_mode'] ?? 'pay_first')));
    if ($payMode !== '' && !in_array($payMode, ['cod', 'pay_first', 'both'], true)) {
        $errors[] = 'payment_mode must be cod, pay_first, or both';
    }

    $gender = strtolower(trim((string) ($row['gender'] ?? 'unisex')));
    if ($gender !== '' && !in_array($gender, ['men', 'women', 'unisex'], true)) {
        $errors[] = 'gender must be men, women, or unisex';
    }

    foreach (['image_url_1', 'image_url_2', 'image_url_3'] as $imgKey) {
        $u = trim((string) ($row[$imgKey] ?? ''));
        if ($u !== '' && !filter_var($u, FILTER_VALIDATE_URL)) {
            $errors[] = "{$imgKey} is not a valid URL";
        }
    }

    return $errors;
}

function validate_bulk_csv(array $rows, array $allowedCategories, PDO $pdo): array
{
    $valid = [];
    $invalid = [];
    foreach ($rows as $idx => $row) {
        $errs = validate_bulk_row($row, $allowedCategories, $pdo);
        if ($errs) {
            $invalid[] = ['row' => $idx + 2, 'sku' => $row['sku'] ?? '', 'errors' => $errs];
        } else {
            $valid[] = $row;
        }
    }
    return [
        'valid' => $valid,
        'invalid' => $invalid,
        'summary' => ['total' => count($rows), 'valid' => count($valid), 'invalid' => count($invalid)],
    ];
}
