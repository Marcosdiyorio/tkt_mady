/*
 * tkt Mady · Configuración → IA (WP-44).
 *
 * "Actualizar modelos" y "Probar conexión" reutilizan POST api/groq_models.php.
 * La key tipeada se envía sólo en esa consulta: nunca se persiste desde acá,
 * no se escribe en el DOM y no se registra en consola.
 */
(function () {
  'use strict';

  var ENDPOINT = 'api/groq_models.php';
  var MANUAL = '__manual__';

  var form = document.getElementById('config-ia-form');
  if (!form) { return; }

  var keyInput = document.getElementById('ia-api-key');
  var modeloSelect = document.getElementById('ia-modelo');
  var manualWrap = document.getElementById('ia-modelo-manual-wrap');
  var manualInput = document.getElementById('ia-modelo-manual');
  var savedModelNode = document.getElementById('ia-modelo-guardado');
  var modelsStatus = document.getElementById('ia-models-status');
  var testStatus = document.getElementById('ia-test-status');
  var refreshBtn = document.getElementById('ia-refresh-models');
  var testBtn = document.getElementById('ia-test-connection');
  var deleteBtn = document.getElementById('ia-borrar-key');

  var savedModelValue = savedModelNode ? (savedModelNode.value || '') : '';

  function csrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? (meta.getAttribute('content') || '') : '';
  }

  function toast(message, type) {
    if (window.tktMady && typeof window.tktMady.toast === 'function') {
      window.tktMady.toast(message, type);
    }
  }

  function setStatus(node, message, kind) {
    if (!node) { return; }
    node.textContent = message || '';
    node.classList.remove('is-error', 'is-ok', 'is-loading');
    if (kind) { node.classList.add('is-' + kind); }
  }

  // Mensajes fijos: nunca se reenvía texto del servidor que pueda contener la key.
  function messageFor(data, httpStatus) {
    var code = (data && data.error && data.error.code) ? String(data.error.code) : '';
    if (code === 'groq_auth') { return 'API key inválida. Verificá la clave e intentá de nuevo.'; }
    if (code === 'groq_rate_limit') { return 'Límite de Groq alcanzado. Esperá un momento e intentá de nuevo.'; }
    if (code === 'groq_not_configured') { return 'Sin key: cargá la API key para consultar los modelos.'; }
    if (code === 'groq_timeout') { return 'Groq tardó demasiado en responder.'; }
    if (code === 'csrf_invalid') { return 'La página expiró. Recargá y volvé a intentarlo.'; }
    if (httpStatus === 401) { return 'Tu sesión expiró. Ingresá nuevamente.'; }
    if (httpStatus === 403) { return 'No tenés permisos para consultar los modelos.'; }
    return 'No se pudo completar la consulta. Intentá nuevamente.';
  }

  function postModels() {
    var key = keyInput ? keyInput.value.trim() : '';
    return fetch(ENDPOINT, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': csrfToken()
      },
      body: JSON.stringify({ api_key: key })
    }).then(function (response) {
      return response.text().then(function (text) {
        var data = {};
        try { data = text ? JSON.parse(text) : {}; } catch (err) { data = {}; }
        if (!response.ok) {
          var failure = new Error(messageFor(data, response.status));
          failure.code = (data && data.error && data.error.code) ? data.error.code : '';
          throw failure;
        }
        return data;
      });
    });
  }

  function syncManual() {
    if (!modeloSelect || !manualWrap) { return; }
    var manual = modeloSelect.value === MANUAL;
    manualWrap.hidden = !manual;
    if (manual && manualInput) { manualInput.focus(); }
  }

  function fillModelSelect(data) {
    if (!modeloSelect) { return; }

    var ids = [];
    var seen = {};
    var raw = (data && Array.isArray(data.modelos)) ? data.modelos : [];
    for (var i = 0; i < raw.length; i++) {
      var item = raw[i];
      var id = (item && typeof item.id === 'string')
        ? item.id.trim()
        : (typeof item === 'string' ? item.trim() : '');
      if (id && !seen[id]) { seen[id] = true; ids.push(id); }
    }
    // El modelo guardado se mantiene visible aunque Groq no lo devuelva.
    if (savedModelValue && !seen[savedModelValue]) {
      seen[savedModelValue] = true;
      ids.push(savedModelValue);
    }
    ids.sort(function (a, b) { return a.localeCompare(b); });

    var anterior = modeloSelect.value;
    var deseado = (anterior === MANUAL) ? savedModelValue : anterior;
    modeloSelect.innerHTML = '';

    var encontrado = false;
    ids.forEach(function (id) {
      var option = document.createElement('option');
      option.value = id;
      option.textContent = id;
      modeloSelect.appendChild(option);
      if (id === deseado) { encontrado = true; }
    });

    var manualOption = document.createElement('option');
    manualOption.value = MANUAL;
    manualOption.textContent = 'Otro / manual';
    modeloSelect.appendChild(manualOption);

    if (encontrado) { modeloSelect.value = deseado; }
    else if (savedModelValue && ids.indexOf(savedModelValue) !== -1) { modeloSelect.value = savedModelValue; }
    else if (ids.length) { modeloSelect.value = ids[0]; }
    else { modeloSelect.value = MANUAL; }

    syncManual();
  }

  function modelCount(data) {
    return (data && Array.isArray(data.modelos)) ? data.modelos.length : 0;
  }

  function refreshModels() {
    if (!refreshBtn) { return; }
    refreshBtn.disabled = true;
    setStatus(modelsStatus, 'Consultando modelos…', 'loading');

    postModels().then(function (data) {
      fillModelSelect(data);
      var mensaje = 'Modelos actualizados (' + modelCount(data) + ').';
      if (data && data.cached) { mensaje += ' Se usó la caché disponible.'; }
      setStatus(modelsStatus, mensaje, 'ok');
      toast(mensaje, 'ok');
    }).catch(function (error) {
      var mensaje = (error && error.message) ? error.message : 'No se pudo completar la consulta.';
      setStatus(modelsStatus, mensaje, 'error');
      toast(mensaje, 'error');
    }).then(function () {
      refreshBtn.disabled = false;
    });
  }

  function testConnection() {
    if (!testBtn) { return; }
    testBtn.disabled = true;
    setStatus(testStatus, 'Probando conexión…', 'loading');

    postModels().then(function (data) {
      var mensaje = 'Conexión correcta. ' + modelCount(data) + ' modelo(s) disponible(s).';
      setStatus(testStatus, mensaje, 'ok');
      toast(mensaje, 'ok');
    }).catch(function (error) {
      var mensaje = (error && error.message) ? error.message : 'No se pudo completar la prueba.';
      setStatus(testStatus, mensaje, 'error');
      toast(mensaje, 'error');
    }).then(function () {
      testBtn.disabled = false;
    });
  }

  if (refreshBtn) { refreshBtn.addEventListener('click', refreshModels); }
  if (testBtn) { testBtn.addEventListener('click', testConnection); }
  if (modeloSelect) { modeloSelect.addEventListener('change', syncManual); }
  if (deleteBtn) {
    deleteBtn.addEventListener('click', function (event) {
      if (!window.confirm('¿Borrar la API key guardada? Esta acción no se puede deshacer.')) {
        event.preventDefault();
      }
    });
  }

  syncManual();
})();
