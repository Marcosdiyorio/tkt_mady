/*
 * tkt Mady · lista de tickets (WP-72)
 * Abre el modal del ticket al hacer clic en una fila o en el botón "Ver".
 * También responde a Enter/Espacio cuando la fila tiene el foco.
 * Si WP-74 todavía no cargó window.openTicketModal, no hace nada.
 * Sin dependencias, sin logs de debug.
 */
(function () {
  'use strict';

  var table = document.getElementById('ticketTable');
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
