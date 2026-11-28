# Deploy — tkt Mady en cPanel / FTP (sin SSH) · v2

**Destino:** `https://tkt.diyorio.com.ar`
**Método:** cPanel estándar + File Manager o FTP + phpMyAdmin. **No se asume SSH.**
**Versión:** v2 (Tickets ABM + cierre automático, 2026-11-28; contrato
`docs/contratos.md` § 12).

**Resultado esperado (producción):** **752 tickets · 749 Cerrado · 3 Pendiente ·
0 Resuelto**, contador `752` y próximo ID `T0753`; dos usuarios (admin/viewer),
Groq configurado desde la propia app, **cron diario de cierre automático a las
00:05** (más fallback al login) y copias de seguridad programadas.

> En local (Docker, con `T0753`–`T0755` de altas de prueba) los conteos son
> **755 tickets · 749 Cerrado · 6 Pendiente · 0 Resuelto**, contador `755`.
> Esos tres tickets locales **no se despliegan**.

> Las rutas `/var/www/html/...` son **del contenedor Docker local**. Las rutas
> `public_html/...` y `~/...` son **ejemplos de cPanel**: la ruta real del
> docroot se toma de cPanel → **Subdomains** y se confirma antes de subir nada.
> Este documento no contiene credenciales reales: los valores entre `<...>` se
> completan con los datos que entrega cPanel.

---

## 0. Orden del procedimiento

| # | Paso | Dónde |
|---|---|---|
| 1 | Verificar requisitos del hosting | cPanel → Select PHP Version |
| 2 | Armar el ZIP solo con la app | máquina con el checkout |
| 3 | Generar `storage/tickets_import.sql` con `--resueltos-a-cerrados` | Docker local |
| 4 | Crear base + usuario y confirmar docroot | cPanel |
| 5 | Subir ZIP, extraer y fijar permisos | File Manager / FTP |
| 6 | Crear `inc/config.local.php` | File Manager / FTP |
| 7 | Importar `schema.sql` → `seed.sql` → `tickets_import.sql` | phpMyAdmin |
| 7b | *(Solo si la base ya tenía datos v1)* Migrar a v2 | phpMyAdmin + CLI local |
| 8 | Primer acceso, cambiar contraseñas y cargar Groq | navegador |
| 9 | HTTPS, `.htaccess` y endurecimiento de PHP | cPanel |
| 9b | Programar el cron de cierre automático (00:05) | cPanel → Cron Jobs |
| 10 | Programar backups y probar rollback | cPanel |
| 11 | Smoke productivo (incluye Tickets, comentarios y cron) | navegador (mobile incluido) |
| 12 | Seguridad: borrar SQL temporal y revisar qué no se subió | cPanel / FTP |
| 13 | Checklist final imprimible | § 14 |

No ejecutar el paso 7 antes del 4: el SQL se importa sobre la base ya creada.
El paso 7b **no se aplica** a una instalación fresca: el flag del paso 3 ya deja
los 749 históricos en **Cerrado**.

---

## 1. Requisitos del hosting

Confirmar en cPanel → **Select PHP Version** (o el panel de PHP del proveedor):

| Requisito | Valor / comprobación |
|---|---|
| PHP | **8.1 o superior** (desarrollo verificado con 8.3) |
| Base de datos | MariaDB o MySQL actual, con `utf8mb4` / `utf8mb4_unicode_ci` |
| Extensión `pdo_mysql` | obligatoria: conexión a la base |
| Extensión `curl` | obligatoria: consultas a la API de Groq |
| Extensión `mbstring` | obligatoria: acentos y normalización del importador |
| Extensión `zip` | necesaria para el export `.xlsx`. **Si falta, el export cae a CSV UTF-8 con BOM y `;`** (la app lo detecta sola; se ve en Configuración → Sistema) |
| `session`, `json` | incluidas por defecto en PHP 8.1+; verificar de todas formas |
| `storage/` | debe ser escribible por el usuario con el que corre PHP (en cPanel, el propio usuario del account): **775** para carpetas, archivos 644 |
| Zona horaria | `America/Argentina/Buenos_Aires` (la aplica `inc/config.php`; puede fijarse también en la configuración de PHP del hosting) |

La pantalla **Configuración → Sistema** de la app muestra versión de PHP, versión
de MariaDB, extensiones, estado de `storage/`, formato de export disponible,
zona horaria y entorno. Usarla como primera verificación después del paso 8.

---

## 2. Paquete local: ZIP solo con la app

