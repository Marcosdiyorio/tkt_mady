# tkt Mady

Gestor de tickets de soporte en PHP 8 + MariaDB/MySQL, sin frameworks ni
dependencias externas. Reemplaza el manejo actual en CSV.

- **Producto:** tkt Mady
- **Producción:** https://tkt.diyorio.com.ar (docroot `public_html/tkt`; DNS pendiente)
- **Acceso alternativo mientras propaga DNS:** https://diyorio.com.ar/tkt/
- **Repositorio:** https://github.com/Marcosdiyorio/tkt_mady
- **Hosting confirmado:** PHP 8.4.x · MariaDB 11.x · cPanel · FTP/FTPS `<ftp_host>:21` (detalle sin secretos en `docs/produccion.md`)
- **Roles:** `admin` (admin) y `viewer` (viewer)
- **Pantallas:** Dashboard, Tickets (ABM), Carga rápida (IA), Carga completa (admin), Configuración (admin, por engranaje; incluye Apariencia)
- **Apariencia (v4):** cuatro paletas globales —Verde, Azul, Sepia, Mady— guardadas en `config_apariencia` y aplicadas desde el servidor con `data-palette`; el tema claro/oscuro sigue por navegador. Sin CDN.
- **IA:** Groq, configurada exclusivamente desde Configuración y guardada en la base
- **Export:** Excel `.xlsx` (con fallback CSV UTF-8 BOM y `;`), desde Tickets
- **Datos:** 752 tickets históricos + altas locales. Historial de deploy: 752 tickets, 749 Cerrado, 3 Pendiente, 0 Resuelto; próximo ID `T0753`.
- **Cierre automático:** Resuelto → Cerrado a las 00:00 del tercer día hábil (lun-vie), cron diario 00:05 + fallback al login.

## v4 — Dashboard afinado, carga rápida, apariencia y fixes de sesión

Contrato: `docs/contratos.md` § 14–15; plan: `docs/plan.md` § 11–12; tokens exactos de
las cuatro paletas y contraste AA: `docs/paletas.md`; QA visual: `docs/qa-visual.md` § 10.

- **Dashboard afinado:** se eliminaron el hero (“Pulso de la operación”) y la barra de período del pie. Queda el chip “Últimos xx días” con **Personalizar** a su lado en la primera fila (fechas exactas en `title`/`aria-label` y en el modal). “Movimientos recientes” scrollea por dentro y en desktop iguala la altura de “Top clientes” y “Top categorías”. KPIs, Pulso, histórico y filtros en modal se conservan.
- **Carga rápida ajustada:** se quitó el hueco de 18–30 px después de elegir cliente (ritmo uniforme con `gap: 12px`) y la pantalla entra sin scroll de página en **1280×800** y **1440×900**, con y sin cliente, en claro y oscuro. A 1024×768 se admite scroll vertical mínimo, nunca horizontal.
- **Apariencia global:** nueva sección admin en **Configuración → Apariencia** (entre IA y Catálogos) con **Verde / Azul / Sepia / Mady**. Se resuelve en servidor desde `config_apariencia` y se emite como `data-palette` en login y header; nunca se lee de `localStorage`/cookie/POST. Mady toma el dark de `desa/diyorio` y agrega una variante clara con contraste AA. La marca cambia a `assets/img/mark-mady.svg` en Mady. Los valores raros caen a `verde` sin romper la app.
- **Fix de lock de sesión y navegación:** `session_release()` libera el archivo de sesión después de los guards/CSRF y antes de Groq (`api/quick_ticket.php`), del cierre automático (`api/auth.php`) y de `api/get_clients.php`; respuestas JSON y páginas emiten `no-store`. Otra pestaña puede navegar mientras hay una request de IA en curso; Atrás/Adelante no deja spinners ni botones deshabilitados.
- **Cancelado = borrado lógico:** no se cuenta ni se muestra en Dashboard, KPIs, históricos, actividad ni export. **No hay pestaña “Cancelados”.** Solo el admin lo ve al final de **Tickets → Todos**, con nota informativa y modal read-only; el viewer no lo ve en ningún lado. El registro se conserva en la DB para auditoría.
- **IA al primer clic:** `procesar()` fija estado de ocupado y muestra `loading` de forma sincrónica antes de cualquier `await`; el picker propaga `change` en todos los caminos. El primer clic siempre inicia el procesamiento; no hay reintentos automáticos, sino error con **Reintentar**.
- Persistencia y compatibilidad: esquema y seed ya crean `(1,'verde')`; una base v3 existente aplica `sql/migrations/2026_11_28_apariencia.sql` (idempotente, no toca tickets ni catálogos). Sin frameworks, fuentes nuevas ni CDN: las paletas solo redefinen tokens.

