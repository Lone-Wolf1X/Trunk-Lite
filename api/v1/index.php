<?php
declare(strict_types=1);

require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/response.php';
require_once __DIR__ . '/helpers/jwt_helper.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/validation.php';
require_once __DIR__ . '/helpers/formatters.php';
require_once __DIR__ . '/helpers/order_helpers.php';
require_once __DIR__ . '/middleware/rate_limit.php';
require_once __DIR__ . '/middleware/auth_middleware.php';

api_handle_cors();

$registerJsonExceptionHandler = static function (): void {
    set_exception_handler(static function (Throwable $e): void {
        error_log('API v1 Exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        $isProd = (getenv('APP_ENV') === 'production');
        json_error($isProd ? 'Internal server error.' : $e->getMessage(), 500);
    });
};
$registerJsonExceptionHandler();

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$scriptDir = basename($scriptName) === 'index.php' ? rtrim(dirname($scriptName), '/') : '';

if ($scriptDir !== '' && str_starts_with($uriPath, $scriptDir)) {
    $route = substr($uriPath, strlen($scriptDir));
} else {
    $pos = strpos($uriPath, '/api/v1');
    $route = $pos !== false ? substr($uriPath, $pos + 7) : $uriPath;
}
$route = '/' . trim((string)$route, '/');

if ($route === '/' || $route === '') {
    json_error('Endpoint not found.', 404);
}

$pdo = api_db();

$strictAuthRoutes = [
    '/auth/register',
    '/auth/login',
    '/auth/otp/send',
    '/auth/otp/verify',
    '/auth/set-password',
    '/seller/auth/login',
    '/admin/auth/login',
];
$mediumAuthRoutes = [
    '/auth/refresh',
    '/auth/me',
    '/auth/logout',
    '/seller/auth/me',
    '/seller/auth/logout',
    '/admin/auth/me',
    '/admin/auth/logout',
];

if (in_array($route, $strictAuthRoutes, true)) {
    api_rate_limit($pdo, $route, 5, 60);
} elseif (in_array($route, $mediumAuthRoutes, true) || str_starts_with($route, '/orders')) {
    api_rate_limit($pdo, $route, 30, 60);
} elseif (
    str_starts_with($route, '/cart') ||
    str_starts_with($route, '/customer') ||
    str_starts_with($route, '/wishlist') ||
    str_starts_with($route, '/seller/') ||
    str_starts_with($route, '/admin/')
) {
    api_rate_limit($pdo, $route, 60, 60);
} else {
    api_rate_limit($pdo, $route, 120, 60);
}

if ($route === '/health' && $method === 'GET') {
    json_success('Trunk Lite API v1 is running.', ['version' => '1.0.0', 'time' => date('c')]);
}

$routes = [
    // Auth
    'POST /auth/register'       => [__DIR__ . '/controllers/AuthController.php', 'AuthController', 'register'],
    'POST /auth/login'          => [__DIR__ . '/controllers/AuthController.php', 'AuthController', 'login'],
    'POST /auth/otp/send'       => [__DIR__ . '/controllers/AuthController.php', 'AuthController', 'sendOtp'],
    'POST /auth/otp/verify'     => [__DIR__ . '/controllers/AuthController.php', 'AuthController', 'verifyOtp'],
    'POST /auth/set-password'   => [__DIR__ . '/controllers/AuthController.php', 'AuthController', 'setPassword'],
    'POST /auth/refresh'        => [__DIR__ . '/controllers/AuthController.php', 'AuthController', 'refresh'],
    'GET /auth/me'              => [__DIR__ . '/controllers/AuthController.php', 'AuthController', 'me'],
    'POST /auth/logout'         => [__DIR__ . '/controllers/AuthController.php', 'AuthController', 'logout'],

    'POST /seller/auth/login'   => [__DIR__ . '/controllers/SellerAuthController.php', 'SellerAuthController', 'login'],
    'GET /seller/auth/me'       => [__DIR__ . '/controllers/SellerAuthController.php', 'SellerAuthController', 'me'],
    'POST /seller/auth/logout'  => [__DIR__ . '/controllers/SellerAuthController.php', 'SellerAuthController', 'logout'],

    'POST /admin/auth/login'    => [__DIR__ . '/controllers/AdminAuthController.php', 'AdminAuthController', 'login'],
    'GET /admin/auth/me'        => [__DIR__ . '/controllers/AdminAuthController.php', 'AdminAuthController', 'me'],
    'POST /admin/auth/logout'   => [__DIR__ . '/controllers/AdminAuthController.php', 'AdminAuthController', 'logout'],

    // Public catalog
    'GET /products'             => [__DIR__ . '/controllers/ProductController.php', 'ProductController', 'index'],
    'GET /categories'           => [__DIR__ . '/controllers/CategoryController.php', 'CategoryController', 'index'],
    'GET /campaigns'            => [__DIR__ . '/controllers/CampaignController.php', 'CampaignController', 'index'],

    // Cart, Orders, Customer, Wishlist
    'GET /cart'                 => [__DIR__ . '/controllers/CartController.php', 'CartController', 'index'],
    'POST /cart/add'            => [__DIR__ . '/controllers/CartController.php', 'CartController', 'add'],
    'PUT /cart/update'          => [__DIR__ . '/controllers/CartController.php', 'CartController', 'update'],
    'DELETE /cart/clear'        => [__DIR__ . '/controllers/CartController.php', 'CartController', 'clear'],
    'POST /orders'              => [__DIR__ . '/controllers/OrderController.php', 'OrderController', 'create'],
    'GET /orders'               => [__DIR__ . '/controllers/OrderController.php', 'OrderController', 'index'],
    'GET /orders/track'         => [__DIR__ . '/controllers/OrderController.php', 'OrderController', 'track'],
    'GET /customer/profile'          => [__DIR__ . '/controllers/CustomerController.php', 'CustomerController', 'profile'],
    'PUT /customer/profile'          => [__DIR__ . '/controllers/CustomerController.php', 'CustomerController', 'updateProfile'],
    'POST /customer/change-password' => [__DIR__ . '/controllers/CustomerController.php', 'CustomerController', 'changePassword'],
    'GET /customer/addresses'        => [__DIR__ . '/controllers/CustomerController.php', 'CustomerController', 'addresses'],
    'POST /customer/addresses'       => [__DIR__ . '/controllers/CustomerController.php', 'CustomerController', 'addAddress'],
    'GET /wishlist'             => [__DIR__ . '/controllers/WishlistController.php', 'WishlistController', 'index'],
    'POST /wishlist/add'        => [__DIR__ . '/controllers/WishlistController.php', 'WishlistController', 'add'],

    // Seller
    'GET /seller/dashboard'          => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'dashboard'],
    'GET /seller/products'           => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'products'],
    'POST /seller/products'          => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'createProduct'],
    'GET /seller/inventory'          => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'inventory'],
    'POST /seller/inventory/restock' => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'restock'],
    'GET /seller/orders'             => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'orders'],
    'GET /seller/earnings'           => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'earnings'],
    'GET /seller/settlements'        => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'settlements'],
    'GET /seller/reviews'            => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'reviews'],
    'GET /seller/profile'            => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'profile'],
    'PUT /seller/profile'            => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'updateProfile'],
    'GET /seller/notifications'      => [__DIR__ . '/controllers/SellerController.php', 'SellerController', 'notifications'],

    // Admin
    'GET /admin/dashboard'           => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'dashboard'],
    'GET /admin/sellers'             => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'sellers'],
    'GET /admin/kyc'                 => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'kycList'],
    'GET /admin/products'            => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'products'],
    'GET /admin/settlements'         => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'settlements'],
    'POST /admin/settlements'        => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'createSettlement'],
    'GET /admin/campaigns'           => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'campaigns'],
    'POST /admin/campaigns'          => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'createCampaign'],
    'GET /admin/reviews'             => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'reviews'],
    'GET /admin/customers'           => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'customers'],
    'GET /admin/categories'          => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'categories'],
    'POST /admin/categories'         => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'createCategory'],
    'GET /admin/notifications'       => [__DIR__ . '/controllers/AdminController.php', 'AdminController', 'notifications'],
];

