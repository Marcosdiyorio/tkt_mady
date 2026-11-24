<?php
/**
 * Configuración → IA: acción POST (contrato § 5.6, router de configuración).
 *
 * Se incluye desde configuracion.php ANTES del layout: este archivo no debe
 * imprimir nada. Maneja CSRF, validación, guardado en config_ia(id=1) y PRG
 * con redirect 303. La API key nunca se registra en logs ni se devuelve.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/csrf.php';
require_once dirname(__DIR__) . '/auth.php';

// Defensa en profundidad: el router ya hizo require_admin() antes de incluirnos.
require_admin();

/** PRG con 303 (el helper global redirect() usa 302). */
$iaRedirect = static function (): never {
    if (!headers_sent()) {
        header('Location: configuracion.php?tab=ia', true, 303);
    }
    exit;
};

/** Flash de error + redirect 303, sin eco de valores enviados. */
$iaFail = static function (string $mensaje) use ($iaRedirect): never {
    flash('error', $mensaje);
    $iaRedirect();
};

$metodo = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($metodo !== 'POST') {
    return; // GET: el router sigue con el render, sin salida de este archivo.
}

$accion = isset($_POST['accion']) && is_string($_POST['accion']) ? trim($_POST['accion']) : '';
if ($accion !== 'guardar') {
    return; // No es una acción de esta sección.
}

// CSRF manual para mantener el redirect 303 y la URL con ?tab=ia.
if (!csrf_verify()) {
    $iaFail('La página expiró. Volvé a intentarlo.');
}

$iaText = static function (string $campo): string {
    $valor = $_POST[$campo] ?? '';
    return is_string($valor) ? trim($valor) : '';
};

// "Otro / manual": el valor real viene de modelo_manual (funciona sin JS).
$modelo = $iaText('modelo');
if ($modelo === '__manual__' || $modelo === '') {
    $modelo = $iaText('modelo_manual');
}

$promptSistema = isset($_POST['prompt_sistema']) && is_string($_POST['prompt_sistema'])
    ? trim($_POST['prompt_sistema'])
    : '';

$temperatura = null;
$tempTexto = $iaText('temperatura');
if ($tempTexto !== '' && is_numeric($tempTexto)) {
    $tempValor = (float) $tempTexto;
    if (is_finite($tempValor) && $tempValor >= 0.0 && $tempValor <= 1.0) {
        $temperatura = $tempValor;
    }
}

$apiKey = $iaText('api_key'); // vacío = conservar la key guardada.
$borrarEnviado = $_POST['borrar_key'] ?? '';
$borrarKey = is_scalar($borrarEnviado)
    && filter_var($borrarEnviado, FILTER_VALIDATE_BOOL);

$longitud = static function (string $valor): int {
    return function_exists('mb_strlen') ? mb_strlen($valor, 'UTF-8') : strlen($valor);
};

if ($modelo === '' || $longitud($modelo) > 100) {
    $iaFail('El modelo es obligatorio y no puede superar los 100 caracteres.');
}
if ($promptSistema === '') {
    $iaFail('El prompt del sistema no puede estar vacío.');
}
if ($temperatura === null) {
    $iaFail('La temperatura debe ser un número entre 0.00 y 1.00.');
}
if (!$borrarKey && $apiKey !== '' && $longitud($apiKey) > 255) {
    $iaFail('La API key es demasiado larga.');
}

$temperaturaDb = number_format($temperatura, 2, '.', '');

try {
    $existe = db()->prepare('SELECT 1 FROM config_ia WHERE id = 1 LIMIT 1');
    $existe->execute();

    if ($existe->fetchColumn() === false) {
        $clave = ($borrarKey || $apiKey === '') ? null : $apiKey;
        $insert = db()->prepare(
            'INSERT INTO config_ia (id, api_key, modelo, prompt_sistema, temperatura) VALUES (1, ?, ?, ?, ?)'
        );
        $insert->execute([$clave, $modelo, $promptSistema, $temperaturaDb]);
    } else {
        $params = [$modelo, $promptSistema, $temperaturaDb];
        if ($borrarKey) {
            // Borrar tiene prioridad explícita sobre un valor tipeado.
            $sql = 'UPDATE config_ia SET api_key = NULL, modelo = ?, prompt_sistema = ?, temperatura = ? WHERE id = 1';
        } elseif ($apiKey !== '') {
            $sql = 'UPDATE config_ia SET api_key = ?, modelo = ?, prompt_sistema = ?, temperatura = ? WHERE id = 1';
            array_unshift($params, $apiKey);
        } else {
            $sql = 'UPDATE config_ia SET modelo = ?, prompt_sistema = ?, temperatura = ? WHERE id = 1';
        }
        $update = db()->prepare($sql);
        $update->execute($params);
    }
} catch (Throwable) {
    // No se registra el mensaje original: podría contener datos sensibles.
    $iaFail('No se pudo guardar la configuración de IA. Intentá nuevamente.');
}

flash('ok', 'Configuración de IA guardada correctamente.');
$iaRedirect();
