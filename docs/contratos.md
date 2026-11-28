# Contratos técnicos — tkt Mady

Este archivo es la fuente de verdad para todos los WPs. Si algo no está acá,
no se inventa: se consulta al orquestador.

---

## 1. Alcance

**Incluido:** login, roles, dashboard con filtros/gráficos/export, carga rápida
con Groq, carga completa admin, configuración IA + catálogos + usuarios,
importación de 752 tickets, export XLSX/CSV, entorno Docker, deploy cPanel.

**Excluido de v1:** asignado, SLA, importes, moneda, adjuntos, notas internas,
número de referencia, workflow de estados, multi-empresa, notificaciones,
historial de auditoría de configuración. No agregar campos ni pantallas.

---

## 2. Base de datos

### 2.1 DDL

```sql
CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('admin', 'viewer') NOT NULL,
    activo TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE config_ia (
    id TINYINT PRIMARY KEY DEFAULT 1,
    api_key VARCHAR(255) NULL,
    modelo VARCHAR(100) DEFAULT 'openai/gpt-oss-20b',
    prompt_sistema TEXT,
    temperatura DECIMAL(3,2) DEFAULT 0.20
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE clientes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) UNIQUE NOT NULL,
    activo TINYINT(1) DEFAULT 1,
    ultima_vez_usado TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categorias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) UNIQUE NOT NULL,
    activo TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subtipos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    categoria_id INT NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    activo TINYINT(1) DEFAULT 1,
    UNIQUE KEY uq_subtipo_categoria (categoria_id, nombre),
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE proveedores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) UNIQUE NOT NULL,
    activo TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE canales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) UNIQUE NOT NULL,
    activo TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prioridades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) UNIQUE NOT NULL,
    color_hex VARCHAR(7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE estados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) UNIQUE NOT NULL,
    es_final TINYINT(1) DEFAULT 0,
    color_hex VARCHAR(7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tickets (
    id VARCHAR(10) PRIMARY KEY,
    fecha DATE NOT NULL,
    hora TIME NOT NULL,
    cliente_id INT NOT NULL,
    categoria_id INT NOT NULL,
    subtipo_id INT NULL,
    proveedor_id INT NULL,
    canal_id INT NOT NULL,
    prioridad_id INT NOT NULL,
    estado_id INT NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    detalle TEXT,
    fecha_resolucion DATE NULL,
    cargado_por_ia TINYINT(1) DEFAULT 0,
    ia_confianza VARCHAR(20) NULL,
    ia_razon VARCHAR(255) NULL,
    creado_por INT NULL,
    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE RESTRICT,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE RESTRICT,
    FOREIGN KEY (subtipo_id) REFERENCES subtipos(id) ON DELETE SET NULL,
    FOREIGN KEY (proveedor_id) REFERENCES proveedores(id) ON DELETE SET NULL,
    FOREIGN KEY (canal_id) REFERENCES canales(id) ON DELETE RESTRICT,
    FOREIGN KEY (prioridad_id) REFERENCES prioridades(id) ON DELETE RESTRICT,
    FOREIGN KEY (estado_id) REFERENCES estados(id) ON DELETE RESTRICT,
    FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
    KEY idx_tickets_fecha (fecha),
    KEY idx_tickets_cliente (cliente_id),
    KEY idx_tickets_categoria (categoria_id),
    KEY idx_tickets_prioridad (prioridad_id),
    KEY idx_tickets_estado (estado_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE historial_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id VARCHAR(10),
    usuario_id INT,
    campo_modificado VARCHAR(50),
    valor_anterior TEXT,
    valor_nuevo TEXT,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_historial_ticket (ticket_id),
    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contador_tickets (
    id TINYINT PRIMARY KEY DEFAULT 1,
    ultimo INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO contador_tickets (id, ultimo) VALUES (1, 0);
```

`schema.sql` **no** crea la base ni hace `USE`; se importa sobre `tkt_mady`.

### 2.2 IDs

- Formato `T` + número con al menos 4 dígitos (`T0001`, `T0752`, `T10000`).
- Dentro de una transacción:
  1. `SELECT ultimo FROM contador_tickets WHERE id=1 FOR UPDATE`
  2. `UPDATE contador_tickets SET ultimo = ultimo + 1 WHERE id=1`
  3. `T` + `str_pad($nuevo, 4, '0', STR_PAD_LEFT)`
  4. `INSERT` del ticket
  5. `COMMIT`
- Si el insert falla, `ROLLBACK` (el contador vuelve).
- El importador deja `ultimo = 752`.

### 2.3 Seeds

**Usuarios** (bcrypt cost 12, hashes ya generados):

```text
admin / <password-admin>
$2y$12$w08h.Bv5whyx5ZR0Zdnb5.jj65K7J8icRBLvnQzCzZPlveU7FdyFi

viewer / <password-viewer>
$2y$12$q2ppVUSVfarsaaBpZcuZKuW4WRcXSROGbbtLvy78JepLIbLOISKlm
```

**Clientes (27):** Empresa 01, Empresa 02, Empresa 03, Empresa 04, Empresa 05, Empresa 06,
Empresa 07, Empresa 08, Empresa 09, Empresa 10, Empresa 11, Empresa 12, Empresa 13, Empresa 14,
Empresa 15, Empresa 16, Empresa 17, Empresa 18, Empresa 19, Empresa 20, Empresa 21,
Empresa 22, Empresa 23, Empresa 24, Empresa 25, Empresa 26,
Empresa 27.

**Categorías (10):** Logística, Reportes, Soporte, Gestión de Terceros, ABM,
Comercial, Consultoría, Infra, Cotización, Gestión de Documentación.

**Subtipos (30 filas; 22 nombres únicos):**

| Categoría | Subtipos |
|---|---|
| ABM | ABM, Gestión de plataforma |
| Comercial | Propuesta comercial |
| Consultoría | Relevamiento / Asesoramiento, Asesoramiento / Recomendación |
| Cotización | Presupuesto a proveedor |
| Gestión de Documentación | Documentación |
| Gestión de Terceros | Service terceros (proveedor externo), Coordinación / Seguimiento, Soporte SysAdmin (general), Correo / Bases de Datos, Telefonía IP / VOIP |
| Infra | Usuarios / ABM / Accesos, Soporte SysAdmin (general), VPN / Conectividad, Service terceros (proveedor externo), Instalación / Configuración, Telefonía IP / VOIP, Coordinación / Seguimiento, Soporte SysAdmin (cliente), Firewall / Seguridad |
| Logística | Envío / Retiro / Mensajería |
| Reportes | Coordinación / Seguimiento, Service terceros (proveedor externo), Informes / Reportes, Reportes |
| Soporte | Incidencias operativas, Service terceros (proveedor externo), Gestión de plataforma, Soporte |

