# Producción — datos confirmados

**Última actualización:** 2026-11-28.
**Objetivo:** dejar en un solo lugar los datos de hosting, FTP y repositorio que
entrega el usuario, **sin credenciales ni secretos**.

> **Redacción de seguridad (2026-11-29):** este documento se versiona en un
> repositorio público. Los identificadores reales del hosting (usuario/base de
> datos, docroot, host y usuario FTP, IP) se reemplazaron por marcadores
> `<...>`. Los valores reales se guardan **solo** en un archivo local ignorado
> por Git (`docs/produccion.local.md`) o en el gestor de contraseñas.
>
> La contraseña FTP, la contraseña de la base y la API key de Groq **no se
> guardan en el repositorio**. La key de Groq vive en la tabla `config_ia` y se
> carga desde Configuración → IA. La contraseña FTP se usa solo desde la
> máquina local en un archivo temporal con permisos 600.

---

## 1. Hosting

| Dato | Valor confirmado |
|---|---|
| Panel | cPanel / `cpsrvd <version_cpanel>` |
| PHP | **8.2.x en el subdominio** (cPanel mostraba 8.4.x; es por-directorio) |
| Extensiones PHP | `pdo_mysql`, `curl`, `mbstring`, `zip`, `json`, `session` verificadas en el subdominio |
| Base de datos | **MariaDB 11.x** |
| Protocolo | 10 |
| Conexión | `localhost` vía **UNIX socket** (no TCP externo) |
| Charset | `utf8mb4` |
| Usuario DB | **`<db_user>@localhost`** |
| Nombre de base | **`<db_name>`** |
| Contraseña DB | cargada en `inc/config.local.php`; **no está en el repo** |
| API de feriados | `https://api.argentinadatos.com/v1/feriados/{año}`; cache mensual en `storage/cache/feriados-{año}.json`; si falla, se sigue solo con fines de semana |
| URL canónica | **`https://tkt.diyorio.com.ar`** (DNS y AutoSSL activos) |
| Docroot | **`<docroot>`** (confirmado por el `error_log` del hosting y por la raíz FTP) |
| Acceso alternativo | `https://diyorio.com.ar/tkt/` — misma app, pero los redirects absolutos apuntan al dominio canónico |
| Estado del código | **v4.1 subida por FTP el 2026-11-28 (94 archivos)**; base importada y smoke OK |

La app requiere PHP 8.1+; el subdominio corre 8.2.x y tiene todas las
extensiones necesarias. `mysqli` no alcanza para la app (usa PDO), pero confirma
que el motor MySQL está disponible.

---

## 2. FTP / FTPS

| Dato | Valor |
|---|---|
| Host | `<ftp_host>` |
| Puerto | `21` |
| Modo | FTPS explícito (AUTH TLS) |
| Usuario | **`<ftp_user>`** (cuenta nueva; la anterior `<ftp_user_old>` fue rechazada con 530) |
| Contraseña | solo local; **no versionar** |
| Raíz visible | **`<docroot>`** (docroot de la app) |
| Estado | v4.1 subida (94 archivos); raíz con `index.php`, `api/`, `assets/`, `cron/`, `inc/`, `sql/`, `storage/`, `views/` |

Observaciones:

- El certificado del servidor FTPS **no valida para `<ftp_host>` ni para
  `diyorio.com.ar`**. Para la carga inicial se usa TLS con verificación
  desactivada; conviene corregir el certificado en cPanel antes del próximo
  deploy.
- `https://tkt.diyorio.com.ar` resuelve (A `<server_ip>`), tiene certificado
  Let's Encrypt válido (incluye `www.tkt`) y responde **HTTP 200**. El
  `error_log` ya no registra fatales desde que se creó `inc/config.local.php`.
- `https://diyorio.com.ar/tkt/` también responde 200, pero los redirects
  absolutos (`/dashboard.php`) apuntan al dominio canónico: usar el subdominio.
- Las rutas `inc/`, `sql/`, `cron/`, `storage/` y `.htaccess` no se sirven
  directamente: el hosting responde `302` a `http://0.0.0.0` (regla del
  servidor). Es un comportamiento raro del hosting, pero no expone los archivos.
  No se pudo verificar un 403 propio porque la regla superior intercepta.
- No subir `inc/config.local.php`, `.env`, `storage/*.sql` ni backups por FTP
  abierto. `inc/config.local.php` debe crearse en el servidor y quedar protegido.

---

## 3. Repositorio

| Dato | Valor |
|---|---|
| Repo | `https://github.com/Marcosdiyorio/tkt_mady` |
| Remoto SSH | `git@github.com:Marcosdiyorio/tkt_mady.git` |
| Rama de publicación | `main` |
| Estado inicial | repositorio vacío; se publica el historial local |

El acceso por SSH ya está configurado en la máquina local
(`ssh -T git@github.com` autentica como `Marcosdiyorio`).

---

## 4. Cargas realizadas

### v3 (2026-11-28)

- **Origen:** bundle v3 de WP-86.
- **Destino:** raíz FTP = `<docroot>`.
- **Archivos:** 90 (incluye `assets/fonts/*.woff2`, `assets/img/mark.svg`,
  `api/`, `cron/`, `inc/`, `sql/`, `storage/`, `views/`, `.htaccess`).
- **Verificación:** comparación byte a byte de `.htaccess`, `dashboard.php`,
  `index.php`, `assets/css/style.css`, `inc/layout_header.php` y `tickets.php`
  contra el bundle local: **OK**.
- **`storage/`:** `cache/`, `logs/` y `tmp/` creados; `.htaccess` de denegación
  presente.
- **No subido:** `inc/config.local.php`, `.env`, SQL de importación, backups,
  `docs/`, `tests/`, `docker/`, `.git/`.
