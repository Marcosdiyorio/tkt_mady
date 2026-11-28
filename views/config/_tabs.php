<?php
/**
 * Pestañas internas de Configuración. Espera $tabs y $tab del router.
 */
if (!isset($tabs) || !is_array($tabs)) {
    $tabs = [
        'ia' => 'IA',
        'apariencia' => 'Apariencia',
        'catalogos' => 'Catálogos',
        'usuarios' => 'Usuarios',
    ];
}
$tab = isset($tab) && is_string($tab) ? $tab : 'ia';
?>
<nav class="tabs config-tabs" aria-label="Secciones de configuración">
<?php foreach ($tabs as $key => $label): ?>
  <a class="<?= $tab === $key ? 'active' : '' ?>"
     <?= $tab === $key ? 'aria-current="page"' : '' ?>
     href="configuracion.php?tab=<?= e($key) ?>"><?= e($label) ?></a>
<?php endforeach; ?>
</nav>
