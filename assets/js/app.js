/*
 * tkt Mady · JS global (v3).
 * Tema (localStorage + preferencia del sistema), flashes y toast.
 * Sin dependencias, sin handlers inline, sin logging de depuración.
 */
(function () {
  'use strict';

  var THEME_KEY = 'theme';
  var toastTimer = null;
  var mediaDark = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)')) || null;

  function systemTheme() {
    return mediaDark && mediaDark.matches ? 'dark' : 'light';
  }

  function readStoredTheme() {
    try { return window.localStorage.getItem(THEME_KEY); } catch (err) { return null; }
  }

  function storeTheme(theme) {
    try { window.localStorage.setItem(THEME_KEY, theme); } catch (err) { /* modo privado */ }
  }

  function currentTheme() {
    return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  }

  /* El header puede traer un SVG (o spans de icono) dentro del toggle.
     En ese caso NO se toca textContent: CSS muestra el sol o la luna
     según data-theme. Solo se actualizan las etiquetas accesibles. */
  function syncToggle(toggle, theme) {
    if (!toggle) { return; }
    var dark = theme === 'dark';
    var label = dark ? 'Activar tema claro' : 'Activar tema oscuro';

    if (toggle.children.length === 0) {
      var icon = dark ? '☀' : '☾';
      if (toggle.textContent !== icon) { toggle.textContent = icon; }
    }
    toggle.setAttribute('aria-label', label);
    toggle.setAttribute('title', label);
  }

  function applyTheme(theme, toggle) {
    document.documentElement.setAttribute('data-theme', theme);
    syncToggle(toggle, theme);
  }

  function initTheme() {
    var toggle = document.getElementById('themeToggle');

    /* El script inline del header ya aplicó el tema sin FOUC; acá solo se
       sincronizan las etiquetas y se prepara el toggle. */
    if (!document.documentElement.hasAttribute('data-theme')) {
      var stored = readStoredTheme();
      var initial = (stored === 'dark' || stored === 'light') ? stored : systemTheme();
      document.documentElement.setAttribute('data-theme', initial);
    }
    syncToggle(toggle, currentTheme());

    if (toggle) {
      toggle.addEventListener('click', function () {
        var next = currentTheme() === 'dark' ? 'light' : 'dark';
        applyTheme(next, toggle);
        storeTheme(next);
      });
    }

    /* Seguir al sistema solo mientras el usuario no haya elegido tema. */
    if (mediaDark && mediaDark.addEventListener) {
      mediaDark.addEventListener('change', function () {
        if (readStoredTheme() !== null) { return; }
        applyTheme(systemTheme(), toggle);
      });
    }
  }

  function closeFlash(node) {
    if (!node || node.getAttribute('data-closing') === '1') { return; }
    node.setAttribute('data-closing', '1');
    node.classList.add('flash-out');
    window.setTimeout(function () { node.hidden = true; }, 250);
  }

  function initFlashes() {
    Array.prototype.forEach.call(document.querySelectorAll('.flash'), function (node) {
      window.setTimeout(function () { closeFlash(node); }, 4000);
    });
  }

  function showToast(message, type) {
    var node = document.getElementById('toast');
    if (!node) { return; }

    var kind = type === 'error' ? 'error' : 'ok';
    node.textContent = message === null || message === undefined ? '' : String(message);
    node.className = 'toast show ' + kind;

    if (toastTimer !== null) { window.clearTimeout(toastTimer); }
    toastTimer = window.setTimeout(function () {
      node.classList.remove('show');
      toastTimer = null;
    }, 2500);
  }

  window.tktMady = {
    toast: function (message, type) {
      showToast(message, type === undefined || type === null || type === '' ? 'ok' : type);
    }
  };

  function onReady(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  onReady(function () {
    initTheme();
    initFlashes();
  });
})();
