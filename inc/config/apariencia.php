<?php
/**
 * Configuración → Apariencia: acción POST (contrato § 14.2.3).
 *
 * Se incluye desde configuracion.php ANTES del layout: este archivo no imprime
 * nada. Valida CSRF y la whitelist, guarda en config_apariencia(id=1) mediante
 * inc/apariencia.php y responde PRG con 303 a ?tab=apariencia.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/csrf.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/apariencia.php';

// Defensa en profundidad: el router ya hizo require_admin() antes de incluirnos.
require_admin();

/** PRG con 303 (el helper global redirect() usa 302). */
$aparienciaRedirect = static function (): never {
    if (!headers_sent()) {
        header('Location: configuracion.php?tab=apariencia', true, 303);
    }
    exit;
};

/** Flash de error + redirect 303, sin eco de valores enviados. */
$aparienciaFail = static function (string $mensaje) use ($aparienciaRedirect): never {
    flash('error', $mensaje);
    $aparienciaRedirect();
};

$metodo = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($metodo !== 'POST') {
    return; // GET: el router sigue con el render, sin salida de este archivo.
}

$accion = isset($_POST['accion']) && is_string($_POST['accion']) ? trim($_POST['accion']) : '';
if ($accion !== 'guardar') {
    return; // No es una acción de esta sección.
}

if (!csrf_verify()) {
    $aparienciaFail('La página expiró. Volvé a intentarlo.');
}

$paleta = isset($_POST['paleta']) && is_string($_POST['paleta']) ? $_POST['paleta'] : '';
if (!apariencia_valid($paleta)) {
    $aparienciaFail('Elegí una paleta válida: Verde, Azul, Sepia o Mady.');
}

if (!apariencia_save($paleta)) {
    $aparienciaFail('No se pudo guardar la apariencia. Intentá nuevamente.');
}

flash('ok', 'Apariencia guardada correctamente.');
$aparienciaRedirect();
