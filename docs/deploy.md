# Deploy — tkt Mady v4 en cPanel / FTP (sin SSH)

**Destino:** `https://tkt.diyorio.com.ar` (docroot `<docroot>`, se confirma en cPanel → Subdomains). Mientras el DNS del subdominio no resuelva, la misma app responde en `https://diyorio.com.ar/tkt/`.
**Método:** cPanel estándar + File Manager o FTP + phpMyAdmin. **No se asume SSH.**
**Versión:** v4 + v4.1 — Dashboard y Carga rápida afinados, apariencia global con
cuatro paletas, corrección del lock de sesión / primer clic de IA y **Cancelado
como borrado lógico** (2026-11-28).
Contrato: `docs/contratos.md` § 14; plan: `docs/plan.md` § 11. Fuentes de verdad
de la apariencia: `docs/paletas.md` (tokens y contraste AA) y
`docs/design-brief.md` § 2.4.
Incluye además el rediseño v3 (`docs/contratos.md` § 13, `docs/design-brief.md`)
y el workflow v2 (Tickets/ABM y cierre automático, `docs/contratos.md` § 12).
Este documento **conserva el procedimiento v2/v3** y agrega las diferencias v4.

**Datos confirmados del hosting:** PHP **8.2.x**, MariaDB **11.x**,
`utf8mb4`, conexión `localhost` por UNIX socket, usuario DB
`<db_user>@localhost`, cPanel `cpsrvd <version_cpanel>`, FTP/FTPS
`<ftp_host>:21` usuario `<ftp_user>`, repo
`https://github.com/Marcosdiyorio/tkt_mady`. Los identificadores reales del
hosting viven **solo** en un archivo local ignorado por Git
(`docs/produccion.local.md`). El nombre/contraseña de la base y el docroot del
subdominio ya están **confirmados** en ese documento local.

**Resultado esperado (producción, instalación fresca):** **752 tickets · 749
Cerrado · 3 Pendiente · 0 Resuelto**, contador `752` y próximo ID `T0753` · dos
usuarios (admin/viewer) · Groq configurado desde la propia app · **cierre
automático por fallback al login** (sin cron; cron a las 00:05 opcional) · fuentes locales y paleta
v3 aplicada · apariencia v4 global en `config_apariencia` (Verde por defecto,
`data-palette` en login y header) · headers `no-store` y sesión liberada antes
de Groq/cierre automático · copias de seguridad programadas.

> En local (Docker) hay **755 tickets** con cambios manuales del usuario
> (`T0750`/`T0751`/`T0753` Resuelto, `T0752` Cancelado, `T0754` En curso).
> **Esos tickets no se despliegan.** La base de producción debe quedar con los
> números históricos del párrafo anterior.

> Las rutas `/var/www/html/...` son **del contenedor Docker local**. Las rutas
> `public_html/...` y `~/...` son **ejemplos de cPanel**: la ruta real del
> docroot se toma de cPanel → **Subdomains** y se confirma antes de subir nada.
> Este documento **no contiene credenciales reales ni secretos**: los valores
> entre `<...>` se completan con los datos que entrega cPanel. La API key de
> Groq nunca se pega aquí: vive en la tabla `config_ia` y se carga desde la app.

---

## 0. Orden del procedimiento

| # | Paso | Dónde |
|---|---|---|
| 1 | Verificar requisitos del hosting (PHP 8.1+, extensiones, sin CDN) | cPanel → Select PHP Version |
| 2 | Generar el bundle v4 `/tmp/opencode/tkt-mady-v4-app.zip` | máquina con el checkout |
| 3 | Generar `storage/tickets_import.sql` con `--resueltos-a-cerrados` | Docker local |
| 4 | Crear base + usuario y confirmar docroot | cPanel |
| 5 | Subir ZIP, extraer y fijar permisos (incluye `assets/fonts/` y `mark-mady.svg`) | File Manager / FTP |
| 6 | Crear `inc/config.local.php` (URL HTTPS, `production`, `debug=false`) | File Manager / FTP |
| 7 | Importar `schema.sql` → `seed.sql` → `tickets_import.sql` | phpMyAdmin |
| 7b | *(Solo bases existentes)* Migrar v1→v2/v3 según corresponda y aplicar la migración de apariencia v4 | phpMyAdmin + CLI local |
| 8 | Primer acceso, cambiar contraseñas, cargar Groq y elegir apariencia (por engranaje) | navegador |
| 9 | HTTPS, `.htaccess` (incluye `cron/`), PHP, fuentes locales y `no-store` | cPanel |
| 9b | Cierre automático: no se usa cron; fallback al login (opcional: cron 00:05) | navegador / cPanel |
| 10 | Programar backups y probar rollback | cPanel |
| 11 | Smoke productivo v4 (dashboard, carga rápida, apariencia, Tickets, export, cierre por login) | navegador (mobile incluido) |
| 12 | Seguridad: borrar SQL temporal y revisar qué no se subió | cPanel / FTP |
| 13 | Checklist final imprimible | § 15 |

No ejecutar el paso 7 antes del 4: el SQL se importa sobre la base ya creada.
El paso 7b **no se aplica** a una instalación fresca: `schema.sql` v4 ya crea
`config_apariencia`, `seed.sql` ya trae `(1,'verde')` y los colores v3, y el flag
del paso 3 deja los 749 históricos en **Cerrado**.

---

## 1. Requisitos del hosting

Confirmar en cPanel → **Select PHP Version** (o el panel de PHP del proveedor):

| Requisito | Valor / comprobación |
|---|---|
| PHP | **8.1 o superior** (desarrollo 8.3.x; subdominio **8.2.x**) |
| Base de datos | MariaDB o MySQL actual, con `utf8mb4` / `utf8mb4_unicode_ci` (producción **MariaDB 11.x**, localhost por socket) |
| Extensión `pdo_mysql` | obligatoria: conexión a la base (producción muestra `mysqli`; confirmar `pdo_mysql` en Select PHP Version) |
| Extensión `curl` | obligatoria: consultas a la API de Groq |
| Extensión `mbstring` | obligatoria: acentos y normalización del importador |
| Extensión `zip` | necesaria para el export `.xlsx`. **Si falta, cae a CSV UTF-8 con BOM y `;`** (la app lo detecta sola; se ve en Configuración → Sistema) |
| `session`, `json` | incluidas por defecto en PHP 8.1+; verificar de todas formas |
| `storage/` | escribible por el usuario con el que corre PHP (en cPanel, el usuario del account): **775** para carpetas, archivos 644 |
| API de feriados | salida HTTPS a `https://api.argentinadatos.com/v1/feriados/{año}`; cache mensual en `storage/cache/feriados-{año}.json` (si falla, sigue solo con fines de semana) |
| Zona horaria | `America/Argentina/Buenos_Aires` (la aplica `inc/config.php`; puede fijarse también en el PHP del hosting) |
| Sin CDN | salvo las APIs de Groq y feriados, la app **no descarga** fuentes, CSS, JS ni iconos en runtime: todo va en el bundle (`assets/fonts/`, `assets/css/`, `assets/js/`, `assets/img/mark.svg` y `assets/img/mark-mady.svg`). No hace falta abrir URLs externas para la tipografía v3 ni las cuatro paletas v4 |

La pantalla **Configuración → Sistema** (se accede por el **engranaje** del
header, solo admin) muestra versión de PHP, MariaDB, extensiones, estado de
`storage/`, formato de export, zona horaria y entorno. Usarla como primera
verificación después del paso 8.

---

## 2. Bundle v4: ZIP solo con la app

Ejecutar desde la raíz del checkout. Es solo empaquetado: **no se usa PHP ni
MySQL del host**. El nombre de destino es `/tmp/opencode/tkt-mady-v4-app.zip`;
se sobreescribe si ya existe. Si `zip` no está en ese equipo, ejecutar el mismo
comando dentro del contenedor (`docker compose exec -T web ...`) sin instalar
paquetes. **Este WP solo genera y verifica el bundle: no lo sube a producción**
(WP-61 lo coordina el orquestador con el usuario; no se usa FTP acá).

