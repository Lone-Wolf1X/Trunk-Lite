<?php
declare(strict_types=1);

require_once __DIR__ . '/emoji_helper.php';

function get_vendor_allowed_categories(PDO $pdo, int $vendorId): array
{
    $stmt = $pdo->prepare(
        'SELECT c.category_id, c.name, c.slug, c.season_tag, c.category_type,
                COALESCE(NULLIF(c.commission_pct, 0), c.default_commission_pct, 10) AS commission_pct,
                vc.allowed_type, vc.max_products, vc.max_wholesale_products,
                (SELECT COUNT(*) FROM products p WHERE p.vendor_id = vc.vendor_id AND p.category_id = c.category_id AND p.is_active = 1) AS used_products
         FROM vendor_categories vc
         JOIN categories c ON c.category_id = vc.category_id
         WHERE vc.vendor_id = ? AND c.is_active = 1
         ORDER BY c.sort_order ASC, c.name ASC'
    );
    $stmt->execute([$vendorId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Resolve Nepal PAN vs VAT tax settings for a seller & product.
 */
function resolve_seller_tax(PDO $pdo, int $vendorId, string $requestedTaxType = ''): array
{
    $st = $pdo->prepare('SELECT pan_no, vat_no FROM vendors WHERE vendor_id = ? LIMIT 1');
    $st->execute([$vendorId]);
    $v = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $panNo = trim((string) ($v['pan_no'] ?? ''));
    $vatNo = trim((string) ($v['vat_no'] ?? ''));
    $isVat = $vatNo !== '';

    $req = strtolower(trim($requestedTaxType));
    if (!in_array($req, ['non_vat', 'vat_inclusive', 'vat_exclusive', 'vat_exempt'], true)) {
        $req = $isVat ? 'vat_inclusive' : 'non_vat';
    }

    if (!$isVat && ($req === 'vat_inclusive' || $req === 'vat_exclusive')) {
        return [
            'is_vat_registered' => false,
            'pan_no' => $panNo,
            'vat_no' => $vatNo,
            'tax_type' => 'non_vat',
            'vat_rate' => 0.00,
            'error' => 'Only VAT-registered sellers (with VAT No) can charge 13% VAT. Use non_vat (PAN bill).',
        ];
    }

    $vatRate = ($isVat && ($req === 'vat_inclusive' || $req === 'vat_exclusive')) ? 13.00 : 0.00;
    return [
        'is_vat_registered' => $isVat,
        'pan_no' => $panNo,
        'vat_no' => $vatNo,
        'tax_type' => $req,
        'vat_rate' => $vatRate,
        'error' => null,
    ];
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

function validate_bulk_row(array $row, array $allowedCategories, PDO $pdo, bool $isVatSeller = true): array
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
    // Unassigned category is allowed to import into the separate Review/Unassigned section instead of failing.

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

    $taxType = strtolower(trim((string) ($row['tax_type'] ?? '')));
    if ($taxType !== '') {
        if (!in_array($taxType, ['non_vat', 'vat_inclusive', 'vat_exclusive', 'vat_exempt'], true)) {
            $errors[] = 'tax_type must be non_vat, vat_inclusive, vat_exclusive, or vat_exempt';
        } elseif (!$isVatSeller && ($taxType === 'vat_inclusive' || $taxType === 'vat_exclusive')) {
            $errors[] = 'Seller is PAN-only (not VAT registered); use non_vat';
        }
    }

    foreach (['image_url_1', 'image_url_2', 'image_url_3'] as $imgKey) {
        $u = trim((string) ($row[$imgKey] ?? ''));
        if ($u !== '' && !filter_var($u, FILTER_VALIDATE_URL)) {
            $errors[] = "{$imgKey} is not a valid URL";
        }
    }

    return $errors;
}

function assess_bulk_row_flags(array $row, array $allowedCategories, PDO $pdo): array
{
    $catSlug = trim((string) ($row['category_slug'] ?? ''));
    $catBySlug = [];
    foreach ($allowedCategories as $ac) {
        $catBySlug[$ac['slug']] = $ac;
    }

    $unassigned = ($catSlug === '' || !isset($catBySlug[$catSlug]));
    $suggested = null;
    if ($unassigned) {
        if ($catSlug !== '') {
            $st = $pdo->prepare('SELECT category_id, name, slug FROM categories WHERE slug = ? AND is_active = 1 LIMIT 1');
            $st->execute([$catSlug]);
            $found = $st->fetch(PDO::FETCH_ASSOC);
            if ($found) {
                $suggested = $found;
                $suggested['detected_reason'] = "Matched CSV category_slug '{$catSlug}' (not yet assigned to your account)";
            }
        }
        if (!$suggested) {
            $suggested = trunk_detect_category(
                $pdo,
                (string) ($row['name'] ?? ''),
                (string) ($row['description'] ?? ''),
                (string) ($row['sku'] ?? '')
            );
        }
    }

    $stockQty = is_numeric($row['stock_qty'] ?? '') ? (int) $row['stock_qty'] : 0;
    $stockNote = trunk_check_extreme_stock($stockQty);
    $extremeStock = $stockNote !== null;

    $flag = 'none';
    if ($unassigned && $extremeStock) {
        $flag = 'both';
    } elseif ($unassigned) {
        $flag = 'unassigned_category';
    } elseif ($extremeStock) {
        $flag = 'extreme_stock';
    }

    $notes = [];
    if ($unassigned) {
        $notes[] = $suggested
            ? "Unassigned category '{$catSlug}' — Auto-detected: {$suggested['name']}"
            : "Category '{$catSlug}' not assigned to seller";
    }
    if ($stockNote) {
        $notes[] = $stockNote;
    }

    return [
        'flag'               => $flag,
        'note'               => implode(' | ', $notes),
        'suggested_category' => $suggested,
        'unassigned'         => $unassigned,
        'extreme_stock'      => $extremeStock,
    ];
}

function parse_csv_file_rows(string $filePath, array $allowedCategories, PDO $pdo, bool $isVatSeller = true): array
{
    $fh = fopen($filePath, 'r');
    if (!$fh) {
        return ['error' => 'Could not read CSV file.'];
    }
    $firstRow = fgetcsv($fh);
    if (!$firstRow) {
        fclose($fh);
        return ['error' => 'CSV file is empty.'];
    }
    $headerMap = detect_csv_headers($firstRow);
    $rows = [];
    $validCount = 0;
    $invalidCount = 0;
    $rowNum = 1;

    while (($raw = fgetcsv($fh)) !== false) {
        $rowNum++;
        if (count(array_filter($raw, static fn ($v) => trim((string) $v) !== '')) === 0) {
            continue;
        }
        $data = [];
        foreach ($headerMap as $col => $idx) {
            $data[$col] = trim((string) ($raw[$idx] ?? ''));
        }
        $errors = validate_bulk_row($data, $allowedCategories, $pdo, $isVatSeller);
        $isValid = count($errors) === 0;
        if ($isValid) {
            $validCount++;
        } else {
            $invalidCount++;
        }
        $rows[] = [
            'row' => $rowNum,
            'data' => $data,
            'valid' => $isValid,
            'errors' => $errors,
        ];
    }
    fclose($fh);

    return [
        'rows' => $rows,
        'summary' => ['total' => count($rows), 'valid' => $validCount, 'invalid' => $invalidCount],
    ];
}

function bulk_download_remote_image(string $url): ?string
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $tmp = tempnam(sys_get_temp_dir(), 'trkimg_');
    $fp = fopen($tmp, 'wb');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FILE => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_USERAGENT => 'TRUNK-BulkImporter/1.0',
    ]);
    $ok = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fp);

    if (!$ok || $code >= 400 || filesize($tmp) <= 0 || filesize($tmp) > 5 * 1024 * 1024) {
        @unlink($tmp);
        return null;
    }
    return $tmp;
}

