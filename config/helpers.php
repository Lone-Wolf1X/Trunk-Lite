<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/error_handler.php';
require_once __DIR__ . '/db.php';

$APP_CONFIG = require __DIR__ . '/config.php';
date_default_timezone_set($APP_CONFIG['app']['timezone'] ?? 'Asia/Kathmandu');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('trunk_sid');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function app_config(?string $key = null): mixed
{
    global $APP_CONFIG;
    if ($key === null) {
        return $APP_CONFIG['app'];
    }
    return $APP_CONFIG['app'][$key] ?? '';
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function safe_url(?string $url, string $fallback = 'shop.php'): string
{
    $url = trim((string) $url);
    if ($url === '') {
        return $fallback;
    }
    if (preg_match('#^https?://#i', $url)) {
        return $url;
    }
    // Allow relative paths (not protocol-relative // and not containing scheme:)
    if (!str_starts_with($url, '//') && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
        return $url;
    }
    return $fallback;
}

function ktm_today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
}

function money(float|int|string $amount): string
{
    return 'NPR ' . number_format((float) $amount, 2);
}

function base_prefix(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    return (str_contains($script, '/admin/') || str_contains($script, '/seller/') || str_contains($script, '/legal/')) ? '../' : '';
}

function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $rows = db()->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll();
            foreach ($rows as $r) {
                $cache[$r['setting_key']] = (string) $r['setting_value'];
            }
        } catch (Throwable) {
            // Table may not be ready yet
        }
    }
    return array_key_exists($key, $cache) && $cache[$key] !== '' ? $cache[$key] : $default;
}

function whatsapp_url(string $message): string
{
    $num = preg_replace('/\D/', '', setting('whatsapp_number', '9779800000000'));
    if ($num === '') {
        $num = '9779800000000';
    }
    return 'https://wa.me/' . $num . '?text=' . rawurlencode($message);
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = (string) ($_POST['_csrf'] ?? '');
    if ($token === '' || !hash_equals($_SESSION['_csrf'] ?? '', $token)) {
        http_response_code(403);
        exit('Invalid CSRF token. Please go back and try again.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return $flashes;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function cart_items(): array
{
    return is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
}

function cart_count(): int
{
    return array_sum(array_map('intval', cart_items()));
}

function guest_code(int $customerId): string
{
    return sprintf('TRK-C%05d', $customerId);
}

function parse_guest_code(string $code): ?int
{
    if (preg_match('/^TRK-C0*([1-9]\d*)$/i', trim($code), $m)) {
        return (int) $m[1];
    }
    return null;
}

function current_guest_id(): ?int
{
    if (!empty($_SESSION['guest_customer_id'])) {
        return (int) $_SESSION['guest_customer_id'];
    }
    if (!empty($_COOKIE['trunk_guest_id'])) {
        $parsed = parse_guest_code((string) $_COOKIE['trunk_guest_id']);
        if ($parsed !== null) {
            $_SESSION['guest_customer_id'] = $parsed;
            return $parsed;
        }
    }
    return null;
}

function set_guest_identity(int $customerId): string
{
    $code = guest_code($customerId);
    $_SESSION['guest_customer_id'] = $customerId;
    setcookie('trunk_guest_id', $code, [
        'expires' => time() + 86400 * 180, // 180 days
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    return $code;
}

function is_admin(): bool
{
    return !empty($_SESSION['admin_id']);
}

function require_admin(): void
{
    if (!is_admin()) {
        redirect('login.php');
    }
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (!empty($_SESSION['force_pw_change']) && !in_array($script, ['change_password.php', 'login.php'], true)) {
        redirect('change_password.php');
    }
}

function payment_token(array $order): string
{
    $secret = (string) app_config('secret');
    $payload = ($order['order_number'] ?? '') . '|' . ($order['created_at'] ?? '') . '|' . ($order['order_id'] ?? '');
    return hash_hmac('sha256', $payload, $secret);
}

function verify_payment_token(array $order, string $token): bool
{
    if ($token === '') {
        return false;
    }
    return hash_equals(payment_token($order), $token);
}

/**
 * Safely upload a JPG/PNG/WebP image into assets/uploads/<subdir>/.
 * Returns relative path (e.g. "assets/uploads/products/abc.webp") or null on failure.
 */
function safe_upload_image(array $file, string $subdir = 'products', int $maxBytes = 5242880): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        return null;
    }
    if (@getimagesize($file['tmp_name']) === false) {
        return null;
    }

    $dir = dirname(__DIR__) . '/assets/uploads/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    $dest = $dir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return null;
    }

    return 'assets/uploads/' . $subdir . '/' . $filename;
}

function safe_upload_proof(array $file, string $subdir = 'settlements', int $maxBytes = 5242880): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        return null;
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];
    if (!isset($allowed[$mime])) {
        return null;
    }
    if ($mime !== 'application/pdf' && @getimagesize($file['tmp_name']) === false) {
        return null;
    }
    $dir = dirname(__DIR__) . '/assets/uploads/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    $dest = $dir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return null;
    }
    return 'assets/uploads/' . $subdir . '/' . $filename;
}

function log_audit(string $actorType, ?int $actorId, string $action, string $details = ''): void
{
    try {
        db()->prepare('INSERT INTO audit_logs (actor_type, actor_id, action, details) VALUES (?, ?, ?, ?)')
            ->execute([$actorType, $actorId, $action, $details !== '' ? $details : null]);
    } catch (Throwable) {
    }
}

function is_seller(): bool
{
    return !empty($_SESSION['vendor_user_id']) && !empty($_SESSION['vendor_id']);
}

function require_seller(): void
{
    if (!is_seller()) {
        redirect('login.php');
    }
}

function notify_panel(string $role, ?int $userId, string $type, string $title, string $body = '', string $link = ''): void
{
    try {
        db()->prepare(
            'INSERT INTO notifications (user_id, role, type, title, body, link) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$userId, $role, $type, $title, $body !== '' ? $body : null, $link !== '' ? $link : null]);
    } catch (Throwable) {
    }
}

function unread_notifications(string $role, ?int $userId = null, int $limit = 8): array
{
    try {
        if ($role === 'seller' && $userId !== null) {
            $st = db()->prepare('SELECT * FROM notifications WHERE role = "seller" AND (user_id IS NULL OR user_id = ?) AND is_read = 0 ORDER BY notification_id DESC LIMIT ?');
            $st->execute([$userId, $limit]);
            return $st->fetchAll();
        }
        $st = db()->prepare('SELECT * FROM notifications WHERE role = ? AND is_read = 0 ORDER BY notification_id DESC LIMIT ?');
        $st->execute([$role, $limit]);
        return $st->fetchAll();
    } catch (Throwable) {
        return [];
    }
}

function avatar_data_uri(string $name): string
{
    $initial = strtoupper(mb_substr(trim($name) !== '' ? trim($name) : 'T', 0, 1));
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="72" height="72" viewBox="0 0 72 72">'
        . '<rect width="72" height="72" rx="36" fill="#2E8B57"/>'
        . '<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="#ffffff" font-family="Inter,Arial,sans-serif" font-size="30" font-weight="700">'
        . htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') . '</text></svg>';
    return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
}
