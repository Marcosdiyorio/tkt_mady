/*
 * tkt Mady · JS global (WP-12b).
 * Sin dependencias, sin handlers inline, sin logging de depuración.
 */
(function () {
  'use strict';

  var THEME_KEY = 'theme';
  var toastTimer = null;

  function systemTheme() {
    return (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)
      ? 'dark' : 'light';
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

  function syncToggle(toggle, theme) {
    var dark = theme === 'dark';
    var icon = dark ? '☀' : '☾';
    var label = dark ? 'Activar tema claro' : 'Activar tema oscuro';
    if (toggle.textContent !== icon) { toggle.textContent = icon; }
    toggle.setAttribute('aria-label', label);
    toggle.setAttribute('title', label);
  }

  function initTheme() {
    var toggle = document.getElementById('themeToggle');
    if (!toggle) { return; }

    /* El script inline del header ya aplicó el tema sin FOUC; acá solo se
       sincroniza el icono y se prepara el toggle. */
    if (!document.documentElement.hasAttribute('data-theme')) {
      var stored = readStoredTheme();
      var initial = (stored === 'dark' || stored === 'light') ? stored : systemTheme();
      document.documentElement.setAttribute('data-theme', initial);
    }
    syncToggle(toggle, currentTheme());

    toggle.addEventListener('click', function () {
      var next = currentTheme() === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      storeTheme(next);
      syncToggle(toggle, next);
    });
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
