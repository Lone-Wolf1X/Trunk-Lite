<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/bulk_validator.php';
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

$targetStatus = ($_POST['submit_mode'] ?? 'pending') === 'draft' ? 'draft' : 'pending';
$result = run_bulk_csv_import(
    db(),
    (int) $_SESSION['vendor_id'],
    (string) ($_SESSION['vendor_name'] ?? 'Seller'),
    $preview['rows'],
    (string) ($preview['filename'] ?? 'upload.csv'),
    $targetStatus,
    (int) ($preview['summary']['total'] ?? count($preview['rows']))
);

$_SESSION['bulk_result'] = $result;
unset($_SESSION['bulk_preview']);

redirect('../seller/products-bulk.php?step=5');
