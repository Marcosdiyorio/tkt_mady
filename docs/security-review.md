# Revisión de seguridad — tkt Mady

**Fecha:** 2026-11-23
**WP:** WP-52 (Seguridad) — reintento enfocado (intento 2)
**Alcance:** revisión técnica de la aplicación tal como quedó después de las
oleadas 0 a 5. **Solo documentación**: en este intento no se editó código de la
app, ni `.htaccess`, PHP, JS, `.env` ni tests. Los dos arreglos que se citan como
`MITIGADO` fueron aplicados por el orquestador antes de esta revisión y se
verifican acá.

---

## 1. Alcance y entorno

### 1.1 Alcance revisado

- Autenticación, sesión, control de acceso por rol y CSRF.
- Inyección SQL y XSS en pantallas y APIs.
- Inyección de fórmulas en exportaciones CSV/XLSX.
- Secretos: presencia de API keys en el árbol versionado, el frontend y los logs.
- Configuración del servidor web (`.htaccess`) y cabeceras de respuesta.
- Rate limiting, política de contraseñas y manejo de errores.
- Superficie de archivos internos y directorios de trabajo expuestos por HTTP.

### 1.2 Entorno

| Ítem | Valor |
|---|---|
| Aplicación | Docker Compose (`tktmady-web-1`, `tktmady-db-1`), ambos `healthy` |
| Web | `http://127.0.0.1:8090` |
| DB | `127.0.0.1:3307`, MariaDB 11.4.13, bases `tkt_mady` y `tkt_mady_test` |
| PHP | 8.3.37; extensiones `pdo_mysql`, `curl`, `mbstring`, `zip`, `json`, `session` |
| Servidor web | Apache con `mod_rewrite` y `mod_headers` |
| Zona horaria de negocio | `America/Argentina/Buenos_Aires` |
| Estado de la revisión | entorno local aislado; **sin despliegue a producción** |

### 1.3 Metodología

Revisión estática (lectura de código y configuración) más comprobación dinámica
con `curl` y payloads sobre el entorno local. No se usaron credenciales reales
ni datos de clientes. Se ejecutaron `tests/health.php` y la suite completa
`tests/run_all.sh`.

---

## 2. Hallazgos

| ID | Sev. | Archivo / línea | Descripción | Evidencia | Recomendación | Estado |
|---|---|---|---|---|---|---|
| S-01 | **MEDIUM** | `.htaccess:15` | El directorio `inferencia de datos/` contiene un espacio y no era alcanzado por el patrón `^(docs\|sql\|tests\|storage\|docker\|inc)(/\|$)`, por lo que sus artefactos de trabajo podían ser servidos por HTTP. | Antes: sin regla específica. Ahora: `RewriteRule ^inferencia - [F,L]`. Verificación actual: las tres rutas de prueba devuelven **403** (ver §2.1). | Mantener la regla `^inferencia` en `.htaccess` y replicarla en el hosting (cPanel) durante el deploy. Idealmente, mover el directorio fuera del docroot. | **MITIGADO** |
| S-02 | **LOW** | `inc/config.example.php:13` | El archivo de ejemplo tenía `debug=true` por defecto; copiarlo tal cual a producción habilitaba salida de depuración. | Valor actual: `'debug' => filter_var(getenv('TKT_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL)`. En local, `TKT_DEBUG=true` vive solo en `.env` (ignorado por Git: `.gitignore:2`). | Mantener `false` como default del ejemplo; activar `TKT_DEBUG` únicamente en local y nunca en el hosting. | **MITIGADO** |
| S-03 | INFO | `docs/deploy.md:52` | Permisos `0777` en `storage/` dentro del contenedor Docker local (necesario para escritura compartida durante el desarrollo). | `tests/health.php` reporta `storage_writable: true`. `docs/deploy.md:52` documenta **775** para carpetas y **644** para archivos en cPanel. | Aplicar 775/644 en producción y verificar que `storage/` llegue vacío salvo su `.htaccess`. | **ACEPTADO** (local) / obligatorio en deploy |
| S-04 | INFO | `docs/contratos.md` §2.3, §5.6; tabla `config_ia` | La API key de Groq se persiste en texto plano en `config_ia.api_key`, requisito explícito del brief. | La key se muestra enmascarada en Configuración; no viaja al frontend; la fila del seed tiene la key vacía; el acceso a la tabla está restringido a administradores de la app y a la DB. | Restringir el acceso a la base en el hosting, no volcar la tabla en logs ni exportaciones, y considerar cifrado en reposo si el proveedor lo ofrece (fuera del alcance de v1). | **ACEPTADO** |
| S-05 | INFO | `sql/seed.sql`; `docs/deploy.md` | Las credenciales iniciales del seed son conocidas y públicas (ver `docs/contratos.md` §2.3), por lo que deben cambiarse antes de exponer la app. | Existe el panel Configuración → Usuarios para reset de contraseñas; el checklist de deploy las marca como cambio obligatorio. | Cambiar ambas contraseñas durante WP-60/WP-61 y desactivar usuarios que no se usen. | **ACEPTADO** / pendiente de deploy |
| S-06 | INFO | `docs/plan.md` §2; WP-00 | La API key de Groq que estaba en el mockup original fue redactada del árbol versionado; su revocación sigue siendo una tarea del usuario. | `grep -R -E "gsk_[A-Za-z0-9]{20,}"` sobre `.php`, `.html`, `.js` y `.md`: **sin resultados**. La cadena `gsk_` aparece solo en la documentación de esta revisión; no hay key real en HTML/JS, logs ni en la DB de desarrollo (`config_ia.api_key` vacío). | Revocar la key histórica y generar una nueva antes de cargarla en Configuración (tarea registrada como pendiente del usuario). | **ACEPTADO** / revocación pendiente del usuario |

