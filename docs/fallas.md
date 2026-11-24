# Registro de fallas — tkt Mady

**Regla:** toda cosa que no anda se registra acá, **aunque se haya corregido**.
No se borran entradas. El objetivo es que no se repita y que quede evidencia
para revisar después.

## Política de intentos

- **Máximo 3 intentos por WP.**
- Intento 1: subagente `implementador` (`opencode-go/hy4-flash-free#high`).
- Intento 2: mismo agente, con el error exacto y los archivos involucrados.
- Intento 3: subagente `general` con `opencode-go/beam-free#high`, mismo paquete
  + historial de fallos.
- Después del 3.º fallo: el WP queda **BLOQUEADO**. No hay 4.º intento.
- El orquestador puede hacer un fix de integración propio, pero lo registra como
  `FIX-ORQUESTADOR` y no lo cuenta como intento de subagente.
- Un WP bloqueado no frena los WPs independientes. Al final se reporta.

## Qué registrar

- Fecha y hora.
- WP e intento (1/2/3).
- Agente y modelo.
- Sesión del subagente (si está disponible).
- Síntoma en una línea.
- Comando que falló.
- Salida de error relevante (recortada, sin secretos).
- Archivos involucrados.
- Acción tomada (retry, cambio de modelo, fix del orquestador, bloqueo).
- Estado final (`CORREGIDO`, `BLOQUEADO`, `PENDIENTE`).

## Plantilla

```markdown
### F-000 · WP-XX · Intento N · 2026-11-23 10:00

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_...
- **Síntoma:** ...
- **Comando:** `...`
- **Error:**
  ```text
  ...
  ```
- **Archivos:** ...
- **Acción:** ...
- **Estado:** CORREGIDO | BLOQUEADO | PENDIENTE
```

## Fallas registradas

### F-001 · WP-11 · Intento 1 · 2026-11-24 01:40

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_df4c83979ffeanYXGpB2eEWKB6
- **Síntoma:** el primer `tests/core_test.php` marcó `FAIL PDO EMULATE_PREPARES=false` (exit 1).
- **Comando:** `docker compose exec -T web php tests/core_test.php`
- **Error:** `pdo_mysql` devuelve `0` (int) en `getAttribute(PDO::ATTR_EMULATE_PREPARES)`, no `false` (bool).
- **Archivos:** `tests/core_test.php` (implementación ya correcta en `inc/db.php`).
- **Acción:** se ajustó el test con cast `(bool)` y se agregó verificación de prepared statements nativos (HY093). No se tocó `db.php`.
- **Estado:** CORREGIDO. 44/44 checks OK.

### F-002 · WP-12b · Intento 1 · 2026-11-24 01:55

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_df4bf8123ffeNsY3rpxwW3ejeC
- **Síntoma:** `tests/layout_test.php` falló en “flash consumido”: la aserción buscaba `flash-error`, que también aparecía en la regla CSS scoped.
- **Comando:** `docker compose exec -T web php tests/layout_test.php`
- **Error:** falso positivo del test, no del layout.
- **Archivos:** `tests/layout_test.php`.
- **Acción:** la aserción ahora busca `<div class="flash flash-error"`.
- **Estado:** CORREGIDO. 27/27 checks OK.

### F-003 · WP-21 · Intento 1 · 2026-11-24 01:55

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_df4bf811fffeLAMsP3LVOEKTYA
- **Síntoma:** `tests/client_picker_test.php` daba 401: la sesión creada por CLI (root) no era legible por Apache (`/tmp/sess_*`, permiso denegado).
- **Comando:** `docker compose exec -T web php tests/client_picker_test.php`
- **Error:** sesión compartida con permisos incorrectos; warnings de PHP.
- **Archivos:** `tests/client_picker_test.php`.
- **Acción:** `chmod(..., 0666)` sobre el archivo de sesión dentro del test y check “sesión compartible con Apache”.
- **Estado:** CORREGIDO. 22/22 checks OK.

