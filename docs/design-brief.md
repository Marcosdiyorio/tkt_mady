# tkt Mady — Brief de diseño v3/v4

**Producto:** tkt Mady, mesa de tickets de soporte para una empresa de servicios de
impresión y TI.
**Usuarios:** Admin (admin/operador) y Viewer (viewer/resolución), uso diario en
desktop y celular.
**Trabajo principal:** ver qué requiere atención ahora, registrar y resolver
tickets rápido, y conservar un historial confiable.

Este documento es la fuente de verdad visual para la oleada v3 y los ajustes
v4. Las páginas y componentes deben seguirlo; si algo no está acá, se resuelve
con los principios de abajo, no inventando un estilo nuevo. Las paletas v4
tienen su fuente de verdad en `docs/paletas.md`.

---

## 1. Concepto

**“Mesa de taller / libreta de servicio”.**

La interfaz debe sentirse como una herramienta de trabajo precisa y cuidada:
papel, tinta, señalética de taller y una operación que se mantiene en orden. No
es un dashboard SaaS genérico, no es una startup de moda y no es una planilla
disfrazada.

- Base fría de eucalipto/niebla, tinta verde petróleo, **ámbar/marigold** como
  color de acción y **coral** para urgencia.
- Un solo gesto visual fuerte: el panel **Pulso** del dashboard. El resto queda
  quieto, con bordes finos, superficies limpias y jerarquía por escala.
- Tipografía con carácter: display geométrico cálido + UI técnica legible +
  mono solo para IDs/fechas.
- Nada de azul SaaS por defecto, degradados decorativos, tarjetas idénticas con
  sombra suave, etiquetas en MAYÚSCULAS ni frases unidas por “·”.

---

## 2. Paleta

### 2.1 Tokens claros

```css
:root {
  --bg: #EDF0E9;          /* niebla eucalipto */
  --bg-2: #E4E9E1;
  --card: #FCFDF9;        /* papel con verde */
  --ink: #1B2A24;         /* tinta verde profunda */
  --muted: #55655A;       /* AA sobre --bg */
  --line: #D7DFD6;

  --brand: #1F6F5F;       /* petróleo */
  --brand-2: #3E9B83;
  --accent: #E4A13A;      /* marigold */
  --high: #C95549;        /* coral */
  --info: #3E7EA6;        /* acero */
  --pending: #8064A8;     /* ciruela */
  --ok: #2F8B69;

  --soft: #E7EDE5;
  --hover: #F3F6F0;
  --shadow: 0 1px 0 rgba(27, 42, 36, .05);
  --shadow-lg: 0 18px 40px rgba(27, 42, 36, .14);

  --radius-sm: 8px;
  --radius: 12px;
  --radius-lg: 18px;

  --series-1: #1F6F5F;
  --series-2: #E4A13A;
  --series-3: #C95549;
  --series-4: #3E7EA6;
  --series-5: #8064A8;
  --series-6: #7C9A6D;

  /* compatibilidad con el CSS existente */
  --warn: var(--accent);
  --ok-bg: #E3F0E9;   --ok-fg: #1F5F46;
  --warn-bg: #F6EBD5; --warn-fg: #7A5416;
  --high-bg: #F7E3DF; --high-fg: #9B3B31;
  --info-bg: #E2EEF5; --info-fg: #275E80;
  --pending-bg: #ECE6F5; --pending-fg: #5C3F88;
  --pending-line: rgba(128, 100, 168, .35);
  --ia-bg: #ECE6F5; --ia-fg: #5C3F88; --ia: #8064A8;
  --brand-ring: rgba(31, 111, 95, .22);
}
```

### 2.2 Tokens oscuros

```css
[data-theme="dark"] {
  --bg: #0D1713;
  --bg-2: #12201A;
  --card: #16261F;
  --ink: #E6EFE7;
  --muted: #92A79A;
  --line: #273A31;

  --brand: #6BC9B0;
  --brand-2: #9DE0CA;
  --accent: #F2BF66;
  --high: #F08C7D;
  --info: #7BB6D8;
  --pending: #B79BDD;
  --ok: #6CD3A3;

  --soft: #1A2D24;
  --hover: #1A2B23;
  --shadow: 0 1px 0 rgba(0, 0, 0, .35);
  --shadow-lg: 0 18px 40px rgba(0, 0, 0, .5);

  --series-1: #6BC9B0;
  --series-2: #F2BF66;
  --series-3: #F08C7D;
  --series-4: #7BB6D8;
  --series-5: #B79BDD;
  --series-6: #A5C18F;

  --warn: var(--accent);
  --ok-bg: #122A20;   --ok-fg: #8FE3B8;
  --warn-bg: #2C2413; --warn-fg: #F6D48C;
  --high-bg: #301A18; --high-fg: #F4A79B;
  --info-bg: #122633; --info-fg: #A6D4EC;
  --pending-bg: #231B33; --pending-fg: #C9B4E8;
  --pending-line: rgba(183, 155, 221, .35);
  --ia-bg: #231B33; --ia-fg: #C9B4E8; --ia: #B79BDD;
  --brand-ring: rgba(107, 201, 176, .25);
}
```