## v3 — rediseño UX/UI (mantenido)

Basado en `docs/design-brief.md` (“mesa de taller / libreta de servicio”):

- **Dashboard rediseñado:** abre en últimos 30 días, sin banners, KPIs (Abiertos ahora, Creados, Cerrados/Resueltos, Tiempo), panel **Pulso diario** en SVG, estados/prioridad, top clientes/categorías, movimientos recientes e histórico por año. Filtros en modal desde la barra de período al pie.
- **Tickets / Reciente:** pestaña Reciente por defecto (últimos 30 días), sin columna Acción (toda la fila abre el modal), cliente sin cortes de una letra y badge de abiertos oculto con filtros activos. Exportar vive en la barra, no dentro del modal de filtros.
- **ABM simplificado:** cabecera con estado/cliente, un único textarea, Resolver/Cancelar excluyentes y footer único; Cerrado/Cancelado en lectura total.
- **Cierre automático** del workflow v2: cron 00:05, fallback al login con lock diario, comentario `cierre_automatico` e historial; idempotente.
- **Configuración por engranaje:** sale del nav; icono admin-only entre **Salir** y el toggle de tema (usuario · Salir · ⚙ · ☾/☀).
- **Tipografías y paleta:** Bricolage Grotesque (display), IBM Plex Sans (UI) e IBM Plex Mono (datos), **fuentes locales** en `assets/fonts/` con licencias OFL; marca `assets/img/mark.svg`; tokens eucalipto/petróleo/marigold/coral en `assets/css/style.css`. **Sin CDN** en runtime.
- Colores de estados y prioridades actualizados en `sql/seed.sql` y migrados en bases v2 con `sql/migrations/2026_11_28_ui_colors.sql`.

## Estado

- **WP-00 a WP-96: OK en local.** Incluye v2 (Tickets/ABM + cierre automático), v3 (rediseño UX/UI), v4 (dashboard afinado, carga rápida, apariencia y fixes de sesión/IA) y v4.1 (Cancelado como borrado lógico). El cierre formal lo consolida el orquestador en `docs/estado.md`.
- **WP-61 (smoke productivo) PENDIENTE-USUARIO**: **FTP ya recibido y usado** (90 archivos subidos a `public_html/tkt`), pero falta completar `inc/config.local.php` (nombre/contraseña de la base `<account>@localhost`) y esperar a que resuelva el DNS del subdominio. **No se desplegó v4 a producción**; los pasos de deploy los coordina el orquestador con el usuario.
- Suite integral: **23 suites, 0 fallas** (`23 suites, 0 fail`) sobre el snapshot de datos previo.
- **Suite PHP local en pausa** por los cambios manuales del usuario en datos reales: no ejecutar `tests/run_all.sh` sobre `tkt_mady` vivo. Para tests integrales usar DB de test/snapshot (`tkt_mady_test`). Ver `docs/fallas.md` F-024.
- QA visual: 68 mediciones v1 + mediciones v2/v3 + v4 (`docs/qa-visual.md` § 10), sin overflow horizontal; 4 paletas × 2 temas con contraste AA verificado en `docs/paletas.md`.
- Seguridad: sin hallazgos críticos/altos abiertos (`docs/security-review.md`); hosting y acceso FTP, sin secretos, en `docs/produccion.md`.
- Bundle v4: `/tmp/opencode/tkt-mady-v4-app.zip` (app sola; sin CSV, inferencia, docs, tests, docker, secretos ni storage generado). **Generado y verificado en local; no subido a producción desde este WP.**

