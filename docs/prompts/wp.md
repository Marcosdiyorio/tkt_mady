# Paquete de tarea para el subagente

Copiar y completar. Mantenerlo corto: el subagente tiene contexto fresco y no
necesita todo el proyecto.

```text
WP: <ID> — <nombre>
Proyecto: tkt Mady (PHP 8.3 + MariaDB, Docker, sin frameworks).
Leé: AGENTS.md, docs/plan.md (tu WP), docs/contratos.md (secciones indicadas).

Objetivo:
<1-3 líneas>

Archivos exclusivos (crear/editar SOLO estos):
- <archivo 1>
- <archivo 2>

Contrato relevante:
<pegar solo las secciones necesarias de docs/contratos.md>

Dependencias ya disponibles:
- <archivos/tablas/funciones que puede usar>

Tareas:
1. ...
2. ...
3. ...

Verificación obligatoria:
- docker compose exec -T web php -l <archivos>
- docker compose exec -T web php tests/health.php
- <test específico>

Done:
- <criterio 1>
- <criterio 2>

Reglas:
- No toques otros archivos.
- No git, no instalar, no cambiar schema, no exponer secretos.
- Si algo es ambiguo, elegí lo conservador y anotalo.
- Si te bloqueás, devolvé BLOQUEADO con el error exacto; no inventes.

Reporte:
- Estado (OK/PARCIAL/BLOQUEADO)
- Archivos
- Comandos + salida
- Decisiones/supuestos
- Riesgos/pendientes
```