Ejecutar desde la raíz del checkout. Es solo empaquetado: **no se usa PHP ni
MySQL del host**. Si `zip` no está disponible en ese equipo, ejecutar el mismo
comando dentro del contenedor (`docker compose exec -T web zip ...`) siempre que
la imagen lo tenga; no instalar paquetes.

```bash
zip -r tkt-mady-app.zip . \
  -x 'inferencia de datos/*' 'tickets_final.csv' 'docs/*' 'tests/*' \
     'docker/*' 'docker-compose.yml' '.env' '.env.example' \
     '.git/*' '.opencode/*' \
     'storage/*.sql' 'storage/logs/*' 'storage/cache/*' 'storage/tmp/*' \
     'storage/login_throttle.json' 'inc/config.local.php' \
     'inc/config.example.php' '*.md' 'tkt-mady-app.zip'
```

Qué se excluye y por qué:

- `inferencia de datos/` y `tickets_final.csv`: datos de trabajo locales. **No se
  despliegan.**
- `docs/`, `tests/`, `docker/`, `docker-compose.yml`: kit de orquestación y
  entorno local. `.htaccess` ya los deniega por HTTP; tampoco van en el paquete.
- `.env`, `.env.example`, `inc/config.local.php`, `inc/config.example.php`:
  configuración local/ejemplos. La configuración de producción se crea en el
  servidor con el contenido del paso 6.
- `.git/`, `.opencode/`, `*.md`: metadatos y documentación.
- `storage/*.sql`, `storage/logs/*`, `storage/cache/*`, `storage/tmp/*`,
  `storage/login_throttle.json`: artefactos generados localmente. `storage/`
  debe llegar **vacío** (solo su `.htaccess`): el patrón `storage/logs/*` (y
  análogos) excluye también las carpetas, que se crean en el servidor en el
  paso 5.
- `tkt-mady-app.zip`: evita que una corrida anterior se incluya a sí misma.

Antes de subir, revisar el contenido:

```bash
unzip -l tkt-mady-app.zip | sed -n '1,60p'
```

Deben aparecer en la raíz del ZIP: `index.php`, `dashboard.php`,
`tickets.php`, `carga_rapida.php`, `carga_completa.php`, `configuracion.php`,
`export.php`, `logout.php`, `api/`, `inc/`, `views/`, `assets/`, `sql/`,
`cron/`, `storage/`, `.htaccess`. `sql/` va incluido porque contiene
`schema.sql` y `seed.sql`, que se importan en el paso 7; el `.htaccess` de la
app ya devuelve 403 para `/sql/` **y para `/cron/`** (el cron se ejecuta por
CLI, nunca por HTTP).
Si se prefiere un docroot aún más limpio, se puede borrar `sql/` del servidor
después de importar.

---

## 3. Generar `storage/tickets_import.sql` con el importador (v2)

El importador es **solo CLI** (por web responde 404). Necesita la base local de
Docker con `schema.sql` y `seed.sql` ya importados para resolver los IDs de
catálogo y el usuario `admin`. El flag **`--resueltos-a-cerrados`** es
obligatorio en v2: mapea el `Resuelto` del CSV a **Cerrado**, calcula
`fecha_cierre` como el tercer día hábil posterior a `fecha_resolucion` y deja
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
El SQL resultante, al importarse en una base vacía, deja **749 Cerrado,
3 Pendiente, 0 Resuelto**.

El archivo generado es idempotente: trae `SET NAMES utf8mb4`,
`START TRANSACTION`, `INSERT IGNORE` para catálogos y tickets, la actualización
de `clientes.ultima_vez_usado`, `contador_tickets.ultimo = 752` y `COMMIT`. Se
puede ejecutar más de una vez sin duplicar.

Opcional, solo para inspeccionar sin tocar la base local:

```bash
docker compose exec -T web php sql/import_csv.php \
  --file=/var/www/html/tickets_final.csv --dry-run --resueltos-a-cerrados
```

> **No subir este SQL al docroot.** Se importa por phpMyAdmin desde la máquina
> local (paso 7). El ZIP lo excluye mediante `storage/*.sql`.

### 3b. Migración de una base existente (v1 → v2)

**Solo si la base de producción ya tenía los 752 tickets de v1.** Para una
instalación fresca se usa directamente el SQL del paso 3 y **no se hace esta
migración**. Antes de empezar, **backup obligatorio** (phpMyAdmin → Export, o el
dump del paso 10) guardado fuera del docroot.

