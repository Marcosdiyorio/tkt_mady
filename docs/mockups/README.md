# Mockups de referencia

Estos HTML son **referencia visual**, no código para copiar tal cual.

| Archivo | Pantalla | Notas |
|---|---|---|
| `dashboard.html` | Dashboard | Tabs, banner, filtros, KPIs, gráficos, tabla |
| `carga.html` | Carga completa | Tiene campos extra (SLA, asignado, importe, adjuntos) **fuera de alcance** |
| `cargarapida.html` | Carga rápida | Tiene selector de modelo, banner de key y debug: **NO implementar** |

## Reglas

- Marca visible: **tkt Mady** (no “HelpDesk · Tickets”).
- La API key fue redactada (`__GROQ_API_KEY__`). No usar el JS de Groq del mockup.
- Carga rápida **no** muestra modelo, key, aviso de prueba ni respuesta cruda.
- Configuración no tiene mockup: se diseña con el mismo sistema visual.
- Los campos extra de `carga.html` no se implementan en v1.
- Los colores/tokens se extraen a `assets/css/style.css`; no duplicar CSS.
