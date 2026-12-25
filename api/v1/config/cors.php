<?php
declare(strict_types=1);

/**
 * CORS configuration for REST API v1.
 */
function api_handle_cors(): void
{
    $envOrigin = getenv('API_CORS_ORIGIN');
    $reqOrigin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $allowed = ['https://nextgeninnovations.com.np', 'https://www.nextgeninnovations.com.np'];
    if ($envOrigin) {
        $origin = $envOrigin;
    } elseif ($reqOrigin !== '' && (in_array($reqOrigin, $allowed, true) || preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#', $reqOrigin))) {
        $origin = $reqOrigin;
    } else {
        $origin = 'https://nextgeninnovations.com.np';
    }
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    header('Access-Control-Max-Age: 86400');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
}
