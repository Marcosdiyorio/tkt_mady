/*
 * tkt Mady · lista de tickets (WP-72, v3 en WP-83)
 * Abre el modal del ticket al hacer clic en cualquier parte de la fila.
 * También responde a Enter/Espacio cuando la fila tiene el foco.
 * Gestiona apertura/cierre del modal de filtros (Escape y backdrop).
 * Si WP-74 todavía no cargó window.openTicketModal, no hace nada.
 * Sin dependencias, sin logs de debug.
 */
(function () {
  'use strict';

  var table = document.getElementById('ticketTable');

  /* --- modal de filtros -------------------------------------------------- */
  var filtersModal = document.getElementById('ticketsFiltersModal');
  var filtersOpen = document.getElementById('ticketsFiltersOpen');
  if (filtersModal && filtersOpen) {
    var previousOverflow = null;

    function openFilters() {
      previousOverflow = document.body.style.overflow;
      document.body.style.overflow = 'hidden';
      filtersModal.hidden = false;
      var first = filtersModal.querySelector('input, select, button');
      if (first && first.focus) { first.focus(); }
    }

    function closeFilters() {
      filtersModal.hidden = true;
      document.body.style.overflow = previousOverflow || '';
      if (filtersOpen.focus) { filtersOpen.focus(); }
    }

    filtersOpen.addEventListener('click', openFilters);
    filtersModal.addEventListener('click', function (event) {
      if (event.target && event.target.closest && event.target.closest('[data-filters-close]')) {
        closeFilters();
      }
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && !filtersModal.hidden) { closeFilters(); }
    });
  }

  if (!table) { return; }

  function ticketIdFrom(target) {
    if (!target || !target.closest) { return null; }
    var node = target.closest('[data-ticket-id]');
    if (!node || !table.contains(node)) { return null; }
    var id = node.getAttribute('data-ticket-id');
    return id ? id : null;
  }

  function openTicket(target) {
    var id = ticketIdFrom(target);
    if (!id || typeof window.openTicketModal !== 'function') { return; }
    window.openTicketModal(id);
  }

  table.addEventListener('click', function (event) {
    openTicket(event.target);
  });

  table.addEventListener('keydown', function (event) {
    var esEnter = event.key === 'Enter';
    var esEspacio = event.key === ' ' || event.key === 'Spacebar';
    if (!esEnter && !esEspacio) { return; }
    // Los botones ya disparan click nativo con Enter/Espacio: no duplicar.
    if (event.target && event.target.tagName === 'BUTTON') { return; }
    if (!ticketIdFrom(event.target)) { return; }
    event.preventDefault();
    openTicket(event.target);
  });
})();
