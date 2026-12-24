<?php
declare(strict_types=1);

/**
 * IP-based rate limiter (default: 100 requests / 60 seconds).
 */
function api_rate_limit(PDO $pdo, string $endpoint, int $maxRequests = 100, int $windowSeconds = 60): void
{
    if (getenv('APP_ENV') === 'development') {
        return;
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $endpoint = substr($endpoint, 0, 120);

    try {
        $stmt = $pdo->prepare(
            "SELECT id, request_count, window_start FROM api_rate_limits WHERE ip = ? AND endpoint = ? LIMIT 1"
        );
        $stmt->execute([$ip, $endpoint]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $now = time();
        if (!$row) {
            $pdo->prepare(
                "INSERT INTO api_rate_limits (ip, endpoint, request_count, window_start) VALUES (?, ?, 1, FROM_UNIXTIME(?))"
            )->execute([$ip, $endpoint, $now]);
            return;
        }

        $windowStart = strtotime((string)$row['window_start']) ?: 0;
        if (($now - $windowStart) >= $windowSeconds) {
            $pdo->prepare(
                "UPDATE api_rate_limits SET request_count = 1, window_start = FROM_UNIXTIME(?) WHERE id = ?"
            )->execute([$now, $row['id']]);
            return;
        }

        if ((int)$row['request_count'] >= $maxRequests) {
            $retryAfter = max(1, $windowSeconds - ($now - $windowStart));
            header('Retry-After: ' . $retryAfter);
            json_error('Too many requests. Please slow down.', 429);
        }

        $pdo->prepare("UPDATE api_rate_limits SET request_count = request_count + 1 WHERE id = ?")
            ->execute([$row['id']]);
    } catch (Throwable $e) {
        error_log('Rate limit check skipped: ' . $e->getMessage());
    }
}
