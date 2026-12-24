<?php
declare(strict_types=1);

$local = __DIR__ . '/mail.local.php';
if (is_file($local)) {
    return require $local;
}

return [
    'host' => getenv('SMTP_HOST') ?: 'smtp.gmail.com',
    'port' => (int) (getenv('SMTP_PORT') ?: 587),
    'secure' => 'tls',
    'username' => getenv('SMTP_USER') ?: '',
    'password' => getenv('SMTP_PASS') ?: '',
    'from_email' => getenv('SMTP_FROM') ?: '',
    'from_name' => 'TRUNK Store',
];
