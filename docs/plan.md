# Plan de ejecución — tkt Mady

**Objetivo:** construir y dejar listo para desplegar `tkt Mady`, un gestor de
tickets PHP 8 + MariaDB, con dashboard, carga rápida asistida por Groq, carga
completa, configuración ABM, export Excel y 752 tickets históricos importados.

**Ejecución:** desatendida, por oleadas y work packages (WP). El orquestador
delega en el subagente `implementador` (modelo free de OpenCode Go), revisa,
prueba y commitea. **Máximo 3 intentos por WP.** Toda falla se registra en
`docs/fallas.md`.

**Fuente de verdad:** este archivo + `docs/contratos.md`. Si hay conflicto, manda
`docs/contratos.md`.

---

## 1. Decisiones cerradas

| Tema | Decisión |
|---|---|
| Producto | **tkt Mady** |
| Hosting | `https://tkt.diyorio.com.ar` (cPanel, FTP, PHP/MariaDB actuales) |
| Dataset | **752 tickets** (`T0001–T0752`), 2022–2026; próximo `T0753` |
| Alcance | Solo registro. Esquema del brief, sin asignado/SLA/importe/adjuntos/notas |
| Export | **Excel `.xlsx` real** para Viewer; fallback CSV UTF-8 BOM + `;` |
| IA | Groq solo desde Configuración; key/modelo/prompt/temperatura en DB |
| Modelos Groq | Botón “Actualizar modelos” que consulta la API; opción manual |
| Carga rápida | Sin selector de modelo, sin key, sin banner de prueba, sin debug |
| Roles | `admin` admin; `viewer` viewer |
| Entorno local | Docker aislado (sin PHP/MySQL en el host) |
| Modelo subagentes | `opencode-go/hy4-flash-free#high`; fallback `beam-free#high` |
| Deploy | FTP + phpMyAdmin, sin asumir SSH |

---

## 2. Estado del arte y datos reales

- `tickets_final.csv`: 752 filas, 14 columnas, fechas `d/m/Y`, 3 pendientes
  (`T0750–T0752`), 749 resueltos.
- 31 nombres de clientes → **27 canónicos**. Alias:
  `empresa 13→Empresa 13`, `empresa 09→Empresa 09`, `empresa 23→Empresa 23`,
  `empresa 22→Empresa 22`.
- 10 categorías, **30 filas de subtipos** (22 nombres únicos, repetidos entre
  categorías), 13 proveedores.
- La columna `canal` del CSV contiene **proveedores**. Se mapea a
  `proveedores`; el canal real queda `Web`.
- `fuente` (Viewer/Empresa 04) no se persiste en v1.
- `confianza` se normaliza a `Alta/Media/Baja`; el detalle va a `ia_razon`.
- 570 tickets no tienen proveedor.
- No hay mockup de Configuración: se diseña con el mismo sistema visual.
- La API key que estaba en `cargarapida.html` fue redactada. **Revocarla y
  generar una nueva.**

---

## 3. Arquitectura

```text
/
├── index.php                 login
├── dashboard.php
├── carga_rapida.php
├── carga_completa.php        admin
├── configuracion.php         admin (router de pestañas)
├── export.php
├── logout.php
├── api/
│   ├── auth.php
│   ├── get_clients.php
│   ├── quick_ticket.php
│   ├── groq_models.php       admin
│   ├── save_ticket.php
│   └── update_ticket.php     admin
├── inc/
│   ├── config.php / config.local.php
│   ├── db.php
│   ├── auth.php
│   ├── csrf.php
│   ├── helpers.php
│   ├── response.php
│   ├── catalogos.php
│   ├── tickets.php
│   ├── ticket_filters.php
│   ├── groq.php
│   ├── xlsx.php
│   ├── dashboard_queries.php
│   ├── layout_header.php
│   ├── layout_footer.php
│   └── config/{ia,usuarios,catalogos}.php
├── views/config/{ia,usuarios,catalogos}.php
├── assets/css/style.css + pages/*.css
├── assets/js/app.js + client-picker.js + quick-ticket.js + full-ticket.js + dashboard.js + config-*.js
├── sql/{schema.sql,seed.sql,import_csv.php}
├── tests/{health.php,schema_test.php,tickets_test.php,import_test.php,smoke.sh,run_all.sh}
├── docker/{Dockerfile,php.ini,apache.conf,entrypoint.sh,mysql-init/}
├── docker-compose.yml
├── docs/
├── storage/                  logs/cache/tmp (denegado por web)
├── inferencia de datos/      trabajo previo (ignorado por git)
├── tickets_final.csv         dato local (ignorado por git)
├── .htaccess
└── AGENTS.md
```

La app vive en la raíz para calzar con el docroot de cPanel. `.htaccess` bloquea
`inc/`, `sql/`, `tests/`, `storage/`, `docs/`, `docker/`, `inferencia de datos/`,
CSV y archivos de configuración.

---

## 4. Oleadas y work packages

