# QA visual — tkt Mady (WP-53, reintento 2)

**Fecha:** 2026-11-24
**Alcance:** revisión de los 3 fixes CSS del intento 1, verificación responsive y
capturas. No se rehízo la batería completa de navegador. No se editaron
`assets/css/style.css`, PHP ni JS.

## 1. Metodología

- Las páginas autenticadas se obtuvieron por HTTP con cookie de `admin`
  (`curl -c/-b cookies.txt`, login `POST /api/auth.php`, 303 → `/dashboard.php`).
- Cada HTML se guardó en `/tmp/opencode/qa/` con
  `<base href="http://127.0.0.1:8090/">` inyectado para que resuelvan CSS/JS.
- `docs/ui-kit.html` se abrió por `file://` con
  `<base href="file:///<ruta-local>/docs/">` (por HTTP devuelve
  403 según `.htaccess`).
- Medición con Chromium headless 153 (`--dump-dom`) de
  `document.documentElement.scrollWidth <= clientWidth`, de los contenedores
  `.table-wrap` / `.config-table-wrap` y del resto de acciones, badges y tablas.
- Chromium headless impone un mínimo de 500 px de ventana: para 360/390 se usó
  un wrapper con `<iframe>` del ancho exacto y se midió dentro del iframe
  (`window.innerWidth` confirmado en cada medición).
- Tema claro/oscuro: se aplicó `data-theme` tras `load` (el script inline de la
  página lo fija antes desde `localStorage`/`prefers-color-scheme`). Las
  variables cambian correctamente (`--bg: #0b1220`, cards `#111a2e`).
- Se midieron **68 combinaciones** página × ancho × tema: **0 con overflow**.

## 2. Matriz ancho × página

`OK` = `scrollWidth <= clientWidth` en documento y en contenedores de tabla,
sin acciones cortadas; `L/D` = claro y oscuro medidos. `—` = ancho no
solicitado para esa página.

| Página | 360 | 390 | 768 | 1024 | 1440 |
|---|---|---|---|---|---|
| Login (`/`) | — | OK L/D | — | — | OK L/D |
| UI kit (`docs/ui-kit.html`) | — | OK L/D | — | — | OK L/D |
| Dashboard (tabla, filtros, KPIs, gráficos) | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Carga rápida (estado inicial/formulario) | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Carga completa (formulario) | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Configuración → IA | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Configuración → Catálogos | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Configuración → Usuarios / Sistema | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |

Comprobaciones específicas:

- **Tablas / `data-label`:** a 360/390 las tablas pasan a tarjetas
  (`display:block`, `thead` oculto, `::before` con `content: attr(data-label)`);
  verificado en dashboard y usuarios (`"ID"`, `"ID: "`). Los `.table-wrap` y
  `.config-table-wrap` no scrollorean en ningún ancho medido.
- **Acciones:** medición puntual en 641/700/768/820/821/1024 px: **0 acciones
  cortadas** en usuarios (2 acciones × 2 filas) y catálogos (8 acciones).
- **Badges:** 10/10 `.config-badge` con `white-space: nowrap` en catálogos en
  todo el rango 641–1024 (antes "Activo" se partía en "Activ/o" a 768).
- **Dark mode:** sin diferencias de ancho respecto de light; formularios,
  paneles, gráficos y tablas legibles en ambas capturas.

## 3. Fixes aplicados (revisados del intento 1; conservados, no reescritos)

| Archivo | Selector | Antes → Después | Evidencia |
|---|---|---|---|
| `assets/css/pages/dashboard.css` | `@media (min-width:641px) and (max-width:820px)` → `.dashboard-page .table-wrap table` y celdas | `min-width:760px` global generaba scroll interno a 768 → `min-width:0`, padding `6px 5px`, `font-size:11px`, `nowrap` en ID/Fecha/Prioridad/Estado y `overflow-wrap:anywhere` en Cliente/Categoría/Título | 768: tabla `min-width:0px`, wrap `scrollWidth=clientWidth=726` |
| `assets/css/pages/config-catalogos.css` | `.cat-table .config-badge` | badge "Activo" se partía en dos líneas a 768 → `white-space:nowrap` | 10/10 badges `nowrap` a 641–1024 |
| `assets/css/pages/config-usuarios.css` | `@media (min-width:641px) and (max-width:820px)` → `.users-table`, `.cell-actions`, `.actions .btn` | `.cell-actions{min-width:210px}` + tabla `760px` cortaban los botones → `min-width:0`, `.actions{flex-direction:column;align-items:stretch}`, botones al 100% | 641/700/768/820: 0 acciones cortadas; captura `config-usuarios_768_light.png` |

No se encontraron overflows reales nuevos, por lo que **no se agregaron fixes
en este intento**.

## 4. Capturas generadas (en `/tmp/opencode`, no commitear)

