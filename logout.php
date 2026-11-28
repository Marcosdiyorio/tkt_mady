<?php
/**
 * Cierre de sesión (WP-20). Solo POST con CSRF; GET no cierra la sesión.
 */
declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';

/** Redirect 303 (el helper global redirect() usa 302). */
$redirect303 = static function (string $url): never {
    $url = str_replace(["\r", "\n"], '', $url);
    if (!headers_sent()) {
        header('Location: ' . $url, true, 303);
    }
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow, noarchive">'
        . '<title>Método no permitido · tkt Mady</title></head><body>'
        . '<main><h1>Método no permitido</h1>'
        . '<p>Para cerrar sesión se requiere una solicitud POST.</p>'
        . '<p><a href="index.php">Volver al inicio</a></p></main></body></html>';
    exit;
}

if (!csrf_verify()) {
    flash('error', 'La página expiró. Volvé a intentarlo.');
    $redirect303('index.php');
}

logout_user();
$redirect303('index.php?logout=1');
