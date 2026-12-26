<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/queue_and_breaker_helper.php';
require_once dirname(__DIR__) . '/includes/telemetry_helper.php';

$pdo = db();
$limit = max(1, (int) ($argv[1] ?? 25));

$stmt = $pdo->prepare(
    "SELECT * FROM background_jobs
     WHERE status = 'pending' AND available_at <= UTC_TIMESTAMP()
     ORDER BY job_id ASC
     LIMIT ?"
);
$stmt->bindValue(1, $limit, PDO::PARAM_INT);
$stmt->execute();
$jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$processed = 0;
foreach ($jobs as $job) {
    $jid = (int) $job['job_id'];
    $type = (string) $job['job_type'];
    $payload = json_decode((string) $job['payload_json'], true) ?: [];

    if (!cb_allow($pdo, $type)) {
        continue;
    }

    $pdo->prepare("UPDATE background_jobs SET status = 'processing', attempts = attempts + 1 WHERE job_id = ?")
        ->execute([$jid]);

    try {
        if ($type === 'send_mail') {
            require_once dirname(__DIR__) . '/includes/mail_helper.php';
            $ok = send_mail(
                (string) ($payload['to_email'] ?? ''),
                (string) ($payload['to_name'] ?? ''),
                (string) ($payload['subject'] ?? ''),
                (string) ($payload['html'] ?? ''),
                (string) ($payload['text'] ?? '')
            );
            if (!$ok) {
                throw new RuntimeException('SMTP send_mail returned false.');
            }
        } elseif ($type === 'send_sms') {
            require_once dirname(__DIR__) . '/includes/sms_helper.php';
            @send_trunk_sms((string) ($payload['phone'] ?? ''), (string) ($payload['message'] ?? ''));
        }

        cb_record_success($pdo, $type);
        $pdo->prepare("UPDATE background_jobs SET status = 'done', last_error = NULL WHERE job_id = ?")
            ->execute([$jid]);
        $processed++;
        structured_log('info', 'queue_job_done', ['job_id' => $jid, 'job_type' => $type]);
    } catch (Throwable $e) {
        cb_record_failure($pdo, $type);
        $attempts = ((int) $job['attempts']) + 1;
        $max = max(1, (int) $job['max_attempts']);
        $nextStatus = $attempts >= $max ? 'failed' : 'pending';
        $backoffSec = min(600, 15 * (2 ** $attempts));
        $nextAvail = gmdate('Y-m-d H:i:s', time() + $backoffSec);
        $pdo->prepare("UPDATE background_jobs SET status = ?, available_at = ?, last_error = ? WHERE job_id = ?")
            ->execute([$nextStatus, $nextAvail, $e->getMessage(), $jid]);
        structured_log('error', 'queue_job_failed', ['job_id' => $jid, 'job_type' => $type, 'error' => $e->getMessage()]);
    }
}

echo "PROCESSED={$processed}\n";
