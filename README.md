<p align="center">
  <img src="assets/img/mark.svg" alt="tkt Mady" width="96">
</p>

<h1 align="center">tkt Mady</h1>

<p align="center">
  <strong>Gestión de tickets simple, rápida y sin vueltas.</strong><br>
  Para equipos chicos que necesitan registrar, seguir y cerrar pedidos sin pelear con la herramienta.
</p>

<p align="center">
  <img alt="PHP 8.1+" src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white">
  <img alt="MariaDB" src="https://img.shields.io/badge/MariaDB-MySQL-003545?logo=mariadb&logoColor=white">
  <img alt="Sin frameworks" src="https://img.shields.io/badge/frontend-vanilla-111?logo=javascript&logoColor=F7DF1E">
  <img alt="IA opcional" src="https://img.shields.io/badge/IA-opcional-ff6b35">
</p>

---

## ¿Qué es?

**tkt Mady** es una aplicación web para gestionar tickets de soporte de punta a punta: desde que entra un pedido hasta que se resuelve y se cierra.

La idea es simple: **cargar un ticket tiene que ser más rápido que anotarlo en un papel**. Sin menús escondidos, sin configuraciones infinitas y sin depender de un servicio externo para lo básico.

La IA está para **ayudar**, no para decidir: sugiere categorías y prioridades, y corrige la ortografía de los comentarios. Vos siempre tenés la última palabra. Si no configurás una API key, la app funciona igual.

---

## Inicio rápido con Docker

Requisitos: **Docker** y **Docker Compose v2**. No hace falta PHP, MySQL ni Composer en el host.

```bash
git clone https://github.com/Marcosdiyorio/tkt_mady.git
cd tkt_mady

cp .env.example .env
docker compose up -d --build

# Inicializar la base (schema + catálogos de ejemplo)
docker compose exec -T db mariadb -utkt -ptktpass tkt_mady < sql/schema.sql
docker compose exec -T db mariadb -utkt -ptktpass tkt_mady < sql/seed.sql

# Verificar que todo esté sano
docker compose exec -T web php tests/health.php
```

Abrí **http://127.0.0.1:8090** y entrá con una de las cuentas de demo:

| Usuario | Clave | Rol |
|---|---|---|
| `admin` | `admin123` | Administrador |
| `viewer` | `viewer123` | Visualizador |

> **Son credenciales públicas de demo.** Cambialas desde **Configuración → Usuarios** apenas montes la app, y siempre antes de exponerla.

La base local queda en `127.0.0.1:3307`. La web en `http://127.0.0.1:8090`.

### ¿Qué trae el seed?

- **27 clientes de ejemplo:** `Empresa 01` … `Empresa 27`.
- **13 proveedores de ejemplo:** `Proveedor 01` … `Proveedor 13`.
- Categorías, subtipos, canales, prioridades y estados listos para usar.
- **Sin tickets:** el dashboard arranca vacío. La app funciona igual; los tickets se cargan desde la UI o con el importador.

El repositorio **no incluye datos reales de clientes ni tickets**. Si necesitás reiniciar la base local desde cero:

```bash
docker compose down -v   # borra el volumen local de MariaDB
docker compose up -d
# volver a importar schema.sql + seed.sql
```

---

## Funciones

| | |
|---|---|
| 📊 **Dashboard** | Tickets abiertos, creados, resueltos, tiempo de resolución en días hábiles, pulso diario, tops de clientes y categorías. |
| 🎫 **Tickets** | Lista con filtros, búsqueda, orden y detalle completo. |
| ⚡ **Carga rápida** | Escribís el pedido en texto libre y la IA propone categoría, subtipo, prioridad y un título. Todo editable. |
| 📝 **Carga completa** | Alta manual de tickets con todos los campos. |
| 💬 **Comentarios** | Seguimiento de cada ticket. Los comentarios se corrigen de ortografía y redacción antes de guardarse. |
| 🔄 **Workflow** | Resolver, cerrar, reabrir y cancelar. El cierre automático se calcula en días hábiles. |
| 🗂️ **Catálogos** | Clientes, categorías, subtipos, proveedores, canales, prioridades y estados. |
| 👥 **Usuarios y roles** | Administrador y visualizador, con permisos separados. |
| 🎨 **Apariencia** | Cuatro paletas y tema claro/oscuro. |
| 📤 **Export** | Excel `.xlsx` y CSV. |
| 🔒 **Privado** | La app no se indexa en buscadores. |

> Los clientes se desactivan, no se borran. Sus tickets históricos se conservan y se pueden editar o filtrar, pero no aparecen al cargar tickets nuevos.

---

## Cómo funciona

1. **Entra un pedido.** Lo cargás a mano o pegás el texto y dejás que la IA lo ordene.
2. **Se revisa y se guarda.** La sugerencia es editable: nada se guarda sin que lo confirmes.
3. **Se sigue y se cierra.** Comentarios, resolución y cierre automático cuando corresponde.

