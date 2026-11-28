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
require_once __DIR__ . '/apariencia.php';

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
];

// Configuración no es tab: el engranaje del header se marca activo con este key.
$configActive = $activeNav === 'configuracion';

$flashTypeMap = [
    'ok' => 'ok', 'success' => 'ok', 'exito' => 'ok', 'xito' => 'ok',
    'error' => 'error', 'danger' => 'error', 'fail' => 'error',
    'warn' => 'warn', 'warning' => 'warn', 'aviso' => 'warn',
    'info' => 'info',
];
?>
<!doctype html>
<html lang="es" data-theme="light" data-palette="<?= e(apariencia_current()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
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
<link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
<?php foreach ($pageCss as $cssPath): ?>
<link rel="stylesheet" href="<?= e(asset_url($cssPath)) ?>">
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
/* Engranaje activo en Configuración y rol del usuario sin punto medio. */
.icon-btn.is-active { background: var(--soft); border-color: var(--brand); color: var(--brand); }
.user .role { color: var(--muted); }
</style>
</head>
<body>
<header class="top">
  <div class="brand"><img class="mark" src="<?= e(apariencia_mark()) ?>" alt=""> tkt Mady</div>
  <div class="header-right">
    <div class="user">
      <div class="avatar" aria-hidden="true"><?= e($initial) ?></div>
      <span><b><?= e($username) ?></b> <span class="role muted"><?= e($rol) ?></span></span>
    </div>
    <form method="post" action="logout.php" class="logout-form">
      <?= csrf_field() ?>
      <button class="btn" type="submit">Salir</button>
    </form>
<?php if ($isAdmin): ?>
    <a class="icon-btn<?= $configActive ? ' is-active' : '' ?>" href="configuracion.php" title="Configuración" aria-label="Configuración"<?= $configActive ? ' aria-current="page"' : '' ?>>
      <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
        <circle cx="12" cy="12" r="3"></circle>
        <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
      </svg>
    </a>
<?php endif; ?>
    <button class="icon-btn" id="themeToggle" type="button" title="Cambiar tema" aria-label="Cambiar tema">
      <svg class="icon-moon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"></path></svg>
      <svg class="icon-sun" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"></path></svg>
    </button>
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
