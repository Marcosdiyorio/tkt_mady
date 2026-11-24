/*
 * tkt Mady · Configuración → Usuarios (WP-46).
 * Vanilla JS, sin dependencias y sin logging de depuración.
 * Confirmaciones y mostrar/ocultar formularios.
 */
(function () {
  'use strict';

  function onReady(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function setHidden(node, hidden) {
    if (!node) { return; }
    node.hidden = hidden;
    if (hidden) {
      node.setAttribute('aria-hidden', 'true');
    } else {
      node.removeAttribute('aria-hidden');
    }
  }

  function initConfirms() {
    var targets = document.querySelectorAll('[data-confirm]');
    Array.prototype.forEach.call(targets, function (node) {
      if (node.getAttribute('data-confirm-bound') === '1') { return; }
      node.setAttribute('data-confirm-bound', '1');

      var handler = function (event) {
        var message = node.getAttribute('data-confirm') || '¿Confirmar esta acción?';
        if (!window.confirm(message)) {
          event.preventDefault();
          event.stopPropagation();
        }
      };

      if (node.tagName === 'FORM') {
        node.addEventListener('submit', handler);
      } else {
        node.addEventListener('click', handler);
      }
    });
  }

  function syncToggle(formId, expanded) {
    if (!formId) { return; }
    var toggle = document.querySelector('[data-users-toggle="' + formId + '"]');
    if (toggle) { toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false'); }
  }

  function closeResetForms(exceptForm) {
    Array.prototype.forEach.call(document.querySelectorAll('[data-users-panel-form]'), function (form) {
      if (form !== exceptForm) {
        setHidden(form, true);
        syncToggle(form.id, false);
      }
    });
  }

  function initResetForms() {
    var forms = document.querySelectorAll('.users-inline-form');
    Array.prototype.forEach.call(forms, function (form) {
      form.setAttribute('data-users-panel-form', '1');
      setHidden(form, true);
      syncToggle(form.id, false);
    });

    Array.prototype.forEach.call(document.querySelectorAll('[data-users-toggle]'), function (button) {
      var formId = button.getAttribute('data-users-toggle');
      var target = formId ? document.getElementById(formId) : null;
      if (!target) { return; }

      button.addEventListener('click', function () {
        var show = target.hidden;
        closeResetForms(target);
        setHidden(target, !show);
        button.setAttribute('aria-expanded', show ? 'true' : 'false');
        if (show) {
          var input = target.querySelector('input[type="password"]');
          if (input) { input.focus(); }
        }
      });
    });

    Array.prototype.forEach.call(document.querySelectorAll('[data-users-cancel]'), function (button) {
      button.addEventListener('click', function () {
        var form = button.closest ? button.closest('form') : null;
        if (!form) { return; }
        setHidden(form, true);
        syncToggle(form.id, false);
        var toggle = form.id ? document.querySelector('[data-users-toggle="' + form.id + '"]') : null;
        if (toggle) { toggle.focus(); }
      });
    });
  }

  function initPanels() {
    var buttons = Array.prototype.slice.call(document.querySelectorAll('[data-users-show]'));
    var panels = document.querySelectorAll('[data-users-panel]');
    if (buttons.length === 0) { return; }

    function activate(id, activeButton) {
      buttons.forEach(function (button) {
        button.setAttribute('aria-pressed', button === activeButton ? 'true' : 'false');
      });
      Array.prototype.forEach.call(panels, function (panel) {
        var active = panel.id === id;
        setHidden(panel, !active);
        if (active) {
          panel.classList.add('is-active');
        } else {
          panel.classList.remove('is-active');
        }
      });
    }

    buttons.forEach(function (button) {
      button.addEventListener('click', function () {
        activate(button.getAttribute('data-users-show'), button);
      });
    });
  }

  onReady(function () {
    initConfirms();
    initResetForms();
    initPanels();
  });
})();