**Proveedores (13):** Proveedor 01, Proveedor 02, Proveedor 03, Proveedor 04, Proveedor 05, Proveedor 06,
Proveedor 07, Proveedor 08, Proveedor 09, Proveedor 10, Proveedor 11, Proveedor 12,
Proveedor 13.

**Canales (5):** Web, Email, WhatsApp, Teléfono, Presencial.

**Prioridades:** Normal `#4f7cff`, Media `#f59e0b`, Alta `#ef4444`.

**Estados:** Pendiente `#8b5cf6` (no final), Planificado `#0ea5e9` (no final),
En curso `#f59e0b` (no final), En espera `#64748b` (no final),
Resuelto `#16a34a` (final), Cerrado `#475569` (final),
Cancelado `#ef4444` (final).

**config_ia:** `id=1`, key vacía, modelo `openai/gpt-oss-20b`, temperatura
`0.20`, prompt:

```text
Sos un asistente que clasifica tickets de soporte de una empresa de servicios de
impresión y TI. Recibís texto libre y devolvés SOLO un JSON válido.

Reglas de título:
- Formato "Acción en infinitivo — Nombre del cliente".
- Máximo 120 caracteres, sin punto final.
- Nunca escribas la palabra "Cliente" literal.

Reglas de detalle:
- Redacción profesional, clara, 1 a 3 oraciones.
- No copies literalmente el texto del operador.

Reglas de categoría:
- entregar/retirar/enviar/moto/mensajería/tóner/fusor/impresora → Logística
- falla/no anda/error/roto/incidencia/placa/rigs → Soporte
- informe/reporte/planilla/coordinación → Reportes
- cotizar/presupuesto/precio → Cotización
- alta/baja/modificación de usuarios o equipos → ABM
- propuesta/brochure/presentación → Comercial
- ART/documentación/acceso/ingreso → Gestión de Documentación
- service/reparación con tercero → Gestión de Terceros
- relevamiento/asesoramiento/consulta técnica → Consultoría
- red/VPN/conectividad/plataforma → Infra

Reglas de prioridad:
- urgente/ya/hoy/no funciona nada/parado → Alta
- mañana/cuando puedan → Media
- resto → Normal

Reglas de canal:
- Si el texto no menciona canal, usá "Web".

Devolvé únicamente el JSON, sin markdown ni explicación.
```

El servidor agrega un contrato fijo de claves y catálogos; el prompt editable no
puede romper el formato.

### 2.4 Mapeo del CSV

| CSV | DB |
|---|---|
| `id` | `tickets.id` (explícito) |
| `fecha` | `DATE` parseada `d/m/Y` |
| `hora` | `TIME` |
| `cliente` | `clientes.nombre` con alias |
| `categoria` | `categorias.nombre` |
| `subtipo` | `subtipos` de esa categoría |
| `canal` | `proveedores.nombre`; vacío → NULL |
| `prioridad` | `prioridades.nombre` |
| `estado` | `estados.nombre` |
| `fecha_resolucion` | `DATE` o NULL |
| `titulo` | `tickets.titulo` |
| `detalle` | `tickets.detalle` |
| `confianza` | `ia_confianza` normalizado; detalle en `ia_razon` |
| `fuente` | se ignora |

- `canal_id` = `Web` para todos los importados.
- `cargado_por_ia` = 0 en import.
- `creado_por` = id de `admin`.
- `ultima_vez_usado` del cliente = fecha/hora del ticket más reciente.
- Alias: `empresa 13→Empresa 13`, `empresa 09→Empresa 09`, `empresa 23→Empresa 23`,
  `empresa 22→Empresa 22`.
- Confianza: `Alta*` → `Alta`; `Media*` → `Media`; `Baja*` → `Baja`.
- Insertar con `INSERT IGNORE`/skip por ID; segunda corrida no duplica.
- Setear `contador_tickets.ultimo = 752`.

---

## 3. Autenticación, sesión y roles

- `session_name`: `TKTMADY_SESS`.
- Cookie: `HttpOnly`, `SameSite=Lax`, `Secure` si HTTPS.
- `session.use_strict_mode=1`; regenerar ID al login; destruir al logout.
- Timeout por inactividad: 2 horas.
- `require_login()`: carga el usuario desde DB por `$_SESSION['user_id']` con
  `activo=1`; si no existe, cierra sesión y redirige/401.
- `require_admin()`: 403 HTML o JSON según contexto.
- Roles: `admin` (admin) y `viewer` (viewer).
- Login throttle: 5 fallos por usuario+IP en 15 min, archivo
  `storage/login_throttle.json` con `flock`. Mensaje genérico.
- Passwords: `password_hash(..., PASSWORD_BCRYPT, ['cost'=>12])`.
  Nuevas contraseñas mínimo 8 caracteres.
- CSRF: token 32 bytes en sesión; campo `_csrf` o header `X-CSRF-Token`;
  comparar con `hash_equals`. Rotar al login. Todo POST lo exige.
- Logout: `logout.php`, POST con CSRF.
- Errores de login no revelan si el usuario existe.

---

## 4. API

Formato de error común:

```json
{"ok":false,"error":{"code":"validation","message":"Texto para el usuario","fields":{"campo":"detalle"}}}
```

Códigos HTTP: 400 validación, 401 sesión, 403 rol, 404 no encontrado, 409
conflicto, 422 datos, 429 límite, 502/504 Groq.

### 4.1 `POST /api/auth.php`

- Público. Acepta JSON o `application/x-www-form-urlencoded`.
- Campos: `username`, `password`, `_csrf`.
- Form: 303 a `dashboard.php` si OK; 303 a `index.php?error=1` si falla.
- JSON: `{ok:true, user:{id,username,rol}}` o error.
- No crear sesión si `activo=0`.
- Throttle y `session_regenerate_id(true)`.

### 4.2 `GET /api/get_clients.php`

- Requiere login.
- `?recent=1`: activos, `ORDER BY ultima_vez_usado DESC, nombre ASC LIMIT 8`.
- `?q=texto`: activos, `nombre LIKE %texto%`, `ORDER BY nombre LIMIT 50`.
- Sin parámetros: todos los activos alfabéticos (máx. 500).
- Respuesta:

```json
{"ok":true,"clientes":[{"id":1,"nombre":"Empresa 01","ultima_vez_usado":"2026-11-20 10:00:00"}]}
```

### 4.3 `POST /api/quick_ticket.php`

- Requiere login. **No acepta `modelo` desde el cliente.**
- Body JSON: `{"cliente_id":1,"texto":"..."}`.
- `texto`: 10–5000 caracteres; `cliente_id` activo.
- Usa `config_ia` de la DB: key, modelo, prompt, temperatura.
- Llama a Groq `chat/completions` con `response_format:{type:"json_object"}`,
  timeout 25 s, `max_tokens=700`.