1. Subir por FTP/File Manager la carpeta `sql/migrations/` (o pegar el SQL en
   phpMyAdmin). Aplicar **`sql/migrations/2026_11_28_tickets_abm.sql`**: agrega
   `estados.orden`, `estados.bloquea_edicion`,
   `tickets.fecha_cierre_programado`, `tickets.fecha_cierre`, el índice
   `idx_tickets_cierre` y crea `ticket_comentarios`; actualiza los 7 estados.
2. Migrar los datos con **`sql/migrations/2026_11_28_resueltos_a_cerrados.php`**
   (CLI; por web responde 404). Es el mismo criterio del flag del importador:
   749 `Resuelto` → `Cerrado`, `fecha_cierre` = tercer día hábil posterior a
   `fecha_resolucion`, `fecha_cierre_programado = NULL`, con historial por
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
3. Verificar con las consultas del paso 7: **749 Cerrado · 3 Pendiente ·
   0 Resuelto** y `contador_tickets.ultimo = 752`. Una segunda corrida del
   script de datos debe reportar **0 cambios** (idempotencia).
4. Borrar `sql/migrations/` del docroot al terminar (no hace falta en runtime).

---

## 4. Crear la base y el usuario en cPanel; confirmar el docroot

1. cPanel → **MySQL Databases** (o **MySQL Database Wizard**).
2. Crear la base con el nombre que asigne cPanel (anotarlo: se usa como
   `<base_creada_en_cpanel>` en el paso 6).
3. Crear un usuario de base con contraseña **larga y única** (generador de
   cPanel; guardarla en el gestor de contraseñas, no en el repositorio).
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
2. Subir `tkt-mady-app.zip` (botón *Upload*).
3. Click derecho sobre el ZIP → **Extract**. Debe extraerse **en la raíz del
   docroot**, sin una carpeta `tkt-mady-app/` intermedia.
4. Confirmar que quedan `index.php`, `api/`, `inc/`, `assets/`, `sql/` y
   `.htaccess` directamente en el docroot. Si el File Manager extrae dentro de
   una subcarpeta, mover un nivel arriba todos los contenidos.
5. Borrar el ZIP del docroot después de extraer.
6. Permisos (File Manager → click derecho → *Change Permissions*):
   - carpetas: **755**
   - archivos: **644**
   - `storage/` y sus subcarpetas `logs/`, `cache/`, `tmp/`: **775**
   - `.htaccess`: 644
7. Crear `storage/logs/`, `storage/cache/` y `storage/tmp/` si no existen: el
   ZIP del paso 2 las excluye a propósito (no se suben archivos generados).
   Permiso **775** para las tres.
8. Comprobar que `storage/.htaccess` existe y contiene `Require all denied`.

**Opción B — FTP:**

1. Conectar con el usuario FTP de cPanel al docroot del subdominio.
2. Subir el ZIP y extraerlo con File Manager de todas formas: la mayoría de los
   clientes FTP no extraen ZIP en el servidor. Alternativamente, subir el
   contenido ya descomprimido **manteniendo la estructura de carpetas**.
3. Aplicar los mismos permisos del punto 6 (muchos clientes FTP permiten
   *File permissions* → numérico 755/644/775).
4. Verificar que los archivos `.htaccess` (raíz y `storage/`) se subieron:
   algunos clientes FTP omiten archivos que empiezan con punto.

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

- Permisos: **644** (el usuario de cPanel debe poder leerlo; no hace falta que
  sea escribible por otros).
- `env=production` y `debug=false` son obligatorios: `inc/config.php` aplica
  entonces `display_errors=0`, `display_startup_errors=0` y `log_errors=1`.
- No pegar aquí la API key de Groq: vive en la tabla `config_ia` y se carga
  desde Configuración → IA (paso 8).
- Si la app no inicia, revisar este archivo primero: `inc/config.php` busca
  `config.local.php` y, si no existe, intenta usar un ejemplo de desarrollo.

---

## 7. Importar la base por phpMyAdmin (orden obligatorio)

cPanel → **phpMyAdmin** → seleccionar la base creada en el paso 4 → pestaña
**Import**. Repetir para cada archivo, **en este orden y sin saltear ninguno**:

1. `sql/schema.sql` — crea las tablas. No crea la base ni hace `USE`: se importa
   sobre la base ya seleccionada.
2. `sql/seed.sql` — usuarios, 27 clientes, 10 categorías, 30 subtipos,
   13 proveedores, 5 canales, 3 prioridades, 7 estados y `config_ia`.
