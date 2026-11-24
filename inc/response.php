<?php
/**
 * Respuestas JSON de la API. Formato de error común del contrato § 4.
 */

declare(strict_types=1);

if (!function_exists('json_response')) {
    function json_response(array $data, int $status = 200): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }

        echo json_encode(
            $data,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }
}

if (!function_exists('json_error')) {
    function json_error(string $code, string $message, int $status = 422, array $fields = []): never
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }

        json_response(['ok' => false, 'error' => $error], $status);
    }
}