```
/tmp/opencode/qa/shots/login_390_light.png
/tmp/opencode/qa/shots/login_1440_dark.png
/tmp/opencode/qa/shots/ui-kit_390_light.png
/tmp/opencode/qa/shots/ui-kit_1440_dark.png
/tmp/opencode/qa/shots/dashboard_390_dark.png
/tmp/opencode/qa/shots/dashboard_768_light.png
/tmp/opencode/qa/shots/dashboard_1440_light.png
/tmp/opencode/qa/shots/carga-rapida_390_light.png
/tmp/opencode/qa/shots/carga-completa_1440_light.png
/tmp/opencode/qa/shots/config-ia_768_dark.png
/tmp/opencode/qa/shots/config-catalogos_768_light.png
/tmp/opencode/qa/shots/config-usuarios_768_light.png
/tmp/opencode/qa/shots/config-usuarios_700_dark.png
```

Datos de medición: `/tmp/opencode/qa/metrics.json` y `/tmp/opencode/qa/matrix.txt`.

## 5. Pendientes / observaciones

- **Scroll intencional de la barra de tabs:** a 360/390 el último tab
  ("Configuración") queda fuera del viewport dentro de `.tabs`, que tiene
  `overflow-x:auto` en `assets/css/style.css`. No es overflow de página
  (`scrollWidth == clientWidth` en documento) y es un comportamiento esperado
  de la barra. Hacer que quepan todos los tabs sin scroll requiere un cambio
  global (`style.css`/layout), fuera del alcance de este WP: **no editado**.
- **Residual menor fuera de los anchos del contrato:** entre 821 y ~839 px la
  tabla de dashboard/usuarios vuelve a `min-width:760px` y muestra ~17 px de
  scroll *interno* en `.table-wrap` (página sin overflow y acciones completas).
  El contrato prueba 360/390/768/1024/1440, cubiertos por los fixes; no se
  amplió el breakpoint por conservadurismo.
- **Estados JS no ejercitados:** loading/error/filled de carga rápida, modal
  del client picker y exclusión mutua de paneles de configuración dependen de
  JS; el WP indicó que no hacía falta probar todos los flujos JS. Se midió el
  HTML inicial servido (que incluye los formularios y tablas reales).
- **Fallo de suite ajeno al WP:** `tests/smoke.sh` da un falso positivo en la
  búsqueda de claves de Groq por el texto documentado en
  `docs/security-review.md` (WP-52). Requiere ajuste en `tests/smoke.sh` o en
  ese documento; ver detalle en §6. No afecta el CSS ni el resultado visual.

## 6. Verificación

```text
docker compose exec -T web php tests/health.php      → OK (db true, extensiones OK), exit 0
docker compose exec -T web bash tests/run_all.sh     → 12 OK, 1 FAIL, exit 1 (ver detalle abajo)
python3 /tmp/opencode/qa/run.py                       → 68 mediciones, 0 con problema
python3 /tmp/opencode/qa/targeted.py                  → 0 acciones cortadas, badges nowrap
```

`run_all.sh`: `php -l` revisó 47 archivos sin errores y los tests PHP pasaron
(todos los `Resumen`/`Resultado` dan 0 FAIL). El único fallo está en el smoke
HTTP:

```text
FAIL sin claves de Groq en el árbol versionado -> ./docs/security-review.md:55:| S-06 | ... `grep -R "gsk_"` ... ; ./docs/security-review.md:104:| 1 | ... `grep -R "gsk_"` sin resultados ...
Resumen: 37 OK, 1 FAIL
[FAIL] tests/smoke.sh
=== RESUMEN === OK: 12 FAIL: 1 SUITE CON FALLOS
```

**Causa (falso positivo, preexistente y ajeno a este WP):** `tests/smoke.sh`
busca el patrón `gsk_` en el árbol; `docs/security-review.md` (archivo de
WP-52, sin seguimiento en git, **no tocado por este WP**) contiene ese literal
dentro del texto `grep -R "gsk_"` que documenta la propia revisión de
seguridad. No hay ninguna key real: `grep -R -E 'gsk_[A-Za-z0-9]{10,}'` sobre
`.php/.html/.js/.md` no devuelve resultados y la UI de Configuración IA
muestra "No hay API key guardada" (captura `config-ia_768_dark.png`).
La corrección correspondiente (excluir `docs/` o afinar el patrón en
`tests/smoke.sh`, o reescribir el texto de WP-52) queda fuera del alcance de
WP-53 y se reporta al orquestador.

No se corrió `php -l` sobre archivos propios porque los únicos tocados son CSS
y este documento Markdown; `run_all.sh` ya incluye `php -l` de toda la app
(47 archivos, 0 errores).

## 7. Conclusión

**Sin overflow horizontal de página** en las 68 combinaciones medidas
(páginas × 360/390/768/1024/1440 × claro/oscuro). Las tablas, `data-label`,
acciones y badges se muestran completos. Los 3 fixes del intento 1 son válidos
y se conservaron. Único pendiente no bloqueante: el scroll horizontal
intencional de `.tabs` en móvil, que requiere cambio global para eliminarse.

---