### 2.3 Estados y prioridades en DB

Actualizar `estados.color_hex` y `prioridades.color_hex` (seed + migración) para
que pills, donuts y tablas usen la misma paleta:

| Estado | color_hex |
|---|---|
| Pendiente | `#8064A8` |
| Planificado | `#3E7EA6` |
| En curso | `#E4A13A` |
| En espera | `#7A8C80` |
| Resuelto | `#2F8B69` |
| Cerrado | `#45564D` |
| Cancelado | `#C95549` |

| Prioridad | color_hex |
|---|---|
| Normal | `#1F6F5F` |
| Media | `#E4A13A` |
| Alta | `#C95549` |

### 2.4 Paletas v4

La apariencia es **global** (Configuración → Apariencia, solo admin) y se
resuelve en servidor con `data-palette`. El modo claro/oscuro sigue siendo por
navegador con `data-theme`.

| Paleta | Carácter | Fuente |
|---|---|---|
| **Verde** | Eucalipto, petróleo, marigold, coral. La actual. | v3 |
| **Azul** | Frío y técnico; azul profundo con ámbar de señal. | v4 |
| **Sepia** | Papel de archivo, tinta cálida, mostaza. | v4 |
| **Mady** | Negro/violeta/naranja/cian; dark fiel a `desa/diyorio` + variante clara derivada. | `desa/diyorio` |

- Tokens exactos, orden de cascada y contraste AA: **`docs/paletas.md`**.
- No se cambian componentes, tipografías ni los colores de estados/prioridades
  de la DB. Las paletas solo redefinen tokens.
- La marca se conserva en Verde/Azul/Sepia. Mady oscuro puede usar
  `mark-mady.svg` (violeta/cian/naranja) si QA lo requiere.
- El login también carga la paleta global, sin flash.
- Prohibido: leer la paleta de localStorage/cookie, agregar una quinta paleta o
  permitir valores fuera de `verde|azul|sepia|mady`.

---

## 3. Tipografía

| Rol | Fuente | Pesos | Uso |
|---|---|---|---|
| Display | **Bricolage Grotesque** | 600, 700 | Títulos de página, KPI, títulos de modal, marca |
| UI/body | **IBM Plex Sans** | 400, 500, 600 | Navegación, formularios, tablas, párrafos |
| Datos | **IBM Plex Mono** | 400, 500 | IDs de ticket, fechas, timestamps, pequeños datos técnicos |

- Archivos locales en `assets/fonts/` (WOFF2) y `assets/css/fonts.css`.
- Licencias OFL en `assets/fonts/OFL.txt`.
- Fallbacks:
  - Display: `"Bricolage Grotesque", "Trebuchet MS", sans-serif`.
  - UI: `"IBM Plex Sans", "Segoe UI", system-ui, sans-serif`.
  - Mono: `"IBM Plex Mono", ui-monospace, "SFMono-Regular", monospace`.
- Si el orquestador no puede bajar las fuentes, usar fallbacks y dejarlo
  registrado; no bloquear el resto del rediseño.
- Escala:
  - Display 32/28/24; títulos de sección 18/16.
  - KPI 38–44, `font-variant-numeric: tabular-nums`.
  - Body 14, tablas 13, ayudas 12, micro-labels 11.
  - Labels en **sentence case**, nunca todo mayúsculas.
  - Sin `letter-spacing` decorativo; sí pesos y tamaños.

---

## 4. Layout y shell

- Ancho máximo 1320; contenido con padding 28 desktop / 16 mobile.
- Header de 68px; nav de 48px; separadores de 1px `--line`.
- Bordes finos; sombras solo en modales/flotantes; radios variados
  (8/12/18), no el mismo radio en todo.
- Sin “eyebrows” en mayúsculas, sin meta-strings con “·”, sin flechas “→”
  decorativas en botones.
- Header:
  - Izquierda: marca (SVG de tickets apilados) + “tkt Mady”.
  - Nav: Dashboard · Tickets · Carga rápida · Carga completa (admin).
  - Derecha: usuario/rol, **Salir**, **engranaje** (admin, entre Salir y tema),
    **tema** (sol/luna).
  - Configuración sale del nav; el engranaje lleva a `configuracion.php` y queda
    activo cuando se está ahí.
  - Viewer no ve el engranaje.