3. `storage/tickets_import.sql` — generado en el paso 3. Se selecciona con el
   botón *Choose File* / *Elegir archivo* desde su ruta en el **checkout local**
   (`storage/tickets_import.sql`); no hace falta subirlo al servidor.

En cada import elegir formato **SQL** y dejar las opciones por defecto. Al
terminar debe aparecer un mensaje de éxito; si aparece un error, detenerse y no
continuar con el siguiente archivo.

**Si phpMyAdmin dice que el archivo es demasiado grande** (el SQL de tickets
ronda los 500 KB): subirlo por FTP a una carpeta temporal **fuera del docroot**,
por ejemplo `~/tkt_import/` (donde `~` es el home del usuario de cPanel, no
`public_html`), y usar en phpMyAdmin la opción *Import from the server /
archivo del servidor*. **Borrar la carpeta y el archivo apenas termine la
importación.** Alternativamente, subir `upload_max_filesize` y `post_max_size`
en cPanel → Select PHP Version → Options.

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
SELECT COUNT(*) AS config_ia FROM config_ia WHERE id = 1;                -- 1

-- v2: desglose por estado y coherencia del cierre histórico
SELECT e.nombre, COUNT(*) AS n FROM tickets t
  JOIN estados e ON e.id = t.estado_id GROUP BY e.nombre ORDER BY e.orden;
--   Pendiente 3 · Cerrado 749 · Resuelto 0
SELECT COUNT(*) AS cerrados_sin_fecha FROM tickets t
  JOIN estados e ON e.id = t.estado_id
 WHERE e.nombre = 'Cerrado' AND t.fecha_cierre IS NULL;                  -- 0
SELECT COUNT(*) AS programadas_pendientes FROM tickets
 WHERE fecha_cierre_programado IS NOT NULL;                              -- 0
SELECT COUNT(*) AS comentarios FROM ticket_comentarios;                  -- 0 (histórico sin comentarios masivos)
SELECT orden, nombre, es_final, bloquea_edicion FROM estados ORDER BY orden;
--   Pendiente 10/0/0 · Planificado 20/0/0 · En curso 30/0/0 · En espera 40/0/0
--   Resuelto 50/1/0 · Cerrado 60/1/1 · Cancelado 70/1/1
```

Los números clave son **752 tickets · 749 Cerrado · 3 Pendiente · 0 Resuelto**,
contador `752`, próximo ID `T0753`, más **27 clientes, 13 proveedores,
30 subtipos y 10 categorías** (`27/13/30/10` en los catálogos). En local, con
las altas `T0753`–`T0755`, el desglose es **755 · 749 · 6 · 0** y contador
`755`: eso es correcto y **no** debe llevarse a producción. Cualquier otro
valor significa que faltó un archivo, que se olvidó `--resueltos-a-cerrados` o
que se importó sobre una base con datos previos: corregir antes de seguir.

---

## 8. Primer acceso, contraseñas y Groq

1. Abrir `https://tkt.diyorio.com.ar`. Debe aparecer el login (no un listado de
   directorios ni un error de PHP).
2. Entrar con `admin` / `<password-admin>` (rol admin). Estas son las contraseñas
   **de fábrica del seed**, públicas: **cambiarlas ya**.
3. Configuración → **Usuarios** → **Cambiar mi contraseña** (para `admin`):
   contraseña nueva de al menos 8 caracteres, preferentemente larga y única.
4. En el mismo pantallazo, para `viewer` usar **Restablecer contraseña** con una
   contraseña temporal fuerte y entregarla **por un canal privado**. Pedirle que
   entre y use **Cambiar mi contraseña** apenas ingrese.
5. Configuración → **IA**:
   - Pegar la **API key nueva de Groq**. La key antigua del mockup debe estar
     **revocada**; no reutilizarla. Nunca compartirla ni pegarla en un ticket.
   - Tocar **Actualizar modelos** y elegir el modelo deseado de la lista (o
     cargar uno manualmente con *Otro / manual*).
   - Tocar **Probar conexión** y confirmar respuesta correcta.
   - Guardar. Verificar que la key queda enmascarada (`••••` + últimos 4).
6. Verificar que **Carga rápida** no muestra selector de modelo, key, banner de
   prueba ni debug (contrato de UI).
7. Configuración → **Sistema**: confirmar entorno `production`, extensiones,
   `storage` escribible y formato de export disponible.
8. Cerrar sesión con **Salir** y volver a entrar con las contraseñas nuevas.

---

## 9. HTTPS, `.htaccess` y endurecimiento de PHP