## Funcionalidad

- Login con sesiones PHP, roles admin/viewer, CSRF, throttle 5/15 min.
- Dashboard v3/v4 con KPIs y gráficos del período (Pulso diario en SVG puro), historial anual y filtros en modal; en v4 el chip del período y **Personalizar** están arriba (sin barra al pie) y la actividad scrollea por dentro. Sin tabla ni export.
- **Tickets:** lista priorizada (abiertos → Resuelto → Cerrado; Cancelado solo admin en Todos), tabs con Reciente por defecto, filtros/búsqueda, export y modal ABM. Export y dashboard excluyen Cancelado.
- **Modal ABM:** edición admin, comentarios, resolver con comentario obligatorio, cierre manual, reapertura con comentario y cancelación lógica.
- **Cierre automático:** cron diario + fallback al login, tercer día hábil.
- Carga rápida: cliente (últimos 8 + modal), texto libre, Groq server-side, revisión editable y guardado; sin key/modelo/debug. En v4, sin hueco tras el cliente, sin scroll en 1280×800/1440×900 y con IA al primer clic.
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

### Tests puntuales v4 (verdes en local, 2026-11-28)

```text
docker compose exec -T web php tests/health.php                    # OK
docker compose exec -T web php tests/layout_test.php              # 27 OK, 0 FAIL
docker compose exec -T web php tests/dashboard_view_test.php      # 30 OK, 0 FAIL
docker compose exec -T web php tests/carga_rapida_view_test.php   # 17 OK, 0 FAIL
docker compose exec -T web php tests/apariencia_test.php          # 20/20
docker compose exec -T web php tests/session_release_test.php     # 19 OK, 0 FAIL
docker compose exec -T web php tests/navigation_test.php          # 13 OK, 0 FAIL
docker compose exec -T web php tests/schema_test.php              # 63/63 (14 tablas)
docker compose exec -T web php tests/dashboard_queries_test.php   # 64/64
docker compose exec -T web php tests/filters_test.php             # 63/63
docker compose exec -T web php tests/export_test.php              # 42 OK, 0 FAIL
docker compose exec -T web php tests/cancelado_logico_test.php    # 17/17
docker compose exec -T web php tests/tickets_test.php             # 42/42
docker compose exec -T web php tests/login_test.php               # 24 OK, 0 FAIL
docker compose exec -T web php tests/client_picker_test.php       # 22 OK, 0 FAIL
```

`apariencia_test.php` guarda dentro de una transacción con `ROLLBACK`: no deja
cambios persistentes en la paleta. Ver detalle en `docs/deploy.md` § 14.

## IA / Groq

1. Entrar como admin.
2. Abrir Configuración con el **engranaje** del header → IA.
3. Pegar la **API key nueva** de Groq.
4. “Actualizar modelos”, elegir modelo y “Probar conexión”.
5. La key se guarda en `config_ia`, nunca se muestra completa ni se envía al frontend.

**Acción pendiente del usuario:** revocar la API key histórica que estaba en el
mockup y generar una nueva. No compartirla por chat, correo ni tickets.

## Deploy

Ver `docs/deploy.md` (cPanel + FTP + phpMyAdmin, sin asumir SSH; **v4** con
fuentes, assets, cuatro paletas, bundle y smoke). Datos del hosting sin
secretos: `docs/produccion.md`.

Resumen:

1. Generar `storage/tickets_import.sql` con `--emit-sql --resueltos-a-cerrados`.
2. Generar y verificar el bundle `/tmp/opencode/tkt-mady-v4-app.zip` con la app sola (`unzip -t`, rutas `apariencia`/`mark-mady`/`2026_11_28_apariencia`, sin `inferencia de datos/`, CSV, docs, tests, docker, `.env`, secretos ni storage generado).
3. Subir y extraer en el docroot; crear `inc/config.local.php` con
   `url=https://tkt.diyorio.com.ar` (o `https://diyorio.com.ar/tkt` mientras no
   resuelva el DNS), `env=production`, `debug=false`; permisos 755/644 y `storage` 775.
