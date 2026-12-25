<?php
declare(strict_types=1);

$local = __DIR__ . '/mail.local.php';
if (is_file($local)) {
    return require $local;
}

return [
    // Recommended transactional SMTP: Brevo (smtp-relay.brevo.com), ZeptoMail (smtp.zeptomail.com), or Amazon SES
    'host'       => getenv('SMTP_HOST') ?: 'smtp-relay.brevo.com',
    'port'       => (int) (getenv('SMTP_PORT') ?: 587),
    'secure'     => getenv('SMTP_SECURE') ?: 'tls',
    'username'   => getenv('SMTP_USER') ?: '',
    'password'   => getenv('SMTP_PASS') ?: '',
    'from_email' => getenv('SMTP_FROM') ?: 'no-reply@nextgeninnovations.com.np',
    'from_name'  => getenv('SMTP_FROM_NAME') ?: 'TRUNK Store',
    'reply_to'   => getenv('SMTP_REPLY_TO') ?: 'support@nextgeninnovations.com.np',
];
