<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_seller();

$preview = $_SESSION['bulk_preview'] ?? null;
$invalidRows = $preview ? array_filter($preview['rows'], static fn ($r) => empty($r['valid'])) : [];

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="trunk-bulk-errors-' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fputcsv($out, ['row', 'sku', 'name', 'errors']);
foreach ($invalidRows as $r) {
    fputcsv($out, [
        $r['row'],
        $r['data']['sku'] ?? '',
        $r['data']['name'] ?? '',
        implode(' | ', $r['errors'] ?? []),
    ]);
}
fclose($out);