```bash
rm -f /tmp/opencode/tkt-mady-v4-app.zip

zip -q -r /tmp/opencode/tkt-mady-v4-app.zip . \
  -x 'inferencia de datos/*' 'tickets_final.csv' \
     'docs/*' 'tests/*' 'docker/*' 'docker-compose.yml' \
     '.env' '.env.example' '.git/*' '.opencode/*' \
     'storage/*.sql' 'storage/backups/*' \
     'storage/logs/*' 'storage/cache/*' 'storage/tmp/*' \
     'storage/login_throttle.json' 'storage/auto_close.lock' \
     'inc/config.local.php' 'inc/config.example.php' \
     '*.md' 'tkt-mady-v4-app.zip'
```

Qué se excluye y por qué:

- `inferencia de datos/` y `tickets_final.csv`: datos de trabajo locales. **No se despliegan.**
- `docs/`, `tests/`, `docker/`, `docker-compose.yml`: kit de orquestación y entorno local. `.htaccess` ya los deniega por HTTP; tampoco van en el paquete.
- `.env`, `.env.example`, `inc/config.local.php`, `inc/config.example.php`: configuración local/ejemplos. La configuración de producción se crea en el servidor con el contenido del paso 6.
- `.git/`, `.opencode/`, `*.md`: metadatos y documentación (incluye `AGENTS.md` y `README.md`).
- `storage/*.sql`, `storage/backups/*`, `storage/logs/*`, `storage/cache/*`, `storage/tmp/*`, `storage/login_throttle.json`, `storage/auto_close.lock`: artefactos generados localmente. `storage/` debe llegar **vacío** (solo su `.htaccess`); las subcarpetas se crean en el servidor en el paso 5.
- `tkt-mady-v4-app.zip`: evita que una corrida anterior se incluya a sí misma.

### Verificación del bundle

```bash
unzip -t /tmp/opencode/tkt-mady-v4-app.zip | tail -n 2

# Rutas v4 que DEBEN aparecer
unzip -l /tmp/opencode/tkt-mady-v4-app.zip | \
  grep -E 'apariencia|mark-mady|mark.svg|dashboard.php|carga_rapida.php|configuracion.php|assets/fonts|2026_11_28_apariencia'

# Ninguno de estos artefactos debe aparecer
unzip -l /tmp/opencode/tkt-mady-v4-app.zip | \
  grep -Ei 'inferencia|tickets_final\.csv|docs/|tests/|docker/|\.env|\.git/|\.opencode/|storage/(logs|cache|tmp|backups)/|\.md$' \
  && echo 'ERROR: artefacto excluido' || echo 'OK: sin artefactos excluidos'

du -h /tmp/opencode/tkt-mady-v4-app.zip
```

Deben aparecer, **además del contenido v2/v3** (`dashboard.php`, `tickets.php`,
`cron/auto_close_tickets.php`, `assets/fonts/*.woff2` y los tres `OFL-*.txt`,
`assets/img/mark.svg`, `assets/css/fonts.css`, `assets/css/style.css`,
`assets/css/pages/ticket-modal.css`, `sql/migrations/2026_11_28_ui_colors.sql`
y las migraciones v2 `2026_11_28_tickets_abm.sql` y
`2026_11_28_resueltos_a_cerrados.php`), las rutas nuevas de v4:

- `inc/apariencia.php` (helper, whitelist y cache por request).
- `inc/config/apariencia.php` (acción POST del tab).
- `views/config/apariencia.php` (selector de cuatro paletas).
- `assets/css/pages/config-apariencia.css` (tarjetas radio del selector).
- `assets/img/mark-mady.svg` (marca alternativa de la paleta Mady).
- `sql/migrations/2026_11_28_apariencia.sql` (base v3/v2/v1 existente).

También deben estar en la raíz `index.php`, `carga_rapida.php`,
`carga_completa.php`, `configuracion.php`, `export.php`, `logout.php`, `api/`,
`inc/`, `views/`, `sql/`, `storage/` y `.htaccess`. `sql/` se incluye porque
contiene `schema.sql` y `seed.sql`, que se importan en el paso 7; el `.htaccess`
de la app ya devuelve 403 para `/sql/` **y para `/cron/`** (el cron se ejecuta
por CLI, nunca por HTTP). Si se prefiere un docroot aún más limpio, se puede
borrar `sql/` del servidor después de importar.

**Fuentes v3/v4 (sin CDN):** `Bricolage Grotesque` 600/700 (display),
`IBM Plex Sans` 400/500/600 (UI) e `IBM Plex Mono` 400/500 (datos), todos en
`assets/fonts/*.woff2` con sus licencias OFL en `assets/fonts/OFL-*.txt`.
`assets/css/fonts.css` los referencia con rutas relativas (`../fonts/...`).
Si falta algún `.woff2` o algún `OFL-*.txt`, la app cae al fallback del sistema
pero **no está completo el release**: no subir hasta corregirlo. No reemplazar
por `@import` ni por enlaces a Google Fonts u otro CDN. Las cuatro paletas v4
solo redefinen tokens (`docs/paletas.md`): no agregan fuentes ni librerías.

---

## 3. Generar `storage/tickets_import.sql` (histórico v3)

El importador es **solo CLI** (por web responde 404). Necesita la base local de
Docker con `schema.sql` y `seed.sql` ya importados para resolver los IDs de
catálogo y el usuario `admin`. El flag **`--resueltos-a-cerrados`** es
obligatorio: mapea el `Resuelto` del CSV a **Cerrado**, calcula `fecha_cierre`
como el tercer día hábil posterior a `fecha_resolucion` y deja
`fecha_cierre_programado = NULL` (sin comentarios masivos).

```bash
# Verificación previa del entorno local
docker compose exec -T web php -l sql/import_csv.php
docker compose exec -T web php tests/health.php

# Generar el SQL de deploy (rutas absolutas dentro del contenedor)
docker compose exec -T web php sql/import_csv.php \
  --file=/var/www/html/tickets_final.csv \
  --emit-sql=/var/www/html/storage/tickets_import.sql \
  --resueltos-a-cerrados
```

Salida esperada (conteos): **752 filas leídas**, 752 tickets insertados (o
"omitidos" si la base local ya los tiene), 0 errores de fila, próximo ID
`T0753`, y la línea `SQL emitido: /var/www/html/storage/tickets_import.sql`.
Al importarse en una base vacía deja **749 Cerrado, 3 Pendiente, 0 Resuelto**.

El SQL es idempotente: trae `SET NAMES utf8mb4`, `START TRANSACTION`,
`INSERT IGNORE` para catálogos y tickets, la actualización de
`clientes.ultima_vez_usado`, `contador_tickets.ultimo = 752` y `COMMIT`.
Opcional, sin tocar la base local:

```bash
docker compose exec -T web php sql/import_csv.php \
  --file=/var/www/html/tickets_final.csv --dry-run --resueltos-a-cerrados
```

> **No subir este SQL al docroot.** Se importa por phpMyAdmin desde la máquina
> local (paso 7). El bundle lo excluye mediante `storage/*.sql`.

### 3b. Base existente: migraciones v2/v3 y apariencia v4

**Solo si la base de producción ya tenía datos.** Para una instalación fresca
se usa directamente el SQL del paso 3 y **no se hace esta migración**: `schema.sql`
ya crea `config_apariencia` y `seed.sql` inserta `(1,'verde')`. Antes de empezar,
**backup obligatorio** (phpMyAdmin → Export, o el dump del paso 10) guardado
fuera del docroot. El orden es v2 → colores v3 → apariencia v4.

1. **Si la base aún es v1** (sin Tickets/ABM): aplicar
   `sql/migrations/2026_11_28_tickets_abm.sql` (agrega `estados.orden`,
   `estados.bloquea_edicion`, `tickets.fecha_cierre_programado`,
   `tickets.fecha_cierre`, el índice `idx_tickets_cierre`, crea
   `ticket_comentarios` y actualiza los 7 estados) y migrar los datos con
   `sql/migrations/2026_11_28_resueltos_a_cerrados.php` (CLI; por web responde
   404): 749 `Resuelto` → `Cerrado`, `fecha_cierre` = tercer día hábil posterior
   a `fecha_resolucion`, `fecha_cierre_programado = NULL`, con historial por
   ticket y sin comentarios masivos. Probar primero y repetir después:

   ```bash
   docker compose exec -T web php -l sql/migrations/2026_11_28_resueltos_a_cerrados.php
   docker compose exec -T web php sql/migrations/2026_11_28_resueltos_a_cerrados.php --dry-run
   docker compose exec -T web php sql/migrations/2026_11_28_resueltos_a_cerrados.php
   docker compose exec -T web php sql/migrations/2026_11_28_resueltos_a_cerrados.php --dry-run  # debe dar 0
   ```

   En el hosting sin SSH, este paso se ejecuta en local sobre un dump de la base
   de producción y se reimporta el resultado, o se usa cPanel → Terminal con PHP
   CLI 8.1+ y la configuración real de DB. **Nunca** exponer credenciales en el
   repositorio ni en logs.