4. Importar en orden `schema.sql` → `seed.sql` → `tickets_import.sql`. Base
   existente: v2 → `2026_11_28_tickets_abm.sql` y migración de datos; colores v3 →
   `2026_11_28_ui_colors.sql`; apariencia v4 → `2026_11_28_apariencia.sql` (todas
   idempotentes). **Instalación fresca: no hace falta la migración de apariencia**
   (`schema.sql` ya crea `config_apariencia` y `seed.sql` inserta `(1,'verde')`).
5. Cambiar contraseñas, cargar key de Groq desde el engranaje, elegir apariencia
   (Verde/Azul/Sepia/Mady), activar HTTPS.
6. Programar el cron de cierre automático (00:05) y probar el fallback al login.
7. Verificar 752 / 749 Cerrado / 3 Pendiente / 0 Resuelto, `config_apariencia`
   con una fila válida, `data-palette` en login/header, `no-store` y primer clic
   de IA; ejecutar el smoke v4 de `docs/deploy.md` § 11 (dashboard sin hero ni
   barra al pie, carga rápida sin scroll, Tickets/Reciente, engranaje, export, cron).
8. Recordar: el `.htaccess` del hosting responde **302 a `http://0.0.0.0`** para
   rutas protegidas; verificar que **no devuelvan contenido**. No correr
   `tests/run_all.sh` sobre `tkt_mady` vivo (F-024).

**No se despliega sin FTP/acceso a cPanel (WP-61). El FTP ya está recibido;
faltan los datos de la base y el DNS del subdominio.** No se subió por FTP desde
este WP.

## Estructura

- `api/` endpoints JSON.
- `inc/` lógica, auth, tickets, Groq, XLSX, layout.
- `assets/` CSS/JS vanilla, `assets/fonts/` (WOFF2 + OFL), `assets/img/mark.svg` y `assets/img/mark-mady.svg` (paleta Mady).
- `inc/apariencia.php`, `inc/config/apariencia.php`, `views/config/apariencia.php` y `assets/css/pages/config-apariencia.css`: apariencia v4.
- `sql/` schema, seed, importador y migraciones (`2026_11_28_*`, incluye `2026_11_28_apariencia.sql`).
- `cron/` cierre automático (solo CLI).
- `tests/` suite integral (pausada sobre datos reales).
- `docs/` plan, contratos, estado, fallas, diseño, seguridad, QA y deploy.
- `inferencia de datos/` y `tickets_final.csv` son locales; no se versionan ni se despliegan.

## Documentación

- `docs/paletas.md` — **paletas v4** (tokens Verde/Azul/Sepia/Mady y contraste AA).
- `docs/qa-visual.md` § 10 — QA v4 (4 paletas × 2 temas, dashboard, carga rápida, primer clic y navegación).
- `docs/produccion.md` — datos confirmados del hosting y acceso FTP (sin secretos).
- `docs/design-brief.md` — brief visual v3 (paleta, tipografías, layout y criterios; § 2.4 para Mady).
- `docs/plan.md` — plan por oleadas y work packages (v4 en § 11).
- `docs/contratos.md` — contratos técnicos (v1, v2 § 12, v3 § 13, v4 § 14 y borrado lógico § 15).
- `docs/estado.md` — avance, commits y pendientes.
- `docs/fallas.md` — registro de fallas (todas documentadas; F-024 = suite pausada).
- `docs/qa-visual.md` — QA responsive y visual.
- `docs/security-review.md` — revisión de seguridad.
- `docs/deploy.md` — despliegue cPanel/FTP/phpMyAdmin y smoke productivo v4 (mantiene v2/v3).

> **Sin CDN:** ni fuentes, ni CSS, ni JS, ni iconos se descargan en runtime;
> todo está en el bundle. No reemplazar por `@import` externos ni Google Fonts.
