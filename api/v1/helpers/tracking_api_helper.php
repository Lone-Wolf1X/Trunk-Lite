<?php
declare(strict_types=1);

/**
 * Placeholder courier API integration helper.
 * Extend per provider when live courier API credentials are configured.
 */
function call_courier_api(string $provider, string $trackingCode): array
{
    return [
        'ok'            => false,
        'provider'      => $provider,
        'tracking_code' => $trackingCode,
        'message'       => 'Courier API integration is not configured yet for ' . $provider . '.',
        'events'        => [],
    ];
}
