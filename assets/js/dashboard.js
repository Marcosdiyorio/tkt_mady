/*
 * tkt Mady · dashboard v4 (WP-90, sobre el v3 de WP-82)
 * Abre/cierra el modal de filtros y revela el rango personalizado.
 * Además iguala la altura de "Movimientos recientes" a la de sus cards
 * vecinas, con scroll interno en escritorio. El formulario se envía solo
 * con "Aplicar": no hay auto-submit.
 */
(function () {
  'use strict';

  /*
   * Va antes del guard del modal: la altura de la fila inferior no depende
   * de que el botón Personalizar exista. Solo se mide en escritorio.
   */
  function syncDetailHeights() {
    var grid = document.querySelector('.detail-grid');
    if (!grid) { return; }
    if (!window.matchMedia || !window.matchMedia('(min-width: 1001px)').matches) {
      grid.style.removeProperty('--detail-h');
      return;
    }
    var cards = grid.querySelectorAll('.detail-card:not(.activity-card)');
    var max = 0;
    Array.prototype.forEach.call(cards, function (card) {
      max = Math.max(max, card.getBoundingClientRect().height);
    });
    if (max > 0) { grid.style.setProperty('--detail-h', Math.round(max) + 'px'); }
  }

  var raf = window.requestAnimationFrame || function (cb) { return window.setTimeout(cb, 16); };
  var resizePending = false;

  window.addEventListener('load', syncDetailHeights);
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(syncDetailHeights);
  }
  window.addEventListener('resize', function () {
    if (resizePending) { return; }
    resizePending = true;
    raf(function () {
      resizePending = false;
      syncDetailHeights();
    });
  });
  window.addEventListener('pageshow', syncDetailHeights);
  syncDetailHeights();

  var openBtn = document.getElementById('dashFilterOpen');
  var modal = document.getElementById('dashboardFilterModal');
  if (!openBtn || !modal) { return; }

  var form = document.getElementById('dashboardFilterForm');
  var panel = modal.querySelector('.dash-filter-panel');
  var rangeBox = document.getElementById('dashCustomRange');
  var desde = document.getElementById('dashDesde');
  var hasta = document.getElementById('dashHasta');
  var previousFocus = null;

  function focusables() {
    if (!panel) { return []; }
    return Array.prototype.slice.call(panel.querySelectorAll(
      'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
    ));
  }

  function openModal(event) {
    if (event) { event.preventDefault(); }
    previousFocus = document.activeElement;
    modal.hidden = false;
    document.documentElement.classList.add('dash-scroll-lock');
    document.body.classList.add('dash-scroll-lock');
    var checked = form ? form.querySelector('input[name="periodo"]:checked') : null;
    var target = checked || (panel ? panel.querySelector('button, input, a') : null);
    if (target && typeof target.focus === 'function') { target.focus(); }
  }

  function closeModal() {
    if (modal.hidden) { return; }
    modal.hidden = true;
    document.documentElement.classList.remove('dash-scroll-lock');
    document.body.classList.remove('dash-scroll-lock');
    if (previousFocus && typeof previousFocus.focus === 'function') { previousFocus.focus(); }
  }

  openBtn.addEventListener('click', openModal);

  var closers = modal.querySelectorAll('[data-dash-filter-close]');
  for (var i = 0; i < closers.length; i++) {
    closers[i].addEventListener('click', closeModal);
  }

  document.addEventListener('keydown', function (event) {
    if (modal.hidden) { return; }
    if (event.key === 'Escape') { closeModal(); return; }
    if (event.key !== 'Tab') { return; }
    var items = focusables();
    if (items.length === 0) { return; }
    var first = items[0];
    var last = items[items.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });

  function syncCustom() {
    if (!form || !rangeBox || !desde || !hasta) { return; }
    var selected = form.querySelector('input[name="periodo"]:checked');
    var custom = !!selected && selected.value === 'custom';
    rangeBox.hidden = !custom;
    desde.disabled = !custom;
    hasta.disabled = !custom;
    if (custom) {
      if (!desde.value) { desde.value = rangeBox.getAttribute('data-default-desde') || ''; }
      if (!hasta.value) { hasta.value = rangeBox.getAttribute('data-default-hasta') || ''; }
    }
  }

  if (form) {
    var radios = form.querySelectorAll('input[name="periodo"]');
    for (var j = 0; j < radios.length; j++) {
      radios[j].addEventListener('change', syncCustom);
    }
    syncCustom();
  }
})();
