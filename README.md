# tkt Mady

Gestor de tickets de soporte en PHP 8 + MariaDB/MySQL, sin frameworks ni
dependencias externas. Reemplaza el manejo actual en CSV.

- **Producto:** tkt Mady
- **Producción actual:** https://diyorio.com.ar/tkt/ (docroot `public_html/tkt`; falta `config.local.php` con la DB)
- **Subdominio alternativo:** https://tkt.diyorio.com.ar (DNS pendiente)
- **Repositorio:** https://github.com/Marcosdiyorio/tkt_mady
- **Hosting confirmado:** PHP 8.4.x · MariaDB 11.x · cPanel · FTP/FTPS `<ftp_host>:21` (detalle sin secretos en `docs/produccion.md`)
- **Roles:** `admin` (admin) y `viewer` (viewer)
- **Pantallas:** Dashboard, Tickets (ABM), Carga rápida (IA), Carga completa (admin), Configuración (admin, por engranaje)
- **IA:** Groq, configurada exclusivamente desde Configuración y guardada en la base
- **Export:** Excel `.xlsx` (con fallback CSV UTF-8 BOM y `;`), desde Tickets
- **Datos:** 752 tickets históricos + altas locales. Historial de deploy: 752 tickets, 749 Cerrado, 3 Pendiente, 0 Resuelto; próximo ID `T0753`.
- **Cierre automático:** Resuelto → Cerrado a las 00:00 del tercer día hábil (lun-vie), cron diario 00:05 + fallback al login.

## v3 — rediseño UX/UI

Basado en `docs/design-brief.md` (“mesa de taller / libreta de servicio”):

- **Dashboard rediseñado:** abre en últimos 30 días, sin banners, KPIs (Abiertos ahora, Creados, Cerrados/Resueltos, Tiempo), panel **Pulso diario** en SVG, estados/prioridad, top clientes/categorías, movimientos recientes e histórico por año. Filtros en modal desde la barra de período al pie.
- **Tickets / Reciente:** pestaña Reciente por defecto (últimos 30 días), sin columna Acción (toda la fila abre el modal), cliente sin cortes de una letra y badge de abiertos oculto con filtros activos. Exportar vive en la barra, no dentro del modal de filtros.
- **ABM simplificado:** cabecera con estado/cliente, un único textarea, Resolver/Cancelar excluyentes y footer único; Cerrado/Cancelado en lectura total.
- **Cierre automático** del workflow v2: cron 00:05, fallback al login con lock diario, comentario `cierre_automatico` e historial; idempotente.
- **Configuración por engranaje:** sale del nav; icono admin-only entre **Salir** y el toggle de tema (usuario · Salir · ⚙ · ☾/☀).
- **Tipografías y paleta:** Bricolage Grotesque (display), IBM Plex Sans (UI) e IBM Plex Mono (datos), **fuentes locales** en `assets/fonts/` con licencias OFL; marca `assets/img/mark.svg`; tokens eucalipto/petróleo/marigold/coral en `assets/css/style.css`. **Sin CDN** en runtime.
- Colores de estados y prioridades actualizados en `sql/seed.sql` y migrados en bases v2 con `sql/migrations/2026_11_28_ui_colors.sql`.

## Estado

- **WP-00 a WP-86**: desarrollados y verificados en local (incluye v2 Tickets/ABM + cierre automático y v3 rediseño UX/UI). El cierre formal de WP-85/WP-86 lo consolida el orquestador en `docs/estado.md`.
- **WP-61 (smoke productivo) pendiente** de FTP/acceso a cPanel. No se desplegó a producción.
- Suite integral: **23 suites, 0 fallas** (`23 suites, 0 fail`) sobre el snapshot de datos previo.
- **Suite PHP local en pausa** por los cambios manuales del usuario en datos reales: no ejecutar `tests/run_all.sh` sobre `tkt_mady` vivo. Para tests integrales usar DB de test/snapshot (`tkt_mady_test`). Ver `docs/fallas.md` F-024.
- QA visual: 68 mediciones v1 + mediciones v2/v3, sin overflow horizontal.
- Seguridad: sin hallazgos críticos/altos abiertos (`docs/security-review.md`).
- Bundle v3: `/tmp/opencode/tkt-mady-v3-app.zip` (app sola; sin CSV, inferencia, docs, tests, docker, secretos ni storage generado).

## Funcionalidad

