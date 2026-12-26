<?php
declare(strict_types=1);

function enqueue_job(PDO $pdo, string $jobType, array $payload, int $delaySeconds = 0): int
{
    try {
        $avail = gmdate('Y-m-d H:i:s', time() + max(0, $delaySeconds));
        $st = $pdo->prepare(
            'INSERT INTO background_jobs (job_type, payload_json, status, available_at) VALUES (?, ?, "pending", ?)'
        );
        $st->execute([$jobType, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $avail]);
        return (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        return 0;
    }
}

function cb_allow(PDO $pdo, string $service): bool
{
    try {
        $st = $pdo->prepare('SELECT failures, opened_until FROM circuit_breaker_state WHERE service_name = ? LIMIT 1');
        $st->execute([$service]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['opened_until'])) {
            return true;
        }
        return strtotime((string) $row['opened_until']) <= time();
    } catch (Throwable $e) {
        return true;
    }
}

function cb_record_success(PDO $pdo, string $service): void
{
    try {
        $pdo->prepare(
            'INSERT INTO circuit_breaker_state (service_name, failures, opened_until) VALUES (?, 0, NULL)
             ON DUPLICATE KEY UPDATE failures = 0, opened_until = NULL'
        )->execute([$service]);
    } catch (Throwable $e) {}
}

function cb_record_failure(PDO $pdo, string $service, int $threshold = 5, int $cooldownSeconds = 60): void
{
    try {
        $st = $pdo->prepare('SELECT failures FROM circuit_breaker_state WHERE service_name = ? LIMIT 1');
        $st->execute([$service]);
        $fails = ((int) $st->fetchColumn()) + 1;
        $openedUntil = $fails >= $threshold ? date('Y-m-d H:i:s', time() + $cooldownSeconds) : null;
        $pdo->prepare(
            'INSERT INTO circuit_breaker_state (service_name, failures, opened_until) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE failures = VALUES(failures), opened_until = VALUES(opened_until)'
        )->execute([$service, $fails, $openedUntil]);
    } catch (Throwable $e) {}
}

function idempotency_replay(PDO $pdo, string $key, string $route, string $scope): ?array
{
    $key = trim($key);
    if ($key === '') {
        return null;
    }
    try {
        $st = $pdo->prepare(
            'SELECT status_code, response_body FROM idempotency_keys
             WHERE idempotency_key = ? AND route = ? AND user_scope = ? LIMIT 1'
        );
        $st->execute([$key, $route, $scope]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $decoded = json_decode((string) $row['response_body'], true);
            if (is_array($decoded)) {
                return ['status' => (int) $row['status_code'], 'body' => $decoded];
            }
        }
    } catch (Throwable $e) {}
    return null;
}

function idempotency_store(PDO $pdo, string $key, string $route, string $scope, int $statusCode, array $body): void
{
    $key = trim($key);
    if ($key === '') {
        return;
    }
    try {
        $pdo->prepare(
            'INSERT IGNORE INTO idempotency_keys (idempotency_key, route, user_scope, status_code, response_body)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([
            $key,
            $route,
            $scope,
            $statusCode,
            json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    } catch (Throwable $e) {}
}