### F-004 · WP-31 · Intento 1 · 2026-11-24 02:15

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_df4b0dd7dffertaZ9yLQO6L9MX
- **Síntoma:** el smoke HTTP opcional devolvió `csrf_invalid` en el primer intento.
- **Comando:** `POST /api/quick_ticket.php` con `php -S` y `GROQ_FAKE=1`.
- **Error:** el token CSRF se rotó al hacer login; el smoke reutilizó el token previo.
- **Archivos:** ninguno de la app (harness de prueba).
- **Acción:** repetir el smoke usando el token de la sesión post-login.
- **Estado:** CORREGIDO. No es un defecto del endpoint.

### F-005 · WP-40 · Intento 1 · 2026-11-24 02:35

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_df4a91a1effe3FmGzdW6sQL0LR
- **Síntoma:** el harness ad-hoc de prueba abortó con `Call to undefined function str()`.
- **Comando:** `php -S ...` + script de flujo de carga rápida.
- **Error:** helper JS `str()` usado por error en un script PHP de prueba; no es código de la app.
- **Archivos:** ninguno de la app.
- **Acción:** se corrigió el harness; se eliminó el `T0753` creado por el POST previo y se restauraron contador/`ultima_vez_usado`.
- **Estado:** CORREGIDO. 16/16 checks del flujo OK.

### F-006 · WP-43a · Intento 1 · 2026-11-24 02:35

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_df4a91a15ffensEiYXfZ0SVp2g
- **Síntoma:** `tests/xlsx_test.php` falló con `Call to undefined method ZipArchive::test()`.
- **Comando:** `docker compose exec -T web php tests/xlsx_test.php`
- **Error:** PHP 8.3 no expone `ZipArchive::test()`.
- **Archivos:** `tests/xlsx_test.php`.
- **Acción:** reemplazado por `unzip -t` + `getFromName()`.
- **Estado:** CORREGIDO. 49/49 checks OK.

### F-007 · WP-45 · Intento 1 · 2026-11-24 02:35

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_df4a919e9ffeXZLrqUpC6jtZrk
- **Síntoma:** al editar un estado sin marcar el checkbox, `es_final` quedaba en 0.
- **Comando:** harness HTTP de catálogos (crear/editar estado).
- **Error:** el formulario no distinguía checkbox ausente de valor 0.
- **Archivos:** `inc/config/catalogos.php`.
- **Acción:** se corrigió la lectura del checkbox y se verificó create/edit con y sin `es_final`.
- **Estado:** CORREGIDO. HTTP OK; conteos restaurados.

### F-008 · Integración · Orquestador · 2026-11-24 02:40

- **Agente/modelo:** orquestador
- **Síntoma:** después del login, el navegador iba a `/api/dashboard.php` (404); el error iba a `/api/index.php`.
- **Comando:** `curl -i -d ... /api/auth.php`
- **Error:** redirects relativos `dashboard.php` / `index.php` desde `/api/auth.php` se resuelven bajo `/api/`.
- **Archivos:** `api/auth.php`.
- **Acción:** redirects absolutos `/dashboard.php`, `/index.php?error=1`, `/index.php?error=throttle`.
- **Estado:** CORREGIDO. Login OK → `/dashboard.php`; error → `/index.php?error=1`.

### F-009 · WP-41/WP-42 · Pruebas concurrentes · 2026-11-24 02:35

- **Agente/modelo:** implementadores en paralelo
- **Síntoma:** durante la verificación apareció un `T0753` temporal creado por otro WP; los conteos fluctuaron 752↔753.
- **Comando:** verificaciones HTTP/DB concurrentes.
- **Error:** interferencia de pruebas que crean/limpian el mismo tipo de ticket.
- **Archivos:** ninguno de la app.
- **Acción:** se repitieron las verificaciones con la DB estable; los tests de WP-30 limpian y restauran el contador.
- **Estado:** CORREGIDO. Estado final 752/752, sin tickets residuales.

