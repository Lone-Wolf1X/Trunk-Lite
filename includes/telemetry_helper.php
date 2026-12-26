<?php
declare(strict_types=1);

require_once __DIR__ . '/cache_helper.php';

function telemetry_init(): array
{
    static $ctx = null;
    if ($ctx !== null) {
        return $ctx;
    }

    $traceId = '';
    $tp = (string) ($_SERVER['HTTP_TRACEPARENT'] ?? '');
    if (preg_match('/^00-([a-f0-9]{32})-([a-f0-9]{16})-[0-9]{2}$/i', trim($tp), $m)) {
        $traceId = strtolower($m[1]);
    } elseif (!empty($_SERVER['HTTP_X_TRACE_ID']) && preg_match('/^[a-zA-Z0-9_-]{8,64}$/', (string) $_SERVER['HTTP_X_TRACE_ID'])) {
        $traceId = (string) $_SERVER['HTTP_X_TRACE_ID'];
    } else {
        $traceId = bin2hex(random_bytes(16));
    }

    $spanId = bin2hex(random_bytes(8));
    $ctx = [
        'trace_id'   => $traceId,
        'span_id'    => $spanId,
        'start_time' => microtime(true),
    ];

    if (!headers_sent()) {
        header('X-Trace-Id: ' . $traceId);
        header('traceparent: 00-' . $traceId . '-' . $spanId . '-01');
    }

    return $ctx;
}

function structured_log(string $level, string $event, array $fields = []): void
{
    $ctx = telemetry_init();
    $logDir = dirname(__DIR__) . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    $logFile = $logDir . '/structured.log';
    if (is_file($logFile) && @filesize($logFile) > 10485760) {
        @rename($logFile, $logDir . '/structured-' . date('Ymd-His') . '.log');
    }

    $entry = array_merge([
        'ts'       => gmdate('Y-m-d\TH:i:s\Z'),
        'level'    => strtolower($level),
        'event'    => $event,
        'trace_id' => $ctx['trace_id'],
        'span_id'  => $ctx['span_id'],
        'method'   => $_SERVER['REQUEST_METHOD'] ?? 'CLI',
        'uri'      => $_SERVER['REQUEST_URI'] ?? '',
    ], $fields);

    @file_put_contents(
        $logFile,
        json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
        FILE_APPEND | LOCK_EX
    );
}

function telemetry_record_latency(string $route, float $ms): void
{
    $samples = cache_get('api_latency_samples', []);
    if (!is_array($samples)) {
        $samples = [];
    }
    $samples[] = round($ms, 2);
    if (count($samples) > 200) {
        $samples = array_slice($samples, -200);
    }
    cache_set('api_latency_samples', $samples, 3600);
}

function telemetry_latency_stats(): array
{
    $samples = cache_get('api_latency_samples', []);
    if (!is_array($samples) || $samples === []) {
        return ['count' => 0, 'p50_ms' => 0.0, 'p95_ms' => 0.0];
    }
    sort($samples, SORT_NUMERIC);
    $n = count($samples);
    $p50 = (float) $samples[(int) floor(0.50 * ($n - 1))];
    $p95 = (float) $samples[(int) floor(0.95 * ($n - 1))];
    return ['count' => $n, 'p50_ms' => $p50, 'p95_ms' => $p95];
}
