<?php
/**
 * Apariencia global (contrato § 14.2.2, docs/paletas.md).
 *
 * La paleta se resuelve SIEMPRE en servidor desde config_apariencia(id=1).
 * Nunca se lee de $_GET, $_POST, cookie, sesión ni localStorage. Cualquier
 * valor inesperado, tabla ausente o error de DB cae a 'verde' sin output ni
 * registros de error. El modo claro/oscuro (data-theme) es independiente.
 */

declare(strict_types=1);

if (!function_exists('apariencia_palettes')) {
    /**
     * Las cuatro paletas permitidas y sus muestras.
     *
     * El orden de swatches es: fondo, tarjeta, marca, acento, urgencia
     * (docs/paletas.md § 7). Solo se usan los tokens de la variante clara.
     *
     * @return array<string,array{label:string,description:string,swatches:list<string>}>
     */
    function apariencia_palettes(): array
    {
        return [
            'verde' => [
                'label' => 'Verde',
                'description' => 'La mesa de taller de siempre: eucalipto y petróleo.',
                'swatches' => ['#EDF0E9', '#FCFDF9', '#1F6F5F', '#E4A13A', '#C95549'],
            ],
            'azul' => [
                'label' => 'Azul',
                'description' => 'Frío y técnico, con ámbar de señal.',
                'swatches' => ['#E9EEF4', '#FBFCFE', '#1F5F9E', '#E0A03C', '#C24C55'],
            ],
            'sepia' => [
                'label' => 'Sepia',
                'description' => 'Papel de archivo, tinta cálida.',
                'swatches' => ['#F2EBDD', '#FCF8EE', '#7A4E2D', '#C58A35', '#B34A3C'],
            ],
            'mady' => [
                'label' => 'Mady',
                'description' => 'Violeta, naranja y cian del sitio de Mady.',
                'swatches' => ['#F1F2F8', '#FCFCFF', '#6A2BC2', '#FF7A00', '#D6354E'],
            ],
        ];
    }
}

if (!function_exists('apariencia_valid')) {
    /** Whitelist estricta: exacta, sin normalizar ni aceptar mayúsculas. */
    function apariencia_valid(string $paleta): bool
    {
        return in_array($paleta, ['verde', 'azul', 'sepia', 'mady'], true);
    }
}

if (!function_exists('apariencia_cache_state')) {
    /**
     * Estado por request, devuelto por referencia para poder limpiarlo.
     *
     * @return array{current: string|null}
     */
    function &apariencia_cache_state(): array
    {
        static $state = ['current' => null];

        return $state;
    }
}

if (!function_exists('apariencia_current')) {
    /** Paleta activa: valor válido de DB o 'verde' ante cualquier error. */
    function apariencia_current(): string
    {
        $state = &apariencia_cache_state();
        if (is_string($state['current'])) {
            return $state['current'];
        }

        $paleta = 'verde';
        try {
            require_once __DIR__ . '/db.php';
            $stmt = db()->prepare('SELECT paleta FROM config_apariencia WHERE id = 1 LIMIT 1');
            $stmt->execute();
            $valor = $stmt->fetchColumn();
            if (is_string($valor) && apariencia_valid($valor)) {
                $paleta = $valor;
            }
        } catch (Throwable) {
            // La app nunca debe caer por la apariencia; sin logs de DB.
            $paleta = 'verde';
        }

        $state['current'] = $paleta;

        return $paleta;
    }
}

if (!function_exists('apariencia_save')) {
    /** Upsert de la fila id=1. Devuelve false si la paleta es inválida o falla la DB. */
    function apariencia_save(string $paleta): bool
    {
        if (!apariencia_valid($paleta)) {
            return false;
        }

        try {
            require_once __DIR__ . '/db.php';
            $stmt = db()->prepare(
                'INSERT INTO config_apariencia (id, paleta) VALUES (1, ?) '
                . 'ON DUPLICATE KEY UPDATE paleta = VALUES(paleta)'
            );
            $stmt->execute([$paleta]);
        } catch (Throwable) {
            return false;
        }

        $state = &apariencia_cache_state();
        $state['current'] = $paleta;

        return true;
    }
}

if (!function_exists('apariencia_mark')) {
    /** Marca server-side: variante Mady solo para esa paleta. */
    function apariencia_mark(?string $paleta = null): string
    {
        $paleta = $paleta ?? apariencia_current();

        return $paleta === 'mady' ? 'assets/img/mark-mady.svg' : 'assets/img/mark.svg';
    }
}

if (!function_exists('apariencia_reset_cache')) {
    /** Solo tests: fuerza una nueva lectura de DB en la próxima llamada. */
    function apariencia_reset_cache(): void
    {
        $state = &apariencia_cache_state();
        $state['current'] = null;
    }
}