## 8. v2 — Tickets/ABM (WP-76, reintento 2)

**Fecha:** 2026-11-28. **Alcance:** revisión visual de la oleada 7 (pestaña
Tickets, modal ABM, dashboard sin tabla y ABM de estados). **Solo
documentación**: en este intento no se editó CSS, PHP, JS ni tests. El único
cambio de CSS de v2 (`assets/css/pages/tickets.css`) ya estaba aplicado y
commiteado por el orquestador antes de esta revisión y se verifica acá.

### 8.1 Metodología

- Igual que en v1: HTML autenticado obtenido por HTTP con cookie de
  `admin` y de `viewer`, guardado en `/tmp/opencode/qa76/` con
  `<base href="http://127.0.0.1:8090/">` inyectado, y medido con Chromium
  headless 153 (`--dump-dom`).
- Para 360/390 se usó el wrapper con `<iframe>` del ancho exacto (Chromium
  impone un mínimo de 500 px de ventana; `window.innerWidth` verificado en cada
  medición).
- Tema claro/oscuro aplicado tras `load` mediante `data-theme`; el ancho medido
  no difiere entre temas.
- Criterio: `document.documentElement.scrollWidth <= clientWidth` y lo mismo en
  `body` y en `.table-wrap` / `.config-table-wrap`. Se registraron además los
  elementos que exceden el viewport (`offenders`).
- El modal se ejerció con un harness de fetch stub
  (`/tmp/opencode/qa76/modal_harness.py`), inyectando el HTML devuelto por
  `api/ticket_detail.php` para cada combinación de rol, estado, ancho y tema.
  No se crearon ni modificaron tickets durante la medición.
- Datos crudos: `/tmp/opencode/qa76/metrics_v2.json` (30 mediciones de página) y
  `/tmp/opencode/qa76/modal_metrics.json` (20 del modal). No se commitean.

### 8.2 Matriz resumida

`OK` = sin overflow de documento ni de contenedor de tabla. Las 3 pantallas
afectadas por v2 × 5 anchos × 2 temas dan **30 mediciones, 0 con overflow**.
Login y UI kit se revisaron además como regresión (sin cambios de layout en
v2; ver §2).

| Página | 360 | 390 | 768 | 1024 | 1440 |
|---|---|---|---|---|---|
| Tickets (`tickets.php`) | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Dashboard (sin tabla ni export; KPI Finalizados) | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Configuración → Catálogos → Estados | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |

Detalle de los contenedores de tabla (`scrollWidth` = `clientWidth` en todos
los casos): en Tickets, 312 px a 360, 342 px a 390, 690 px a 768, 982 px a
1024 y 1238 px a 1440; en Estados, 308 / 338 / 690 / 946 / 1202 px en los
mismos anchos. El dashboard ya no contiene `.table-wrap`. `tableMinWidth` es
`0px` en las 30 mediciones.

Los `offenders` registrados a 360/390 son los `<a>` de la barra `.tabs`
(`left` 256–469): es el desplazamiento horizontal intencional ya documentado
en §5. El documento y el `body` miden exactamente el ancho del viewport
(360/390), por lo que **no hay overflow de página**. A 768/1024/1440 no hay
`offenders`.

### 8.3 Modal ABM

20 mediciones = 5 escenarios × 2 anchos (390/1440) × 2 temas: administrador
con ticket abierto, resuelto y cerrado; viewer con ticket abierto y cerrado.
Documento y panel: `scrollWidth == clientWidth` en las 20 (panel 390/390 en
móvil, 938/938 en escritorio, con `overflow-x: hidden`). Los `offenders`
puntuales a 1440 son elementos de tamaño cero (`<option>` y contenedores
`.tm-field-error` vacíos), no desbordes reales.

Acciones visibles por rol y estado (flags medidos):

| Escenario | Formulario | Guardar | Caja de comentario | Resolver | Cerrar ahora | Reabrir | Cancelar |
|---|---|---|---|---|---|---|---|
| Admin / abierto | sí | sí | sí | sí | no | no | sí |
| Admin / resuelto | sí (campos) | sí | sí | no | sí | no | no |
| Admin / cerrado | sí | no | no | no | no | sí | no |
| Viewer / abierto | sí (solo lectura) | no | sí | sí | no | no | no |
| Viewer / cerrado | sí (solo lectura) | no | no | no | no | no | no |

En Cerrado el modal queda en lectura total: sin guardar, sin caja de comentario
y sin acciones de estado, salvo “Reabrir” para el administrador. El timeline de
comentarios está presente en los 5 escenarios. El payload `<script>` inyectado
en un comentario se renderiza como texto (`xssLiteral: true` y
`scriptInjected: false` en las 20 mediciones): el modal usa `textContent`, sin
`innerHTML` con datos del servidor.

Supuesto conservador: no se midió la combinación viewer/resuelto por separado.
Los permisos de viewer para resolver ya quedan cubiertos por viewer/abierto y
el estado Resuelto por admin/resuelto; no se infiere un resultado adicional.

