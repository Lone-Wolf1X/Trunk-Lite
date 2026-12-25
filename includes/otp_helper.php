<?php
declare(strict_types=1);

const OTP_VALIDITY_SECONDS = 600;     // 10 minutes
const OTP_RESEND_COOLDOWN  = 60;      // 60 seconds per email
const OTP_MAX_ATTEMPTS     = 5;       // 5 wrong attempts max
const OTP_EMAIL_HOURLY_MAX = 5;       // max 5 OTPs per email per hour
const OTP_IP_15MIN_MAX     = 10;      // max 10 OTPs per IP per 15 minutes

function otp_utc_now(?int $offsetSeconds = 0): string
{
    return gmdate('Y-m-d H:i:s', time() + (int) $offsetSeconds);
}

function otp_client_ip(): string
{
    return substr(trim((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')), 0, 45);
}

/**
 * Rate limit check per email (60s cooldown + 5/hour) and per IP (10/15min).
 * All comparisons use UTC timestamps generated cleanly in PHP to avoid DB/PHP TZ mismatch.
 */
function can_send_otp_detailed(PDO $pdo, string $email, ?string $ip = null): array
{
    $email = strtolower(trim($email));
    $ip = $ip !== null && trim($ip) !== '' ? substr(trim($ip), 0, 45) : otp_client_ip();

    // 1. Per-email 60-second cooldown
    $cutoff60 = otp_utc_now(-OTP_RESEND_COOLDOWN);
    $st = $pdo->prepare(
        'SELECT created_at FROM customer_otps
         WHERE email = ? AND created_at > ?
         ORDER BY otp_id DESC LIMIT 1'
    );
    $st->execute([$email, $cutoff60]);
    $lastCreated = $st->fetchColumn();
    if ($lastCreated) {
        $lastTs = strtotime((string) $lastCreated . ' UTC') ?: time();
        $retry = max(1, OTP_RESEND_COOLDOWN - (time() - $lastTs));
        return [
            'allowed'     => false,
            'retry_after' => $retry,
            'message'     => "Please wait {$retry} seconds before requesting another OTP.",
        ];
    }

    // 2. Per-email hourly cap (max 5 sends / hour)
    $cutoffHour = otp_utc_now(-3600);
    $stHour = $pdo->prepare('SELECT COUNT(*) FROM customer_otps WHERE email = ? AND created_at > ?');
    $stHour->execute([$email, $cutoffHour]);
    if ((int) $stHour->fetchColumn() >= OTP_EMAIL_HOURLY_MAX) {
        return [
            'allowed'     => false,
            'retry_after' => 300,
            'message'     => 'Too many OTP requests for this email. Please wait a few minutes before trying again.',
        ];
    }

    // 3. Per-IP 15-minute burst cap
    if ($ip !== '' && $ip !== '0.0.0.0') {
        try {
            $cutoffIp = otp_utc_now(-900);
            $stIp = $pdo->prepare('SELECT COUNT(*) FROM customer_otps WHERE ip_address = ? AND created_at > ?');
            $stIp->execute([$ip, $cutoffIp]);
            if ((int) $stIp->fetchColumn() >= OTP_IP_15MIN_MAX) {
                return [
                    'allowed'     => false,
                    'retry_after' => 300,
                    'message'     => 'Too many verification requests from your network. Please wait a few minutes.',
                ];
            }
        } catch (Throwable $e) {
            // Backward-compatible if ip_address column not migrated yet
        }
    }

    return ['allowed' => true, 'retry_after' => 0, 'message' => ''];
}

function can_send_otp(PDO $pdo, string $email, ?string $ip = null): bool
{
    $res = can_send_otp_detailed($pdo, $email, $ip);
    return !empty($res['allowed']);
}

/** Generate 6-digit OTP, hash it, invalidate prior unused OTPs, and store 10-min UTC expiry. */
function create_otp(PDO $pdo, string $email, ?string $phone = null, string $purpose = 'email_verify', ?string $ip = null): string
{
    $email = strtolower(trim($email));
    $ip = $ip !== null && trim($ip) !== '' ? substr(trim($ip), 0, 45) : otp_client_ip();
    $nowUtc = otp_utc_now(0);
    $expiresUtc = otp_utc_now(OTP_VALIDITY_SECONDS);

    // Immediately invalidate any previous unused OTP for the same email & purpose
    $pdo->prepare('UPDATE customer_otps SET used_at = ? WHERE email = ? AND purpose = ? AND used_at IS NULL')
        ->execute([$nowUtc, $email, $purpose]);

    $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash = password_hash($otp, PASSWORD_DEFAULT);

    try {
        $pdo->prepare(
            'INSERT INTO customer_otps (email, ip_address, phone, otp_hash, purpose, attempts, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?)'
        )->execute([$email, $ip, $phone, $hash, $purpose, $expiresUtc, $nowUtc]);
    } catch (Throwable $e) {
        // Fallback if ip_address column not migrated yet
        $pdo->prepare(
            'INSERT INTO customer_otps (email, phone, otp_hash, purpose, attempts, expires_at, created_at)
             VALUES (?, ?, ?, ?, 0, ?, ?)'
        )->execute([$email, $phone, $hash, $purpose, $expiresUtc, $nowUtc]);
    }

    return $otp;
}

/**
 * Detailed OTP verification checked strictly in UTC.
 * Returns: ['ok'=>bool, 'code'=>'ok|not_found|expired|locked|invalid', 'remaining_attempts'=>int, 'otp_id'=>int, 'message'=>string]
 */
function verify_otp_detailed(PDO $pdo, string $email, string $otp, string $purpose = 'email_verify', bool $consume = true): array
{
    $email = strtolower(trim($email));
    $otp = preg_replace('/\D/', '', trim($otp));
    $nowUtc = otp_utc_now(0);

    if (!preg_match('/^\d{6}$/', $otp)) {
        return [
            'ok'                 => false,
            'code'               => 'invalid',
            'remaining_attempts' => OTP_MAX_ATTEMPTS,
            'otp_id'             => 0,
            'message'            => 'Please enter a valid 6-digit code.',
        ];
    }

    $stmt = $pdo->prepare(
        'SELECT otp_id, otp_hash, attempts, expires_at
         FROM customer_otps
         WHERE email = ? AND purpose = ? AND used_at IS NULL
         ORDER BY otp_id DESC LIMIT 1'
    );
    $stmt->execute([$email, $purpose]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return [
            'ok'                 => false,
            'code'               => 'not_found',
            'remaining_attempts' => 0,
            'otp_id'             => 0,
            'message'            => 'No active OTP found. Please request a new code.',
        ];
    }

    $otpId = (int) $row['otp_id'];
    $attempts = (int) $row['attempts'];

    if ((string) $row['expires_at'] <= $nowUtc) {
        $pdo->prepare('UPDATE customer_otps SET used_at = ? WHERE otp_id = ?')->execute([$nowUtc, $otpId]);
        return [
            'ok'                 => false,
            'code'               => 'expired',
            'remaining_attempts' => 0,
            'otp_id'             => $otpId,
            'message'            => 'OTP expired (10-minute validity). Please tap Resend OTP.',
        ];
    }

    if ($attempts >= OTP_MAX_ATTEMPTS) {
        $pdo->prepare('UPDATE customer_otps SET used_at = ? WHERE otp_id = ?')->execute([$nowUtc, $otpId]);
        return [
            'ok'                 => false,
            'code'               => 'locked',
            'remaining_attempts' => 0,
            'otp_id'             => $otpId,
            'message'            => 'Too many wrong attempts (max 5). Please request a new OTP.',
        ];
    }

    $nextAttempts = $attempts + 1;
    $pdo->prepare('UPDATE customer_otps SET attempts = ? WHERE otp_id = ?')->execute([$nextAttempts, $otpId]);

    if (!password_verify($otp, (string) $row['otp_hash'])) {
        $remaining = max(0, OTP_MAX_ATTEMPTS - $nextAttempts);
        if ($remaining === 0) {
            $pdo->prepare('UPDATE customer_otps SET used_at = ? WHERE otp_id = ?')->execute([$nowUtc, $otpId]);
            return [
                'ok'                 => false,
                'code'               => 'locked',
                'remaining_attempts' => 0,
                'otp_id'             => $otpId,
                'message'            => 'Maximum 5 wrong attempts reached. Please request a new OTP.',
            ];
        }
        return [
            'ok'                 => false,
            'code'               => 'invalid',
            'remaining_attempts' => $remaining,
            'otp_id'             => $otpId,
            'message'            => "Incorrect OTP. {$remaining} attempt" . ($remaining === 1 ? '' : 's') . ' remaining.',
        ];
    }

    if ($consume) {
        $pdo->prepare('UPDATE customer_otps SET used_at = ? WHERE otp_id = ?')->execute([$nowUtc, $otpId]);
    }

    return [
        'ok'                 => true,
        'code'               => 'ok',
        'remaining_attempts' => OTP_MAX_ATTEMPTS - $nextAttempts,
        'otp_id'             => $otpId,
        'message'            => 'OTP verified.',
    ];
}

function verify_otp(PDO $pdo, string $email, string $otp, string $purpose = 'email_verify'): bool
{
    $res = verify_otp_detailed($pdo, $email, $otp, $purpose, true);
    return !empty($res['ok']);
}

function otp_token_secret(): string
{
    $cfg = require __DIR__ . '/../config/config.php';
    return (string) ($cfg['app']['secret'] ?? 'trunk-otp-fallback-secret');
}

/** Short-lived signed token issued once /auth/otp/verify succeeds so /auth/set-password can proceed securely. */
function issue_otp_verification_token(int $otpId, string $email, string $purpose): string
{
    $exp = time() + OTP_VALIDITY_SECONDS;
    $payload = base64_encode(json_encode([
        'oid'     => $otpId,
        'email'   => strtolower(trim($email)),
        'purpose' => $purpose,
        'exp'     => $exp,
    ]));
    $sig = hash_hmac('sha256', $payload, otp_token_secret());
    return rtrim(strtr($payload, '+/', '-_'), '=') . '.' . $sig;
}

function validate_otp_verification_token(PDO $pdo, string $token, string $email, string $purpose): bool
{
    $parts = explode('.', trim($token), 2);
    if (count($parts) !== 2) {
        return false;
    }
    [$b64, $sig] = $parts;
    $norm = strtr($b64, '-_', '+/');
    $padded = $norm . str_repeat('=', (4 - strlen($norm) % 4) % 4);
    $expectedSig = hash_hmac('sha256', $padded, otp_token_secret());
    if (!hash_equals($expectedSig, $sig)) {
        return false;
    }
    $data = json_decode((string) base64_decode($padded), true);
    if (!is_array($data)) {
        return false;
    }
    if (strtolower((string) ($data['email'] ?? '')) !== strtolower(trim($email))) {
        return false;
    }
    if ((string) ($data['purpose'] ?? '') !== $purpose) {
        return false;
    }
    if ((int) ($data['exp'] ?? 0) < time()) {
        return false;
    }
    $otpId = (int) ($data['oid'] ?? 0);
    if ($otpId <= 0) {
        return false;
    }
    // Ensure the underlying OTP actually exists and hasn't been surpassed by a newer active/consumed reset
    $st = $pdo->prepare('SELECT otp_id, used_at FROM customer_otps WHERE otp_id = ? AND email = ? AND purpose = ? LIMIT 1');
    $st->execute([$otpId, strtolower(trim($email)), $purpose]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row || empty($row['used_at'])) {
        return false;
    }
    // Prevent replaying the same token after a newer OTP was created
    $newer = $pdo->prepare('SELECT 1 FROM customer_otps WHERE email = ? AND purpose = ? AND otp_id > ? LIMIT 1');
    $newer->execute([strtolower(trim($email)), $purpose, $otpId]);
    if ($newer->fetchColumn()) {
        return false;
    }
    return true;
}
