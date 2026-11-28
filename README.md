# tkt Mady

Gestor de tickets de soporte en PHP 8 + MariaDB/MySQL, sin frameworks. Reemplaza el manejo actual en CSV.

- **Producto:** tkt Mady
- **Producción prevista:** https://tkt.diyorio.com.ar
- **Roles:** `admin` (admin) y `viewer` (viewer)
- **Pantallas:** Dashboard, Tickets (ABM), Carga rápida (IA), Carga completa (admin), Configuración (admin)
- **IA:** Groq, configurada exclusivamente desde Configuración y guardada en la base
- **Export:** Excel `.xlsx` (con fallback CSV UTF-8 BOM)
- **Datos:** 752 tickets históricos + altas locales. Al cierre de la migración: 755 tickets, 749 Cerrado; luego evoluciona con el uso. Histórico de deploy: 752 tickets, 749 Cerrado, 3 Pendiente.
- **Cierre automático:** Resuelto → Cerrado a las 00:00 del tercer día hábil (lun-vie).

## Estado

- **WP-00 a WP-76 completados** en local (incluye Tickets/ABM y cierre automático v2).
- **WP-61 (smoke productivo) pendiente** de FTP/acceso a cPanel.
- Suite integral: **23 suites, 0 fallas** (`23 suites, 0 fail`).
- QA visual: 68 mediciones, sin overflow horizontal.
- Seguridad: sin hallazgos críticos/altos abiertos (`docs/security-review.md`).

## Funcionalidad

- Login con sesiones PHP, roles admin/viewer, CSRF, throttle 5/15 min.
- Dashboard con filtros, KPIs, gráficos CSS y CTA a Tickets. Sin tabla de tickets.
- **Tickets:** lista priorizada (abiertos → Resuelto → Cerrado → Cancelado),
  filtros/búsqueda, export y modal ABM.
- **Modal ABM:** edición admin, comentarios, resolver con comentario obligatorio,
  cierre manual, reapertura con comentario y cancelación lógica.
- **Cierre automático:** cron diario + fallback al login, tercer día hábil.
- Carga rápida: cliente, texto libre, Groq server-side, revisión editable y guardado.
- Carga completa admin: alta de tickets en estados abiertos.
- Configuración: IA (key/modelo/prompt/temperatura + consulta de modelos), catálogos ABM
  (estados con orden/bloqueo), usuarios y panel Sistema.
- Importador de `tickets_final.csv` con `--dry-run`, import real y `--emit-sql`
  (`--resueltos-a-cerrados` para el histórico).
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

## Usuarios iniciales

| Usuario | Rol | Password inicial |
|---|---|---|
| `admin` | admin | `admin123` |
| `viewer` | viewer | `viewer123` |

**Cambiar ambas contraseñas después del despliegue.**

## Tests

```bash
docker compose exec -T web bash tests/run_all.sh
```

Incluye lint de toda la app, schema, core, layout, login, client picker, tickets,
filtros, workflow, acciones del modal, cron, Groq fake, XLSX, import, export,
migración, health y smoke HTTP.

## IA / Groq

1. Entrar como admin.
2. Configuración → IA.
3. Pegar la **API key nueva** de Groq.
4. “Actualizar modelos”, elegir modelo y “Probar conexión”.
5. La key se guarda en `config_ia`, nunca se muestra completa ni se envía al frontend.

**Acción pendiente:** revocar la API key histórica que estaba en el mockup y generar
una nueva.

## Deploy

Ver `docs/deploy.md` (cPanel + FTP + phpMyAdmin, sin asumir SSH).

Resumen:
1. Generar `storage/tickets_import.sql` con `--emit-sql --resueltos-a-cerrados`.
2. Subir la app (sin `inferencia de datos/`, CSV, docs, tests, docker, `.env`).
3. Crear `inc/config.local.php` con producción (`debug=false`).
4. Importar `schema.sql` → `seed.sql` → `tickets_import.sql`.
5. Cambiar contraseñas, cargar key de Groq, activar HTTPS y backup.
6. Programar el cron de cierre automático (00:05) y probar el fallback al login.
7. Ejecutar el smoke de `docs/deploy.md` (incluye Tickets, modal y cron).

## Estructura

- `api/` endpoints JSON.
- `inc/` lógica, auth, tickets, Groq, XLSX, layout.
- `assets/` CSS/JS vanilla.
- `sql/` schema, seed e importador.
- `tests/` suite integral.
- `docs/` plan, contratos, estado, fallas, seguridad, QA y deploy.
- `inferencia de datos/` y `tickets_final.csv` son locales; no se versionan ni se despliegan.

## Documentación

- `docs/plan.md` — plan por oleadas y work packages.
- `docs/contratos.md` — contratos técnicos.
- `docs/estado.md` — avance, commits y pendientes.
- `docs/fallas.md` — registro de fallas (todas documentadas).
- `docs/security-review.md` — revisión de seguridad.
- `docs/qa-visual.md` — QA responsive.
- `docs/deploy.md` — despliegue cPanel/FTP.
