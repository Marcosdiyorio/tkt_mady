# Registro de fallas — tkt Mady

**Regla:** toda cosa que no anda se registra acá, **aunque se haya corregido**.
No se borran entradas. El objetivo es que no se repita y que quede evidencia
para revisar después.

## Política de intentos

- **Máximo 3 intentos por WP.**
- Intento 1: subagente `implementador` (`opencode-go/hy4-flash-free#high`).
- Intento 2: mismo agente, con el error exacto y los archivos involucrados.
- Intento 3: subagente `general` con `opencode-go/beam-free#high`, mismo paquete
  + historial de fallos.
- Después del 3.º fallo: el WP queda **BLOQUEADO**. No hay 4.º intento.
- El orquestador puede hacer un fix de integración propio, pero lo registra como
  `FIX-ORQUESTADOR` y no lo cuenta como intento de subagente.
- Un WP bloqueado no frena los WPs independientes. Al final se reporta.

## Qué registrar

- Fecha y hora.
- WP e intento (1/2/3).
- Agente y modelo.
- Sesión del subagente (si está disponible).
- Síntoma en una línea.
- Comando que falló.
- Salida de error relevante (recortada, sin secretos).
- Archivos involucrados.
- Acción tomada (retry, cambio de modelo, fix del orquestador, bloqueo).
- Estado final (`CORREGIDO`, `BLOQUEADO`, `PENDIENTE`).

## Plantilla

```markdown
### F-000 · WP-XX · Intento N · 2026-11-23 10:00

- **Agente/modelo:** implementador / hy4-flash-free#high
- **Sesión:** ses_...
- **Síntoma:** ...
- **Comando:** `...`
- **Error:**
  ```text
  ...
  ```
- **Archivos:** ...
- **Acción:** ...
- **Estado:** CORREGIDO | BLOQUEADO | PENDIENTE
```

## Fallas registradas

No hay fallas registradas al iniciar la ejecución.
