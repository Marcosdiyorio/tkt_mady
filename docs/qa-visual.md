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
  `<base href="file://<ruta-local>/docs/">` (por HTTP devuelve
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
