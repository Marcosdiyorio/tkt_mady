# Estado de ejecución — tkt Mady

**Última actualización:** 2026-11-24 (oleada 1 completada)
**Gate actual:** Gate 1 — **DONE**
**Próximo WP:** WP-12b, WP-20 y WP-21 (oleada 2)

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
| WP-10 | Schema + seed | OK | 1 | 869e9bb | 12 tablas, seed verificado |
| WP-50 | Importador 752 | OK | 1 | a7fb481 | 752 tickets, contador 752 |
| WP-11 | Librerías core | OK | 1 | a5699e2 | 44/44 checks; F-001 |
| WP-12a | Design system + UI kit | OK | 1 | 092e020 | 360–1440 sin overflow |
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
2026-11-24 · WP-10 · OK · commit 869e9bb · schema + seed (27/10/30/13/5/3/7)
2026-11-24 · WP-11 · OK · commit a5699e2 · core libs; F-001 corregida
2026-11-24 · WP-12a · OK · commit 092e020 · design system + UI kit
2026-11-24 · WP-50 · OK · commit a7fb481 · 752 tickets + SQL de deploy
```

## Pendientes del usuario

1. Revocar la API key de Groq que estaba en el mockup y generar una nueva.
2. Pasar credenciales FTP / acceso cPanel cuando se llegue a WP-61.
3. Confirmar versión de PHP/MariaDB del hosting (no bloquea el desarrollo).
