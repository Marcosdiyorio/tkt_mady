<?php
/**
 * Protección CSRF: token de 32 bytes en sesión, campo _csrf o header
 * X-CSRF-Token, comparación con hash_equals y rotación al login.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/response.php';

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        session_start_safe();

        $token = $_SESSION['_csrf_token'] ?? null;
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION['_csrf_token'] = $token;
        }

        return $token;
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('csrf_verify')) {
    function csrf_verify(?string $token = null): bool
    {
        if ($token === null) {
            if (isset($_POST['_csrf']) && is_string($_POST['_csrf'])) {
                $token = $_POST['_csrf'];
            } else {
                $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
                $token = is_string($header) && $header !== '' ? $header : null;
            }
        }

        if ($token === null || $token === '') {
            return false;
        }

        return hash_equals(csrf_token(), $token);
    }
}

if (!function_exists('csrf_require')) {
    /** Verifica el token o termina el request con 422 (JSON en API, redirect en HTML). */
    function csrf_require(): void
    {
        if (csrf_verify()) {
            return;
        }

        if (is_api_request()) {
            json_error('csrf_invalid', 'Token CSRF inválido o expirado.', 422);
        }

        http_response_code(422);
        flash('error', 'La página expiró. Volvé a intentarlo.');
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        redirect($script !== '' ? $script : 'index.php');
    }
}
