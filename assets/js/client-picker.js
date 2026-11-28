/*
 * tkt Mady — client picker (WP-21).
 * Vanilla JS, sin dependencias. Uso:
 *   window.initClientPicker({
 *     root: '#cliente-picker',
 *     hiddenInput: '#cliente_id',
 *     display: '#cliente_nombre',
 *     recentUrl: 'api/get_clients.php?recent=1',
 *     allUrl: 'api/get_clients.php',
 *     initial: 1
 *   });
 */

(function () {
    'use strict';

    var RECENT_KEY = 'tktmady_recent_clients';
    var RECENT_LIMIT = 8;
    var DEBOUNCE_MS = 250;
    var HTTP_TIMEOUT_MS = 12000;
    var instanceCounter = 0;

    /**
     * Dispara un evento change con burbujeo. Si el constructor Event no está
     * disponible (o falla), se usa document.createEvent como fallback.
     */
    function dispatchChange(input) {
        if (!input || typeof input.dispatchEvent !== 'function') {
            return;
        }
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
        if (event) {
            input.dispatchEvent(event);
        }
    }

    function nextId(prefix) {
        instanceCounter += 1;
        return 'cp-' + prefix + '-' + instanceCounter;
    }

    function toElement(value) {
        if (!value) {
            return null;
        }
        if (typeof value === 'string') {
            var found = null;
            try {
                found = document.querySelector(value);
            } catch (err) {
                found = null;
            }
            return found || document.getElementById(value);
        }
        return value.nodeType === 1 ? value : null;
    }

    function isClient(value) {
        return !!value && typeof value === 'object'
            && (typeof value.id === 'number' || typeof value.id === 'string')
            && parseInt(String(value.id), 10) > 0
            && typeof value.nombre === 'string'
            && value.nombre.trim() !== '';
    }

    function normalize(value) {
        return {
            id: parseInt(String(value.id), 10),
            nombre: value.nombre,
            ultima_vez_usado: typeof value.ultima_vez_usado === 'string' ? value.ultima_vez_usado : ''
        };
    }

    function readLocalRecent() {
        try {
            var raw = window.localStorage.getItem(RECENT_KEY);
            if (!raw) {
                return [];
            }
            var parsed = JSON.parse(raw);
            if (!Array.isArray(parsed)) {
                return [];
            }
            return parsed.filter(isClient).slice(0, RECENT_LIMIT).map(normalize);
        } catch (err) {
            return [];
        }
    }

    function writeLocalRecent(clients) {
        try {
            window.localStorage.setItem(RECENT_KEY, JSON.stringify(clients.slice(0, RECENT_LIMIT)));
        } catch (err) {
            /* almacenamiento no disponible: el picker sigue funcionando */
        }
    }

    function mergeRecent(server, local) {
        var seen = Object.create(null);
        var result = [];
        function add(candidate) {
            var client;
            if (!isClient(candidate)) {
                return;
            }
            client = normalize(candidate);
            if (seen[client.id]) {
                return;
            }
            seen[client.id] = true;
            result.push(client);
        }
        (server || []).forEach(add);
        (local || []).forEach(add);
        return result.slice(0, RECENT_LIMIT);
    }

    function nowSql() {
        var date = new Date();
        function pad(value) {
            return value < 10 ? '0' + value : String(value);
        }
        return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate())
            + ' ' + pad(date.getHours()) + ':' + pad(date.getMinutes()) + ':' + pad(date.getSeconds());
    }

    function redirectToLogin() {
        window.location.href = 'index.php';
    }

    function httpJson(url) {
        var controller = (typeof window.AbortController === 'function')
            ? new window.AbortController() : null;
        var timeoutId = null;
        var options = {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        };
        if (controller) {
            options.signal = controller.signal;
            timeoutId = window.setTimeout(function () {
                controller.abort();
            }, HTTP_TIMEOUT_MS);
        }

        function clearTimer() {
            if (timeoutId !== null) {
                window.clearTimeout(timeoutId);
                timeoutId = null;
            }
        }

        return window.fetch(url, options).then(function (response) {
            clearTimer();
            if (response.status === 401) {
                redirectToLogin();
                var authError = new Error('session_expired');
                authError.auth = true;
                throw authError;
            }
            if (!response.ok) {
                throw new Error('http_' + response.status);
            }
            return response.json();
        }).then(function (data) {
            clearTimer();
            if (!data || data.ok !== true || !Array.isArray(data.clientes)) {
                throw new Error('bad_payload');
            }
            return data.clientes.filter(isClient).map(normalize);
        }).catch(function (err) {
            // Cubre tanto errores HTTP/JSON como la eliminación por timeout.
            // En caso de abort el caller cae a los recientes locales.
            clearTimer();
            throw err;
        });
    }

    function debounce(fn, wait) {
        var timer = null;
        return function () {
            var context = this;
            var args = arguments;
            if (timer !== null) {
                window.clearTimeout(timer);
            }
            timer = window.setTimeout(function () {
                timer = null;
                fn.apply(context, args);
            }, wait);
        };
    }

    function shortDate(value) {
        if (typeof value !== 'string' || value.length < 10) {
            return '';
        }
        var parts = value.slice(0, 10).split('-');
        return parts.length === 3 ? parts[2] + '/' + parts[1] : '';
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    window.initClientPicker = function (opts) {
        opts = opts || {};

        var root = toElement(opts.root);
        if (!root) {
            return { refresh: function () {} };
        }

        var hiddenInput = toElement(opts.hiddenInput || opts.inputId);
        var display = toElement(opts.display);
        var nativeSelect = root.querySelector('.cp-native');
        var trigger = root.querySelector('.cp-trigger');
        var triggerValue = trigger ? trigger.querySelector('.cp-value') : null;
        var recentUrl = opts.recentUrl || 'api/get_clients.php?recent=1';
        var allUrl = opts.allUrl || String(recentUrl).split('?')[0];

        var state = {
            selectedId: 0,
            selectedName: '',
            all: [],
            recent: [],
            panel: null,
            modal: null,
            bodyOverflow: ''
        };

        var initial = opts.initial;
        if ((initial === undefined || initial === null || initial === '') && hiddenInput) {
            initial = hiddenInput.value;
        }
        if (initial && typeof initial === 'object') {
            state.selectedId = parseInt(String(initial.id), 10) || 0;
            state.selectedName = typeof initial.nombre === 'string' ? initial.nombre : '';
        } else if (initial !== undefined && initial !== null && initial !== '') {
            state.selectedId = parseInt(String(initial), 10) || 0;
        }
        // El valor inicial del servidor debe quedar reflejado en el hidden,
        // venga como id o como objeto {id, nombre}.
        if (hiddenInput && state.selectedId) {
            hiddenInput.value = String(state.selectedId);
        }

        function findIn(list, id) {
            var found = null;
            (list || []).forEach(function (client) {
                if (client.id === id) {
                    found = client;
                }
            });
            return found;
        }

        function findOption(id) {
            if (!nativeSelect) {
                return null;
            }
            for (var i = 0; i < nativeSelect.options.length; i += 1) {
                if (nativeSelect.options[i].value === String(id)) {
                    return nativeSelect.options[i];
                }
            }
            return null;
        }

        function ensurePlaceholder() {
            if (!nativeSelect || (nativeSelect.options.length && nativeSelect.options[0].value === '')) {
                return;
            }
            var placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Seleccionar cliente';
            nativeSelect.insertBefore(placeholder, nativeSelect.options[0] || null);
        }

        function ensureOption(client) {
            if (!nativeSelect || !isClient(client) || findOption(client.id)) {
                return;
            }
            var option = document.createElement('option');
            option.value = String(client.id);
            option.textContent = client.nombre;
            nativeSelect.appendChild(option);
        }

        function populateSelect(clients) {
            if (!nativeSelect) {
                return;
            }
            ensurePlaceholder();
            (clients || []).forEach(function (client) {
                var option = findOption(client.id);
                if (option) {
                    if (option.textContent !== client.nombre) {
                        option.textContent = client.nombre;
                    }
                } else {
                    ensureOption(client);
                }
            });
            if (state.selectedId) {
                nativeSelect.value = String(state.selectedId);
            }
        }

        function setVisible(name) {
            if (display) {
                display.textContent = name;
            }
            if (triggerValue) {
                triggerValue.textContent = name;
            }
        }

        function rememberRecent(client) {
            var item = normalize(client);
            if (!item.ultima_vez_usado) {
                item.ultima_vez_usado = nowSql();
            }
            writeLocalRecent(mergeRecent([item], readLocalRecent()));
            state.recent = mergeRecent([item], state.recent);
        }

        function applySelection(client) {
            state.selectedId = client.id;
            state.selectedName = client.nombre;
            if (hiddenInput) {
                hiddenInput.value = String(client.id);
            }
            ensureOption(client);
            if (nativeSelect) {
                nativeSelect.value = String(client.id);
            }
            setVisible(client.nombre);
            rememberRecent(client);
            dispatchChange(hiddenInput);
        }

        function showLoading(container, text) {
            container.textContent = '';
            var box = el('div', 'cp-empty cp-loading', text || 'Cargando clientes…');
            box.setAttribute('role', 'status');
            container.appendChild(box);
        }

        function showMessage(container, text) {
            container.textContent = '';
            container.appendChild(el('div', 'cp-empty', text));
        }

        function makeList(items, onPick, emptyText) {
            var list = el('ul', 'cp-list');
            list.setAttribute('role', 'listbox');
            if (!items || !items.length) {
                list.appendChild(el('li', 'cp-empty', emptyText || 'No se encontraron clientes.'));
                return list;
            }
            items.forEach(function (client) {
                var item = el('li');
                item.setAttribute('role', 'presentation');
                var button = el('button', 'cp-item');
                button.type = 'button';
                button.setAttribute('role', 'option');
                button.setAttribute('aria-selected', client.id === state.selectedId ? 'true' : 'false');
                if (client.id === state.selectedId) {
                    button.classList.add('is-selected');
                }
                button.appendChild(el('span', 'cp-name', client.nombre));
                var when = shortDate(client.ultima_vez_usado);
                if (when) {
                    button.appendChild(el('span', 'cp-meta', when));
                }
                button.addEventListener('click', function () {
                    onPick(client);
                });
                item.appendChild(button);
                list.appendChild(item);
            });
            return list;
        }

        /* --- panel de recientes (mobile) ---------------------------------- */

        function ensurePanel() {
            if (state.panel) {
                return state.panel;
            }
            var panel = el('div', 'cp-panel');
            panel.id = nextId('panel');
            panel.hidden = true;
            panel.setAttribute('role', 'group');
            panel.setAttribute('aria-label', 'Clientes recientes');
            root.appendChild(panel);
            state.panel = panel;
            return panel;
        }

        function closePanel() {
            if (state.panel) {
                state.panel.hidden = true;
            }
            if (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
            }
        }

        function renderPanel(recent) {
            var panel = ensurePanel();
            panel.textContent = '';
            panel.appendChild(el('div', 'cp-group-title', 'Recientes'));
            panel.appendChild(makeList(recent, function (client) {
                applySelection(client);
                closePanel();
            }, 'Todavía no hay clientes recientes.'));
            var more = el('button', 'btn ghost cp-more', '+ Ver todos');
            more.type = 'button';
            more.addEventListener('click', openModal);
            panel.appendChild(more);
            panel.hidden = false;
        }

        function openPanel() {
            var panel = ensurePanel();
            panel.hidden = false;
            if (trigger) {
                trigger.setAttribute('aria-expanded', 'true');
            }
            showLoading(panel, 'Cargando clientes…');
            httpJson(recentUrl).then(function (serverRecent) {
                var merged = mergeRecent(serverRecent, readLocalRecent());
                state.recent = merged;
                renderPanel(merged);
            }).catch(function (err) {
                if (err && err.auth) {
                    return;
                }
                var local = readLocalRecent();
                state.recent = local;
                renderPanel(local);
            });
        }

        /* --- modal full-screen con buscador -------------------------------- */

        function renderModalList(clients) {
            var modal = state.modal;
            if (!modal) {
                return;
            }
            modal.listWrap.textContent = '';
            modal.listWrap.appendChild(makeList(clients, function (client) {
                applySelection(client);
                closeModal();
            }, 'No se encontraron clientes.'));
        }

        function onModalKeydown(event) {
            var modal = state.modal;
            if (!modal || modal.root.hidden) {
                return;
            }
            if (event.key === 'Escape' || event.key === 'Esc') {
                event.preventDefault();
                closeModal();
                return;
            }
            if (event.key !== 'Tab') {
                return;
            }
            var focusables = [];
            var nodes = modal.panel.querySelectorAll('button, input, select, textarea, a[href]');
            for (var i = 0; i < nodes.length; i += 1) {
                if (!nodes[i].disabled && nodes[i].offsetParent !== null) {
                    focusables.push(nodes[i]);
                }
            }
            if (!focusables.length) {
                return;
            }
            var first = focusables[0];
            var last = focusables[focusables.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }

        function closeModal() {
            var modal = state.modal;
            if (!modal || modal.root.hidden) {
                return;
            }
            modal.root.hidden = true;
            document.body.style.overflow = state.bodyOverflow;
            document.removeEventListener('keydown', onModalKeydown, true);
            if (modal.lastFocus && typeof modal.lastFocus.focus === 'function') {
                modal.lastFocus.focus();
            }
        }

        function ensureModal() {
            if (state.modal) {
                return state.modal;
            }
            var modalRoot = el('div', 'modal cp-modal');
            modalRoot.hidden = true;

            var backdrop = el('div', 'modal-backdrop');
            backdrop.setAttribute('data-close', '');
            backdrop.addEventListener('click', closeModal);

            var panel = el('div', 'modal-panel cp-modal-panel');
            panel.setAttribute('role', 'dialog');
            panel.setAttribute('aria-modal', 'true');
            var titleId = nextId('title');
            panel.setAttribute('aria-labelledby', titleId);

            var head = el('div', 'modal-head');
            var title = el('h2', null, 'Seleccionar cliente');
            title.id = titleId;
            var closeBtn = el('button', 'btn ghost cp-close', 'Cerrar');
            closeBtn.type = 'button';
            closeBtn.setAttribute('aria-label', 'Cerrar selección de clientes');
            closeBtn.addEventListener('click', closeModal);
            head.appendChild(title);
            head.appendChild(closeBtn);

            var search = el('input', 'cp-search');
            search.type = 'search';
            search.placeholder = 'Buscar cliente…';
            search.setAttribute('aria-label', 'Buscar cliente');
            search.autocomplete = 'off';

            var listWrap = el('div', 'cp-modal-list');
            listWrap.setAttribute('aria-live', 'polite');

            panel.appendChild(head);
            panel.appendChild(search);
            panel.appendChild(listWrap);
            modalRoot.appendChild(backdrop);
            modalRoot.appendChild(panel);
            document.body.appendChild(modalRoot);

            var modal = {
                root: modalRoot,
                panel: panel,
                search: search,
                listWrap: listWrap,
                lastFocus: null,
                sequence: 0
            };
            state.modal = modal;

            search.addEventListener('input', debounce(function () {
                var query = search.value.trim();
                if (query === '') {
                    renderModalList(state.all);
                    return;
                }
                var sequence = ++modal.sequence;
                showLoading(listWrap, 'Buscando clientes…');
                var url = allUrl + (allUrl.indexOf('?') >= 0 ? '&' : '?') + 'q=' + encodeURIComponent(query);
                httpJson(url).then(function (clients) {
                    if (sequence !== modal.sequence || modal.root.hidden) {
                        return;
                    }
                    renderModalList(clients);
                }).catch(function (err) {
                    if (err && err.auth) {
                        return;
                    }
                    if (sequence !== modal.sequence || modal.root.hidden) {
                        return;
                    }
                    showMessage(listWrap, 'No se pudieron cargar los clientes.');
                });
            }, DEBOUNCE_MS));

            return modal;
        }

        function openModal() {
            var modal = ensureModal();
            modal.lastFocus = document.activeElement;
            modal.root.hidden = false;
            state.bodyOverflow = document.body.style.overflow || '';
            document.body.style.overflow = 'hidden';
            closePanel();
            modal.search.value = '';
            modal.sequence += 1;
            showLoading(modal.listWrap, 'Cargando clientes…');
            document.addEventListener('keydown', onModalKeydown, true);
            window.setTimeout(function () {
                modal.search.focus();
            }, 0);

            if (state.all.length) {
                renderModalList(state.all);
                return;
            }
            httpJson(allUrl).then(function (clients) {
                state.all = clients;
                populateSelect(clients);
                if (!modal.root.hidden) {
                    renderModalList(clients);
                }
                if (!state.selectedName) {
                    var current = findIn(clients, state.selectedId);
                    if (current) {
                        setVisible(current.nombre);
                    }
                }
            }).catch(function (err) {
                if (err && err.auth) {
                    return;
                }
                if (!modal.root.hidden) {
                    showMessage(modal.listWrap, 'No se pudieron cargar los clientes.');
                }
            });
        }

        /* --- eventos y arranque -------------------------------------------- */

        if (trigger) {
            var panel = ensurePanel();
            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');
            trigger.setAttribute('aria-controls', panel.id);
            trigger.addEventListener('click', function (event) {
                event.preventDefault();
                if (state.panel && !state.panel.hidden) {
                    closePanel();
                } else {
                    openPanel();
                }
            });
        }

        if (nativeSelect) {
            nativeSelect.addEventListener('change', function () {
                var id = parseInt(nativeSelect.value, 10);
                if (!id) {
                    state.selectedId = 0;
                    state.selectedName = '';
                    if (hiddenInput) {
                        hiddenInput.value = '';
                    }
                    setVisible('Seleccionar cliente');
                    dispatchChange(hiddenInput);
                    return;
                }
                var client = findIn(state.all, id) || findIn(state.recent, id);
                if (!client && nativeSelect.selectedIndex >= 0) {
                    client = {
                        id: id,
                        nombre: nativeSelect.options[nativeSelect.selectedIndex].textContent,
                        ultima_vez_usado: ''
                    };
                }
                if (client) {
                    applySelection(client);
                }
            });
        }

        document.addEventListener('click', function (event) {
            if (state.panel && !state.panel.hidden && !root.contains(event.target)) {
                closePanel();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape' && event.key !== 'Esc') {
                return;
            }
            if (state.modal && !state.modal.root.hidden) {
                return;
            }
            if (state.panel && !state.panel.hidden) {
                closePanel();
                if (trigger) {
                    trigger.focus();
                }
            }
        });

        if (state.selectedId && state.selectedName) {
            ensureOption({ id: state.selectedId, nombre: state.selectedName, ultima_vez_usado: '' });
            setVisible(state.selectedName);
        }

        function loadAll() {
            return httpJson(allUrl).then(function (clients) {
                state.all = clients;
                populateSelect(clients);
                if (!state.selectedName) {
                    var current = findIn(clients, state.selectedId);
                    if (current) {
                        setVisible(current.nombre);
                    }
                }
                return clients;
            });
        }

        loadAll().catch(function (err) {
            if (err && err.auth) {
                return;
            }
            var local = readLocalRecent();
            state.recent = local;
            if (local.length) {
                ensurePlaceholder();
                local.forEach(ensureOption);
            }
        });

        // El valor inicial también se notifica: ningún consumidor debe quedar
        // con el botón deshabilitado por no haber recibido el change inicial.
        dispatchChange(hiddenInput);

        return {
            refresh: function () {
                state.all = [];
                return loadAll();
            }
        };
    };
}());
