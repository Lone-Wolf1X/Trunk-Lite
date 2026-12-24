<?php
declare(strict_types=1);

/**
 * Copy to jwt.php and set a strong random secret in production.
 */
return [
    'secret'         => getenv('JWT_SECRET') ?: 'CHANGE_ME_TO_A_32_CHAR_RANDOM_SECRET',
    'algorithm'      => 'HS256',
    'issuer'         => 'trunk-lite-api',
    'expiry_customer'=> 60 * 60 * 24 * 7,
    'expiry_seller'  => 60 * 60 * 24 * 30,
    'expiry_admin'   => 60 * 60 * 24 * 30,
    'refresh_expiry' => 60 * 60 * 24 * 30,
];