- Valida categoría/subtipo/proveedor/canal/prioridad contra la DB.
- Fallbacks: categoría `Soporte`, prioridad `Normal`, canal `Web`, subtipo y
  proveedor `NULL`, confianza `Media`. Título de respaldo `Ticket — {cliente}`.
- `ia_confianza` solo `Alta`, `Media` o `Baja` (≤20 chars).
- Respuesta:

```json
{
  "ok": true,
  "sugerencia": {
    "titulo": "Entregar tóner — Empresa 01",
    "detalle": "Se coordina el envío...",
    "categoria_id": 1, "categoria": "Logística",
    "subtipo_id": 1, "subtipo": "Envío / Retiro / Mensajería",
    "prioridad_id": 3, "prioridad": "Alta",
    "canal_id": 1, "canal": "Web",
    "proveedor_id": null, "proveedor": null,
    "confianza": "Alta", "razon": "..."
  },
  "meta": {"latencia_ms": 1200, "tokens": {"prompt": 300, "completion": 120}}
}
```

- No devolver key, prompt, raw de Groq ni trazas. Si `GROQ_FAKE=1`, devolver
  una sugerencia determinística para tests.
- 401/429/timeout con mensajes claros.

### 4.4 `POST /api/groq_models.php`

- Solo admin + CSRF.
- Body opcional: `{"api_key":"..."}`. Si viene vacío, usa la key guardada.
- No guarda la key; solo consulta.
- Llama `GET https://api.groq.com/openai/v1/models` con Bearer.
- Cachea en `storage/cache/groq_models.json` 24 h: `{fetched_at, data:[...]}`.
- Respuesta:

```json
{"ok":true,"modelos":[{"id":"openai/gpt-oss-20b"}],"fetched_at":"...","cached":false}
```

- Si no hay key: 422. Si 401: “API key inválida”. Si 429: límite. Si red: usar
  cache si existe; si no, 502.

### 4.5 `POST /api/save_ticket.php`

- Requiere login.
- Body JSON:

```json
{
  "modo": "rapido",
  "cliente_id": 1,
  "titulo": "...",
  "detalle": "...",
  "categoria_id": 1,
  "subtipo_id": 1,
  "proveedor_id": null,
  "canal_id": 1,
  "prioridad_id": 3,
  "estado_id": 1,
  "fecha": "2026-11-23",
  "hora": "10:30",
  "fecha_resolucion": null,
  "confianza": "Alta",
  "razon": "..."
}
```

- `modo=rapido`: cualquier usuario logueado; `cargado_por_ia=1`.
- `modo=completo`: solo admin; `cargado_por_ia=0`.
- Validar IDs existentes/activos; subtipo pertenece a categoría; fechas
  válidas; `fecha_resolucion >= fecha`; título 3–150; detalle ≤ 65535.
- Si `estado` es final y no hay fecha de resolución, usar hoy. Si no es final,
  `fecha_resolucion=NULL`.
- Generar ID, insertar, actualizar `clientes.ultima_vez_usado=NOW()`, insertar
  historial (`campo_modificado='creado'`).
- Respuesta: `{ok:true,ticket:{id,...}}`.
- `confianza`/`razon` solo para modo rápido.

### 4.6 `POST /api/update_ticket.php`

- Solo admin + CSRF.
- Body: `id` + campos a cambiar.
- Comparar contra el registro actual; insertar una fila de historial por campo
  cambiado (`valor_anterior`, `valor_nuevo`).
- Mismas validaciones que save. Actualizar `ultima_vez_usado` si cambia el
  cliente.
- No permitir cambiar `id` ni `creado_por`.

### 4.7 `GET /export.php`

- Requiere login.
- Acepta los mismos filtros del dashboard + `tab`.
- `formato=xlsx` (default) o `csv`.
- Columnas: ID, Fecha, Hora, Cliente, Categoría, Subtipo, Proveedor, Canal,
  Prioridad, Estado, Título, Detalle, Fecha resolución, Cargado por IA,
  Confianza IA, Razón IA, Creado por.
- Orden: pendientes primero, prioridad Alta/Media/Normal, fecha/hora desc.
- Sin paginación.
- XLSX: `inc/xlsx.php`; CSV: BOM `\xEF\xBB\xBF`, `;`, CRLF, comillas.
- Anti CSV injection: prefijar `'` si el valor empieza con `=`, `+`, `-`, `@`.
- Nombre: `tkt-mady_YYYY-MM-DD_HHMM.xlsx|csv`.
- `ob_end_clean` antes de headers; `exit`.
- Si `ZipArchive` no existe, caer a CSV con aviso en Configuración → Sistema.

---

## 5. UI

### 5.1 Layout

- Header: marca **tkt Mady**, usuario/rol, toggle tema, Salir (POST).
- Tabs: Dashboard, Carga rápida, Carga completa (admin), Configuración (admin).
- Viewer no ve tabs admin. Acceso directo a página admin: 403.
- Theme: `data-theme` en `<html>`, `localStorage`, `prefers-color-scheme`,
  script inline antes del CSS para evitar flash.
- Responsive: 360, 390, 768, 1024, 1440. Sin scroll horizontal.
- Tabla mobile: filas como tarjetas con `data-label`.
- Componentes: `.card`, `.btn`, `.btn.primary`, `.pill`, `.banner`, `.field`,
  `.chart`, `.donut`, `.hbar`, `.modal`, `.toast`.

### 5.2 Carga rápida

- Campos: cliente (picker), texto libre (10–5000), botón Procesar.
- **No** mostrar selector de modelo, key, advertencia de prueba ni debug.
- Estados: vacío, loading (spinner + tiempo), error, filled.
- Filled: título, categoría, subtipo, prioridad, canal, proveedor, fecha/hora
  (solo lectura), detalle, confianza, razón. Todos editables salvo fecha/hora.
- Botones: Descartar, Reprocesar, Guardar ticket.
- Al guardar: POST `save_ticket.php` con IDs; toast; reset o link al ticket.
- Errores: timeout, red, 401, 429, 400, JSON inválido. Sesión expirada → login.

### 5.3 Carga completa

- Admin only. Crear y editar (`?id=T0753`).
- Campos: fecha, hora, cliente, categoría, subtipo, proveedor, canal, prioridad,
  estado, título, detalle, fecha de resolución, confianza/razón (solo lectura si
  viene de IA).
- Subtipos filtrados por categoría.
- Botones: Cancelar, Guardar y nuevo, Guardar ticket.
- Estado final → fecha resolución hoy si está vacía.
- “Cancelar ticket” = estado `Cancelado`, no borrado físico.

### 5.4 Dashboard

- Filtros: año, desde, hasta, cliente, categoría, prioridad, estado (opcional).
- Banner global de pendientes (`es_final=0`), con hasta 3 IDs y link a
  `dashboard.php?tab=pendientes`.
- KPIs: pendientes (global), total filtrado, resueltos filtrados + %, tiempo
  medio/mediana (días) de resueltos.
