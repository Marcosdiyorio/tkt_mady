/*
 * tkt Mady · Configuración → Catálogos (WP-45).
 * Vanilla JS: confirmaciones, formularios de edición y foco.
 * No se construye HTML con datos del servidor: los formularios ya vienen
 * renderizados y escapados desde PHP; acá solo se alterna su visibilidad.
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

  function focusFirstField(form) {
    if (!form) { return; }
    var field = form.querySelector(
      'input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])'
    );
    if (!field) { return; }
    try {
      field.focus({ preventScroll: true });
    } catch (err) {
      field.focus();
    }
  }

  function initConfirmations() {
    var forms = document.querySelectorAll('form[data-confirm]');
    Array.prototype.forEach.call(forms, function (form) {
      form.addEventListener('submit', function (event) {
        var message = form.getAttribute('data-confirm') || '¿Confirmar esta acción?';
        if (!window.confirm(message)) {
          event.preventDefault();
        }
      });
    });
  }

  function initEditForms() {
    var list = document.querySelector('.cat-list');
    if (!list) { return; }

    var openRow = null;
    var openTrigger = null;

    function closeEdit() {
      if (openRow) {
        openRow.hidden = true;
        openRow = null;
      }
      if (openTrigger) {
        openTrigger.setAttribute('aria-expanded', 'false');
        openTrigger = null;
      }
    }

    Array.prototype.forEach.call(list.querySelectorAll('[data-edit-toggle]'), function (trigger) {
      trigger.addEventListener('click', function () {
        var target = document.getElementById(trigger.getAttribute('data-edit-toggle'));
        if (!target) { return; }

        if (openRow === target) {
          closeEdit();
          return;
        }

        closeEdit();
        target.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        openRow = target;
        openTrigger = trigger;
        focusFirstField(target.querySelector('form'));
      });
    });

    Array.prototype.forEach.call(list.querySelectorAll('[data-edit-close]'), function (button) {
      button.addEventListener('click', function () {
        var trigger = openTrigger;
        closeEdit();
        if (trigger) { trigger.focus(); }
      });
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && openRow) {
        var trigger = openTrigger;
        closeEdit();
        if (trigger) { trigger.focus(); }
      }
    });
  }

  function initInitialFocus() {
    var createForm = document.querySelector('.cat-create form');
    if (createForm) {
      focusFirstField(createForm);
    }
  }

  onReady(function () {
    initConfirmations();
    initEditForms();
    initInitialFocus();
  });
})();
