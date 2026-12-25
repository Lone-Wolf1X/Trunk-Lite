<?php
declare(strict_types=1);

function get_payment_methods(PDO $pdo, bool $onlyActive = true): array
{
    try {
        $sql = 'SELECT * FROM payment_methods';
        if ($onlyActive) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, method_id ASC';
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

function get_payment_method_by_id(PDO $pdo, int $methodId): ?array
{
    if ($methodId <= 0) {
        return null;
    }
    try {
        $st = $pdo->prepare('SELECT * FROM payment_methods WHERE method_id = ? LIMIT 1');
        $st->execute([$methodId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function payment_method_enum(?array $pm, string $fallback = 'bank_qr'): string
{
    $allowed = ['bank_qr', 'esewa', 'khalti', 'bank_transfer'];
    if ($pm) {
        $code = strtolower(trim((string) ($pm['code'] ?? '')));
        if (in_array($code, $allowed, true)) {
            return $code;
        }
        if (($pm['type'] ?? '') === 'bank') {
            return 'bank_transfer';
        }
    }
    return in_array($fallback, $allowed, true) ? $fallback : 'bank_qr';
}

function verify_admin_password(PDO $pdo, int $adminId, string $password): bool
{
    if ($adminId <= 0 || $password === '') {
        return false;
    }
    $st = $pdo->prepare('SELECT password_hash FROM admins WHERE admin_id = ? LIMIT 1');
    $st->execute([$adminId]);
    $hash = $st->fetchColumn();
    return $hash && password_verify($password, (string) $hash);
}

/**
 * Shared verified proof uploader for Web (payment.php) and REST API (POST /orders/{id}/proof).
 * Keeps payment_status = 'under_verification' — NEVER auto-confirms an order from a screenshot.
 */
function submit_order_payment_proof(
    PDO $pdo,
    array $order,
    array $opts,
    array $proofFile = [],
    bool $requireBothProofAndRef = false
): array {
    $orderId = (int) ($order['order_id'] ?? 0);
    $orderNo = (string) ($order['order_number'] ?? '');

    if ($orderId <= 0) {
        return ['ok' => false, 'status' => 404, 'message' => 'Order not found.'];
    }
    if (($order['order_status'] ?? '') === 'cancelled') {
        return ['ok' => false, 'status' => 400, 'message' => 'Cannot upload payment proof for a cancelled order.'];
    }
    if (($order['payment_status'] ?? '') === 'verified') {
        return ['ok' => false, 'status' => 400, 'message' => 'Payment for this order is already verified.'];
    }

    $methodId = (int) ($opts['method_id'] ?? 0);
    $pm = $methodId > 0 ? get_payment_method_by_id($pdo, $methodId) : null;
    $methodEnum = payment_method_enum($pm, (string) ($opts['method'] ?? 'bank_qr'));
    $methodLabel = $pm ? (string) $pm['title'] : trim((string) ($opts['method_label'] ?? strtoupper(str_replace('_', ' ', $methodEnum))));
    $txnRef = trim((string) ($opts['txn_ref'] ?? $opts['transaction_ref'] ?? ''));

    $hasUpload = !empty($proofFile['name']) && (($proofFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
    $proofPath = $hasUpload ? safe_upload_image($proofFile, 'proofs', 5242880) : null;

    if ($hasUpload && $proofPath === null) {
        return ['ok' => false, 'status' => 422, 'message' => 'Invalid voucher file. Only JPG, PNG, or WebP images up to 5 MB are allowed.'];
    }

    if ($requireBothProofAndRef) {
        if ($txnRef === '') {
            return ['ok' => false, 'status' => 422, 'message' => 'Transaction ID / reference number is required.'];
        }
        if ($proofPath === null) {
            return ['ok' => false, 'status' => 422, 'message' => 'Payment screenshot image is required.'];
        }
    } elseif ($txnRef === '' && $proofPath === null) {
        return ['ok' => false, 'status' => 422, 'message' => 'Please enter your transaction reference ID or upload a payment screenshot.'];
    }

    // Strict duplicate transaction reference check across all orders
    if ($txnRef !== '') {
        $dupStmt = $pdo->prepare(
            'SELECT p.payment_id, o.order_number, o.payment_status
             FROM payments p
             JOIN orders o ON p.order_id = o.order_id
             WHERE p.txn_ref = ?
             LIMIT 1'
        );
        $dupStmt->execute([$txnRef]);
        $dup = $dupStmt->fetch(PDO::FETCH_ASSOC);
        if ($dup) {
            $msg = $dup['order_number'] === $orderNo
                ? "This transaction reference ({$txnRef}) has already been submitted for this order ({$dup['payment_status']})."
                : "Duplicate transaction ID '{$txnRef}' detected! Already used on another order. Verification blocked.";
            return ['ok' => false, 'status' => 409, 'message' => $msg];
        }
    }

    try {
        $pdo->beginTransaction();

        try {
            $pdo->prepare(
                'INSERT INTO payments (order_id, method_id, method, method_label, amount_npr, txn_ref, proof_path)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $orderId,
                $pm ? (int) $pm['method_id'] : null,
                $methodEnum,
                $methodLabel,
                (float) $order['total_npr'],
                $txnRef !== '' ? $txnRef : null,
                $proofPath,
            ]);
        } catch (Throwable $colErr) {
            // Backward-compatible insert if method_id / method_label not migrated yet
            $pdo->prepare(
                'INSERT INTO payments (order_id, method, amount_npr, txn_ref, proof_path)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([
                $orderId,
                $methodEnum,
                (float) $order['total_npr'],
                $txnRef !== '' ? $txnRef : null,
                $proofPath,
            ]);
        }

        $pdo->prepare(
            'UPDATE orders SET payment_status = "under_verification"
             WHERE order_id = ? AND payment_status IN ("awaiting_proof", "rejected")'
        )->execute([$orderId]);

        $note = 'Customer uploaded payment proof (' . $methodLabel . ')' . ($txnRef !== '' ? " — Txn Ref: {$txnRef}" : '');
        $pdo->prepare('INSERT INTO order_logs (order_id, note) VALUES (?, ?)')
            ->execute([$orderId, $note]);

        $pdo->commit();

        notify_panel(
            'admin',
            null,
            'payment_proof',
            'Payment Proof Uploaded',
            "Order {$orderNo} ({$methodLabel}) awaiting verification" . ($txnRef !== '' ? " · Ref: {$txnRef}" : ''),
            '/admin/orders.php?queue=needs_verify'
        );

        return [
            'ok'             => true,
            'status'         => 201,
            'payment_status' => 'under_verification',
            'proof_path'     => $proofPath,
            'txn_ref'        => $txnRef,
            'method_label'   => $methodLabel,
            'message'        => 'Payment proof submitted! Status is Payment Pending Verification until Admin approves.',
        ];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('submit_order_payment_proof error: ' . $e->getMessage());
        $msg = (string) $e->getCode() === '23000'
            ? "Duplicate transaction reference '{$txnRef}' already exists. Please use a unique transaction ID."
            : 'Could not save payment proof. Please try again.';
        return ['ok' => false, 'status' => 409, 'message' => $msg];
    }
}
