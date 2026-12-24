<?php
declare(strict_types=1);

function get_json_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST ?: [];
    }
    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        json_error('Invalid JSON payload.', 400);
    }
    return $decoded;
}

function validate_request(array $data, array $required): array
{
    $errors = [];
    foreach ($required as $field) {
        if (!isset($data[$field]) || (is_string($data[$field]) && trim($data[$field]) === '')) {
            $errors[$field] = "{$field} is required.";
        }
    }
    return $errors;
}