### 2.1 Evidencia de la mitigación S-01 (comprobación de este intento)

```text
$ for p in 'inferencia%20de%20datos/generar_final.py' \
           'inferencia%20de%20datos/Chat%20con%20oscar.txt' \
           'inferencia%20de%20datos/analisis_inicial.md'; do
    curl -s -o /dev/null -w '%{http_code}\n' "http://127.0.0.1:8090/$p"
  done
403
403
403
```

### 2.2 Evidencia de la mitigación S-02 (comprobación de este intento)

```text
$ grep -n -i debug inc/config.example.php
13:        'debug' => filter_var(getenv('TKT_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL),

$ grep -n TKT_DEBUG .env        # archivo local, ignorado por Git
7:TKT_DEBUG=true
$ grep -n '\.env' .gitignore
2:.env
```

---

## 3. Resultado global

**No hay hallazgos CRÍTICOS ni ALTOS, abiertos o cerrados.**

- **CRÍTICOS:** 0 · **ALTOS:** 0 · **MEDIUM:** 1 (S-01, MITIGADO) · **LOW:** 1
  (S-02, MITIGADO) · **INFO:** 4 (S-03 a S-06, ACEPTADOS / condicionados al deploy).
- **Abiertos:** 0. Los dos únicos hallazgos con impacto real ya están mitigados y
  verificados en este intento.
- Los riesgos INFO restantes son decisiones de diseño del brief o tareas del
  procedimiento de deploy; ninguno bloquea la aceptación de WP-52.
- Conclusión: **la superficie revisada cumple los criterios de seguridad del
  plan** (sin secretos en repo/frontend, CSRF, roles, XSS/SQLi/CSV injection
  cubiertos y `.htaccess` denegando internos).

---

## 4. Checklist de los 14 puntos