function run_bulk_csv_import(
    PDO $pdo,
    int $vendorId,
    string $vendorName,
    array $rows,
    string $filename,
    string $targetStatus = 'pending',
    int $totalCount = 0
): array {
    $targetStatus = $targetStatus === 'draft' ? 'draft' : 'pending';
    $allowed = get_vendor_allowed_categories($pdo, $vendorId);
    $catBySlug = [];
    foreach ($allowed as $ac) {
        $catBySlug[$ac['slug']] = $ac;
    }
    $taxInfo = resolve_seller_tax($pdo, $vendorId, '');
    $validRows = array_values(array_filter($rows, static fn ($r) => !empty($r['valid'])));

    $pdo->prepare('INSERT INTO bulk_upload_logs (seller_id, filename, total_rows, status) VALUES (?, ?, ?, "processing")')
        ->execute([$vendorId, $filename, $totalCount > 0 ? $totalCount : count($rows)]);
    $logId = (int) $pdo->lastInsertId();

    $imported = 0;
    $skipped = max(0, ($totalCount > 0 ? $totalCount : count($rows)) - count($validRows));
    $importedList = [];
    $warnings = [];

    $insP = $pdo->prepare(
        'INSERT INTO products
         (category_id, vendor_id, sku, name, slug, description, gender, price_npr, mrp_npr, offer_price_npr, offer_start, offer_end,
          is_wholesale, wholesale_price_npr, wholesale_min_qty, deal_tag, stock_qty, payment_mode, tax_type, vat_rate,
          is_active, approval_status, use_emoji_image, display_emoji, bulk_review_flag, bulk_review_note, suggested_category_id, bulk_upload_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insImg = $pdo->prepare('INSERT INTO product_images (product_id, image_path, image_webp, thumb_url, is_primary, sort_order) VALUES (?, ?, ?, ?, ?, ?)');

    $uploadDir = dirname(__DIR__) . '/assets/uploads/products';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0775, true);
    }

    $fallbackCatId = (int) ($pdo->query('SELECT category_id FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, category_id ASC LIMIT 1')->fetchColumn() ?: 1);

    foreach ($validRows as $r) {
        $d = $r['data'];
        $cat = $catBySlug[$d['category_slug'] ?? ''] ?? null;
        $review = assess_bulk_row_flags($d, $allowed, $pdo);
        $suggestedCatId = !empty($review['suggested_category']['category_id']) ? (int) $review['suggested_category']['category_id'] : null;
        $catId = $cat ? (int) $cat['category_id'] : ($suggestedCatId ?: $fallbackCatId);
        $rowStatus = $review['flag'] !== 'none' ? 'draft' : $targetStatus;
        $emojiChar = trim((string) ($d['display_emoji'] ?? ''));
        if ($emojiChar === '') {
            $emojiChar = trunk_default_emoji_for_text((string) ($d['name'] ?? ''));
        }
        $useEmojiFlag = (empty($d['image_url_1']) && empty($d['image_url_2']) && empty($d['image_url_3'])) ? 1 : 0;

        $rowTax = resolve_seller_tax($pdo, $vendorId, (string) ($d['tax_type'] ?? ''));
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $d['name']), '-')) . '-' . substr(bin2hex(random_bytes(3)), 0, 4);
        $isWs = strtolower($d['type'] ?? 'retail') === 'wholesale' ? 1 : 0;
        $gender = in_array(strtolower($d['gender'] ?? 'unisex'), ['men', 'women', 'unisex'], true) ? strtolower($d['gender']) : 'unisex';
        $payMode = in_array(strtolower($d['payment_mode'] ?? 'pay_first'), ['cod', 'pay_first', 'both'], true) ? strtolower($d['payment_mode']) : 'pay_first';

        try {
            $pdo->beginTransaction();
            $insP->execute([
                $catId,
                $vendorId,
                strtoupper($d['sku']),
                $d['name'],
                $slug,
                ($d['description'] ?? '') !== '' ? $d['description'] : null,
                $gender,
                (float) $d['price_npr'],
                !empty($d['mrp_npr']) ? (float) $d['mrp_npr'] : null,
                !empty($d['offer_price_npr']) ? (float) $d['offer_price_npr'] : null,
                !empty($d['offer_start']) ? $d['offer_start'] : null,
                !empty($d['offer_end']) ? $d['offer_end'] : null,
                $isWs,
                !empty($d['wholesale_price_npr']) ? (float) $d['wholesale_price_npr'] : null,
                !empty($d['wholesale_min_qty']) ? (int) $d['wholesale_min_qty'] : 10,
                !empty($d['deal_tag']) ? $d['deal_tag'] : null,
                max(0, (int) $d['stock_qty']),
                $payMode,
                $rowTax['tax_type'],
                $rowTax['vat_rate'],
                $rowStatus,
                $useEmojiFlag,
                $emojiChar,
                $review['flag'],
                $review['note'] !== '' ? $review['note'] : null,
                $suggestedCatId,
                $logId,
            ]);
            $pid = (int) $pdo->lastInsertId();

            $imgAdded = false;
            foreach (['image_url_1', 'image_url_2', 'image_url_3'] as $idx => $ik) {
                $u = trim((string) ($d[$ik] ?? ''));
                if ($u === '') {
                    continue;
                }
                $tmpFile = bulk_download_remote_image($u);
                if ($tmpFile) {
                    try {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime = $finfo->file($tmpFile);
                        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                            $ext = $mime === 'image/png' ? 'png' : 'jpg';
                            $fname = date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
                            $rel = 'assets/uploads/products/' . $fname;
                            copy($tmpFile, dirname(__DIR__) . '/' . $rel);
                            $insImg->execute([$pid, $rel, $rel, $rel, $imgAdded ? 0 : 1, $idx]);
                            $imgAdded = true;
                        }
                    } catch (Throwable $e) {
                        $warnings[] = "Row {$r['row']} ({$d['sku']}): image {$ik} skipped";
                    }
                    @unlink($tmpFile);
                } else {
                    $warnings[] = "Row {$r['row']} ({$d['sku']}): could not download {$ik}";
                }
            }
            if (!$imgAdded) {
                $pdo->prepare('UPDATE products SET use_emoji_image = 1, display_emoji = COALESCE(display_emoji, ?) WHERE product_id = ?')
                    ->execute([$emojiChar, $pid]);
            }

            $pdo->commit();
            $imported++;
            $importedList[] = ['product_id' => $pid, 'sku' => strtoupper($d['sku']), 'name' => $d['name'], 'approval_status' => $targetStatus];
        } catch (Throwable $e) {
            $pdo->rollBack();
            $skipped++;
            $warnings[] = "Row {$r['row']} ({$d['sku']}): " . $e->getMessage();
        }
    }

    $pdo->prepare('UPDATE bulk_upload_logs SET imported = ?, skipped = ?, errors_json = ?, status = "completed" WHERE id = ?')
        ->execute([$imported, $skipped, json_encode($warnings), $logId]);

    if ($imported > 0 && $targetStatus === 'pending') {
        notify_panel('admin', null, 'product_pending', 'Bulk products pending review', "{$vendorName} submitted {$imported} product(s) via CSV.", '/admin/products.php?status=pending');
    }

    return [
        'log_id' => $logId,
        'imported' => $imported,
        'skipped' => $skipped,
        'target_status' => $targetStatus,
        'is_vat_registered' => $taxInfo['is_vat_registered'],
        'items' => $importedList,
        'warnings' => $warnings,
    ];
}