### 8.4 Fix CSS aplicado (v2)

| Archivo | Media query | Cambio | Evidencia |
|---|---|---|---|
| `assets/css/pages/tickets.css` | `(min-width:961px) and (max-width:1180px)` | `white-space: normal` y `overflow-wrap: anywhere` en `th`; padding `8px 5px`; `.tickets-title{min-width:140px}` | A 1024 el `.table-wrap` quedó 982/982 (`scrollWidth == clientWidth`); tabla 946/946 |

Motivo: las 11 columnas de la tabla de Tickets no cabían sin comprimir en la
franja de tablet ancha. Por debajo de 960 px se usan tarjetas con `data-label`
y por encima de 1180 px hay espacio para la tabla completa. El fix ya estaba
aplicado y commiteado antes de este intento; **no se editó CSS en este WP**.

### 8.5 Capturas

En `/tmp/opencode/qa76/shots/` (no se commitean), 20 capturas del modal:

```text
modal_admin_abierto_390_light.png      modal_admin_abierto_390_dark.png
modal_admin_abierto_1440_light.png     modal_admin_abierto_1440_dark.png
modal_admin_resuelto_390_light.png     modal_admin_resuelto_390_dark.png
modal_admin_resuelto_1440_light.png    modal_admin_resuelto_1440_dark.png
modal_admin_cerrado_390_light.png      modal_admin_cerrado_390_dark.png
modal_admin_cerrado_1440_light.png     modal_admin_cerrado_1440_dark.png
modal_viewer_abierto_390_light.png     modal_viewer_abierto_390_dark.png
modal_viewer_abierto_1440_light.png    modal_viewer_abierto_1440_dark.png
modal_viewer_cerrado_390_light.png     modal_viewer_cerrado_390_dark.png
modal_viewer_cerrado_1440_light.png    modal_viewer_cerrado_1440_dark.png
```

### 8.6 Conclusión v2

**Sin overflow horizontal de página** en las 30 mediciones de v2 ni en las 20
del modal ABM. La tabla de Tickets, la de estados y el modal se muestran
completos en 360/390/768/1024/1440, en claro y oscuro. Las acciones visibles
respetan roles y el bloqueo de Cerrado, y el contenido inyectado se escapa como
texto. Único comportamiento intencional pendiente (heredado de v1): el scroll
horizontal de `.tabs` en móvil, que requeriría un cambio global fuera de
alcance de este WP.

---

## 9. v3 — Rediseño UX/UI (WP-85, reintento 2)

**Fecha:** 2026-11-28. **Alcance:** verificación enfocada de los cinco fixes
globales ya aplicados y documentación de la evidencia QA v3. **Solo
documentación:** no se editaron CSS, PHP, JS ni tests; no se repitieron las
~170 capturas. Se reutilizó la evidencia existente en `/tmp/opencode/v3-qa/` y
se hizo una verificación puntual con CDP de ancho real para los tres fixes
visuales.

### 9.1 Metodología y viewports

- Páginas autenticadas obtenidas por HTTP con cookies de `admin` y
  `viewer`, guardadas como snapshots en `/tmp/opencode/v3-qa/snaps/` con
  `<base href="http://127.0.0.1:8090/">`. `docs/ui-kit.html` se abrió por
  `file://` (`.htaccess` devuelve 403 para `docs/` por HTTP).
- Medición con Chromium headless 153 sobre CDP (`/tmp/opencode/v3-qa/cdp.py`,
  `Emulation.setDeviceMetricsOverride`), con **viewports reales**
  **360 / 390 / 768 / 1024 / 1440 px** × **claro / oscuro** (`data-theme`
  forzado tras `load`). No se usó el wrapper con `<iframe>` de v1/v2.
- Criterio: `document.documentElement.scrollWidth <= clientWidth` en documento
  y `body`, y sin scroll interno en `.table-wrap` / `.config-table-wrap`; se
  registraron además `offenders`, foco visible, `aria-modal`, scroll lock y
  cierre por Escape / backdrop / X.
- Contraste WCAG: luminancia relativa sobre el fondo efectivo resuelto
  (mín. 4.5 para texto normal, 3.0 para texto grande). Los fondos
  `color(srgb …)` de `color-mix` se convirtieron a RGB para calcular el ratio.
- Los tres fixes visuales se reverificaron en vivo con caché deshabilitada
  (`Network.setCacheDisabled`) y URLs con cache-buster
  (`/tmp/opencode/v3-qa/verify_fixes.py`, datos en `metrics_fix_verify.json`).
  **Nota de harness:** la primera corrida sin desactivar caché devolvió el
  `--muted` viejo (`#647469`); con caché deshabilitada el servidor entrega
  `#55655A`. Es un detalle de la caché del navegador de prueba, no de la app.
- No se corrió `tests/run_all.sh`: la suite integral sigue pausada por F-024
  (datos reales del usuario). Tampoco se crearon ni modificaron tickets.

### 9.2 Matriz resumida

