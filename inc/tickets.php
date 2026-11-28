<?php
/**
 * Servicio de tickets: validación, IDs transaccionales, historial y lectura.
 * Contrato: docs/contratos.md § 2.2, § 4.5, § 4.6.
 *
 * Expone:
 *   TicketValidationException, TicketForbiddenException, TicketConflictException
 *   ticket_fetch(), ticket_create(), ticket_update()
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/feriados.php';

if (!class_exists('TicketValidationException')) {
    /** Errores de datos del usuario: $fields[name] = mensaje. */
    class TicketValidationException extends RuntimeException
    {
        public array $fields;

        public function __construct(string $message, array $fields = [])
        {
            parent::__construct($message);
            $this->fields = $fields;
        }
    }
}

if (!class_exists('TicketForbiddenException')) {
    /** El usuario autenticado no tiene rol para la operación. */
    class TicketForbiddenException extends RuntimeException
    {
    }
}

if (!class_exists('TicketConflictException')) {
    /** El estado actual del ticket no permite la transición pedida. */
    class TicketConflictException extends RuntimeException
    {
    }
}

if (!function_exists('ticket_select_sql')) {
    /**
     * SELECT base compartido por ticket_fetch() y ticket_base_select().
     * Alias: t, c, cat, s, prov, can, p, e.
     */
    function ticket_select_sql(): string
    {
        return 'SELECT t.id, t.fecha, t.hora, '
            . 't.cliente_id, c.nombre AS cliente, '
            . 't.categoria_id, cat.nombre AS categoria, '
            . 't.subtipo_id, s.nombre AS subtipo, '
            . 't.proveedor_id, prov.nombre AS proveedor, '
            . 't.canal_id, can.nombre AS canal, '
            . 't.prioridad_id, p.nombre AS prioridad, p.color_hex AS prioridad_color, '
            . 't.estado_id, e.nombre AS estado, e.es_final, e.color_hex AS estado_color, '
            . 't.titulo, t.detalle, t.fecha_resolucion, '
            . 't.fecha_cierre_programado, t.fecha_cierre, '
            . 't.cargado_por_ia, t.ia_confianza, t.ia_razon, t.creado_por '
            . 'FROM tickets t '
            . 'JOIN clientes c ON c.id = t.cliente_id '
            . 'JOIN categorias cat ON cat.id = t.categoria_id '
            . 'LEFT JOIN subtipos s ON s.id = t.subtipo_id '
            . 'LEFT JOIN proveedores prov ON prov.id = t.proveedor_id '
            . 'JOIN canales can ON can.id = t.canal_id '
            . 'JOIN prioridades p ON p.id = t.prioridad_id '
            . 'JOIN estados e ON e.id = t.estado_id';
    }
}

if (!function_exists('ticket_normalize_row')) {
    /** Tipos estables para todas las funciones de lectura de tickets. */
    function ticket_normalize_row(array $row): array
    {
        $nullableInt = static fn(mixed $v): ?int => $v === null ? null : (int) $v;
        $nullableStr = static fn(mixed $v): ?string => $v === null ? null : (string) $v;

        return [
            'id' => (string) ($row['id'] ?? ''),
            'fecha' => (string) ($row['fecha'] ?? ''),
            'hora' => (string) ($row['hora'] ?? ''),
            'cliente_id' => (int) ($row['cliente_id'] ?? 0),
            'cliente' => (string) ($row['cliente'] ?? ''),
            'categoria_id' => (int) ($row['categoria_id'] ?? 0),
            'categoria' => (string) ($row['categoria'] ?? ''),
            'subtipo_id' => $nullableInt($row['subtipo_id'] ?? null),
            'subtipo' => $nullableStr($row['subtipo'] ?? null),
            'proveedor_id' => $nullableInt($row['proveedor_id'] ?? null),
            'proveedor' => $nullableStr($row['proveedor'] ?? null),
            'canal_id' => (int) ($row['canal_id'] ?? 0),
            'canal' => (string) ($row['canal'] ?? ''),
            'prioridad_id' => (int) ($row['prioridad_id'] ?? 0),
            'prioridad' => (string) ($row['prioridad'] ?? ''),
            'prioridad_color' => $nullableStr($row['prioridad_color'] ?? null),
            'estado_id' => (int) ($row['estado_id'] ?? 0),
            'estado' => (string) ($row['estado'] ?? ''),
            'es_final' => (int) ($row['es_final'] ?? 0),
            'estado_color' => $nullableStr($row['estado_color'] ?? null),
            'titulo' => (string) ($row['titulo'] ?? ''),
            'detalle' => $nullableStr($row['detalle'] ?? null),
            'fecha_resolucion' => $nullableStr($row['fecha_resolucion'] ?? null),
            'fecha_cierre_programado' => $nullableStr($row['fecha_cierre_programado'] ?? null),
            'fecha_cierre' => $nullableStr($row['fecha_cierre'] ?? null),
            'cargado_por_ia' => (int) ($row['cargado_por_ia'] ?? 0),
            'ia_confianza' => $nullableStr($row['ia_confianza'] ?? null),
            'ia_razon' => $nullableStr($row['ia_razon'] ?? null),
            'creado_por' => $nullableInt($row['creado_por'] ?? null),
        ];
    }
}