- Iconos: SVG inline, trazo 1.8, 18px; no emojis como iconos de navegación.
- Foco visible con `--brand-ring`; contraste WCAG AA.

### 4.1 Dashboard (wireframe)

```text
┌ header ───────────────────────────────────────────────────────────────┐
│ marca   Dashboard Tickets Carga rápida Carga completa   user Salir ⚙ ☾ │
├───────────────────────────────────────────────────────────────────────┤
│ Últimos 30 días                                      [Personalizar]   │
│                                                                       │
│ ┌ Abiertos ahora (5) ──────────┐ ┌ Creados ┐ ┌ Cerrados ┐ ┌ Tiempo ┐ │
│ │ 12                            │ │ 34     │ │ 29      │ │ 2,4 d  │ │
│ │ 5 pendientes · 4 en curso     │ │ 1,1/día│ │ 85%     │ │ mediana│ │
│ │ [Ver tickets]                 │ └────────┘ └─────────┘ └────────┘ │
│ └───────────────────────────────┘                                    │
│                                                                       │
│ ┌ Pulso diario (8) ─────────────────────┐ ┌ Ahora (4) ─────────────┐ │
│ │ creados vs cerrados, últimos 30 días  │ │ estados + prioridad    │ │
│ │ SVG área/línea, grid sutil            │ │ barra + donut          │ │
│ └───────────────────────────────────────┘ └────────────────────────┘ │
│                                                                       │
│ ┌ Clientes (4) ┐ ┌ Categorías (4) ┐ ┌ Movimientos recientes (4) ──┐ │
│ │ top 5 barras │ │ top 5 barras   │ │ últimos 6, scroll interno    │ │
│ └──────────────┘ └────────────────┘ └─────────────────────────────┘ │
│                                                                       │
│ ┌ Histórico por año (12) ──────────────────────────────────────────┐ │
│ │ 2023 · 2024 · 2025 · 2026, barras compactas                      │ │
│ └──────────────────────────────────────────────────────────────────┘ │
└───────────────────────────────────────────────────────────────────────┘
```

- **Sin hero:** no hay “Pulso de la operación” ni subtítulo.
- **Por defecto:** últimos 30 días. El chip de período y “Personalizar” están
  en la primera fila; no hay barra de período al pie.
- **Sin banners** de pendientes ni de tickets. El acceso a Tickets vive como
  link discreto dentro del panel “Abiertos ahora”.
- **KPI Abiertos ahora:** global (no depende del período); desglose por estado.
- **KPI Creados, Cerrados, Tiempo medio:** período filtrado.
- **Pulso diario:** SVG generado por PHP (sin librerías), dos series
  (creados/cerrados), grid mínimo, etiquetas cada 5–7 días.
- **Ahora:** barra segmentada por estado + donut de prioridad.
- **Movimientos recientes:** últimos 6 eventos de `ticket_comentarios` /
  `historial_tickets`, con tipo, ticket, usuario y tiempo relativo; link a
  `tickets.php?q=T0001`. **Scroll interno** en desktop, con la misma altura que
  “Top clientes” y “Top categorías”; en mobile fluye con la página.
- **Histórico por año:** todos los años; no depende del período.
- **Fila superior:** chip “Últimos 30 días” (o el período activo) y
  “Personalizar” (rojo si hay filtros activos). Abre el modal con presets:
  7 días, 30 días, este año, todo, personalizado; cliente, categoría,
  prioridad, estado.

### 4.2 Tickets (wireframe)

```text
┌ header ───────────────────────────────────────────────────────────────┐
│ ...                                                                   │
├───────────────────────────────────────────────────────────────────────┤
│ Abiertos  Resueltos  Cerrados  Reciente  Todos   [Personalizar] [Exportar] │
│                                                                       │
│ ┌ Tickets · 6   1 pendiente (abierto) ──────────────────────────────┐ │
│ │ ID      Fecha/hora       Cliente           Categoría  ...  Título │ │
│ │ T0755   ...              Empresa 01              ...                ...│ │
│ │ ...                                                               │ │
│ └───────────────────────────────────────────────────────────────────┘ │
│                                                       paginación      │
└───────────────────────────────────────────────────────────────────────┘
```

- Barra: **Abiertos · Resueltos · Cerrados · Reciente · Todos · Personalizar ·
  Exportar**. Reciente por defecto.
- **Sin columna Acción**: toda la fila abre el modal. Cursor y hover; foco por
  teclado.