2. **Si la base ya es v2** (Tickets/ABM presente): no hace falta el punto 1.
   Aplicar únicamente la migración de colores v3
   **`sql/migrations/2026_11_28_ui_colors.sql`** por phpMyAdmin (o pegar su
   contenido en la pestaña SQL). Actualiza solo `estados.color_hex` y
   `prioridades.color_hex` por nombre; **no toca tickets, clientes ni otros
   catálogos**, y es idempotente (re-ejecutarla no cambia nada).

   ```bash
   # opcional, en Docker local
   docker compose exec -T db mariadb -utkt -ptktpass tkt_mady \
     < sql/migrations/2026_11_28_ui_colors.sql
   ```

3. **Si la base ya era v3**: no hay migración de base v2/v3; reemplazar solo los
   archivos del bundle y pasar al punto 4.

4. **Apariencia v4 (toda base existente: v1, v2 o v3):** aplicar por phpMyAdmin
   **`sql/migrations/2026_11_28_apariencia.sql`** (pegar su contenido en la
   pestaña SQL de la base seleccionada). Es **idempotente**: `CREATE TABLE IF
   NOT EXISTS` + `INSERT ... ON DUPLICATE KEY UPDATE id=id` (MariaDB/MySQL).
   Solo crea y llena `config_apariencia` con la fila `(1, 'verde')` si no
   existe; **no toca tickets, catálogos, usuarios ni `config_ia`**. La whitelist
   de paletas se valida en PHP (`inc/apariencia.php`), no en la DB. Si la base
   era v1/v2, completar primero los puntos 1 y 2 y recién después este punto.
   Opcional en Docker local:

   ```bash
   docker compose exec -T db mariadb -utkt -ptktpass tkt_mady \
     < sql/migrations/2026_11_28_apariencia.sql
   ```

5. Verificar con las consultas del paso 7: **749 Cerrado · 3 Pendiente ·
   0 Resuelto**, contador `752`, los colores v3 en catálogos y
   `config_apariencia(id=1, paleta='verde')`. Una segunda corrida del script de
   datos v2 debe reportar **0 cambios**; re-ejecutar la migración de apariencia
   no debe alterar la paleta elegida.

6. Borrar `sql/migrations/` del docroot al terminar (no hace falta en runtime).

---

## 4. Crear la base y el usuario en cPanel; confirmar el docroot

1. cPanel → **MySQL Databases** (o **MySQL Database Wizard**).
2. Crear la base con el nombre que asigne cPanel (anotarlo: se usa como
   `<base_creada_en_cpanel>` en el paso 6).
3. Crear un usuario de base con contraseña **larga y única** (generador de
   cPanel; guardarla en el gestor de contraseñas, **no en el repositorio**).
4. Asignar **ALL PRIVILEGES** de ese usuario sobre esa base.
5. Anotar: host (en cPanel suele ser `localhost`; confirmarlo), puerto (suele ser
   `3306`), nombre de base, usuario y contraseña.
6. cPanel → **Subdomains** → verificar el **Document Root** del subdominio
   `tkt`. Será algo parecido a `public_html/tkt`; **usar el que muestre cPanel**,
   no asumirlo.
7. cPanel → **Subdomains** → activar **AutoSSL** para `tkt.diyorio.com.ar` si
   aún no está (se detalla en el paso 9).

---

## 5. Subir, extraer y fijar permisos

**Opción A — File Manager (recomendada sin SSH):**

1. cPanel → **File Manager** → entrar al docroot del subdominio del paso 4.
2. Subir `tkt-mady-v4-app.zip` (botón *Upload*).
3. Click derecho sobre el ZIP → **Extract**. Debe extraerse **en la raíz del
   docroot**, sin una carpeta `tkt-mady-v4-app/` intermedia.
4. Confirmar que quedan `index.php`, `api/`, `inc/`, `assets/`, `sql/`, `cron/`,
   `storage/` y `.htaccess` directamente en el docroot. Verificar además
   `assets/fonts/` (7 `.woff2` + 3 `OFL-*.txt`), `assets/img/mark.svg`,
   `assets/img/mark-mady.svg`, `assets/css/fonts.css`,
   `assets/css/pages/ticket-modal.css` y `assets/css/pages/config-apariencia.css`.
   Si el File Manager extrae dentro de una subcarpeta, mover un nivel arriba
   todos los contenidos.
5. Borrar el ZIP del docroot después de extraer.
6. Permisos (File Manager → click derecho → *Change Permissions*):
   - carpetas: **755**
   - archivos: **644** (incluidos los `.woff2`, `mark.svg`, `mark-mady.svg` y los `.css`)
   - `storage/` y sus subcarpetas `logs/`, `cache/`, `tmp/`, `backups/`: **775**
   - `.htaccess`: 644
7. Crear `storage/logs/`, `storage/cache/`, `storage/tmp/` y `storage/backups/`
   si no existen: el ZIP del paso 2 las excluye a propósito (no se suben
   archivos generados). Permiso **775** para las cuatro. `backups/` debe estar
   **fuera del docroot** si se usa para guardar dumps: en ese caso no crearla
   acá, usar `~/backups/tkt-mady/` (paso 10).
8. Comprobar que `storage/.htaccess` existe y contiene `Require all denied`.

**Opción B — FTP:**

1. Conectar con el usuario FTP de cPanel al docroot del subdominio.
2. Subir el ZIP y extraerlo con File Manager de todas formas: la mayoría de los
   clientes FTP no extraen ZIP en el servidor. Alternativamente, subir el
   contenido ya descomprimido **manteniendo la estructura de carpetas** y los
   archivos que empiezan con punto.
3. Aplicar los mismos permisos del punto 6 (muchos clientes FTP permiten
   *File permissions* → numérico 755/644/775).
4. Verificar que los archivos `.htaccess` (raíz y `storage/`) se subieron y que
   `assets/fonts/` llegó completa: algunos clientes FTP omiten archivos que
   empiezan con punto o no respetan carpetas vacías.

---

## 6. `inc/config.local.php` de ejemplo (sin credenciales reales)

Crear `inc/config.local.php` en el docroot con File Manager (o FTP). Copiar el
siguiente contenido y **reemplazar solo los marcadores `<...>`** por los datos
del paso 4. Este archivo nunca se versiona ni se incluye en el ZIP.

```php
<?php
declare(strict_types=1);

return [
    'app' => [
        'name' => 'tkt Mady',
        'env' => 'production',
        'debug' => false,
        'url' => 'https://tkt.diyorio.com.ar',
        'timezone' => 'America/Argentina/Buenos_Aires',
        'session_name' => 'TKTMADY_SESS',
        'session_lifetime' => 7200,
    ],
    'db' => [
        'host' => '<host_de_la_base_segun_cpanel>',   // p. ej. localhost
        'port' => '<puerto_segun_cpanel>',            // p. ej. 3306
        'name' => '<base_creada_en_cpanel>',
        'user' => '<usuario_de_la_base_en_cpanel>',
        'pass' => '<contrasena_generada_en_cpanel>',
        'charset' => 'utf8mb4',
    ],
];
```

- Permisos: **644**.
- `url` debe ser **`https://tkt.diyorio.com.ar`** tal como en el ejemplo. Solo
  mientras el DNS del subdominio no resuelva, usar
  **`https://diyorio.com.ar/tkt`** (sin barra final) como valor alternativo;
  no dejar `http://localhost:8090` ni la URL local de Docker.
