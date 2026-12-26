<?php
declare(strict_types=1);

/**
 * End-to-End Integration Test Suite for Trunk Lite Reliability, Security & API Contracts.
 * Usage: php tests/integration_api_test.php [base_url]
 */
$baseUrl = rtrim($argv[1] ?? 'https://nextgeninnovations.com.np/trunk/api/v1', '/');
$root = dirname(__DIR__);

require_once $root . '/includes/cache_helper.php';
require_once $root . '/includes/security_helper.php';
require_once $root . '/includes/telemetry_helper.php';

$passed = 0;
$failed = 0;

function assert_check(bool $cond, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function http_get_json(string $url): array
{
    $ctx = stream_context_create([
        'http' => [
            'method'        => 'GET',
            'timeout'       => 8,
            'ignore_errors' => true,
            'header'        => "Accept: application/json\r\nX-Trace-Id: test-" . bin2hex(random_bytes(6)) . "\r\n",
        ],
    ]);
    $t0 = microtime(true);
    $raw = @file_get_contents($url, false, $ctx);
    $ms = round((microtime(true) - $t0) * 1000, 2);
    $status = 0;
    if (!empty($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
        $status = (int) $m[1];
    }
    return [
        'status'  => $status,
        'ms'      => $ms,
        'headers' => $http_response_header ?? [],
        'json'    => is_string($raw) ? json_decode($raw, true) : null,
    ];
}

// 1. Local unit checks: Argon2id + Cache + Telemetry
$hash = hash_password_strong('TrunkSecure#2026');
assert_check(password_verify('TrunkSecure#2026', $hash), 'Argon2id/Strong password hash verifies');
if (defined('PASSWORD_ARGON2ID')) {
    assert_check(strpos($hash, '$argon2id$') === 0, 'Password hash uses Argon2id algorithm');
}

cache_set('integration_test_key', ['hello' => 'trunk'], 30);
$cachedVal = cache_get('integration_test_key');
assert_check(is_array($cachedVal) && ($cachedVal['hello'] ?? '') === 'trunk', 'Cache set/get round-trip');
cache_delete('integration_test_key');

// 2. Live HTTP Integration Checks
$health = http_get_json($baseUrl . '/health');
assert_check($health['status'] === 200 && !empty($health['json']['ok']), 'GET /health returns 200 ok:true', 'status=' . $health['status']);
assert_check(!empty($health['json']['data']['trace_id']), 'OpenTelemetry trace_id returned in /health');
assert_check(isset($health['json']['data']['latency']['p95_ms']), 'p95 latency metric exposed in /health');
assert_check($health['ms'] < 1500, "Health latency under 1500ms ({$health['ms']}ms)");

$products = http_get_json($baseUrl . '/products?page=1&per_page=10');
assert_check($products['status'] === 200 && !empty($products['json']['ok']), 'GET /products paginated returns 200');

$categories = http_get_json($baseUrl . '/categories');
assert_check($categories['status'] === 200 && !empty($categories['json']['ok']), 'GET /categories cached returns 200');

$pm = http_get_json($baseUrl . '/payment-methods');
assert_check($pm['status'] === 200 && isset($pm['json']['data']['methods']), 'GET /payment-methods returns 200');

$appVer = http_get_json($baseUrl . '/app/version?app=customer&current_code=1');
assert_check($appVer['status'] === 200 && isset($appVer['json']['data']['latest_version_code']), 'GET /app/version returns 200');

echo "\nSUMMARY: PASSED={$passed} FAILED={$failed}\n";
exit($failed > 0 ? 1 : 0);
