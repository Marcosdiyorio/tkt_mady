# Producción — datos confirmados

**Última actualización:** 2026-11-28.
**Objetivo:** dejar en un solo lugar los datos de hosting, FTP y repositorio que
entrega el usuario, **sin credenciales ni secretos**.

> La contraseña FTP, la contraseña de la base y la API key de Groq **no se
> guardan en el repositorio**. La key de Groq vive en la tabla `config_ia` y se
> carga desde Configuración → IA. La contraseña FTP se usa solo desde la
> máquina local en un archivo temporal con permisos 600.

---

## 1. Hosting

| Dato | Valor confirmado |
|---|---|
| Panel | cPanel / `cpsrvd <version_cpanel>` |
| PHP | **8.4.x** |
| Extensiones PHP | `mysqli`, `curl`, `mbstring` (además de las estándar) |
| Base de datos | **MariaDB 11.x-MariaDB** |
| Protocolo | 10 |
| Conexión | `localhost` vía **UNIX socket** (no TCP externo) |
| Charset | `utf8mb4` |
| Usuario DB | `<account>@localhost` |
| Nombre de base | **a confirmar** en cPanel → MySQL Databases |
| Contraseña DB | **a confirmar**; no está en el repo |
| URL canónica | **`https://tkt.diyorio.com.ar`** |
| Docroot | **`/home/<account>/public_html/tkt`** (confirmado por el `error_log` del hosting y por la raíz FTP) |
| Acceso alternativo | `https://diyorio.com.ar/tkt/` — funciona hoy contra el mismo docroot |
| Estado del código | v3 subida por FTP el 2026-11-28 (90 archivos); `assets/fonts`, `mark.svg`, `api/`, `cron/`, `sql/`, `storage/` presentes |

La app requiere PHP 8.1+; producción tiene 8.4.x. `pdo_mysql`, `zip`, `json` y
`session` deben confirmarse en cPanel → Select PHP Version; `mysqli` no alcanza
para la app (usa PDO), pero confirma que el motor MySQL está disponible.

---

## 2. FTP / FTPS

| Dato | Valor |
|---|---|
| Host | `<ftp_host>` |
| Puerto | `21` |
| Modo | FTPS explícito (AUTH TLS) |
| Usuario | `<ftp_user_old>` |
| Contraseña | solo local; **no versionar** |
| Raíz visible | **`/home/<account>/public_html/tkt`** (docroot de la app) |
| Estado | v3 subida; raíz con `index.php`, `api/`, `assets/`, `cron/`, `inc/`, `sql/`, `storage/`, `views/` |

Observaciones:

- El certificado del servidor FTPS **no valida para `<ftp_host>` ni para
  `diyorio.com.ar`**. Para la carga inicial se usa TLS con verificación
  desactivada; conviene corregir el certificado en cPanel antes del próximo
  deploy.
- La app responde en `https://diyorio.com.ar/tkt/` (y responderá en `https://tkt.diyorio.com.ar` cuando exista el DNS) con **HTTP 500** porque falta
  `inc/config.local.php`; el `error_log` confirma
  `No se encontró el archivo de configuración de tkt Mady`.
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

## 4. Carga realizada (v3)

- **Fecha:** 2026-11-28.
- **Origen:** `/tmp/opencode/tkt-mady-v3-app.zip` (bundle v3 de WP-86).
- **Destino:** raíz FTP = `/home/<account>/public_html/tkt`.
- **Archivos:** 90 (incluye `assets/fonts/*.woff2`, `assets/img/mark.svg`,
  `api/`, `cron/`, `inc/`, `sql/`, `storage/`, `views/`, `.htaccess`).
- **Verificación:** comparación byte a byte de `.htaccess`, `dashboard.php`,
  `index.php`, `assets/css/style.css`, `inc/layout_header.php` y `tickets.php`
  contra el bundle local: **OK**.
- **`storage/`:** `cache/`, `logs/` y `tmp/` creados; `.htaccess` de denegación
  presente.
- **No subido:** `inc/config.local.php`, `.env`, SQL de importación, backups,
  `docs/`, `tests/`, `docker/`, `.git/`.
- **Estado HTTP:** `https://diyorio.com.ar/tkt/` → **500** por falta de
  `inc/config.local.php`; los assets estáticos responden 200.
- **v4 + v4.1:** bundle `/tmp/opencode/tkt-mady-v4-app.zip` (348K) generado y
  verificado en local; **no se subió a producción**. Requiere
  `sql/migrations/2026_11_28_apariencia.sql` en bases existentes y el mismo
  `inc/config.local.php` pendiente.

---

## 5. Pendientes para que producción quede operativa

1. Confirmar **nombre y contraseña** de la base en cPanel.
2. Crear `inc/config.local.php` en el docroot con `env=production`,
   `debug=false`, `url=https://tkt.diyorio.com.ar` y los datos de DB.
3. Confirmar el **docroot** del subdominio y que el FTP llegue ahí.
4. Crear el registro DNS de `tkt.diyorio.com.ar` (A `<server_ip>` o CNAME a `diyorio.com.ar`) y su AutoSSL; el docroot ya es `public_html/tkt`.
5. Importar `schema.sql` → `seed.sql` → `tickets_import.sql` (instalación
   fresca) o aplicar las migraciones v2/v3/v4 si la base ya existe.
6. Cargar la API key de Groq desde Configuración → IA.
7. Configurar el cron de cierre automático (00:05) y los backups.
8. Smoke productivo de `docs/deploy.md` § 11.
