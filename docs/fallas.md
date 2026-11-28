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

### F-010 · WP-52 · Intento 1 · 2026-11-24 02:55

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_df49c3a33ffeI0KBF8L31Xmu1A
- **Síntoma:** el agente alcanzó el máximo de pasos antes de escribir `docs/security-review.md`.
- **Comando:** revisión manual/curl.
- **Error:** límite de pasos del subagente; no es un problema técnico.
- **Archivos:** ninguno creado.
- **Acción:** reintento enfocado (intento 2) con la evidencia ya recolectada.
- **Estado:** CORREGIDO. `docs/security-review.md` creado; sin críticos/altos abiertos.

### F-011 · WP-53 · Intento 1 · 2026-11-24 02:55

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_df49c3a30ffe13mH46Mi46orxC
- **Síntoma:** el subagente terminó sin respuesta de texto ni informe; dejó 3 fixes CSS aplicados.
- **Comando:** QA visual con Chromium.
- **Error:** límite/cierre anómalo del subagente.
- **Archivos:** `assets/css/pages/dashboard.css`, `config-catalogos.css`, `config-usuarios.css`.
- **Acción:** reintento enfocado (intento 2) que conservó los CSS y creó `docs/qa-visual.md`.
- **Estado:** CORREGIDO. 68 mediciones, 0 overflow.

### F-012 · Seguridad · WP-52 · 2026-11-24 03:00

- **Agente/modelo:** WP-52 + orquestador
- **Síntoma:** `inferencia de datos/` no quedaba bloqueado por `.htaccess` por el espacio en el nombre; `inc/config.example.php` tenía `debug=true` por defecto.
- **Comando:** `curl` a `inferencia%20de%20datos/...`; `grep debug inc/config.example.php`.
- **Error:** regla `^(inferencia|docs|...)` no matcheaba `inferencia de datos`; default de debug riesgoso para producción.
- **Archivos:** `.htaccess`, `inc/config.example.php`.
- **Acción:** `RewriteRule ^inferencia - [F,L]`; default `debug=false` (local sigue con `TKT_DEBUG=true` en `.env`).
- **Estado:** MITIGADO. Las 3 URLs de prueba devuelven 403; suite verde.

### F-013 · WP-51/WP-53 · 2026-11-24 03:05

- **Agente/modelo:** WP-53 + orquestador
- **Síntoma:** `tests/smoke.sh` falló con “sin claves de Groq” porque el patrón `gsk_` encontraba su propia mención en `docs/security-review.md`.
- **Comando:** `docker compose exec -T web bash tests/run_all.sh`
- **Error:** falso positivo del scan de secretos, no una key real.
- **Archivos:** `tests/smoke.sh`.
- **Acción:** patrón estricto `gsk_[A-Za-z0-9]{20,}` y `grep -E`.
- **Estado:** CORREGIDO. `run_all.sh`: 13 suites, 0 fail.

### F-014 · WP-70 · Intento 1 · 2026-11-28 11:55

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddd5ce118ffeqaDCoDnOuuuTMd
- **Síntoma:** el harness de una base scratch falló con `ERROR 1054` al intentar actualizar `estados.orden` después de haber dropeado esas columnas en el scratch.
- **Comando:** prueba manual en DB scratch.
- **Error:** secuencia del harness de prueba, no del SQL de migración.
- **Archivos:** ninguno de la app (scratch DB).
- **Acción:** se rehizo el scratch; `schema.sql` + `seed.sql` + migración aplicaron dos veces sin errores.
- **Estado:** CORREGIDO. `tests/migration_test.php` 35/35 OK; DB local 749 Cerrado / 6 Pendiente / 0 Resuelto.

### F-015 · WP-70b · Intento 1 · 2026-11-28 12:10

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddd572601fferMR2bmq8MUr1Wb
- **Síntoma:** el harness de prueba asumió `id=8` para el estado de prueba y al limpiar bajó el `AUTO_INCREMENT` de `estados` a 8.
- **Comando:** harness HTTP + limpieza SQL directa.
- **Error:** supuesto incorrecto del harness (el auto-increment real era 13).
- **Archivos:** ninguno de la app (datos de prueba).
- **Acción:** se restauró el `AUTO_INCREMENT` a 13 y se repitió el harness con ID dinámico.
- **Estado:** CORREGIDO. 42/42 checks del harness; 7 estados originales intactos.