| # | Control | Resultado | Evidencia |
|---|---|---|---|
| 1 | **Secretos en el árbol versionado** | OK | `grep -R -E "gsk_[A-Za-z0-9]{20,}"` sin resultados; `.env` ignorado (`.gitignore:2`); sin API keys en HTML/JS. |
| 2 | **Secretos en logs y respuestas** | OK | Logs sin key; `storage/logs/groq.log` registra modelo, latencia y status, sin key ni texto completo; las APIs no devuelven key, prompt ni raw de Groq. |
| 3 | **`.htaccess` / archivos internos** | OK | 403 en `docs/`, `inc/`, `sql/`, `tests/`, `storage/`, `docker/`, CSV, README/AGENTS, `.env` y `.git`; sin directory listing (`Options -Indexes`). |
| 4 | **`inferencia de datos/` bloqueado** | OK (mitigado) | `RewriteRule ^inferencia - [F,L]` en `.htaccess:15`; tres rutas de prueba devuelven 403 (§2.1). |
| 5 | **Debug deshabilitado por defecto** | OK (mitigado) | `inc/config.example.php:13` usa `?: 'false'`; `TKT_DEBUG=true` solo en `.env` local (§2.2). |
| 6 | **Cookie de sesión** | OK | `TKTMADY_SESS`; `HttpOnly; SameSite=Lax` observado en `Set-Cookie`; `Secure` cuando HTTPS; `session.use_strict_mode=1`. |
| 7 | **Ciclo de vida de sesión** | OK | `session_regenerate_id(true)` al login (`inc/auth.php:107`); timeout 2 h (`session_lifetime=7200`); logout POST con CSRF, GET devuelve 405. |
| 8 | **CSRF** | OK | `inc/csrf.php` usa token de 32 bytes y `hash_equals` (`:50`); APIs y logout rechazan token ausente/inválido (422/303 sin cerrar sesión); rotación al login. |
| 9 | **Roles / control de acceso** | OK | `require_login()` / `require_admin()` en pantallas y APIs (`carga_completa.php:15`, `configuracion.php:19`, `api/groq_models.php:16`, `api/update_ticket.php:32`). Viewer: 200 en dashboard/carga rápida/export, 403 en carga completa/config y APIs admin. |
| 10 | **Inyección SQL** | OK | Consultas preparadas con PDO; IDs y filtros validados con whitelists. Payloads en filtros e IDs: sin bypass y sin errores SQL. |
| 11 | **XSS** | OK | Escape con `e()` (`inc/helpers.php:13`) y `textContent` en JS. Payloads `<script>` en títulos e IDs se renderizan como texto. |
| 12 | **Inyección en exportaciones** | OK | CSV prefija `'` si el valor empieza con `=`, `+`, `-` o `@` (`export.php:98-112`); XLSX escribe todas las celdas como `inlineStr` (`inc/xlsx.php:12,260,274`), sin fórmulas. |
| 13 | **Cabeceras de seguridad y rate limit** | OK | `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-Robots-Tag: noindex, nofollow` (`.htaccess:20-23`). Throttle de login 5/15 min (`api/auth.php:49-51`) y 10 procesamientos/min por sesión en carga rápida; sin bloqueo permanente. |
| 14 | **Contraseñas y verificación continua** | OK | `PASSWORD_BCRYPT` cost 12 (`inc/config/usuarios.php:114,146,219`), mínimo 8 caracteres; defaults documentados para cambio obligatorio. `tests/health.php`: OK. `tests/run_all.sh`: **13 suites OK, 0 FAIL** (incluye 39/39 de tickets y 49/49 de XLSX). |

---

## 5. Notas sobre riesgos aceptados

1. **API key en base de datos (S-04).** Es un requisito funcional del brief: la
   key se administra desde Configuración y el servidor la usa para llamar a
   Groq. Mitigaciones vigentes: acceso restringido a administradores, key
   enmascarada en la UI, nunca devuelta al frontend ni escrita en logs. Riesgo
   residual: cualquier persona con acceso directo a la DB puede leerla. Debe
   protegerse el acceso a phpMyAdmin en el deploy.
2. **Credenciales por defecto (S-05).** El seed incluye cuentas con contraseñas
   conocidas para permitir el desarrollo y las pruebas. Son inaceptables en
   producción: el checklist de deploy exige cambiarlas y revisar los usuarios
   activos antes del smoke productivo.
3. **`storage/` con permisos amplios en local (S-03).** Dentro del contenedor se
   usa 0777 para que Apache y los scripts CLI puedan escribir. En cPanel se
   documenta 775 para carpetas y 644 para archivos. No exponer el contenido de
   `storage/` por HTTP: ya está denegado por `.htaccess` y debe llegar vacío al
   hosting.
4. **Key histórica de Groq (S-06).** Fue redactada del repositorio, pero la
   redacción no equivale a revocación. Hasta que el usuario la revoque y emita
   una nueva, debe considerarse comprometida. No se registra su valor en este
   ni en ningún documento.
5. **Sin despliegue evaluado.** Esta revisión cubre el entorno local. La
   configuración real de HTTPS, permisos y acceso a la base en cPanel queda
   fuera de alcance y se verifica en WP-60/WP-61.

---

## 6. Verificación ejecutada en este intento

```text
$ docker compose exec -T web php tests/health.php
{
    "php_version": "8.3.37",
    "extensions": { "pdo_mysql": true, "curl": true, "mbstring": true,
                    "zip": true, "json": true, "session": true },
    "db": true, "db_version": "11.4.13-MariaDB-ubu2404", "db_error": null,
    "storage_writable": true
}

$ docker compose exec -T web bash tests/run_all.sh
=== RESUMEN ===
OK: 13  FAIL: 0
SUITE VERDE

$ curl -s -D - -o /dev/null http://127.0.0.1:8090/index.php
HTTP/1.1 200 OK
Set-Cookie: TKTMADY_SESS=[redactado]; path=/; HttpOnly; SameSite=Lax
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
Referrer-Policy: strict-origin-when-cross-origin
X-Robots-Tag: noindex, nofollow
```

