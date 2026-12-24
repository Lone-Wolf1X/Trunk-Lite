<?php
declare(strict_types=1);

function generate_order_no(PDO $pdo): string
{
    $year = date('Y');
    for ($i = 0; $i < 10; $i++) {
        $candidate = 'TRK-' . $year . '-' . str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $chk = $pdo->prepare('SELECT 1 FROM orders WHERE order_number = ? LIMIT 1');
        $chk->execute([$candidate]);
        if (!$chk->fetchColumn()) {
            return $candidate;
        }
    }
    return 'TRK-' . $year . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function generate_settlement_no(PDO $pdo): string
{
    $year = date('Y');
    for ($i = 0; $i < 10; $i++) {
        $candidate = 'STL-' . $year . '-' . str_pad((string)random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        $chk = $pdo->prepare('SELECT 1 FROM settlements WHERE settlement_no = ? LIMIT 1');
        $chk->execute([$candidate]);
        if (!$chk->fetchColumn()) {
            return $candidate;
        }
    }
    return 'STL-' . $year . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function calculate_commission(PDO $pdo, int $categoryId, float $unitPrice, int $qty): array
{
    $stmt = $pdo->prepare('SELECT commission_pct FROM categories WHERE category_id = ? LIMIT 1');
    $stmt->execute([$categoryId]);
    $pct = (float)($stmt->fetchColumn() ?: 10.0);
    $lineTotal = round($unitPrice * $qty, 2);
    $commission = round($lineTotal * ($pct / 100.0), 2);
    $sellerEarning = round($lineTotal - $commission, 2);
    return [
        'line_total'     => $lineTotal,
        'commission'     => $commission,
        'seller_earning' => $sellerEarning,
    ];
}

function credit_seller_earning(PDO $pdo, int $vendorId, float $amount): void
{
    if ($amount <= 0) {
        return;
    }
    $pdo->prepare(
        'UPDATE vendors
         SET total_earnings = total_earnings + ?,
             pending_balance = pending_balance + ?
         WHERE vendor_id = ?'
    )->execute([$amount, $amount, $vendorId]);
}

function api_upload_proof(array $file, string $subdir = 'proofs'): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Proof file upload failed.');
    }
    if (($file['size'] ?? 0) <= 0 || $file['size'] > 8 * 1024 * 1024) {
        throw new RuntimeException('Proof file too large (max 8MB).');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $imageMimes = ['image/jpeg', 'image/png', 'image/webp'];
    if (in_array($mime, $imageMimes, true)) {
        $res = upload_and_optimize_image($file, $subdir, 1600, 300, 82);
        return $res['path'];
    }
    if ($mime === 'application/pdf') {
        $dir = dirname(__DIR__, 3) . '/assets/uploads/' . $subdir;
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $name = date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.pdf';
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            throw new RuntimeException('Could not save proof PDF.');
        }
        return 'assets/uploads/' . $subdir . '/' . $name;
    }
    throw new RuntimeException('Proof must be JPG, PNG, WebP, or PDF.');
}
