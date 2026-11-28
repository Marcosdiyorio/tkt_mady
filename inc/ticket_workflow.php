<?php
/**
 * Workflow de tickets: comentarios, resolver, cerrar, reabrir, cancelar y
 * cierre automático. Contrato: docs/contratos.md § 12.3, § 12.5, § 12.7, § 12.8.
 *
 * Convención de retorno (la usan las APIs de WP-73 y el cron de WP-75):
 *   ticket_add_comment()          => array del comentario insertado.
 *   ticket_resolve()/reopen()     => ['ticket' => array, 'comentario' => array]
 *   ticket_close_manual()         => ['ticket' => array]
 *   ticket_cancel()               => ['ticket' => array, 'comentario' => ?array]
 *   ticket_auto_close_due()       => ['encontrados'=>int, 'cerrados'=>int,
 *                                     'errores'=>int, 'dry_run'=>bool, 'ids'=>list]
 *   ticket_auto_close_if_needed() => int (nunca lanza excepción).
 *
 * Los valores de historial de estado son los nombres legibles ("Resuelto",
 * "Cerrado", ...), igual que la migración histórica de WP-70.
 */

declare(strict_types=1);

require_once __DIR__ . '/tickets.php';

if (!function_exists('ticket_workflow_timezone')) {
    /** Zona horaria de negocio del contrato. */
    function ticket_workflow_timezone(): DateTimeZone
    {
        static $timezone = null;
        if (!$timezone instanceof DateTimeZone) {
            $timezone = new DateTimeZone('America/Argentina/Buenos_Aires');
        }

        return $timezone;
    }
}

if (!function_exists('ticket_workflow_today')) {
    /** Fecha de negocio de hoy (AAAA-MM-DD). */
    function ticket_workflow_today(): string
    {
        return (new DateTimeImmutable('now', ticket_workflow_timezone()))->format('Y-m-d');
    }
}

if (!function_exists('ticket_business_days_add')) {
    /**
     * Suma días hábiles (lunes a viernes, sin feriados nacionales).
     * El día 1 es el siguiente día hábil después de $desde.
     * Con $dias <= 0 se devuelve la fecha de $desde sin avanzar.
     */
    function ticket_business_days_add(DateTimeImmutable $desde, int $dias): string
    {
        $fecha = $desde->setTimezone(ticket_workflow_timezone())->setTime(0, 0, 0);
        if ($dias <= 0) {
            return $fecha->format('Y-m-d');
        }

        $agregados = 0;
        while ($agregados < $dias) {
            $fecha = $fecha->modify('+1 day');
            if (ticket_is_business_day($fecha->format('Y-m-d'))) {
                $agregados++;
            }
        }

        return $fecha->format('Y-m-d');
    }
}

if (!function_exists('ticket_close_schedule')) {
    /**
     * Tercer día hábil posterior a la resolución.
     * Devuelve null si la fecha de entrada no es válida.
     */
    function ticket_close_schedule(string $fechaResolucion): ?string
    {
        $fecha = ticket_valid_date($fechaResolucion);
        if ($fecha === null) {
            return null;
        }
        $inicio = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, ticket_workflow_timezone());
        if (!$inicio instanceof DateTimeImmutable) {
            $inicio = new DateTimeImmutable($fecha, ticket_workflow_timezone());
        }

        return ticket_business_days_add($inicio, 3);
    }
}

if (!function_exists('ticket_workflow_estados')) {
    /** Catálogo de estados indexado por nombre. */
    function ticket_workflow_estados(): array
    {
        $map = [];
        $stmt = db()->query('SELECT id, nombre, es_final, bloquea_edicion FROM estados');
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['nombre']] = [
                'id' => (int) $row['id'],
                'es_final' => (int) $row['es_final'],
                'bloquea_edicion' => (int) $row['bloquea_edicion'],
            ];
        }

        return $map;
    }
}

if (!function_exists('ticket_workflow_estado')) {
    /** Fila de un estado por nombre; falla si el catálogo está incompleto. */
    function ticket_workflow_estado(string $nombre): array
    {
        $estados = ticket_workflow_estados();
        if (!isset($estados[$nombre])) {
            throw new RuntimeException('El catálogo de estados está incompleto.');
        }

        return $estados[$nombre];
    }
}

