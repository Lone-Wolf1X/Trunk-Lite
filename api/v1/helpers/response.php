<?php
declare(strict_types=1);

function json_response(array $data, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_success(string $message, array $data = [], int $status = 200): void
{
    json_response([
        'ok'      => true,
        'message' => $message,
        'data'    => $data,
    ], $status);
}

function json_error(string $message, int $status = 400, array $errors = []): void
{
    $payload = [
        'ok'      => false,
        'message' => $message,
    ];
    if ($errors !== []) {
        $payload['errors'] = $errors;
    }
    json_response($payload, $status);
}
