<?php
declare(strict_types=1);

/**
 * Firebase Cloud Messaging (FCM) HTTP v1 helper.
 * Fails gracefully if api/v1/config/firebase-service-account.json is not yet configured.
 */
function fcm_log(string $msg): void
{
    $dir = dirname(__DIR__, 3) . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    @file_put_contents($dir . '/fcm.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND | LOCK_EX);
}

function fcm_service_account(): ?array
{
    $path = dirname(__DIR__) . '/config/firebase-service-account.json';
    if (!file_exists($path)) {
        return null;
    }
    $raw = file_get_contents($path);
    $json = $raw ? json_decode($raw, true) : null;
    return is_array($json) && !empty($json['client_email']) && !empty($json['private_key']) ? $json : null;
}

function get_firebase_access_token(): ?string
{
    $sa = fcm_service_account();
    if (!$sa) {
        return null;
    }

    $cacheDir = dirname(__DIR__, 3) . '/cache';
    $cacheFile = $cacheDir . '/fcm_token.json';
    if (file_exists($cacheFile)) {
        $cached = json_decode((string)file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached['access_token']) && ($cached['expires_at'] ?? 0) > time() + 60) {
            return (string)$cached['access_token'];
        }
    }

    $now = time();
    $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])), '+/', '-_'), '=');
    $claims = rtrim(strtr(base64_encode(json_encode([
        'iss'   => $sa['client_email'],
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud'   => 'https://oauth2.googleapis.com/token',
        'iat'   => $now,
        'exp'   => $now + 3600,
    ])), '+/', '-_'), '=');

    $signingInput = $header . '.' . $claims;
    $sig = '';
    if (!openssl_sign($signingInput, $sig, (string)$sa['private_key'], OPENSSL_ALGO_SHA256)) {
        fcm_log('openssl_sign failed for service account.');
        return null;
    }
    $jwt = $signingInput . '.' . rtrim(strtr(base64_encode($sig), '+/', '-_'), '=');

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $jwt,
        ]),
        CURLOPT_TIMEOUT        => 10,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $res = $raw ? json_decode((string)$raw, true) : null;
    if ($code !== 200 || !is_array($res) || empty($res['access_token'])) {
        fcm_log("Token exchange failed ($code): $raw");
        return null;
    }

    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0750, true);
    }
    @file_put_contents($cacheFile, json_encode([
        'access_token' => $res['access_token'],
        'expires_at'   => $now + 3300,
    ]));

    return (string)$res['access_token'];
}

function send_fcm_notification(string $fcmToken, string $title, string $body, array $data = []): bool
{
    $sa = fcm_service_account();
    if (!$sa || empty($sa['project_id'])) {
        return false;
    }
    $accessToken = get_firebase_access_token();
    if (!$accessToken) {
        return false;
    }

    $strData = [];
    foreach ($data as $k => $v) {
        $strData[(string)$k] = (string)$v;
    }

    $payload = [
        'message' => [
            'token'        => $fcmToken,
            'notification' => ['title' => $title, 'body' => $body],
            'data'         => $strData,
        ],
    ];

    $url = 'https://fcm.googleapis.com/v1/projects/' . $sa['project_id'] . '/messages:send';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_TIMEOUT        => 8,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code < 200 || $code >= 300) {
        fcm_log("FCM send failed ($code): $raw");
        return false;
    }
    return true;
}

function send_fcm_to_tokens(array $tokens, string $title, string $body, array $data = []): int
{
    $sent = 0;
    foreach ($tokens as $tok) {
        if (send_fcm_notification((string)$tok, $title, $body, $data)) {
            $sent++;
        }
    }
    return $sent;
}

function send_fcm_to_user(PDO $pdo, int $userId, string $role, string $title, string $body, array $data = []): int
{
    try {
        $stmt = $pdo->prepare('SELECT fcm_token FROM device_tokens WHERE user_id = ? AND role = ?');
        $stmt->execute([$userId, $role]);
        $tokens = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return $tokens ? send_fcm_to_tokens($tokens, $title, $body, $data) : 0;
    } catch (Throwable $e) {
        fcm_log('send_fcm_to_user error: ' . $e->getMessage());
        return 0;
    }
}

function send_fcm_to_role(PDO $pdo, string $role, string $title, string $body, array $data = []): int
{
    try {
        $stmt = $pdo->prepare('SELECT fcm_token FROM device_tokens WHERE role = ?');
        $stmt->execute([$role]);
        $tokens = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return $tokens ? send_fcm_to_tokens($tokens, $title, $body, $data) : 0;
    } catch (Throwable $e) {
        fcm_log('send_fcm_to_role error: ' . $e->getMessage());
        return 0;
    }
}
