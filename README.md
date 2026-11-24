# tkt Mady

Gestor de tickets de soporte en PHP 8 + MariaDB/MySQL, sin frameworks. Reemplaza el manejo actual en CSV.

- **Producto:** tkt Mady
- **Producción prevista:** https://tkt.diyorio.com.ar
- **Roles:** `admin` (admin) y `viewer` (viewer)
- **Pantallas:** Dashboard, Carga rápida (IA), Carga completa (admin), Configuración (admin)
- **IA:** Groq, configurada exclusivamente desde Configuración y guardada en la base
- **Export:** Excel `.xlsx` (con fallback CSV UTF-8 BOM)

## Estado

Proyecto en construcción por orquestación de subagentes. El plan, los contratos y el estado viven en:

- `docs/plan.md` — plan de ejecución por oleadas y work packages.
- `docs/contratos.md` — contratos técnicos obligatorios.
- `docs/estado.md` — avance y bloqueos.
- `docs/fallas.md` — registro de todo lo que no funciona.
- `docs/deploy.md` — despliegue en cPanel/FTP.

## Entorno local aislado (Docker)

No se instala PHP, MySQL ni Apache en el host.

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec web php -v
docker compose exec web php tests/health.php
```

- Web: http://127.0.0.1:8090
- Base: 127.0.0.1:3307 (solo loopback)
- DB de test: `tkt_mady_test`

Comandos útiles:

```bash
docker compose ps
docker compose logs -f web
docker compose exec web php -l index.php
docker compose down          # conserva la base
docker compose down -v       # BORRA la base; usar solo a propósito
```

## Usuarios iniciales

| Usuario | Rol | Password inicial |
|---|---|---|
| `admin` | admin | `admin123` |
| `viewer` | viewer | `viewer123` |

**Cambiar ambas contraseñas después del despliegue.**

## Seguridad

- La API key de Groq se carga desde **Configuración → IA** y se guarda en `config_ia`.
- No debe aparecer en el frontend, en Carga rápida ni en el repositorio.
- **Acción pendiente:** revocar la API key que estaba hardcodeada en el mockup
  `cargarapida.html` y generar una nueva.
- `tickets_final.csv` y `inferencia de datos/` son locales: no se versionan ni se
  despliegan. El importador genera un SQL para cargar los datos por phpMyAdmin.

## Estructura

Ver `docs/plan.md`. En resumen: app en la raíz (compatible con cPanel), `inc/`
para lógica, `api/` para endpoints, `assets/` para CSS/JS, `sql/` para esquema e
importación, `tests/` para verificación y `docs/` para el kit de orquestación.