No se modificaron archivos de aplicación. Este documento no contiene API keys,
tokens, contraseñas ni datos de clientes.

---

## 7. v2 — endpoints y cierre automático (WP-76, reintento 2)

**Fecha:** 2026-11-28. **Alcance:** superficie nueva de la oleada 7 — endpoints
de detalle y acciones de tickets, permisos viewer/admin, bloqueo de Cerrado,
CSRF, SQLi/XSS y cron de cierre automático. **Solo documentación**: no se editó
código, `.htaccess`, tests ni datos de la app (salvo la restauración del
incidente §7.4, realizada por el harness antes de esta revisión).

### 7.1 Alcance v2

- Endpoints revisados: `GET api/ticket_detail.php` y los cinco POST
  `api/ticket_comment.php`, `api/ticket_resolve.php`, `api/ticket_close.php`,
  `api/ticket_reopen.php` y `api/ticket_cancel.php`; además
  `api/update_ticket.php` (admin).
- Guardas de sesión y rol, CSRF en todos los POST, bloqueo de Cerrado y
  Cancelado, validaciones de resolver/reabrir, y exposición del cron por HTTP.
- SQLi en el filtro `q`, XSS en comentarios y títulos, secretos, y exposición de
  la key o el prompt de Groq en el detalle y en el modal.
- Verificación con `curl` sobre `http://127.0.0.1:8090` con sesiones de
  administrador y viewer. La key de Groq vive solo en la base y en
  Configuración; no se manipuló ni se registró su valor.

### 7.2 Hallazgos v2

Todos los hallazgos de esta superficie son de tipo **INFO** y quedan
**ACEPTADOS** porque describen controles que funcionan como dispone
`docs/contratos.md` §12.3 y §12.9.

| ID | Sev. | Control verificado | Evidencia | Estado |
|---|---|---|---|---|
| V-01 | INFO | Guard de sesión y método HTTP | Sin sesión: **401** en `ticket_detail.php` y en los 5 POST; GET sobre endpoints POST-only → **405**. | ACEPTADO |
| V-02 | INFO | CSRF en los 5 POST | Token ausente o inválido → **422** en los cinco endpoints. | ACEPTADO |
| V-03 | INFO | Roles y permisos | Viewer → **403** en close/reopen/cancel y en `update_ticket.php` (admin); viewer sí puede comentar y resolver, según el contrato. | ACEPTADO |
| V-04 | INFO | Estado Cerrado (bloqueo) | Cerrado → **403** al comentar, editar y resolver; queda read-only. | ACEPTADO |
| V-05 | INFO | Validaciones de workflow | Resolver sin checkbox o sin comentario → **422**; reabrir sin comentario → **422**. | ACEPTADO |
| V-06 | INFO | Cron de cierre automático | `/cron/` y `/cron/auto_close_tickets.php` → **403** por web; el script es solo CLI con `--dry-run`. | ACEPTADO |
| V-07 | INFO | Archivos internos | `.htaccess` devuelve **403** en `docs/`, `tests/`, `inc/`, `sql/`, `storage/`, CSV, `cron/` y `.env`. | ACEPTADO |
| V-08 | INFO | Inyección SQL en `q` | Payloads `' OR 1=1 --` y `UNION SELECT` → **200** sin errores SQL ni bypass; la tabla sigue en 755 tickets. | ACEPTADO |
| V-09 | INFO | XSS en comentarios y títulos | Contenido escapado; el modal usa `textContent` y no `innerHTML` con datos del servidor (ver `docs/qa-visual.md` §8.3). | ACEPTADO |
| V-10 | INFO | Secretos y key de Groq | Sin secretos nuevos; la key solo está en la DB; `ticket_detail` no devuelve key ni prompt y el modal no los expone. | ACEPTADO |

**Resultado v2: 0 CRÍTICOS, 0 ALTOS, 0 hallazgos abiertos.** Los riesgos
ACEPTADOS de la revisión v1 (§5) se mantienen sin cambios: key en texto plano en
la DB (requisito del brief), contraseñas default del seed a cambiar en el
deploy, `storage/` con 0777 en local (775 en producción) y la key histórica a
revocar por el usuario. Ninguno es nuevo ni bloquea la aceptación de WP-76.

### 7.3 Checklist de endpoints, roles, CSRF, Cerrado y cron

