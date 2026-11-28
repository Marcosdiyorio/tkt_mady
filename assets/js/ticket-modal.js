/*
 * tkt Mady — modal ABM de tickets (WP-74).
 * Contrato: docs/contratos.md § 12.5 (APIs) y § 12.6 (modal).
 *
 * Vanilla JS, sin dependencias, sin logs de debug. Ningún dato del servidor
 * se inyecta como markup: el árbol se arma con createElement y textContent.
 * Todas las escrituras usan JSON + X-CSRF-Token leído del meta de la página.
 */
(function () {
  'use strict';

  var DETAIL_ENDPOINT = 'api/ticket_detail.php';
  var FOCUSABLE = 'button:not([disabled]), [href], input:not([disabled]), '
    + 'select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

  var FINAL_STATES = { 'Resuelto': true, 'Cerrado': true, 'Cancelado': true };
  var TIPO_LABELS = {
    'comentario': 'Comentario',
    'resolucion': 'Resolución',
    'cierre_automatico': 'Cierre automático',
    'reapertura': 'Reapertura'
  };
  var TIPO_CLASSES = {
    'comentario': 'tm-badge',
    'resolucion': 'tm-badge tm-badge-ok',
    'cierre_automatico': 'tm-badge tm-badge-mute',
    'reapertura': 'tm-badge tm-badge-warn'
  };

  var ctx = {
    modal: null,
    panel: null,
    id: '',
    detail: null,
    previousFocus: null,
    previousOverflow: null,
    onKey: null
  };

  /* --- utilidades --------------------------------------------------------- */

  function node(tag, className, text) {
    var item = document.createElement(tag);
    if (className) { item.className = className; }
    if (text !== undefined && text !== null) { item.textContent = String(text); }
    return item;
  }

  function empty(target) {
    while (target.firstChild) { target.removeChild(target.firstChild); }
  }

  function str(value, fallback) {
    if (value === null || value === undefined) { return fallback || ''; }
    var text = String(value);
    return text === '' ? (fallback || '') : text;
  }

  function intOrNull(value) {
    if (value === null || value === undefined || String(value) === '') { return null; }
    var number = parseInt(String(value), 10);
    return isNaN(number) ? null : number;
  }

  function formatFechaHora(value) {
    var text = str(value, '');
    if (text === '') { return '—'; }
    var parts = text.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    if (!parts) { return text; }
    var out = parts[3] + '/' + parts[2] + '/' + parts[1];
    if (parts[4]) { out += ' ' + parts[4] + ':' + parts[5]; }
    return out;
  }

  function formatHora(value) {
    var text = str(value, '');
    var parts = text.match(/^(\d{2}):(\d{2})/);
    return parts ? parts[1] + ':' + parts[2] : (text || '—');
  }

  function isFinalState(name) {
    return FINAL_STATES[str(name, '')] === true;
  }

  function safeColor(value) {
    var color = str(value, '').toLowerCase();
    return /^#[0-9a-f]{6}$/.test(color) ? color : '';
  }

  function contrastFor(color) {
    var r = parseInt(color.slice(1, 3), 16);
    var g = parseInt(color.slice(3, 5), 16);
    var b = parseInt(color.slice(5, 7), 16);
    var luminancia = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
    return luminancia > 0.62 ? '#1f2937' : '#ffffff';
  }

  function csrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? str(meta.getAttribute('content'), '') : '';
  }

  function notify(message, type) {
    if (window.tktMady && typeof window.tktMady.toast === 'function') {
      window.tktMady.toast(message, type);
    }
  }

  function request(url, method, body) {
    var headers = { 'Accept': 'application/json' };
    var options = {
      method: method || 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: headers
    };
    if (body !== undefined) {
      headers['Content-Type'] = 'application/json';
      headers['X-CSRF-Token'] = csrfToken();
      options.body = JSON.stringify(body);
    }
    return window.fetch(url, options).then(function (response) {
      return response.json().catch(function () { return null; }).then(function (data) {
        return { status: response.status || 0, data: data };
      });
    });
  }

  function messageOf(status, data, fallback) {
    var error = data && data.error ? data.error : {};
    if (typeof error.message === 'string' && error.message !== '') { return error.message; }
    if (status === 401) { return 'Tu sesión expiró. Ingresá nuevamente para continuar.'; }
    if (status === 403) { return 'No tenés permisos para realizar esta acción.'; }
    if (status === 404) { return 'No existe el ticket solicitado.'; }
    if (status === 422) { return 'Revisá los campos marcados.'; }
    return fallback || 'No se pudo completar la acción. Intentá nuevamente.';
  }

  function showError(target, message) {
    if (!target) { return; }
    target.textContent = String(message);
    target.hidden = false;
  }

  function clearError(target) {
    if (!target) { return; }
    target.textContent = '';
    target.hidden = true;
  }

  function valueOf(id) {
    var field = document.getElementById(id);
    return field ? field.value : '';
  }

  function checkedOf(id) {
    var field = document.getElementById(id);
    return !!(field && field.checked);
  }

  function withBusy(button, task) {
    if (!button) { return task(); }
    button.disabled = true;
    return task().then(function (result) {
      button.disabled = false;
      return result;
    }, function (error) {
      button.disabled = false;
      throw error;
    });
  }

  /* --- shell, cierre y foco ----------------------------------------------- */

  function closeButton() {
    var button = node('button', 'icon-btn tm-close', '×');
    button.type = 'button';
    button.setAttribute('aria-label', 'Cerrar detalle del ticket');
    button.setAttribute('title', 'Cerrar');
    button.addEventListener('click', closeModal);
    return button;
  }

  function renderLoading() {
    var panel = ctx.panel;
    if (!panel) { return; }
    empty(panel);
    var head = node('div', 'tm-head');
    var title = node('div', 'tm-head-title');
    title.appendChild(node('h2', 'tm-title', 'Ticket ' + ctx.id));
    head.appendChild(title);
    head.appendChild(closeButton());
    panel.appendChild(head);

    var loading = node('div', 'tm-state tm-loading');
    loading.setAttribute('role', 'status');
    loading.appendChild(node('div', 'tm-spinner'));
    loading.appendChild(node('h3', '', 'Cargando ticket…'));
    loading.appendChild(node('p', 'muted', 'Obteniendo el detalle y los comentarios.'));
    panel.appendChild(loading);
    focusClose();
  }

  function renderError(message) {
    var panel = ctx.panel;
    if (!panel) { return; }
    empty(panel);
    var head = node('div', 'tm-head');
    var title = node('div', 'tm-head-title');
    title.appendChild(node('h2', 'tm-title', 'Ticket ' + ctx.id));
    head.appendChild(title);
    head.appendChild(closeButton());
    panel.appendChild(head);

    var box = node('div', 'tm-state tm-error');
    box.setAttribute('role', 'alert');
    box.appendChild(node('div', 'tm-error-icon', '!'));
    box.appendChild(node('h3', '', 'No se pudo abrir el ticket'));
    box.appendChild(node('p', '', message));
    var button = node('button', 'btn', 'Cerrar');
    button.type = 'button';
    button.addEventListener('click', closeModal);
    box.appendChild(button);
    panel.appendChild(box);
    focusClose();
  }

  function focusClose() {
    var button = ctx.panel ? ctx.panel.querySelector('.tm-close') : null;
    if (button && typeof button.focus === 'function') { button.focus(); }
  }

  function onKeyDown(event) {
    if (event.key === 'Escape' || event.key === 'Esc') {
      event.preventDefault();
      closeModal();
      return;
    }
    if (event.key !== 'Tab' || !ctx.panel) { return; }
    var list = Array.prototype.slice.call(ctx.panel.querySelectorAll(FOCUSABLE));
    if (!list.length) { event.preventDefault(); return; }
    var first = list[0];
    var last = list[list.length - 1];
    var active = document.activeElement;
    if (event.shiftKey && (active === first || !ctx.panel.contains(active))) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && (active === last || !ctx.panel.contains(active))) {
      event.preventDefault();
      first.focus();
    }
  }

  function buildShell() {
    var modal = document.getElementById('ticketModal');
    if (!modal) { return false; }
    empty(modal);

    var backdrop = node('div', 'modal-backdrop tm-backdrop');
    backdrop.setAttribute('aria-hidden', 'true');
    var panel = node('div', 'modal-panel tm-panel');
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'true');
    panel.setAttribute('aria-labelledby', 'tm-title');
    panel.tabIndex = -1;

    modal.appendChild(backdrop);
    modal.appendChild(panel);
    modal.hidden = false;

    backdrop.addEventListener('click', closeModal);
    ctx.modal = modal;
    ctx.panel = panel;

    if (!ctx.onKey) {
      ctx.onKey = onKeyDown;
      document.addEventListener('keydown', ctx.onKey);
    }
    return true;
  }

  function closeModal() {
    if (!ctx.modal) { return; }
    if (ctx.onKey) {
      document.removeEventListener('keydown', ctx.onKey);
      ctx.onKey = null;
    }
    var previous = ctx.previousFocus;
    var overflow = ctx.previousOverflow;
    ctx.modal.hidden = true;
    empty(ctx.modal);
    document.body.style.overflow = overflow === null ? '' : overflow;
    ctx.modal = null;
    ctx.panel = null;
    ctx.detail = null;
    ctx.id = '';
    ctx.previousFocus = null;
    ctx.previousOverflow = null;
    if (previous && typeof previous.focus === 'function' && document.contains(previous)) {
      previous.focus();
    }
  }

  /* --- controles del formulario ------------------------------------------- */

  function optionsFrom(rows, withBlank, blankLabel) {
    var options = [];
    if (withBlank) { options.push({ id: '', nombre: blankLabel || '— Sin dato —' }); }
    var source = Array.isArray(rows) ? rows : [];
    for (var i = 0; i < source.length; i += 1) {
      if (source[i] && typeof source[i] === 'object') { options.push(source[i]); }
    }
    return options;
  }

  function selectControl(id, rows, selected, options) {
    var settings = options || {};
    var select = node('select');
    select.id = id;
    var items = optionsFrom(rows, !!settings.blank, settings.blankLabel);
    for (var i = 0; i < items.length; i += 1) {
      var item = items[i];
      var option = node('option', '', str(item.nombre, ''));
      option.value = item.id === null || item.id === undefined ? '' : String(item.id);
      if (settings.withCategoria && item.categoria_id !== undefined) {
        option.setAttribute('data-categoria', String(item.categoria_id));
      }
      select.appendChild(option);
    }
    var wanted = selected === null || selected === undefined ? '' : String(selected);
    select.value = wanted;
    if (settings.disabled) { select.disabled = true; }
    return select;
  }

  function inputControl(id, type, value, readOnly, maxLength) {
    var input = node('input');
    input.id = id;
    input.type = type;
    input.value = str(value, '');
    if (maxLength) { input.maxLength = maxLength; }
    if (readOnly) { input.readOnly = true; }
    return input;
  }

  function textareaControl(id, value, readOnly, rows, maxLength) {
    var area = node('textarea');
    area.id = id;
    area.value = str(value, '');
    area.rows = rows || 4;
    if (maxLength) { area.maxLength = maxLength; }
    if (readOnly) { area.readOnly = true; }
    return area;
  }

  function makeField(name, labelText, control, full, hint) {
    var wrap = node('div', 'tm-field' + (full ? ' tm-field-full' : ''));
    var label = node('label', '', labelText);
    label.htmlFor = control.id;
    wrap.appendChild(label);
    wrap.appendChild(control);
    if (hint) { wrap.appendChild(node('span', 'tm-hint', hint)); }
    var error = node('div', 'tm-field-error');
    error.id = 'tm-err-' + name;
    error.hidden = true;
    wrap.appendChild(error);
    return wrap;
  }

  function metaItem(labelText, valueNode) {
    var item = node('div', 'tm-meta-item');
    item.appendChild(node('span', 'tm-meta-label', labelText));
    item.appendChild(valueNode);
    return item;
  }

  function section(titleText) {
    var block = node('section', 'tm-section');
    block.appendChild(node('h3', 'tm-section-title', titleText));
    return block;
  }

  function actionBlock(titleText, description) {
    var block = node('div', 'tm-action-block');
    block.appendChild(node('h4', 'tm-action-title', titleText));
    if (description) { block.appendChild(node('p', 'tm-action-desc muted', description)); }
    var error = node('div', 'tm-action-error');
    error.hidden = true;
    block.appendChild(error);
    return { root: block, error: error };
  }

  /* --- render del detalle -------------------------------------------------- */

  function renderDetail(data) {
    var panel = ctx.panel;
    if (!panel) { return; }

    var ticket = data.ticket || {};
    var permisos = data.permisos || {};
    var catalogos = data.catalogos || {};
    var editable = permisos.editar === true;
    var finalState = isFinalState(str(ticket.estado, ''));
    ctx.detail = data;

    empty(panel);

    var head = node('div', 'tm-head');
    var headTitle = node('div', 'tm-head-title');
    headTitle.appendChild(node('h2', 'tm-title', 'Ticket ' + str(ticket.id, ctx.id)));
    headTitle.appendChild(node('p', 'tm-subtitle', str(ticket.titulo, '')));
    head.appendChild(headTitle);
    head.appendChild(closeButton());
    panel.appendChild(head);

    var meta = node('div', 'tm-meta');
    var pill = node('span', 'tm-pill', str(ticket.estado, '—'));
    var color = safeColor(ticket.estado_color);
    if (color) {
      pill.style.backgroundColor = color;
      pill.style.color = contrastFor(color);
      pill.style.borderColor = color;
    }
    meta.appendChild(metaItem('Estado', pill));
    meta.appendChild(metaItem('Cliente', node('span', 'tm-meta-value', str(ticket.cliente, '—'))));
    meta.appendChild(metaItem('Carga', node('span', 'tm-meta-value',
      formatFechaHora(ticket.fecha) + ' · ' + formatHora(ticket.hora))));
    if (str(ticket.fecha_cierre_programado, '') !== '') {
      meta.appendChild(metaItem('Cierre programado', node('span', 'tm-meta-value',
        formatFechaHora(ticket.fecha_cierre_programado))));
    }
    if (str(ticket.fecha_cierre, '') !== '') {
      meta.appendChild(metaItem('Cierre real', node('span', 'tm-meta-value',
        formatFechaHora(ticket.fecha_cierre))));
    }
    panel.appendChild(meta);

    /* --- formulario ------------------------------------------------------- */
    var formSection = section('Datos del ticket');
    var form = node('form', 'tm-form');
    form.noValidate = true;
    var grid = node('div', 'tm-grid');

    grid.appendChild(makeField('fecha', 'Fecha',
      inputControl('tm-fecha', 'date', str(ticket.fecha, '').slice(0, 10), !editable), false));

    var horaControl = inputControl('tm-hora', 'time', str(ticket.hora, '').slice(0, 5), !editable);
    grid.appendChild(makeField('hora', 'Hora', horaControl, false));

    // La API de detalle no incluye "clientes": si no viene la lista se usa el
    // cliente actual del ticket como única opción (sin consultar otro endpoint).
    var clientes = catalogos.clientes;
    if (!Array.isArray(clientes) || !clientes.length) {
      clientes = [{ id: ticket.cliente_id, nombre: str(ticket.cliente, '—') }];
    }
    var clienteControl = selectControl('tm-cliente', clientes, ticket.cliente_id, {
      disabled: !editable || clientes.length < 2
    });
    grid.appendChild(makeField('cliente_id', 'Cliente', clienteControl, false));

    var categoriaControl = selectControl('tm-categoria', catalogos.categorias, ticket.categoria_id, {
      blank: true, blankLabel: 'Seleccioná…', disabled: !editable
    });
    grid.appendChild(makeField('categoria_id', 'Categoría', categoriaControl, false));

    var subtipoControl = selectControl('tm-subtipo', catalogos.subtipos, ticket.subtipo_id, {
      blank: true, blankLabel: '— Sin dato —', withCategoria: true, disabled: !editable
    });
    grid.appendChild(makeField('subtipo_id', 'Subtipo', subtipoControl, false));

    var proveedorControl = selectControl('tm-proveedor', catalogos.proveedores, ticket.proveedor_id, {
      blank: true, blankLabel: '— Sin dato —', disabled: !editable
    });
    grid.appendChild(makeField('proveedor_id', 'Proveedor', proveedorControl, false));

    var canalControl = selectControl('tm-canal', catalogos.canales, ticket.canal_id, {
      blank: true, blankLabel: 'Seleccioná…', disabled: !editable
    });
    grid.appendChild(makeField('canal_id', 'Canal', canalControl, false));

    var prioridadControl = selectControl('tm-prioridad', catalogos.prioridades, ticket.prioridad_id, {
      blank: true, blankLabel: 'Seleccioná…', disabled: !editable
    });
    grid.appendChild(makeField('prioridad_id', 'Prioridad', prioridadControl, false));

    var estadoControl;
    if (finalState || !editable) {
      estadoControl = inputControl('tm-estado-texto', 'text', str(ticket.estado, '—'), true);
    } else {
      var abiertos = [];
      var estados = Array.isArray(catalogos.estados) ? catalogos.estados : [];
      for (var i = 0; i < estados.length; i += 1) {
        var estado = estados[i];
        if (!estado || FINAL_STATES[str(estado.nombre, '')] === true) { continue; }
        if (Number(estado.es_final) === 1) { continue; }
        abiertos.push(estado);
      }
      abiertos.sort(function (a, b) {
        var ao = a.orden === undefined || a.orden === null ? 50 : Number(a.orden);
        var bo = b.orden === undefined || b.orden === null ? 50 : Number(b.orden);
        if (ao !== bo) { return ao - bo; }
        return Number(a.id || 0) - Number(b.id || 0);
      });
      estadoControl = selectControl('tm-estado', abiertos, ticket.estado_id, {
        blank: true, blankLabel: 'Seleccioná…'
      });
    }
    grid.appendChild(makeField('estado', 'Estado', estadoControl, false,
      finalState ? 'Estado final: solo se puede cambiar con sus acciones propias.' : ''));

    grid.appendChild(makeField('titulo', 'Título',
      inputControl('tm-titulo', 'text', str(ticket.titulo, ''), !editable, 150), true));

    grid.appendChild(makeField('detalle', 'Detalle',
      textareaControl('tm-detalle', ticket.detalle, !editable, 4), true));

    form.appendChild(grid);
    var formError = node('div', 'tm-form-error');
    formError.id = 'tm-form-error';
    formError.setAttribute('role', 'alert');
    formError.hidden = true;
    form.appendChild(formError);

    if (editable) {
      var formActions = node('div', 'tm-form-actions');
      var save = node('button', 'btn primary', 'Guardar cambios');
      save.type = 'submit';
      save.id = 'tm-save';
      formActions.appendChild(save);
      form.appendChild(formActions);
    }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      saveTicket(editable, finalState, formError, event.submitter || document.getElementById('tm-save'));
    });
    formSection.appendChild(form);
    panel.appendChild(formSection);

    if (editable && categoriaControl && subtipoControl) {
      categoriaControl.addEventListener('change', function () {
        filterSubtipos(categoriaControl, subtipoControl);
      });
      filterSubtipos(categoriaControl, subtipoControl);
    }

    /* --- timeline ---------------------------------------------------------- */
    var timeline = section('Historial de comentarios');
    var list = node('ol', 'tm-timeline');
    var comentarios = Array.isArray(data.comentarios) ? data.comentarios : [];
    if (!comentarios.length) {
      list.appendChild(node('li', 'tm-timeline-empty', 'Todavía no hay comentarios.'));
    } else {
      for (var j = 0; j < comentarios.length; j += 1) {
        list.appendChild(renderComment(comentarios[j]));
      }
    }
    timeline.appendChild(list);
    panel.appendChild(timeline);

    /* --- acciones ---------------------------------------------------------- */
    var actions = node('section', 'tm-actions');
    actions.appendChild(node('h3', 'tm-section-title', 'Acciones'));
    var anyAction = false;

    if (permisos.comentar === true) {
      anyAction = true;
      var commentBlock = actionBlock('Nuevo comentario', 'Se agregará al historial del ticket.');
      var commentArea = textareaControl('tm-comment-text', '', false, 3, 2000);
      commentBlock.root.appendChild(commentArea);
      var commentButton = node('button', 'btn primary', 'Comentar');
      commentButton.type = 'button';
      commentBlock.root.appendChild(commentButton);
      commentButton.addEventListener('click', function () {
        var texto = str(valueOf('tm-comment-text'), '').trim();
        if (texto === '') {
          showError(commentBlock.error, 'Ingresá un comentario.');
          return;
        }
        clearError(commentBlock.error);
        withBusy(commentButton, function () {
          return postAction('api/ticket_comment.php', {
            ticket_id: str(ticket.id, ctx.id),
            comentario: texto
          }, 'Comentario agregado.', commentBlock.error);
        });
      });
      actions.appendChild(commentBlock.root);
    }

    if (permisos.resolver === true) {
      anyAction = true;
      var resolveBlock = actionBlock('Resolver ticket',
        'El comentario es obligatorio y hay que confirmar la resolución.');
      var resolveArea = textareaControl('tm-resolve-text', '', false, 3, 2000);
      resolveBlock.root.appendChild(resolveArea);
      var checkLabel = node('label', 'tm-check');
      var check = node('input');
      check.type = 'checkbox';
      check.id = 'tm-resolve-check';
      checkLabel.appendChild(check);
      checkLabel.appendChild(node('span', '', 'Resolver'));
      resolveBlock.root.appendChild(checkLabel);
      var resolveButton = node('button', 'btn primary', 'Resolver ticket');
      resolveButton.type = 'button';
      resolveBlock.root.appendChild(resolveButton);
      resolveButton.addEventListener('click', function () {
        var texto = str(valueOf('tm-resolve-text'), '').trim();
        if (texto.length < 3 || !checkedOf('tm-resolve-check')) {
          showError(resolveBlock.error, 'Ingresá un comentario de al menos 3 caracteres y marcá Resolver.');
          return;
        }
        clearError(resolveBlock.error);
        withBusy(resolveButton, function () {
          return postAction('api/ticket_resolve.php', {
            ticket_id: str(ticket.id, ctx.id),
            comentario: texto,
            resolver: true
          }, 'Ticket resuelto.', resolveBlock.error);
        });
      });
      actions.appendChild(resolveBlock.root);
    }

    if (permisos.cerrar === true) {
      anyAction = true;
      var closeBlock = actionBlock('Cerrar ticket', 'Cierra el ticket resuelto de forma inmediata.');
      var closeButtonNow = node('button', 'btn', 'Cerrar ahora');
      closeButtonNow.type = 'button';
      closeBlock.root.appendChild(closeButtonNow);
      closeButtonNow.addEventListener('click', function () {
        if (!window.confirm('¿Cerrar el ticket ' + str(ticket.id, ctx.id) + ' ahora?')) { return; }
        clearError(closeBlock.error);
        withBusy(closeButtonNow, function () {
          return postAction('api/ticket_close.php', {
            ticket_id: str(ticket.id, ctx.id)
          }, 'Ticket cerrado.', closeBlock.error);
        });
      });
      actions.appendChild(closeBlock.root);
    }

    if (permisos.reabrir === true) {
      anyAction = true;
      var reopenBlock = actionBlock('Reabrir ticket', 'El comentario es obligatorio.');
      var reopenArea = textareaControl('tm-reopen-text', '', false, 3, 2000);
      reopenBlock.root.appendChild(reopenArea);
      var reopenButton = node('button', 'btn', 'Reabrir ticket');
      reopenButton.type = 'button';
      reopenBlock.root.appendChild(reopenButton);
      reopenButton.addEventListener('click', function () {
        var texto = str(valueOf('tm-reopen-text'), '').trim();
        if (texto.length < 3) {
          showError(reopenBlock.error, 'Ingresá un comentario de al menos 3 caracteres para reabrir.');
          return;
        }
        clearError(reopenBlock.error);
        withBusy(reopenButton, function () {
          return postAction('api/ticket_reopen.php', {
            ticket_id: str(ticket.id, ctx.id),
            comentario: texto
          }, 'Ticket reabierto.', reopenBlock.error);
        });
      });
      actions.appendChild(reopenBlock.root);
    }

    if (permisos.cancelar === true) {
      anyAction = true;
      var cancelBlock = actionBlock('Cancelar ticket', 'El ticket se cancela sin borrarse. Comentario opcional.');
      var cancelArea = textareaControl('tm-cancel-text', '', false, 3, 2000);
      cancelBlock.root.appendChild(cancelArea);
      var cancelButton = node('button', 'btn', 'Cancelar ticket');
      cancelButton.type = 'button';
      cancelBlock.root.appendChild(cancelButton);
      cancelButton.addEventListener('click', function () {
        if (!window.confirm('¿Cancelar el ticket ' + str(ticket.id, ctx.id) + '?')) { return; }
        clearError(cancelBlock.error);
        var body = { ticket_id: str(ticket.id, ctx.id) };
        var texto = str(valueOf('tm-cancel-text'), '').trim();
        if (texto !== '') { body.comentario = texto; }
        withBusy(cancelButton, function () {
          return postAction('api/ticket_cancel.php', body, 'Ticket cancelado.', cancelBlock.error);
        });
      });
      actions.appendChild(cancelBlock.root);
    }

    if (anyAction) { panel.appendChild(actions); }
    focusClose();
  }

  function renderComment(item) {
    var comment = item && typeof item === 'object' ? item : {};
    var tipo = str(comment.tipo, 'comentario');
    var row = node('li', 'tm-comment');
    var top = node('div', 'tm-comment-top');
    top.appendChild(node('span', 'tm-comment-user', str(comment.usuario, 'Sistema')));
    top.appendChild(node('span', TIPO_CLASSES[tipo] || 'tm-badge',
      TIPO_LABELS[tipo] || str(comment.tipo, 'Comentario')));
    top.appendChild(node('time', 'tm-comment-date', formatFechaHora(comment.creado_en)));
    row.appendChild(top);
    row.appendChild(node('p', 'tm-comment-text', str(comment.comentario, '')));
    return row;
  }

  function filterSubtipos(categoriaControl, subtipoControl) {
    var categoriaId = str(categoriaControl.value, '');
    var selected = subtipoControl.value;
    var selectedOption = subtipoControl.options[subtipoControl.selectedIndex];
    var selectedCategoria = selectedOption ? str(selectedOption.getAttribute('data-categoria'), '') : '';
    for (var i = 0; i < subtipoControl.options.length; i += 1) {
      var option = subtipoControl.options[i];
      var match = option.value === '' || str(option.getAttribute('data-categoria'), '') === categoriaId;
      option.hidden = !match;
      option.disabled = !match;
    }
    if (selected && selectedCategoria && selectedCategoria !== categoriaId) {
      subtipoControl.value = '';
    }
  }

  /* --- envíos -------------------------------------------------------------- */

  function fieldErrors(data, formError) {
    var error = data && data.error ? data.error : {};
    var fields = error.fields && typeof error.fields === 'object' ? error.fields : {};
    var first = null;
    Object.keys(fields).forEach(function (name) {
      var target = document.getElementById('tm-err-' + name);
      if (target) {
        showError(target, fields[name]);
        if (!first) { first = target; }
      }
    });
    if (first) {
      var wrap = first.parentNode;
      if (wrap && wrap.classList) { wrap.classList.add('has-error'); }
    }
    return first;
  }

  function clearFieldErrors(formError) {
    var panel = ctx.panel;
    if (!panel) { return; }
    var nodes = panel.querySelectorAll('.tm-field-error, .tm-form-error');
    Array.prototype.forEach.call(nodes, function (item) {
      item.textContent = '';
      item.hidden = true;
    });
    Array.prototype.forEach.call(panel.querySelectorAll('.has-error'), function (item) {
      item.classList.remove('has-error');
    });
  }

  function saveTicket(editable, finalState, formError, button) {
    if (!editable) { return; }
    clearFieldErrors(formError);

    var ticket = (ctx.detail && ctx.detail.ticket) || {};
    var body = {
      id: str(ticket.id, ctx.id),
      fecha: str(valueOf('tm-fecha'), ''),
      hora: str(valueOf('tm-hora'), ''),
      cliente_id: intOrNull(valueOf('tm-cliente')),
      categoria_id: intOrNull(valueOf('tm-categoria')),
      subtipo_id: intOrNull(valueOf('tm-subtipo')),
      proveedor_id: intOrNull(valueOf('tm-proveedor')),
      canal_id: intOrNull(valueOf('tm-canal')),
      prioridad_id: intOrNull(valueOf('tm-prioridad')),
      titulo: str(valueOf('tm-titulo'), ''),
      detalle: str(valueOf('tm-detalle'), '')
    };
    // En Resuelto se pueden editar campos, pero no el estado (contrato § 12.5).
    if (!finalState) {
      body.estado_id = intOrNull(valueOf('tm-estado'));
    }

    withBusy(button, function () {
      return request('api/update_ticket.php', 'POST', body).then(function (result) {
        if (result.status === 401) {
          notify('Tu sesión expiró.', 'error');
          window.location.href = 'index.php';
          return false;
        }
        if (result.status === 200 && result.data && result.data.ok === true) {
          notify('Ticket actualizado.', 'ok');
          window.location.reload();
          return true;
        }
        var message = messageOf(result.status, result.data,
          'No se pudo guardar el ticket. Intentá nuevamente.');
        var first = fieldErrors(result.data, formError);
        showError(formError, message);
        notify(message, 'error');
        if (first && first.focus) { first.focus(); }
        return false;
      }).catch(function () {
        var message = 'No se pudo conectar con el servidor. Revisá tu conexión e intentá de nuevo.';
        showError(formError, message);
        notify(message, 'error');
        return false;
      });
    });
  }

  function postAction(endpoint, body, okMessage, errorNode) {
    return request(endpoint, 'POST', body).then(function (result) {
      if (result.status === 401) {
        notify('Tu sesión expiró.', 'error');
        window.location.href = 'index.php';
        return false;
      }
      if (result.status === 200 && result.data && result.data.ok === true) {
        notify(okMessage, 'ok');
        window.location.reload();
        return true;
      }
      var message = messageOf(result.status, result.data,
        'No se pudo completar la acción. Intentá nuevamente.');
      showError(errorNode, message);
      notify(message, 'error');
      return false;
    }).catch(function () {
      var message = 'No se pudo conectar con el servidor. Revisá tu conexión e intentá de nuevo.';
      showError(errorNode, message);
      notify(message, 'error');
      return false;
    });
  }

  /* --- apertura ------------------------------------------------------------ */

  function loadDetail() {
    request(DETAIL_ENDPOINT + '?id=' + encodeURIComponent(ctx.id), 'GET').then(function (result) {
      if (result.status === 401) {
        renderError('Tu sesión expiró. Ingresá nuevamente para continuar.');
        window.setTimeout(function () { window.location.href = 'index.php'; }, 900);
        return;
      }
      if (result.status === 403) {
        renderError('No tenés permisos para ver este ticket.');
        return;
      }
      if (result.status === 404) {
        renderError('No existe el ticket solicitado.');
        return;
      }
      var data = result.data;
      if (result.status !== 200 || !data || data.ok !== true || !data.ticket) {
        renderError(messageOf(result.status, data,
          'No se pudo leer el ticket. Intentá nuevamente.'));
        return;
      }
      renderDetail(data);
    }).catch(function () {
      renderError('No se pudo conectar con el servidor. Revisá tu conexión e intentá de nuevo.');
    });
  }

  function openTicketModal(id) {
    if (id === null || id === undefined) { return; }
    var ticketId = String(id).trim();
    if (!/^T[0-9]{4,}$/.test(ticketId)) { return; }
    if (ctx.modal && !ctx.modal.hidden) { closeModal(); }
    if (!buildShell()) { return; }

    ctx.id = ticketId;
    ctx.previousFocus = document.activeElement;
    ctx.previousOverflow = document.body.style.overflow || null;
    document.body.style.overflow = 'hidden';

    renderLoading();
    loadDetail();
  }

  window.openTicketModal = openTicketModal;
}());
