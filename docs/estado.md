# Estado de ejecución — tkt Mady

**Última actualización:** 2026-11-23 (fundaciones)
**Gate actual:** Gate 0 — **DONE**
**Próximo WP:** WP-10 (schema + seed)

## Leyenda

- `PENDIENTE` — no iniciado.
- `EN CURSO` — delegado en este momento.
- `OK` — aceptado, testeado y commiteado.
- `BLOQUEADO` — 3 intentos fallidos o dependencia rota; ver `docs/fallas.md`.
- `PENDIENTE-USUARIO` — requiere credenciales o acción del usuario (deploy).

## Work packages

| WP | Nombre | Estado | Intentos | Commit | Notas |
|---|---|---|---|---|---|
| WP-00 | Repo, limpieza, docs, redacción de key | OK | 0 | a046b99 | Fundaciones |
| WP-01 | Docker aislado + health | OK | 0 | a046b99 | PHP 8.3.37 / MariaDB 11.4.13 |
| WP-10 | Schema + seed | PENDIENTE | 0 | — | |
| WP-50 | Importador 752 | PENDIENTE | 0 | — | Depende de 10 |
| WP-11 | Librerías core | PENDIENTE | 0 | — | |
| WP-12a | Design system + UI kit | PENDIENTE | 0 | — | |
| WP-12b | Layout + app.js | PENDIENTE | 0 | — | Depende 11/12a |
| WP-20 | Login + roles | PENDIENTE | 0 | — | |
| WP-21 | Client picker | PENDIENTE | 0 | — | |
| WP-30 | Servicio de tickets + APIs | PENDIENTE | 0 | — | Crítico |
| WP-31 | Groq + modelos | PENDIENTE | 0 | — | |
| WP-40 | Carga rápida | PENDIENTE | 0 | — | |
| WP-41 | Carga completa | PENDIENTE | 0 | — | |
| WP-42 | Dashboard | PENDIENTE | 0 | — | |
| WP-43a | XLSX writer | PENDIENTE | 0 | — | |
| WP-43b | Export | PENDIENTE | 0 | — | Depende 43a |
| WP-44 | Config IA | PENDIENTE | 0 | — | |
| WP-45 | Config catálogos | PENDIENTE | 0 | — | |
| WP-46 | Config usuarios + sistema | PENDIENTE | 0 | — | |
| WP-51 | Tests | PENDIENTE | 0 | — | |
| WP-52 | Seguridad | PENDIENTE | 0 | — | |
| WP-53 | QA visual | PENDIENTE | 0 | — | |
| WP-60 | Deploy docs | PENDIENTE | 0 | — | |
| WP-61 | Smoke productivo | PENDIENTE-USUARIO | 0 | — | Requiere FTP/acceso |

## Entorno verificado

- `docker compose ps`: `tktmady-web-1` y `tktmady-db-1` healthy.
- Web: `http://127.0.0.1:8090` responde 200 con placeholder.
- DB: MariaDB 11.4.13, base `tkt_mady` y `tkt_mady_test`.
- Extensiones: `pdo_mysql`, `curl`, `mbstring`, `zip`, `json`, `session`.
- `tests/health.php`: DB OK, storage escribible, extensiones OK.
- `.htaccess`: 403 en `docs/`, `tickets_final.csv`, `inc/`, `tests/`,
  `docker-compose.yml`.
- Key de Groq redactada; no hay API keys de Groq en el árbol versionado.

## Bitácora del orquestador

Agregar una línea por WP aceptado:

```text
2026-11-23 · WP-00 · OK · commit a046b99 · repo + docs + limpieza
2026-11-23 · WP-01 · OK · commit a046b99 · Docker healthy + health.php
```

## Pendientes del usuario

1. Revocar la API key de Groq que estaba en el mockup y generar una nueva.
2. Pasar credenciales FTP / acceso cPanel cuando se llegue a WP-61.
3. Confirmar versión de PHP/MariaDB del hosting (no bloquea el desarrollo).
