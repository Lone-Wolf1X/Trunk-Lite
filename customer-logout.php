<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';

unset($_SESSION['customer_id'], $_SESSION['customer_name'], $_SESSION['customer_email']);
flash('success', 'You have been logged out.');
redirect('customer-login.php');
