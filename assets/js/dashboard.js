/*
 * tkt Mady · dashboard (WP-42)
 * Mejoras progresivas sobre el formulario de filtros: auto-submit al cambiar
 * un filtro y "Limpiar" sin recargar dos veces. Sin dependencias.
 */
(function () {
  'use strict';

  var form = document.getElementById('dashboardFilters');
  if (!form) { return; }

  var enviando = false;
  function aplicar() {
    if (enviando) { return; }
    enviando = true;
    form.submit();
  }

  var campos = form.querySelectorAll('select, input[type="date"]');
  for (var i = 0; i < campos.length; i++) {
    campos[i].addEventListener('change', aplicar);
  }

  var limpiar = document.getElementById('dashboardClear');
  if (limpiar) {
    limpiar.addEventListener('click', function (event) {
      event.preventDefault();
      for (var j = 0; j < campos.length; j++) {
        if (campos[j].tagName === 'SELECT') {
          campos[j].selectedIndex = 0;
        } else {
          campos[j].value = '';
        }
      }
      var tab = document.getElementById('dashboardTab');
      if (tab) { tab.value = 'todos'; }
      aplicar();
    });
  }
})();
