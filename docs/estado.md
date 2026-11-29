# Estado de ejecución — tkt Mady

**Última actualización:** 2026-11-29 (redacción de seguridad; producción v4.2)
**Gate actual:** Gates 9–12, 14–20, 21–26 y 27 — **DONE**; producción v4.2 operativa
**Próximo paso:** rotar claves de producción (viewer/admin), FTP, DB y Groq; evaluar repo privado; backups
**Estado local:** 755 tickets · 750 Cerrado · 0 Pendiente · 1 En curso · 3 Resuelto · 1 Cancelado
**Estado producción:** 758 tickets · 749 Cerrado · 7 Resuelto · 2 Cancelado · 0 abiertos · último T0758
**Nota de datos:** la producción es la fuente de verdad. La suite integral sigue pausada por su preflight de datos; correr sobre DB de test/snapshot.
**Brief v3/v4:** `docs/design-brief.md`.
**Paletas v4:** `docs/paletas.md`.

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
| WP-12b | Layout + app.js | OK | 1 | 4195271 | 27/27; F-002 |
| WP-20 | Login + roles | OK | 1 | 0a1fe73 | 24/24; curl OK |
| WP-21 | Client picker | OK | 1 | 6e94c66 | 22/22; F-003 |
| WP-30 | Servicio de tickets + APIs | OK | 1 | 50b5509 | 39/39; concurrencia 6 altas |
| WP-31 | Groq + modelos | OK | 1 | 8fa1d55 | 42/42; F-004 falso positivo |
| WP-40 | Carga rápida | OK | 1 | a89e387 | Flujo fake 16/16; F-005 |
| WP-41 | Carga completa | OK | 1 | 33d0500 | Admin 200 / viewer 403 |
| WP-42 | Dashboard | OK | 1 | 56b76a1 | 752, 3 pendientes, filtros |
| WP-43a | XLSX writer | OK | 1 | 64fb7b6 | 49/49; F-006 |
| WP-43b | Export | OK | 1 | 2ac96af | 39/39; XLSX/CSV |
| WP-44 | Config IA | OK | 1 | 71d4a67 | Key enmascarada + modelos |
| WP-45 | Config catálogos | OK | 1 | 7d860f2 | ABM + guardas; F-007 |
| WP-46 | Config usuarios + sistema | OK | 1 | 43b301f | Usuarios + panel |
| WP-51 | Tests | OK | 1 | 4f16bf7 | 13 suites, 0 fail |
| WP-52 | Seguridad | OK | 2 | 0ab2c65 | Sin críticos/altos; F-010/F-012 |
| WP-53 | QA visual | OK | 2 | db716c6 | 68 mediciones, 0 overflow; F-011/F-013 |
| WP-60 | Deploy docs | OK | 1 | bcde43e | cPanel/FTP/phpMyAdmin |
| WP-70 | Schema v2 + migración 749 + importer | OK | 1 | 600825d | 749 Cerrado / 6 Pendiente; F-014 |
| WP-70b | ABM estados: orden y bloqueo | OK | 1 | 0586cfe | 7 estados; F-015 |
| WP-71a | Workflow, comentarios, resolver/cerrar/reabrir | OK | 1 | c90c1d8 | 63/63; auto-cierre |
| WP-71b | Filtros/orden + update API | OK | 1 | 2076f7a | 60/60; orden/tabs/q |
| WP-72 | Tickets + nav + dashboard sin tabla | OK | 1 | 9f45166 | 755/6; dashboard sin tabla |
| WP-73 | APIs detalle/comentar/resolver/cerrar/reabrir | OK | 1 | ebb29f8 | 77/77; F-016/F-017 |
| WP-74 | Modal ABM | OK | 1 | a785f13 | + fix e2a5802; F-019 |
| WP-75 | Cron + fallback login + deploy | OK | 1 | ed15334 | 25/25; F-018 |
| WP-76a | Tests, suite v2 y regresión | OK | 1 | 5dc3da2 + fixes | 23 suites, 0 fail; F-020 |
| WP-76b | QA visual y seguridad v2 | OK | 2 | 843c3f7 | Docs §8/§7; F-021..F-023 |
| WP-80a | Fundación visual v3: fuentes/tokens/marca/UI kit | OK | 1 | abe785b | Capturas UI kit |
| WP-80b | Colores de catálogos v3 en DB/seed | OK | 1 | c879a8e | 7 estados + 3 prioridades |
| WP-81 | Shell/header/nav: engranaje y quitar Config del nav | OK | 1 | 5742bfe | 4/3 tabs; F-025/F-026 |
| WP-82a | Backend queries Dashboard v3 | OK | 1 | 1f0f5ea | 60/60; shapes |
| WP-82b | Dashboard v3: KPIs, pulso, filtros al pie | OK | 1 | 4f2764f | F-028/F-031 |
| WP-83 | Tickets v3: sin Acción, cliente, badge, restyle | OK | 1 | 6f7d4cb | 10 columnas; capturas |
| WP-84 | Restyle login/cargas/config/modales | OK | 1 | 78ea29d + 0ccdd46 | F-029/F-030 |
| WP-85 | QA visual/UX v3 y accesibilidad | OK | 2 | 9153d7e | 120+48 mediciones; F-032/F-033 |
| WP-86 | Deploy v3: fuentes/assets/colores/docs | OK | 1 | 9f44f74 | Bundle 336K; docs v3 |
| WP-90 | Dashboard v4: sin hero/barra, chip+Personalizar arriba, actividad con scroll | OK | 1 | 1660fe0 | 30/30; alturas 224/224/224 |
| WP-91 | Carga rápida v4: espaciado y ajuste a viewport | OK | 1 | cd250c2 + 1ebfc0e | 17/17; fix flex .field; 900/900 y 800/800 |
| WP-92 | Apariencia: Verde/Azul/Sepia/Mady + Configuración + DB | OK | 1 | 9fb524d | 20/20; schema 63/63; F-035 |
| WP-93 | Bugs: lock de sesión/navegación e IA al primer clic | OK | 1 | 061957f | 19/19 + 13/13; no-store |
| WP-94 | QA v4: paletas, viewports, primer clic y regresión | OK | 1 | 4babe0b + 1ebfc0e | 24/24; 5/5 primer clic; F-036/F-037 |
| WP-95 | Deploy/docs v4 | OK | 1 | a7a9cba | Bundle 346K; docs v4; F-038 |
| WP-96 | Cancelado como borrado lógico; admin solo en Tickets → Todos | OK | 1 | 0efe774 | 17/17; dashboard 64/64; export 42/42; F-040/F-041 |
| WP-61 | Smoke productivo | OK | 2 | release | Producción v4.2: 758 tickets, DNS/AutoSSL, IA real, feriados, noindex, clientes inactivos; smoke login/roles/API/export OK. Quedan backups y claves (usuario) |

