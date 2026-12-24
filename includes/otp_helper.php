<?php
declare(strict_types=1);

/** Generate 6-digit OTP, hash it, store with 10-min expiry */
function create_otp(PDO $pdo, string $email, ?string $phone = null, string $purpose = 'email_verify'): string
{
    $pdo->prepare('UPDATE customer_otps SET used_at = NOW() WHERE email = ? AND purpose = ? AND used_at IS NULL')
        ->execute([$email, $purpose]);

    $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash = password_hash($otp, PASSWORD_DEFAULT);
    $expires = date('Y-m-d H:i:s', time() + 600);

    $pdo->prepare('INSERT INTO customer_otps (email, phone, otp_hash, purpose, expires_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$email, $phone, $hash, $purpose, $expires]);

    return $otp;
}

/** Verify OTP. Max 5 attempts. */
function verify_otp(PDO $pdo, string $email, string $otp, string $purpose = 'email_verify'): bool
{
    $stmt = $pdo->prepare(
        'SELECT otp_id, otp_hash, attempts
         FROM customer_otps
         WHERE email = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()
         ORDER BY otp_id DESC LIMIT 1'
    );
    $stmt->execute([$email, $purpose]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row || (int) $row['attempts'] >= 5) {
        return false;
    }

    $pdo->prepare('UPDATE customer_otps SET attempts = attempts + 1 WHERE otp_id = ?')
        ->execute([(int) $row['otp_id']]);

    if (!password_verify($otp, (string) $row['otp_hash'])) {
        return false;
    }

    $pdo->prepare('UPDATE customer_otps SET used_at = NOW() WHERE otp_id = ?')
        ->execute([(int) $row['otp_id']]);
    return true;
}

/** Rate-limit: 1 OTP per 60 seconds per email */
function can_send_otp(PDO $pdo, string $email): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM customer_otps WHERE email = ? AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)');
    $stmt->execute([$email]);
    return (int) $stmt->fetchColumn() === 0;
}
