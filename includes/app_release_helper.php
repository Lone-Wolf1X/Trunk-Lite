<?php
declare(strict_types=1);

function get_latest_app_release(PDO $pdo, string $appKey = 'customer'): ?array
{
    if (!in_array($appKey, ['customer', 'seller'], true)) {
        $appKey = 'customer';
    }
    try {
        $st = $pdo->prepare(
            'SELECT * FROM app_releases
             WHERE app_key = ? AND is_active = 1
             ORDER BY version_code DESC, release_id DESC
             LIMIT 1'
        );
        $st->execute([$appKey]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function list_app_releases(PDO $pdo, ?string $appKey = null): array
{
    try {
        if ($appKey !== null && in_array($appKey, ['customer', 'seller'], true)) {
            $st = $pdo->prepare(
                'SELECT * FROM app_releases WHERE app_key = ? ORDER BY version_code DESC, release_id DESC'
            );
            $st->execute([$appKey]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        }
        return $pdo->query(
            'SELECT * FROM app_releases ORDER BY app_key ASC, version_code DESC, release_id DESC'
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

function list_uploaded_apk_files(): array
{
    $dir = dirname(__DIR__) . '/assets/uploads/apk';
    if (!is_dir($dir)) {
        return [];
    }
    $files = glob($dir . '/*.apk') ?: [];
    $out = [];
    foreach ($files as $abs) {
        if (!is_file($abs)) {
            continue;
        }
        $out[] = [
            'name'   => basename($abs),
            'rel'    => 'assets/uploads/apk/' . basename($abs),
            'size'   => (int) filesize($abs),
            'sha256' => (string) hash_file('sha256', $abs),
        ];
    }
    usort($out, static fn(array $a, array $b): int => strcmp($b['name'], $a['name']));
    return $out;
}

function format_bytes_human(int $bytes): string
{
    if ($bytes <= 0) {
        return '—';
    }
    $mb = $bytes / (1024 * 1024);
    if ($mb >= 1) {
        return number_format($mb, 2) . ' MB';
    }
    return number_format($bytes / 1024, 1) . ' KB';
}

function app_release_public_url(string $apkPath): string
{
    $apkPath = trim($apkPath);
    if ($apkPath === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $apkPath)) {
        return $apkPath;
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'nextgeninnovations.com.np';
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
    $prefix = '';
    foreach (['/api/v1/', '/admin/', '/seller/'] as $marker) {
        $pos = strpos($script, $marker);
        if ($pos !== false) {
            $prefix = substr($script, 0, $pos);
            break;
        }
    }
    if ($prefix === '') {
        $dir = rtrim(dirname($script), '/');
        $prefix = $dir === '.' ? '' : $dir;
    }
    return $scheme . '://' . $host . $prefix . '/' . ltrim($apkPath, '/');
}

function store_uploaded_apk(array $file, string $appKey, string $versionName): array
{
    if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'message' => 'No APK file selected.'];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'message' => 'Upload failed (PHP upload error code ' . (int) $file['error'] . '). If APK exceeds PHP limit, upload via SCP to assets/uploads/apk/ and pick it from server files.'];
    }

    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if ($ext !== 'apk') {
        return ['ok' => false, 'message' => 'Only .apk Android package files are allowed.'];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'message' => 'Invalid uploaded file stream.'];
    }

    $fh = fopen($tmp, 'rb');
    $magic = $fh ? fread($fh, 4) : '';
    if ($fh) {
        fclose($fh);
    }
    if ($magic !== "PK\x03\x04") {
        return ['ok' => false, 'message' => 'Invalid APK signature (missing Android ZIP/APK header).'];
    }

    $dir = dirname(__DIR__) . '/assets/uploads/apk';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'message' => 'Failed to create assets/uploads/apk directory.'];
    }

    $safeApp = preg_replace('/[^a-z0-9_-]/i', '', $appKey) ?: 'customer';
    $safeVer = preg_replace('/[^a-z0-9._-]/i', '', $versionName) ?: date('YmdHis');
    $filename = 'trunk-' . $safeApp . '-v' . $safeVer . '-' . bin2hex(random_bytes(3)) . '.apk';
    $destAbs = $dir . '/' . $filename;

    if (!move_uploaded_file($tmp, $destAbs)) {
        return ['ok' => false, 'message' => 'Could not move uploaded APK file. Check folder permissions.'];
    }

    return [
        'ok'     => true,
        'path'   => 'assets/uploads/apk/' . $filename,
        'size'   => (int) filesize($destAbs),
        'sha256' => (string) hash_file('sha256', $destAbs),
    ];
}
