<?php
/**
 * Configuración → Apariencia: render de la sección (contrato § 14.2.3).
 *
 * Cuatro tarjetas radio, sin JS. El valor inicial siempre sale de la DB a
 * través de apariencia_current(); nunca del POST ni de localStorage.
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/inc/apariencia.php';

$paletas = apariencia_palettes();
$paletaActual = apariencia_current();
?>
<div class="apariencia-config">
  <form method="post" action="configuracion.php?tab=apariencia" class="apariencia-form">
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="guardar">

    <fieldset class="palette-fieldset">
      <legend>Paleta de la aplicación</legend>
      <p class="lead">Elegí los colores que ve todo el equipo. El cambio se aplica apenas se guarda.</p>

      <div class="palette-grid">
<?php foreach ($paletas as $clave => $paleta): ?>
        <label class="palette-option">
          <input type="radio" name="paleta" value="<?= e($clave) ?>"<?= $paletaActual === $clave ? ' checked' : '' ?> required>
          <span class="palette-card">
            <span class="palette-name"><?= e($paleta['label']) ?></span>
            <span class="palette-desc"><?= e($paleta['description']) ?></span>
            <span class="palette-swatches" aria-hidden="true">
<?php foreach ($paleta['swatches'] as $color): ?>
              <i class="palette-swatch" style="background-color:<?= e($color) ?>"></i>
<?php endforeach; ?>
            </span>
          </span>
        </label>
<?php endforeach; ?>
      </div>
    </fieldset>

    <p class="apariencia-note">La apariencia se aplica a todo el equipo. El modo claro/oscuro se elige en cada navegador.</p>

    <div class="config-actions">
      <button class="btn primary" type="submit">Guardar apariencia</button>
    </div>
  </form>
</div>