- Evolución mensual: barras apiladas por categoría (top 5 + Otros), CSS puro.
- Histórico por año: últimos 4 años.
- Por prioridad: donut `conic-gradient` con total y porcentajes.
- Por categoría y top clientes: barras horizontales.
- Tabla: ID, fecha, cliente, categoría, prioridad, estado, título.
  Pendientes primero, luego prioridad, luego fecha/hora desc. Paginación 25.
- Tabs: Todos / Pendientes / Recientes (últimos 30 días). Default: Todos.
- Export link con filtros actuales.
- Colores de prioridad/estado desde DB (`color_hex`) con texto legible.

### 5.5 Client picker

- Contrato JS: `initClientPicker({root, inputId, recentUrl, initial})`.
- Desktop: `<select>` normal (o componente con búsqueda).
- Mobile `<768px`: botón con cliente elegido; panel con últimos 8; botón
  “+ Ver todos”; modal full-screen con buscador y lista alfabética.
- Fallback de recientes en `localStorage` (`tktmady_recent_clients`).
- Selección setea el input oculto `cliente_id` y el texto visible.
- ARIA: `role=dialog`, `aria-modal`, foco inicial, Escape, scroll lock.
- Después de guardar, el servidor actualiza `ultima_vez_usado`; el frontend
  puede refrescar la lista.

### 5.6 Configuración

- Router `configuracion.php` con tabs: IA, Catálogos, Usuarios.
- Contrato del router:
  1. `configuracion.php` hace `require_admin()`.
  2. Incluye `inc/config/{tab}.php` **antes** del layout: ese archivo maneja POST, CSRF y PRG, y no debe imprimir nada.
  3. Incluye `layout_header.php`, luego `views/config/_tabs.php` y `views/config/{tab}.php`.
  4. El view puede preparar variables; el action puede dejarlas en `$configData`.
  5. El router agrega `assets/css/pages/config.css` y, si existe, `assets/css/pages/config-{tab}.css`.
  6. El view puede agregar `$pageJs[] = 'assets/js/config-{tab}.js'` antes del footer.
- Tabs válidos: `ia`, `catalogos`, `usuarios`. Desconocido → `ia`.
- IA:
  - Key enmascarada (`••••` + últimos 4); vacío = conservar; botón borrar.
  - Modelo: select con cache + “Otro / manual”; botón “Actualizar modelos”.
  - Prompt textarea; temperatura 0.00–1.00; botón “Probar conexión”.
  - Guardar en `config_ia`.
- Catálogos: clientes, categorías + subtipos, proveedores, canales,
  prioridades, estados. CRUD con `activo` (excepto prioridades/estados), colores,
  `es_final`. No borrar físicamente si hay tickets: desactivar. Confirmación.
- Usuarios: listar, crear viewer, reset password, activar/desactivar. No
  desactivar el último admin ni a uno mismo.
- Sistema: PHP, MariaDB, extensiones, storage escribible, formato de export
  disponible, estado de cache de modelos.

---

## 6. Groq

