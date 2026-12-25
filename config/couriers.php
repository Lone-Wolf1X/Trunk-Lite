<?php
declare(strict_types=1);

return [
    'nepal_post' => [
        'name'                  => 'Nepal Post',
        'slug'                  => 'nepal_post',
        'tracking_url_template' => 'https://track.nepalpost.gov.np/?tracking={tracking_number}',
        'api_enabled'           => false,
        'api_provider'          => 'nepal_post',
    ],
    'aramex' => [
        'name'                  => 'Aramex',
        'slug'                  => 'aramex',
        'tracking_url_template' => 'https://www.aramex.com/track/results?ShipmentNumber={tracking_number}',
        'api_enabled'           => false,
        'api_provider'          => 'aramex',
    ],
    'dhl' => [
        'name'                  => 'DHL Express',
        'slug'                  => 'dhl',
        'tracking_url_template' => 'https://www.dhl.com/en/express/tracking.html?AWB={tracking_number}',
        'api_enabled'           => false,
        'api_provider'          => 'dhl',
    ],
    'fedex' => [
        'name'                  => 'FedEx',
        'slug'                  => 'fedex',
        'tracking_url_template' => 'https://www.fedex.com/fedextrack/?trknbr={tracking_number}',
        'api_enabled'           => false,
        'api_provider'          => 'fedex',
    ],
    'pathao' => [
        'name'                  => 'Pathao Parcel',
        'slug'                  => 'pathao',
        'tracking_url_template' => 'https://parcel.pathao.com/track?consignment_id={tracking_number}',
        'api_enabled'           => false,
        'api_provider'          => 'pathao',
    ],
    'daraz' => [
        'name'                  => 'Daraz Express (DEX)',
        'slug'                  => 'daraz',
        'tracking_url_template' => 'https://tracker.daraz.com.np/?tracking_number={tracking_number}',
        'api_enabled'           => false,
        'api_provider'          => 'daraz',
    ],
    'other' => [
        'name'                  => 'Other Courier',
        'slug'                  => 'other',
        'tracking_url_template' => '',
        'api_enabled'           => false,
        'api_provider'          => 'other',
    ],
];
