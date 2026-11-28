# Tests de tkt Mady (WP-51 / WP-76a, suite v2)

Todos los comandos se ejecutan **dentro del contenedor web**. No usan
PHP/MySQL del host ni llaman a Groq real.

## Suite completa

```bash
docker compose exec -T web bash tests/run_all.sh
```

`run_all.sh` usa `set -euo pipefail` y:

1. hace `php -l` de todos los `.php` de la app (excluye `inferencia de datos/`);
2. verifica que estén presentes las suites v2 obligatorias
   (`migration_test`, `workflow_test`, `filters_test`, `ticket_actions_test`,
   `cron_test`);
3. corre **todos** los tests PHP de `tests/` en orden alfabético;
4. ejecuta `tests/smoke.sh`;
5. imprime un resumen y sale 0 sólo si todo pasa.

No invoca `docker compose` desde adentro. Verificación individual obligatoria:

```bash
docker compose exec -T web php -l tests/schema_test.php \
  tests/tickets_test.php tests/import_test.php tests/export_test.php
docker compose exec -T web php tests/health.php
```

## Tests individuales

| Test | Qué verifica |
|---|---|
| `health.php` | entorno Docker: extensiones, DB y storage escribible |
| `core_test.php` | librerías core (config, PDO, helpers, CSRF, guards) |
| `schema_test.php` | esquema v4 (14 tablas, incluida `config_apariencia` con `id`, `paleta` y `actualizado_en`; además `ticket_comentarios`, `estados.orden`, `bloquea_edicion`, fechas de cierre), FKs/índices y conteos mínimos (sólo lectura) |
| `apariencia_test.php` | 4 paletas y 5 swatches, whitelist, `current`, guardado en transacción con `ROLLBACK` y marca Mady (sin escrituras persistentes) |
| `layout_test.php` | header/footer, tabs por rol y escape **(pendiente de actualizar a v2, ver abajo)** |
| `login_test.php` | credenciales, throttle y rotación de sesión/CSRF |
| `client_picker_test.php` | endpoint de clientes por HTTP |
| `migration_test.php` | migración v2: estados, fechas de cierre, idempotencia e historial |
| `workflow_test.php` | resolver/comentar/cerrar/reabrir/cancelar y auto-cierre |
| `filters_test.php` | tabs, filtros, orden y paginación de la lista v2 |
| `ticket_actions_test.php` | APIs del modal, permisos y guard de Cerrado |
| `cron_test.php` | cron CLI, `--dry-run`, idempotencia y bloqueo HTTP |
| `tickets_test.php` | alta/edición/filtros/concurrencia; `ticket_fetch()` con 29 claves; limpia lo creado y restaura el contador dinámico |
| `groq_test.php` | modo fake, validaciones y caché (sin API key real) |
| `xlsx_test.php` | paquete OOXML y guard de `ZipArchive` |
| `import_test.php` | importación idempotente, omisión de existentes, flag `--resueltos-a-cerrados` y SQL de deploy |
| `export_test.php` | XLSX/CSV por HTTP con 19 columnas, filtro `year=2026&tab=abiertos` y guard de sesión |
| `smoke.sh` | recorrido HTTP v2 con curl/cookie jars y conteos dinámicos desde la DB |

## Smoke

```bash
docker compose exec -T web bash tests/smoke.sh
# desde el host (la URL se puede forzar, pero los conteos se leen de la DB
# dentro del contenedor):
SMOKE_BASE_URL=http://127.0.0.1:8090 bash tests/smoke.sh
```

Cubre: URLs base y login de admin/viewer con CSRF (303 → `/dashboard.php`),
dashboard con KPI *Finalizados* y sin tabla ni Exportar, `tickets.php` con tabs,
`#ticketModal` y totales por pestaña (abiertos/cerrados), viewer con Tickets
permitido y pantallas admin denegadas, guards sin sesión (401/302),
`.htaccess` (docs, CSV, inc, tests, storage y cron), búsqueda de claves de Groq
y cierre de sesiones. No crea tickets y borra sus temporales con un `trap`.

Los conteos esperados se consultan con `php -r`/PDO sobre `tkt_mady`, así que
no hay números fijos: el estado de referencia es 755 tickets, 6 abiertos,
749 Cerrado y contador 755.

## Base de datos y conteos

- El CSV histórico (`tickets_final.csv`) tiene 752 filas; la base local tiene
  755 tickets por altas posteriores. Las aserciones usan mínimos y comparación
  contra el estado previo, no el `752/3` de v1.
- `config_apariencia` tiene una sola fila (`id=1`); `apariencia_test.php` la
  escribe dentro de una transacción que siempre revierte, y deja `verde` (o el
  valor previo) sin cambios persistentes.
- `T0753`–`T0755` son altas locales reales: ningún test las modifica ni borra.
- Los tests que crean filas (`tickets_test.php`) las limpian en `finally` y
  restauran `contador_tickets` y `ultima_vez_usado`.

## Pendientes documentados (fuera del paquete WP-76a)

Dos tests siguen con expectativas fijas de v1 y **no están incluidos en los
archivos asignados a WP-76a**. No se ocultaron ni se saltaron del
`run_all.sh`; el suite termina con `FAIL: 2` por estos dos motivos:

1. `tests/layout_test.php`

   ```text
   FAIL admin: 4 tabs -> obtenidos 5
   FAIL viewer: 2 tabs -> obtenidos 3
   Resultado: 25 OK, 2 FAIL
   ```

   Comando: `docker compose exec -T web php tests/layout_test.php`.
   Causa: WP-72 agregó la pestaña **Tickets** al nav para ambos roles
   (contrato § 12.4), así que admin tiene 5 tabs y viewer 3. La app es
   correcta: actualizar las aserciones de las líneas 112 y 126 a 5 y 3 (o
   hacerlas dinámicas) en un paquete que incluya ese archivo.

2. `tests/core_test.php`

   ```text
   FAIL catálogo proveedores = 13 -> obtenido 14
   Resultado: 43 OK, 1 FAIL
   ```

   Comando: `docker compose exec -T web php tests/core_test.php`.
   Causa: la base local tiene 14 proveedores (`Proveedor 14` es el agregado); el
   seed del contrato tiene 13. El mínimo `>= 13` ya se usa en
   `schema_test.php` e `import_test.php`. Actualizar la aserción de
   `core_test.php` a `>= 13` (o al conteo dinámico) en un paquete que incluya
   ese archivo.

En ambos casos se trata de tests desactualizados, no de defectos de la app.

## Notas

- Si un test falla, no ocultarlo: reportar el comando y la salida exacta.
- No ejecutar el deploy productivo (WP-61) sin credenciales FTP del usuario.
