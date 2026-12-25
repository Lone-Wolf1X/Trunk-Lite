<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';

unset($_SESSION['customer_id'], $_SESSION['customer_name'], $_SESSION['customer_email'], $_SESSION['guest_customer_id']);
if (isset($_COOKIE['trunk_guest_id'])) {
    setcookie('trunk_guest_id', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
flash('success', 'You have been logged out.');
redirect('customer-login.php');