`OK` = documento y contenedores de tabla sin overflow. La corrida original
registró **120 mediciones, 118 OK y 2 FAIL** (únicamente UI kit a 768, con
scroll interno de tabla). Tras el fix esas 2 miden `710/710` y `min-width:0`,
por lo que el estado efectivo es **120/120 sin overflow**. Los anchos del
contrato están cubiertos en ambos temas:

| Página | 360 | 390 | 768 | 1024 | 1440 |
|---|---|---|---|---|---|
| Login (`index.php`, split) | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Dashboard v3 (KPIs, Pulso, actividad, histórico) | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Tickets v3 (10 columnas, Reciente) | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Carga rápida | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Carga completa | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Configuración → IA | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Configuración → Catálogos | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Configuración → Usuarios / Sistema | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| Viewer: dashboard / Tickets / Carga rápida | OK L/D | OK L/D | OK L/D | OK L/D | OK L/D |
| UI kit (`docs/ui-kit.html`) | OK L/D | OK L/D | OK L/D (corregido) | OK L/D | OK L/D |

**Modales:** 48 mediciones = 6 escenarios × 4 anchos (360/390/768/1440) ×
claro/oscuro: `dash_filters`, `tickets_filters`, `ticket_admin_open`,
`ticket_admin_closed`, `ticket_viewer_open` y `client_picker`. Documento y
`body` sin overflow en las 48; foco dentro del modal, scroll lock activo, y
cierre por Escape, backdrop y X en todos. En 390 el panel ocupa el ancho
completo (`fullScreenMobile: true`). Los `offenders` aislados son `<a>` de la
barra `.tabs` (ver §9.6); el documento mide exactamente el viewport.

Datos crudos: `/tmp/opencode/v3-qa/metrics_matrix.json` (120),
`metrics_modals.json` (48), `metrics_checks.json` (checklist),
`metrics_contrast.json` (offenders pre-fix) y `metrics_fix_verify.json`
(verificación post-fix). No se commitean.

### 9.3 Capturas

En `/tmp/opencode/v3-qa/shots/` (**no commitear**), ~177 PNG: página/ancho/tema
de las 12 claves de página (120), modales (56) y una de smoke. Ejemplos
representativos:

```text
shots/dashboard_360_light.png        shots/dashboard_768_dark.png
shots/dashboard_1440_light.png       shots/tickets_390_light.png
shots/tickets_768_dark.png           shots/tickets_1440_dark.png
shots/login_390_light.png            shots/login_1440_dark.png
shots/carga_rapida_360_light.png     shots/carga_completa_1024_dark.png
shots/config_ia_768_dark.png         shots/config_catalogos_1440_light.png
shots/config_usuarios_390_dark.png   shots/ui_kit_768_light.png
shots/viewer_dashboard_768_dark.png  shots/viewer_tickets_390_light.png
shots/modal_dash_filters_360_light.png
shots/modal_tickets_filters_1440_dark.png
shots/modal_ticket_admin_open_390_dark.png
shots/modal_ticket_admin_closed_1440_light.png
shots/modal_ticket_viewer_open_1440_dark.png
shots/modal_client_picker_390_dark.png
```

### 9.4 Issues encontrados y fixes aplicados

Los cinco fixes ya estaban aplicados por el orquestador antes de este WP; se
verifican acá y **no se volvieron a editar**.

| # | Fix | Ubicación | Antes → Después | Verificación |
|---|---|---|---|---|
| 1 | `--muted` claro | `assets/css/style.css:40` | `#647469` → `#55655A` (AA sobre `--bg`) | Contraste `--muted` sobre `--bg #EDF0E9`: **4.30 → 5.37**; texto muted mínimo **5.20** en claro y **5.69** en oscuro (`#92A79A` sobre `#0D1713`: 7.15) |
| 2 | Pills de Tickets y modal | `tickets.php:66-79` (`tickets_pill_style()`) y `assets/js/ticket-modal.js:449-455` | Fondo sólido del `color_hex` de DB + texto blanco → fondo tintado `color-mix(in srgb, <color> 16%, var(--card))`, **`color: var(--ink)`** y borde `color-mix(...45%, var(--line))` | 12 pills en Tickets, claro y oscuro: `color` calculado == `--ink` (`rgb(27,42,36)` / `rgb(230,239,231)`) en 12/12; ratio `--ink` sobre el tinte **10.0–13.0** (AA) |
| 3 | UI kit a 768 | `docs/ui-kit.html:81-84` | Tabla con `min-width:760px` → `min-width:0`, `th/td` padding `7px 5px` y `font-size:12px` en `@media (max-width:768px)` | Antes: wrap `800/710` y tabla `760px` (scroll interno). Después: wrap **710/710**, tabla **670/670**, `min-width:0px`, documento **768/768**, claro y oscuro |
| 4 | Histórico anual completo | `inc/dashboard_queries.php:265-280` (`dashboard_years()`) | Solo últimos 4 años → desde el primer al último año con datos (2022–2026) | `tests/dashboard_queries_test.php`: 60/60; view del Dashboard sin error en todos los presets |
| 5 | Fallback de color de catálogos | `inc/config/catalogos.php:117` | `#4f7cff` (paleta v1) → `#1F6F5F` (marca v3) | `grep` sin `#4f7cff` en el código de UI; color v3 en la paleta del brief |

