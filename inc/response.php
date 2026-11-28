<?php
/**
 * Respuestas JSON de la API. Formato de error común del contrato § 4.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

if (!function_exists('json_response')) {
    function json_response(array $data, int $status = 200): never
    {
        // El lock de sesión no puede quedar abierto mientras se envía la
        // respuesta: otra pestaña quedaría esperando. Los datos ya están en
        // memoria y json_response() no vuelve a escribir en $_SESSION.
        if (function_exists('session_release')) {
            session_release();
        }
        // Mismos headers anti-caché que session_start_safe(), sin duplicar.
        if (function_exists('send_no_store_headers')) {
            send_no_store_headers();
        } elseif (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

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
