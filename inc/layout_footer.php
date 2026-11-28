<?php
/**
 * Footer compartido de tkt Mady (WP-12b).
 *
 * Cierra <main>, agrega el contenedor del toast, carga app.js y los scripts
 * propios de la página indicados en $pageJs (array opcional de rutas).
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

$pageJs = (isset($pageJs) && is_array($pageJs)) ? $pageJs : [];
?>
</main>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
<?php foreach ($pageJs as $jsPath): ?>
<script src="<?= e(asset_url($jsPath)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
