<?php
declare(strict_types=1);

/**
 * Pure-PHP HS256 JWT helper (RFC 7519).
 */
function jwt_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $path = dirname(__DIR__) . '/config/jwt.php';
        if (!file_exists($path)) {
            $path = dirname(__DIR__) . '/config/jwt.example.php';
        }
        $cfg = require $path;
    }
    return $cfg;
}

function base64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode(string $data): string|false
{
    $remainder = strlen($data) % 4;
    if ($remainder) {
        $data .= str_repeat('=', 4 - $remainder);
    }
    return base64_decode(strtr($data, '-_', '+/'), true);
}

function encode_token(array $payload, ?int $expirySeconds = null): string
{
    $cfg = jwt_config();
    $now = time();
    $ttl = $expirySeconds ?? ($cfg['expiry_customer'] ?? 604800);

    $header = ['typ' => 'JWT', 'alg' => $cfg['algorithm'] ?? 'HS256'];
    $claims = array_merge([
        'iss' => $cfg['issuer'] ?? 'trunk-lite-api',
        'iat' => $now,
        'exp' => $now + $ttl,
    ], $payload);

    $segments = [
        base64url_encode(json_encode($header, JSON_UNESCAPED_SLASHES)),
        base64url_encode(json_encode($claims, JSON_UNESCAPED_SLASHES)),
    ];
    $signingInput = implode('.', $segments);
    $signature = hash_hmac('sha256', $signingInput, (string)$cfg['secret'], true);
    $segments[] = base64url_encode($signature);

    return implode('.', $segments);
}

function decode_token(string $token): ?array
{
    $parts = explode('.', trim($token));
    if (count($parts) !== 3) {
        return null;
    }
    [$headerB64, $payloadB64, $sigB64] = $parts;

    $headerJson = base64url_decode($headerB64);
    $payloadJson = base64url_decode($payloadB64);
    $sig = base64url_decode($sigB64);
    if ($headerJson === false || $payloadJson === false || $sig === false) {
        return null;
    }

    $header = json_decode($headerJson, true);
    $payload = json_decode($payloadJson, true);
    if (!is_array($header) || !is_array($payload)) {
        return null;
    }

    $cfg = jwt_config();
    if (($header['alg'] ?? '') !== ($cfg['algorithm'] ?? 'HS256')) {
        return null;
    }

    $expectedSig = hash_hmac('sha256', $headerB64 . '.' . $payloadB64, (string)$cfg['secret'], true);
    if (!hash_equals($expectedSig, $sig)) {
        return null;
    }

    if (isset($payload['exp']) && time() >= (int)$payload['exp']) {
        return null;
    }

    return $payload;
}

function verify_token(string $token): ?array
{
    return decode_token($token);
}

function get_token_from_header(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';

    if ($header === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        foreach ($headers as $k => $v) {
            if (strtolower((string)$k) === 'authorization') {
                $header = (string)$v;
                break;
            }
        }
    }

    if (preg_match('/^Bearer\s+(.+)$/i', trim($header), $m)) {
        return trim($m[1]);
    }
    return null;
}