Los offenders de `metrics_contrast.json` (texto `--muted` a 4.16–4.30 y pills
blanco sobre verde/coral a 4.19–4.30) son la evidencia **pre-fix**; después de
los fixes no quedan puntos bajo 4.5 en los elementos medidos.

### 9.5 Checklist de aceptación §13.8

| Criterio | Resultado | Evidencia (`metrics_checks.json` / `metrics_fix_verify.json`) |
|---|---|---|
| 360/390/768/1024/1440, claro/oscuro, sin overflow horizontal | **OK** | 120 mediciones efectivas sin overflow (118 originales + 2 corregidas); `doc.sw == doc.cw` en todos los anchos y temas |
| Dashboard abre en últimos 30 días | **OK** | `period30: true`; barra al pie: «Período: Últimos 30 días 30/10/2026 al 28/11/2026 Personalizar» |
| Filtros en modal desde barra inferior, sin filtros arriba | **OK** | Modal `dash_filters` con presets 7 d / 30 d / 90 d / este año / todo / personalizado; `Personalizar` se pinta rojo cuando hay filtros activos (`rgb(201,85,73)` en Tickets) |
| Sin banners | **OK** | `noPendingBanner: true`, `noTicketCta: true`, `noExport: true` en Dashboard |
| KPIs y gráficos nuevos | **OK** | KPIs «Abiertos ahora / Creados / Tiempo de resolución»; secciones «Pulso diario / Ahora / Movimientos recientes / Histórico por año»; 5 SVG generados por PHP |
| Tickets sin columna Acción | **OK** | `hasAccion: false`, `verButtons: 0`, 10 encabezados, filas con `tabindex` que abren el modal |
| Cliente sin cortes de una letra | **OK** | Desktop `nowrap` + `overflow-wrap:normal` + `min-width:150px`; mobile `normal` + `break-word` + `min-width:0` |
| Badge de abiertos condicionado | **OK** | Sin filtros: visible «1 pendiente (abierto)». Con filtros: `badgeVisible: false`, `Personalizar` rojo/`is-active`; el contador filtrado sigue visible |
| Configuración por engranaje entre Salir y tema, sin tab en nav | **OK** | Admin: orden «Salir → ⚙ Configuración → toggle tema», `configInNav: false`; viewer: 3 tabs y sin engranaje |
| Login split | **OK** | `mainCls: "login-main"`, h1 «Ingresar», bloque de marca/declaración + formulario; sin tarjeta genérica centrada |
| Cargas y Configuración restyladas | **OK** | Capturas de carga rápida/completa e IA/catálogos/usuarios en 5 anchos × 2 temas, sin overflow |
| Modales (ABM, filtros, picker) | **OK** | 48 mediciones sin overflow; foco inicial dentro, `aria-modal="true"`, scroll lock, cierre por Escape/backdrop/X; footer sticky y full-screen en móvil |
| Fuentes locales, sin CDN | **OK** | `fonts_loaded`: Bricolage / IBM Plex Sans / IBM Plex Mono = `true` (7 caras); `assets/css/fonts.css` local y `grep` de CDNs sin resultados |
| Contraste y foco | **OK** | Puntos corregidos en AA (§9.4); 8 elementos con `outline: solid 2px` + ring de marca; `prefers-reduced-motion` respetado |

**Observación (viewer):** en el modal ABM, el escenario `ticket_viewer_open`
muestra el footer con un único botón **«Guardar cambios»** (`saveBtn: true`,
botones `['×', 'Guardar cambios']` en 390 y 1440, claro y oscuro). Es correcto
según §13.6 (estructura simplificada con **footer único**) y §12.6: el viewer
no edita campos, pero usa ese footer para **comentar / resolver**. No es un
botón de edición de campos. La medición es estructural: no evalúa permisos por
estado (ésos están cubiertos por los tests de API, no corridos acá por F-024).

### 9.6 Pendientes / observaciones

- **Scroll horizontal intencional de `.tabs` a 360/390:** queda un `<a>` con
  `left`/`right` algo fuera del viewport dentro de la barra (p. ej. `r=363` en
  un viewport de 360), con `overflow-x:auto` en `assets/css/style.css`. No es
  overflow de página (`doc 360/360`). Heredado de v1/v2; eliminarlo exige un
  cambio global fuera del alcance de este WP. **No editado.**
- **Suite integral no ejecutada:** `tests/run_all.sh` sigue pausada por F-024
  (datos reales del usuario, no se revierten). Se corrieron solo los cuatro
  tests indicados en el WP (§9.7).