---

## IA (opcional)

La app funciona sin IA. Para habilitarla:

1. Entrá como `admin`.
2. Abrí **Configuración → IA** desde el engranaje del header.
3. Pegá una API key de Groq, elegí el modelo y probá la conexión.

La key se guarda en la base (`config_ia`), **no en el repositorio**. Sin key se desactivan las sugerencias y la corrección de comentarios; el resto funciona igual.

Para desarrollo sin key, agregá en `.env`:

```text
GROQ_FAKE=1
```

---

## Tests

Verificación básica:

```bash
docker compose exec -T web php tests/health.php
docker compose exec -T web php -l carga_rapida.php
```

Tests puntuales que corren con el seed limpio:

```bash
docker compose exec -T web php tests/login_test.php
docker compose exec -T web php tests/client_picker_test.php
docker compose exec -T web php tests/groq_test.php
docker compose exec -T web php tests/xlsx_test.php
```

La suite integral (`bash tests/run_all.sh`) asume un **snapshot con los 752 tickets** del proyecto original. En un clone limpio no va a pasar ese preflight; usá los tests puntuales o cargá un snapshot propio.

### Importar tickets desde CSV

El importador es CLI y espera el formato de `docs/contratos.md` § 2.4. Copiá el CSV a la raíz del repo (queda montado en el contenedor):

```bash
docker compose exec -T web php sql/import_csv.php --file=/var/www/html/tickets.csv --dry-run
docker compose exec -T web php sql/import_csv.php --file=/var/www/html/tickets.csv --emit-sql=/var/www/html/storage/tmp/import.sql
docker compose exec -T db mariadb -utkt -ptktpass tkt_mady < storage/tmp/import.sql
```

El repo no incluye `tickets_final.csv`.

---

## Producción

1. Subí la app a un hosting con **PHP 8.1+** y MySQL/MariaDB (también corre en cPanel/FTP).
2. Copiá `inc/config.example.php` a `inc/config.local.php` y completá:
   - `env = production`
   - `debug = false`
   - URL pública
   - Datos de la base
3. Importá `sql/schema.sql` y `sql/seed.sql`.
4. Entrá como `admin`, cambiá la clave de demo y creá/ajustá los usuarios reales.
5. Activá HTTPS y programá backups.

No hace falta cron: el cierre automático corre una vez por día al iniciar sesión. Si querés, podés agregar el cron de `cron/auto_close_tickets.php`.

---

## Seguridad

- Roles, sesiones, CSRF y límite de intentos de login.
- **No indexable:** `robots.txt`, `X-Robots-Tag` y meta `noindex` en todas las pantallas.
- Los datos quedan en tu base.
- Groq recibe texto **solo** cuando usás una función de IA (sugerencia o corrección de comentarios). Si la API falla, se guarda el texto original.
- La corrección de comentarios intenta hasta 3 veces; si no puede, no bloquea el guardado.
- **No versionar** `.env` ni `inc/config.local.php`. Las claves reales viven en el gestor de contraseñas.
- Las cuentas `admin`/`viewer` del seed son de demo: cambialas antes de exponer la app.

---

## Stack

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.1+ con PDO |
| Base de datos | MariaDB / MySQL |
| Frontend | HTML, CSS y JavaScript vanilla |
| IA | Groq (opcional) |
| Desarrollo local | Docker + Docker Compose |
| Producción | Cualquier hosting con PHP 8.1+ y MySQL/MariaDB |

Sin frameworks, sin CDN y sin dependencias de frontend.

---

## Estructura

```text
api/        endpoints JSON
assets/     CSS, JS, fuentes e imágenes
cron/       cierre automático opcional por CLI
docs/       contrato, plan, diseño y documentación
inc/        lógica de la aplicación
sql/        esquema, seed, migraciones e importador
storage/    cache, logs y temporales
tests/      verificaciones
views/      parciales de interfaz
```

---

## Problemas comunes

| Síntoma | Causa / solución |
|---|---|
| `docker compose up` falla con puerto ocupado | Cambiá `8090:80` o `3307:3306` en `docker-compose.yml`. |
| Error de conexión a la base | Esperá el healthcheck de MariaDB (`docker compose ps`) y revisá `.env`. |
| El import de `schema.sql` falla con “table already exists” | La base ya estaba inicializada. Reiniciá el volumen o usá una base vacía. |
| No aparece la IA | Falta la API key en **Configuración → IA**, o `GROQ_FAKE` está desactivado. |
| El export baja CSV en vez de XLSX | Falta la extensión `zip` en PHP; la app cae sola a CSV UTF-8. |

---

<p align="center">
  <strong>Menos clics, menos ruido, más tickets resueltos.</strong>
</p>