if (!function_exists('ticket_fetch')) {
    /** Devuelve el ticket con nombres/colores, o null si no existe. */
    function ticket_fetch(string $id): ?array
    {
        $id = trim($id);
        if ($id === '') {
            return null;
        }

        $stmt = db()->prepare(ticket_select_sql() . ' WHERE t.id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return is_array($row) ? ticket_normalize_row($row) : null;
    }
}

if (!function_exists('ticket_positive_int')) {
    /** Entero > 0 aceptando también su representación string. null = inválido. */
    function ticket_positive_int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        return null;
    }
}

if (!function_exists('ticket_optional_int')) {
    /** ID opcional: vacío/0 => null; inválido => TicketValidationException. */
    function ticket_optional_int(mixed $value, string $field, array &$errors): ?int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0' || $value === false) {
            return null;
        }
        $int = ticket_positive_int($value);
        if ($int === null) {
            $errors[$field] = 'Seleccioná una opción válida.';
        }

        return $int;
    }
}

if (!function_exists('ticket_valid_date')) {
    /** Valida Y-m-d estricto; devuelve la fecha normalizada o null. */
    function ticket_valid_date(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $value) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        $hasErrors = is_array($errors)
            && ((int) ($errors['warning_count'] ?? 0) > 0 || (int) ($errors['error_count'] ?? 0) > 0);
        if ($date === false || $hasErrors || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $value;
    }
}

if (!function_exists('ticket_is_business_day')) {
    /** Día hábil: lunes a viernes y que no sea feriado nacional. */
    function ticket_is_business_day(string $date): bool
    {
        $valid = ticket_valid_date($date);
        if ($valid === null) {
            return false;
        }
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $valid);
        if (!$dia instanceof DateTimeImmutable || (int) $dia->format('N') > 5) {
            return false;
        }

        return !feriados_is_holiday($valid);
    }
}

if (!function_exists('ticket_business_days_between')) {
    /**
     * Días hábiles (lunes a viernes, sin feriados nacionales) transcurridos
     * entre dos fechas Y-m-d. Cuenta los días hábiles posteriores a $desde y
     * hasta $hasta inclusive. Devuelve null si alguna fecha es inválida o si
     * $hasta es anterior a $desde.
     */
    function ticket_business_days_between(string $desde, string $hasta): ?int
    {
        $from = ticket_valid_date($desde);
        $to = ticket_valid_date($hasta);
        if ($from === null || $to === null) {
            return null;
        }
        $inicio = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $fin = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if (!$inicio instanceof DateTimeImmutable || !$fin instanceof DateTimeImmutable || $fin < $inicio) {
            return null;
        }
        if ($fin == $inicio) {
            return 0;
        }

        // Lunes a viernes por semana completa + resto de la semana.
        $calendario = (int) $inicio->diff($fin)->days;
        $semanas = intdiv($calendario, 7);
        $dias = $semanas * 5;
        $resto = $calendario % 7;
        $inicioN = (int) $inicio->format('N');
        for ($i = 1; $i <= $resto; $i++) {
            $n = (($inicioN - 1 + $i) % 7) + 1;
            if ($n <= 5) {
                $dias++;
            }
        }

        // Descontar feriados que caen en día de semana dentro del rango.
        foreach (feriados_between($from, $to) as $fecha => $nombre) {
            $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
            if ($dia instanceof DateTimeImmutable && (int) $dia->format('N') <= 5) {
                $dias--;
            }
        }

        return max(0, $dias);
    }
}