$key = $method . ' ' . $route;
if (isset($routes[$key])) {
    [$file, $class, $action] = $routes[$key];
    require_once $file;
    $registerJsonExceptionHandler();
    (new $class($pdo))->$action();
    exit;
}

// Dynamic routes
$dispatch = static function (string $file, string $class, string $action, array $args = []) use ($pdo, $registerJsonExceptionHandler): void {
    require_once $file;
    $registerJsonExceptionHandler();
    (new $class($pdo))->$action(...$args);
    exit;
};

if (preg_match('#^/products/(\d+)/reviews$#', $route, $m)) {
    if ($method === 'GET') {
        $dispatch(__DIR__ . '/controllers/ProductController.php', 'ProductController', 'reviews', [(int)$m[1]]);
    }
    if ($method === 'POST') {
        $dispatch(__DIR__ . '/controllers/ProductController.php', 'ProductController', 'submitReview', [(int)$m[1]]);
    }
    json_error('Method not allowed.', 405);
}
if ($method === 'GET' && preg_match('#^/products/([^/]+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/ProductController.php', 'ProductController', 'show', [urldecode($m[1])]);
}
if ($method === 'GET' && preg_match('#^/categories/([^/]+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/CategoryController.php', 'CategoryController', 'show', [urldecode($m[1])]);
}
if ($method === 'GET' && preg_match('#^/campaigns/([^/]+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/CampaignController.php', 'CampaignController', 'show', [urldecode($m[1])]);
}
if ($method === 'DELETE' && preg_match('#^/cart/remove/(\d+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/CartController.php', 'CartController', 'remove', [(int)$m[1]]);
}
if ($method === 'POST' && preg_match('#^/orders/(\d+)/cancel$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/OrderController.php', 'OrderController', 'cancel', [(int)$m[1]]);
}
if ($method === 'GET' && preg_match('#^/orders/(\d+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/OrderController.php', 'OrderController', 'show', [(int)$m[1]]);
}
if (preg_match('#^/customer/addresses/(\d+)$#', $route, $m)) {
    if ($method === 'PUT') {
        $dispatch(__DIR__ . '/controllers/CustomerController.php', 'CustomerController', 'updateAddress', [(int)$m[1]]);
    }
    if ($method === 'DELETE') {
        $dispatch(__DIR__ . '/controllers/CustomerController.php', 'CustomerController', 'deleteAddress', [(int)$m[1]]);
    }
    json_error('Method not allowed.', 405);
}
if ($method === 'DELETE' && preg_match('#^/wishlist/remove/(\d+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/WishlistController.php', 'WishlistController', 'remove', [(int)$m[1]]);
}

