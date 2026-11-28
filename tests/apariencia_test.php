<?php
/**
 * tkt Mady — test puntual de apariencia v4 (WP-92).
 * Uso: docker compose exec -T web php tests/apariencia_test.php
 *
 * Solo lectura + una transacción que SIEMPRE se hace ROLLBACK: no deja la
 * paleta cambiada ni filas nuevas. Contrato: docs/contratos.md § 14.2.2.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/apariencia.php';
require_once __DIR__ . '/../inc/db.php';

$apPass = 0;
$apFail = 0;

/** Imprime una verificación y lleva el conteo. */
function ap_check(string $label, bool $ok, string $detail = ''): void
{
    global $apPass, $apFail;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    if ($ok) {
        $apPass++;
    } else {
        $apFail++;
    }
}

// --- 1. Catálogo de paletas y muestras --------------------------------------
$paletas = apariencia_palettes();
$claves = array_keys($paletas);
sort($claves);
ap_check('cuatro paletas', count($paletas) === 4, 'cantidad=' . count($paletas));
ap_check('claves exactas', $claves === ['azul', 'mady', 'sepia', 'verde'],
    'claves=' . implode(', ', $claves));

$estructuraOk = true;
foreach ($paletas as $clave => $paleta) {
    $esquema = array_keys($paleta);
    sort($esquema);
    $muestrasOk = isset($paleta['swatches']) && is_array($paleta['swatches'])
        && count($paleta['swatches']) === 5;
    if ($esquema !== ['description', 'label', 'swatches'] || !$muestrasOk
        || !is_string($paleta['label'] ?? null) || ($paleta['label'] ?? '') === ''
        || !is_string($paleta['description'] ?? null) || ($paleta['description'] ?? '') === '') {
        $estructuraOk = false;
        break;
    }
    foreach ($paleta['swatches'] as $color) {
        if (!is_string($color) || preg_match('/^#[0-9A-F]{6}$/', $color) !== 1) {
            $estructuraOk = false;
            break 2;
        }
    }
}
ap_check('label, descripción y 5 swatches hexadecimales por paleta', $estructuraOk);

// --- 2. Whitelist ------------------------------------------------------------
foreach (['verde', 'azul', 'sepia', 'mady'] as $valida) {
    ap_check('apariencia_valid acepta ' . $valida, apariencia_valid($valida) === true);
}
foreach (['otra', '', 'Verde'] as $invalida) {
    ap_check('apariencia_valid rechaza ' . ($invalida === '' ? '(vacío)' : $invalida),
        apariencia_valid($invalida) === false);
}
ap_check('apariencia_save rechaza inválida sin tocar la DB',
    apariencia_save('otra') === false);

// --- 3. Paleta actual --------------------------------------------------------
apariencia_reset_cache();
$actual = apariencia_current();
ap_check('apariencia_current devuelve una paleta válida', apariencia_valid($actual),
    'valor=' . $actual);

$pdo = db();
$paletaDb = static fn (): string => (string) $pdo->query(
    'SELECT paleta FROM config_apariencia WHERE id = 1'
)->fetchColumn();
$antes = $paletaDb();
ap_check('config_apariencia tiene la fila id=1', $antes !== '', 'paleta=' . $antes);
ap_check('current coincide con la DB', $actual === $antes, 'current=' . $actual . ' db=' . $antes);

// --- 4. Guardado dentro de una transacción, siempre revertida ----------------
apariencia_reset_cache();
$pdo->beginTransaction();
try {
    ap_check('apariencia_save(azul) devuelve true', apariencia_save('azul') === true);
    apariencia_reset_cache();
    ap_check('apariencia_current es azul dentro de la transacción',
        apariencia_current() === 'azul', 'valor=' . apariencia_current());
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    apariencia_reset_cache();
}
ap_check('sin escritura persistente tras ROLLBACK', $paletaDb() === $antes,
    'antes=' . $antes . ' después=' . $paletaDb());
ap_check('cache limpio tras ROLLBACK', apariencia_current() === $antes);

// --- 5. Marca server-side ----------------------------------------------------
ap_check("apariencia_mark('mady') usa mark-mady.svg",
    str_ends_with(apariencia_mark('mady'), 'mark-mady.svg'));
ap_check("apariencia_mark('verde') usa mark.svg",
    str_ends_with(apariencia_mark('verde'), 'mark.svg'));

$total = $apPass + $apFail;
printf('Resumen: %d/%d verificaciones OK' . PHP_EOL, $apPass, $total);
exit($apFail === 0 ? 0 : 1);
