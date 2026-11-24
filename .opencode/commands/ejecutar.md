---
description: Ejecuta el plan completo de tkt Mady con subagentes free y registro de fallas
agent: orquestador
---

Ejecutá el plan de **tkt Mady** de punta a punta, sin preguntar entre work
packages. Si `$ARGUMENTS` no está vacío, limitate a ese WP u oleada; si está
vacío, corré todo lo que esté `PENDIENTE` en `docs/estado.md`.

## Reglas de la corrida

- Leé `AGENTS.md`, `docs/plan.md`, `docs/contratos.md`, `docs/estado.md`,
  `docs/fallas.md` y `docs/prompts/wp.md`.
- Verificá Gate 0 antes de empezar. **No repitas WP-00 ni WP-01.**
- Delegá cada WP al subagente `implementador` con el paquete de tarea.
- **Máximo 3 intentos por WP.** Intento 1 y 2 con `implementador`; intento 3 con
  `general` + `opencode-go/beam-free#high`. Después del 3.º fallo: `BLOQUEADO`,
  no reintentes, seguí con WPs independientes.
- Registrá **cada falla** en `docs/fallas.md` (aunque se corrija) con fecha, WP,
  intento, agente/modelo, sesión, síntoma, comando, error, archivos y acción.
- Revisá diff, corré `php -l` y los tests del WP. Si pasan, commit
  `wp-XX: <resumen>` y actualizá `docs/estado.md`.
- Un solo dueño por archivo. No paralelices WPs que comparten archivos.
- No despliegues a producción. WP-60 deja el instructivo; WP-61 queda pendiente
  hasta que el usuario pase FTP/acceso.
- Si falta la API key de Groq, usá `GROQ_FAKE=1` y dejá la nota; no bloquees.
- No toques `inferencia de datos/` ni `tickets_final.csv` salvo WP-50.
- No borres entradas de `docs/fallas.md`.

## Al terminar

1. Actualizá `docs/estado.md`.
2. Corré `docker compose exec -T web bash tests/run_all.sh` si existe.
3. Entregá un informe con:
   - WPs OK, bloqueados y pendientes.
   - Tests y resultados.
   - Fallas registradas.
   - Pendientes del usuario (key nueva, FTP, versiones de hosting).
   - Próximo paso concreto.

Meta: ejecución desatendida, cero fallas; si aparecen, documentadas y sin
superar los 3 intentos por WP.
