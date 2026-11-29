<?php
/**
 * tkt Mady — test de la integración Groq (WP-31).
 * Uso: docker compose exec -T web php tests/groq_test.php
 *
 * No usa API key real ni llama a la API: modo fake + caché de modelos.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/groq.php';

$GLOBALS['gt_pass'] = 0;
$GLOBALS['gt_fail'] = 0;

function gt_check(string $label, bool $ok, string $detail = ''): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    $GLOBALS['gt_pass'] += $ok ? 1 : 0;
    $GLOBALS['gt_fail'] += $ok ? 0 : 1;
}

$catalogos = get_catalogos();
$ids = static function (string $tabla): array {
    return array_map(
        static fn(array $row): int => (int) $row['id'],
        get_catalogo($tabla)
    );
};
$idsCategorias = $ids('categorias');
$idsSubtipos = $ids('subtipos');
$idsProveedores = $ids('proveedores');
$idsCanales = $ids('canales');
$idsPrioridades = $ids('prioridades');

$textoPrueba = 'Llamó un contacto de Empresa 01, necesita un tóner urgente para mañana';

// 1) Modo fake: sugerencia válida, sin llamar a Groq.
try {
    $resultado = groq_suggest(1, $textoPrueba, true);
    $s = $resultado['sugerencia'];
    $json = json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    gt_check('fake: resultado con sugerencia y meta',
        isset($resultado['sugerencia'], $resultado['meta']) && is_array($resultado['sugerencia']));
    gt_check('fake: categoria_id existente', in_array($s['categoria_id'], $idsCategorias, true), (string) $s['categoria_id']);
    gt_check('fake: subtipo_id existente o NULL',
        $s['subtipo_id'] === null || in_array($s['subtipo_id'], $idsSubtipos, true));
    gt_check('fake: proveedor_id existente o NULL',
        $s['proveedor_id'] === null || in_array($s['proveedor_id'], $idsProveedores, true));
    gt_check('fake: canal_id existente', in_array($s['canal_id'], $idsCanales, true), (string) $s['canal_id']);
    gt_check('fake: prioridad_id existente', in_array($s['prioridad_id'], $idsPrioridades, true), (string) $s['prioridad_id']);
    gt_check('fake: título contiene Empresa 01', str_contains((string) $s['titulo'], 'Empresa 01'), (string) $s['titulo']);
    gt_check('fake: título sin literal "Cliente"', !preg_match('/\bcliente\b/iu', (string) $s['titulo']));
    gt_check('fake: título máx 150', mb_strlen((string) $s['titulo'], 'UTF-8') <= 150);
    gt_check('fake: confianza válida', in_array($s['confianza'], ['Alta', 'Media', 'Baja'], true), (string) $s['confianza']);
    gt_check('fake: detalle no vacío', trim((string) $s['detalle']) !== '');
    gt_check('fake: razón máx 255', mb_strlen((string) $s['razon'], 'UTF-8') <= 255);
    gt_check('fake: claves exactas del contrato',
        count($s) === 14
        && array_keys($s) === [
            'titulo', 'detalle', 'categoria_id', 'categoria', 'subtipo_id', 'subtipo',
            'prioridad_id', 'prioridad', 'canal_id', 'canal', 'proveedor_id', 'proveedor',
            'confianza', 'razon',
        ]);
    gt_check('fake: sin key, prompt ni raw',
        is_string($json)
        && !str_contains($json, 'api_key')
        && !str_contains($json, 'prompt_sistema')
        && !str_contains($json, 'choices')
        && !str_contains($json, '_texto_original'));
    gt_check('fake: meta.latencia_ms entero', isset($resultado['meta']['latencia_ms'])
        && is_int($resultado['meta']['latencia_ms']));
    gt_check('fake: meta.tokens con ambas claves',
        isset($resultado['meta']['tokens'])
        && array_key_exists('prompt', $resultado['meta']['tokens'])
        && array_key_exists('completion', $resultado['meta']['tokens']));

    $dos = groq_suggest(1, $textoPrueba, true);
    gt_check('fake: determinístico', $dos['sugerencia'] === $s);
} catch (Throwable $e) {
    gt_check('fake: groq_suggest no lanzó', false, get_class($e) . ': ' . $e->getMessage());
}

// 2) Validación con nombres inválidos: fallbacks del contrato.
$invalido = [
    'titulo' => '',
    'detalle' => '',
    'categoria' => 'CategoriaQueNoExiste',
    'subtipo' => 'SubtipoQueNoExiste',
    'prioridad' => 'PrioridadQueNoExiste',
    'canal' => 'CanalQueNoExiste',
    'proveedor' => 'ProveedorQueNoExiste',
    'confianza' => 'Quizas',
    'razon' => '',
];
try {
    $v = groq_validate_suggestion($invalido, 'Empresa 01', $catalogos);
    gt_check('fallback: categoría Soporte',
        $v['categoria'] === 'Soporte' && $v['categoria_id'] === catalog_id_by_name('categorias', 'Soporte'));
    gt_check('fallback: prioridad Normal',
        $v['prioridad'] === 'Normal' && $v['prioridad_id'] === catalog_id_by_name('prioridades', 'Normal'));
    gt_check('fallback: canal Web',
        $v['canal'] === 'Web' && $v['canal_id'] === catalog_id_by_name('canales', 'Web'));
    gt_check('fallback: subtipo NULL', $v['subtipo_id'] === null && $v['subtipo'] === null);
    gt_check('fallback: proveedor NULL', $v['proveedor_id'] === null && $v['proveedor'] === null);
    gt_check('fallback: confianza Media', $v['confianza'] === 'Media');
    gt_check('fallback: título Ticket — Empresa 01', $v['titulo'] === 'Ticket — Empresa 01', (string) $v['titulo']);
    gt_check('fallback: detalle vacío (sin texto original)', $v['detalle'] === '');
    gt_check('fallback: razón no vacía', trim((string) $v['razon']) !== '');
} catch (Throwable $e) {
    gt_check('fallback: groq_validate_suggestion no lanzó', false, get_class($e) . ': ' . $e->getMessage());
}

// 3) Validación con nombres válidos (incluye case-insensitive): IDs correctos.
$valido = [
    'titulo' => 'Enviar tóner — Cliente',
    'detalle' => 'Se coordina el envío del tóner solicitado.',
    'categoria' => 'logística',
    'subtipo' => 'envío / retiro / mensajería',
    'prioridad' => 'alta',
    'canal' => 'whatsapp',
    'proveedor' => 'proveedor 02',
    'confianza' => 'alta',
    'razon' => 'Coincidencia con catálogos',
];
try {
    $v = groq_validate_suggestion($valido, 'Empresa 01', $catalogos);
    gt_check('válido: categoría Logística (id 1)', $v['categoria'] === 'Logística' && $v['categoria_id'] === 1);
    gt_check('válido: subtipo Envío / Retiro / Mensajería (id 1)',
        $v['subtipo'] === 'Envío / Retiro / Mensajería' && $v['subtipo_id'] === 1);
    gt_check('válido: prioridad Alta (id 3)', $v['prioridad'] === 'Alta' && $v['prioridad_id'] === 3);
    gt_check('válido: canal WhatsApp (id 3)', $v['canal'] === 'WhatsApp' && $v['canal_id'] === 3);
    gt_check('válido: proveedor Proveedor 02 (id 2)', $v['proveedor'] === 'Proveedor 02' && $v['proveedor_id'] === 2);
    gt_check('válido: confianza Alta', $v['confianza'] === 'Alta');
    gt_check('válido: título con nombre de ejemplo', $v['titulo'] === 'Enviar tóner — Empresa 01', (string) $v['titulo']);
    gt_check('válido: detalle original', $v['detalle'] === 'Se coordina el envío del tóner solicitado.');

    $otraCategoria = groq_validate_suggestion(
        ['categoria' => 'Soporte', 'subtipo' => 'Envío / Retiro / Mensajería'],
        'Empresa 01',
        $catalogos
    );
    gt_check('válido: subtipo de otra categoría => NULL',
        $otraCategoria['subtipo_id'] === null && $otraCategoria['subtipo'] === null);
} catch (Throwable $e) {
    gt_check('válido: groq_validate_suggestion no lanzó', false, get_class($e) . ': ' . $e->getMessage());
}

// 4) Caché de modelos: se sirve sin consultar la API (no hay key).
$cachePath = dirname(__DIR__) . '/storage/cache/groq_models.json';
$backup = is_file($cachePath) ? @file_get_contents($cachePath) : null;
$fetched = gmdate('Y-m-d\TH:i:s\Z');
$payloadCache = [
    'fetched_at' => $fetched,
    'modelos' => [['id' => 'modelo-de-prueba'], ['id' => 'otro-modelo']],
];
try {
    if (@file_put_contents($cachePath, json_encode($payloadCache, JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
        gt_check('cache: archivo de prueba escrito', false, $cachePath);
    } else {
        gt_check('cache: archivo de prueba escrito', true);
        $r = groq_models_fetch(null, false);
        gt_check('cache: cached=true', ($r['cached'] ?? false) === true);
        gt_check('cache: fetched_at', ($r['fetched_at'] ?? null) === $fetched);
        gt_check('cache: modelos ordenados y sin stale',
            count($r['modelos'] ?? []) === 2
            && ($r['modelos'][0]['id'] ?? null) === 'modelo-de-prueba'
            && ($r['modelos'][1]['id'] ?? null) === 'otro-modelo'
            && empty($r['stale']));
    }
} catch (Throwable $e) {
    gt_check('cache: groq_models_fetch no lanzó (no debe llamar a la API)', false,
        get_class($e) . ': ' . $e->getMessage());
} finally {
    if ($backup === null) {
        if (is_file($cachePath)) {
            @unlink($cachePath);
        }
    } else {
        @file_put_contents($cachePath, $backup, LOCK_EX);
    }
    gt_check('cache: archivo limpiado/restaurado', $backup !== null || !is_file($cachePath));
}

// 5) Sin key y sin fake: groq_not_configured (503). Se omite si hay key real para no llamar a la API.
$hayKey = false;
try {
    $hayKey = trim((string) groq_config()['api_key']) !== '';
} catch (GroqException $e) {
    $hayKey = false;
}
if ($hayKey) {
    echo "SKIP sin key: hay una key configurada en la DB; se omite para no llamar a Groq.\n";
} else {
    try {
        groq_suggest(1, $textoPrueba, false);
        gt_check('sin key: lanza groq_not_configured', false, 'no lanzó excepción');
    } catch (GroqException $e) {
        gt_check('sin key: groq_not_configured',
            $e->errorCode === 'groq_not_configured' && $e->httpStatus === 503,
            $e->errorCode . '/' . $e->httpStatus);
    } catch (Throwable $e) {
        gt_check('sin key: groq_not_configured', false, get_class($e) . ': ' . $e->getMessage());
    }
}

// 6) Cliente inválido: error de validación 422 (ni siquiera en fake).
try {
    groq_suggest(999999, $textoPrueba, true);
    gt_check('cliente inválido: lanza validation', false, 'no lanzó excepción');
} catch (GroqException $e) {
    gt_check('cliente inválido: validation 422',
        $e->errorCode === 'validation' && $e->httpStatus === 422,
        $e->errorCode . '/' . $e->httpStatus);
} catch (Throwable $e) {
    gt_check('cliente inválido: validation 422', false, get_class($e) . ': ' . $e->getMessage());
}

$total = $GLOBALS['gt_pass'] + $GLOBALS['gt_fail'];
printf("\nWP-31: %d/%d checks OK (%d fallos)\n", $GLOBALS['gt_pass'], $total, $GLOBALS['gt_fail']);
exit($GLOBALS['gt_fail'] === 0 ? 0 : 1);