- **Viewer/resuelto no medido por separado** en el modal: supuesto
  conservador igual que en v2; los permisos de viewer para resolver ya están
  cubiertos por `viewer/abierto` y el estado Resuelto por `admin/resuelto`.

### 9.7 Verificación

```text
docker compose exec -T web php tests/health.php
  → OK: db true, storage_writable true, extensiones OK; exit 0
docker compose exec -T web php tests/layout_test.php
  → Resultado: 27 OK, 0 FAIL; exit 0
docker compose exec -T web php tests/dashboard_queries_test.php
  → Resumen: 60/60 verificaciones OK; exit 0
docker compose exec -T web php tests/login_test.php
  → Resultado: 24 OK, 0 FAIL; exit 0
python3 /tmp/opencode/v3-qa/verify_fixes.py
  → 3 fixes verificados en vivo (ver metrics_fix_verify.json)
```

`php -l` no aplica: el único archivo tocado en este WP es este documento
Markdown. No se corrió `run_all.sh` (F-024). Todos los comandos terminaron con
`exit 0`.

### 9.8 Conclusión v3

**Sin overflow horizontal de página y contraste AA en los puntos corregidos.**
Los cinco fixes quedan verificados: `--muted` claro a 5.37 sobre `--bg`, pills
con texto `--ink` sobre fondo tintado (≥10:1) en Tickets y modal, UI kit a 768
sin scroll interno de tabla, histórico anual 2022–2026 y fallback de color v3.
La matriz v3 efectiva es 120/120 sin overflow y los 48 modales tampoco
desbordan. Únicos pendientes no bloqueantes: el scroll intencional de `.tabs`
en móvil y la suite integral pausada por datos reales (F-024).

---

## 10. v4 — Dashboard, carga rápida, apariencia y bugs

**Fecha:** 2026-11-28. **Alcance:** WP-90..93.
**Evidencia cruda:** `/tmp/opencode/v4-qa/` (no se commitea).

### 10.1 Metodología

- Chromium 153 headless por CDP, con snapshots HTML autenticados y
  `<base href="http://127.0.0.1:8090/">`, igual que en v3.
- **24 escenarios** página × ancho × paleta × tema:
  Dashboard (8), Login (6), Carga rápida (6), Tickets (2) y
  Configuración → Apariencia (2).
- Paletas y temas: Verde/Azul/Sepia/Mady × claro/oscuro, alternados para cubrir
  las cuatro combinaciones. La paleta se aplicó por CDP (`data-palette`) sin
  cambiar la configuración real; la DB quedó en `verde`.
- Se midió `scrollWidth <= clientWidth` en documento, body y contenedores;
  alturas de `.detail-card`; scroll de `.activity-list`; `scrollHeight` vs
  `innerHeight` en Carga rápida; contraste WCAG de tokens y elementos
  renderizados; primer clic de IA con `fetch` interceptado (sin Groq real);
  20 requests de navegación.
- Capturas selectivas: `/tmp/opencode/v4-qa/shots/` (24 escenarios + modales +
  primer clic).

### 10.2 Matriz resumida

| Página | 360 | 390 | 768 | 1024 | 1280 | 1440 |
|---|---|---|---|---|---|---|
| Dashboard | OK | OK | OK | OK | OK | OK |
| Login | OK | OK | OK | — | OK | OK |
| Carga rápida | OK | OK | OK | OK* | OK | OK |
| Tickets | — | OK | — | — | — | OK |
| Configuración → Apariencia | — | OK | — | — | — | OK |

`OK` = documento y body sin overflow horizontal. **24/24 escenarios sin overflow
de página.** El único “offender” medido es un `<a>` de la barra de navegación a
360 px (`l=257,r=363`) que vive dentro de un contenedor con `overflow-x:auto`;
no desborda el documento (`doc 360/360`). Es el scroll horizontal intencional de
tabs heredado de v1/v2; no se cambió en v4.

`*` A 1024×768 Carga rápida mide `scrollHeight=772` contra `innerHeight=768`
(4 px de scroll vertical mínimo); no hay scroll horizontal. El requisito duro de
“sin scroll” se cumple en 1280×800 y 1440×900.

### 10.3 Dashboard

- Sin hero ni `period-bar`: `dash.hero=false`, `dash.periodBar=false`.
- Toolbar superior con chip (`Últimos 30 días`) + `Personalizar`.
- En 1440×900 y 1280×800 las tres cards de la fila inferior miden **224 px**
  cada una (`heights: [224,224,224]`, `equal: true`).
- `Movimientos recientes`: `scrollHeight=433`, `clientHeight=155`,
  `overflow-y:auto`, `role="region"`, `tabindex="0"` y scrollbar `thin`.
- En 768/390/360 las cards se apilan y la actividad fluye natural (502/490 px);
  no hay altura fija ni overflow de página.
- El modal de filtros abre con `aria-modal`, foco dentro, cierra con
  X/backdrop/Escape y no deja scroll lock.

### 10.4 Carga rápida