| # | Control | Resultado | Evidencia |
|---|---|---|---|
| 1 | `ticket_detail.php` sin sesión | OK | 401; con sesión devuelve ticket, comentarios, catálogos y `permisos`, sin key ni prompt. |
| 2 | Métodos HTTP de las 5 acciones | OK | POST requerido; GET → 405. |
| 3 | CSRF en las 5 acciones | OK | Token ausente/inválido → 422; las peticiones legítimas con token válido funcionan. |
| 4 | Viewer: permisos permitidos | OK | Puede comentar y resolver (con comentario + checkbox), según §12.3. |
| 5 | Viewer: permisos denegados | OK | 403 en close, reopen, cancel y en `update_ticket.php`. |
| 6 | Admin: acciones de estado | OK | Cerrar desde Resuelto, reabrir desde Cerrado con comentario, cancelar sin borrado físico. |
| 7 | Resolver incompleto | OK | Sin checkbox o sin comentario → 422; sin cambiar el estado del ticket. |
| 8 | Reabrir sin comentario | OK | 422; el ticket permanece Cerrado. |
| 9 | Ticket Cerrado | OK | 403 al comentar, editar y resolver; sin formulario editable ni caja de comentario en el modal. |
| 10 | `update_ticket.php` | OK | Guard admin + CSRF; rechaza `bloquea_edicion=1` y el paso a Resuelto/Cerrado/Cancelado. |
| 11 | Cron por HTTP | OK | 403 en `/cron/` y en `auto_close_tickets.php`; solo CLI, idempotente y con lock diario. |
| 12 | `.htaccess` v2 | OK | 403 en `docs/`, `tests/`, `inc/`, `sql/`, `storage/`, CSV, `cron/` y `.env`. |
| 13 | SQLi en filtros | OK | Consultas preparadas; los payloads en `q` no alteran los resultados ni los conteos. |
| 14 | XSS en comentarios/títulos | OK | Escape en servidor y `textContent` en el modal; el payload `<script>` se ve como texto. |
| 15 | Secretos en respuestas | OK | Sin key/prompt/raw de Groq en `ticket_detail` ni en el frontend. |
| 16 | Suite y tests del WP | OK | `ticket_actions_test.php` 77/77, `cron_test.php` 25/25, `workflow_test.php` 63/63; `run_all.sh` 23 suites, 0 fail. |

### 7.4 Incidente del harness de prueba (no vulnerabilidad)

Durante el barrido de CSRF, un bucle del **harness de prueba** mutó el ticket
`T0750`, dejándolo fuera de su estado original y con comentarios e historial
agregados. Se restauró a **Pendiente** con `fecha_resolucion`,
`fecha_cierre_programado` y `fecha_cierre` en `NULL`; se eliminaron los
**4 comentarios** y las **11 filas** de `historial_tickets` generadas por esa
prueba. Verificación final de la base de desarrollo: **755 tickets · 749
Cerrado · 6 Pendiente · 0 Resuelto · 0 comentarios**, sin artefactos
residuales.

**Clasificación:** incidente del harness de prueba, **no una vulnerabilidad de
la aplicación**: los endpoints respondieron según el token y los permisos con
los que se los invocó. No quedaron datos de prueba en la base de desarrollo y
no se expusieron secretos ni datos de clientes. Se reporta al orquestador para
su registro en `docs/fallas.md`.

### 7.5 Verificación y conclusión

```text
$ docker compose exec -T web php tests/health.php
{ "php_version": "8.3.37", ..., "db": true, "db_error": null, "storage_writable": true }

$ docker compose exec -T web bash tests/run_all.sh
=== RESUMEN ===
OK: 23  FAIL: 0
SUITE VERDE
```

`tests/health.php` y `tests/run_all.sh` se ejecutaron en este intento: el
primero devolvió `db: true`, `db_error: null` y `storage_writable: true`, y el
segundo terminó con 23 suites OK y 0 fail (incluye `ticket_actions_test.php`
77/77, `cron_test.php` 25/25, `workflow_test.php` 63/63 y el smoke HTTP 53/53,
sin falsos positivos del scan de secretos). No se corrió `php -l` sobre archivos
propios: los únicos tocados son Markdown.

**Conclusión v2:** la superficie nueva cumple los criterios de seguridad del
plan y del contrato §12.9. No hay hallazgos críticos ni altos, abiertos o
cerrados; los controles de sesión, CSRF, roles, bloqueo de Cerrado, cron y
escapado funcionan. Quedan únicamente los riesgos ACEPTADOS heredados de v1 y
el deploy productivo (WP-61), pendiente de credenciales del usuario. Este
documento no contiene API keys, tokens, contraseñas ni datos de clientes.
