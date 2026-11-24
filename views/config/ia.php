<?php
/**
 * Configuración → IA: render de la sección (contrato § 5.6).
 *
 * La key guardada se muestra SIEMPRE enmascarada; el campo de reemplazo queda
 * vacío y el valor tipeado nunca se reenvía al HTML. La librería Groq se usa
 * sólo para leer la configuración y el cache de modelos (sin llamadas HTTP).
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/inc/groq.php';

$pageJs[] = 'assets/js/config-ia.js';

$cfg = null;
try {
    $cfg = groq_config();
} catch (GroqException) {
    $cfg = [
        'api_key' => '',
        'modelo' => 'openai/gpt-oss-20b',
        'prompt_sistema' => '',
        'temperatura' => 0.20,
    ];
}

$modeloActual = (string) ($cfg['modelo'] ?? 'openai/gpt-oss-20b');
$promptActual = (string) ($cfg['prompt_sistema'] ?? '');
$temperaturaActual = (float) ($cfg['temperatura'] ?? 0.20);
$keyGuardada = (string) ($cfg['api_key'] ?? '');

// Enmascaramiento: últimos 4 caracteres como máximo; keys muy cortas => sólo puntos.
$keyEnmascarada = '';
if ($keyGuardada !== '') {
    $keyEnmascarada = strlen($keyGuardada) > 4
        ? '••••' . substr($keyGuardada, -4)
        : '••••';
}

$cache = groq_models_read_cache();
$modelosCache = [];
$fetchedAt = null;
if (is_array($cache)) {
    foreach (($cache['modelos'] ?? []) as $item) {
        $id = is_array($item) ? trim((string) ($item['id'] ?? '')) : trim((string) $item);
        if ($id !== '') {
            $modelosCache[$id] = $id;
        }
    }
    if (isset($cache['fetched_at']) && is_string($cache['fetched_at'])) {
        $fetchedAt = $cache['fetched_at'];
    }
}

// El modelo guardado queda visible aunque no esté en el cache (contrato § 6).
if ($modeloActual !== '') {
    $modelosCache[$modeloActual] = $modeloActual;
}
$opcionesModelo = array_values($modelosCache);
sort($opcionesModelo, SORT_STRING);

$cacheLegible = null;
if (is_string($fetchedAt) && $fetchedAt !== '') {
    $marca = strtotime($fetchedAt);
    if ($marca !== false) {
        $cacheLegible = date('d/m/Y H:i', $marca);
    }
}
?>
<div class="ia-config">
  <form method="post" action="configuracion.php?tab=ia" id="config-ia-form" class="ia-form">
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" id="ia-modelo-guardado" value="<?= e($modeloActual) ?>">

    <div class="config-grid">
      <section class="config-section" aria-labelledby="ia-titulo-conexion">
        <h2 id="ia-titulo-conexion">Conexión y modelo</h2>
        <p class="lead">Credenciales y modelo usados por la carga rápida asistida.</p>

        <?php if ($keyEnmascarada !== ''): ?>
        <div class="key-row">
          <span class="config-note">Key guardada:</span>
          <span class="key-mask" title="API key enmascarada"><?= e($keyEnmascarada) ?></span>
        </div>
        <?php else: ?>
        <p class="config-note">No hay API key guardada.</p>
        <?php endif; ?>

        <div class="field">
          <label for="ia-api-key">API key</label>
          <input type="password" id="ia-api-key" name="api_key" autocomplete="off"
                 spellcheck="false" placeholder="Dejar vacío para conservar la actual">
          <span class="help">Si ya hay una key guardada, dejá este campo vacío para conservarla.</span>
        </div>

        <div class="field">
          <label for="ia-modelo">Modelo</label>
          <div class="model-row">
            <select id="ia-modelo" name="modelo" aria-describedby="ia-models-status">
              <?php foreach ($opcionesModelo as $opcion): ?>
              <option value="<?= e($opcion) ?>"<?= $opcion === $modeloActual ? ' selected' : '' ?>><?= e($opcion) ?></option>
              <?php endforeach; ?>
              <option value="__manual__">Otro / manual</option>
            </select>
            <button type="button" class="btn" id="ia-refresh-models"
                    title="Consultar los modelos disponibles en Groq">Actualizar modelos</button>
          </div>

          <div class="field" id="ia-modelo-manual-wrap" hidden>
            <label for="ia-modelo-manual">Modelo (manual)</label>
            <input type="text" id="ia-modelo-manual" name="modelo_manual" maxlength="100"
                   autocomplete="off" spellcheck="false"
                   placeholder="proveedor/nombre-del-modelo">
            <span class="help">Se guardará este valor cuando elijas “Otro / manual”.</span>
          </div>

          <?php if ($cacheLegible !== null): ?>
          <p class="config-note">Última actualización de modelos: <?= e($cacheLegible) ?> (hora local).</p>
          <?php endif; ?>
          <span class="help ia-status" id="ia-models-status" aria-live="polite"></span>
        </div>

        <div class="config-actions">
          <button type="submit" class="btn danger" id="ia-borrar-key"
                  name="borrar_key" value="1">Borrar key</button>
        </div>
      </section>

      <section class="config-section" aria-labelledby="ia-titulo-comportamiento">
        <h2 id="ia-titulo-comportamiento">Comportamiento de la IA</h2>
        <p class="lead">Instrucciones y parámetros usados al clasificar tickets.</p>

        <div class="field">
          <label for="ia-prompt">Prompt del sistema</label>
          <textarea id="ia-prompt" name="prompt_sistema" rows="14" required><?= e($promptActual) ?></textarea>
          <span class="help">El servidor agrega el contrato fijo de claves y catálogos; no lo modifiques acá.</span>
        </div>

        <div class="field">
          <label for="ia-temperatura">Temperatura (0.00 a 1.00)</label>
          <input type="number" id="ia-temperatura" name="temperatura"
                 min="0" max="1" step="0.01" required
                 value="<?= e(number_format($temperaturaActual, 2, '.', '')) ?>">
          <span class="help">Valores bajos dan respuestas más deterministas; altos, más creativas.</span>
        </div>

        <div class="config-actions">
          <button type="button" class="btn ia" id="ia-test-connection">Probar conexión</button>
          <button type="submit" class="btn primary" id="ia-guardar">Guardar</button>
        </div>
        <p class="help ia-status" id="ia-test-status" aria-live="polite"></p>
      </section>
    </div>
  </form>
</div>