// Seller dynamic routes
if (preg_match('#^/seller/products/(\d+)$#', $route, $m)) {
    if ($method === 'GET') {
        $dispatch(__DIR__ . '/controllers/SellerController.php', 'SellerController', 'showProduct', [(int)$m[1]]);
    }
    if ($method === 'PUT' || $method === 'POST') {
        $dispatch(__DIR__ . '/controllers/SellerController.php', 'SellerController', 'updateProduct', [(int)$m[1]]);
    }
    if ($method === 'DELETE') {
        $dispatch(__DIR__ . '/controllers/SellerController.php', 'SellerController', 'deleteProduct', [(int)$m[1]]);
    }
    json_error('Method not allowed.', 405);
}
if ($method === 'PUT' && preg_match('#^/seller/orders/(\d+)/status$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/SellerController.php', 'SellerController', 'updateOrderStatus', [(int)$m[1]]);
}
if ($method === 'GET' && preg_match('#^/seller/settlements/(\d+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/SellerController.php', 'SellerController', 'showSettlement', [(int)$m[1]]);
}
if ($method === 'POST' && preg_match('#^/seller/settlements/(\d+)/confirm$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/SellerController.php', 'SellerController', 'confirmSettlement', [(int)$m[1]]);
}
if ($method === 'POST' && preg_match('#^/seller/settlements/(\d+)/dispute$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/SellerController.php', 'SellerController', 'disputeSettlement', [(int)$m[1]]);
}
if ($method === 'POST' && preg_match('#^/seller/reviews/(\d+)/flag$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/SellerController.php', 'SellerController', 'flagReview', [(int)$m[1]]);
}
if ($method === 'POST' && preg_match('#^/seller/notifications/(\d+)/read$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/SellerController.php', 'SellerController', 'markNotificationRead', [(int)$m[1]]);
}

// Admin dynamic routes
if ($method === 'GET' && preg_match('#^/admin/sellers/(\d+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'showSeller', [(int)$m[1]]);
}
if ($method === 'PUT' && preg_match('#^/admin/sellers/(\d+)/status$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'updateSellerStatus', [(int)$m[1]]);
}
if ($method === 'PUT' && preg_match('#^/admin/kyc/(\d+)/verify$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'verifyKyc', [(int)$m[1]]);
}
if ($method === 'PUT' && preg_match('#^/admin/products/(\d+)/approve$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'approveProduct', [(int)$m[1]]);
}
if ($method === 'PUT' && preg_match('#^/admin/products/(\d+)/reject$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'rejectProduct', [(int)$m[1]]);
}
if ($method === 'GET' && preg_match('#^/admin/settlements/(\d+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'showSettlement', [(int)$m[1]]);
}
if ($method === 'PUT' && preg_match('#^/admin/settlements/(\d+)/status$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'updateSettlementStatus', [(int)$m[1]]);
}
if (preg_match('#^/admin/campaigns/(\d+)$#', $route, $m)) {
    if ($method === 'PUT' || $method === 'POST') {
        $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'updateCampaign', [(int)$m[1]]);
    }
    if ($method === 'DELETE') {
        $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'deleteCampaign', [(int)$m[1]]);
    }
    json_error('Method not allowed.', 405);
}
if ($method === 'POST' && preg_match('#^/admin/campaigns/(\d+)/deals$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'addCampaignDeal', [(int)$m[1]]);
}
if ($method === 'DELETE' && preg_match('#^/admin/campaigns/(\d+)/deals/(\d+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'removeCampaignDeal', [(int)$m[1], (int)$m[2]]);
}
if ($method === 'PUT' && preg_match('#^/admin/reviews/(\d+)/approve$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'approveReview', [(int)$m[1]]);
}
if ($method === 'PUT' && preg_match('#^/admin/reviews/(\d+)/reject$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'rejectReview', [(int)$m[1]]);
}
if ($method === 'GET' && preg_match('#^/admin/customers/(\d+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'showCustomer', [(int)$m[1]]);
}
if ($method === 'PUT' && preg_match('#^/admin/categories/(\d+)$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'updateCategory', [(int)$m[1]]);
}
if ($method === 'POST' && preg_match('#^/admin/notifications/(\d+)/read$#', $route, $m)) {
    $dispatch(__DIR__ . '/controllers/AdminController.php', 'AdminController', 'markNotificationRead', [(int)$m[1]]);
}

json_error('Route not found: ' . $method . ' ' . $route, 404);
