# CSS por página — tkt Mady

Este directorio contiene **solo** el CSS específico de cada pantalla.
El sistema visual compartido (tokens, layout, componentes) vive en
`assets/css/style.css` y se carga **primero**.

```html
<link rel="stylesheet" href="assets/css/style.css">
<link rel="stylesheet" href="assets/css/pages/<pagina>.css">
```

## Reglas

- No repetir tokens ni componentes que ya están en `style.css`.
- Si algo se usa en dos o más pantallas, pedir que se suba a `style.css`
  (orquestador / WP-12a) en vez de copiarlo acá.
- Sin frameworks, CDN ni fuentes externas.
- Usar las variables `--bg`, `--card`, `--ink`, `--muted`, `--line`,
  `--brand`, `--brand-2`, `--ok-*`, `--warn-*`, `--high-*`, `--info-*`,
  `--pending-*`, `--ia-*`, `--soft`, `--hover`, `--shadow`, `--shadow-lg`.
- Respetar `[data-theme="dark"]` y los breakpoints 1000 / 960 / 768 / 640 / 480.
- Ningún selector de página debe generar scroll horizontal desde 360 px:
  usar `min-width: 0` en grillas/flex y `overflow-wrap: anywhere` en texto largo.

## Archivos previstos (según matriz de propiedad)

| WP | Archivo | Contenido esperado |
|---|---|---|
| WP-20 | `login.css` | Fondo/centrado del formulario de acceso, ancho de tarjeta. |
| WP-21 | `client-picker.css` | Ajustes finos del picker móvil sobre la base `.cp-*` y `.modal-panel.cp-modal-panel`. |
| WP-40 | `carga-rapida.css` | Ajustes del formulario de texto y del panel de resultados IA (estados ya en `style.css`). |
| WP-41 | `carga-completa.css` | Disposición del formulario completo, sidebar `.side-col`, campos condicionales. |
| WP-42 | `dashboard.css` | Anchos de gráficos, tabla y paginación; señales visuales de filtros activos. |
| WP-44 | `config-ia.css` | Key enmascarada, selector de modelo, prompt/temperatura. |
| WP-45 | `config-catalogos.css` | Tablas/listas de ABM y filas de edición inline. |
| WP-46 | `config-usuarios.css` | Lista de usuarios y panel Sistema. |

## Base del picker (`.cp-*`) disponible en `style.css`

- `.cp` — contenedor raíz.
- `.cp-native` — `<select>` nativo de escritorio (dentro de `.field`).
- `.cp-trigger` — botón disparador móvil (extiende `.btn`; usar `.cp-value` adentro).
- `.cp-panel` — panel flotante con borde/sombra y scroll.
- `.cp-group-title`, `.cp-list`, `.cp-item`, `.cp-empty`, `.cp-more`, `.cp-search`.
- `.cp-modal-panel` — modifier de `.modal-panel` para el modal full-screen del picker.

Estructura del modal genérico:

```html
<div class="modal" id="miModal" hidden>
  <div class="modal-backdrop" data-close></div>
  <div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="miModalTitle">
    <div class="modal-head">
      <h2 id="miModalTitle">Título</h2>
      <button class="icon-btn" type="button" data-close aria-label="Cerrar">×</button>
    </div>
    …
  </div>
</div>
```

## Series de gráficos

Tokens y utilidades para las barras apiladas del dashboard:
`--series-1` … `--series-5`, `--series-other` y las clases `.series-1` …
`.series-5`, `.series-other` (se aplican a los `<i>` dentro de `.bar.stack`
y a los `<i>` de `.legend`).

## Nota

`docs/ui-kit.html` es una referencia visual, **no se despliega**
(`.htaccess` bloquea `docs/`). Muestra todos los componentes con datos de
ejemplo y un toggle claro/oscuro inline.