- `env=production` y `debug=false` son obligatorios: `inc/config.php` aplica
  entonces `display_errors=0`, `display_startup_errors=0` y `log_errors=1`.
- **No pegar aquí la API key de Groq**: vive en `config_ia` y se carga desde
  Configuración → IA (paso 8). Tampoco pegar contraseñas de DB/FTP en la
  documentación ni en el repositorio.
- Si la app no inicia, revisar este archivo primero.

---

## 7. Importar la base por phpMyAdmin (orden obligatorio)

cPanel → **phpMyAdmin** → seleccionar la base creada en el paso 4 → pestaña
**Import**. Repetir para cada archivo, **en este orden y sin saltear ninguno**:

1. `sql/schema.sql` — crea las tablas. No crea la base ni hace `USE`: se importa
   sobre la base ya seleccionada. Incluye workflow/cierre (`estados.orden`,
   `bloquea_edicion`, `fecha_cierre_programado`, `fecha_cierre`,
   `ticket_comentarios`), los colores de catálogos v3 y, en v4, la tabla
   **`config_apariencia`** (`id`, `paleta`, `actualizado_en`).
2. `sql/seed.sql` — usuarios, 27 clientes, 10 categorías, 30 subtipos,
   13 proveedores, 5 canales, 3 prioridades, 7 estados y `config_ia`, con los
   `color_hex` de la paleta v3 (`docs/design-brief.md` § 2.3) y la fila de
   apariencia **`(1, 'verde')`** (`docs/contratos.md` § 14.2.1).
3. `storage/tickets_import.sql` — generado en el paso 3 con
   **`--resueltos-a-cerrados`**. Se selecciona con *Choose File* / *Elegir
   archivo* desde su ruta en el **checkout local**; no hace falta subirlo al
   servidor.

En cada import elegir formato **SQL** y dejar las opciones por defecto. Al
terminar debe aparecer un mensaje de éxito; si aparece un error, detenerse y no
continuar con el siguiente archivo. **Si la base ya existía**, aplicar además el
paso 3b **después** de estos imports (o en su lugar, según el caso).

**Si phpMyAdmin dice que el archivo es demasiado grande** (el SQL de tickets
ronda los 500 KB): subirlo por FTP a una carpeta temporal **fuera del docroot**,
por ejemplo `~/tkt_import/`, y usar *Import from the server / archivo del
servidor*. **Borrar la carpeta y el archivo apenas termine.** Alternativamente,
subir `upload_max_filesize` y `post_max_size` en cPanel → Select PHP Version →
Options.

### Consultas de verificación

Pegarlas en phpMyAdmin → pestaña **SQL** sobre la base de producción:

```sql
SELECT COUNT(*) AS tickets FROM tickets;                                -- 752
SELECT COUNT(*) AS pendientes FROM tickets
 WHERE estado_id IN (SELECT id FROM estados WHERE es_final = 0);         -- 3
SELECT ultimo AS contador FROM contador_tickets WHERE id = 1;            -- 752
SELECT CONCAT('T', LPAD(ultimo + 1, 4, '0')) AS proximo_id
  FROM contador_tickets WHERE id = 1;                                   -- T0753
SELECT MIN(id) AS primero, MAX(id) AS ultimo FROM tickets;              -- T0001 / T0752
SELECT COUNT(*) AS clientes FROM clientes;                              -- 27
SELECT COUNT(*) AS proveedores FROM proveedores;                        -- 13
SELECT COUNT(*) AS subtipos FROM subtipos;                               -- 30
SELECT COUNT(*) AS categorias FROM categorias;                           -- 10
SELECT COUNT(*) AS canales FROM canales;                                 -- 5
SELECT COUNT(*) AS prioridades FROM prioridades;                         -- 3
SELECT COUNT(*) AS estados FROM estados;                                 -- 7
SELECT id, username, rol, activo FROM usuarios ORDER BY username;        -- viewer, admin

-- workflow v2
SELECT e.nombre, COUNT(*) AS n FROM tickets t
  JOIN estados e ON e.id = t.estado_id GROUP BY e.nombre ORDER BY e.orden;
--   Pendiente 3 · Cerrado 749 · Resuelto 0
SELECT COUNT(*) AS cerrados_sin_fecha FROM tickets t
  JOIN estados e ON e.id = t.estado_id
 WHERE e.nombre = 'Cerrado' AND t.fecha_cierre IS NULL;                  -- 0
SELECT COUNT(*) AS programadas_pendientes FROM tickets
 WHERE fecha_cierre_programado IS NOT NULL;                              -- 0
SELECT COUNT(*) AS comentarios FROM ticket_comentarios;                  -- 0 (sin comentarios masivos)
SELECT orden, nombre, es_final, bloquea_edicion FROM estados ORDER BY orden;
--   Pendiente 10/0/0 · Planificado 20/0/0 · En curso 30/0/0 · En espera 40/0/0
--   Resuelto 50/1/0 · Cerrado 60/1/1 · Cancelado 70/1/1

-- paleta v3 (si se migró una base v2, confirma 2026_11_28_ui_colors.sql)
SELECT nombre, color_hex FROM estados ORDER BY orden;
--   Pendiente #8064A8 · Planificado #3E7EA6 · En curso #E4A13A · En espera #7A8C80
--   Resuelto #2F8B69 · Cerrado #45564D · Cancelado #C95549
SELECT nombre, color_hex FROM prioridades ORDER BY nombre;
--   Alta #C95549 · Media #E4A13A · Normal #1F6F5F

-- apariencia v4 (fresca: la trae seed.sql; existente: migración 2026_11_28_apariencia.sql)
SELECT id, paleta, actualizado_en FROM config_apariencia;  -- 1 fila: id=1, paleta='verde' (o la elegida)
```

Los números clave son **752 tickets · 749 Cerrado · 3 Pendiente · 0 Resuelto**,
contador `752`, próximo ID `T0753`, más **27 clientes, 13 proveedores,
30 subtipos y 10 categorías** (`27/13/30/10`), los colores v3 en catálogos y
**una sola fila en `config_apariencia`** con una paleta válida
(`verde|azul|sepia|mady`).
En local, con las altas y cambios manuales, los números son distintos y
**no deben llevarse a producción**. Cualquier otro valor significa que faltó un
archivo, que se olvidó `--resueltos-a-cerrados` o que se importó sobre una base
con datos previos: corregir antes de seguir.

---

## 8. Primer acceso, contraseñas y Groq

1. Abrir `https://tkt.diyorio.com.ar/`. Debe aparecer el login v4 (layout
   partido, tipografías locales y `<html … data-palette="verde" …>` con la marca
   `assets/img/mark.svg`; si se eligió Mady, `assets/img/mark-mady.svg`), no un
   listado de directorios ni un error de PHP.
2. Entrar con el usuario admin del seed (`admin`). La contraseña inicial se
   define en el deploy y **no se versiona**: pedirla por el canal privado
   acordado y **cambiarla en el primer acceso**.
3. En el header, abrir **Configuración** con el **engranaje** (entre *Salir* y
   el toggle de tema; no hay tab de Configuración en la navegación) →
   **Usuarios** → **Cambiar mi contraseña** para `admin`: mínimo 8 caracteres,
   preferentemente larga y única.
4. En el mismo pantallazo, para `viewer` usar **Restablecer contraseña** con una
   contraseña temporal fuerte y entregarla **por un canal privado**. Pedirle que
   entre y use **Cambiar mi contraseña** apenas ingrese.
5. Configuración → **IA**:
   - Pegar la **API key nueva de Groq**. La key antigua del mockup debe estar
     **revocada**; no reutilizarla. Nunca compartirla ni pegarla en un ticket.
   - Tocar **Actualizar modelos** y elegir el modelo deseado (o cargar uno
     manualmente con *Otro / manual*).
   - Tocar **Probar conexión** y confirmar respuesta correcta.
   - Guardar. Verificar que la key queda enmascarada (`••••` + últimos 4).
6. Configuración → **Apariencia** (tab entre *IA* y *Catálogos*): elegir una de
   las cuatro paletas —**Verde, Azul, Sepia, Mady**— y tocar **Guardar
   apariencia**. Verificar que `data-palette` del `<html>` cambia en el login y
   en el header y que el toggle claro/oscuro sigue siendo por navegador. El
   valor se persiste en `config_apariencia(id=1)` y aplica a **todo el equipo**.
   Un POST inválido no cambia la paleta activa; los valores raros caen a
   `verde` y nunca se reflejan crudos en el HTML.