- cPanel → **AutoSSL** / **SSL/TLS Status**: emitir el certificado para
  `tkt.diyorio.com.ar` y forzar redirección HTTP → HTTPS. El `url` del paso 6
  ya apunta a HTTPS.
- Verificar que el `.htaccess` de la raíz del docroot está presente. Devuelve
  **403** para:
  - `/inc/` (incluye `inc/config.local.php`), `/sql/`, `/tests/`, `/storage/`,
    `/docs/`, `/docker/`, **`/cron/`** y `/inferencia/`
  - `/AGENTS.md`, `/README.md`, `/docker-compose.yml`, `/.env`, `/.git/`
  - cualquier `.md`, `.sql`, `.csv`, `.log`, `.lock`, `.sh`, `.yml`, `.ini`,
    `.json` servido por HTTP
- Comprobación rápida desde un navegador: `https://tkt.diyorio.com.ar/sql/`,
  `https://tkt.diyorio.com.ar/cron/auto_close_tickets.php` y
  `https://tkt.diyorio.com.ar/inc/config.local.php` deben dar **403**. El cron
  se invoca solo por CLI (el script además responde 404 propio si se pide por
  HTTP), pero la regla de `.htaccess` debe ganar siempre.
- El `.htaccess` también envía `X-Content-Type-Options: nosniff`,
  `X-Frame-Options: DENY`, `Referrer-Policy` y `X-Robots-Tag: noindex,
  nofollow`.
- PHP (cPanel → Select PHP Version → Options, o el `php.ini` del hosting):
  - `display_errors = 0`
  - `display_startup_errors = 0`
  - `log_errors = 1` (los logs van al directorio de logs del account, nunca al
    navegador)
  - `date.timezone = America/Argentina/Buenos_Aires`
  - `session.cookie_secure = 1` bajo HTTPS; `session.cookie_httponly = 1`,
    `session.cookie_samesite = Lax`, `session.use_strict_mode = 1`
- `inc/config.php` ya aplica `display_errors=0`, `log_errors=1` y la zona
  horaria cuando `debug=false`, incluso si el hosting no permite cambiar el
  `php.ini`.
- No desactivar CSRF, guards de rol ni el throttle de login: son parte del
  contrato de seguridad.
- Si el hosting ignora `.htaccess` (`AllowOverride None`), las reglas 403 no se
  aplican: confirmar con el proveedor que esté habilitado antes de publicar, o
  compensar con las reglas de denegación del servidor.

---

## 9b. Cierre automático: cron y fallback al login

Un ticket **Resuelto** se cierra solo al tercer día hábil posterior a la
resolución (lunes → jueves, viernes → miércoles; sin feriados en v1). El cierre
pasa el estado a **Cerrado**, fija `fecha_cierre = fecha_cierre_programado`,
deja `fecha_cierre_programado = NULL`, agrega un comentario
`cierre_automatico` con usuario `NULL` (se muestra como *Sistema*) y registra el
historial. Es **idempotente**: una segunda corrida no hace cambios.

### Cron diario en cPanel

cPanel → **Cron Jobs** → *Add New Cron Job*, frecuencia diaria **00:05**
(minuto `5`, hora `0`, día `*` , mes `*`, día de la semana `*`) y comando:

```text
5 0 * * * /usr/local/bin/php /home/USUARIO/DOCROOT/cron/auto_close_tickets.php
```

- Reemplazar `USUARIO` y `DOCROOT` por los reales del paso 4
  (p. ej. `<docroot>`). **No** usar la ruta local
  `/var/www/html/...` ni la del ZIP en el hosting.
- Confirmar en cPanel → Select PHP Version la ruta real del binario CLI de PHP
  8.1+ (`/usr/local/bin/php` es la ubicación habitual; puede ser
  `/usr/local/php8.3/bin/php` o similar). Verificar con
  `/usr/local/bin/php -v`. El intérprete del cron puede diferir del de Apache.
- El comando imprime `encontrados`, `cerrados`, `omitidos`, `errores`, el modo
  (`dry-run` o real) y los IDs. Termina con **exit 0 si no hay errores** y
  **exit 1 si los hay**. No imprime datos sensibles.
- El log queda en `storage/logs/auto_close.log` (`storage/` con permiso 775).
  Revisarlo después de la primera noche.
- Prueba sin escribir, desde el CLI del hosting (o en Docker local):

  ```bash
  # local
  docker compose exec -T web php cron/auto_close_tickets.php --dry-run
  docker compose exec -T web php cron/auto_close_tickets.php
  # hosting (si tiene cPanel → Terminal)
  /usr/local/bin/php /home/USUARIO/DOCROOT/cron/auto_close_tickets.php --dry-run
  ```

