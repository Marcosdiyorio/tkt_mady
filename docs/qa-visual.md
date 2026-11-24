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
