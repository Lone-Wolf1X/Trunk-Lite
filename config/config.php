<?php
declare(strict_types=1);

return [
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('DB_PORT') ?: 3306),
        'name' => getenv('DB_NAME') ?: 'trunk_lite',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: '',
    ],
    'app' => [
        'name' => 'TRUNK',
        'tagline' => 'Curated Gift Hampers & Essentials',
        'company' => 'Next Gen Innovations Private Limited',
        'address' => 'Mahalaxmi-5, Lalitpur, Nepal',
        'timezone' => 'Asia/Kathmandu',
        'secret' => getenv('TRUNK_SECRET') ?: 'trk_8f4c2a9e1b7d6035a9c4e2f18d7b3a6c5e0f9d2a',
    ],
];