7. Verificar que **Carga rápida** no muestra selector de modelo, key, banner de
   prueba ni debug, y que el primer clic de **Procesar con IA** arranca el
   procesamiento sin necesitar un segundo clic (ni reintentos automáticos).
8. Configuración → **Sistema**: confirmar entorno `production`, extensiones,
   `storage` escribible, formato de export, zona horaria y que no se piden
   recursos externos (fuentes locales).
9. **Cancelado lógico (v4.1):** no debe existir una pestaña “Cancelados”.
   En **Tickets → Todos** el admin ve los tickets Cancelado al final, con la
   nota informativa y el modal read-only; en Abiertos/Resueltos/Cerrados/Reciente
   y para el viewer no aparecen. Dashboard, KPIs, históricos, actividad y export
   XLSX/CSV no los cuentan ni incluyen. Si la base no tiene cancelados, crear uno
   de prueba, verificarlo y luego dejarlo o restaurar según el caso.
10. Cerrar sesión con **Salir** y volver a entrar con las contraseñas nuevas.
   El viewer **no ve el engranaje** ni el tab **Apariencia**, y no puede abrir
   Configuración ni Carga completa (403).

---

## 9. HTTPS, `.htaccess`, fuentes y endurecimiento de PHP

- cPanel → **AutoSSL** / **SSL/TLS Status**: emitir el certificado para
  `diyorio.com.ar` y forzar redirección HTTP → HTTPS. El `url` del paso 6
  ya apunta a HTTPS.
- Verificar que el `.htaccess` de la raíz del docroot está presente. Debe
  bloquear:
  - `/inc/` (incluye `inc/config.local.php`), `/sql/`, `/tests/`, `/storage/`,
    `/docs/`, `/docker/`, **`/cron/`** y `/inferencia/`
  - `/AGENTS.md`, `/README.md`, `/docker-compose.yml`, `/.env`, `/.git/`
  - cualquier `.md`, `.sql`, `.csv`, `.log`, `.lock`, `.sh`, `.yml`, `.ini`,
    `.json` servido por HTTP
- **Comportamiento observado en este hosting (2026-11-28):** las rutas
  protegidas (`/tkt/inc/config.php`, `/tkt/sql/schema.sql`,
  `/tkt/cron/auto_close_tickets.php`, `/tkt/.htaccess`) responden **302 a
  `http://0.0.0.0`**, no 403. Es una regla del servidor por encima del
  `.htaccess`; el contenido **no** se sirve. Verificar que nunca devuelvan 200
  con el cuerpo del archivo.
- Comprobación rápida: `https://tkt.diyorio.com.ar/sql/`,
  `/cron/auto_close_tickets.php` y `/inc/config.local.php` no deben entregar
  contenido. El cron se invoca solo por CLI (el script además responde 404
  propio si se pide por HTTP).
- El `.htaccess` también envía `X-Content-Type-Options: nosniff`,
  `X-Frame-Options: DENY`, `Referrer-Policy` y
  `X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex`.
  Además, `robots.txt` bloquea todo (`Disallow: /`) y todas las pantallas
  incluyen `<meta name="robots">`; la app no debe indexarse.
- **Assets con versión:** `inc/helpers.php` agrega `?v=<mtime>` a los CSS/JS.
  El hosting cachea assets 7 días; al cambiar la URL, el navegador baja la
  versión nueva sin purgar caché ni pedir hard reload.
- **v4 — caché y sesión:** `dashboard.php`, `tickets.php` y
  `api/get_clients.php` deben responder `Cache-Control: no-store, no-cache,
  must-revalidate, max-age=0` (además de `Pragma: no-cache` y `Expires: 0`).
  La sesión PHP se libera antes de la llamada a Groq y del cierre automático, y
  en las respuestas JSON: con una request de IA en curso, otra pestaña debe
  seguir navegando sin esperar el lock. Volver con Atrás/Adelante no debe dejar
  spinners ni botones deshabilitados.
- PHP (cPanel → Select PHP Version → Options, o el `php.ini` del hosting):
  - `display_errors = 0`
  - `display_startup_errors = 0`
  - `log_errors = 1` (logs del account, nunca al navegador)
  - `date.timezone = America/Argentina/Buenos_Aires`
  - `session.cookie_secure = 1` bajo HTTPS; `session.cookie_httponly = 1`,
    `session.cookie_samesite = Lax`, `session.use_strict_mode = 1`
- `inc/config.php` ya aplica `display_errors=0`, `log_errors=1` y la zona
  horaria cuando `debug=false`.
- **Fuentes:** verificar en el navegador (pestaña Red) que las peticiones a
  `assets/fonts/*.woff2` responden **200** y que **no hay peticiones a dominios
  externos** por CSS o fuentes. Los archivos OFL quedan en el servidor como
  parte del release; no se descargan en runtime.
- No desactivar CSRF, guards de rol ni el throttle de login: son parte del
  contrato de seguridad.
- Si el hosting ignora `.htaccess` (`AllowOverride None`), las reglas 403 no se
  aplican: confirmar con el proveedor que esté habilitado antes de publicar, o
  compensar con las reglas de denegación del servidor.

---

## 9b. Cierre automático: cron 00:05 y fallback al login (v2)

Un ticket **Resuelto** se cierra solo al tercer día hábil posterior a la
resolución (lunes → jueves, viernes → miércoles; salta sábados, domingos y
feriados nacionales). Pasa a
**Cerrado**, fija `fecha_cierre = fecha_cierre_programado`, limpia
`fecha_cierre_programado`, agrega un comentario `cierre_automatico` con usuario
`NULL` (se muestra como *Sistema*) y registra historial. Es **idempotente**.

> **Instalación actual:** no se configura cron. El cierre corre con el
> **fallback al login** (`ticket_auto_close_if_needed()`), una vez por día,
> cuando un usuario inicia sesión. El cron de abajo queda como opcional.

### Cron diario en cPanel

cPanel → **Cron Jobs** → *Add New Cron Job*, frecuencia diaria **00:05**
(minuto `5`, hora `0`, día `*`, mes `*`, día de la semana `*`) y comando:

```text
5 0 * * * /usr/local/bin/php /home/USUARIO/DOCROOT/cron/auto_close_tickets.php
```

- Reemplazar `USUARIO` y `DOCROOT` por los reales del paso 4 (p. ej.
  `<docroot>`). **No** usar la ruta local
  `/var/www/html/...` ni la del ZIP en el hosting.
- Confirmar en cPanel → Select PHP Version la ruta real del binario CLI de PHP
  8.1+ (`/usr/local/bin/php` es la habitual; puede ser
  `/usr/local/php8.3/bin/php`). Verificar con `/usr/local/bin/php -v`. El
  intérprete del cron puede diferir del de Apache.
- El comando imprime `encontrados`, `cerrados`, `omitidos`, `errores`, el modo y
  los IDs; termina con **exit 0 si no hay errores** y **exit 1 si los hay**. No
  imprime datos sensibles.
- El log queda en `storage/logs/auto_close.log` (`storage/` con permiso 775).
  Revisarlo después de la primera noche.
- Prueba sin escribir, en Docker local:

  ```bash
  docker compose exec -T web php cron/auto_close_tickets.php --dry-run
  docker compose exec -T web php cron/auto_close_tickets.php
  ```

### Fallback al login y lock diario

Si el cron de cPanel no está disponible o falla, **todo login exitoso** llama a
`ticket_auto_close_if_needed()` desde `api/auth.php`. Toma un lock exclusivo en
`storage/auto_close.lock`, ejecuta el cierre **una sola vez por día** y nunca
rompe el login: cualquier error se loguea y la respuesta sigue siendo normal,
tanto para el formulario como para JSON. El cron toma el mismo lock con
`LOCK_NB`: si el login ya está cerrando, informa y termina con exit 0 sin
duplicar trabajo.