- `inc/groq.php` concentra la lógica. No llamar Groq desde el frontend.
- Config desde DB. Si `GROQ_FAKE=1`, no llamar a la API.
- Prompt final = `prompt_sistema` de DB + contrato fijo de claves/catálogos.
- Catálogos se leen de DB en cada request (o cache corto).
- Parseo tolerante: quitar ```json, buscar primer `{` y último `}`.
- Si el modelo devuelve un subtipo ambiguo, buscar primero dentro de la
  categoría; si no, único global; si no, NULL.
- Errores:
  - Sin key → 503 `groq_not_configured` (salvo fake).
  - 401 → `groq_auth` “API key inválida o vencida”.
  - 429 → `groq_rate_limit` “Límite de Groq alcanzado”.
  - 400 → `groq_bad_request` con detalle acotado.
  - timeout → `groq_timeout`.
  - JSON inválido → `groq_bad_json`.
- Rate limit de la app: 10 procesamientos/minuto por sesión.
- Log a `storage/logs/groq.log` (sin key, sin texto completo; modelo, latencia,
  status, error).
- Modelos: `api/groq_models.php` consulta y cachea. El modelo guardado se
  mantiene visible aunque no esté en la lista.

---

## 7. XLSX

- `inc/xlsx.php`:
  - `xlsx_build(array $headers, array $rows, string $sheetName = 'Tickets'): ?string`
  - `xlsx_download(string $filename, array $headers, array $rows, string $sheetName = 'Tickets'): bool`
- Requiere `ZipArchive`; si no existe, devuelve `null/false`.
- OOXML mínimo: `[Content_Types].xml`, `_rels/.rels`, `xl/workbook.xml`,
  `xl/_rels/workbook.xml.rels`, `xl/styles.xml`, `xl/worksheets/sheet1.xml`.
- Celdas `inlineStr`; header negrita con fondo; freeze `A2`; autofilter;
  anchos de columna; wrap en detalle.
- Fechas como texto `dd/mm/yyyy`; horas `HH:MM`.
- Escapar XML y quitar caracteres de control inválidos.
- CSV fallback: BOM, `;`, `fputcsv`, CRLF, anti-inyección.

---

## 8. Importador

- CLI only (`PHP_SAPI === 'cli'`); si se pide por web, 404.
- `php sql/import_csv.php --file=/var/www/html/tickets_final.csv`
- Flags: `--dry-run`, `--emit-sql=/ruta/archivo.sql`.
- Lee UTF-8 con BOM, headers exactos, `trim`, alias, parseo `d/m/Y`.
- Crea catálogos faltantes con `INSERT IGNORE` y busca IDs.
- Inserta tickets con ID explícito; omite existentes.
- Actualiza `ultima_vez_usado` por cliente y `contador_tickets.ultimo`.
- Reporta: filas leídas, insertadas, omitidas, errores, catálogos creados,
  próximos IDs.
- `--emit-sql` genera SQL idempotente para phpMyAdmin (el deploy no asume SSH).
- No imprime datos sensibles completos; solo conteos y ejemplos de error.

---

## 9. Docker

- Proyecto `tktmady`, red `tktmady_net`, volumen `tktmady_dbdata`.
- Web: `127.0.0.1:8090`; DB: `127.0.0.1:3307`.
- PHP 8.3 + Apache, extensiones `pdo_mysql`, `curl`, `mbstring`, `zip`.
- MariaDB 11.4; DB `tkt_mady`; test `tkt_mady_test`.
- `.env` local (ignorado). `.env.example` versionado.
- Comandos:
  ```bash
  docker compose up -d --build
  docker compose exec -T web php -v
  docker compose exec -T web php tests/health.php
  docker compose exec -T web php -l archivo.php
  docker compose down       # conserva DB
  ```
- No `docker compose down -v` salvo pedido explícito.

---

## 10. Matriz de propiedad de archivos

| WP | Archivos exclusivos |
|---|---|
| WP-10 | `sql/schema.sql`, `sql/seed.sql` |
| WP-11 | `inc/config.php`, `db.php`, `helpers.php`, `auth.php`, `csrf.php`, `response.php`, `catalogos.php` |
| WP-12a | `assets/css/style.css`, `assets/css/pages/` (estructura), `docs/ui-kit.html` |
| WP-12b | `inc/layout_header.php`, `inc/layout_footer.php`, `assets/js/app.js` |
| WP-20 | `index.php`, `api/auth.php`, `logout.php`, `assets/css/pages/login.css` |
| WP-21 | `api/get_clients.php`, `assets/js/client-picker.js`, `assets/css/pages/client-picker.css` |
| WP-30 | `inc/tickets.php`, `inc/ticket_filters.php`, `api/save_ticket.php`, `api/update_ticket.php` |
| WP-31 | `inc/groq.php`, `api/quick_ticket.php`, `api/groq_models.php` |
| WP-40 | `carga_rapida.php`, `assets/js/quick-ticket.js`, `assets/css/pages/carga-rapida.css` |
| WP-41 | `carga_completa.php`, `assets/js/full-ticket.js`, `assets/css/pages/carga-completa.css` |
| WP-42 | `dashboard.php`, `inc/dashboard_queries.php`, `assets/js/dashboard.js`, `assets/css/pages/dashboard.css` |
| WP-43a | `inc/xlsx.php`, `tests/xlsx_test.php` |
| WP-43b | `export.php` |
| WP-44 | `inc/config/ia.php`, `views/config/ia.php`, `assets/js/config-ia.js`, `assets/css/pages/config-ia.css` |
| WP-45 | `inc/config/catalogos.php`, `views/config/catalogos.php`, `assets/js/config-catalogos.js`, `assets/css/pages/config-catalogos.css` |
| WP-46 | `inc/config/usuarios.php`, `views/config/usuarios.php`, `assets/js/config-usuarios.js`, `assets/css/pages/config-usuarios.css` |
| WP-50 | `sql/import_csv.php`, `tests/import_test.php` |
| WP-51 | `tests/schema_test.php`, `tests/tickets_test.php`, `tests/smoke.sh`, `tests/run_all.sh` |
| WP-52 | `docs/security-review.md` + fixes en archivos propios |
| WP-53 | `docs/qa-visual.md` + ajustes CSS de páginas |
| WP-60 | `docs/deploy.md` |
| WP-70 | `sql/schema.sql`, `sql/seed.sql`, `sql/migrations/2026_11_28_*`, `sql/import_csv.php`, `tests/migration_test.php` |
| WP-70b | `inc/config/catalogos.php`, `views/config/catalogos.php`, `assets/css/pages/config-catalogos.css` |
| WP-71 | `inc/ticket_workflow.php`, `inc/tickets.php`, `inc/ticket_filters.php`, `api/update_ticket.php`, `tests/workflow_test.php` |
| WP-72 | `tickets.php`, `assets/js/tickets-list.js`, `assets/css/pages/tickets.css`, `inc/layout_header.php`, `dashboard.php`, `inc/dashboard_queries.php`, `export.php` |
| WP-73 | `api/ticket_detail.php`, `api/ticket_comment.php`, `api/ticket_resolve.php`, `api/ticket_close.php`, `api/ticket_reopen.php`, `api/ticket_cancel.php`, `tests/ticket_actions_test.php` |
| WP-74 | `assets/js/ticket-modal.js`, `assets/css/pages/ticket-modal.css` |
| WP-75 | `cron/auto_close_tickets.php`, `api/auth.php`, `.htaccess`, `docs/deploy.md`, `tests/cron_test.php` |
| WP-76 | `tests/run_all.sh`, `tests/schema_test.php`, `tests/tickets_test.php`, `tests/smoke.sh`, `docs/qa-visual.md`, `docs/security-review.md` |
| WP-61 | Deploy productivo (usuario/FTP), sin archivos nuevos |
| Orquestador | `configuracion.php`, `views/config/_tabs.php`, `assets/css/pages/config.css`, `docs/plan.md`, `docs/contratos.md`, `docs/estado.md`, `docs/fallas.md` |

Nadie edita archivos de otro WP. Si hace falta un cambio compartido, se pide al
orquestador.

---

## 11. Definición de Done (todos los WPs)

- `docker compose exec -T web php -l` sin errores en los archivos tocados.
- Test específico del WP verde.
- `docker compose exec -T web php tests/health.php` OK.
- Sin secretos, sin `var_dump`, sin `console.log` de debug.
- Sin dependencias externas ni CDN.
- Salida escapada; SQL preparado; POST con CSRF; rol verificado.
- Reporte: estado, archivos, comandos, decisiones, riesgos.

---

## 12. Tickets ABM y cierre automático (v2)

**Vigente desde:** 2026-11-28. **Plan:** `docs/plan.md` § 9.

### 12.1 Alcance

- Pasar los 749 tickets Resuelto actuales a Cerrado.
- Nueva pestaña **Tickets** con lista priorizada y ABM en modal.
- Comentarios por ticket.
- Resolución con comentario obligatorio + checkbox.
- Cierre automático al tercer día hábil.
- Dashboard sin tabla y sin export; export en Tickets.
- Sin borrado físico: estado Cancelado.

### 12.2 Schema

```sql
ALTER TABLE estados
  ADD COLUMN orden TINYINT NOT NULL DEFAULT 50 AFTER nombre,
  ADD COLUMN bloquea_edicion TINYINT(1) NOT NULL DEFAULT 0 AFTER es_final;

ALTER TABLE tickets
  ADD COLUMN fecha_cierre_programado DATE NULL AFTER fecha_resolucion,
  ADD COLUMN fecha_cierre DATE NULL AFTER fecha_cierre_programado,
  ADD KEY idx_tickets_cierre (estado_id, fecha_cierre_programado);

CREATE TABLE ticket_comentarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id VARCHAR(10) NOT NULL,
  usuario_id INT NULL,
  tipo ENUM('comentario','resolucion','cierre_automatico','reapertura')
    NOT NULL DEFAULT 'comentario',
  comentario TEXT NOT NULL,
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_comentarios_ticket (ticket_id, creado_en),
  FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

`sql/schema.sql` debe incluir estas columnas/tabla para instalaciones nuevas.
`sql/seed.sql` debe actualizar:

| Estado | orden | es_final | bloquea_edicion |
|---|---:|---:|---:|
| Pendiente | 10 | 0 | 0 |
| Planificado | 20 | 0 | 0 |
| En curso | 30 | 0 | 0 |
| En espera | 40 | 0 | 0 |
| Resuelto | 50 | 1 | 0 |
| Cerrado | 60 | 1 | 1 |
| Cancelado | 70 | 1 | 1 |