- **Cliente sin partir la última letra:** en desktop `white-space: nowrap` y
  ancho mínimo; en mobile permitir wrap por palabras, nunca una letra suelta.
- **Badge de abiertos:** se muestra solo cuando **no** hay filtros activos. Si
  Personalizar está activo (rojo), se oculta.
- Filtros en modal, sin Exportar adentro; Exportar vive en la barra.
- Tabla con bordes sutiles, sin zebra, hover `--hover`, pills con colores DB.

### 4.3 Otras pantallas

- **Login:** split layout. Izquierda: marca, una frase breve y una textura sutil
  de tickets/papel; derecha: formulario. Sin tarjeta genérica centrada.
- **Carga rápida:** dos columnas; pasos compactos; panel de revisión con
  jerarquía clara; sin key/modelo/debug.
- **Carga completa:** formulario en dos columnas con secciones; acciones
  sticky; misma tipografía y tokens.
- **Configuración:** sin tab en el nav; se llega por engranaje. Tabs internas
  consistentes; tablas y formularios con la nueva escala.
- **Modal ABM:** respetar la estructura simplificada actual (cabecera con
  estado/cliente, un textarea, Resolver/Cancelar excluyentes, footer único);
  solo aplicar tokens/tipografía/layout.
- **Client picker / filtros:** misma familia visual, modales full-screen en
  mobile.
- **UI kit:** `docs/ui-kit.html` actualizado con tokens, tipos, botones, cards,
  charts, tabla, modal, estados claro/oscuro.

---

## 5. Componentes y reglas

- **Botones:** primario `--brand`; secundario borde `--line`; peligro `--high`;
  IA `--pending` sólido (sin gradiente). Altura 36/40; radio 8.
- **Inputs:** borde 1px, fondo `--card`, foco `--brand-ring`; labels sentence
  case 11–12px; sin mayúsculas.
- **Cards:** borde 1px; fondo `--card`; sin sombra por defecto. Las cards
  destacadas usan un tinte suave (`--soft` o `color-mix` evitando dependencia).
- **Tablas:** header 11/12px sentence case; filas 13px; separadores 1px; hover;
  mobile cards con `data-label`.
- **Pills:** fondo tintado + texto oscuro; colores desde DB; sin bordes gruesos.
- **Charts:** SVG/CSS puro; grid sutil; series con `--series-*`; sin 3D, sin
  sombras, sin gradientes de fondo.
- **Modales:** `--shadow-lg`, radio 18, backdrop oscuro; footer sticky en ABM.
- **Movimiento:** una sola entrada en el dashboard (KPI/panel) y barras que
  crecen al cargar; `prefers-reduced-motion` desactiva. No animar cada card.
- **Copy:** verbos activos, sentence case, sin jerga interna. Ej.: “Guardar
  cambios”, “Resolver ticket”, “Ver tickets”, “Personalizar”.
- **Accesibilidad:** foco visible, contraste AA, targets 40px, `aria-label` en
  iconos, Escape/backdrop en modales, scroll lock.

---

## 6. Anti-patrones (rechazados)

- Fondo crema cálido + serif de alto contraste + terracota.
- Fondo casi negro + acento ácido verde/vermellón.
- Layout broadsheet con reglas capilares y columnas densas.
- Kit SaaS: cards idénticas, mismo radio, misma sombra, gradientes decorativos.
- Eyebrows en MAYÚSCULAS, labels tracked-out, meta “A · B · C”, flechas “→”
  decorativas.
- Azul `#4f7cff` como marca por defecto.
- Iconos emoji en navegación.
- Tabla con columna “Acción” llena de botones “Ver”.

---

## 7. Criterios de aceptación visual

- 360, 390, 768, 1024, 1440; claro y oscuro; sin overflow horizontal.
- Dashboard por defecto en “últimos 30 días”, chip + Personalizar arriba, sin
  hero, sin barra al pie y sin banners; actividad con scroll interno.
- Carga rápida sin espacio extra después del cliente y sin scroll de página en
  1280×800/1440×900.
- Tickets con Reciente por defecto, sin columna Acción, cliente sin cortes de
  una letra, badge de abiertos oculto con filtros activos.
- Configuración solo por engranaje, entre Salir y tema; sección Apariencia con
  Verde/Azul/Sepia/Mady aplicada globalmente.
- Tipografía y paleta aplicadas en login, dashboard, tickets, cargas, config,
  modales y tablas; contraste AA en las cuatro paletas.
- Navegación sin cuelgues con una request de IA en curso y “Procesar con IA”
  funcionando al primer clic.
- Capturas en `/tmp/opencode` y checklist en `docs/qa-visual.md`.
- Sin secretos ni dependencias externas en runtime; fuentes locales.