| Oleada | WPs | Paralelo | Gate |
|---|---|---|---|
| 0 | WP-00, WP-01 | — | **DONE** |
| 1 | WP-10, WP-11, WP-12a; luego WP-50 | 3 + 1 | esquema, import, libs, UI kit |
| 2 | WP-12b, WP-20, WP-21 | 3 | login, roles, picker |
| 3 | WP-30, luego WP-31 | 1 + 1 | tickets y Groq |
| 4 | WP-40, 41, 42, 43a, 44, 45, 46 | 7 | pantallas y config |
| 5 | WP-43b, 51, 52, 53 | 4 | export, tests, seguridad, visual |
| 6 | WP-60, WP-61 | 1 + usuario | deploy y smoke productivo |

### Oleada 0 — Fundaciones (DONE)

- **WP-00 · Repo y limpieza**
  - Git inicializado, `.gitignore`, `.htaccess`, `AGENTS.md`, README.
  - Trabajo previo movido a `inferencia de datos/`; mockups a `docs/mockups/`.
  - API key redactada. Sin API keys de Groq en el árbol versionado.
  - *Done:* árbol correcto, `git status` limpio, documentación creada.
- **WP-01 · Docker aislado**
  - `docker-compose.yml`, `docker/Dockerfile`, `php.ini`, `apache.conf`,
    `entrypoint.sh`, init de DB de test, `.env.example`.
  - PHP 8.3.37 + MariaDB 11.4.13, extensiones `pdo_mysql`, `curl`, `mbstring`,
    `zip`, `session`, `json`. Web 127.0.0.1:8090; DB 127.0.0.1:3307.
  - *Done:* `docker compose ps` healthy; `tests/health.php` OK; `.htaccess`
    devuelve 403 en docs/CSV/inc/tests.

### Oleada 1 — Datos, librerías y diseño

- **WP-10 · Schema + seed**
  - Archivos: `sql/schema.sql`, `sql/seed.sql`.
  - Esquema exacto del brief + `contador_tickets`, índices,
    `UNIQUE(categoria_id,nombre)` en subtipos.
  - Seeds: usuarios bcrypt, 27 clientes, 10 categorías, 30 subtipos, 13
    proveedores, 5 canales, 3 prioridades, 7 estados, fila `config_ia`.
  - *Done:* drop/create DB, import schema+seed, conteos, `password_verify`,
    `contador_tickets.ultimo=0`.
- **WP-11 · Librerías core**
  - Archivos: `inc/config.php`, `inc/db.php`, `inc/helpers.php`, `inc/auth.php`,
    `inc/csrf.php`, `inc/response.php`, `inc/catalogos.php`.
  - PDO, sesión, escape, CSRF, guards, JSON, catálogos.
  - *Done:* `php -l`; test de conexión, helpers y guards.
- **WP-12a · Design system**
  - Archivos: `assets/css/style.css`, `assets/css/pages/` (solo estructura),
    `docs/ui-kit.html`.
  - Extraer tokens y componentes de los 3 mockups; dark/light; responsive.
  - *Done:* UI kit visible, sin overflow en 360, 768 y 1440; ambos temas.
- **WP-50 · Importador**
  - Depende de WP-10.
  - Archivos: `sql/import_csv.php`, `tests/import_test.php`.
  - Modos: `--dry-run`, import real, `--emit-sql=...`.
  - Normaliza alias, mapea `canal`→proveedor, `canal_id=Web`, confianza,
    fechas, subtipos, actualiza `ultima_vez_usado` y contador a 752.
  - *Done:* import 752; segunda corrida no duplica; SQL emitido para deploy;
    reporte de conteos.

### Oleada 2 — Acceso y shell

- **WP-12b · Layout**
  - Depende de WP-11/12a.
  - Archivos: `inc/layout_header.php`, `inc/layout_footer.php`, `assets/js/app.js`.
  - Header “tkt Mady”, usuario/rol, tabs por rol, theme sin FOUC, flash, logout
    POST.
  - *Done:* viewer ve 2 tabs; admin ve 4; dark/light persistente.
- **WP-20 · Login**
  - Depende de WP-11/12.
  - Archivos: `index.php`, `api/auth.php`, `logout.php`, `assets/css/pages/login.css`.
  - Login/logout, throttle 5/15 min, CSRF, cookies seguras, redirect.
  - *Done:* admin y viewer entran; clave incorrecta no filtra si el usuario
    existe; viewer no accede a admin.
- **WP-21 · Client picker**
  - Depende de WP-11/12.
  - Archivos: `api/get_clients.php`, `assets/js/client-picker.js`,
    `assets/css/pages/client-picker.css`.
  - Desktop select; mobile últimos 8 + modal con buscador; ARIA; fallback
    `localStorage`.
  - *Done:* últimos 8 por `ultima_vez_usado`; búsqueda; selección setea
    `cliente_id`; sin XSS.

### Oleada 3 — Núcleo de tickets

- **WP-30 · Servicio de tickets**
  - Depende de WP-10/11.
  - Archivos: `inc/tickets.php`, `inc/ticket_filters.php`,
    `api/save_ticket.php`, `api/update_ticket.php`.
  - ID transaccional con `contador_tickets`, validaciones, historial,
    `ultima_vez_usado`, update admin, filtros reutilizables.
  - *Done:* crea T0753; 10 altas concurrentes sin duplicar; historial de
    cambios; viewer no puede update; IDs inválidos rechazados.
- **WP-31 · Groq**
  - Depende de WP-11/30.
  - Archivos: `inc/groq.php`, `api/quick_ticket.php`, `api/groq_models.php`.
  - cURL server-side, timeout 25 s, JSON, validación de catálogos, fallbacks,
    errores 401/429/400, modo fake, caché de modelos 24 h.
  - *Done:* fake devuelve sugerencia válida; live opcional; la key no sale al
    frontend; modelos se consultan y cachean.

