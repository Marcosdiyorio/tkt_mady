<?php
/**
 * Login standalone de tkt Mady (WP-20). Sin tabs: es la pantalla de acceso.
 * Si ya hay una sesión válida, se va directo al dashboard.
 */
declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';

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
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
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
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/pages/login.css">
</head>
<body class="login-page">
  <div class="login-shell">
    <header class="login-top">
      <div class="brand"><div class="dot">M</div><span>tkt Mady</span></div>
      <button class="icon-btn" id="themeToggle" type="button" title="Cambiar tema" aria-label="Cambiar tema">☾</button>
    </header>

    <main class="login-main">
      <section class="card login-card">
        <h1>Ingresar</h1>
        <p class="login-sub">Acceso al gestor de tickets de tkt Mady.</p>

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
      </section>

      <p class="footer-note">tkt Mady · Gestor de tickets</p>
    </main>
  </div>

  <script>
  (function () {
    'use strict';
    var root = document.documentElement;
    var btn = document.getElementById('themeToggle');
    function sync() { btn.textContent = root.getAttribute('data-theme') === 'dark' ? '☀' : '☾'; }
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