### F-016 · WP-73 · Intento 1 · 2026-11-28 12:25

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddd4d2433ffegg22qSltkzue8g
- **Síntoma:** el harness HTTP de `tests/ticket_actions_test.php` emitió warnings de sesión y usó sesiones conjuntas.
- **Comando:** `docker compose exec -T web php tests/ticket_actions_test.php`
- **Error:** sesión CLI iniciada/regenerada después de imprimir salida; IDs de sesión no independientes.
- **Archivos:** `tests/ticket_actions_test.php`.
- **Acción:** crear sesiones antes de cualquier `echo` y usar `session_regenerate_id(false)` para admin/viewer.
- **Estado:** CORREGIDO. 77/77 checks OK.

### F-017 · WP-73 · Intento 1 · 2026-11-28 12:25

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddd4d2433ffegg22qSltkzue8g
- **Síntoma:** una aserción de “reabrir: fechas limpias” falló porque `?? 'x'` reemplazaba valores `null`.
- **Comando:** `docker compose exec -T web php tests/ticket_actions_test.php`
- **Error:** bug del test, no de la app.
- **Archivos:** `tests/ticket_actions_test.php`.
- **Acción:** usar `array_key_exists` + comparación estricta.
- **Estado:** CORREGIDO. 77/77 checks OK.

### F-018 · WP-75 · Intento 1 · 2026-11-28 12:40

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddd4d2431ffe3LOoyGntoqZpcc
- **Síntoma:** el subagente terminó sin respuesta de texto; los archivos y tests sí quedaron creados.
- **Comando:** revisión del orquestador.
- **Error:** cierre anómalo del subagente, no de la app.
- **Archivos:** `cron/auto_close_tickets.php`, `api/auth.php`, `.htaccess`, `docs/deploy.md`, `tests/cron_test.php`.
- **Acción:** el orquestador ejecutó `tests/cron_test.php` (25/25), cron `--dry-run` (0), 403 de `/cron/` y health.
- **Estado:** CORREGIDO. WP-75 aceptado por verificación del orquestador.

### F-019 · WP-74 · Revisión de integración · 2026-11-28 12:55

- **Agente/modelo:** orquestador
- **Síntoma:** el modal no podía cambiar el cliente porque `api/ticket_detail.php` no devolvía `catalogos.clientes` (el JS lo toleraba, pero dejaba el select deshabilitado).
- **Comando:** revisión de `api/ticket_detail.php` y `ticket-modal.js`.
- **Error:** gap funcional entre el contrato §12.5 y la necesidad del ABM.
- **Archivos:** `api/ticket_detail.php`, `tests/ticket_actions_test.php`, `docs/contratos.md`.
- **Acción:** agregar `clientes` a `catalogos`; actualizar el test a 7 catálogos y el contrato.
- **Estado:** CORREGIDO. `tests/ticket_actions_test.php` 77/77; el modal ya puede cambiar cliente.

### F-020 · WP-76a · Intento 1 · 2026-11-28 13:10

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddd3f005bffesydQTHX4xnbaID
- **Síntoma:** `run_all.sh` quedó en `OK: 21 / FAIL: 2` por tests v1 fuera del paquete: `core_test` esperaba 13 proveedores y hay 14; `layout_test` esperaba 4/2 tabs y ahora hay 5/3.
- **Comando:** `docker compose exec -T web bash tests/run_all.sh`
- **Error:** expectativas obsoletas, no bugs de app.
- **Archivos:** `tests/core_test.php`, `tests/layout_test.php`.
- **Acción:** el orquestador cambió proveedores a mínimo `>=13` y tabs a 5/3.
- **Estado:** CORREGIDO. `run_all.sh` 23 suites, 0 fail.

### F-021 · WP-76b · Intento 1 · 2026-11-28 13:10

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddd3f005affePOgMIoB7wZpze0
- **Síntoma:** el agente alcanzó el máximo de pasos (472/472) y no escribió las secciones v2 de QA/seguridad.
- **Comando:** máxima de pasos del subagente.
- **Error:** límite de pasos, no problema técnico.
- **Archivos:** `assets/css/pages/tickets.css` (fix aplicado), docs pendientes.
- **Acción:** reintento enfocado solo documentación (intento 2), con la evidencia ya recolectada.
- **Estado:** CORREGIDO. `docs/qa-visual.md` §8 y `docs/security-review.md` §7 agregados.

