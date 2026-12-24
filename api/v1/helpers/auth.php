<?php
declare(strict_types=1);

$GLOBALS['API_AUTH_USER'] = null;

function require_api_auth(?string $role = null): array
{
    $token = get_token_from_header();
    if (!$token) {
        json_error('Authentication required.', 401);
    }

    $payload = verify_token($token);
    if (!$payload || empty($payload['sub'])) {
        json_error('Invalid or expired token.', 401);
    }

    $userRole = (string)($payload['role'] ?? 'customer');
    if ($role !== null && $userRole !== $role) {
        json_error('Forbidden: insufficient permissions.', 403);
    }

    $GLOBALS['API_AUTH_USER'] = $payload;
    return $payload;
}

function get_current_user_id(): ?int
{
    $user = $GLOBALS['API_AUTH_USER'] ?? null;
    if (!$user || !isset($user['sub'])) {
        return null;
    }
    return (int)$user['sub'];
}

function get_current_user_role(): ?string
{
    $user = $GLOBALS['API_AUTH_USER'] ?? null;
    return $user['role'] ?? null;
}

function issue_refresh_token(PDO $pdo, int $userId, string $role): string
{
    $cfg = jwt_config();
    $ttl = (int)($cfg['refresh_expiry'] ?? 2592000);
    $raw = bin2hex(random_bytes(32));
    $hash = hash('sha256', $raw);
    $expiresAt = date('Y-m-d H:i:s', time() + $ttl);

    $stmt = $pdo->prepare(
        'INSERT INTO jwt_refresh_tokens (user_id, role, token_hash, expires_at) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $role, $hash, $expiresAt]);

    return $raw;
}

function verify_refresh_token(PDO $pdo, string $rawToken): ?array
{
    $hash = hash('sha256', trim($rawToken));
    $stmt = $pdo->prepare(
        'SELECT id, user_id, role, expires_at
         FROM jwt_refresh_tokens
         WHERE token_hash = ? AND revoked_at IS NULL AND expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([$hash]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function revoke_refresh_tokens(PDO $pdo, int $userId, string $role): void
{
    $stmt = $pdo->prepare(
        'UPDATE jwt_refresh_tokens SET revoked_at = NOW() WHERE user_id = ? AND role = ? AND revoked_at IS NULL'
    );
    $stmt->execute([$userId, $role]);
}
