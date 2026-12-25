<?php
declare(strict_types=1);

/**
 * Plug-and-play Bulk SMS helper for Nepal (Sparrow SMS, Aakash SMS, Custom).
 * Configured directly from Admin Panel -> Settings.
 */
function sms_log(string $msg): void
{
    $dir = dirname(__DIR__) . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    @file_put_contents($dir . '/sms.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND | LOCK_EX);
}

function normalize_nepal_mobile(string $raw): string
{
    $digits = preg_replace('/\D/', '', $raw);
    if (strlen($digits) === 13 && strpos($digits, '977') === 0) {
        $digits = substr($digits, 3);
    }
    return preg_match('/^9[78]\d{8}$/', $digits) ? $digits : '';
}

function send_trunk_sms(string $phoneRaw, string $message, ?string &$errorOut = null): bool
{
    if (!function_exists('setting') || setting('sms_enabled', '0') !== '1') {
        $errorOut = 'Bulk SMS is disabled in Store Settings.';
        return false;
    }

    $token = trim(setting('sms_api_token', ''));
    $sender = trim(setting('sms_sender_id', 'TRUNK'));
    $provider = trim(setting('sms_provider', 'sparrow'));
    if ($token === '') {
        $errorOut = 'SMS API Key/Token is not configured.';
        return false;
    }

    $phone = normalize_nepal_mobile($phoneRaw);
    if ($phone === '') {
        $errorOut = 'Invalid Nepal mobile number (must be 98XXXXXXXX or 97XXXXXXXX).';
        return false;
    }

    if ($provider === 'aakash') {
        $endpoint = 'https://sms.aakashsms.com/sms/v3/send';
        $payload = ['auth_token' => $token, 'to' => $phone, 'text' => $message];
        if ($sender !== '') {
            $payload['from'] = $sender;
        }
    } elseif ($provider === 'custom') {
        $endpoint = trim(setting('sms_custom_endpoint', ''));
        if ($endpoint === '' || !filter_var($endpoint, FILTER_VALIDATE_URL)) {
            $errorOut = 'Invalid custom SMS endpoint URL.';
            return false;
        }
        $payload = ['token' => $token, 'from' => $sender, 'to' => $phone, 'text' => $message];
    } else {
        $endpoint = 'https://api.sparrowsms.com/v2/sms/';
        $payload = ['token' => $token, 'from' => $sender !== '' ? $sender : 'TRUNK', 'to' => $phone, 'text' => $message];
    }

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($payload),
        CURLOPT_TIMEOUT        => 8,
    ]);
    $resp = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false || $httpCode < 200 || $httpCode >= 300) {
        $errorOut = $curlErr !== '' ? $curlErr : "HTTP {$httpCode}: " . substr((string) $resp, 0, 120);
        sms_log("FAILED ({$provider}) to {$phone}: {$errorOut}");
        return false;
    }

    sms_log("SENT ({$provider}) to {$phone} [HTTP {$httpCode}]");
    return true;
}