La migración de una base existente va en
`sql/migrations/2026_11_28_tickets_abm.sql` (ALTER + CREATE + UPDATE estados).
La migración de datos va en
`sql/migrations/2026_11_28_resueltos_a_cerrados.php` (CLI, `--dry-run`).

### 12.3 Permisos

| Acción | Admin | Viewer |
|---|---|---|
| Ver lista y modal | Sí | Sí |
| Editar campos | Sí | No |
| Cambiar estado entre abiertos | Sí | No |
| Comentar | Sí | Sí |
| Resolver (comentario + checkbox) | Sí | Sí |
| Cerrar manual | Sí | No |
| Cancelar | Sí | No |
| Reabrir Cerrado (comentario obligatorio) | Sí | No |

- Cerrado/Cancelado: `bloquea_edicion=1`; no se edita ni se comenta.
- Admin reabre Cerrado con comentario obligatorio; vuelve a **En curso**.
- Cancelado no se reabre en v1; es final.

### 12.4 Lista, filtros y orden

- Página `tickets.php`; nav: Dashboard, **Tickets**, Carga rápida, Carga
  completa, Configuración.
- Barra de Tickets: **Abiertos · Resueltos · Cerrados · Reciente · Todos ·
  Personalizar · Exportar**. “Reciente” = últimos 30 días y es el tab por
  defecto. “Personalizar” abre un modal con los filtros; el formulario no
  queda visible permanentemente y el modal **no** incluye el botón de exportar.
  “Exportar” vive en la barra y conserva los filtros/tab actuales.
  “Personalizar” se pinta en rojo cuando hay filtros activos (sin limpiar).
- El contador “Tickets · N” refleja el tab/filtros; al lado se muestra
  “N pendientes (abiertos)” con los filtros actuales, sin atarse al tab.
- Orden:

```sql
CASE e.nombre
  WHEN 'Resuelto' THEN 1
  WHEN 'Cerrado' THEN 2
  WHEN 'Cancelado' THEN 3
  ELSE 0
END ASC,
t.fecha DESC, t.hora DESC, t.id DESC
```

- Filtros: `q` (ID/título/detalle/cliente, máx 100), `year`, `desde`, `hasta`,
  `cliente_id`, `categoria_id`, `prioridad_id`, `estado_id`.
- Tabs: `abiertos` (estados no finales), `resueltos`, `cerrados`, `todos`.
  Default: `todos`. Mantener `pendientes` como alias de `abiertos`.
- Paginación: 25.
- Columnas: ID, fecha/hora, cliente, categoría, prioridad, estado, título,
  fecha resolución, cierre programado, fecha cierre.
- Export XLSX/CSV desde Tickets con los filtros actuales. El Dashboard ya no
  muestra tabla ni botón de export.
- Dashboard: KPI **Finalizados** = Resuelto + Cerrado; detalle “X cerrados ·
  Y resueltos”. El banner de pendientes enlaza a `tickets.php?tab=abiertos`.

### 12.5 APIs

Todas requieren login y CSRF. Respuesta de error uniforme del § 4.

**`GET /api/ticket_detail.php?id=T0001`**

```json
{
  "ok": true,
  "ticket": { "...": "campos de ticket_fetch()" },
  "comentarios": [
    {"id":1,"usuario":"admin","tipo":"comentario","comentario":"...","creado_en":"..."}
  ],
  "catalogos": {
    "clientes": [{"id":1,"nombre":"Empresa 01"}],
    "categorias": [{"id":1,"nombre":"Logística"}],
    "subtipos": [{"id":1,"categoria_id":1,"nombre":"Envío / Retiro / Mensajería"}],
    "proveedores": [{"id":1,"nombre":"Proveedor 01"}],
    "canales": [{"id":1,"nombre":"Web"}],
    "prioridades": [{"id":1,"nombre":"Normal","color_hex":"#4f7cff"}],
    "estados": [{"id":1,"nombre":"Pendiente","es_final":0,"bloquea_edicion":0}]
  },
  "permisos": {"editar":true,"comentar":true,"resolver":true,"cerrar":true,"reabrir":false,"cancelar":true}
}
```

`catalogos` incluye los activos para los selects (estados sin filtro de activo,
porque no tienen esa columna). El modal no necesita otro endpoint de catálogos.

**`POST /api/ticket_comment.php`**

- Body: `{"ticket_id":"T0001","comentario":"..."}`
- Comentario 1–2000; ticket no Cerrado/Cancelado.
- Admin y viewer. Inserta tipo `comentario`.
- Respuesta: `{ok:true, comentario:{...}}`.

**`POST /api/ticket_resolve.php`**

- Body: `{"ticket_id":"T0001","comentario":"...","resolver":true}`
- Admin y viewer.
- Requiere `resolver === true` y comentario 3–2000.
- Estado actual abierto; si ya Resuelto → 409; Cerrado/Cancelado → 403.
- Transacción:
  - estado → Resuelto,
  - `fecha_resolucion = hoy`,
  - `fecha_cierre_programado = tercer día hábil`,
  - `fecha_cierre = NULL`,
  - comentario tipo `resolucion`,
  - historial de estado/fechas.
- Respuesta: `{ok:true,ticket:{...},comentario:{...}}`.

**`POST /api/ticket_close.php`** (admin)

- Body: `{"ticket_id":"T0001"}`
- Solo desde Resuelto. Sin comentario.
- estado → Cerrado, `fecha_cierre = hoy`, limpia
  `fecha_cierre_programado`, historial.
- Respuesta: `{ok:true,ticket:{...}}`.

**`POST /api/ticket_reopen.php`** (admin)

- Body: `{"ticket_id":"T0001","comentario":"..."}`
- Solo desde Cerrado. Comentario 3–2000 obligatorio.
- estado → En curso, limpia `fecha_resolucion`, `fecha_cierre` y
  `fecha_cierre_programado`; comentario tipo `reapertura`; historial.
- Respuesta: `{ok:true,ticket:{...}}`.

**`POST /api/ticket_cancel.php`** (admin)

- Body: `{"ticket_id":"T0001","comentario":"opcional"}`
- Solo desde estado abierto. Estado → Cancelado; comentario opcional;
  historial. Sin borrado físico.
- Respuesta: `{ok:true,ticket:{...}}`.

**`POST /api/update_ticket.php`** (admin, existente, ajustado)

- Rechaza si el estado actual tiene `bloquea_edicion=1`.
- No permite pasar a Resuelto/Cerrado/Cancelado; esas acciones usan sus
  endpoints.
- Si el ticket está Resuelto, permite editar campos pero no cambiar el estado.
- Si el ticket está abierto, permite estados abiertos.
- No permite editar `fecha_cierre`, `fecha_cierre_programado`, `creado_por`,
  `cargado_por_ia`, `ia_confianza`, `ia_razon`.