if (!function_exists('ticket_business_days_inclusive')) {
    /** Días hábiles entre dos fechas, contando también el día de inicio. */
    function ticket_business_days_inclusive(string $desde, string $hasta): int
    {
        $dias = ticket_business_days_between($desde, $hasta);
        if ($dias === null) {
            return 0;
        }

        return $dias + (ticket_is_business_day($desde) ? 1 : 0);
    }
}

if (!function_exists('ticket_valid_time')) {
    /** Acepta H:i o H:i:s y normaliza a H:i:00. */
    function ticket_valid_time(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/', $value) !== 1) {
            return null;
        }

        return strlen($value) === 5 ? $value . ':00' : $value;
    }
}

if (!function_exists('ticket_catalog_row')) {
    /** Fila de catálogo por ID. La tabla viene de una whitelist fija. */
    function ticket_catalog_row(string $table, int $id, bool $activeOnly): ?array
    {
        $allowed = ['clientes', 'categorias', 'subtipos', 'proveedores', 'canales', 'prioridades', 'estados'];
        if (!in_array($table, $allowed, true)) {
            return null;
        }
        $sql = 'SELECT * FROM ' . $table . ' WHERE id = ?'
            . ($activeOnly ? ' AND activo = 1' : '') . ' LIMIT 1';
        $stmt = db()->prepare($sql);
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('ticket_default_estado')) {
    /** Estado por defecto del contrato: Pendiente (no final). */
    function ticket_default_estado(): ?array
    {
        $stmt = db()->prepare('SELECT id, es_final FROM estados WHERE nombre = ? LIMIT 1');
        $stmt->execute(['Pendiente']);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('ticket_prepare_fields')) {
    /**
     * Normaliza y valida los campos grabables. $current es la fila DB en update
     * (los campos no enviados se conservan tal cual).
     *
     * @return array<string,mixed> Campos listos para INSERT/UPDATE.
     */
    function ticket_prepare_fields(array $input, array $user, bool $full, ?array $current): array
    {
        $errors = [];
        $has = static fn(string $key): bool => array_key_exists($key, $input);
        $raw = static function (string $key) use ($input, $current, $has): mixed {
            if ($has($key)) {
                return $input[$key];
            }

            return is_array($current) && array_key_exists($key, $current) ? $current[$key] : null;
        };

        // --- IDs obligatorios ---
        $clienteId = ticket_positive_int($raw('cliente_id'));
        if ($clienteId === null) {
            $errors['cliente_id'] = 'Seleccioná un cliente válido.';
        }
        $categoriaId = ticket_positive_int($raw('categoria_id'));
        if ($categoriaId === null) {
            $errors['categoria_id'] = 'Seleccioná una categoría válida.';
        }
        $canalId = ticket_positive_int($raw('canal_id'));
        if ($canalId === null) {
            $errors['canal_id'] = 'Seleccioná un canal válido.';
        }
        $prioridadId = ticket_positive_int($raw('prioridad_id'));
        if ($prioridadId === null) {
            $errors['prioridad_id'] = 'Seleccioná una prioridad válida.';
        }

        $estadoId = ticket_positive_int($raw('estado_id'));
        if ($estadoId === null && !$has('estado_id')) {
            $default = ticket_default_estado();
            $estadoId = is_array($default) ? (int) $default['id'] : null;
            if ($estadoId === null) {
                $errors['estado_id'] = 'No hay estados configurados.';
            }
        } elseif ($estadoId === null) {
            $errors['estado_id'] = 'Seleccioná un estado válido.';
        }

        // --- IDs opcionales ---
        $subtipoId = ticket_optional_int($raw('subtipo_id'), 'subtipo_id', $errors);
        $proveedorId = ticket_optional_int($raw('proveedor_id'), 'proveedor_id', $errors);

        // --- Existencia / activo de catálogos ---
        $cliente = $clienteId !== null ? ticket_catalog_row('clientes', $clienteId, true) : null;
        if ($cliente === null && $clienteId !== null && is_array($current)
            && (int) ($current['cliente_id'] ?? 0) === $clienteId) {
            // Un ticket puede conservar su cliente aunque esté inactivo.
            // Solo se exige activo al crear o al cambiar de cliente.
            $cliente = ticket_catalog_row('clientes', $clienteId, false);
        }
        if ($clienteId !== null && $cliente === null) {
            $errors['cliente_id'] = 'El cliente no existe o está inactivo.';
        }
        if ($categoriaId !== null && ticket_catalog_row('categorias', $categoriaId, true) === null) {
            $errors['categoria_id'] = 'La categoría no existe o está inactiva.';
        }
        if ($canalId !== null && ticket_catalog_row('canales', $canalId, true) === null) {
            $errors['canal_id'] = 'El canal no existe o está inactivo.';
        }
        if ($prioridadId !== null && ticket_catalog_row('prioridades', $prioridadId, false) === null) {
            $errors['prioridad_id'] = 'La prioridad no existe.';
        }

        $estado = $estadoId !== null ? ticket_catalog_row('estados', $estadoId, false) : null;
        if ($estadoId !== null && $estado === null) {
            $errors['estado_id'] = 'El estado no existe.';
        }
        $esFinal = is_array($estado) && (int) ($estado['es_final'] ?? 0) === 1;

        if ($subtipoId !== null) {
            $subtipo = ticket_catalog_row('subtipos', $subtipoId, true);
            if ($subtipo === null) {
                $errors['subtipo_id'] = 'El subtipo no existe o está inactivo.';
            } elseif ($categoriaId !== null && (int) $subtipo['categoria_id'] !== $categoriaId) {
                $errors['subtipo_id'] = 'El subtipo no pertenece a la categoría elegida.';
            }
        }
        if ($proveedorId !== null && ticket_catalog_row('proveedores', $proveedorId, true) === null) {
            $errors['proveedor_id'] = 'El proveedor no existe o está inactivo.';
        }

        // --- Texto ---
        $tituloRaw = $raw('titulo');
        $titulo = is_scalar($tituloRaw) ? trim((string) $tituloRaw) : '';
        $tituloLen = function_exists('mb_strlen') ? mb_strlen($titulo, 'UTF-8') : strlen($titulo);
        if ($tituloLen < 3 || $tituloLen > 150) {
            $errors['titulo'] = 'El título debe tener entre 3 y 150 caracteres.';
        }

        $detalleRaw = $raw('detalle');
        if ($detalleRaw === null || $detalleRaw === '') {
            $detalle = null;
        } elseif (is_scalar($detalleRaw)) {
            $detalle = $has('detalle') ? trim((string) $detalleRaw) : (string) $detalleRaw;
            if (strlen($detalle) > 65535) {
                $errors['detalle'] = 'El detalle es demasiado extenso.';
            }
        } else {
            $detalle = null;
            $errors['detalle'] = 'El detalle no es válido.';
        }

        // --- Fecha y hora ---
        $fechaRaw = $raw('fecha');
        if ($fechaRaw === null || $fechaRaw === '') {
            $fecha = date('Y-m-d');
        } else {
            $fecha = ticket_valid_date($fechaRaw);
            if ($fecha === null) {
                $errors['fecha'] = 'La fecha debe tener formato AAAA-MM-DD.';
            }
        }

        $horaRaw = $raw('hora');
        if ($horaRaw === null || $horaRaw === '') {
            $hora = date('H:i:s');
        } else {
            $hora = ticket_valid_time($horaRaw);
            if ($hora === null) {
                $errors['hora'] = 'La hora debe tener formato HH:MM.';
            }
        }

        $resolucionRaw = $raw('fecha_resolucion');
        $fechaResolucion = ticket_valid_date($resolucionRaw);
        if ($has('fecha_resolucion') && $resolucionRaw !== null && (string) $resolucionRaw !== ''
            && $fechaResolucion === null) {
            $errors['fecha_resolucion'] = 'La fecha de resolución debe tener formato AAAA-MM-DD.';
        }
        if ($esFinal) {
            if ($fechaResolucion === null) {
                $fechaResolucion = date('Y-m-d');
            }
        } else {
            $fechaResolucion = null;
        }
        if ($fechaResolucion !== null && $fecha !== null && $fechaResolucion < $fecha) {
            $errors['fecha_resolucion'] = 'La resolución no puede ser anterior a la fecha del ticket.';
        }

        // --- Metadatos IA / auditoría ---
        // En update se conservan: son de solo lectura en la UI ( WP-41 ).
        if (is_array($current)) {
            $confianza = $current['ia_confianza'] ?? null;
            $razon = $current['ia_razon'] ?? null;
            $cargadoPorIa = (int) ($current['cargado_por_ia'] ?? 0);
            $creadoPor = $current['creado_por'] === null ? null : (int) $current['creado_por'];
        } else {
            $cargadoPorIa = $full ? 0 : 1;
            $creadoPor = ticket_positive_int($user['id'] ?? null);
            if ($creadoPor === null) {
                $creadoPor = null;
            }

            $confianza = null;
            $razon = null;
            if (!$full) {
                $confianzaRaw = $has('confianza')
                    ? $input['confianza']
                    : ($has('ia_confianza') ? $input['ia_confianza'] : null);
                if ($confianzaRaw !== null && trim((string) $confianzaRaw) !== '') {
                    $candidate = trim((string) $confianzaRaw);
                    foreach (['Alta', 'Media', 'Baja'] as $valid) {
                        if (strcasecmp($candidate, $valid) === 0) {
                            $confianza = $valid;
                            break;
                        }
                    }
                    if ($confianza === null) {
                        $errors['confianza'] = 'La confianza debe ser Alta, Media o Baja.';
                    }
                }
                $razonRaw = $has('razon') ? $input['razon'] : ($has('ia_razon') ? $input['ia_razon'] : null);
                if ($razonRaw !== null) {
                    $razon = trim((string) $razonRaw);
                    $razon = $razon === '' ? null : $razon;
                    if ($razon !== null && strlen($razon) > 255) {
                        $errors['razon'] = 'La razón es demasiado extensa.';
                    }
                }
            }
        }

        if ($errors !== []) {
            throw new TicketValidationException('Revisá los campos marcados.', $errors);
        }

        return [
            'fecha' => $fecha,
            'hora' => $hora,
            'cliente_id' => $clienteId,
            'categoria_id' => $categoriaId,
            'subtipo_id' => $subtipoId,
            'proveedor_id' => $proveedorId,
            'canal_id' => $canalId,
            'prioridad_id' => $prioridadId,
            'estado_id' => $estadoId,
            'titulo' => $titulo,
            'detalle' => $detalle,
            'fecha_resolucion' => $fechaResolucion,
            'cargado_por_ia' => $cargadoPorIa,
            'ia_confianza' => $confianza,
            'ia_razon' => $razon,
            'creado_por' => $creadoPor,
        ];
    }
}

if (!function_exists('ticket_create')) {
    /**
     * Crea un ticket con ID transaccional, historial y ultima_vez_usado.
     * $full=true => modo completo (cargado_por_ia=0); por defecto rápido (1).
     */
    function ticket_create(array $input, array $user, bool $full = false): array
    {
        $fields = ticket_prepare_fields($input, $user, $full, null);
        $pdo = db();

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->query('SELECT ultimo FROM contador_tickets WHERE id = 1 FOR UPDATE');
            $ultimo = $stmt->fetchColumn();
            if ($ultimo === false) {
                throw new RuntimeException('No se pudo generar el identificador del ticket.');
            }
            $nuevo = (int) $ultimo + 1;
            $pdo->exec('UPDATE contador_tickets SET ultimo = ultimo + 1 WHERE id = 1');
            $id = 'T' . str_pad((string) $nuevo, 4, '0', STR_PAD_LEFT);

            $columns = array_keys($fields);
            $sql = 'INSERT INTO tickets (id, ' . implode(', ', $columns) . ') VALUES (?, '
                . implode(', ', array_fill(0, count($columns), '?')) . ')';
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge([$id], array_values($fields)));

            $userId = ticket_positive_int($user['id'] ?? null);
            $stmt = $pdo->prepare(
                'INSERT INTO historial_tickets (ticket_id, usuario_id, campo_modificado, valor_anterior, valor_nuevo) '
                . 'VALUES (?, ?, ?, NULL, ?)'
            );
            $stmt->execute([$id, $userId, 'creado', $id]);

            $stmt = $pdo->prepare('UPDATE clientes SET ultima_vez_usado = NOW() WHERE id = ?');
            $stmt->execute([$fields['cliente_id']]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof TicketValidationException) {
                throw $e;
            }
            // No se propaga SQL ni información de conexión.
            throw new RuntimeException('No se pudo crear el ticket.', 0, $e);
        }

        $ticket = ticket_fetch($id);
        if ($ticket === null) {
            throw new RuntimeException('No se pudo leer el ticket creado.');
        }

        return $ticket;
    }
}