### F-022 · WP-76b · Incidente de harness · 2026-11-28 13:10

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddd3f005affePOgMIoB7wZpze0
- **Síntoma:** un loop de prueba con CSRF válido mutó el ticket real `T0750` (resolver/cerrar/reabrir/cancelar).
- **Comando:** harness HTTP de seguridad.
- **Error:** el harness usó un token válido y apuntó a un ticket real.
- **Archivos:** DB `tkt_mady` (ticket T0750, comentarios/historial).
- **Acción:** restaurado T0750 a Pendiente con fechas NULL; borrados 4 comentarios y 11 filas de historial propias; verificado 755/749/6/0 y 0 comentarios.
- **Estado:** CORREGIDO. No es vulnerabilidad de la app; incidente de prueba documentado en `docs/security-review.md` §7.4.

### F-023 · WP-76b · Intento 1 · 2026-11-28 13:10

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddd3f005affePOgMIoB7wZpze0
- **Síntoma:** primeras corridas de `cron_test`/`workflow_test` fallaron por interferencia con WP-76a en paralelo.
- **Comando:** `docker compose exec -T web php tests/cron_test.php` / `workflow_test.php`.
- **Error:** pruebas concurrentes sobre la misma DB; no código.
- **Archivos:** ninguno de la app.
- **Acción:** se re-ejecutaron en serie; 25/25 y 63/63.
- **Estado:** CORREGIDO. La suite final 23/0 se corre en serie.

### F-024 · Suite PHP · 2026-11-28 15:50

- **Agente/modelo:** orquestador
- **Síntoma:** al re-ejecutar `run_all.sh` después de cambiar el modal, 8 tests fallaron en su preflight de datos.
- **Comando:** `docker compose exec -T web bash tests/run_all.sh`
- **Error:** la data live cambió por pruebas manuales del usuario:
  T0750/T0751/T0753 Resuelto, T0752 Cancelado, T0754 En curso, T0755 Pendiente.
  Los tests de integración exigen un estado inicial limpio para no tocar datos reales.
- **Archivos:** DB `tkt_mady` (datos de usuario), no código.
- **Acción:** **no se revirtieron** los cambios del usuario. La suite queda pausada hasta correrla sobre una DB de test/snapshot. El cambio de modal se validó con harness 28/28.
- **Estado:** ESPERADO / NO ES FALLA DE APP. No borrar ni revertir tickets reales.

### F-025 · WP-81 · Intento 1 · 2026-11-28 14:20

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddcdaec00ffe9jTeNX0wGqsSUY
- **Síntoma:** `tests/layout_test.php` quedó con 4 aserciones obsoletas: usuario/rol con “·”, admin 5 tabs (ahora 4) y Configuración en el nav.
- **Comando:** `docker compose exec -T web php tests/layout_test.php`
- **Error:** expectativas v1, no defecto del header.
- **Archivos:** `tests/layout_test.php`.
- **Acción:** el orquestador actualizó las aserciones a 4/3 tabs, usuario/rol sin “·” y sin Configuración en el nav.
- **Estado:** CORREGIDO. 27/27 OK.

### F-026 · WP-81 · Intento 1 · 2026-11-28 14:20

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddcdaec00ffe9jTeNX0wGqsSUY
- **Síntoma:** el harness HTTP devolvió `000` al usar el puerto mapeado 8090 desde dentro del contenedor.
- **Comando:** harness del agente.
- **Error:** puerto/namespace del harness, no de la app.
- **Archivos:** ninguno de la app.
- **Acción:** usar `http://127.0.0.1` (puerto 80 interno).
- **Estado:** CORREGIDO. 20/20 checks HTTP.

### F-028 · WP-82b · Intento 1 · 2026-11-28 14:50

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddcccc269ffeOjuCrDRgX5V303
- **Síntoma:** el agente alcanzó el máximo de pasos después de verificar, sin reporte final completo.
- **Comando:** límite de pasos del subagente.
- **Error:** no técnico; archivos y verificaciones quedaron completos.
- **Archivos:** dashboard v3 (5 archivos).
- **Acción:** el orquestador revisó, corrigió `dashboard_years()` para incluir todos los años y commiteó.
- **Estado:** CORREGIDO / ACEPTADO. Dashboard 200 en todos los presets; queries 60/60.

### F-029 · WP-84 · Intento 1 · 2026-11-28 14:50

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddd613f5ffeT5Tziw3wxaOt8t
- **Síntoma:** el agente alcanzó el máximo de pasos tras implementar/verificar el restyle; reportó PARCIAL.
- **Comando:** límite de pasos del subagente.
- **Error:** no técnico; 24 capturas y verificaciones HTTP completadas.
- **Archivos:** login, cargas, configuración, modales y CSS de página.
- **Acción:** el orquestador revisó, corrigió el fallback azul de catálogos y commiteó.
- **Estado:** CORREGIDO / ACEPTADO. `php -l`, HTTP y grep de paleta OK.

