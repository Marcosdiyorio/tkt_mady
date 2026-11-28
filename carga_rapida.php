<?php
/**
 * Carga rápida asistida por IA (WP-40).
 * Contrato: docs/contratos.md § 4.3, § 4.5, § 5.2 y § 5.5.
 *
 * La sugerencia se obtiene por AJAX desde api/quick_ticket.php; el alta se
 * hace en api/save_ticket.php. Acá sólo se renderiza la pantalla y se entregan
 * los catálogos (con IDs, nunca nombres) al script de la página.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/catalogos.php';

$user = require_login();
$catalogos = get_catalogos();

$pageTitle = 'Carga rápida';
$activeNav = 'carga_rapida';
$pageCss = ['assets/css/pages/carga-rapida.css'];
$pageJs = ['assets/js/client-picker.js', 'assets/js/quick-ticket.js'];

$fechaHoy = date('d/m/Y');
$horaAhora = date('H:i');

require __DIR__ . '/inc/layout_header.php';
?>
<section class="qr-page">
  <div class="steps" aria-label="Progreso de la carga">
    <div class="st active" id="step1"><span class="num">1</span> Contame qué pasó</div>
    <div class="sep" aria-hidden="true"></div>
    <div class="st" id="step2"><span class="num">2</span> Revisá lo que armó la IA</div>
    <div class="sep" aria-hidden="true"></div>
    <div class="st" id="step3"><span class="num">3</span> Guardá</div>
  </div>

  <div class="layout">
    <section class="card qr-left" aria-labelledby="qrTitle">
      <h1 id="qrTitle">Carga rápida</h1>
      <p class="lead">Elegí el cliente, pegá lo que te llegó y la IA arma el ticket.</p>

      <div class="field qr-client-field" id="clienteField">
        <label id="clienteLabel">Cliente <span class="req">*</span></label>
        <div class="cp" id="cliente-picker" role="group" aria-labelledby="clienteLabel">
          <select class="cp-native" id="cliente-select" aria-label="Cliente">
            <option value="">Seleccionar cliente</option>
          </select>
          <button class="btn cp-trigger" type="button" aria-label="Seleccionar cliente">
            <span class="cp-value" id="cliente_nombre">Seleccionar cliente</span>
            <span class="cp-caret" aria-hidden="true">▾</span>
          </button>
          <input type="hidden" id="cliente_id" name="cliente_id" value="">
        </div>
        <span class="qr-error" id="err-cliente_id" aria-live="polite"></span>
      </div>

      <div class="field qr-text-field">
        <label for="texto">Texto libre <span class="req">*</span></label>
        <textarea id="texto" name="texto" rows="6" maxlength="5000" placeholder="Ej: Llamó un contacto de Empresa 01, necesita que le llevemos un tóner mañana a la mañana."></textarea>
        <span class="help">Escribí como si fuera un WhatsApp. Entre 10 y 5000 caracteres.</span>
      </div>

      <button class="btn ia block" id="btnProcess" type="button" disabled>✨ Procesar con IA</button>
      <p class="hint-bottom">Revisá y editá el resultado antes de guardar.</p>
    </section>

    <section class="card right-panel" aria-label="Resultado de la IA">
      <div class="empty-state" id="stateEmpty">
        <div class="illustration" aria-hidden="true">✨</div>
        <h3>Tu ticket aparece acá</h3>
        <p>Elegí el cliente, escribí el texto y tocá <b>Procesar con IA</b>.</p>
      </div>

      <div class="loading-state" id="stateLoading" hidden>
        <div class="spinner" aria-hidden="true"></div>
        <h3>La IA está leyendo el texto…</h3>
        <p>Clasificando categoría, prioridad, proveedor y redactando el título.</p>
        <div class="loading-timer" id="loadingTimer" aria-live="off">0.0s</div>
      </div>

      <div class="error-state" id="stateError" hidden>
        <div class="icon" aria-hidden="true">!</div>
        <h3 id="errorTitle">No se pudo procesar</h3>
        <p id="errorBody">Revisá tu conexión o intentá de nuevo.</p>
        <button class="btn" id="btnRetry" type="button">Reintentar</button>
      </div>

      <div class="filled-state" id="stateFilled" hidden>
        <div class="filled-head">
          <div>
            <h2 id="reviewTitle">—</h2>
            <div class="sub">Revisá y editá cualquier campo antes de guardar.</div>
          </div>
          <span class="confidence" id="reviewConfidence">
            <span class="dot-c" aria-hidden="true"></span>
            <span id="reviewConfText">IA · Confianza media</span>
          </span>
        </div>

        <div class="review-grid">
          <div class="review-field full" id="field-titulo">
            <div class="rlabel">Título <span class="ia-badge">✨ IA</span></div>
            <input class="rvalue" type="text" id="rvTitulo" maxlength="150">
            <span class="qr-error" id="err-titulo" aria-live="polite"></span>
          </div>

          <div class="review-field" id="field-categoria_id">
            <div class="rlabel">Categoría <span class="ia-badge">✨ IA</span></div>
            <select class="rvalue" id="rvCategoria">
<?php foreach (($catalogos['categorias'] ?? []) as $categoria): ?>
              <option value="<?= (int) ($categoria['id'] ?? 0) ?>"><?= e($categoria['nombre'] ?? '') ?></option>
<?php endforeach; ?>
            </select>
            <span class="qr-error" id="err-categoria_id" aria-live="polite"></span>
          </div>

          <div class="review-field" id="field-subtipo_id">
            <div class="rlabel">Subtipo <span class="ia-badge">✨ IA</span></div>
            <select class="rvalue" id="rvSubtipo">
              <option value="">— Sin definir —</option>
<?php foreach (($catalogos['subtipos'] ?? []) as $subtipo): ?>
              <option value="<?= (int) ($subtipo['id'] ?? 0) ?>" data-categoria="<?= (int) ($subtipo['categoria_id'] ?? 0) ?>"><?= e($subtipo['nombre'] ?? '') ?></option>
<?php endforeach; ?>
            </select>
            <span class="qr-error" id="err-subtipo_id" aria-live="polite"></span>
          </div>

          <div class="review-field" id="field-prioridad_id">
            <div class="rlabel">Prioridad <span class="ia-badge">✨ IA</span></div>
            <select class="rvalue" id="rvPrioridad">
<?php foreach (($catalogos['prioridades'] ?? []) as $prioridad): ?>
              <option value="<?= (int) ($prioridad['id'] ?? 0) ?>"><?= e($prioridad['nombre'] ?? '') ?></option>
<?php endforeach; ?>
            </select>
            <span class="qr-error" id="err-prioridad_id" aria-live="polite"></span>
          </div>

          <div class="review-field" id="field-canal_id">
            <div class="rlabel">Canal <span class="ia-badge">✨ IA</span></div>
            <select class="rvalue" id="rvCanal">
<?php foreach (($catalogos['canales'] ?? []) as $canal): ?>
              <option value="<?= (int) ($canal['id'] ?? 0) ?>"><?= e($canal['nombre'] ?? '') ?></option>
<?php endforeach; ?>
            </select>
            <span class="qr-error" id="err-canal_id" aria-live="polite"></span>
          </div>

          <div class="review-field" id="field-proveedor_id">
            <div class="rlabel">Proveedor <span class="ia-badge">✨ IA</span></div>
            <select class="rvalue" id="rvProveedor">
              <option value="">— Ninguno —</option>
<?php foreach (($catalogos['proveedores'] ?? []) as $proveedor): ?>
              <option value="<?= (int) ($proveedor['id'] ?? 0) ?>"><?= e($proveedor['nombre'] ?? '') ?></option>
<?php endforeach; ?>
            </select>
            <span class="qr-error" id="err-proveedor_id" aria-live="polite"></span>
          </div>

          <div class="review-field">
            <div class="rlabel">Fecha / hora</div>
            <input class="rvalue" type="text" id="rvFecha" readonly
                   data-fecha="<?= e($fechaHoy) ?>" data-hora="<?= e($horaAhora) ?>"
                   aria-label="Fecha y hora del ticket">
          </div>

          <div class="review-field full" id="field-detalle">
            <div class="rlabel">Detalle <span class="ia-badge">✨ IA</span></div>
            <textarea class="rvalue" id="rvDetalle" rows="4"></textarea>
            <span class="qr-error" id="err-detalle" aria-live="polite"></span>
          </div>

          <div class="review-field" id="field-confianza">
            <div class="rlabel">Confianza <span class="ia-badge">✨ IA</span></div>
            <select class="rvalue" id="rvConfianza">
              <option value="Alta">Alta</option>
              <option value="Media" selected>Media</option>
              <option value="Baja">Baja</option>
            </select>
          </div>

          <div class="review-field full" id="field-razon">
            <div class="rlabel">Razón <span class="ia-badge">✨ IA</span></div>
            <input class="rvalue" type="text" id="rvRazon" maxlength="255">
            <span class="qr-error" id="err-razon" aria-live="polite"></span>
          </div>
        </div>

        <div class="actions">
          <button class="btn ghost" id="btnReset" type="button">Descartar</button>
          <button class="btn" id="btnProcessAgain" type="button">↻ Reprocesar</button>
          <button class="btn primary" id="btnSave" type="button">Guardar ticket ✓</button>
        </div>
      </div>
    </section>
  </div>
</section>
<?php
require __DIR__ . '/inc/layout_footer.php';
