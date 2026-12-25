<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$filter = (string) ($_GET['filter'] ?? '');
$hash = ($filter === 'pending' || $filter === 'kyc_pending') ? '#pending' : '#all';
redirect('seller-hub.php' . $hash);