### Oleada 4 — Pantallas

- **WP-40 · Carga rápida**
  - Depende de WP-21/30/31.
  - Archivos: `carga_rapida.php`, `assets/js/quick-ticket.js`,
    `assets/css/pages/carga-rapida.css`.
  - Cliente, texto, procesar, loading, filled editable, guardar, descartar,
    reprocesar, errores. Sin modelo/key/debug.
  - *Done:* flujo completo con fake; guarda ticket; mobile.
- **WP-41 · Carga completa**
  - Depende de WP-21/30.
  - Archivos: `carga_completa.php`, `assets/js/full-ticket.js`,
    `assets/css/pages/carga-completa.css`.
  - Crear/editar; campos del esquema; subtipo filtrado; guardar y nuevo;
    cancelar por estado; admin only.
  - *Done:* crea/edita; historial; validaciones; viewer 403.
- **WP-42 · Dashboard**
  - Depende de WP-30.
  - Archivos: `dashboard.php`, `inc/dashboard_queries.php`,
    `assets/js/dashboard.js`, `assets/css/pages/dashboard.css`.
  - Filtros, banner, 4 KPIs, barras apiladas, donut, histórico, top clientes,
    tabla pendientes primero, tabs, paginación, link de export.
  - *Done:* 752 filas; 3 pendientes primero; filtros; responsive; sin N+1.
- **WP-43a · XLSX writer**
  - Archivos: `inc/xlsx.php`, `tests/xlsx_test.php`.
  - ZIP/OOXML minimal, inline strings, estilos, freeze, autofilter, anchos.
  - *Done:* `unzip -t`, XML válido, abre en LibreOffice/Excel.
- **WP-44 · Config IA**
  - Depende de WP-11/12/31.
  - Archivos: `inc/config/ia.php`, `views/config/ia.php`,
    `assets/js/config-ia.js`, `assets/css/pages/config-ia.css`.
  - Key enmascarada, modelo con refresh/manual, prompt, temperatura, probar,
    guardar. Sin exponer key.
  - *Done:* guarda en DB; actualiza modelos; key inválida muestra error.
- **WP-45 · Config catálogos**
  - Depende de WP-11/12.
  - Archivos: `inc/config/catalogos.php`, `views/config/catalogos.php`,
    `assets/js/config-catalogos.js`, `assets/css/pages/config-catalogos.css`.
  - CRUD 7 catálogos, soft delete, guardas por uso, CSRF, flash.
  - *Done:* alta/edición/desactivación; no deja borrar en uso.
- **WP-46 · Config usuarios + sistema**
  - Depende de WP-11/12.
  - Archivos: `inc/config/usuarios.php`, `views/config/usuarios.php`,
    `assets/js/config-usuarios.js`, `assets/css/pages/config-usuarios.css`.
  - Crear viewers, reset password, activar/desactivar, panel Sistema con
    versiones/extensiones/storage/formato export.
  - *Done:* no se puede desactivar el último admin; panel muestra estado.
- **Router de Configuración:** lo crea el orquestador antes de la oleada 4:
  `configuracion.php`, `views/config/_tabs.php` y `assets/css/pages/config.css`.
  No es un WP delegado.

### Oleada 5 — Export, QA y seguridad

- **WP-43b · Export**
  - Depende de WP-30/42/43a.
  - Archivos: `export.php`.
  - XLSX default, CSV fallback, filtros, columnas, anti-inyección, filename.
  - *Done:* descarga xlsx; BOM/`;` en CSV; 752 filas; Excel/LibreOffice.
- **WP-51 · Tests**
  - Archivos: `tests/schema_test.php`, `tests/tickets_test.php`,
    `tests/smoke.sh`, `tests/run_all.sh`.
  - DB de test `tkt_mady_test`; smoke con curl y cookie jar.
  - *Done:* suite verde; sin tocar datos de desarrollo.
- **WP-52 · Seguridad**
  - Archivos: `docs/security-review.md` + fixes en archivos propios.
  - CSRF, roles, XSS, SQLi, CSV injection, headers, secretos, sesión.
  - *Done:* sin hallazgos críticos/altos abiertos.
- **WP-53 · QA visual**
  - Archivos: `docs/qa-visual.md` + ajustes solo CSS de páginas.
  - 360/390/768/1024/1440, dark/light, tablas, modal, formularios.
  - *Done:* sin overflow; capturas y checklist.

### Oleada 6 — Deploy

- **WP-60 · Deploy docs**
  - Archivos: `docs/deploy.md` (y ajustes de `.htaccess` si hacen falta).
  - cPanel, FTP, phpMyAdmin, SQL de import, config, HTTPS, passwords, backup.
  - *Done:* checklist reproducible; sin credenciales en el repo.
- **WP-61 · Smoke productivo**
  - Requiere FTP/acceso del usuario. Login, dashboard, ticket, export, mobile.
  - Si faltan credenciales, queda **PENDIENTE** y se reporta.

---

## 5. Contratos y reglas de orquestación

1. Leer `docs/plan.md`, `docs/contratos.md`, `docs/estado.md` y
   `docs/fallas.md`.
