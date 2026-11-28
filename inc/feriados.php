<?php
/**
 * Feriados nacionales de Argentina.
 *
 * Fuente: https://api.argentinadatos.com/v1/feriados/{año}
 * Se cachea un archivo JSON por año en storage/cache y se refresca una vez por
 * mes. Si la API falla se usa el último cache disponible o, en su defecto, se
 * continúa solo con fines de semana (nunca rompe una pantalla).
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (!function_exists('feriados_valid_date')) {
    /** Valida Y-m-d y lo devuelve normalizado, o null. */
    function feriados_valid_date(string $date): ?string
    {
        if (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', trim($date), $m) !== 1) {
            return null;
        }
        $year = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];
        if (!checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}

if (!function_exists('feriados_cache_dir')) {
    function feriados_cache_dir(): string
    {
        return dirname(__DIR__) . '/storage/cache';
    }
}

if (!function_exists('feriados_cache_path')) {
    function feriados_cache_path(int $year): string
    {
        return feriados_cache_dir() . '/feriados-' . $year . '.json';
    }
}

if (!function_exists('feriados_api_url')) {
    function feriados_api_url(int $year): string
    {
        $template = (string) config(
            'feriados.api_url',
            'https://api.argentinadatos.com/v1/feriados/%d'
        );

        return str_contains($template, '%') ? sprintf($template, $year) : rtrim($template, '/') . '/' . $year;
    }
}

if (!function_exists('feriados_http_get')) {
    /** GET JSON con cURL (o file_get_contents si no hay cURL). Null si falla. */
    function feriados_http_get(string $url, int $timeout): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_ENCODING => '',
                CURLOPT_USERAGENT => 'tkt-Mady/1.0',
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if (is_string($body) && $status === 200) {
                return $body;
            }

            return null;
        }

        if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOL)) {
            return null;
        }
        $context = stream_context_create([
            'http' => [
                'timeout' => $timeout,
                'header' => "Accept: application/json\r\n",
                'user_agent' => 'tkt-Mady/1.0',
            ],
        ]);
        $body = @file_get_contents($url, false, $context);

        return is_string($body) ? $body : null;
    }
}

if (!function_exists('feriados_normalize')) {
    /** @return array<string,string> fecha => nombre */
    function feriados_normalize(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $fecha => $nombre) {
            $valid = is_string($fecha) ? feriados_valid_date($fecha) : null;
            if ($valid === null) {
                continue;
            }
            $out[$valid] = is_string($nombre) && trim($nombre) !== ''
                ? trim($nombre)
                : 'Feriado nacional';
        }
        ksort($out);

        return $out;
    }
}

if (!function_exists('feriados_cache_read')) {
    /** @return array{ok?:bool,fetched_at?:int,retry_at?:int,holidays?:array<string,string>} */
    function feriados_cache_read(int $year): array
    {
        $path = feriados_cache_path($year);
        if (!is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }
}

if (!function_exists('feriados_cache_write')) {
    function feriados_cache_write(int $year, array $data): void
    {
        $dir = feriados_cache_dir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }
        $path = feriados_cache_path($year);
        $tmp = $path . '.tmp.' . getmypid();
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return;
        }
        if (@file_put_contents($tmp, $json, LOCK_EX) !== false) {
            @rename($tmp, $path);
        }
        if (is_file($tmp)) {
            @unlink($tmp);
        }
    }
}

if (!function_exists('feriados_cache_usable')) {
    function feriados_cache_usable(array $cache): bool
    {
        if (!is_array($cache['holidays'] ?? null)) {
            return false;
        }
        if (($cache['ok'] ?? false) !== true) {
            return (int) ($cache['retry_at'] ?? 0) > time();
        }
        $fetched = (int) ($cache['fetched_at'] ?? 0);
        if ($fetched <= 0) {
            return false;
        }
        $ttl = (int) config('feriados.cache_ttl', 30 * 86400);
        if (time() - $fetched > $ttl) {
            return false;
        }

        // Refresco mensual: si se guardó en otro mes, se vuelve a consultar.
        return date('Y-m', $fetched) === date('Y-m');
    }
}

if (!function_exists('feriados_fetch')) {
    /** @return array<string,string>|null null si la API falla */
    function feriados_fetch(int $year): ?array
    {
        $timeout = max(2, (int) config('feriados.timeout', 6));
        $body = feriados_http_get(feriados_api_url($year), $timeout);
        if ($body === null) {
            return null;
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return null;
        }

        $out = [];
        foreach ($data as $row) {
            if (!is_array($row) || !is_string($row['fecha'] ?? null)) {
                continue;
            }
            $fecha = feriados_valid_date((string) $row['fecha']);
            if ($fecha === null) {
                continue;
            }
            $nombre = is_string($row['nombre'] ?? null) && trim((string) $row['nombre']) !== ''
                ? trim((string) $row['nombre'])
                : 'Feriado nacional';
            $out[$fecha] = $nombre;
        }
        ksort($out);

        return $out;
    }
}

if (!function_exists('feriados_year')) {
    /**
     * Feriados del año, indexados por fecha. Cachea en storage/cache y refresca
     * una vez por mes. Nunca lanza excepciones.
     *
     * @return array<string,string>
     */
    function feriados_year(int $year): array
    {
        static $memo = [];

        if ($year < 2016 || $year > 2100) {
            return [];
        }
        if (array_key_exists($year, $memo)) {
            return $memo[$year];
        }

        $cache = feriados_cache_read($year);
        if (feriados_cache_usable($cache)) {
            $memo[$year] = feriados_normalize($cache['holidays'] ?? []);
            return $memo[$year];
        }

        $fresh = feriados_fetch($year);
        if ($fresh !== null) {
            feriados_cache_write($year, [
                'ok' => true,
                'source' => feriados_api_url($year),
                'fetched_at' => time(),
                'retry_at' => 0,
                'holidays' => $fresh,
            ]);
            $memo[$year] = $fresh;
            return $memo[$year];
        }

        // Falló la API: mantener lo último bueno y reintentar en una hora.
        $previous = feriados_normalize($cache['holidays'] ?? []);
        feriados_cache_write($year, [
            'ok' => false,
            'source' => feriados_api_url($year),
            'fetched_at' => (int) ($cache['fetched_at'] ?? 0),
            'retry_at' => time() + 3600,
            'holidays' => $previous,
        ]);
        $memo[$year] = $previous;
        return $memo[$year];
    }
}

if (!function_exists('feriados_is_holiday')) {
    function feriados_is_holiday(string $date): bool
    {
        $valid = feriados_valid_date($date);
        if ($valid === null) {
            return false;
        }
        $year = (int) substr($valid, 0, 4);

        return array_key_exists($valid, feriados_year($year));
    }
}

if (!function_exists('feriados_between')) {
    /**
     * Feriados con fecha posterior a $desde y hasta $hasta inclusive.
     *
     * @return array<string,string>
     */
    function feriados_between(string $desde, string $hasta): array
    {
        $from = feriados_valid_date($desde);
        $to = feriados_valid_date($hasta);
        if ($from === null || $to === null || $to <= $from) {
            return [];
        }

        $yearFrom = (int) substr($from, 0, 4);
        $yearTo = (int) substr($to, 0, 4);
        $out = [];
        for ($year = $yearFrom; $year <= $yearTo; $year++) {
            foreach (feriados_year($year) as $fecha => $nombre) {
                if ($fecha > $from && $fecha <= $to) {
                    $out[$fecha] = $nombre;
                }
            }
        }
        ksort($out);

        return $out;
    }
}
