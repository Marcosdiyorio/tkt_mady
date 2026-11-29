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

La IA está para **ayudar**, no para decidir: sugiere categorías y prioridades, y corrige la ortografía de los comentarios. Vos siempre tenés la última palabra.

---

## ¿Por qué es simple?

- **Simple de usar:** pocas pantallas, formularios cortos y todo lo importante a la vista.
- **Simple de mantener:** PHP + MariaDB, CSS y JavaScript vanilla. Sin frameworks, sin build, sin dependencias raras.
- **Simple de entender:** una sola app, código chico y directo.
- **Simple de desplegar:** funciona en un hosting común con PHP y MySQL.
- **La IA es opcional:** si no configurás una API key, la app sigue funcionando igual.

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

## ¿Cómo funciona?

1. **Entra un pedido.** Lo cargás a mano o pegás el texto y dejás que la IA lo ordene.
2. **Se revisa y se guarda.** La sugerencia es editable: nada se guarda sin que lo confirmes.
3. **Se sigue y se cierra.** Comentarios, resolución y cierre automático cuando corresponde.

---

## Stack

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.1+ con PDO |
| Base de datos | MariaDB / MySQL |
| Frontend | HTML, CSS y JavaScript vanilla |
| IA | Groq (opcional) |
| Desarrollo local | Docker + Docker Compose (opcional) |

Sin frameworks, sin CDN y sin dependencias de frontend.

---

## Puesta en marcha

### Con Docker

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec -T web php tests/health.php
```

La app queda en `http://127.0.0.1:8090`.

### Base de datos

En una base vacía, importá en orden:

```text
sql/schema.sql
sql/seed.sql
```

El `seed` crea los catálogos con **clientes y proveedores de ejemplo** (`Empresa 01`…`Empresa 27`, `Proveedor 01`…`Proveedor 13`) y dos usuarios de ejemplo. **Revisá `sql/seed.sql` y cambiá las contraseñas antes de usar la app.**

### Producción

1. Subí la app a un hosting con PHP 8.1+ y MySQL/MariaDB.
2. Creá `inc/config.local.php` a partir de `inc/config.example.php` con:
   - `env = production`
   - `debug = false`
   - URL pública
   - Datos de la base
3. Importá `sql/schema.sql` y `sql/seed.sql`.
4. Entrá como administrador y cambiá las claves.
5. Listo. No hace falta configurar cron: el cierre automático corre al iniciar sesión.

### IA (opcional)

1. Entrá como administrador.
2. Abrí **Configuración → IA** desde el engranaje del header.
3. Pegá una API key de Groq, elegí el modelo y probá la conexión.

Sin key, la app funciona igual: solo se desactivan las sugerencias y la corrección de comentarios.

---

## Privacidad y seguridad

- Roles, sesiones, CSRF y límite de intentos de login.
- **No indexable:** `robots.txt`, `X-Robots-Tag` y meta `noindex` en todas las pantallas.
- Los datos quedan en tu base.
- Groq recibe texto **solo** cuando usás una función de IA (sugerencia o corrección de comentarios). Si la API falla, se guarda el texto original.
- La corrección de comentarios intenta hasta 3 veces; si no puede, no bloquea el guardado.

---

## Estructura

```text
api/        endpoints JSON
assets/     CSS, JS, fuentes e imágenes
inc/        lógica de la aplicación
views/      parciales de interfaz
sql/        esquema, seed y migraciones
cron/       cierre automático opcional por CLI
tests/      verificaciones
```

---

<p align="center">
  <strong>Menos clics, menos ruido, más tickets resueltos.</strong>
</p>
