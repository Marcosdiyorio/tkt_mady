<?php
/**
 * Header compartido de tkt Mady (WP-12b).
 *
 * Variables esperadas (el scope lo aporta la página que incluye este archivo):
 * - $pageTitle  string  Título de la página.
 * - $activeNav  string  dashboard|tickets|carga_rapida|carga_completa|configuracion.
 * - $pageCss    array   Rutas extra de CSS (opcional).
 * - $user       array   Usuario actual (opcional; si falta se consulta la DB).
 *
 * Este archivo abre <main>; layout_footer.php se encarga de cerrarlo.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';

// Guard de sesión: si no viene un usuario explícito, se lee de la DB.
if (!isset($user) || !is_array($user)) {
    $user = current_user();
}
if (!is_array($user)) {
    $user = require_login();
}

$pageTitle = (string) ($pageTitle ?? '');
$activeNav = (string) ($activeNav ?? 'dashboard');
$pageCss = (isset($pageCss) && is_array($pageCss)) ? $pageCss : [];

$username = (string) ($user['username'] ?? '');
$rol = (string) ($user['rol'] ?? '');
$isAdmin = $rol === 'admin';
$initial = $username !== ''
    ? mb_strtoupper(mb_substr($username, 0, 1, 'UTF-8'), 'UTF-8')
    : '?';

$navItems = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'dashboard.php', 'admin' => false],
    ['key' => 'tickets', 'label' => 'Tickets', 'href' => 'tickets.php', 'admin' => false],
    ['key' => 'carga_rapida', 'label' => 'Carga rápida', 'href' => 'carga_rapida.php', 'admin' => false],
    ['key' => 'carga_completa', 'label' => 'Carga completa', 'href' => 'carga_completa.php', 'admin' => true],
    ['key' => 'configuracion', 'label' => 'Configuración', 'href' => 'configuracion.php', 'admin' => true],
];

$flashTypeMap = [
    'ok' => 'ok', 'success' => 'ok', 'exito' => 'ok', 'xito' => 'ok',
    'error' => 'error', 'danger' => 'error', 'fail' => 'error',
    'warn' => 'warn', 'warning' => 'warn', 'aviso' => 'warn',
    'info' => 'info',
];
?>
<!doctype html>
<html lang="es" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> · tkt Mady</title>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<script>
/* Tema antes del CSS para evitar el flash de tema claro. */
(function () {
  var t;
  try { t = localStorage.getItem('theme'); } catch (err) { t = null; }
  if (t !== 'dark' && t !== 'light') {
    t = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
  }
  document.documentElement.setAttribute('data-theme', t);
})();
</script>
<link rel="stylesheet" href="assets/css/style.css">
<?php foreach ($pageCss as $cssPath): ?>
<link rel="stylesheet" href="<?= e($cssPath) ?>">
<?php endforeach; ?>
<style>
/* Estilos de flash aislados a este contenedor: no se toca el design system. */
.flash-stack { display: flex; flex-direction: column; gap: 8px; margin: 0 0 14px; }
.flash-stack .flash {
  border: 1px solid var(--line);
  background: var(--soft);
  color: var(--ink);
  border-radius: var(--radius-sm);
  padding: 10px 14px;
  font-size: 13px;
  line-height: 1.45;
  overflow-wrap: anywhere;
  transition: opacity .2s, transform .2s;
}
.flash-stack .flash-ok { background: var(--ok-bg); color: var(--ok-fg); border-color: var(--ok); }
.flash-stack .flash-error { background: var(--high-bg); color: var(--high-fg); border-color: var(--high); }
.flash-stack .flash-warn { background: var(--warn-bg); color: var(--warn-fg); border-color: var(--warn); }
.flash-stack .flash-info { background: var(--info-bg); color: var(--info-fg); border-color: var(--info); }
.flash-stack .flash-out { opacity: 0; transform: translateY(-4px); }
@media (prefers-reduced-motion: reduce) { .flash-stack .flash { transition: none; } }
</style>
</head>
<body>
<header class="top">
  <div class="brand"><span class="dot">M</span> tkt Mady</div>
  <div class="header-right">
    <div class="user">
      <div class="avatar" aria-hidden="true"><?= e($initial) ?></div>
      <span class="muted"><b><?= e($username) ?></b> · <?= e($rol) ?></span>
    </div>
    <button class="icon-btn" id="themeToggle" type="button" title="Cambiar tema" aria-label="Cambiar tema">☾</button>
    <form method="post" action="logout.php" class="logout-form">
      <?= csrf_field() ?>
      <button class="btn" type="submit">Salir</button>
    </form>
  </div>
</header>
<nav class="tabs" aria-label="Navegación principal">
<?php foreach ($navItems as $item): ?>
<?php if ($item['admin'] && !$isAdmin) { continue; } ?>
  <a<?= $activeNav === $item['key'] ? ' class="active" aria-current="page"' : '' ?> href="<?= e($item['href']) ?>"><?= e($item['label']) ?></a>
<?php endforeach; ?>
</nav>
<main>
<?php
$pendingFlashes = flashes();
if ($pendingFlashes !== []): ?>
  <div class="flash-stack" aria-live="polite">
<?php foreach ($pendingFlashes as $flash): ?>
<?php
    $rawType = strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string) ($flash['type'] ?? 'info')) ?: 'info');
    $flashType = $flashTypeMap[$rawType] ?? 'info';
?>
    <div class="flash flash-<?= e($flashType) ?>" role="status"><?= e((string) ($flash['message'] ?? '')) ?></div>
<?php endforeach; ?>
  </div>
<?php endif; ?>