2. Verificar Gate 0 antes de empezar.
3. Para cada WP, armar un **paquete de tarea** con:
   - WP, objetivo, archivos exclusivos, dependencias.
   - Extracto de contrato (no todo el archivo).
   - Comandos de verificación.
   - Definición de Done.
4. Invocar `subagent` con `agent: implementador` (modelo free configurado).
   - Intento 1: `implementador` (`hy4-flash-free#high`).
   - Intento 2: `implementador` con feedback exacto.
   - Intento 3: `general` con `model: opencode-go/beam-free#high` y el mismo
     paquete + errores.
   - **Después del 3.º fallo: BLOQUEADO.** No hay 4.º intento.
5. Revisar el resultado: diff, archivos, `php -l`, tests del WP y
   `tests/health.php`. Si falla, registrar en `docs/fallas.md` y reintentar.
6. Aceptar: commit `wp-XX: <resumen>` y actualizar `docs/estado.md`.
7. Un WP aceptado no se vuelve a tocar salvo integración; si hay que tocar
   archivos compartidos, lo hace el orquestador y lo registra.
8. No paralelizar WPs que comparten archivos. Un solo dueño por archivo.
9. No preguntar entre WPs (ejecución desatendida). Solo frenar por bloqueo
   total o por credenciales de deploy.
10. Al final: informe con WPs OK, bloqueados, tests, fallas y pendientes de
    deploy.

### Registro de fallas

Cada falla se anota en `docs/fallas.md` **aunque se haya corregido**, con:
fecha/hora, WP, intento, agente/modelo, sesión, síntoma, comando, error,
archivos, acción tomada y estado final. No se borran entradas.

### Commits

- Solo el orquestador commitea.
- Mensajes: `wp-10: schema y seed`, `wp-20: login`, etc.
- Antes de cada commit: `git status` y verificar que no haya secretos,
  `tickets_final.csv`, `inferencia de datos/` ni `.env`.

---

## 6. Criterios de aceptación final

- Login de `admin` (admin) y `viewer` (viewer); rutas admin protegidas.
- Dashboard con 752 tickets, 3 pendientes primero, filtros, KPIs, gráficos,
  tabs, paginación y export.
- Export `.xlsx` que abre en Excel sin advertencias; CSV BOM de respaldo.
- Carga rápida: cliente (últimos 8 + modal), texto, IA, revisión, guardado.
- Carga completa: crear/editar con los campos del esquema e historial.
- Configuración: IA (key/modelo/prompt/temperatura + consulta de modelos),
  catálogos ABM y usuarios.
- Importados 752 tickets; próximo ID `T0753`; contador correcto.
- Responsive 360–1440; dark/light; sin overflow.
- Seguridad: sin secretos en repo/frontend; CSRF; roles; XSS/SQLi/CSV
  injection cubiertos; `.htaccess` deniega internos.
- Deploy documentado para cPanel/FTP/phpMyAdmin; smoke productivo pendiente de
  credenciales.

---

## 7. Riesgos y mitigaciones

| Riesgo | Mitigación |
|---|---|
| Modelo free se traba o alucina | WPs chicos, contratos exactos, tests, 3 intentos, fallback `beam-free` |
| Key de Groq filtrada | Revocada/redactada; solo DB y Configuración; grep en QA |
| Límite Groq 30 rpm | Rate limit por sesión + mensajes claros + `GROQ_FAKE` en tests |
| Hosting sin ZipArchive | Fallback CSV BOM; panel Sistema lo informa |
| Sin SSH en cPanel | Import por `tickets_import.sql` + phpMyAdmin |
| Pérdida de datos | `docker compose down` sin `-v`; backup antes de deploy |
| Dos agentes pisan archivos | Matriz de propiedad y oleadas |
| Deploy con contraseñas default | Checklist obliga a cambiarlas |

---

## 8. Estado de ejecución

WP-00 a WP-60 completados y verificados en local. **WP-61 (smoke productivo)**
queda pendiente de FTP/acceso a cPanel. Ver `docs/estado.md`, `docs/fallas.md`,
`docs/security-review.md`, `docs/qa-visual.md` y `docs/deploy.md`.

---

## 9. Oleada 7 — Tickets, ABM y cierre automático (v2)

**Fecha:** 2026-11-28. **Estado:** completada en local; WP-61 (deploy) pendiente.
**Contrato detallado:** `docs/contratos.md` § 12.

### 9.1 Decisiones cerradas

| Tema | Decisión |
|---|---|
| Permisos Viewer | Ver, comentar y resolver. No edita campos ni cambia estados. |
| Admin | Edita, resuelve, cierra manual, cancela y reabre. |
| Cerrado | Read-only total: sin edición y sin comentarios nuevos. |
| Reabrir | Solo admin, con comentario obligatorio; vuelve a **En curso**. |
| Baja | Sin borrado físico; estado **Cancelado**. Comentario opcional. |
| Días hábiles | Lunes a viernes, excluyendo feriados nacionales (API ArgentinaDatos, cache mensual). |
| Cierre manual | Admin, desde Resuelto, sin comentario. |
| Dashboard | Sin tabla ni export; KPI **Finalizados**. Export solo en Tickets. |
| Cierre histórico | `fecha_cierre` = tercer día hábil después de `fecha_resolucion`. |
| Cron | Cron diario en cPanel + fallback al login con lock diario. |
| Carga completa | Solo crea en estados abiertos; Resuelto/Cerrado se manejan en Tickets. |
| Reapertura | Estado resultante: **En curso**. |