## Entorno verificado

- `docker compose ps`: `tktmady-web-1` y `tktmady-db-1` healthy.
- Web: `http://127.0.0.1:8090` login 200; dashboard 200; admin 200; viewer 403 en admin.
- DB: MariaDB 11.4.13, `tkt_mady` y `tkt_mady_test`; **755 tickets, 749 Cerrado**; el resto cambia por uso (ver nota de datos arriba). Contador 755.
- Deploy histórico (CSV): 752 tickets, 749 Cerrado, 3 Pendiente, contador 752.
- Suite: `bash tests/run_all.sh` → **23 suites, 0 fail sobre snapshot previo**; smoke 53 OK. Después de las pruebas manuales del usuario, la suite se detiene en el preflight para no tocar datos reales. v4: health, layout 27, dashboard_view 30, carga_rapida 17, apariencia 20, session 19, navigation 13, schema 63, dashboard_queries 64, login 24, client_picker 22. v4.1: filters 63, export 42, cancelado_logico 17, tickets 42.
- QA visual: v1 68 + v2 30 página/ancho/tema + 20 modal; v3 120 página/ancho/tema + 48 modales; v4 24 escenarios + 12 QR, 0 overflow de página tras fixes.
- Seguridad: sin críticos/altos abiertos; v2 documentada en `docs/security-review.md` §7.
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
2026-11-24 · WP-12b · OK · commit 4195271 · layout; F-002 corregida
2026-11-24 · WP-20 · OK · commit 0a1fe73 · login/logout + roles
2026-11-24 · WP-21 · OK · commit 6e94c66 · picker; F-003 corregida
2026-11-24 · WP-30 · OK · commit 50b5509 · tickets/IDs/historial/filtros; 39/39
2026-11-24 · WP-31 · OK · commit 8fa1d55 · Groq fake/cache; 42/42; F-004
2026-11-24 · Router Config · OK · commit b4c31ed · router + tabs + CSS
2026-11-24 · WP-40 · OK · commit a89e387 · carga rápida; F-005
2026-11-24 · WP-41 · OK · commit 33d0500 · carga completa
2026-11-24 · WP-42 · OK · commit 56b76a1 · dashboard
2026-11-24 · WP-43a · OK · commit 64fb7b6 · XLSX; F-006
2026-11-24 · WP-44 · OK · commit 71d4a67 · Config IA
2026-11-24 · WP-45 · OK · commit 7d860f2 · Catálogos; F-007
2026-11-24 · WP-46 · OK · commit 43b301f · Usuarios/Sistema
2026-11-24 · Fix login · OK · commit a3db060 · F-008
2026-11-24 · Pruebas concurrentes · F-009 documentada
2026-11-24 · WP-43b · OK · commit 2ac96af · export XLSX/CSV; 39/39
2026-11-24 · WP-51 · OK · commit 4f16bf7 · 13 suites, 0 fail
2026-11-24 · WP-52 · OK · commit 0ab2c65 · security review; F-010/F-012
2026-11-24 · WP-53 · OK · commit db716c6 · QA visual; F-011/F-013
2026-11-24 · WP-60 · OK · commit bcde43e · deploy cPanel/FTP
2026-11-24 · Fix smoke · OK · commit 75f4fb9 · patrón de key real
2026-11-24 · Suite final · OK · 13 suites, 0 fail
2026-11-28 · Plan v2 · APROBADO · Tickets/ABM/cierre automático · WP-70..76 PENDIENTE
2026-11-28 · WP-70 · OK · commit 600825d · 749 Cerrado / 6 Pendiente; F-014
2026-11-28 · Datos locales · 755 tickets · 6 Pendiente · 0 Resuelto · 749 Cerrado
2026-11-28 · WP-70b · OK · commit 0586cfe · estados orden/bloqueo; F-015
2026-11-28 · WP-71a · OK · commit c90c1d8 · workflow; 63/63
2026-11-28 · WP-71b · OK · commit 2076f7a · filtros/orden/update API; 60/60
2026-11-28 · WP-72 · OK · commit 9f45166 · Tickets/nav/dashboard; 755/6
2026-11-28 · WP-73 · OK · commit ebb29f8 · APIs modal; 77/77; F-016/F-017
2026-11-28 · WP-75 · OK · commit ed15334 · cron/fallback/deploy; 25/25; F-018
2026-11-28 · WP-74 · OK · commit a785f13 + e2a5802 · modal ABM; F-019
2026-11-28 · WP-76a · OK · commits 5dc3da2/6870a93/1fd26bd · suite 23/0; F-020
2026-11-28 · WP-76b · OK · docs QA/seguridad v2; F-021/F-022/F-023
2026-11-28 · v2 local · COMPLETA · 755/749/6/0 · suite 23/0 · WP-61 pendiente usuario
2026-11-28 · UI modal · OK · cabecera estado/cliente, un textarea, Resolver/Cancelar, footer único · harness 28/28
2026-11-28 · Datos de usuario · T0750/T0751/T0753 Resuelto · T0752 Cancelado · T0754 En curso · T0755 Pendiente · preservados
2026-11-28 · Suite integral · PAUSADA · preflight de datos; no revertir tickets reales
2026-11-28 · UI Tickets · OK · Reciente default, Personalizar modal/rojo, Exportar en barra, badge de abiertos
2026-11-28 · Plan v3 · LISTO · rediseño UX/UI completo · WP-80..86 PENDIENTE · brief visual en docs/design-brief.md
2026-11-28 · WP-80a · OK · commit abe785b · fuentes/tokens/marca/UI kit
2026-11-28 · WP-80b · OK · commit c879a8e · colores de catálogos
2026-11-28 · WP-81 · OK · commit 5742bfe · header/engranaje; F-025/F-026
2026-11-28 · WP-82a · OK · commit 1f0f5ea · queries dashboard; 60/60
2026-11-28 · WP-82b · OK · commit 4f2764f · dashboard v3; F-028/F-031
2026-11-28 · WP-83 · OK · commit 6f7d4cb · tickets v3
2026-11-28 · WP-84 · OK · commit 78ea29d + 0ccdd46 · restyle páginas; F-029/F-030
2026-11-28 · WP-85 · OK · commit 9153d7e · QA v3; F-032/F-033
2026-11-28 · WP-86 · OK · docs deploy/README · bundle tkt-mady-v3-app.zip
2026-11-28 · v3 local · COMPLETA · dashboard/tickets/header/páginas; WP-61 pendiente usuario
2026-11-28 · Deploy v3 · PARCIAL · GitHub `main` `edb3cdc` · FTP 90 archivos en `public_html/tkt` · falta `config.local.php`/DB
2026-11-28 · Plan v4 · LISTO · dashboard/carga rápida/apariencia/bugs · WP-90..95 PENDIENTE
2026-11-28 · WP-90 · OK · commit 1660fe0 · dashboard v4; 30/30
2026-11-28 · WP-91 · OK · commit cd250c2 + 1ebfc0e · carga rápida; fix flex; 17/17
2026-11-28 · WP-92 · OK · commit 9fb524d · apariencia 4 paletas; 20/20; F-035
2026-11-28 · WP-93 · OK · commit 061957f · sesión/IA; 19/19 + 13/13
2026-11-28 · WP-94 · OK · commit 4babe0b + 1ebfc0e · QA 24/24; 5/5 primer clic; F-036/F-037
2026-11-28 · WP-95 · OK · commit a7a9cba · deploy/docs v4; bundle 346K; F-038
2026-11-28 · v4 local · COMPLETA · dashboard/carga rápida/apariencia/bugs; WP-61 pendiente usuario
2026-11-28 · WP-96 · OK · commit 0efe774 · Cancelado lógico; admin solo en Todos; F-040/F-041
2026-11-28 · v4.1 local · COMPLETA · Cancelado fuera de dashboard/export; admin lo ve en Tickets → Todos
2026-11-28 · Producción v4.1 · PARCIAL · FTP · 94 archivos + `config.local.php` + 752 tickets · DNS/AutoSSL · smoke login/roles/API/export; falta key IA, backups y claves
2026-11-28 · Producción datos · OK · sync T0753–T0755 (+Proveedor 14, 3 comentarios, 17 historial) · T0750–T0752 resueltos, cierre 2026-12-02 · 755 tickets (749 C / 5 R / 1 EC)
2026-11-28 · Producción KPI · OK · resolución en días hábiles (sin sáb/dom) · T0750–T0752 con fecha = creación + 2 hábiles (18/19/24-11) · KPI 2,0 mediana / 1,8 media
2026-11-28 · Feriados · OK · API ArgentinaDatos con cache mensual en storage/cache · días hábiles sin sáb/dom/feriados · promedio /día hábil y antigüedad hábil · T0752 corregido a 25-11 (23-11 feriado)
2026-11-28 · Comentarios/SEO · OK · corrección Groq (3 intentos, fallback texto original) + noindex (robots.txt, X-Robots-Tag, meta) + README público reescrito
2026-11-28 · Fix desplegables · OK · `<select>` sin transition (regresión Chromium/Edge que cierra el popup) + assets con `?v=mtime` para evitar CSS/JS viejo
2026-11-28 · Fix IA comentarios · OK · texto plano + reasoning_effort low + max_tokens dinámico + guard 0.3–3.0 + backoff; toast con texto corregido · F-043
2026-11-28 · Fix clientes inactivos · OK · tickets conservan el cliente, no aparecen en altas, se editan sin cambiarlo y se filtran como "(inactivo)" · F-044
2026-11-28 · Cierre · OK · release v4.2 · commit/push GitHub · dev containers down; producción 758 tickets
2026-11-29 · Seguridad · OK · docs redactados (infra, credenciales y datos reales) + historia reescrita; rotar claves en producción
```

## Pendientes del usuario

1. ~~Groq~~ — **hecho**: la key está cargada en producción y la IA de
   sugerencias/corrección funciona.
2. **Backups** en cPanel y probar el rollback.
3. **Claves por defecto:** cambiar las contraseñas de fábrica del seed (admin y
   viewer) y rotar la contraseña de DB y FTP compartidas por chat. Los valores
   no se documentan en el repo.
4. **Tests integrales:** definir una DB de test/snapshot (la suite no debe
   correr sobre la base viva de producción).
5. **Cron:** no se usa. El cierre automático corre por el **fallback al login**
   (`ticket_auto_close_if_needed()`), una vez por día. El cron 00:05 queda
   opcional en `docs/deploy.md` § 9b.
6. **Producción:** v4.2 desplegada, **758 tickets**, DNS/AutoSSL OK, feriados
   de ArgentinaDatos con cache mensual, clientes inactivos corregidos y README
   público. No queda nada bloqueante de deploy.