if (!function_exists('ticket_workflow_state_of')) {
    /** Datos del estado actual de una fila de tickets ya leída. */
    function ticket_workflow_state_of(array $row): array
    {
        $estadoId = (int) ($row['estado_id'] ?? 0);
        foreach (ticket_workflow_estados() as $nombre => $datos) {
            if ($datos['id'] === $estadoId) {
                return ['nombre' => (string) $nombre] + $datos;
            }
        }

        throw new RuntimeException('El ticket tiene un estado no configurado.');
    }
}

if (!function_exists('ticket_workflow_lock_ticket')) {
    /** Bloquea la fila del ticket dentro de la transacción en curso. */
    function ticket_workflow_lock_ticket(PDO $pdo, string $id): array
    {
        $stmt = $pdo->prepare('SELECT * FROM tickets WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            throw new TicketValidationException('Ticket no encontrado.', [
                'ticket_id' => 'No existe el ticket solicitado.',
            ]);
        }

        return $row;
    }
}

if (!function_exists('ticket_workflow_require_user')) {
    /**
     * Valida el rol del usuario que ejecuta la acción y devuelve su id o null.
     * $adminOnly=true exige administrador; si no, alcanza con admin o viewer.
     */
    function ticket_workflow_require_user(array $user, bool $adminOnly = false): ?int
    {
        $rol = (string) ($user['rol'] ?? '');
        if ($rol !== 'admin' && $rol !== 'viewer') {
            throw new TicketForbiddenException('No tenés permisos para esta acción.');
        }
        if ($adminOnly && $rol !== 'admin') {
            throw new TicketForbiddenException('Esta acción es solo para administradores.');
        }

        return ticket_positive_int($user['id'] ?? null);
    }
}

if (!function_exists('ticket_workflow_validate_comment')) {
    /** Normaliza y valida el texto del comentario entre $min y 2000 caracteres. */
    function ticket_workflow_validate_comment(string $comentario, int $min): string
    {
        $texto = trim($comentario);
        $longitud = function_exists('mb_strlen') ? mb_strlen($texto, 'UTF-8') : strlen($texto);
        if ($longitud < $min || $longitud > 2000) {
            throw new TicketValidationException(
                $min > 1
                    ? 'El comentario debe tener entre ' . $min . ' y 2000 caracteres.'
                    : 'El comentario debe tener entre 1 y 2000 caracteres.',
                ['comentario' => 'Revisá la longitud del comentario.']
            );
        }

        return $texto;
    }
}

if (!function_exists('ticket_workflow_correct_comment')) {
    /**
     * Corrige ortografía y redacción con Groq antes de guardar el comentario.
     * Si la IA no está configurada o falla, devuelve el texto original.
     * No toca los comentarios automáticos del sistema.
     */
    function ticket_workflow_correct_comment(string $texto, string $tipo = 'comentario', int $min = 1): string
    {
        if ($tipo === 'cierre_automatico') {
            return $texto;
        }
        // Los tests y scripts CLI no llaman a la API; la corrección es de la web.
        if (PHP_SAPI === 'cli') {
            return $texto;
        }
        if (!filter_var(config('groq.correct_comments', true), FILTER_VALIDATE_BOOL)) {
            return $texto;
        }

        try {
            require_once __DIR__ . '/groq.php';
            $nuevo = groq_correct_text($texto);
        } catch (Throwable) {
            return $texto;
        }
        if (!is_string($nuevo)) {
            return $texto;
        }
        $nuevo = trim($nuevo);
        if ($nuevo === '' || $nuevo === $texto) {
            return $texto;
        }

        try {
            return ticket_workflow_validate_comment($nuevo, $min);
        } catch (Throwable) {
            return $texto;
        }
    }
}

if (!function_exists('ticket_workflow_comment_row')) {
    /** Normaliza una fila de comentario con join a usuarios. */
    function ticket_workflow_comment_row(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'usuario' => (string) ($row['usuario'] ?? 'Sistema'),
            'tipo' => (string) ($row['tipo'] ?? 'comentario'),
            'comentario' => (string) ($row['comentario'] ?? ''),
            'creado_en' => (string) ($row['creado_en'] ?? ''),
        ];
    }
}