### 9.2 Modelo de datos

- `estados.orden` (`TINYINT`) y `estados.bloquea_edicion` (`TINYINT(1)`).
- `tickets.fecha_cierre_programado` (`DATE NULL`), `tickets.fecha_cierre`
  (`DATE NULL`) e índice `(estado_id, fecha_cierre_programado)`.
- Tabla `ticket_comentarios` con `tipo`:
  `comentario|resolucion|cierre_automatico|reapertura`.
- Migración de los 749 Resuelto actuales a Cerrado, con `fecha_cierre`
  calculada y registro en `historial_tickets`.
- Importador con flag `--resueltos-a-cerrados` para el SQL histórico de deploy.

### 9.3 Workflow

- **Resolver:** solo desde estado abierto; comentario 3–2000 + checkbox
  `resolver`; pasa a Resuelto, setea `fecha_resolucion=hoy` y
  `fecha_cierre_programado=tercer día hábil`; guarda comentario tipo
  `resolucion` e historial.
- **Cierre automático:** cron 00:05 del día programado; estado Cerrado,
  `fecha_cierre=fecha_cierre_programado`, comentario `cierre_automatico`,
  historial. Idempotente.
- **Cierre manual:** admin, desde Resuelto, sin comentario; estado Cerrado,
  `fecha_cierre=hoy`, limpia programado, historial.
- **Reabrir:** admin, desde Cerrado, comentario obligatorio; estado En curso,
  limpia `fecha_resolucion`, `fecha_cierre` y `fecha_cierre_programado`;
  comentario `reapertura`, historial.
- **Cancelar:** admin, desde estado abierto, comentario opcional; estado
  Cancelado, historial. Sin borrado físico.
- **Editar:** admin; prohibido si `estados.bloquea_edicion=1`; no se puede
  pasar a Resuelto/Cerrado/Cancelado desde el formulario; esas acciones tienen
  endpoints propios.
- **Lista:** abiertos primero por fecha de carga DESC; luego Resuelto, Cerrado
  y Cancelado.
- **Dashboard:** sin tabla, sin export; KPI Finalizados (Resuelto + Cerrado).

### 9.4 Work packages

| WP | Objetivo | Archivos principales | Depende |
|---|---|---|---|
| WP-70 | Schema, migración 749, importer flag | `sql/schema.sql`, `sql/seed.sql`, `sql/migrations/2026_11_28_*`, `sql/import_csv.php` | — |
| WP-70b | ABM de estados: orden y bloquea_edicion | `inc/config/catalogos.php`, `views/config/catalogos.php`, `assets/css/pages/config-catalogos.css` | WP-70 |
| WP-71 | Workflow, comentarios, resolución, cierre, reapertura, filtros/orden | `inc/ticket_workflow.php`, `inc/tickets.php`, `inc/ticket_filters.php`, `api/update_ticket.php` | WP-70 |
| WP-72 | Pantalla Tickets, nav, dashboard sin tabla, export | `tickets.php`, `assets/js/tickets-list.js`, `assets/css/pages/tickets.css`, `inc/layout_header.php`, `dashboard.php`, `inc/dashboard_queries.php`, `export.php` | WP-71 |
| WP-73 | APIs de detalle, comentarios, resolver, cerrar, reabrir, cancelar | `api/ticket_detail.php`, `api/ticket_comment.php`, `api/ticket_resolve.php`, `api/ticket_close.php`, `api/ticket_reopen.php`, `api/ticket_cancel.php` | WP-71 |
| WP-74 | Modal ABM | `assets/js/ticket-modal.js`, `assets/css/pages/ticket-modal.css` | WP-72/73 |
| WP-75 | Cron, fallback login, deploy docs | `cron/auto_close_tickets.php`, `api/auth.php`, `.htaccess`, `docs/deploy.md` | WP-71 |
| WP-76 | Tests integrales, QA visual/seguridad, regresión y migración local | `tests/*`, `docs/qa-visual.md`, `docs/security-review.md` | WP-70..75 |
| WP-61 | Smoke productivo | — | Usuario/FTP |

### 9.5 Gates

- **Gate 7:** schema nuevo + migración 749 + importer flag + backup.
- **Gate 8:** workflow y filtros/orden testeados.
- **Gate 9:** Tickets + nav + dashboard sin tabla + export.
- **Gate 10:** APIs y modal ABM con permisos y bloqueo Cerrado.
- **Gate 11:** cron + fallback login + deploy docs.
- **Gate 12:** suite verde, QA visual, seguridad y datos 749/3/0.
- **Gate 13:** deploy productivo (WP-61, cuando el usuario pase FTP).

### 9.6 Reglas de ejecución v2

- **Backup obligatorio** antes de migrar:
  `docker compose exec -T db mariadb-dump -utkt -ptktpass tkt_mady > storage/backups/tkt_mady_2026-11-28.sql`.
- No ejecutar WP-61 (PENDIENTE-USUARIO); el deploy productivo queda para el
  usuario.