### F-030 · Integración · 2026-11-28 14:55

- **Agente/modelo:** orquestador
- **Síntoma:** `inc/config/catalogos.php` conservaba el fallback `#4f7cff` fuera de los archivos del WP-84.
- **Comando:** `grep -R "#4f7cff"`.
- **Error:** residuo de la paleta vieja.
- **Archivos:** `inc/config/catalogos.php`.
- **Acción:** fallback cambiado a `#1F6F5F`.
- **Estado:** CORREGIDO. Sin `#4f7cff` en el código de UI.

### F-031 · WP-82a/82b · 2026-11-28 14:55

- **Síntoma:** `dashboard_years()` devolvía solo 4 años; el brief pide histórico de todos los años.
- **Comando:** revisión del view.
- **Error:** limitación heredada de la función v1.
- **Archivos:** `inc/dashboard_queries.php`.
- **Acción:** el orquestador cambió el cálculo para cubrir desde el primer al último año con datos.
- **Estado:** CORREGIDO. Histórico 2022–2026.

### F-032 · WP-85 · Intento 1 · 2026-11-28 15:20

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddcc1f578ffe6iwaYezhHXF0cX
- **Síntoma:** el agente alcanzó el máximo de pasos tras medir 120 páginas + 48 modales; no escribió `docs/qa-visual.md`.
- **Comando:** límite de pasos del subagente.
- **Error:** no técnico; evidencia cruda en `/tmp/opencode/v3-qa/`.
- **Archivos:** ninguno de la app; doc pendiente.
- **Acción:** reintento enfocado solo documentación/verificación, con la evidencia existente.
- **Estado:** CORREGIDO. `docs/qa-visual.md` §9; tests 27/60/24 OK.

### F-033 · WP-85 · QA de contraste · 2026-11-28 15:20

- **Agente/modelo:** WP-85 + orquestador
- **Síntoma:** `--muted` daba 4.3:1 en claro; pills sólidos con texto blanco sobre `#2F8B69`/`#C95549` daban 4.19–4.3:1; UI kit a 768 scrolleaba la tabla.
- **Comando:** mediciones CDP/contraste y `scrollWidth/clientWidth`.
- **Error:** contraste AA y overflow en página de referencia.
- **Archivos:** `assets/css/style.css`, `tickets.php`, `assets/js/ticket-modal.js`, `docs/ui-kit.html`, `docs/design-brief.md`.
- **Acción:** `--muted` → `#55655A` (5.37:1); pills tintados con `color-mix` + `var(--ink)`; UI kit a 768 comprime tabla.
- **Estado:** CORREGIDO. 5.37:1; pills ≥10:1; UI kit 710/710.


### F-034 · WP-90 · Intento 1 · 2026-11-28 17:30

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddc2e5873ffebrmf8sBFTQ96aH
- **Síntoma:** la primera corrida de `tests/dashboard_view_test.php` falló con `TypeError: rawurlencode(): Argument #1 ($string) must be of type string, int given` al recorrer el preset `7` (PHP convierte la clave a int).
- **Comando:** `docker compose exec -T web php tests/dashboard_view_test.php`
- **Error:** tipo de la clave del array de presets.
- **Archivos:** `tests/dashboard_view_test.php`.
- **Acción:** castear a `(string) $preset` antes de `rawurlencode`. Corrida final 30/30.
- **Estado:** CORREGIDO.

### F-035 · WP-92 · Intento 1 · 2026-11-28 17:32

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddc2e586cffePAB1MkFIZNRE2Q
- **Síntoma:** `tests/schema_test.php` quedó 63/65 por dos aserciones históricas (`Pendiente >= 3`, `Resuelto = 0`) incompatibles con los datos reales preservados (F-024).
- **Comando:** `docker compose exec -T web php tests/schema_test.php`
- **Error:** expectativas de datos, no de esquema.
- **Archivos:** `tests/schema_test.php`.
- **Acción:** el orquestador reemplazó esas dos aserciones por baseline (`Cerrado >= 749`, `total >= 752`, suma por estado = total) y documentó que los tickets pueden moverse de estado.
- **Estado:** CORREGIDO. 63/63.

### F-036 · WP-94 · QA de contraste · 2026-11-28 17:40