if (!function_exists('ticket_workflow_comment_select_sql')) {
    /** SELECT compartido por ticket_comments() y la inserción. */
    function ticket_workflow_comment_select_sql(): string
    {
        return 'SELECT c.id, c.tipo, c.comentario, c.creado_en, '
            . 'COALESCE(u.username, \'Sistema\') AS usuario '
            . 'FROM ticket_comentarios c LEFT JOIN usuarios u ON u.id = c.usuario_id ';
    }
}

if (!function_exists('ticket_workflow_insert_comment')) {
    /**
     * Inserta un comentario dentro de la transacción en curso.
     * $userId=null se usa para los comentarios del sistema.
     */
    function ticket_workflow_insert_comment(
        PDO $pdo,
        string $ticketId,
        string $tipo,
        string $comentario,
        ?int $userId
    ): array {
        $stmt = $pdo->prepare(
            'INSERT INTO ticket_comentarios (ticket_id, usuario_id, tipo, comentario) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$ticketId, $userId, $tipo, $comentario]);
        $id = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare(ticket_workflow_comment_select_sql() . ' WHERE c.id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return ticket_workflow_comment_row(is_array($row) ? $row : [
            'id' => $id,
            'tipo' => $tipo,
            'comentario' => $comentario,
            'creado_en' => '',
            'usuario' => $userId === null ? 'Sistema' : '',
        ]);
    }
}

if (!function_exists('ticket_workflow_history')) {
    /**
     * Inserta filas de historial. Cada entrada es [campo, valor_anterior, valor_nuevo].
     */
    function ticket_workflow_history(PDO $pdo, string $ticketId, ?int $userId, array $entries): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO historial_tickets (ticket_id, usuario_id, campo_modificado, valor_anterior, valor_nuevo) '
            . 'VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($entries as $entry) {
            if (!is_array($entry) || count($entry) !== 3) {
                continue;
            }
            [$campo, $anterior, $nuevo] = $entry;
            $stmt->execute([
                $ticketId,
                $userId,
                (string) $campo,
                $anterior === null ? null : (string) $anterior,
                $nuevo === null ? null : (string) $nuevo,
            ]);
        }
    }
}