### 12.6 Modal (versión simplificada)

- Se abre al hacer clic en una fila de `tickets.php`.
- **Cabecera:** ID, título, fecha de carga, cierre programado/real. **Estado** y
  **Cliente** se muestran como selects editables directamente en la cabecera
  para admin (cliente siempre editable; estado solo si el ticket está abierto).
  Viewer y estados finales los ven como texto/pill.
- **Datos del ticket:** fecha, hora, categoría, subtipo, proveedor, canal,
  prioridad, título y detalle. **No** incluye Cliente/Estado (están en la
  cabecera) ni botón de guardado.
- **Historial de comentarios:** igual que antes (usuario, tipo, fecha, texto).
- **Acciones:** un **único textarea** “Comentario / motivo”, acompañado de
  checkboxes **Resolver** y **Cancelar** mutuamente excluyentes (se puede
  elegir uno, el otro o ninguno; nunca ambos). El textarea se usa para el
  comentario de resolución (obligatorio), cancelación (opcional) o comentario
  normal.
- **Acciones de estado:** admin en Resuelto ve “Cerrar ahora” (sin comentario);
  admin en Cerrado ve “Reabrir ticket” (usa el mismo textarea, comentario
  obligatorio). El cierre manual y la reapertura no tienen botones adicionales
  de guardado.
- **Footer:** un único botón **“Guardar cambios”** al final del modal. Guarda
  los campos editados y aplica la acción elegida:
  - Resolver → update de campos + `ticket_resolve` con comentario.
  - Cancelar → update de campos + `ticket_cancel` con comentario opcional.
  - Sin acción + comentario → update de campos + `ticket_comment`.
  - Sin acción ni comentario → update de campos.
  - Viewer no edita campos; solo comenta/resuelve.
- Cerrado/Cancelado: lectura total; sin footer de guardado. Cerrado permite
  reabrir con comentario; Cancelado no se reabre en v1.
- Responsive: modal full-screen en mobile; foco, Escape, scroll lock; footer
  sticky al pie.

### 12.7 Cierre automático

- Helper `inc/ticket_workflow.php`:
  - `ticket_business_days_add(DateTimeImmutable $desde, int $dias): string`
    (salta sábados/domingos; sin feriados en v1).
  - `ticket_close_schedule(string $fechaResolucion): string`.
  - `ticket_auto_close_due(bool $dryRun = false): array`.
  - `ticket_auto_close_if_needed(): int` (lock diario para login).
- Cálculo: día 1 = siguiente día hábil después de la resolución; día 3 =
  fecha de cierre. Se cierra a las 00:00 de ese día.
- Ejemplos: resuelto lunes → jueves 00:00; resuelto viernes → miércoles 00:00;
  resuelto sábado/domingo → miércoles 00:00.
- Cron `cron/auto_close_tickets.php`:
  - Solo CLI; `--dry-run`.
  - Busca Resuelto con `fecha_cierre_programado <= CURDATE()`.
  - Pasa a Cerrado, `fecha_cierre = fecha_cierre_programado`, comentario
    `cierre_automatico` (usuario NULL), historial.
  - Idempotente; lock; log en `storage/logs/auto_close.log`.
- cPanel: cron diario `5 0 * * *` con PHP CLI.
- Fallback: después de un login exitoso, `api/auth.php` llama
  `ticket_auto_close_if_needed()` con lock diario; nunca rompe el login si
  falla.
- `.htaccess` bloquea `cron/`.

### 12.8 Migración e importación

- Los 749 Resuelto actuales pasan a Cerrado.
- `fecha_cierre` = tercer día hábil después de `fecha_resolucion`.
- `fecha_cierre_programado = NULL`.
- Historial por ticket; sin comentarios masivos.
- Segunda corrida: 0 cambios.
- `sql/import_csv.php --resueltos-a-cerrados`:
  - Mapea `Resuelto` del CSV a Cerrado.
  - Calcula `fecha_cierre` con la misma regla.
  - Deja `fecha_cierre_programado = NULL`.
- Deploy: regenerar `tickets_import.sql` con el flag; importar schema, seed y
  SQL; configurar cron; correr smoke.

### 12.9 Tests y Done v2

- Migración: 749/3/0; fechas de cierre correctas; idempotencia; historial.
- Workflow: resolver exige comentario+checkbox; Cerrado read-only; reabrir con
  comentario; cierre manual sin comentario; cancelar sin borrado; auto-close
  idempotente; fallback login.
- Permisos: viewer comenta/resuelve; no edita/cierra/reabre/cancela.
- Lista: orden abiertos→Resuelto→Cerrado→Cancelado; filtros; tabs; paginación;
  export.
- Dashboard: sin tabla/export; KPI Finalizados.
- UI: modal responsive; dark/light; comentarios; resolver; reabrir; cerrar.
- Seguridad: CSRF/roles/closed guards; comentarios escapados; SQL preparado.
- Suite `tests/run_all.sh` verde; `docs/qa-visual.md` y
  `docs/security-review.md` actualizados.
- **No** ejecutar WP-61 (deploy productivo) sin FTP/acceso del usuario.

---

## 13. UX/UI v3 — Rediseño de producto

**Vigente desde:** 2026-11-28. **Plan:** `docs/plan.md` § 10.
**Brief visual obligatorio:** `docs/design-brief.md`.

### 13.1 Dirección

- Concepto “Mesa de taller / libreta de servicio”: eucalipto, petróleo,
  marigold y coral.
- Tipografía: **Bricolage Grotesque** (display), **IBM Plex Sans** (UI),
  **IBM Plex Mono** (IDs/fechas). Fuentes locales, OFL.
- Un solo gesto fuerte: el panel **Pulso** del dashboard. El resto, quieto.
- Prohibido: azul SaaS `#4f7cff` como marca, crema+serif+terracota, negro+ácido,
  cards idénticas con sombra, eyebrows en MAYÚSCULAS, meta con “·”, gradientes
  decorativos, emojis como iconos de navegación.

### 13.2 Tokens y colores

- Implementar exactamente los tokens de `docs/design-brief.md` § 2 en
  `assets/css/style.css`, conservando alias (`--ok-*`, `--warn-*`, `--high-*`,
  `--info-*`, `--pending-*`, `--ia-*`, `--soft`, `--hover`, `--shadow`,
  `--shadow-lg`) para no romper CSS existente.
- Fuentes en `assets/fonts/` + `assets/css/fonts.css`; fallback si no se pueden
  bajar. No usar CDN en runtime.
- Actualizar `estados.color_hex` y `prioridades.color_hex` en `sql/seed.sql` y
  en una migración `sql/migrations/2026_11_28_ui_colors.sql` con los valores del
  brief § 2.3. No tocar otras columnas.

### 13.3 Shell y header

- Header: marca SVG + “tkt Mady”; nav Dashboard, Tickets, Carga rápida, Carga
  completa (admin).