- **Agente/modelo:** implementador / hy4-flash-free#high + orquestador
- **Sesión:** ses_ddc2623c8ffen5cf5ATIeJA2sy
- **Síntoma:** el botón danger de Verde claro medía 4.30:1 con texto blanco (bajo AA).
- **Comando:** medición CDP de `.btn.danger` en el UI kit.
- **Error:** contraste AA.
- **Archivos:** `assets/css/style.css`, `docs/paletas.md`.
- **Acción:** solo el botón en temas claros usa `color-mix(in srgb, var(--high) 88%, #000)` → `#B14B40`, contraste **5.32**. El token `--high` no se cambió.
- **Estado:** CORREGIDO.

### F-037 · WP-91 · QA posterior · 2026-11-28 17:41

- **Agente/modelo:** orquestador (revisión de captura)
- **Síntoma:** tras el primer fix, Carga rápida seguía mostrando un hueco grande entre Cliente y Texto libre. El `.field` global (`flex:1 1 140px`) hacía crecer el campo Cliente dentro de la columna; la medición de “gap” daba 12 px pero el hueco estaba dentro del field.
- **Comando:** captura CDP `/tmp/opencode/v4-qa/shots/qr_fix_*`.
- **Error:** crecimiento vertical del field.
- **Archivos:** `assets/css/pages/carga-rapida.css`.
- **Acción:** `.qr-page .qr-left .field { flex: 0 0 auto; }`. Post-fix: 1440×900 → 900/900, 1280×800 → 800/800, field 62 px, label siguiente 12 px abajo.
- **Estado:** CORREGIDO.

### F-038 · WP-94/WP-95 · Intento 1 · 2026-11-28 17:50

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesiones:** ses_ddc2623c8ffen5cf5ATIeJA2sy (94) y ses_ddc18e1f8ffekKCk7tDKEuAmb6 (95)
- **Síntoma:** ambos subagentes terminaron sin texto de reporte (límite de pasos), aunque dejaron métricas/capturas y docs/bundle.
- **Comando:** límite de pasos del subagente.
- **Error:** no técnico.
- **Archivos:** WP-94 (`docs/qa-visual.md`, `docs/ui-kit.html`) y WP-95 (`docs/deploy.md`, `README.md`, bundle).
- **Acción:** el orquestador extrajo las métricas, verificó capturas y bundle, completó la sección QA y el cableado del selector, y commiteó.
- **Estado:** ACEPTADO. WP-94 24/24 + 5/5; bundle 346K verificado.

### F-039 · WP-94 · QA de apariencia · 2026-11-28 17:50

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Síntoma:** la DB local quedó con `config_apariencia.paleta='mady'` después de las pruebas de apariencia.
- **Comando:** `SELECT id,paleta FROM config_apariencia`.
- **Error:** efecto secundario de QA.
- **Archivos:** DB `tkt_mady.config_apariencia`.
- **Acción:** el orquestador restauró `paleta='verde'` (default) y verificó `data-palette="verde"` en la app.
- **Estado:** CORREGIDO.

### F-040 · WP-96 · Intento 1 · 2026-11-28 18:10

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddc08d91fffeyAjmWDk0eQzuoM
- **Síntoma:** `tests/filters_test.php` falló en el preflight porque exigía el estado histórico exacto (`755/749/6/0`) y la base real tiene `750 Cerrado / 3 Resuelto / 0 Pendiente`.
- **Comando:** `docker compose exec -T web php tests/filters_test.php`
- **Error:** expectativas de datos, no del filtro de Cancelado.
- **Archivos:** `tests/filters_test.php`.
- **Acción:** el orquestador cambió el preflight y la limpieza a baseline dinámico (`>= 752`, `Cerrado >= 749`, restaurar los conteos iniciales exactos).
- **Estado:** CORREGIDO. 63/63.

### F-041 · WP-96 · Suite legacy · 2026-11-28 18:10

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_ddc08d91fffeyAjmWDk0eQzuoM
- **Síntoma:** `tests/ticket_actions_test.php` y `tests/workflow_test.php` no llegan a ejecutar por el mismo preflight histórico de F-024.
- **Comando:** `docker compose exec -T web php tests/ticket_actions_test.php`
- **Error:** preflight de datos reales; no es regresión de WP-96.
- **Archivos:** `tests/ticket_actions_test.php`, `tests/workflow_test.php` (no modificados).
- **Acción:** se dejaron intactos para no relajar guardas de acciones destructivas sobre datos reales; los tests nuevos y los de filtros/export/dashboard cubren el cambio.
- **Estado:** ESPERADO / PENDIENTE DE DB DE TEST. Ver F-024.