- Mantener máximo 3 intentos por WP y registrar fallas en `docs/fallas.md`.
- No tocar `inferencia de datos/` ni `tickets_final.csv`.
- No borrar datos: migración y cierre son reversibles con backup.
- Después de la migración local, los conteos deben ser:
  `755 tickets · 749 Cerrado · 6 Pendiente · 0 Resuelto`; contador `755`.
  `T0753–T0755` son altas locales y **no se tocan**.
- El deploy histórico desde el CSV queda en:
  `752 tickets · 749 Cerrado · 3 Pendiente · 0 Resuelto`; contador `752`.
  El próximo ID histórico sigue en `T0753`; cualquier alta posterior avanza el
  contador.
- Los tests con conteos fijos (`752`, `3`) deben volverse dinámicos en WP-76.

---

## 10. Oleada 8 — Rediseño UX/UI v3

**Fecha:** 2026-11-28. **Estado:** planificada; requiere ejecución del
orquestador. **Brief visual:** `docs/design-brief.md`.

### 10.1 Decisiones y alcance

| Tema | Decisión |
|---|---|
| Identidad | “Mesa de taller / libreta de servicio”: eucalipto, petróleo, marigold, coral. |
| Tipografía | Bricolage Grotesque display + IBM Plex Sans UI + IBM Plex Mono datos. |
| Alcance | Todo el producto: login, shell, Dashboard, Tickets, cargas, Configuración, modales, picker. |
| Header | Configuración sale del nav; engranaje admin entre **Salir** y **tema**. |
| Dashboard | Rediseño completo. Por defecto **últimos 30 días**. Sin banners. Filtros en modal desde barra al pie. |
| Dashboard datos | Abiertos ahora global; Creados/Cerrados/Tiempo del período; Pulso diario; estados/prioridad; clientes/categorías; movimientos recientes; histórico por año. |
| Tickets | Sin columna **Acción**; fila abre modal. Cliente sin cortar la última letra. Badge de abiertos oculto si hay filtros activos. |
| Tickets tabs | Abiertos · Resueltos · Cerrados · **Reciente** · Todos; Reciente default. |
| Filtros Tickets | Modal, sin Exportar adentro. Exportar en barra. Personalizar rojo si hay filtros. |
| Colores DB | Actualizar `estados.color_hex` y `prioridades.color_hex` con la paleta v3. |
| Tests | Suite PHP pausada por datos reales; QA v3 con HTTP, snapshots y DB de test. |
| Deploy | Incluir fuentes/assets y migración de colores; no deploy productivo sin usuario. |

### 10.2 Interpretaciones explícitas

- “Sacá el pendiente (abierto) cuando Personalizar está activo”: el badge
  `N pendientes (abiertos)` se **oculta** cuando hay filtros activos; el total
  filtrado sigue visible.
- “Filtro modal y abajo”: en Dashboard no hay fila de filtros arriba; hay una
  **barra de período al pie** con “Personalizar” que abre el modal.
- “Columna Acción no tiene sentido”: se elimina; toda la fila abre el modal.
- “Cliente se baja la última letra”: en desktop el cliente no se parte
  (`white-space: nowrap` y ancho mínimo); en mobile se permite wrap por
  palabras, nunca una letra suelta.
- “Configuración entre Salir y la luna/sol”: engranaje admin-only en el header,
  después de Salir y antes del toggle de tema.
- El histórico anual se conserva (“los datos históricos están bien”), pero el
  foco del dashboard es el período reciente.

### 10.3 Work packages

| WP | Objetivo | Archivos principales | Depende |
|---|---|---|---|
| WP-80 | Fundación visual: fuentes, tokens, marca, iconos, UI kit y colores DB | `assets/css/style.css`, `assets/css/fonts.css`, `assets/fonts/*`, `assets/img/mark.svg`, `assets/js/app.js`, `docs/ui-kit.html`, `sql/seed.sql`, `sql/migrations/2026_11_28_ui_colors.sql` | — |
| WP-81 | Shell/header/nav: marca, nav sin Configuración, engranaje, orden Salir→⚙→tema | `inc/layout_header.php`, `inc/layout_footer.php` | WP-80 |
| WP-82 | Dashboard v3: período reciente, KPIs, Pulso, estados/prioridad, clientes/categorías, actividad, histórico y filtros al pie | `dashboard.php`, `inc/dashboard_queries.php`, `assets/css/pages/dashboard.css`, `assets/js/dashboard.js`, `views/partials/dashboard-filters.php`, `assets/css/pages/dashboard-filters.css` | WP-80/81 |
| WP-83 | Tickets UX: sin Acción, cliente sin cortes, badge condicionado, barra/modal y restyle | `tickets.php`, `assets/css/pages/tickets.css`, `assets/js/tickets-list.js` | WP-80/81 |
| WP-84 | Restyle producto: login, cargas, Configuración, modales, client picker, tablas/formularios | `index.php`, `carga_rapida.php`, `carga_completa.php`, `configuracion.php`, `views/config/*`, `assets/css/pages/login.css`, `carga-rapida.css`, `carga-completa.css`, `config.css`, `config-*.css`, `ticket-modal.css`, `client-picker.css` | WP-80/81 |
| WP-85 | QA visual/UX: responsive, dark/light, contraste, foco, capturas, UI kit y docs | `docs/qa-visual.md`, `docs/ui-kit.html` (si falta), screenshots `/tmp/opencode` | WP-80..84 |
| WP-86 | Deploy v3: fuentes/assets, migración de colores, bundle, docs | `docs/deploy.md`, `README.md`, bundle `/tmp/opencode` | WP-80..85 |