if (!function_exists('ticket_workflow_log')) {
    /** Log acotado del cierre automático (sin secretos ni datos de clientes). */
    function ticket_workflow_log(string $mensaje): void
    {
        $directorio = dirname(__DIR__) . '/storage/logs';
        if (!is_dir($directorio)) {
            @mkdir($directorio, 0775, true);
        }
        $linea = date('Y-m-d H:i:s') . ' ' . str_replace(["\r", "\n"], ' ', $mensaje) . PHP_EOL;
        @file_put_contents($directorio . '/auto_close.log', $linea, FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('ticket_workflow_rethrow')) {
    /** Reenvía excepciones de dominio y oculta detalles de SQL. */
    function ticket_workflow_rethrow(Throwable $e, string $mensaje): never
    {
        if ($e instanceof TicketValidationException
            || $e instanceof TicketForbiddenException
            || $e instanceof TicketConflictException) {
            throw $e;
        }

        throw new RuntimeException($mensaje, 0, $e);
    }
}

if (!function_exists('ticket_comments')) {
    /** Comentarios de un ticket, ordenados por fecha de creación. */
    function ticket_comments(string $ticketId): array
    {
        $stmt = db()->prepare(
            ticket_workflow_comment_select_sql() . 'WHERE c.ticket_id = ? ORDER BY c.creado_en ASC, c.id ASC'
        );
        $stmt->execute([trim($ticketId)]);
        $resultado = [];
        foreach ($stmt->fetchAll() as $row) {
            $resultado[] = ticket_workflow_comment_row($row);
        }

        return $resultado;
    }
}

if (!function_exists('ticket_add_comment')) {
    /** Agrega un comentario; prohibido en estados con bloquea_edicion=1. */
    function ticket_add_comment(
        string $ticketId,
        string $comentario,
        array $user,
        string $tipo = 'comentario'
    ): array {
        $id = trim($ticketId);
        $userId = ticket_workflow_require_user($user, false);
        if (!in_array($tipo, ['comentario', 'resolucion', 'cierre_automatico', 'reapertura'], true)) {
            throw new TicketValidationException('Tipo de comentario no válido.', [
                'tipo' => 'El tipo de comentario no es válido.',
            ]);
        }
        $texto = ticket_workflow_validate_comment($comentario, 1);
        $texto = ticket_workflow_correct_comment($texto, $tipo, 1);

        $pdo = db();
        try {
            $pdo->beginTransaction();
            $row = ticket_workflow_lock_ticket($pdo, $id);
            $state = ticket_workflow_state_of($row);
            if ($state['bloquea_edicion'] === 1) {
                throw new TicketForbiddenException('El ticket no acepta comentarios nuevos.');
            }
            $comentarioRow = ticket_workflow_insert_comment($pdo, $id, $tipo, $texto, $userId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            ticket_workflow_rethrow($e, 'No se pudo agregar el comentario.');
        }

        return $comentarioRow;
    }
}

if (!function_exists('ticket_resolve')) {
    /** Resuelve un ticket abierto con comentario obligatorio (3–2000). */
    function ticket_resolve(string $ticketId, string $comentario, array $user): array
    {
        $id = trim($ticketId);
        $userId = ticket_workflow_require_user($user, false);
        $texto = ticket_workflow_validate_comment($comentario, 3);
        $texto = ticket_workflow_correct_comment($texto, 'resolucion', 3);
        $resuelto = ticket_workflow_estado('Resuelto');
        $hoy = ticket_workflow_today();
        $programado = ticket_close_schedule($hoy);
        if ($programado === null) {
            throw new TicketValidationException('No se pudo calcular la fecha de cierre.');
        }

        $pdo = db();
        try {
            $pdo->beginTransaction();
            $row = ticket_workflow_lock_ticket($pdo, $id);
            $state = ticket_workflow_state_of($row);
            if ($state['bloquea_edicion'] === 1) {
                throw new TicketForbiddenException('No se puede resolver un ticket cerrado o cancelado.');
            }
            if ($state['es_final'] === 1) {
                throw new TicketConflictException('El ticket ya está resuelto.');
            }

            $entries = [
                ['estado_id', $state['nombre'], 'Resuelto'],
                ['fecha_resolucion', $row['fecha_resolucion'], $hoy],
                ['fecha_cierre_programado', $row['fecha_cierre_programado'], $programado],
            ];
            if ($row['fecha_cierre'] !== null) {
                $entries[] = ['fecha_cierre', (string) $row['fecha_cierre'], null];
            }

            $stmt = $pdo->prepare(
                'UPDATE tickets SET estado_id = ?, fecha_resolucion = ?, '
                . 'fecha_cierre_programado = ?, fecha_cierre = NULL WHERE id = ?'
            );
            $stmt->execute([$resuelto['id'], $hoy, $programado, $id]);
            ticket_workflow_history($pdo, $id, $userId, $entries);
            $comentarioRow = ticket_workflow_insert_comment($pdo, $id, 'resolucion', $texto, $userId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            ticket_workflow_rethrow($e, 'No se pudo resolver el ticket.');
        }

        return ['ticket' => ticket_fetch($id), 'comentario' => $comentarioRow];
    }
}

if (!function_exists('ticket_close_manual')) {
    /** Cierre manual: solo admin, desde Resuelto y sin comentario. */
    function ticket_close_manual(string $ticketId, array $user): array
    {
        $id = trim($ticketId);
        $userId = ticket_workflow_require_user($user, true);
        $cerrado = ticket_workflow_estado('Cerrado');
        $hoy = ticket_workflow_today();

        $pdo = db();
        try {
            $pdo->beginTransaction();
            $row = ticket_workflow_lock_ticket($pdo, $id);
            $state = ticket_workflow_state_of($row);
            if ($state['nombre'] !== 'Resuelto') {
                throw new TicketConflictException('Solo se puede cerrar manualmente un ticket resuelto.');
            }

            $entries = [
                ['estado_id', $state['nombre'], 'Cerrado'],
                ['fecha_cierre', $row['fecha_cierre'], $hoy],
            ];
            if ($row['fecha_cierre_programado'] !== null) {
                $entries[] = ['fecha_cierre_programado', (string) $row['fecha_cierre_programado'], null];
            }

            $stmt = $pdo->prepare(
                'UPDATE tickets SET estado_id = ?, fecha_cierre = ?, fecha_cierre_programado = NULL WHERE id = ?'
            );
            $stmt->execute([$cerrado['id'], $hoy, $id]);
            ticket_workflow_history($pdo, $id, $userId, $entries);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            ticket_workflow_rethrow($e, 'No se pudo cerrar el ticket.');
        }

        return ['ticket' => ticket_fetch($id)];
    }
}

if (!function_exists('ticket_reopen')) {
    /** Reapertura: solo admin, desde Cerrado, con comentario obligatorio. */
    function ticket_reopen(string $ticketId, string $comentario, array $user): array
    {
        $id = trim($ticketId);
        $userId = ticket_workflow_require_user($user, true);
        $texto = ticket_workflow_validate_comment($comentario, 3);
        $texto = ticket_workflow_correct_comment($texto, 'reapertura', 3);
        $enCurso = ticket_workflow_estado('En curso');

        $pdo = db();
        try {
            $pdo->beginTransaction();
            $row = ticket_workflow_lock_ticket($pdo, $id);
            $state = ticket_workflow_state_of($row);
            if ($state['nombre'] !== 'Cerrado') {
                throw new TicketConflictException('Solo se puede reabrir un ticket cerrado.');
            }

            $entries = [
                ['estado_id', $state['nombre'], 'En curso'],
                ['fecha_resolucion', $row['fecha_resolucion'], null],
                ['fecha_cierre', $row['fecha_cierre'], null],
                ['fecha_cierre_programado', $row['fecha_cierre_programado'], null],
            ];
            $stmt = $pdo->prepare(
                'UPDATE tickets SET estado_id = ?, fecha_resolucion = NULL, fecha_cierre = NULL, '
                . 'fecha_cierre_programado = NULL WHERE id = ?'
            );
            $stmt->execute([$enCurso['id'], $id]);
            ticket_workflow_history($pdo, $id, $userId, $entries);
            $comentarioRow = ticket_workflow_insert_comment($pdo, $id, 'reapertura', $texto, $userId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            ticket_workflow_rethrow($e, 'No se pudo reabrir el ticket.');
        }

        return ['ticket' => ticket_fetch($id), 'comentario' => $comentarioRow];
    }
}

if (!function_exists('ticket_cancel')) {
    /** Cancelación: solo admin, desde abierto, sin borrado físico. */
    function ticket_cancel(string $ticketId, ?string $comentario, array $user): array
    {
        $id = trim($ticketId);
        $userId = ticket_workflow_require_user($user, true);
        $cancelado = ticket_workflow_estado('Cancelado');
        $texto = null;
        if ($comentario !== null && trim($comentario) !== '') {
            $texto = ticket_workflow_validate_comment($comentario, 1);
            $texto = ticket_workflow_correct_comment($texto, 'comentario', 1);
        }

        $pdo = db();
        $comentarioRow = null;
        try {
            $pdo->beginTransaction();
            $row = ticket_workflow_lock_ticket($pdo, $id);
            $state = ticket_workflow_state_of($row);
            if ($state['es_final'] === 1 || $state['bloquea_edicion'] === 1) {
                throw new TicketConflictException('Solo se puede cancelar un ticket abierto.');
            }

            $stmt = $pdo->prepare('UPDATE tickets SET estado_id = ? WHERE id = ?');
            $stmt->execute([$cancelado['id'], $id]);
            ticket_workflow_history($pdo, $id, $userId, [
                ['estado_id', $state['nombre'], 'Cancelado'],
            ]);
            if ($texto !== null) {
                $comentarioRow = ticket_workflow_insert_comment($pdo, $id, 'comentario', $texto, $userId);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            ticket_workflow_rethrow($e, 'No se pudo cancelar el ticket.');
        }

        return ['ticket' => ticket_fetch($id), 'comentario' => $comentarioRow];
    }
}

if (!function_exists('ticket_auto_close_due')) {
    /**
     * Cierra los Resuelto con fecha_cierre_programado <= hoy. Idempotente.
     * Con $dryRun=true solo cuenta, sin escribir en la base.
     */
    function ticket_auto_close_due(bool $dryRun = false): array
    {
        $cerrado = ticket_workflow_estado('Cerrado');
        $pdo = db();
        $stmt = $pdo->prepare(
            'SELECT t.id, t.fecha_cierre_programado FROM tickets t '
            . 'JOIN estados e ON e.id = t.estado_id '
            . 'WHERE e.nombre = ? AND t.fecha_cierre_programado IS NOT NULL '
            . 'AND t.fecha_cierre_programado <= CURDATE() '
            . 'ORDER BY t.fecha_cierre_programado ASC, t.id ASC'
        );
        $stmt->execute(['Resuelto']);
        $candidatos = $stmt->fetchAll();

        $resultado = [
            'encontrados' => count($candidatos),
            'cerrados' => 0,
            'errores' => 0,
            'dry_run' => $dryRun,
            'ids' => [],
        ];
        if ($dryRun) {
            foreach ($candidatos as $candidato) {
                $resultado['ids'][] = (string) $candidato['id'];
            }
            ticket_workflow_log('auto-close dry-run: encontrados=' . count($candidatos));

            return $resultado;
        }

        $texto = 'Cierre automático: venció el plazo de cierre programado.';
        $hoy = ticket_workflow_today();
        foreach ($candidatos as $candidato) {
            $id = (string) $candidato['id'];
            try {
                $pdo->beginTransaction();
                $row = ticket_workflow_lock_ticket($pdo, $id);
                $state = ticket_workflow_state_of($row);
                $programada = $row['fecha_cierre_programado'] === null
                    ? null
                    : (string) $row['fecha_cierre_programado'];
                if ($state['nombre'] !== 'Resuelto' || $programada === null || $programada > $hoy) {
                    $pdo->rollBack();
                    continue;
                }

                $stmt = $pdo->prepare('UPDATE tickets SET estado_id = ?, fecha_cierre = ? WHERE id = ?');
                $stmt->execute([$cerrado['id'], $programada, $id]);
                ticket_workflow_history($pdo, $id, null, [
                    ['estado_id', 'Resuelto', 'Cerrado'],
                    ['fecha_cierre', $row['fecha_cierre'], $programada],
                ]);
                ticket_workflow_insert_comment($pdo, $id, 'cierre_automatico', $texto, null);
                $pdo->commit();

                $resultado['cerrados']++;
                $resultado['ids'][] = $id;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $resultado['errores']++;
                ticket_workflow_log('auto-close error en ' . $id . ': ' . get_class($e));
            }
        }

        ticket_workflow_log(sprintf(
            'auto-close: encontrados=%d cerrados=%d errores=%d',
            $resultado['encontrados'],
            $resultado['cerrados'],
            $resultado['errores']
        ));

        return $resultado;
    }
}

if (!function_exists('ticket_auto_close_if_needed')) {
    /**
     * Fallback al login: una sola corrida por día, con lock en
     * storage/auto_close.lock. Nunca propaga excepciones.
     */
    function ticket_auto_close_if_needed(): int
    {
        $lockPath = dirname(__DIR__) . '/storage/auto_close.lock';
        $handle = null;
        try {
            $handle = @fopen($lockPath, 'c+');
            if (!is_resource($handle)) {
                ticket_workflow_log('fallback: no se pudo abrir el lock diario.');

                return 0;
            }
            if (!flock($handle, LOCK_EX)) {
                return 0;
            }

            rewind($handle);
            $ultima = trim((string) stream_get_contents($handle));
            $hoy = ticket_workflow_today();
            if ($ultima === $hoy) {
                return 0;
            }

            $resultado = ticket_auto_close_due(false);
            rewind($handle);
            @ftruncate($handle, 0);
            fwrite($handle, $hoy);
            fflush($handle);
            ticket_workflow_log(sprintf(
                'fallback login: cerrados=%d errores=%d fecha=%s',
                (int) ($resultado['cerrados'] ?? 0),
                (int) ($resultado['errores'] ?? 0),
                $hoy
            ));

            return (int) ($resultado['cerrados'] ?? 0);
        } catch (Throwable $e) {
            ticket_workflow_log('fallback login error: ' . get_class($e));

            return 0;
        } finally {
            if (is_resource($handle)) {
                @flock($handle, LOCK_UN);
                @fclose($handle);
            }
        }
    }
}