### Fallback al login y lock diario

Si el cron de cPanel no está disponible o falla, **todo login exitoso** llama a
`ticket_auto_close_if_needed()` desde `api/auth.php`. Esa función toma un lock
exclusivo en `storage/auto_close.lock`, ejecuta el cierre **una sola vez por día**
(guarda la fecha en el archivo) y nunca rompe el login: cualquier error se
loguea y la respuesta sigue siendo normal, tanto para el formulario como para
JSON. El cron toma el mismo lock con `LOCK_NB`: si el login ya está cerrando,
informa y termina con exit 0 sin duplicar trabajo.

> Verificación del fallback: tras un login, `storage/auto_close.lock` debe
> contener la fecha de hoy (`AAAA-MM-DD`) y, si había vencidos, deben pasar a
> **Cerrado**. Un segundo login el mismo día no vuelve a cerrar nada. Si cPanel
> no permite el cron, el fallback es la red de seguridad: avisar al usuario.

---

## 10. Backups y rollback

**Programación (cPanel → Backup / Backup Wizard):**

| Qué | Frecuencia | Conservar | Dónde |
|---|---|---|---|
| Base de datos (la creada en el paso 4) | **diaria** | al menos 7 días | fuera del docroot |
| Archivos de la app | **semanal** | al menos 4 semanas | fuera del docroot |
| Dump manual antes de cada deploy/actualización | cada deploy | hasta verificar el despliegue | fuera del docroot |

Guardar en el home del usuario de cPanel, **fuera de `public_html`**, por
ejemplo `~/backups/tkt-mady/` (donde `~` es el home del account) y, si está
disponible, también en un destino externo (FTP de backup / almacenamiento del
proveedor). Nunca dentro del docroot: un backup ahí podría descargarse.

Incluir en el backup de archivos `inc/config.local.php` y `storage/`. La API key
está en la base, así que el dump de DB es sensible: no compartirlo ni dejarlo en
ubicaciones públicas.

**Dump manual previo a cualquier cambio:** phpMyAdmin → base → pestaña
**Export** → *Quick* → formato SQL → guardar el archivo fuera del docroot.

**Rollback (procedimiento completo):**

1. Avisar a los usuarios y detener altas nuevas durante unos minutos.
2. Hacer **un dump del estado actual** antes de restaurar (para no perder lo
   ocurrido desde el backup).
3. Restaurar los **archivos** del release anterior (subir el zip/archivo
   guardado, extraer sobre el docroot, reaplicar permisos 755/644/775). No
   sobrescribir `inc/config.local.php` si el release anterior no lo incluye.
4. Restaurar el **dump de la base del mismo punto en el tiempo**:
   phpMyAdmin → base → **Import** → dump SQL. Si el dump no trae `DROP TABLE`,
   vaciar antes las tablas desde phpMyAdmin (operación destructiva: solo con el
   dump correcto verificado al lado).
5. Repetir las consultas de verificación del paso 7 (752 / 749 Cerrado /
   3 Pendiente / 0 Resuelto / contador 752 / 27 / 13 / 30 / 10) y confirmar que
   `ticket_comentarios` sigue sin comentarios masivos.
6. Probar login admin y viewer y el dashboard; verificar que no haya errores en
   los logs.
7. Registrar el incidente en `docs/fallas.md` (el orquestador lo copia).

Archivos y base deben corresponder **al mismo release**: mezclar un código
viejo con una base nueva (o al revés) es la falla más común de un rollback.

---

## 11. Smoke productivo

Ejecutar en el sitio real, con el equipo de escritorio y con el celular.
Tildar solo lo verificado; cualquier ítem en rojo bloquea el alta.

- [ ] Login de `admin` (admin) con la contraseña nueva; redirect a
      `dashboard.php`. Tras el login, `storage/auto_close.lock` contiene la
      fecha de hoy (fallback de cierre).
- [ ] Login de `viewer` (viewer) con la contraseña nueva; ve las pestañas
      permitidas (Dashboard, **Tickets**, Carga rápida; no Configuración ni
      Carga completa).
- [ ] Dashboard: **752** tickets y KPI **Finalizados = 749** (749 Cerrado +
      0 Resuelto); banner de **3** pendientes (`T0750`–`T0752`) que enlaza a
      `tickets.php?tab=abiertos`. **Sin tabla ni botón de export.**
