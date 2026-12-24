<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/bulk_validator.php';
require_once __DIR__ . '/../includes/image_helper.php';
require_seller();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../seller/products-bulk.php?step=3');
}
verify_csrf();

$preview = $_SESSION['bulk_preview'] ?? null;
if (!$preview || empty($preview['rows'])) {
    flash('error', 'No preview data found. Please upload your CSV first.');
    redirect('../seller/products-bulk.php?step=3');
}

$validRows = array_values(array_filter($preview['rows'], static fn ($r) => !empty($r['valid'])));
if (!$validRows) {
    flash('error', 'No valid rows to import. Please fix the errors and re-upload.');
    redirect('../seller/products-bulk.php?step=3');
}

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$vName = (string) ($_SESSION['vendor_name'] ?? 'Seller');
$allowed = get_vendor_allowed_categories($pdo, $vid);
$catBySlug = [];
foreach ($allowed as $ac) {
    $catBySlug[$ac['slug']] = $ac;
}

function download_remote_image(string $url): ?string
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

$pdo->prepare('INSERT INTO bulk_upload_logs (seller_id, filename, total_rows, status) VALUES (?, ?, ?, "processing")')
    ->execute([$vid, $preview['filename'] ?? 'upload.csv', (int) ($preview['summary']['total'] ?? count($preview['rows']))]);
$logId = (int) $pdo->lastInsertId();

$imported = 0;
$skipped = (int) ($preview['summary']['invalid'] ?? 0);
$importedList = [];
$warnings = [];

$insP = $pdo->prepare(
    'INSERT INTO products
     (category_id, vendor_id, sku, name, slug, description, gender, price_npr, mrp_npr, offer_price_npr, offer_start, offer_end,
      is_wholesale, wholesale_price_npr, wholesale_min_qty, deal_tag, stock_qty, payment_mode, is_active, approval_status, bulk_upload_id)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, "pending", ?)'
);
$insImg = $pdo->prepare('INSERT INTO product_images (product_id, image_path, image_webp, thumb_url, is_primary, sort_order) VALUES (?, ?, ?, ?, ?, ?)');

foreach ($validRows as $r) {
    $d = $r['data'];
    $cat = $catBySlug[$d['category_slug'] ?? ''] ?? null;
    if (!$cat) {
        $skipped++;
        continue;
    }

    $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $d['name']), '-')) . '-' . substr(bin2hex(random_bytes(3)), 0, 4);
    $isWs = strtolower($d['type'] ?? 'retail') === 'wholesale' ? 1 : 0;
    $gender = in_array(strtolower($d['gender'] ?? 'unisex'), ['men', 'women', 'unisex'], true) ? strtolower($d['gender']) : 'unisex';
    $payMode = in_array(strtolower($d['payment_mode'] ?? 'pay_first'), ['cod', 'pay_first', 'both'], true) ? strtolower($d['payment_mode']) : 'pay_first';

    try {
        $pdo->beginTransaction();
        $insP->execute([
            (int) $cat['category_id'],
            $vid,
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
            $logId,
        ]);
        $pid = (int) $pdo->lastInsertId();

        $imgAdded = false;
        foreach (['image_url_1', 'image_url_2', 'image_url_3'] as $idx => $ik) {
            $u = trim((string) ($d[$ik] ?? ''));
            if ($u === '') {
                continue;
            }
            $tmpFile = download_remote_image($u);
            if ($tmpFile) {
                try {
                    // Use copy + GD resize via upload_and_optimize_image logic without is_uploaded_file restriction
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
                } catch (Throwable) {
                    $warnings[] = "Row {$r['row']} ({$d['sku']}): image {$ik} skipped";
                }
                @unlink($tmpFile);
            } else {
                $warnings[] = "Row {$r['row']} ({$d['sku']}): could not download {$ik}";
            }
        }
        if (!$imgAdded) {
            $insImg->execute([$pid, 'assets/images/banner.png', null, null, 1, 0]);
        }

        $pdo->commit();
        $imported++;
        $importedList[] = ['product_id' => $pid, 'sku' => strtoupper($d['sku']), 'name' => $d['name']];
    } catch (Throwable $e) {
        $pdo->rollBack();
        $skipped++;
        $warnings[] = "Row {$r['row']} ({$d['sku']}): " . $e->getMessage();
    }
}

$pdo->prepare('UPDATE bulk_upload_logs SET imported = ?, skipped = ?, errors_json = ?, status = "completed" WHERE id = ?')
    ->execute([$imported, $skipped, json_encode($warnings), $logId]);

if ($imported > 0) {
    notify_panel('admin', null, 'product_pending', 'Bulk products pending review', "{$vName} uploaded {$imported} product(s) via CSV.", '/admin/products.php?status=pending');
}

$_SESSION['bulk_result'] = [
    'log_id' => $logId,
    'imported' => $imported,
    'skipped' => $skipped,
    'items' => $importedList,
    'warnings' => $warnings,
];
unset($_SESSION['bulk_preview']);

redirect('../seller/products-bulk.php?step=5');
