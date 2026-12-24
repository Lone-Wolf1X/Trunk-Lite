<?php
declare(strict_types=1);

/**
 * Reuse core PDO database connection for API v1.
 */
require_once dirname(__DIR__, 3) . '/config/db.php';

function api_db(): PDO
{
    return db();
}