- [ ] KPIs y gráficos (barras, donut, histórico, top clientes).
- [ ] **Tickets**: 752 filas, abiertos primero (`T0750`–`T0752`), luego
      Resuelto → Cerrado → Cancelado; tabs, filtros y paginación de 25.
- [ ] Tickets → Export `.xlsx`: se descarga y abre en Excel/LibreOffice sin
      advertencias. Export `.csv`: BOM, separador `;`, 752 filas.
- [ ] Modal de ticket: ver detalle, comentar y resolver (viewer); admin puede
      cerrar, reabrir y cancelar. **Cerrado/Cancelado: read-only, sin
      comentarios nuevos.**
- [ ] Carga rápida: elegir cliente, procesar texto real, revisar sugerencia,
      guardar; sin key/modelo/debug visibles.
- [ ] Carga completa (admin): crear un ticket de prueba en estado abierto; el
      ID siguiente es `T0753`; el contador queda correcto.
- [ ] Configuración → IA: key enmascarada, modelos, probar conexión, guardar.
- [ ] Configuración → Catálogos: alta/edición/desactivación sin borrar en uso.
- [ ] Configuración → Usuarios: crear viewer, reset, activar/desactivar; no se
      puede desactivar el último admin.
- [ ] Configuración → Sistema: `production`, extensiones, storage escribible,
      zona horaria y formato de export correctos.
- [ ] Viewer: acceso directo a `carga_completa.php` / `configuracion.php` da
      403.
- [ ] Mobile 390 px: tabs, picker con últimos 8 + modal, tabla como tarjetas,
      sin scroll horizontal.
- [ ] Dark/light: se aplican y persisten.
- [ ] Cron Jobs: entrada diaria `5 0 * * *` con la ruta CLI real; probada con
      `--dry-run` (exit 0, sin errores).
- [ ] `https://tkt.diyorio.com.ar/cron/auto_close_tickets.php` da **403**.
- [ ] `storage/logs/auto_close.log` existe y no registra errores.
- [ ] HTTPS con candado y sin contenido mixto; URLs internas dan 403.
- [ ] Logs del account sin errores, warnings ni trazas de Groq/key.
- [ ] Dump de verificación posterior guardado fuera del docroot.

> Si se creó un ticket de prueba (`T0753`), eliminarlo desde la base con
> phpMyAdmin y dejar `contador_tickets.ultimo = 752` antes de entregar, o
> registrarlo como ticket real si el usuario lo quiere conservar.

---

## 12. Seguridad: qué NO subir y qué borrar

- **No subir** `tickets_final.csv`, `inferencia de datos/`, `docs/`, `tests/`,
  `docker/`, `docker-compose.yml`, `.env`, `.git/`, `.opencode/` ni ningún
  `*.md`.
- **No dejar `tickets_import.sql` en el docroot.** Si se subió temporalmente a
  una carpeta del servidor (incluso fuera de `public_html`), **borrarlo
  inmediatamente después de importar**. Tampoco dejar el ZIP ni dumps en el
  docroot.
- Si se importó `sql/schema.sql` / `sql/seed.sql` y se quiere el docroot mínimo,
  borrar la carpeta `sql/` del servidor después de la verificación (no hace
  falta en runtime).
- **No compartir la API key de Groq** por chat, correo ni tickets; solo se pega
  en Configuración → IA. La anterior está revocada.
- **Cambiar los defaults** `<password-admin>` y `<password-viewer>` antes de permitir el uso.
  Contraseña mínima 8 caracteres; usar contraseñas largas y únicas.
- No crear usuarios admin adicionales sin necesidad; el viewer no debe poder
  acceder a Configuración ni a Carga completa.
- No exponer el panel de phpMyAdmin ni el File Manager con sesiones compartidas;
  cerrar sesión de cPanel al terminar.
- No habilitar `display_errors` en producción aunque aparezca un error: mirar
  los logs del account.
- Verificar con el navegador que `/sql/`, `/storage/`, `/inc/`, `/cron/`,
  `/cron/auto_close_tickets.php`, `/inc/config.local.php`, `/docs/`, `/tests/`,
  `/.env` y `/tickets_final.csv` devuelven **403/404**.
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
  el hosting**: se corre en Docker local con `--emit-sql` y el SQL resultante se
  importa desde la máquina local. Si phpMyAdmin limita el tamaño de archivo, usar
  la carpeta temporal fuera del docroot del paso 7.
