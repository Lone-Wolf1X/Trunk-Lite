<?php
declare(strict_types=1);

/**
 * Redis-backed cache with automatic atomic file-cache fallback.
 * Enables horizontal scaling when REDIS_HOST is configured while remaining zero-config on single host.
 */
function trunk_redis_client()
{
    static $tried = false;
    static $client = null;
    if ($tried) {
        return $client;
    }
    $tried = true;
    $host = getenv('REDIS_HOST') ?: '';
    if ($host === '' || !class_exists('Redis')) {
        return null;
    }
    try {
        $r = new Redis();
        $port = (int) (getenv('REDIS_PORT') ?: 6379);
        if (@$r->connect($host, $port, 0.5)) {
            $pass = getenv('REDIS_PASS') ?: '';
            if ($pass !== '') {
                @$r->auth($pass);
            }
            $client = $r;
        }
    } catch (Throwable $e) {
        $client = null;
    }
    return $client;
}

function cache_file_path(string $key): string
{
    $dir = dirname(__DIR__) . '/cache/data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir . '/' . sha1($key) . '.json';
}

function cache_get(string $key, $default = null)
{
    $r = trunk_redis_client();
    if ($r !== null) {
        try {
            $raw = $r->get('trunk:' . $key);
            if ($raw !== false && is_string($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && array_key_exists('v', $decoded)) {
                    return $decoded['v'];
                }
            }
            return $default;
        } catch (Throwable $e) {
            // Fall back to file cache
        }
    }

    $path = cache_file_path($key);
    if (!is_file($path)) {
        return $default;
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        return $default;
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['exp']) || time() > (int) $data['exp']) {
        @unlink($path);
        return $default;
    }
    return $data['v'] ?? $default;
}

function cache_set(string $key, $value, int $ttl = 60): bool
{
    $ttl = max(1, $ttl);
    $r = trunk_redis_client();
    if ($r !== null) {
        try {
            $payload = json_encode(['v' => $value], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return (bool) $r->setex('trunk:' . $key, $ttl, (string) $payload);
        } catch (Throwable $e) {
            // Fall back to file cache
        }
    }

    $path = cache_file_path($key);
    $tmp = $path . '.' . bin2hex(random_bytes(3)) . '.tmp';
    $payload = json_encode(['exp' => time() + $ttl, 'v' => $value], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (@file_put_contents($tmp, (string) $payload, LOCK_EX) !== false) {
        return @rename($tmp, $path);
    }
    return false;
}

function cache_delete(string $key): void
{
    $r = trunk_redis_client();
    if ($r !== null) {
        try {
            $r->del('trunk:' . $key);
        } catch (Throwable $e) {}
    }
    $path = cache_file_path($key);
    if (is_file($path)) {
        @unlink($path);
    }
}

function cache_remember(string $key, int $ttl, callable $producer)
{
    $sentinel = '__TRUNK_CACHE_MISS__';
    $cached = cache_get($key, $sentinel);
    if ($cached !== $sentinel) {
        return $cached;
    }
    $val = $producer();
    cache_set($key, $val, $ttl);
    return $val;
}