> Verificación del fallback: tras un login, `storage/auto_close.lock` debe
> contener la fecha de hoy (`AAAA-MM-DD`) y, si había vencidos, deben pasar a
> **Cerrado**. Un segundo login el mismo día no vuelve a cerrar nada. Si cPanel
> no permite el cron, el fallback es la red de seguridad: avisar al usuario.

---

## 9c. v4: apariencia, `no-store` y primer clic de IA

- **Apariencia:** la paleta se resuelve **en el servidor** desde
  `config_apariencia` (nunca de `localStorage`, cookie, GET ni POST) y se emite
  como `data-palette` en el `<html>` de login y de todas las pantallas. Los
  valores válidos son `verde`, `azul`, `sepia` y `mady`; cualquier otro valor,
  tabla ausente o error de DB cae a `verde` sin romper la app. El tema
  claro/oscuro (`data-theme`) sigue siendo independiente y por navegador.
  Las cuatro paletas y sus tokens están en `docs/paletas.md`; no se agregaron
  fuentes, CDN ni paletas nuevas.
- **Migración:** instalación fresca = `schema.sql` + `seed.sql` ya incluyen la
  tabla y `(1,'verde')`, **sin migración aparte**. Base v3/v2/v1 existente =
  aplicar `sql/migrations/2026_11_28_apariencia.sql` por phpMyAdmin (punto 4 de
  § 3b). Es idempotente y no toca tickets ni catálogos.
- **Sesión/navegación:** `session_release()` se llama después de los guards y
  del CSRF, y antes de Groq (`api/quick_ticket.php`), del cierre automático
  (`api/auth.php`) y de la consulta de clientes (`api/get_clients.php`). Las
  respuestas JSON y el inicio de sesión emiten headers `no-store` (§ 9). No se
  escribió sesión después de liberarla; no hay warnings por
  `session_write_close()`.
- **Primer clic de IA:** `procesar()` valida cliente y texto, fija
  `state.busy=true` y muestra `loading` de forma sincrónica antes de cualquier
  `await`; el picker propaga `change` en todos los caminos. No hay reintentos
  automáticos: si falla, se muestra el error con **Reintentar**. Esto se
  verifica en el smoke de § 11 con `GROQ_FAKE` en local; en producción se
  comprueba visiblemente con una carga real.
- **Suite:** `tests/run_all.sh` sigue **pausada** por datos reales (F-024).
  Post-deploy alcanzan el smoke de § 11, las consultas de § 7 y los tests
  puntuales de § 14; **no** correr la suite integral sobre `tkt_mady` vivo.

---

## 10. Backups y rollback

**Programación (cPanel → Backup / Backup Wizard):**

| Qué | Frecuencia | Conservar | Dónde |
|---|---|---|---|
| Base de datos (la creada en el paso 4) | **diaria** | al menos 7 días | fuera del docroot |
| Archivos de la app (incluye `assets/fonts/`, `assets/img/mark.svg` y `assets/img/mark-mady.svg`) | **semanal** | al menos 4 semanas | fuera del docroot |
| Dump manual antes de cada deploy/actualización | cada deploy | hasta verificar el despliegue | fuera del docroot |

Guardar en el home del usuario de cPanel, **fuera de `public_html`**, por
ejemplo `~/backups/tkt-mady/`, y si está disponible también en un destino
externo. **Nunca dentro del docroot.** Incluir `inc/config.local.php` y
`storage/` en el backup de archivos. La API key está en la base: el dump es
sensible, no compartirlo ni dejarlo en ubicaciones públicas.

**Dump manual previo a cualquier cambio:** phpMyAdmin → base → **Export** →
*Quick* → formato SQL → guardar fuera del docroot.

**Rollback:**

1. Avisar a los usuarios y detener altas nuevas durante unos minutos.
2. Hacer **un dump del estado actual** antes de restaurar.
3. Restaurar los **archivos** del release anterior (subir el ZIP guardado,
   extraer sobre el docroot, reaplicar permisos 755/644/775 y confirmar que
   `assets/fonts/` y `mark.svg` vuelven a su sitio). No sobrescribir
   `inc/config.local.php` si el release anterior no lo incluye.
4. Restaurar el **dump de la base del mismo punto en el tiempo** (phpMyAdmin →
   Import). Si el dump no trae `DROP TABLE`, vaciar antes las tablas (operación
   destructiva: solo con el dump correcto verificado al lado).
5. Repetir las consultas del paso 7 (752 / 749 Cerrado / 3 Pendiente /
   0 Resuelto / contador 752 / 27 / 13 / 30 / 10, colores v3 y
   `config_apariencia`) y confirmar que `ticket_comentarios` sigue sin
   comentarios masivos.
6. Probar login admin y viewer, dashboard v4, carga rápida, apariencia y
   Tickets; verificar logs sin errores. Si se restaura un release anterior a v4,
   la base no debe quedar con `config_apariencia` sin código que la lea:
   archivos y base deben corresponder al mismo release.
7. Registrar el incidente en `docs/fallas.md` (lo copia el orquestador).

Archivos y base deben corresponder **al mismo release**: mezclar código viejo
con base nueva (o al revés) es la falla más común de un rollback.

---

## 11. Smoke productivo v4 (incluye v2/v3)

Ejecutar en el sitio real, con escritorio y con celular. Tildar solo lo
verificado; cualquier ítem en rojo bloquea el alta. Los números clave son
**752 / 749 / 3 / 0** y contador `752`.

**Verificaciones rápidas post-deploy (resumen)**

- [ ] Conteos: 752 tickets · 749 Cerrado · 3 Pendiente · 0 Resuelto · contador 752 · próximo `T0753`; `config_apariencia` con una fila (`verde` o la paleta elegida).
- [ ] KPIs: en el preset *todo*, **Cerrados/Resueltos = 749** (749 Cerrado + 0 Resuelto); con el default de 30 días los KPIs son del período.
- [ ] Dashboard v4: abre en **últimos 30 días**, **sin hero ni barra al pie**; chip del período + **Personalizar** arriba; “Movimientos recientes” scrollea por dentro y iguala la altura de las cards vecinas en desktop.
- [ ] Carga rápida v4: **sin hueco tras Cliente** y **sin scroll de página** en 1280×800 y 1440×900 (con y sin cliente, claro y oscuro).
- [ ] Configuración → **Apariencia**: Verde / Azul / Sepia / Mady; `data-palette` presente en login y header; tema claro/oscuro sigue por navegador.
- [ ] `no-store` en `dashboard.php`/`api/get_clients.php`; sesión liberada antes de Groq/cierre automático; **primer clic** de “Procesar con IA” arranca el proceso.
- [ ] Tickets abre en **Reciente**, sin columna **Acción**, y Exportar está en la barra.
- [ ] Header: `usuario · Salir · ⚙ · tema`; sin Configuración en el nav; viewer sin engranaje ni tab Apariencia.
- [ ] Export XLSX (y CSV fallback) desde Tickets con los filtros actuales.
- [ ] Cron diario `5 0 * * *` y fallback al login con lock del día.
- [ ] Rutas protegidas: responden **302 a `http://0.0.0.0`** o 403/404, pero **nunca 200 con contenido** (ver § 9).

**Detalle**

