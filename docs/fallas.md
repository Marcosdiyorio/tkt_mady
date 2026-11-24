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

