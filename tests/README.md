# Tests de tkt Mady (WP-51)

Todos los comandos se ejecutan **dentro del contenedor web**. No usan
PHP/MySQL del host ni llaman a Groq real.

## Suite completa

```bash
docker compose exec -T web bash tests/run_all.sh
```

`run_all.sh` usa `set -euo pipefail`, hace `php -l` de todos los `.php` de la
app (excluye `inferencia de datos/`), corre cada test PHP de `tests/` en orden
alfabético y por último `tests/smoke.sh`. Imprime un resumen y sale 0 sólo si
todo pasa. No invoca `docker compose` desde adentro.

## Tests individuales

| Test | Qué verifica |
|---|---|
| `health.php` | entorno Docker: extensiones, DB y storage escribible |
| `core_test.php` | librerías core (config, PDO, helpers, CSRF, guards) |
| `schema_test.php` | esquema, FKs/índices y conteos semilla (sólo lectura) |
| `layout_test.php` | header/footer, tabs por rol y escape |
| `login_test.php` | credenciales, throttle y rotación de sesión/CSRF |
| `client_picker_test.php` | endpoint de clientes por HTTP |
| `tickets_test.php` | alta/edición/filtros/concurrencia; limpia lo creado |
| `groq_test.php` | modo fake, validaciones y caché (sin API key real) |
| `xlsx_test.php` | paquete OOXML y guard de `ZipArchive` |
| `import_test.php` | importación idempotente y SQL de deploy |
| `export_test.php` | XLSX/CSV por HTTP, filtros y guard de sesión |
| `smoke.sh` | recorrido HTTP integral con curl y cookie jars temporales |

## Smoke

```bash
docker compose exec -T web bash tests/smoke.sh
# desde el host:
SMOKE_BASE_URL=http://127.0.0.1:8090 bash tests/smoke.sh
```

Cubre: `GET /`, login de admin y viewer con CSRF, pantallas por rol, export,
guards sin sesión, denegaciones de `.htaccess` y búsqueda de claves de Groq en
el árbol versionado. Cierra las sesiones que crea y borra sus temporales con
un `trap`. No crea tickets.

## Notas

- La base de desarrollo debe quedar en 752 tickets y contador 752; los tests
  que crean filas las limpian en `finally`.
- Si un test falla, no ocultarlo: reportar el comando y la salida exacta.
