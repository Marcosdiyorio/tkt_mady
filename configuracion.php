<?php
/**
 * Configuración (admin) — router de pestañas.
 *
 * Orden importante:
 *   1. inc/config/{tab}.php  -> acciones POST, CSRF, PRG (sin output).
 *   2. layout_header.php     -> recién acá empieza el HTML.
 *   3. views/config/{tab}.php -> render de la sección.
 *   4. layout_footer.php.
 *
 * Secciones: ia, apariencia (WP-92), catalogos, usuarios. Un tab desconocido
 * cae a 'ia'. Este router y views/config/_tabs.php son del orquestador.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';

$user = require_admin();

$tabs = [
    'ia' => 'IA',
    'apariencia' => 'Apariencia',
    'catalogos' => 'Catálogos',
    'usuarios' => 'Usuarios',
];

$tab = isset($_GET['tab']) && is_string($_GET['tab']) ? trim($_GET['tab']) : 'ia';
if (!array_key_exists($tab, $tabs)) {
    $tab = 'ia';
}

// Acciones de la sección ANTES de cualquier salida (redirects/PRG).
$actionFile = __DIR__ . '/inc/config/' . $tab . '.php';
if (is_file($actionFile)) {
    require $actionFile;
}

$pageTitle = 'Configuración';
$activeNav = 'configuracion';
$pageCss = ['assets/css/pages/config.css'];

$sectionCss = 'assets/css/pages/config-' . $tab . '.css';
if (is_file(__DIR__ . '/' . $sectionCss)) {
    $pageCss[] = $sectionCss;
}

$pageJs = [];

require __DIR__ . '/inc/layout_header.php';
?>
<section class="config-page">
  <div class="config-head">
    <div>
      <h1>Configuración</h1>
      <p class="muted">Ajustes de IA, apariencia, catálogos y usuarios de tkt Mady.</p>
    </div>
  </div>

  <?php require __DIR__ . '/views/config/_tabs.php'; ?>

  <?php
  $viewFile = __DIR__ . '/views/config/' . $tab . '.php';
  if (is_file($viewFile)) {
      require $viewFile;
  } else {
      ?>
      <div class="card">
        <p class="muted">Sección en construcción.</p>
      </div>
      <?php
  }
  ?>
</section>
<?php
require __DIR__ . '/inc/layout_footer.php';