- **Estado HTTP:** quedó en **500** hasta crear `inc/config.local.php`.

### v4.1 (2026-11-28, misma fecha)

- **Origen:** bundle v4 (WP-95 + WP-96).
- **Destino:** raíz FTP = `<docroot>`.
- **Archivos:** **94** subidos con FTPS explícito; incluye `inc/config.local.php`.
- **Verificación:** MD5 de `dashboard.php`, `tickets.php`,
  `assets/css/style.css` e `inc/config.local.php` contra el bundle local:
  **idénticos**.
- **Base:** `install_prod.sql` (schema + seed + 752 tickets) importado con un
  importador temporal (790 sentencias), borrado después. Resultado inicial:
  **752 tickets (749 Cerrado / 3 Pendiente), 2 usuarios, 7 estados, 27
  clientes, 1 fila de apariencia, contador 755**.
- **Sincronización con local:** se subieron T0753–T0755 con sus 3 comentarios,
  17 filas de historial y el proveedor `Proveedor 14` (id 14, no existía en
  producción). Los 3 pendientes históricos T0750–T0752 se resolvieron con el
  workflow y luego se corrigió su `fecha_resolucion` a **creación + 2 días
  hábiles** (2026-11-18, 2026-11-19 y 2026-11-25; el 23/11 fue feriado) con
  historial de auditoría;
  `fecha_cierre_programado` quedó en 2026-12-02. Estado final: **755 tickets**
  = 749 Cerrado + 5 Resuelto + 1 En curso (T0754, tal como está en local).
- **KPI Tiempo de resolución:** ahora se calcula en **días hábiles** (sin
  sábados, domingos ni feriados) tanto en `dashboard_period_stats()` como en
  `dashboard_stats()`. Los feriados se consultan a ArgentinaDatos y se cachean
  una vez por mes en `storage/cache/feriados-{año}.json`. Con los 5 resueltos
  del período: **mediana 2,0 días / media 1,8 días**.
- **Estadísticas:** el promedio de creados se expresa por **día hábil** y la
  antigüedad del ticket abierto más viejo también usa días hábiles.
- **Smoke:** login `admin` (admin) y `viewer` (viewer) OK; dashboard 200; viewer
  403 en Configuración y Carga completa; API de detalle 200 con sesión y 401 sin
  sesión; export XLSX 93 KB; sin errores nuevos en `error_log`.
- **Seguridad:** `inc/`, `sql/`, `tests/`, `storage/`, `docs/`, `cron/`, `.env`,
  `.git/` y `error_log` responden 302 a `http://0.0.0.0` (regla del hosting, no
  exponen archivos). `tickets_final.csv` no está en el docroot.

### v4.2 (cierre, 2026-11-28)

- **Estado final de producción:** **758 tickets** = 749 Cerrado + 7 Resuelto +
  2 Cancelado; **0 abiertos**; contador y último ID **T0758**.
- **Clientes inactivos:** `Cliente A` (id 17, 5 tickets) y `Cliente B`
  (id 7, 22 tickets). Los tickets se conservan y muestran el cliente; no
  aparecen para cargas nuevas, pero se pueden editar sin cambiar el cliente y
  filtrar como “(inactivo)”.
- **IA de comentarios:** `reasoning_effort=low`, texto plano y `max_tokens`
  dinámico; corregido y verificado con comentarios reales de producción.
- **Feriados:** API ArgentinaDatos con cache mensual; KPI de resolución y
  antigüedad en días hábiles.
- **Desplegables:** sin `transition` en `<select>` (workaround Chromium/Edge);
  assets con `?v=<mtime>` para invalidar caché.
- **No indexación:** `robots.txt`, `X-Robots-Tag` y `<meta name="robots">`.
- **Archivos desplegados en el cierre:** `inc/groq.php`, `inc/feriados.php`,
  `inc/tickets.php`, `inc/catalogos.php`, `api/ticket_detail.php`,
  `tickets.php`, `dashboard.php`, `assets/css/style.css`,
  `assets/css/pages/ticket-modal.css`, `assets/js/ticket-modal.js`,
  `inc/helpers.php`, `inc/layout_header.php`, `inc/layout_footer.php`,
  `index.php`, `.htaccess` y `robots.txt`.


---

## 5. Pendientes para que producción quede operativa

1. ~~Confirmar nombre y contraseña de la base~~ — **hecho**:
   `<db_name>` / `<db_user>`.
2. ~~Crear `inc/config.local.php`~~ — **hecho** (`production`, `debug=false`,
   URL canónica).
3. ~~Confirmar docroot y acceso FTP~~ — **hecho**; cuenta nueva `<ftp_user>`.
4. ~~DNS y AutoSSL de `tkt.diyorio.com.ar`~~ — **hecho** (A `<server_ip>`,
   Let's Encrypt válido).
5. ~~Importar schema + seed + tickets~~ — **hecho** (752 históricos + sync
   local T0753–T0755 = 755; las pruebas posteriores del usuario agregaron
   T0756–T0758 → **758**).
6. ~~Cargar la API key de Groq~~ — **hecho**; la IA de sugerencias y la
   corrección de comentarios funcionan en producción.
7. **Backups** en cPanel (pendiente). El cierre automático **no usa cron**:
   corre con el fallback al login (`ticket_auto_close_if_needed()`), una vez
   por día.
8. ~~Smoke productivo~~ — **hecho** (login, roles, dashboard, tickets, API,
   export, seguridad, IA real y feriados).
9. **Cambiar las claves de fábrica del seed** antes de uso real (sin publicar
   los valores en el repo).
10. **Rotar** la contraseña de la base y la del FTP.
