<?php
declare(strict_types=1);

function api_auth_middleware(?string $role = null): array
{
    return require_api_auth($role);
}