### 10.4 Gates

- **Gate 14:** tokens/fuentes/mark + UI kit + colores DB migrados.
- **Gate 15:** header/nav/engranaje correctos.
- **Gate 16:** Dashboard v3 con período reciente, filtros al pie, sin banners.
- **Gate 17:** Tickets sin Acción, cliente correcto, badge condicionado.
- **Gate 18:** resto del producto restylado.
- **Gate 19:** QA responsive/dark/foco y screenshots.
- **Gate 20:** deploy v3 documentado; WP-61 sigue pendiente de usuario.

### 10.5 Reglas

- El orquestador debe **bajar/preparar las fuentes** antes de WP-80; si no hay
  red, usar fallbacks y registrarlo.
- Un solo dueño por archivo; `style.css` es de WP-80, `layout_header.php` de
  WP-81, `dashboard.php` de WP-82, `tickets.php` de WP-83, páginas de WP-84.
- No tocar datos de tickets reales. La migración de colores solo actualiza
  catálogos.
- La suite PHP sigue pausada por los cambios manuales de tickets; para tests
  integrales usar DB de test/snapshot, no `tkt_mady` vivo.
- No deploy productivo sin FTP/acceso (WP-61).
- Registrar cada falla en `docs/fallas.md`; máximo 3 intentos por WP.

---

## 11. Oleada 9 — Ajustes v4 (dashboard, carga rápida, apariencia y bugs)

**Fecha:** 2026-11-28. **Estado:** planificada; requiere ejecución del
orquestador. **Documentos:** `docs/paletas.md` (tokens exactos) y
`docs/design-brief.md` § 2.4.

### 11.1 Decisiones y alcance

| Tema | Decisión |
|---|---|
| Dashboard · encabezado | Eliminar el `<h1>Pulso de la operación</h1>` y el subtítulo “Lo que pasó…”. No reemplazarlos por otro hero. |
| Dashboard · barra | Dejar el chip “Últimos xx días” arriba, con **Personalizar** al lado. Eliminar la barra de período del pie. |
| Dashboard · actividad | “Movimientos recientes” scrollea por dentro y su altura coincide con “Top clientes” y “Top categorías” en desktop. |
| Carga rápida | Quitar el espacio extra después de elegir cliente y hacer que la pantalla entre sin scroll en 1280×800 y 1440×900. |
| Apariencia | Nueva sección admin en Configuración con 4 paletas: **Verde** (actual), **Azul**, **Sepia**, **Mady**. |
| Persistencia | Global en DB (`config_apariencia`), aplicada en servidor con `data-palette`. El tema claro/oscuro sigue por navegador. |
| Mady | Origen `desa/diyorio`: dark fiel (negro/violeta/naranja/cian) + variante clara derivada con AA. |
| Navegación | Corregir el bloqueo por lock de sesión PHP: liberar sesión antes de Groq/cierre automático y en respuestas JSON; `no-store`. |
| IA primer clic | Corregir la carrera de estado/picker y blindar el primer clic; no tapar con reintentos. |
| Tests | Suite integral pausada por datos reales; tests puntuales + HTTP + QA visual sobre DB de test/snapshot. |
| Deploy | Solo documentación y bundle; WP-61 sigue pendiente de FTP/acceso. |

### 11.2 Interpretaciones explícitas

- “Mantener el cartel ‘Últimos xx días’ arriba” = conservar el `period-chip`
  existente como único indicador del período visible; las fechas exactas van en
  `title`/`aria-label` y en el modal.
- “Personalizar a su lado” = misma fila, alineado a la derecha; en mobile se
  apila sin romper el chip.
- “Eliminar la barra inferior” = eliminar `<footer class="period-bar">` y sus
  estilos; el modal de filtros se conserva y se sigue abriendo desde
  `#dashFilterOpen`.
- “Scroll interno para que se adapte a la altura” = en desktop la fila de tres
  cards tiene una altura común; la lista de actividad scrollea dentro de su
  card. En mobile las cards se apilan y la lista fluye natural.
- “Todo el contenido debe entrar en una vista normal” = sin scroll de página en
  1280×800 y 1440×900, con y sin cliente seleccionado, en claro y oscuro. A
  1024×768 se acepta scroll vertical mínimo, nunca horizontal.
- “Paleta Mady tomada de diyorio” = sus tokens dark son la referencia; se agrega
  una variante clara para no forzar dark y mantener el toggle existente.
- “Navegación intermitente” y “IA al primer clic” se tratan como un mismo
  problema de concurrencia de sesión, más un refuerzo de estado en el front.
  No se agregan reintentos automáticos ni se oculta el error.

### 11.3 Work packages