if (!function_exists('ticket_update')) {
    /** Edita un ticket (solo admin) registrando una fila de historial por cambio. */
    function ticket_update(string $id, array $input, array $user): array
    {
        if (($user['rol'] ?? '') !== 'admin') {
            throw new TicketForbiddenException('No tenés permisos para editar tickets.');
        }

        $id = trim($id);
        $pdo = db();
        $userId = ticket_positive_int($user['id'] ?? null);

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'SELECT t.*, e.nombre AS estado_nombre, e.es_final AS estado_es_final, '
                . 'e.bloquea_edicion AS estado_bloquea_edicion '
                . 'FROM tickets t JOIN estados e ON e.id = t.estado_id '
                . 'WHERE t.id = ? FOR UPDATE'
            );
            $stmt->execute([$id]);
            $current = $stmt->fetch();
            if (!is_array($current)) {
                $pdo->rollBack();
                throw new TicketValidationException('Ticket no encontrado.', [
                    'id' => 'No existe el ticket solicitado.',
                ]);
            }

            if ((int) ($current['estado_bloquea_edicion'] ?? 0) === 1) {
                throw new TicketForbiddenException('El estado actual del ticket no permite editarlo.');
            }

            $fields = ticket_prepare_fields($input, $user, true, $current);

            // Los estados finales se alcanzan con sus acciones propias (contrato § 12.5).
            // Desde Resuelto se pueden editar campos, pero no cambiar el estado.
            $estadoActualId = (int) $current['estado_id'];
            $estadoNuevoId = (int) ($fields['estado_id'] ?? $estadoActualId);
            if ($estadoNuevoId !== $estadoActualId) {
                $esResuelto = (string) ($current['estado_nombre'] ?? '') === 'Resuelto'
                    || (int) ($current['estado_es_final'] ?? 0) === 1;
                $destino = ticket_catalog_row('estados', $estadoNuevoId, false);
                $destinoFinal = is_array($destino)
                    && ((int) ($destino['es_final'] ?? 0) === 1
                        || (int) ($destino['bloquea_edicion'] ?? 0) === 1);
                if ($esResuelto || $destinoFinal) {
                    throw new TicketValidationException('Usá la acción correspondiente.', [
                        'estado_id' => 'Usá la acción correspondiente para cambiar el estado.',
                    ]);
                }
            }

            // $fields no incluye fecha_cierre ni fecha_cierre_programado: update no las toca.
            $integerColumns = [
                'cliente_id', 'categoria_id', 'subtipo_id', 'proveedor_id', 'canal_id',
                'prioridad_id', 'estado_id', 'cargado_por_ia', 'creado_por',
            ];

            $changes = [];
            $updateParams = [];
            $history = $pdo->prepare(
                'INSERT INTO historial_tickets (ticket_id, usuario_id, campo_modificado, valor_anterior, valor_nuevo) '
                . 'VALUES (?, ?, ?, ?, ?)'
            );

            foreach ($fields as $column => $newValue) {
                if (!array_key_exists($column, $current)) {
                    continue;
                }
                $oldValue = $current[$column];
                if (in_array($column, $integerColumns, true)) {
                    $same = ($oldValue === null ? null : (int) $oldValue) === ($newValue === null ? null : (int) $newValue);
                } else {
                    $same = ($oldValue === null ? null : (string) $oldValue) === ($newValue === null ? null : (string) $newValue);
                }
                if ($same) {
                    continue;
                }

                $history->execute([
                    $id,
                    $userId,
                    $column,
                    $oldValue === null ? null : (string) $oldValue,
                    $newValue === null ? null : (string) $newValue,
                ]);
                $changes[] = $column . ' = ?';
                $updateParams[] = $newValue;
            }

            if ($changes !== []) {
                $sql = 'UPDATE tickets SET ' . implode(', ', $changes) . ' WHERE id = ?';
                $updateParams[] = $id;
                $pdo->prepare($sql)->execute($updateParams);

                if ((int) $current['cliente_id'] !== (int) $fields['cliente_id']) {
                    $stmt = $pdo->prepare('UPDATE clientes SET ultima_vez_usado = NOW() WHERE id = ?');
                    $stmt->execute([$fields['cliente_id']]);
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof TicketValidationException || $e instanceof TicketForbiddenException
                || $e instanceof TicketConflictException) {
                throw $e;
            }
            // No se propaga SQL ni información de conexión.
            throw new RuntimeException('No se pudo actualizar el ticket.', 0, $e);
        }

        $ticket = ticket_fetch($id);
        if ($ticket === null) {
            throw new RuntimeException('No se pudo leer el ticket actualizado.');
        }

        return $ticket;
    }
}