- [ ] Login de `admin` con la contraseña nueva → `dashboard.php`. Layout v3/v4 partido, marca acorde a `data-palette` (`mark.svg` o `mark-mady.svg`) y tipografías locales (sin peticiones a CDN). El `<html>` de login y del header trae `data-palette` válido. Tras el login, `storage/auto_close.lock` contiene la fecha de hoy.
- [ ] Login de `viewer` con la contraseña nueva: ve Dashboard, **Tickets**, Carga rápida; **no** ve engranaje ni Carga completa (acceso directo da 403).
- [ ] Dashboard v4: abre en **últimos 30 días**; **no aparece** “Pulso de la operación” ni “Lo que pasó…”; **no hay** `dash-hero` ni barra de período al pie. KPIs **Abiertos ahora** (global, desglose por estado), **Creados**, **Cerrados/Resueltos** y **Tiempo medio/mediana** del período; panel **Pulso diario** en SVG, **Ahora** (estados + donut), top clientes/categorías y **movimientos recientes** (6 eventos) e histórico por año.
- [ ] Primera fila del dashboard: chip “Últimos 30 días” (fechas exactas en `title`/`aria-label`) con **Personalizar** al mismo nivel, a la derecha; en mobile se apila sin romper el chip. “Personalizar” abre el **modal** (`#dashFilterOpen`) con presets 7 días / 30 días / este año / todo / personalizado y se pinta en rojo con filtros activos. Sin segunda barra abajo.
- [ ] A 1440×900 y 1280×800, las tres cards de la fila inferior (**Top clientes**, **Top categorías**, **Movimientos recientes**) tienen la **misma altura**; la lista de actividad scrollea **por dentro** (`tabindex=0`, `role=region`) con scrollbar discreto. A 390 px se apilan, sin altura fija ni scroll horizontal.
- [ ] **Tickets**: tab **Reciente por defecto** (últimos 30 días); barra Abiertos · Resueltos · Cerrados · Reciente · Todos · Personalizar · Exportar; **sin columna Acción** (toda la fila abre el modal, con foco por teclado); el cliente no parte la última letra en desktop; el badge de abiertos se **oculta** con filtros activos; paginación de 25.
- [ ] Filtros de Tickets en modal **sin Exportar adentro**; Exportar en la barra conserva filtros/tab.
- [ ] Modal ABM: cabecera con estado/cliente, un textarea, Resolver/Cancelar excluyentes y footer único; Cerrado/Cancelado read-only sin comentarios nuevos.
- [ ] Tickets → Export `.xlsx`: descarga y abre en Excel/LibreOffice sin advertencias. `.csv`: BOM, separador `;`.
- [ ] Carga rápida v4: cliente (últimos 8 + modal), texto, IA, revisión editable, guardar; sin key/modelo/debug. El espacio entre el picker y “Texto libre” es el mismo `gap` de 12 px que entre los demás bloques (**sin hueco de 18–30 px** tras elegir cliente). Sin scroll de página en 1280×800 ni 1440×900, claro y oscuro, con y sin cliente; a 1024×768 se tolera scroll vertical mínimo, nunca horizontal.
- [ ] **Primer clic de IA:** con cliente y texto válidos, la primera pulsación de “Procesar con IA” muestra `loading` de inmediato (≤200 ms) y llega a `api/quick_ticket.php`; no hace falta un segundo clic. Si falla, muestra el error con **Reintentar** (sin reintentos automáticos). Tras Atrás/Adelante no queda spinner ni botón deshabilitado.
- [ ] **Apariencia:** Configuración → Apariencia (entre IA y Catálogos, solo admin) muestra Verde/Azul/Sepia/Mady con nombre, descripción, cinco muestras y radio accesible; guardar cambia `config_apariencia`, `data-palette` y la marca en login/header, y el efecto es global para todo el equipo. Un valor inválido no cambia la paleta activa. El toggle claro/oscuro sigue funcionando por navegador.
- [ ] **Sesión/headers:** `dashboard.php`, `tickets.php` y `api/get_clients.php` devuelven `Cache-Control: no-store`; con una request de IA en curso otra pestaña navega sin esperar el lock; no hay warnings/notices por `session_write_close()`.
- [ ] Carga completa (admin): crear ticket de prueba en estado abierto; siguiente ID `T0753`; contador correcto.
- [ ] Configuración (por engranaje): IA con key enmascarada/modelos/probar conexión; **Apariencia** con las cuatro paletas; Catálogos con alta/edición/desactivación sin borrar en uso; Usuarios con reset y guarda del último admin; Sistema con `production`, extensiones, storage escribible, zona horaria y formato de export.
- [ ] Mobile 390 px: tabs, picker con últimos 8 + modal full-screen, tabla como tarjetas, modal de filtros full-screen, sin scroll horizontal; dark/light persisten.
- [ ] HTTPS con candado, sin contenido mixto; `/sql/`, `/cron/auto_close_tickets.php`, `/inc/config.local.php`, `/docs/`, `/tests/`, `/.env`, `/tickets_final.csv` e `inferencia de datos/` no devuelven contenido: responden **302 a `http://0.0.0.0`** (comportamiento observado en este hosting) o 403/404. **Verificar que nunca sea 200 con el archivo.**
- [ ] Cron Jobs: entrada `5 0 * * *` con la ruta CLI real; `--dry-run` con exit 0 y sin errores; `storage/logs/auto_close.log` sin errores.
- [ ] Logs del account sin errores, warnings ni trazas de Groq/key.
- [ ] Dump de verificación posterior guardado fuera del docroot.

> Si se creó un ticket de prueba (`T0753`), eliminarlo desde la base con
> phpMyAdmin y dejar `contador_tickets.ultimo = 752` antes de entregar, o
> registrarlo como ticket real si el usuario lo quiere conservar.

---

## 12. Seguridad: qué NO subir y qué borrar

- **No subir** `tickets_final.csv`, `inferencia de datos/`, `docs/`, `tests/`,
  `docker/`, `docker-compose.yml`, `.env`, `.git/`, `.opencode/` ni ningún
  `*.md`. El bundle del paso 2 ya los excluye; verificarlo con el comando de
  exclusión.
- **No dejar `tickets_import.sql` en el docroot.** Si se subió a una carpeta
  temporal del servidor, **borrarla inmediatamente después de importar**.
  Tampoco dejar el ZIP ni dumps en el docroot.
- Si se importó `sql/schema.sql` / `sql/seed.sql` y se quiere el docroot mínimo,
  borrar `sql/` (y `sql/migrations/`) del servidor después de verificar.
- **No compartir la API key de Groq** por chat, correo ni tickets; solo se pega
  en Configuración → IA. La key anterior debe revocarse y reemplazarse.
- **Cambiar las contraseñas de fábrica** del seed antes de permitir el uso. No
  publicar los valores en el repo ni en la documentación. Contraseña mínima de
  8 caracteres; usar contraseñas largas y únicas.
- No crear usuarios admin adicionales sin necesidad; el viewer no debe poder
  acceder a Configuración (engranaje) ni a Carga completa.
- No exponer phpMyAdmin ni File Manager con sesiones compartidas; cerrar sesión
  de cPanel al terminar.
- No habilitar `display_errors` en producción aunque aparezca un error: mirar
  los logs del account.
- Verificar que `/sql/`, `/storage/`, `/inc/`, `/cron/`,
  `/cron/auto_close_tickets.php`, `/inc/config.local.php`, `/docs/`, `/tests/`,
  `/.env` y `/tickets_final.csv` no entregan contenido: **403/404 o 302 a
  `http://0.0.0.0`** (ver § 9), nunca 200 con el archivo.
- El cron y el fallback escriben solo conteos e IDs en
  `storage/logs/auto_close.log`: **nunca** API keys, contraseñas, texto de
  tickets ni datos de clientes. `storage/auto_close.lock` guarda solo la fecha
  de la última corrida.

---

## 13. Notas de compatibilidad

- **Sin `ZipArchive` en el hosting:** el export XLSX no está disponible; la app
  cae sola a CSV UTF-8 con BOM y `;`. Configuración → Sistema lo informa como
  `CSV (.csv)`. No instalar librerías: el fallback es el comportamiento
  contratado. Avisar a Viewer que descargará `.csv`.
- **Sin SSH (caso previsto):** todo se hace por **File Manager/FTP +
  phpMyAdmin**. El importador (`sql/import_csv.php`) es CLI y **no se ejecuta en
  el hosting**: se corre en Docker local con `--emit-sql` y el SQL resultante
  se importa desde la máquina local. Si phpMyAdmin limita el tamaño de archivo,
  usar la carpeta temporal fuera del docroot del paso 7.
- **Con cPanel Terminal (opcional):** se puede ejecutar el importador en el
  servidor si se suben temporalmente `tickets_final.csv` y `sql/import_csv.php`
  a una carpeta fuera del docroot y se cuenta con PHP CLI 8.1+. Antes, exportar
  `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` y `DB_PASSWORD` con los valores
  reales de cPanel: los defaults apuntan al contenedor Docker. Probar primero
  `--dry-run`. Exige borrar el CSV y el SQL temporales al terminar. Revisar la
  versión de PHP del CLI (puede diferir de la del sitio). **No imprimir ni
  registrar esos valores.**