### F-042 · Producción · Desplegables `<select>` · 2026-11-28 23:10

- **Agente/modelo:** orquestador asistente / DeepSeek V4.1 Flash
- **Síntoma:** en producción, los desplegables abren pero no dejan elegir: se cierran y seleccionan el ítem que queda bajo el mouse. No ocurría antes.
- **Causa probable:** regresión de Chromium/Edge 152/153 en Linux con `transition: border-color/box-shadow` en `<select>` (el popup se cierra al primer clic), sumada a la caché de assets de 7 días sin versionado.
- **Acción:**
  - Se quitaron las transiciones de todos los `<select>` (`.field select`, `.tm-meta-select`, `.tm-field select`, `.review-field select.rvalue`); inputs y textareas mantienen la transición.
  - Se agregó `?v=<mtime>` a CSS/JS desde `asset_url()` para invalidar la caché en cada deploy.
- **Archivos:** `assets/css/style.css`, `assets/css/pages/ticket-modal.css`, `inc/helpers.php`, `inc/layout_header.php`, `inc/layout_footer.php`, `index.php`.
- **Verificación:** `health` OK, `core` 44/44, `dashboard_queries` 66/66, `layout` 27/27, `dashboard_view` 30/30, `login` 24/24, `carga_rapida_view` 17/17, `navigation` 13/13. Producción sirve assets con `?v=`.
- **Estado:** CORREGIDO, pendiente de confirmación visual del usuario. Si persiste, revisar el bug de Chromium Linux X11 con popups que abren hacia arriba (Chrome 155).

### F-043 · Producción · Corrección de comentarios con IA · 2026-11-28 20:15

- **Agente/modelo:** orquestador asistente / DeepSeek V4.1 Flash
- **Síntoma:** el usuario no veía que la IA mejorara sus comentarios.
- **Causa:** `groq.log` mostraba `correct_empty`, `correct_ratio` y `correct_http` (400). El modelo `openai/gpt-oss-20b` razona antes de responder; con `max_tokens=300` gastaba todo en razonamiento y devolvía `content` vacío. El intento con JSON mode devolvía 400 `Failed to validate JSON` en comentarios con muchos errores (p. ej. "enpausa"). El guard de longitud 0.5–2.0 también descartaba correcciones válidas.
- **Acción:**
  - `reasoning_effort: low` para que no consuma todo el presupuesto en razonamiento.
  - Texto plano (sin JSON mode), `max_tokens` dinámico (1200–4096) y aumento en cada reintento.
  - Guard de longitud más ancho (0.3–3.0) y backoff de 0.5s/1s.
  - El modal muestra un toast con el comentario corregido antes de recargar.
- **Verificación:** en producción `ya esta` → `ya está.`, `se envio la cotizacion de un cliente` → `se envió la cotización de un cliente.` y el comentario de T0000 `texto de ejemplo` → `Texto de ejemplo corregido.` También se corrigió ese comentario ya guardado.
- **Estado:** CORREGIDO.

### F-044 · Producción · Cliente inactivo en edición · 2026-11-28 20:30

- **Agente/modelo:** orquestador asistente / DeepSeek V4.1 Flash
- **Síntoma:** al desactivar un cliente, sus tickets se conservan, pero el modal de edición solo carga clientes activos: el select queda vacío y guardar puede fallar con “Seleccioná un cliente válido” o forzar el cambio a otro cliente.
- **Causa:** `api/ticket_detail.php` y `get_catalogos()` filtran `activo=1`; `ticket_prepare_fields()` validaba el cliente como activo también en update.
- **Acción:**
  - El detalle incluye el cliente actual aunque esté inactivo, marcado “(inactivo)”.
  - En update se permite conservar el cliente actual inactivo; para crear o cambiar de cliente se sigue exigiendo activo.
  - Los filtros de Tickets y Dashboard incluyen clientes inactivos que tengan tickets, marcados “(inactivo)”.
  - Las cargas nuevas siguen mostrando solo activos.
- **Verificación:** prueba local con T0001/cliente Empresa 02 inactivo (update OK, create rechazado, cambio a otro inactivo rechazado, filtros con “(inactivo)”). En producción: dos clientes inactivos (22 y 5 tickets) aparecen en filtros y en el detalle; no se modificó ningún ticket.
- **Estado:** CORREGIDO.
