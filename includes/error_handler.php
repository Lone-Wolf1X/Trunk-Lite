<?php
declare(strict_types=1);

/**
 * Global error & exception handler.
 * Logs errors to logs/app.log and hides raw traces in production.
 */
if (!function_exists('register_error_handler')) {
    function register_error_handler(): void {
        static $registered = false;
        if ($registered) {
            return;
        }
        $registered = true;

        $isProd = (getenv('APP_ENV') === 'production');
        ini_set('display_errors', $isProd ? '0' : '1');
        ini_set('log_errors', '1');

        $logDir = dirname(__DIR__) . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }
        $logFile = $logDir . '/app.log';
        ini_set('error_log', $logFile);

        set_error_handler(static function (int $severity, string $message, string $file, int $line) use ($logFile): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            $entry = sprintf(
                "[%s] PHP Error (%d): %s in %s:%d\n",
                date('Y-m-d H:i:s'),
                $severity,
                $message,
                $file,
                $line
            );
            @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
            return false; // Let standard PHP handler proceed according to display_errors
        });

        set_exception_handler(static function (Throwable $e) use ($logFile, $isProd): void {
            $entry = sprintf(
                "[%s] Uncaught %s: %s in %s:%d\n%s\n",
                date('Y-m-d H:i:s'),
                get_class($e),
                $e->getMessage(),
                $e->getFile(),
                $e->getLine(),
                $e->getTraceAsString()
            );
            @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);

            if (!headers_sent()) {
                http_response_code(500);
            }
            if ($isProd) {
                echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Something went wrong</title></head><body style="font-family:system-ui,sans-serif;padding:40px;text-align:center;"><h1>Something went wrong</h1><p>We are looking into the issue. Please try again shortly.</p></body></html>';
            } else {
                echo '<pre>' . htmlspecialchars($entry, ENT_QUOTES, 'UTF-8') . '</pre>';
            }
            exit(1);
        });
    }
}

register_error_handler();
