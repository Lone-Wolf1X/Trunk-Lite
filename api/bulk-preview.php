<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/bulk_validator.php';
require_once __DIR__ . '/../includes/bulk_suggestions.php';
require_seller();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../seller/products-bulk.php?step=3');
}
verify_csrf();

if (empty($_FILES['csv']['tmp_name']) || ($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    flash('error', 'Please select a valid CSV file.');
    redirect('../seller/products-bulk.php?step=3');
}
if (($_FILES['csv']['size'] ?? 0) > 5 * 1024 * 1024) {
    flash('error', 'CSV file is too large (max 5MB).');
    redirect('../seller/products-bulk.php?step=3');
}
$ext = strtolower(pathinfo((string) $_FILES['csv']['name'], PATHINFO_EXTENSION));
if ($ext !== 'csv') {
    flash('error', 'Only .csv files are allowed.');
    redirect('../seller/products-bulk.php?step=3');
}

$fh = fopen($_FILES['csv']['tmp_name'], 'r');
if (!$fh) {
    flash('error', 'Could not read CSV file.');
    redirect('../seller/products-bulk.php?step=3');
}

$firstRow = fgetcsv($fh);
if (!$firstRow) {
    fclose($fh);
    flash('error', 'CSV file is empty.');
    redirect('../seller/products-bulk.php?step=3');
}

$headerMap = detect_csv_headers($firstRow);
$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$allowed = get_vendor_allowed_categories($pdo, $vid);
$taxInfo = resolve_seller_tax($pdo, $vid, '');
$catBySlug = [];
foreach ($allowed as $ac) {
    $catBySlug[$ac['slug']] = $ac;
}

$previewRows = [];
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

    $errors = validate_bulk_row($data, $allowed, $pdo, (bool) $taxInfo['is_vat_registered']);
    $reviewInfo = assess_bulk_row_flags($data, $allowed, $pdo);
    $catInfo = $catBySlug[$data['category_slug'] ?? ''] ?? ($reviewInfo['suggested_category'] ?? []);
    $suggestions = get_upload_suggestions($data, $catInfo);
    $isValid = count($errors) === 0;
    if ($isValid) {
        $validCount++;
    } else {
        $invalidCount++;
    }

    $previewRows[] = [
        'row' => $rowNum,
        'data' => $data,
        'valid' => $isValid,
        'errors' => $errors,
        'review_flag' => $reviewInfo['flag'],
        'review_note' => $reviewInfo['note'],
        'suggested_category' => $reviewInfo['suggested_category'],
        'suggestions' => $suggestions,
    ];
}
fclose($fh);

if (!$previewRows) {
    flash('error', 'No data rows found in the CSV file.');
    redirect('../seller/products-bulk.php?step=3');
}

$_SESSION['bulk_preview'] = [
    'filename' => (string) $_FILES['csv']['name'],
    'rows' => $previewRows,
    'summary' => ['total' => count($previewRows), 'valid' => $validCount, 'invalid' => $invalidCount],
];

redirect('../seller/products-bulk.php?step=4');
