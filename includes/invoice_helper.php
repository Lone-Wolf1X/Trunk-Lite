<?php
declare(strict_types=1);

function build_order_invoices(PDO $pdo, int $orderId, ?int $onlyVendorId = null): ?array
{
    $oStmt = $pdo->prepare('SELECT * FROM orders WHERE order_id = ? LIMIT 1');
    $oStmt->execute([$orderId]);
    $order = $oStmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return null;
    }

    $sql = "SELECT oi.*, p.sku, p.tax_type, p.vat_rate,
                   v.business_name, v.pan_no, v.vat_no, v.phone AS vendor_phone,
                   v.address_line1 AS vendor_addr, v.address_city AS vendor_city, v.address_province AS vendor_province
            FROM order_items oi
            LEFT JOIN products p ON p.product_id = oi.product_id
            LEFT JOIN vendors v ON v.vendor_id = oi.vendor_id
            WHERE oi.order_id = ?";
    $params = [$orderId];
    if ($onlyVendorId !== null && $onlyVendorId > 0) {
        $sql .= ' AND oi.vendor_id = ?';
        $params[] = $onlyVendorId;
    }
    $sql .= ' ORDER BY oi.vendor_id ASC, oi.order_item_id ASC';

    $iStmt = $pdo->prepare($sql);
    $iStmt->execute($params);
    $rows = $iStmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) {
        return null;
    }

    $groups = [];
    foreach ($rows as $r) {
        $vid = (int) ($r['vendor_id'] ?? 0);
        if (!isset($groups[$vid])) {
            $hasVat = trim((string) ($r['vat_no'] ?? '')) !== '';
            $groups[$vid] = [
                'invoice_no'   => 'INV-' . $order['order_number'] . '-S' . ($vid > 0 ? $vid : '0'),
                'vendor_id'    => $vid,
                'seller_name'  => (string) ($r['business_name'] ?: 'TRUNK Official Store'),
                'pan_no'       => (string) ($r['pan_no'] ?? ''),
                'vat_no'       => (string) ($r['vat_no'] ?? ''),
                'is_vat'       => $hasVat,
                'seller_phone' => (string) ($r['vendor_phone'] ?? ''),
                'seller_addr'  => trim((string) (($r['vendor_addr'] ?? '') . ', ' . ($r['vendor_city'] ?? '')), ', '),
                'taxable_total'=> 0.0,
                'vat_total'    => 0.0,
                'grand_total'  => 0.0,
                'items'        => [],
            ];
        }

        $lineTotal = (float) ($r['line_total_npr'] ?? 0);
        $taxType = (string) ($r['tax_type'] ?? 'non_vat');
        $isVatItem = $groups[$vid]['is_vat'] && in_array($taxType, ['vat_inclusive', 'vat_exclusive'], true);

        if ($isVatItem) {
            $taxable = round($lineTotal / 1.13, 2);
            $vatAmt = round($lineTotal - $taxable, 2);
        } else {
            $taxable = $lineTotal;
            $vatAmt = 0.0;
        }

        $groups[$vid]['taxable_total'] = round($groups[$vid]['taxable_total'] + $taxable, 2);
        $groups[$vid]['vat_total'] = round($groups[$vid]['vat_total'] + $vatAmt, 2);
        $groups[$vid]['grand_total'] = round($groups[$vid]['grand_total'] + $lineTotal, 2);
        $groups[$vid]['items'][] = [
            'product_name' => (string) $r['product_name'],
            'sku'          => (string) ($r['sku'] ?? ''),
            'quantity'     => (int) $r['quantity'],
            'unit_price'   => (float) $r['unit_price_npr'],
            'taxable'      => $taxable,
            'vat'          => $vatAmt,
            'line_total'   => $lineTotal,
        ];
    }

    return [
        'order'    => $order,
        'invoices' => array_values($groups),
    ];
}
