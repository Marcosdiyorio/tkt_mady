---
description: Ejecuta el plan completo de tkt Mady con subagentes free y registro de fallas
agent: orquestador
---

Ejecutá el plan de **tkt Mady** de punta a punta, sin preguntar entre work
packages. Si `$ARGUMENTS` no está vacío, limitate a ese WP u oleada; si está
vacío, corré todo lo que esté `PENDIENTE` en `docs/estado.md` (ignorá los
`PENDIENTE-USUARIO`, en particular WP-61).

## Reglas de la corrida

- Leé `AGENTS.md`, `docs/plan.md`, `docs/contratos.md`, `docs/estado.md`,
  `docs/fallas.md` y `docs/prompts/wp.md`.
- **v2:** leé `docs/plan.md` § 9 y `docs/contratos.md` § 12 (Tickets/ABM/cierre
  automático, WP-70..76).
- **v3:** leé `docs/plan.md` § 10, `docs/contratos.md` § 13 y
  `docs/design-brief.md` (rediseño UX/UI, WP-80..86).
- **v4:** leé `docs/plan.md` § 11, `docs/contratos.md` § 14,
  `docs/paletas.md` y `docs/design-brief.md` § 2.4 (WP-90..95). Si el pedido no
  aclara versión, ejecutá primero lo `PENDIENTE` de v4 (WP-90..95); no repitas
  v1–v3.
- Verificá Gate 0 antes de empezar. **No repitas WP-00 ni WP-01.**
- Antes de WP-70, hacé backup de la base:
  `docker compose exec -T db mariadb-dump -utkt -ptktpass tkt_mady > storage/backups/tkt_mady_2026-11-28.sql`.
- Antes de WP-80, prepará las fuentes locales de `docs/design-brief.md`; si no
  hay red, usá fallbacks y dejalo registrado.
- Antes de WP-92, hacé backup de la base:
  `docker compose exec -T db mariadb-dump -utkt -ptktpass tkt_mady > storage/backups/tkt_mady_2026-11-28_pre_v4.sql`.
  La migración v4 solo crea `config_apariencia`; no toca tickets ni catálogos.
- La suite PHP está pausada por datos reales del usuario. **No corras
  `run_all.sh` sobre `tkt_mady` vivo**; usá una DB de test/snapshot. Para v3
  corré `php -l`, smoke HTTP y QA visual.
- Delegá cada WP al subagente `implementador` con el paquete de tarea.
- **Máximo 3 intentos por WP.** Intento 1 y 2 con `implementador`; intento 3 con
  `general` + `opencode-go/beam-free#high`. Después del 3.º fallo: `BLOQUEADO`,
  no reintentes, seguí con WPs independientes.
- Registrá **cada falla** en `docs/fallas.md` (aunque se corrija) con fecha, WP,
  intento, agente/modelo, sesión, síntoma, comando, error, archivos y acción.
- Revisá diff, corré `php -l` y los tests del WP. Si pasan, commit
  `wp-XX: <resumen>` y actualizá `docs/estado.md`.
- Un solo dueño por archivo. No paralelices WPs que comparten archivos.
- **v4:** WP-90..93 tienen archivos disjuntos y pueden ir en paralelo; si dudás,
  serializá 90 → 91 → 92 → 93 → 94 → 95. WP-94 y WP-95 van al final.
- En v4, la apariencia se prueba en login y header (`data-palette`), y los bugs
  de navegación/IA se verifican con una request de IA en curso y con 5 primeros
  clics en contextos nuevos. No los tapes con reintentos automáticos.
- No despliegues a producción. WP-75 actualiza el instructivo; WP-61 queda
  pendiente hasta que el usuario pase FTP/acceso.
- Si falta la API key de Groq, usá `GROQ_FAKE=1` y dejá la nota; no bloquees.
- No toques `inferencia de datos/` ni `tickets_final.csv` salvo WP-50.
- No borres entradas de `docs/fallas.md`.

## Al terminar

1. Actualizá `docs/estado.md`.
2. No corras la suite completa sobre `tkt_mady` vivo. Si hay DB de test/snapshot,
   corré `docker compose exec -T web bash tests/run_all.sh` contra esa DB; si no,
   `php tests/health.php` + las pruebas puntuales del WP + QA visual.
3. Entregá un informe con:
   - WPs OK, bloqueados y pendientes.
   - Tests y resultados.
   - Fallas registradas.
   - Pendientes del usuario (key nueva, FTP, versiones de hosting).
   - Próximo paso concreto.

Meta: ejecución desatendida, cero fallas; si aparecen, documentadas y sin
superar los 3 intentos por WP.
