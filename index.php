<?php
/**
 * Login standalone de tkt Mady (WP-20). Sin tabs: es la pantalla de acceso.
 * Si ya hay una sesión válida, se va directo al dashboard.
 */
declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/apariencia.php';

if (current_user() !== null) {
    redirect('dashboard.php');
}

$messages = flashes();

$error = isset($_GET['error']) && is_string($_GET['error']) ? $_GET['error'] : '';
$loggedOut = isset($_GET['logout']) && (string) $_GET['logout'] === '1';

if ($error !== '') {
    $hasErrorFlash = false;
    foreach ($messages as $msg) {
        if (is_array($msg) && ($msg['type'] ?? '') === 'error') {
            $hasErrorFlash = true;
            break;
        }
    }
    if (!$hasErrorFlash) {
        $messages[] = [
            'type' => 'error',
            'message' => $error === 'throttle'
                ? 'Demasiados intentos fallidos. Esperá 15 minutos e intentá de nuevo.'
                : 'No se pudo iniciar sesión. Revisá tus datos e intentá de nuevo.',
        ];
    }
}

if ($loggedOut) {
    $messages[] = ['type' => 'ok', 'message' => 'Sesión cerrada correctamente.'];
}
?>
<!doctype html>
<html lang="es" data-theme="light" data-palette="<?= e(apariencia_current()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
  <title>Ingresar · tkt Mady</title>
  <!-- Tema antes del CSS para evitar flash (sin depender de app.js). -->
  <script>
  (function () {
    var t;
    try { t = localStorage.getItem('theme'); } catch (e) { t = null; }
    if (t !== 'dark' && t !== 'light') {
      t = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
    }
    document.documentElement.setAttribute('data-theme', t);
  })();
  </script>
  <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset_url('assets/css/pages/login.css')) ?>">
</head>
<body class="login-page">
  <div class="login-shell">
    <aside class="login-brand" aria-label="tkt Mady">
      <div class="login-brand-top">
        <div class="brand"><img class="mark" src="<?= e(apariencia_mark()) ?>" alt=""> <span>tkt Mady</span></div>
      </div>
      <div class="login-brand-body">
        <p class="login-statement">Tu mesa de trabajo para cada ticket.</p>
        <p class="login-brand-copy">Registrá lo que llega, clasificá el pedido y seguí lo que necesita atención. Simple, claro y siempre a mano.</p>
      </div>
      <div class="login-brand-foot">
        <span>Gestor de tickets</span>
        <span>Uso interno del equipo</span>
      </div>
    </aside>

    <main class="login-main">
      <div class="login-form-top">
        <button class="icon-btn" id="themeToggle" type="button" title="Cambiar tema" aria-label="Cambiar tema">
          <svg class="icon-moon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"></path></svg>
          <svg class="icon-sun" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"></path></svg>
        </button>
      </div>

      <div class="login-form-inner">
        <h1>Ingresar</h1>
        <p class="login-sub">Accedé al gestor de tickets de tkt Mady.</p>

        <?php if ($messages !== []): ?>
        <div class="login-alerts">
          <?php foreach ($messages as $msg): ?>
          <div class="login-alert <?= e(($msg['type'] ?? '') === 'ok' ? 'ok' : 'error') ?>" role="alert"><?= e($msg['message'] ?? '') ?></div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <form class="login-form" method="post" action="api/auth.php">
          <div class="field">
            <label for="username">Usuario</label>
            <input id="username" name="username" type="text" autocomplete="username"
                   maxlength="50" placeholder="Tu usuario" required autofocus>
          </div>
          <div class="field">
            <label for="password">Contraseña</label>
            <input id="password" name="password" type="password" autocomplete="current-password"
                   maxlength="255" placeholder="Tu contraseña" required>
          </div>
          <?= csrf_field() ?>
          <button class="btn primary block" type="submit">Ingresar</button>
        </form>

        <p class="login-note">Acceso restringido al equipo de tkt Mady. Si necesitás credenciales, contactá al administrador.</p>
        <p class="footer-note">Gestor de tickets</p>
      </div>
    </main>
  </div>

  <script>
  (function () {
    'use strict';
    var root = document.documentElement;
    var btn = document.getElementById('themeToggle');
    function sync() {
      var dark = root.getAttribute('data-theme') === 'dark';
      var label = dark ? 'Usar tema claro' : 'Usar tema oscuro';
      btn.setAttribute('aria-label', label);
      btn.setAttribute('title', label);
    }
    sync();
    btn.addEventListener('click', function () {
      var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('theme', next); } catch (e) { /* modo privado */ }
      sync();
    });
  })();
  </script>
</body>
</html>