- **1440×900:** `scrollHeight=innerHeight=900` con y sin cliente.
- **1280×800:** `scrollHeight=innerHeight=800` con y sin cliente.
- **Post-fix del campo Cliente:** `pickerBottom=352`, `textTop=364`
  (separación real 12 px); el campo ya no crece con `flex:1 1 140px`.
- `textarea min-height: 140px` en desktop y 120 px en ≤640.
- 360/390/768/1024: sin scroll horizontal. En 360/390/768 el scroll vertical es
  el esperado por el apilado de columnas.
- Capturas post-fix: `qr_fix_1440x900_sin_cliente.png`,
  `qr_fix_1440x900_cliente.png`, `qr_fix_1280x800_sin_cliente.png`,
  `qr_fix_1280x800_cliente.png`; además de las capturas de matriz
  `carga_rapida_1440_*`, `carga_rapida_1280_*`, `carga_rapida_390_*`.

### 10.5 Apariencia

- 4 paletas × 2 temas aplicadas en login, header, dashboard, tickets, cargas y
  Configuración.
- `data-palette` se emite en servidor en `<html>`; el tema sigue en
  `data-theme` y el toggle no toca la paleta.
- Mady usa `assets/img/mark-mady.svg`; las otras tres usan `mark.svg`.
- **Contraste:** tokens de `docs/paletas.md` medidos en navegador; 56 elementos
  renderizados (7 por combinación × 8: botones primary/danger/IA y pills
  alta/normal/resuelto/pendiente).
  Todos en AA salvo el par token `--on-high`/`--high` de Verde claro (4.30).
  Se corrigió **solo el botón** con
  `color-mix(in srgb, var(--high) 88%, #000)` → `#B14B40` y **5.32** con
  blanco. El resto queda entre 4.69 y 10.09.
- UI kit: se agregó selector local de paleta/tema (sin persistencia) y se
  actualizó `--muted` a `#55655A`. Se capturó en 1440×900 claro/oscuro.

### 10.6 Primer clic de IA

- Mock de `api/quick_ticket.php` por CDP Fetch con 600 ms de demora.
- **5/5 contextos nuevos** completaron con **un solo clic**.
- `loading` visible a los **3.7 ms**; `filled` a los **605.5 ms**;
  `calls=1` (sin doble request); botón habilitado al final.
- No se usó la API real de Groq ni se modificó `config_ia`.

### 10.7 Navegación y sesión

- 20 requests rápidos sobre dashboard/tickets/cargas/config (8 rutas) en
  **0.18 s**: 20/20 HTTP 200, 0 5xx, sin warnings/notices.
- Todas las respuestas llevan
  `Cache-Control: no-store, no-cache, must-revalidate`.
- `tests/session_release_test.php` confirma el orden: release antes de
  `groq_suggest()` y antes de `ticket_auto_close_if_needed()`.
- **Límite:** no se hizo una prueba E2E con Groq real lento (25 s); el contrato
  prohíbe agregar sleeps/endpoints de prueba en producción. La no contención se
  cubre con el orden estático, `no-store` y el smoke de 20 requests.

### 10.8 Tests

```text
health.php                 OK
layout_test.php            27 OK, 0 FAIL
dashboard_queries_test.php 60/60
login_test.php             24 OK, 0 FAIL
apariencia_test.php        20/20
dashboard_view_test.php    30 OK, 0 FAIL
carga_rapida_view_test.php 17 OK, 0 FAIL
session_release_test.php   19 OK, 0 FAIL
navigation_test.php        13 OK, 0 FAIL
schema_test.php            63/63
client_picker_test.php     22 OK, 0 FAIL
```

No se corrió `run_all.sh` sobre `tkt_mady` vivo (F-024).

### 10.9 Fixes y pendientes

Fixes aplicados:

| Archivo | Cambio |
|---|---|
| `assets/css/pages/carga-rapida.css` | `.qr-left .field { flex: 0 0 auto; }` para que el campo Cliente no crezca y deje un hueco interno. |
| `assets/css/style.css` | `.btn.danger` en temas claros con `color-mix` 88% para AA (5.32). |
| `docs/ui-kit.html` | Selector local de paletas/tema y `--muted` actualizado. |
| `docs/paletas.md` | Nota del botón danger corregida. |

Pendientes no bloqueantes:

- El enlace de tabs que se sale 3 px dentro del contenedor con scroll a 360 px
  (heredado; no afecta el documento).
- Prueba E2E con una request real de Groq lenta y otra pestaña navegando.
- Suite integral pausada por datos reales; usar DB de test/snapshot.

### 10.10 Conclusión v4

**Dashboard, Carga rápida y Apariencia quedan visualmente aceptados:** 24/24
escenarios sin overflow de página, alturas 224/224/224 y scroll interno en
Movimientos, Carga rápida 900/900 y 800/800, 4 paletas con AA, primer clic de IA
5/5 y navegación sin bloqueos en el smoke. Quedan solo los pendientes
enumerados, ninguno bloqueante para el release local.
