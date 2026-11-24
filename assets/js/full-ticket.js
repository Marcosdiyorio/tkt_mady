/*
 * tkt Mady — carga completa (WP-41).
 * Filtra subtipos por categoría, envía el formulario como JSON y muestra errores.
 * Vanilla JS, sin dependencias, sin logging de depuración.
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

    onReady(function () {
        var form = document.getElementById('ticketForm');
        if (!form) {
            return;
        }

        var pickerRoot = document.getElementById('cliente-picker');
        var clienteInput = document.getElementById('cliente_id');
        var clienteSelect = pickerRoot ? pickerRoot.querySelector('.cp-native') : null;
        var categoria = document.getElementById('categoria_id');
        var subtipo = document.getElementById('subtipo_id');
        var proveedor = document.getElementById('proveedor_id');
        var canal = document.getElementById('canal_id');
        var prioridad = document.getElementById('prioridad_id');
        var estado = document.getElementById('estado_id');
        var fecha = document.getElementById('fecha');
        var hora = document.getElementById('hora');
        var titulo = document.getElementById('titulo');
        var detalle = document.getElementById('detalle');
        var resolucion = document.getElementById('fecha_resolucion');
        var formError = document.getElementById('ccFormError');
        var submitButtons = form.querySelectorAll('[data-accion]');
        var pendingAction = 'guardar';
        var sending = false;

        /* --- client picker ------------------------------------------------- */

        if (window.initClientPicker && pickerRoot && clienteInput) {
            var initialId = parseInt(clienteInput.value, 10) || 0;
            var initialName = '';
            if (clienteSelect && clienteSelect.selectedIndex >= 0) {
                var currentOption = clienteSelect.options[clienteSelect.selectedIndex];
                if (currentOption && currentOption.value) {
                    initialName = currentOption.textContent;
                }
            }
            window.initClientPicker({
                root: pickerRoot,
                hiddenInput: clienteInput,
                recentUrl: 'api/get_clients.php?recent=1',
                allUrl: 'api/get_clients.php',
                initial: initialId && initialName ? { id: initialId, nombre: initialName } : null
            });
        }

        /* --- subtipos filtrados por categoría ------------------------------ */

        function filterSubtipos() {
            if (!categoria || !subtipo) {
                return;
            }
            var categoriaId = categoria.value;
            var selectedIndex = subtipo.selectedIndex;
            var selectedOption = selectedIndex >= 0 ? subtipo.options[selectedIndex] : null;
            var selectedCategoria = selectedOption && selectedOption.value
                ? (selectedOption.getAttribute('data-categoria') || '')
                : '';

            Array.prototype.forEach.call(subtipo.options, function (option) {
                var match = !option.value || option.getAttribute('data-categoria') === categoriaId;
                option.hidden = !match;
                option.disabled = !match;
            });

            // Al cambiar de categoría se descarta un subtipo que ya no aplica.
            // En edición el subtipo vigente comparte categoría y se conserva.
            if (selectedCategoria && selectedCategoria !== categoriaId) {
                subtipo.value = '';
            }
        }

        if (categoria) {
            categoria.addEventListener('change', filterSubtipos);
        }
        filterSubtipos();

        /* --- fecha de resolución según estado final ------------------------ */

        var today = form.getAttribute('data-today') || '';

        function estadoEsFinal() {
            if (!estado || estado.selectedIndex < 0) {
                return false;
            }
            var option = estado.options[estado.selectedIndex];
            return !!option && option.getAttribute('data-final') === '1';
        }

        function syncResolucion() {
            if (!resolucion) {
                return;
            }
            var field = resolucion.closest ? resolucion.closest('.field') : null;
            if (field) {
                field.classList.toggle('cc-final', estadoEsFinal());
            }
            if (estadoEsFinal() && !resolucion.value) {
                resolucion.value = today;
                resolucion.setAttribute('data-auto', '1');
            } else if (!estadoEsFinal() && resolucion.getAttribute('data-auto') === '1') {
                resolucion.value = '';
                resolucion.removeAttribute('data-auto');
            }
        }

        if (estado) {
            estado.addEventListener('change', syncResolucion);
        }
        if (resolucion) {
            // Un valor escrito por el usuario deja de ser "automático".
            resolucion.addEventListener('input', function () {
                resolucion.removeAttribute('data-auto');
            });
        }
        syncResolucion();

        /* --- errores -------------------------------------------------------- */

        function fieldWrap(input) {
            return input && input.closest ? input.closest('.field') : null;
        }

        function clearErrors() {
            Array.prototype.forEach.call(form.querySelectorAll('.field .error'), function (node) {
                node.textContent = '';
                node.hidden = true;
            });
            Array.prototype.forEach.call(form.querySelectorAll('.has-error'), function (node) {
                node.classList.remove('has-error');
            });
            if (formError) {
                formError.textContent = '';
                formError.hidden = true;
            }
        }

        function setFieldError(name, message) {
            var node = document.getElementById('err-' + name);
            if (node) {
                node.textContent = String(message);
                node.hidden = false;
            }
            var input = document.getElementById(name);
            var wrap = fieldWrap(input);
            if (wrap) {
                wrap.classList.add('has-error');
            }
        }

        function showFormError(message) {
            if (!formError) {
                return;
            }
            formError.textContent = String(message);
            formError.hidden = false;
        }

        /* --- construcción del payload -------------------------------------- */

        function intOrNull(value) {
            if (value === null || value === undefined || String(value) === '') {
                return null;
            }
            var number = parseInt(String(value), 10);
            return isNaN(number) ? null : number;
        }

        function textOrNull(value) {
            if (value === null || value === undefined) {
                return null;
            }
            var text = String(value);
            return text === '' ? null : text;
        }

        function buildPayload() {
            var data = {
                fecha: fecha ? fecha.value : '',
                hora: hora ? hora.value : '',
                cliente_id: intOrNull(clienteInput ? clienteInput.value : ''),
                categoria_id: intOrNull(categoria ? categoria.value : ''),
                subtipo_id: intOrNull(subtipo ? subtipo.value : ''),
                proveedor_id: intOrNull(proveedor ? proveedor.value : ''),
                canal_id: intOrNull(canal ? canal.value : ''),
                prioridad_id: intOrNull(prioridad ? prioridad.value : ''),
                estado_id: intOrNull(estado ? estado.value : ''),
                titulo: titulo ? titulo.value : '',
                detalle: textOrNull(detalle ? detalle.value : ''),
                fecha_resolucion: textOrNull(resolucion ? resolucion.value : '')
            };

            if (form.getAttribute('data-modo') === 'editar') {
                data.id = form.getAttribute('data-ticket-id') || '';
            } else {
                data.modo = 'completo';
            }
            return data;
        }

        function csrfToken() {
            var field = form.querySelector('input[name="_csrf"]');
            if (field && field.value) {
                return field.value;
            }
            var meta = document.querySelector('meta[name="csrf-token"]');
            return meta ? (meta.getAttribute('content') || '') : '';
        }

        function redirect(url, delay) {
            window.setTimeout(function () {
                window.location.href = url;
            }, delay || 0);
        }

        function notify(message, type) {
            if (window.tktMady && typeof window.tktMady.toast === 'function') {
                window.tktMady.toast(message, type);
            }
        }

        /* --- reset del formulario ("Guardar y nuevo") ---------------------- */

        function resetForNew() {
            clearErrors();

            if (fecha) { fecha.value = form.getAttribute('data-today') || ''; }
            if (hora) { hora.value = form.getAttribute('data-now') || ''; }

            if (clienteSelect) {
                clienteSelect.value = '';
                try {
                    clienteSelect.dispatchEvent(new Event('change', { bubbles: true }));
                } catch (err) {
                    // El valor del select ya quedó vacío; el picker se ajusta solo.
                }
            }
            if (clienteInput) { clienteInput.value = ''; }
            if (categoria) { categoria.value = ''; }
            if (subtipo) { subtipo.value = ''; }
            filterSubtipos();
            if (proveedor) { proveedor.value = ''; }
            if (canal) { canal.value = form.getAttribute('data-default-canal') || ''; }
            if (prioridad) { prioridad.value = form.getAttribute('data-default-prioridad') || ''; }
            if (estado) { estado.value = form.getAttribute('data-default-estado') || ''; }
            if (titulo) { titulo.value = ''; }
            if (detalle) { detalle.value = ''; }
            if (resolucion) {
                resolucion.value = '';
                resolucion.removeAttribute('data-auto');
            }
            syncResolucion();
            if (titulo && typeof titulo.focus === 'function') { titulo.focus(); }
        }

        /* --- respuesta y errores ------------------------------------------- */

        function handleError(status, data) {
            var error = data && data.error ? data.error : {};
            var message = typeof error.message === 'string' && error.message !== ''
                ? error.message
                : 'No se pudo guardar el ticket. Intentá nuevamente.';

            if (status === 401) {
                showFormError('Tu sesión expiró. Ingresá nuevamente para continuar.');
                notify('Sesión expirada.', 'error');
                redirect('index.php', 1000);
                return;
            }
            if (status === 403) {
                showFormError('No tenés permisos para realizar esta acción.');
                notify('Acceso denegado.', 'error');
                return;
            }
            if (status === 404) {
                showFormError('No existe el ticket solicitado.');
                notify('Ticket no encontrado.', 'error');
                redirect('dashboard.php', 1200);
                return;
            }
            if (status === 422) {
                var fields = error.fields && typeof error.fields === 'object' ? error.fields : {};
                Object.keys(fields).forEach(function (name) {
                    setFieldError(name, fields[name]);
                });
                showFormError(message);
                notify(message, 'error');
                var first = form.querySelector('.has-error input, .has-error select, .has-error textarea');
                if (first && typeof first.focus === 'function') { first.focus(); }
                return;
            }
            showFormError(message);
            notify(message, 'error');
        }

        /* --- envío ----------------------------------------------------------- */

        Array.prototype.forEach.call(submitButtons, function (button) {
            button.addEventListener('click', function () {
                pendingAction = button.getAttribute('data-accion') || 'guardar';
            });
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (sending) {
                return;
            }

            var action = pendingAction;
            if (event.submitter && typeof event.submitter.getAttribute === 'function') {
                var fromSubmitter = event.submitter.getAttribute('data-accion');
                if (fromSubmitter) { action = fromSubmitter; }
            }

            clearErrors();
            if (clienteInput && !intOrNull(clienteInput.value)) {
                setFieldError('cliente_id', 'Seleccioná un cliente.');
                showFormError('Revisá los campos marcados.');
                return;
            }

            var esEdicion = form.getAttribute('data-modo') === 'editar';
            var url = esEdicion ? 'api/update_ticket.php' : 'api/save_ticket.php';
            var body = buildPayload();

            sending = true;
            Array.prototype.forEach.call(submitButtons, function (button) {
                button.disabled = true;
            });

            window.fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken()
                },
                body: JSON.stringify(body)
            }).then(function (response) {
                return response.json().catch(function () {
                    return null;
                }).then(function (data) {
                    return { status: response.status, data: data };
                });
            }).then(function (result) {
                var data = result.data;
                if (result.status === 200 && data && data.ok === true) {
                    var id = data.ticket && data.ticket.id ? data.ticket.id : '';
                    var mensaje = esEdicion
                        ? 'Ticket ' + id + ' actualizado.'
                        : 'Ticket ' + id + ' creado.';
                    notify(mensaje);

                    if (esEdicion) {
                        redirect('dashboard.php', 800);
                    } else if (action === 'nuevo') {
                        resetForNew();
                    } else {
                        redirect('carga_completa.php?id=' + encodeURIComponent(id) + '&creado=1', 800);
                    }
                    return;
                }
                handleError(result.status, data);
            }).catch(function () {
                showFormError('No se pudo conectar con el servidor. Revisá tu conexión e intentá de nuevo.');
                notify('No se pudo guardar el ticket.', 'error');
            }).then(function () {
                sending = false;
                Array.prototype.forEach.call(submitButtons, function (button) {
                    button.disabled = false;
                });
            });
        });
    });
}());