- **Configuración sale del nav.** Engranaje admin-only en el header, entre
  **Salir** y el toggle de tema: `usuario · Salir · ⚙ · ☾/☀`.
- El engranaje lleva a `configuracion.php` y se marca activo allí.
- Viewer no ve engranaje. El toggle de tema mantiene `data-theme`, localStorage
  y `aria-label`.
- Iconos SVG inline; no emojis en navegación.
- No usar todos mayúsculas en labels.

### 13.4 Dashboard v3

- **Período por defecto:** últimos 30 días. Filtros no visibles arriba.
- **Filtros:** modal abierto desde una **barra de período al pie** del
  dashboard. Presets: 7 días, 30 días, este año, todo, personalizado; cliente,
  categoría, prioridad, estado. “Personalizar” rojo si hay filtros activos.
- **Eliminar** banner de pendientes, banner/CTA de tickets y exportación.
- **KPIs:**
  - **Abiertos ahora** (global, no período): count `es_final=0`, desglose por
    estado, link discreto a `tickets.php?tab=abiertos`; no banner.
  - **Creados** en el período + promedio diario.
  - **Cerrados/Resueltos** en el período + porcentaje sobre creados.
  - **Tiempo medio/mediana** de resolución del período.
- **Pulso diario:** gráfico SVG generado por PHP (sin librerías) de creados vs
  cerrados en el período; grid sutil, etiquetas cada 5–7 días.
- **Ahora:** barra segmentada por estado + donut de prioridad, colores DB.
- **Clientes/categorías:** top 5 con barras horizontales.
- **Movimientos recientes:** últimos 6 eventos de `ticket_comentarios`/
  `historial_tickets` con tipo, ticket, usuario y tiempo; link a
  `tickets.php?q=ID`.
- **Histórico por año:** barras compactas de todos los años; no depende del
  período.
- Funciones nuevas/ajustadas en `inc/dashboard_queries.php`:
  `dashboard_default_period`, `dashboard_open_now`, `dashboard_period_stats`,
  `dashboard_daily`, `dashboard_status`, `dashboard_priorities`,
  `dashboard_categories`, `dashboard_clients`, `dashboard_years`,
  `dashboard_recent_activity`. Consultas agregadas y preparadas, sin N+1.
- HTML/CSS: layout asimétrico 12 columnas, una pieza fuerte (Pulso), cards con
  borde 1px y radios variados; sin sombra masiva.
- Mobile: apilar; el modal de filtros full-screen; barra de período visible al
  pie.

### 13.5 Tickets v3

- Barra: **Abiertos · Resueltos · Cerrados · Reciente · Todos · Personalizar ·
  Exportar**. Reciente = últimos 30 días y default.
- **Eliminar columna Acción** (y el botón “Ver”). Toda la fila abre el modal;
  hover/focus y `aria-label`; no flechas decorativas.
- **Cliente:** en desktop no se parte (`white-space: nowrap`, ancho mínimo); en
  mobile se permite wrap por palabras, nunca una letra suelta. Evitar
  `overflow-wrap:anywhere` en esa celda.
- **Badge de abiertos:** visible **solo si no hay filtros activos**. Si
  “Personalizar” está activo (filtros aplicados, botón rojo), se oculta. El
  contador `Tickets · N` sigue visible y filtrado.
- Filtros en modal; sin Exportar dentro. Exportar en la barra.
- Tabla/toolbar con tokens v3; pills con colores DB; mobile cards.
- `Reciente` debe funcionar con `ticket_filters` `tab=recientes`
  (`t.fecha >= CURDATE() - 30 días`); default en `tickets.php`, no cambiar el
  default global de dashboard/export.

### 13.6 Resto del producto

- **Login:** split layout (marca/statement + formulario), no tarjeta genérica
  centrada.
- **Carga rápida:** misma estructura, nueva jerarquía y tipografía; sin
  key/modelo/debug.
- **Carga completa:** formulario en dos columnas/secciones, acciones sticky,
  tokens v3.
- **Configuración:** se llega por engranaje; tabs internas, tablas/formularios
  con nueva escala; no tab en nav.
- **Modal ABM:** conservar la estructura simplificada (cabecera estado/cliente,
  un textarea, Resolver/Cancelar excluyentes, footer único); aplicar tokens,
  tipografía y foco.
- **Client picker/filtros:** misma familia visual; full-screen mobile.
- **UI kit:** `docs/ui-kit.html` actualizado con tokens/tipos/componentes.

### 13.7 Reglas de implementación

- Un solo dueño por archivo:
  - WP-80: `assets/css/style.css`, `assets/css/fonts.css`, `assets/fonts/*`,
    `assets/img/mark.svg`, `assets/js/app.js`, `docs/ui-kit.html`,
    `sql/seed.sql`, `sql/migrations/2026_11_28_ui_colors.sql`.
  - WP-81: `inc/layout_header.php`, `inc/layout_footer.php`.
  - WP-82: `dashboard.php`, `inc/dashboard_queries.php`,
    `assets/css/pages/dashboard.css`, `assets/js/dashboard.js`,
    `views/partials/dashboard-filters.php`,
    `assets/css/pages/dashboard-filters.css`.
  - WP-83: `tickets.php`, `assets/css/pages/tickets.css`,
    `assets/js/tickets-list.js`.
  - WP-84: `index.php`, `carga_rapida.php`, `carga_completa.php`,
    `configuracion.php`, `views/config/*`, `assets/css/pages/login.css`,
    `carga-rapida.css`, `carga-completa.css`, `config.css`, `config-*.css`,
    `ticket-modal.css`, `client-picker.css`.
  - WP-85: `docs/qa-visual.md`, `docs/ui-kit.html` (solo si falta), capturas.
  - WP-86: `docs/deploy.md`, `README.md`.
- No tocar `inferencia de datos/` ni `tickets_final.csv`.
- No tocar tickets reales para QA. La migración de colores solo actualiza
  catálogos.
- Suite PHP sigue pausada por datos manuales; usar DB de test/snapshot para
  tests integrales. QA v3 con `php -l`, HTTP, snapshots y capturas.
- Registrar fallas en `docs/fallas.md`, máximo 3 intentos por WP.

### 13.8 Criterios de aceptación

- 360/390/768/1024/1440, claro/oscuro, sin overflow horizontal.
- Dashboard abre en últimos 30 días, filtros en modal desde barra inferior, sin
  banners, KPIs/gráficos nuevos y actividad reciente.
- Tickets sin columna Acción, cliente sin cortes de una letra, badge de abiertos
  oculto con filtros activos.
- Configuración por engranaje entre Salir y tema; no tab en nav.
- Tokens/tipografía aplicados a todo el producto; UI kit actualizado.
- Capturas y checklist en `docs/qa-visual.md`; sin secretos ni CDN.