| WP | Objetivo | Archivos principales | Depende |
|---|---|---|---|
| WP-90 | Dashboard v4: quitar hero y barra inferior, chip + Personalizar arriba, actividad con scroll interno | `dashboard.php`, `assets/css/pages/dashboard.css`, `assets/js/dashboard.js`, `tests/dashboard_view_test.php` | v3 |
| WP-91 | Carga rápida v4: espaciado después del cliente y ajuste a viewport | `carga_rapida.php`, `assets/css/pages/carga-rapida.css`, `assets/css/pages/client-picker.css`, `tests/carga_rapida_view_test.php` | v3 |
| WP-92 | Apariencia: tabla/seed/migración, helper, Configuración → Apariencia, tokens de 4 paletas, `data-palette` en login/header | `sql/schema.sql`, `sql/seed.sql`, `sql/migrations/2026_11_28_apariencia.sql`, `inc/apariencia.php`, `inc/config/apariencia.php`, `views/config/apariencia.php`, `views/config/_tabs.php`, `configuracion.php`, `inc/layout_header.php`, `index.php`, `assets/css/style.css`, `assets/css/pages/config-apariencia.css`, `assets/img/mark-mady.svg`, `tests/apariencia_test.php`, `tests/schema_test.php`, `tests/layout_test.php`, `tests/README.md` | v3 |
| WP-93 | Bugs de navegación e IA: liberar lock de sesión, `no-store`, timeouts, `pageshow`, sync del picker y primer clic | `inc/helpers.php`, `inc/response.php`, `api/quick_ticket.php`, `api/auth.php`, `api/get_clients.php`, `assets/js/quick-ticket.js`, `assets/js/client-picker.js`, `tests/session_release_test.php`, `tests/navigation_test.php` | v3 (independiente de 92) |
| WP-94 | QA v4: 4 paletas × 2 temas, dashboard, carga rápida, primer clic, navegación y regresión | `docs/qa-visual.md`, `docs/ui-kit.html` (selector de paletas), ajustes solo CSS de página | WP-90..93 |
| WP-95 | Deploy/docs v4: migración de apariencia, cambios de sesión, bundle y README | `docs/deploy.md`, `README.md` | WP-90..94 |

**Paralelismo:** WP-90, WP-91, WP-92 y WP-93 tienen archivos disjuntos y pueden
ejecutarse en paralelo. WP-94 y WP-95 van al final, en ese orden. Si el
orquestador prefiere serializar, el orden es 90 → 91 → 92 → 93 → 94 → 95.

### 11.4 Gates

- **Gate 21:** Dashboard sin hero ni barra inferior; chip + Personalizar arriba;
  actividad con scroll y altura igual a las cards vecinas.
- **Gate 22:** Carga rápida sin espacio extra y sin scroll de página en
  1280×800/1440×900.
- **Gate 23:** Apariencia persistida en DB; 4 paletas aplicadas en login, header
  y todas las pantallas; tema independiente; contraste AA.
- **Gate 24:** Navegación sin bloqueos con una request de IA en curso; primera
  pulsación de “Procesar con IA” siempre inicia el procesamiento.
- **Gate 25:** QA v4 documentado, tests puntuales verdes y sin regresiones v1–v3.
- **Gate 26:** Deploy v4 documentado; WP-61 sigue `PENDIENTE-USUARIO`.

### 11.5 Reglas

- Un solo dueño por archivo; respetar la matriz de `docs/contratos.md` § 14.7.
- No cambiar el esquema fuera de `config_apariencia`; no tocar tickets ni
  catálogos en la migración.
- La apariencia se resuelve en servidor y se escapa; nunca se confía en el valor
  de DB o del POST.
- No usar localStorage/cookie para la paleta; el tema sí sigue como en v3.
- No agregar frameworks, CDN, dependencias ni paletas fuera de las cuatro.
- No correr la suite integral sobre `tkt_mady` vivo; usar DB de test/snapshot.
- Registrar cada falla en `docs/fallas.md`; máximo 3 intentos por WP.
- No deploy productivo sin FTP/acceso del usuario (WP-61).

---

## 12. Ajuste v4.1 — Cancelado como borrado lógico (WP-96)

**Fecha:** 2026-11-28. **Estado:** ejecutada en local (WP-96, commit `0efe774`).
**Contrato:** `docs/contratos.md` § 15.

### 12.1 Decisión

- `Cancelado` es **borrado lógico**, no un estado operativo.
- No se cuenta ni se muestra en Dashboard, export, KPIs, gráficos, históricos
  ni actividad reciente.
- **No hay pestaña “Cancelados”.** El admin lo ve únicamente en la tabla de
  **Tickets → Todos**, al final del listado, con una nota informativa y modal
  read-only. El viewer no lo ve en ningún lado.
- El registro se conserva en la DB y sigue disponible para auditoría/admin.

### 12.2 WP-96

| WP | Objetivo | Archivos principales | Depende |
|---|---|---|---|
| WP-96 | Excluir Cancelado de conteos/listados/export; mostrarlo solo al admin en Tickets → Todos | `inc/ticket_filters.php`, `tickets.php`, `views/partials/dashboard-filters.php`, `inc/dashboard_queries.php`, `api/ticket_detail.php`, tests | v4 |

### 12.3 Reglas

- `ticket_filters_where()` excluye `e.nombre <> 'Cancelado'` por defecto.
- Solo `Tickets → Todos` con rol admin agrega `incluir_cancelados=true` al
  filtro; ningún otro tab, dashboard o export lo hace.
- Export y API de detalle para viewer siguen excluyendo/bloqueando.
- No se borra ni se modifica ningún ticket Cancelado existente.
- Gate 27: dashboard/export sin Cancelado; admin lo ve en Todos; viewer no.