- **Con terminal/cPanel Terminal (opcional):** se puede ejecutar el importador
  en el servidor si se suben temporalmente `tickets_final.csv` y
  `sql/import_csv.php` a una carpeta fuera del docroot y se cuenta con PHP CLI
  8.1+. Antes, exportar `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` y
  `DB_PASSWORD` con los valores reales de cPanel: los defaults del importador
  apuntan al contenedor Docker (`db`, `tkt`, ...). Probar primero
  `php import_csv.php --file=... --dry-run` y recién después la importación real.
  Es una alternativa al paso 7: si se usa, se omite la importación por
  phpMyAdmin pero **no** las consultas de verificación. Exige borrar el CSV y el
  SQL temporales al terminar. Revisar la versión de PHP del CLI (puede diferir
  de la del sitio).
- **MySQL/MariaDB con `utf8mb4` viejo:** si phpMyAdmin muestra errores de
  collation al importar, verificar que la base creada use
  `utf8mb4_unicode_ci`; el esquema y el SQL emitido usan `utf8mb4`.
- **cPanel con prefijo en los nombres de base/usuario:** el `${prefijo}_`
  que agrega cPanel se copia tal cual en `config.local.php`; no renombrar la
  base a mano desde phpMyAdmin.

---

## 14. Checklist final imprimible

**Proyecto:** tkt Mady · **Sitio:** https://tkt.diyorio.com.ar ·
**Fecha:** ____________ · **Responsable:** ____________

**Preparación**

- [ ] Requisitos verificados (PHP 8.1+, pdo_mysql, curl, mbstring, zip o fallback)
      y ruta del PHP CLI del cron confirmada (`php -v`).
- [ ] ZIP generado sin CSV, inferencia, docs, tests, docker, secretos ni SQL local;
      incluye `cron/`.
- [ ] `storage/tickets_import.sql` generado con `--emit-sql` y
      **`--resueltos-a-cerrados`**, 0 errores de fila.
- [ ] *(Solo base v1 existente)* Backup previo + `2026_11_28_tickets_abm.sql` +
      `2026_11_28_resueltos_a_cerrados.php` (dry-run y real, segunda corrida 0).

**Base y archivos**

- [ ] Base + usuario creados en cPanel con contraseña fuerte y ALL PRIVILEGES.
- [ ] Docroot del subdominio confirmado en cPanel → Subdomains.
- [ ] ZIP extraído en la raíz del docroot; permisos 755 / 644 / storage 775.
- [ ] `inc/config.local.php` creado con `production`, `debug=false`, URL y DB.
- [ ] Importado en orden: `schema.sql` → `seed.sql` → `tickets_import.sql`.
- [ ] Verificación producción: **752 / 749 Cerrado / 3 Pendiente / 0 Resuelto /
      contador 752 / T0753 / 27 / 13 / 30 / 10**. (Local: 755 / 749 / 6 / 0 /
      755.) Sin comentarios masivos ni fechas programadas residuales.

**Acceso y seguridad**

- [ ] Login admin y viewer OK; contraseñas de fábrica cambiadas en ambos.
- [ ] API key nueva de Groq cargada; modelos actualizados; conexión probada.
- [ ] Carga rápida sin key/modelo/debug; key enmascarada en Configuración.
- [ ] AutoSSL activo, HTTP → HTTPS, sin contenido mixto.
- [ ] `.htaccess` activo: 403 en inc, sql, storage, tests, docs, **cron**, .env, CSV.
- [ ] `display_errors=0`, `log_errors=1`, zona `America/Argentina/Buenos_Aires`.
- [ ] SQL temporal y ZIP borrados del servidor; CSV/inferencia nunca subidos.

**Operación**

- [ ] Cron diario `5 0 * * * /usr/local/bin/php /home/USUARIO/DOCROOT/cron/auto_close_tickets.php`
      configurado y probado con `--dry-run` (exit 0, sin errores).
- [ ] Fallback al login verificado: `storage/auto_close.lock` con la fecha de hoy;
      segundo login del día no cierra nada; `auto_close.log` sin errores.
- [ ] Backup diario de DB y semanal de archivos programados, fuera del docroot.
- [ ] Dump previo al deploy guardado; procedimiento de rollback conocido.
- [ ] Smoke completo: dashboard (sin tabla/export), **Tickets** (tabla, filtros,
      modal, comentarios, resolver/cerrar/reabrir/cancelar), export XLSX/CSV,
      cargas, config, roles, mobile, dark/light y logs sin errores.
- [ ] Ticket de prueba (si se creó) eliminado, comentarios/historial limpios y
      contador dejado en 752; Cerrado sigue en 749.

**Firma de aceptación:** ______________________________________