- Login con sesiones PHP, roles admin/viewer, CSRF, throttle 5/15 min.
- Dashboard v3 con KPIs y gráficos del período (Pulso diario en SVG puro), historial anual y filtros en modal al pie. Sin tabla ni export.
- **Tickets:** lista priorizada (abiertos → Resuelto → Cerrado → Cancelado), tabs con Reciente por defecto, filtros/búsqueda, export y modal ABM.
- **Modal ABM:** edición admin, comentarios, resolver con comentario obligatorio, cierre manual, reapertura con comentario y cancelación lógica.
- **Cierre automático:** cron diario + fallback al login, tercer día hábil.
- Carga rápida: cliente (últimos 8 + modal), texto libre, Groq server-side, revisión editable y guardado; sin key/modelo/debug.
- Carga completa admin: alta de tickets en estados abiertos.
- Configuración (por engranaje): IA (key/modelo/prompt/temperatura + consulta de modelos), catálogos ABM (estados con orden/bloqueo), usuarios y panel Sistema.
- Importador de `tickets_final.csv` con `--dry-run`, import real, `--emit-sql` y `--resueltos-a-cerrados` para el histórico.
- Export XLSX real y CSV con BOM, `;`, anti-inyección.

## Inicio rápido (Docker aislado)

No se instala PHP, MySQL ni Apache en el host.

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec -T web php tests/health.php
```

- Web: http://127.0.0.1:8090
- Base: 127.0.0.1:3307 (solo loopback)
- DB de test: `tkt_mady_test`

Verificación rápida sin tocar datos reales:

```bash
docker compose exec -T web php tests/health.php
```

## Usuarios iniciales

| Usuario | Rol | Password inicial |
|---|---|---|
| `admin` | admin | `admin123` |
| `viewer` | viewer | `viewer123` |

**Cambiar ambas contraseñas después del despliegue.** Son valores de fábrica del seed, no credenciales de producción.

## Tests

```bash
docker compose exec -T web bash tests/run_all.sh
```

Incluye lint de toda la app, schema, core, layout, login, client picker, tickets,
filtros, workflow, acciones del modal, cron, Groq fake, XLSX, import, export,
migración, health y smoke HTTP.

> **Precaución:** hoy la suite está pausada por datos reales modificados por el
> usuario (F-024). Ejecutarla solo sobre DB de test/snapshot; **nunca** sobre
> `tkt_mady` vivo ni revertir tickets reales.

## IA / Groq

1. Entrar como admin.
2. Abrir Configuración con el **engranaje** del header → IA.
3. Pegar la **API key nueva** de Groq.
4. “Actualizar modelos”, elegir modelo y “Probar conexión”.
5. La key se guarda en `config_ia`, nunca se muestra completa ni se envía al frontend.

**Acción pendiente del usuario:** revocar la API key histórica que estaba en el
mockup y generar una nueva. No compartirla por chat, correo ni tickets.

## Deploy

Ver `docs/deploy.md` (cPanel + FTP + phpMyAdmin, sin asumir SSH; v3 con fuentes,
assets, paleta y bundle).

Resumen:

1. Generar `storage/tickets_import.sql` con `--emit-sql --resueltos-a-cerrados`.
2. Generar el bundle `/tmp/opencode/tkt-mady-v3-app.zip` con la app sola (sin `inferencia de datos/`, CSV, docs, tests, docker, `.env`, secretos ni storage generado).
3. Subir y extraer en el docroot; crear `inc/config.local.php` con producción (`debug=false`); permisos 755/644 y `storage` 775.
4. Importar en orden `schema.sql` → `seed.sql` → `tickets_import.sql` (base v2 existente: además `2026_11_28_ui_colors.sql` y las migraciones v2 que correspondan).
5. Cambiar contraseñas, cargar key de Groq desde el engranaje, activar HTTPS.
6. Programar el cron de cierre automático (00:05) y probar el fallback al login.
7. Verificar 752 / 749 Cerrado / 3 Pendiente / 0 Resuelto y ejecutar el smoke v3 de `docs/deploy.md` (dashboard 30 días, Tickets/Reciente, engranaje, export, cron).

**No se despliega sin FTP/acceso a cPanel (WP-61).**

## Estructura

- `api/` endpoints JSON.
- `inc/` lógica, auth, tickets, Groq, XLSX, layout.
- `assets/` CSS/JS vanilla, `assets/fonts/` (WOFF2 + OFL) y `assets/img/mark.svg`.
- `sql/` schema, seed, importador y migraciones (`2026_11_28_*`).
- `cron/` cierre automático (solo CLI).
- `tests/` suite integral (pausada sobre datos reales).
- `docs/` plan, contratos, estado, fallas, diseño, seguridad, QA y deploy.
- `inferencia de datos/` y `tickets_final.csv` son locales; no se versionan ni se despliegan.

## Documentación

- `docs/design-brief.md` — brief visual v3 (paleta, tipografías, layout y criterios).
- `docs/plan.md` — plan por oleadas y work packages.
- `docs/contratos.md` — contratos técnicos (v1, v2 § 12 y v3 § 13).
- `docs/estado.md` — avance, commits y pendientes.
- `docs/fallas.md` — registro de fallas (todas documentadas).
- `docs/qa-visual.md` — QA responsive y visual.
- `docs/security-review.md` — revisión de seguridad.
- `docs/deploy.md` — despliegue cPanel/FTP/phpMyAdmin y smoke productivo v3.
