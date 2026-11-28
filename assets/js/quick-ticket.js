/*
 * tkt Mady · carga rápida (WP-40).
 * Vanilla JS, sin dependencias y sin registros de depuración.
 * Consume api/quick_ticket.php y api/save_ticket.php con CSRF por header.
 * Los datos del servidor se escriben siempre con textContent/value.
 */

(function () {
    'use strict';

    var MIN_CHARS = 10;
    var TIMEOUT_MS = 30000;
    var LOGIN_URL = 'index.php';

    var el = {};
    var stateNodes = {};
    var state = {
        texto: '',
        sugerencia: null,
        timer: null,
        startTime: 0,
        busy: false,
        subtypeOptions: [],
        picker: null
    };

    function byId(id) {
        return document.getElementById(id);
    }

    function onReady(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    function str(value) {
        return value === null || value === undefined ? '' : String(value);
    }

    function setText(node, value) {
        if (node) {
            node.textContent = str(value);
        }
    }

    function intId(value) {
        var number = parseInt(str(value), 10);
        return number > 0 ? number : null;
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? str(meta.getAttribute('content')) : '';
    }

    /** Evento change con fallback para navegadores sin constructor Event. */
    function dispatchChange(input) {
        if (!input || typeof input.dispatchEvent !== 'function') { return; }
        var event = null;
        try {
            if (typeof window.Event === 'function') {
                event = new Event('change', { bubbles: true });
            }
        } catch (err) {
            event = null;
        }
        if (!event) {
            try {
                event = document.createEvent('Event');
                if (typeof event.initEvent === 'function') {
                    event.initEvent('change', true, true);
                }
            } catch (err2) {
                event = null;
            }
        }
        if (event) { input.dispatchEvent(event); }
    }

    function toast(message, kind) {
        if (window.tktMady && typeof window.tktMady.toast === 'function') {
            window.tktMady.toast(message, kind);
            return;
        }
        var node = byId('toast');
        if (!node) { return; }
        node.textContent = str(message);
        node.className = 'toast show ' + (kind === 'error' ? 'error' : 'ok');
        window.setTimeout(function () { node.className = 'toast'; }, 2500);
    }

    /* --- estados y pasos --------------------------------------------------- */

    function updateSteps(name) {
        var steps = [byId('step1'), byId('step2'), byId('step3')];
        steps.forEach(function (node) {
            if (node) { node.classList.remove('active', 'done'); }
        });
        if (name === 'empty') {
            if (steps[0]) { steps[0].classList.add('active'); }
        } else if (name === 'filled') {
            if (steps[0]) { steps[0].classList.add('done'); }
            if (steps[1]) { steps[1].classList.add('done'); }
            if (steps[2]) { steps[2].classList.add('active'); }
        } else {
            if (steps[0]) { steps[0].classList.add('done'); }
            if (steps[1]) { steps[1].classList.add('active'); }
        }
    }

    function setState(name) {
        Object.keys(stateNodes).forEach(function (key) {
            var node = stateNodes[key];
            if (node) { node.hidden = key !== name; }
        });
        updateSteps(name);
    }

    /* --- temporizador del estado de carga --------------------------------- */

    function nowMs() {
        return (window.performance && typeof window.performance.now === 'function')
            ? window.performance.now() : Date.now();
    }

    function startTimer() {
        stopTimer();
        state.startTime = nowMs();
        setText(el.loadingTimer, '0.0s');
        state.timer = window.setInterval(function () {
            setText(el.loadingTimer, ((nowMs() - state.startTime) / 1000).toFixed(1) + 's');
        }, 100);
    }

    function stopTimer() {
        if (state.timer !== null) {
            window.clearInterval(state.timer);
            state.timer = null;
        }
    }

    /* --- helpers de campos ------------------------------------------------- */

    function setSelectValue(select, value) {
        if (!select) { return; }
        var target = (value === null || value === undefined) ? '' : str(value);
        var exists = false;
        Array.prototype.forEach.call(select.options, function (option) {
            if (!exists && option.value === target && !option.disabled) { exists = true; }
        });
        select.value = exists ? target : '';
    }

    function updateSubtypes() {
        if (!el.subtipo) { return; }
        var categoriaId = intId(el.categoria.value);
        var current = str(el.subtipo.value);
        var keep = '';

        state.subtypeOptions.forEach(function (item) {
            var visible = categoriaId === null || item.categoria === categoriaId;
            item.node.hidden = !visible;
            item.node.disabled = !visible;
            if (visible && item.node.value === current) { keep = item.node.value; }
        });
        el.subtipo.value = keep;
    }

    function fechaHoraActual() {
        var fallback = str(el.fecha.getAttribute('data-fecha')) + ' · '
            + str(el.fecha.getAttribute('data-hora'));
        if (!window.Intl || typeof window.Intl.DateTimeFormat !== 'function') {
            return fallback;
        }
        try {
            var formatter = new window.Intl.DateTimeFormat('es-AR', {
                timeZone: 'America/Argentina/Buenos_Aires',
                day: '2-digit', month: '2-digit', year: 'numeric',
                hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
            });
            var parts = {};
            formatter.formatToParts(new Date()).forEach(function (part) {
                parts[part.type] = part.value;
            });
            if (parts.day && parts.month && parts.year && parts.hour !== undefined) {
                return parts.day + '/' + parts.month + '/' + parts.year
                    + ' · ' + parts.hour + ':' + parts.minute;
            }
        } catch (err) {
            /* navegador sin zona horaria de Argentina: se usa el valor del servidor */
        }
        return fallback;
    }

    function updateConfidence() {
        if (!el.confianza) { return; }
        var value = str(el.confianza.value);
        var className = 'confidence';
        if (value === 'Media') { className += ' media'; }
        if (value === 'Baja') { className += ' baja'; }
        if (el.reviewConfidence) { el.reviewConfidence.className = className; }
        setText(el.reviewConfText, 'IA · Confianza ' + value.toLowerCase());
    }

    /* --- errores de campo -------------------------------------------------- */

    var fieldTargets = {
        cliente_id: 'clienteField',
        titulo: 'field-titulo',
        categoria_id: 'field-categoria_id',
        subtipo_id: 'field-subtipo_id',
        prioridad_id: 'field-prioridad_id',
        canal_id: 'field-canal_id',
        proveedor_id: 'field-proveedor_id',
        detalle: 'field-detalle',
        confianza: 'field-confianza',
        razon: 'field-razon'
    };

    function clearFieldErrors() {
        Object.keys(fieldTargets).forEach(function (field) {
            var wrapper = byId(fieldTargets[field]);
            if (wrapper) { wrapper.classList.remove('has-error'); }
            setText(byId('err-' + field), '');
        });
    }

    function markFieldError(field, message) {
        if (!Object.prototype.hasOwnProperty.call(fieldTargets, field)) { return; }
        var wrapper = byId(fieldTargets[field]);
        if (wrapper) { wrapper.classList.add('has-error'); }
        setText(byId('err-' + field), message);
    }

    function applyFieldErrors(result) {
        var data = result && result.data;
        var fields = data && data.error && data.error.fields;
        if (!fields || typeof fields !== 'object') { return; }
        Object.keys(fields).forEach(function (field) {
            markFieldError(field, str(fields[field]));
        });
    }

    /* --- peticiones -------------------------------------------------------- */

    function postJson(url, payload) {
        var controller = (typeof window.AbortController === 'function')
            ? new window.AbortController() : null;
        var timeoutId = null;
        if (controller) {
            timeoutId = window.setTimeout(function () { controller.abort(); }, TIMEOUT_MS);
        }

        var options = {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrfToken()
            },
            body: JSON.stringify(payload)
        };
        if (controller) { options.signal = controller.signal; }

        return window.fetch(url, options).then(function (response) {
            if (timeoutId !== null) { window.clearTimeout(timeoutId); }
            return response.text().then(function (raw) {
                var data = null;
                if (raw !== '') {
                    try { data = JSON.parse(raw); } catch (err) { data = null; }
                }
                return {
                    status: response.status,
                    ok: response.ok,
                    data: data,
                    kind: data === null ? 'invalid_json' : ''
                };
            });
        }).catch(function (err) {
            if (timeoutId !== null) { window.clearTimeout(timeoutId); }
            var aborted = err && (err.name === 'AbortError' || err.name === 'TimeoutError');
            return { status: 0, ok: false, data: null, kind: aborted ? 'timeout' : 'network' };
        });
    }

    function describeError(result) {
        var data = result && result.data;
        var error = (data && data.error) || {};
        var code = str(error.code);
        var message = str(error.message);
        var status = result ? (intId(result.status) || 0) : 0;
        var kind = result ? str(result.kind) : '';

        if (status === 401 || code === 'unauthorized') {
            return { title: 'Sesión expirada', body: 'Ingresá nuevamente para continuar.', login: true };
        }
        if (status === 503 || code === 'groq_not_configured') {
            return { title: 'Falta la configuración de IA', body: 'Configurá la IA en Configuración.' };
        }
        if (status === 429 || code === 'groq_rate_limit' || code === 'rate_limit') {
            return { title: 'Límite alcanzado', body: 'Se alcanzó el límite de procesamientos. Esperá un momento y volvé a intentar.' };
        }
        if (status === 504 || code === 'groq_timeout' || kind === 'timeout') {
            return { title: 'La IA tardó demasiado', body: 'No respondió a tiempo. Probá de nuevo.' };
        }
        if (code === 'groq_auth') {
            return { title: 'Credenciales de IA inválidas', body: 'Revisá la configuración de IA e intentá de nuevo.' };
        }
        if (kind === 'network' || code === 'groq_network') {
            return { title: 'No se pudo conectar', body: 'Revisá tu conexión e intentá de nuevo.' };
        }
        if (kind === 'invalid_json' || code === 'groq_bad_json' || code === 'invalid_json') {
            return { title: 'Respuesta inesperada', body: 'No se pudo leer el resultado. Probá reprocesar.' };
        }
        if (status === 422) {
            return { title: 'Revisá los datos', body: message || 'Hay campos que necesitás corregir.' };
        }
        if (status === 400) {
            return { title: 'Solicitud inválida', body: message || 'Revisá el texto e intentá de nuevo.' };
        }
        if (status >= 500) {
            return { title: 'Error del servicio', body: 'No se pudo completar la operación. Intentá nuevamente.' };
        }
        return { title: 'No se pudo completar', body: message || 'Intentá de nuevo en unos segundos.' };
    }

    function showError(result) {
        var info = describeError(result);
        setText(el.errorTitle, info.title);
        setText(el.errorBody, info.body);
        setState('error');
        if (info.login) {
            window.location.href = LOGIN_URL;
        }
    }

    /* --- render del resultado ---------------------------------------------- */

    function renderFilled(sugerencia) {
        state.sugerencia = sugerencia;

        el.titulo.value = str(sugerencia.titulo);
        el.detalle.value = str(sugerencia.detalle);
        el.razon.value = str(sugerencia.razon);

        setSelectValue(el.categoria, sugerencia.categoria_id);
        updateSubtypes();
        setSelectValue(el.subtipo, sugerencia.subtipo_id);
        setSelectValue(el.prioridad, sugerencia.prioridad_id);
        setSelectValue(el.canal, sugerencia.canal_id);
        setSelectValue(el.proveedor, sugerencia.proveedor_id);
        setSelectValue(el.confianza, sugerencia.confianza || 'Media');
        updateConfidence();

        el.fecha.value = fechaHoraActual();
        setText(el.reviewTitle, el.titulo.value);
        clearFieldErrors();
        setState('filled');
    }

    /* --- acciones ---------------------------------------------------------- */

    function puedeProcesar() {
        return intId(el.clienteId.value) !== null && el.texto.value.trim().length >= MIN_CHARS;
    }

    function refreshProcessButton() {
        if (el.btnProcess) { el.btnProcess.disabled = !puedeProcesar() || state.busy; }
    }

    function setBusy(busy) {
        state.busy = busy;
        ['btnProcess', 'btnAgain', 'btnReset', 'btnSave'].forEach(function (key) {
            if (el[key]) { el[key].disabled = busy; }
        });
        if (el.btnProcess) { el.btnProcess.disabled = busy || !puedeProcesar(); }
    }

    function procesar() {
        // Guard de doble clic: se fija de forma sincrónica, antes de cualquier
        // await, para que la primera pulsación siempre arranque el proceso.
        if (state.busy || !puedeProcesar()) { return; }
        state.busy = true;

        var clienteId = intId(el.clienteId.value);
        var texto = el.texto.value.trim();
        state.texto = texto;

        setBusy(true);
        clearFieldErrors();
        setState('loading');
        startTimer();

        postJson('api/quick_ticket.php', { cliente_id: clienteId, texto: texto })
            .then(function (result) {
                stopTimer();
                setBusy(false);
                if (result.status === 401) { window.location.href = LOGIN_URL; return; }
                if (!result.ok || !result.data || result.data.ok !== true || !result.data.sugerencia) {
                    applyFieldErrors(result);
                    showError(result);
                    return;
                }
                renderFilled(result.data.sugerencia);
            });
    }

    function guardar() {
        if (state.busy) { return; }
        clearFieldErrors();

        var clienteId = intId(el.clienteId.value);
        var titulo = str(el.titulo.value).trim();
        if (clienteId === null || titulo.length < 3 || titulo.length > 150) {
            if (clienteId === null) { markFieldError('cliente_id', 'Seleccioná un cliente válido.'); }
            if (titulo.length < 3 || titulo.length > 150) {
                markFieldError('titulo', 'El título debe tener entre 3 y 150 caracteres.');
            }
            toast('Revisá los campos marcados.', 'error');
            return;
        }

        var payload = {
            modo: 'rapido',
            cliente_id: clienteId,
            titulo: titulo,
            detalle: str(el.detalle.value).trim(),
            categoria_id: intId(el.categoria.value),
            subtipo_id: intId(el.subtipo.value),
            proveedor_id: intId(el.proveedor.value),
            canal_id: intId(el.canal.value),
            prioridad_id: intId(el.prioridad.value),
            confianza: str(el.confianza.value),
            razon: str(el.razon.value).trim()
        };

        setBusy(true);
        postJson('api/save_ticket.php', payload).then(function (result) {
            setBusy(false);
            if (result.status === 401) { window.location.href = LOGIN_URL; return; }
            if (!result.ok || !result.data || result.data.ok !== true) {
                if (result.status === 422 || (result.data && result.data.error
                    && str(result.data.error.code) === 'validation')) {
                    applyFieldErrors(result);
                    toast('Revisá los campos marcados.', 'error');
                } else {
                    showError(result);
                }
                return;
            }
            var ticket = (result.data && result.data.ticket) || {};
            toast('Ticket ' + str(ticket.id) + ' guardado correctamente.', 'ok');
            resetForm(true);
        });
    }

    function resetForm(clearClient) {
        stopTimer();
        state.texto = '';
        state.sugerencia = null;
        el.texto.value = '';

        if (clearClient) {
            el.clienteId.value = '';
            var select = document.querySelector('#cliente-picker .cp-native');
            if (select) { select.value = ''; }
            setText(byId('cliente_nombre'), 'Seleccionar cliente');
            // El reset también notifica el cambio para recalcular el botón.
            dispatchChange(el.clienteId);
        }

        el.titulo.value = '';
        el.detalle.value = '';
        el.razon.value = '';
        el.fecha.value = '';
        setSelectValue(el.subtipo, '');
        setSelectValue(el.confianza, 'Media');
        updateConfidence();
        clearFieldErrors();
        setState('empty');
        refreshProcessButton();
    }

    /* --- arranque ---------------------------------------------------------- */

    onReady(function () {
        el = {
            clienteId: byId('cliente_id'),
            texto: byId('texto'),
            btnProcess: byId('btnProcess'),
            btnRetry: byId('btnRetry'),
            btnAgain: byId('btnProcessAgain'),
            btnReset: byId('btnReset'),
            btnSave: byId('btnSave'),
            loadingTimer: byId('loadingTimer'),
            errorTitle: byId('errorTitle'),
            errorBody: byId('errorBody'),
            reviewTitle: byId('reviewTitle'),
            reviewConfidence: byId('reviewConfidence'),
            reviewConfText: byId('reviewConfText'),
            titulo: byId('rvTitulo'),
            categoria: byId('rvCategoria'),
            subtipo: byId('rvSubtipo'),
            prioridad: byId('rvPrioridad'),
            canal: byId('rvCanal'),
            proveedor: byId('rvProveedor'),
            fecha: byId('rvFecha'),
            detalle: byId('rvDetalle'),
            confianza: byId('rvConfianza'),
            razon: byId('rvRazon')
        };
        stateNodes = {
            empty: byId('stateEmpty'),
            loading: byId('stateLoading'),
            error: byId('stateError'),
            filled: byId('stateFilled')
        };

        if (el.subtipo) {
            Array.prototype.forEach.call(el.subtipo.options, function (option) {
                if (option.value !== '') {
                    state.subtypeOptions.push({
                        node: option,
                        categoria: intId(option.getAttribute('data-categoria'))
                    });
                }
            });
        }

        if (typeof window.initClientPicker === 'function') {
            state.picker = window.initClientPicker({
                root: '#cliente-picker',
                hiddenInput: '#cliente_id',
                display: '#cliente_nombre',
                recentUrl: 'api/get_clients.php?recent=1',
                allUrl: 'api/get_clients.php'
            });
        }
        refreshProcessButton();

        el.clienteId.addEventListener('change', refreshProcessButton);
        el.texto.addEventListener('input', refreshProcessButton);
        el.btnProcess.addEventListener('click', procesar);
        el.btnRetry.addEventListener('click', procesar);
        el.btnAgain.addEventListener('click', procesar);
        el.btnReset.addEventListener('click', function () { resetForm(false); });
        el.btnSave.addEventListener('click', guardar);
        el.categoria.addEventListener('change', updateSubtypes);
        el.confianza.addEventListener('change', updateConfidence);
        el.titulo.addEventListener('input', function () { setText(el.reviewTitle, el.titulo.value); });

        // Al volver desde la caché del navegador (Atrás/Adelante) puede
        // quedar un spinner o un botón deshabilitado de un request previo.
        window.addEventListener('pageshow', function (event) {
            if (event && event.persisted) {
                stopTimer();
                state.busy = false;
                setBusy(false);
                setState(state.sugerencia ? 'filled' : 'empty');
            }
            refreshProcessButton();
        });
        window.addEventListener('focus', refreshProcessButton);
        el.clienteId.addEventListener('focus', refreshProcessButton);
        el.texto.addEventListener('focus', refreshProcessButton);

        updateSubtypes();
        updateConfidence();
        setState('empty');
        refreshProcessButton();
    });
}());