- **Sin red hacia Google/CDN:** no afecta a v3/v4; las fuentes y las cuatro
  paletas son locales. No agregar `@import` externos ni reemplazar los `.woff2`
  por enlaces remotos.
- **MySQL/MariaDB con `utf8mb4` viejo:** si phpMyAdmin muestra errores de
  collation al importar, verificar que la base use `utf8mb4_unicode_ci`.
- **cPanel con prefijo en los nombres de base/usuario:** el `${prefijo}_` que
  agrega cPanel se copia tal cual en `config.local.php`; no renombrar la base a
  mano desde phpMyAdmin.

---

## 14. Pruebas: suite PHP local en pausa

La suite integral `tests/run_all.sh` está **pausada por datos reales**: las
pruebas manuales del usuario cambiaron `T0750`/`T0751`/`T0753` a Resuelto,
`T0752` a Cancelado y `T0754` a En curso, y el preflight de los tests exige un
estado inicial limpio para no tocar tickets reales (ver `docs/fallas.md` F-024).

- **No ejecutar `run_all.sh` sobre `tkt_mady` vivo.** No revertir ni borrar esos
  tickets.
- Para verificación integral, usar una **DB de test/snapshot** (`tkt_mady_test`)
  y correr la suite ahí; en producción alcanza con el smoke de § 11 y las
  consultas de § 7.
- Antes del deploy sí se pueden ejecutar, sin efectos sobre los datos:
  `docker compose exec -T web php tests/health.php`, los `php -l` de rigor y
  los **tests puntuales v4** (todos verdes en local, 2026-11-28):

  ```text
  docker compose exec -T web php tests/apariencia_test.php          # 20/20
  docker compose exec -T web php tests/dashboard_view_test.php      # 30 OK, 0 FAIL
  docker compose exec -T web php tests/carga_rapida_view_test.php   # 17 OK, 0 FAIL
  docker compose exec -T web php tests/session_release_test.php     # 19 OK, 0 FAIL
  docker compose exec -T web php tests/navigation_test.php          # 13 OK, 0 FAIL
  docker compose exec -T web php tests/schema_test.php              # 63/63
  docker compose exec -T web php tests/layout_test.php              # 27 OK, 0 FAIL
  docker compose exec -T web php tests/dashboard_queries_test.php   # 60/60
  docker compose exec -T web php tests/login_test.php               # 24 OK, 0 FAIL
  docker compose exec -T web php tests/client_picker_test.php       # 22 OK, 0 FAIL
  ```

  `apariencia_test.php` usa transacción con `ROLLBACK`: no deja cambios
  persistentes en la paleta. Ninguno de estos tests toca tickets reales.

---

## 15. Checklist final imprimible

**Proyecto:** tkt Mady v4 · **Sitio:** https://tkt.diyorio.com.ar (o https://diyorio.com.ar/tkt mientras no resuelva el DNS) ·
**Fecha:** ____________ · **Responsable:** ____________

**Preparación**

- [ ] Requisitos verificados (PHP 8.1+, pdo_mysql, curl, mbstring, zip o fallback) y ruta del PHP CLI del cron confirmada (`php -v`).
- [ ] Bundle `/tmp/opencode/tkt-mady-v4-app.zip` generado y verificado: `unzip -t` OK; incluye `dashboard.php`, `tickets.php`, `cron/`, `assets/fonts/` (7 WOFF2 + 3 OFL), `assets/img/mark.svg` y `assets/img/mark-mady.svg`, CSS v3/v4 (`fonts.css`, `style.css`, `ticket-modal.css`, `config-apariencia.css`), `inc/apariencia.php`, `inc/config/apariencia.php`, `views/config/apariencia.php`, `sql/migrations/2026_11_28_apariencia.sql` y migraciones v2/v3; **no** incluye CSV, inferencia, docs, tests, docker, `.env`, `.git`, `.opencode`, storage generado ni `*.md`. El ZIP **no se subió a producción desde este WP**.
- [ ] `storage/tickets_import.sql` generado con `--emit-sql` y **`--resueltos-a-cerrados`**, 0 errores de fila.
- [ ] *(Solo base existente)* Backup previo; si era v1 aplicar migraciones v2; en v2 aplicar `2026_11_28_ui_colors.sql`; en v1/v2/v3 aplicar `2026_11_28_apariencia.sql` (ambas idempotentes). Instalación fresca: no hace falta la de apariencia (`schema.sql` + `seed.sql` ya la incluyen).

**Base y archivos**

- [ ] Base + usuario creados en cPanel con contraseña fuerte y ALL PRIVILEGES.
- [ ] Docroot del subdominio confirmado en cPanel → Subdomains.
- [ ] ZIP extraído en la raíz del docroot; permisos 755 / 644 / storage 775; `.htaccess` de raíz y storage presentes.
- [ ] Fuentes y marcas presentes en el servidor; peticiones a `assets/fonts/*.woff2` dan 200; ninguna petición externa por tipografías ni paletas.
- [ ] `inc/config.local.php` creado con `url=https://tkt.diyorio.com.ar` (o `https://diyorio.com.ar/tkt` mientras no resuelva el DNS), `env=production`, `debug=false` y DB (sin secretos en el repo).
- [ ] Importado en orden: `schema.sql` → `seed.sql` → `tickets_import.sql`.
- [ ] Verificación producción: **752 / 749 Cerrado / 3 Pendiente / 0 Resuelto / contador 752 / T0753 / 27 / 13 / 30 / 10**, colores v3 y `config_apariencia` con una fila válida. Sin comentarios masivos ni fechas programadas residuales. Suite `run_all.sh` **no ejecutada sobre la base viva**; tests v4 puntuales verdes.

**Acceso y seguridad**

- [ ] Login admin y viewer OK; contraseñas de fábrica cambiadas en ambos; viewer sin engranaje ni tab Apariencia.
- [ ] API key nueva de Groq cargada por Configuración (engranaje); modelos actualizados; conexión probada; key enmascarada.
- [ ] Carga rápida sin key/modelo/debug y primer clic de IA funcional.
- [ ] AutoSSL activo, HTTP → HTTPS, sin contenido mixto.
- [ ] `.htaccess` activo: rutas internas (inc, sql, storage, tests, docs, **cron**, .env, CSV) **nunca devuelven 200 con contenido**; 403/404 o 302 a `http://0.0.0.0` según el hosting.
- [ ] `display_errors=0`, `log_errors=1`, zona `America/Argentina/Buenos_Aires`; `no-store` en JSON y páginas.
- [ ] SQL temporal, dumps y ZIP borrados del servidor; CSV/inferencia nunca subidos; credenciales FTP/DB fuera del repo y de estos docs.

**Operación y v4 (incluye v2/v3)**

- [ ] Cron diario `5 0 * * * /usr/local/bin/php /home/USUARIO/DOCROOT/cron/auto_close_tickets.php` configurado y probado con `--dry-run` (exit 0).
- [ ] Fallback al login verificado: `storage/auto_close.lock` con la fecha de hoy; segundo login del día no cierra nada; `auto_close.log` sin errores.
- [ ] Backup diario de DB y semanal de archivos programados, fuera del docroot; dump previo guardado; rollback conocido.
- [ ] Dashboard v4: default 30 días, **sin hero ni barra al pie**, chip + Personalizar arriba, actividad con scroll y altura común; KPIs/Pulso/histórico v3 intactos; Personalizar rojo con filtros.
- [ ] Carga rápida v4: sin hueco tras Cliente, sin scroll en 1280×800/1440×900, IA al primer clic.
- [ ] Apariencia: Verde/Azul/Sepia/Mady guardada en DB y aplicada en login/header vía `data-palette`; tema claro/oscuro por navegador.
- [ ] Sesión: `no-store` y liberación antes de Groq/cierre automático; navegación no se bloquea con IA en curso.
- [ ] Tickets: Reciente default, sin columna Acción, cliente sin cortes, badge oculto con filtros, modal y export en barra.
- [ ] Header con engranaje entre Salir y tema; sin Configuración en el nav.
- [ ] Export XLSX/CSV, cargas, config, roles, mobile 390, dark/light y logs sin errores.
- [ ] Ticket de prueba (si se creó) eliminado y contador dejado en 752.

**Firma de aceptación:** ______________________________________
