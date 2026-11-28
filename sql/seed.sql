-- tkt Mady — datos iniciales (catálogos y configuración)
-- Contrato: docs/contratos.md § 2.3. Se importa después de schema.sql.
-- Todos los INSERT usan IDs explícitos + INSERT IGNORE: se puede re-ejecutar
-- sin duplicar filas ni alterar las ya existentes.

SET NAMES utf8mb4;

-- Usuarios (bcrypt cost 12, hashes del contrato)
INSERT IGNORE INTO usuarios (id, username, password_hash, rol, activo) VALUES
    (1, 'admin', '$2y$12$w08h.Bv5whyx5ZR0Zdnb5.jj65K7J8icRBLvnQzCzZPlveU7FdyFi', 'admin', 1),
    (2, 'viewer',  '$2y$12$q2ppVUSVfarsaaBpZcuZKuW4WRcXSROGbbtLvy78JepLIbLOISKlm', 'viewer', 1);

-- Clientes canónicos (27), en el orden del contrato
INSERT IGNORE INTO clientes (id, nombre, activo) VALUES
    (1,  'Empresa 01',                     1),
    (2,  'Empresa 02',                      1),
    (3,  'Empresa 03',                  1),
    (4,  'Empresa 04',                 1),
    (5,  'Empresa 05',         1),
    (6,  'Empresa 06',                     1),
    (7,  'Empresa 07',                    1),
    (8,  'Empresa 08',              1),
    (9,  'Empresa 09',                     1),
    (10, 'Empresa 10',                  1),
    (11, 'Empresa 11',                       1),
    (12, 'Empresa 12',                    1),
    (13, 'Empresa 13',                    1),
    (14, 'Empresa 14',                1),
    (15, 'Empresa 15',                 1),
    (16, 'Empresa 16',                    1),
    (17, 'Empresa 17',            1),
    (18, 'Empresa 18',              1),
    (19, 'Empresa 19',                    1),
    (20, 'Empresa 20',                   1),
    (21, 'Empresa 21',                 1),
    (22, 'Empresa 22',     1),
    (23, 'Empresa 23',             1),
    (24, 'Empresa 24',                1),
    (25, 'Empresa 25',                    1),
    (26, 'Empresa 26',              1),
    (27, 'Empresa 27',             1);

-- Categorías (10), IDs 1..10 en el orden del contrato
INSERT IGNORE INTO categorias (id, nombre, activo) VALUES
    (1,  'Logística',                   1),
    (2,  'Reportes',                    1),
    (3,  'Soporte',                     1),
    (4,  'Gestión de Terceros',         1),
    (5,  'ABM',                         1),
    (6,  'Comercial',                   1),
    (7,  'Consultoría',                 1),
    (8,  'Infra',                       1),
    (9,  'Cotización',                  1),
    (10, 'Gestión de Documentación',    1);

-- Subtipos (30 filas, 22 nombres únicos). Se numeran siguiendo el orden de
-- categorías del contrato para que subtipo_id=1 sea "Envío / Retiro /
-- Mensajería" de Logística, coherente con el ejemplo de la API (§ 4.3).
-- La UNIQUE (categoria_id, nombre) permite repetir nombre entre categorías.
INSERT IGNORE INTO subtipos (id, categoria_id, nombre, activo) VALUES
    (1,  1,  'Envío / Retiro / Mensajería',        1),
    (2,  2,  'Coordinación / Seguimiento',         1),
    (3,  2,  'Service terceros (proveedor externo)',       1),
    (4,  2,  'Informes / Reportes',                1),
    (5,  2,  'Reportes',                           1),
    (6,  3,  'Incidencias operativas',             1),
    (7,  3,  'Service terceros (proveedor externo)',       1),
    (8,  3,  'Gestión de plataforma',              1),
    (9,  3,  'Soporte',                            1),
    (10, 4,  'Service terceros (proveedor externo)',       1),
    (11, 4,  'Coordinación / Seguimiento',         1),
    (12, 4,  'Soporte SysAdmin (general)',        1),
    (13, 4,  'Correo / Bases de Datos',            1),
    (14, 4,  'Telefonía IP / VOIP',                1),
    (15, 5,  'ABM',                                1),
    (16, 5,  'Gestión de plataforma',              1),
    (17, 6,  'Propuesta comercial',                1),
    (18, 7,  'Relevamiento / Asesoramiento',       1),
    (19, 7,  'Asesoramiento / Recomendación',      1),
    (20, 8,  'Usuarios / ABM / Accesos',           1),
    (21, 8,  'Soporte SysAdmin (general)',        1),
    (22, 8,  'VPN / Conectividad',                 1),
    (23, 8,  'Service terceros (proveedor externo)',       1),
    (24, 8,  'Instalación / Configuración',        1),
    (25, 8,  'Telefonía IP / VOIP',                1),
    (26, 8,  'Coordinación / Seguimiento',         1),
    (27, 8,  'Soporte SysAdmin (cliente)',      1),
    (28, 8,  'Firewall / Seguridad',               1),
    (29, 9,  'Presupuesto a proveedor',            1),
    (30, 10, 'Documentación',                      1);

-- Proveedores (13)
INSERT IGNORE INTO proveedores (id, nombre, activo) VALUES
    (1,  'Proveedor 01',                 1),
    (2,  'Proveedor 02',              1),
    (3,  'Proveedor 03',              1),
    (4,  'Proveedor 04',                1),
    (5,  'Proveedor 05',                1),
    (6,  'Proveedor 06',                1),
    (7,  'Proveedor 07',    1),
    (8,  'Proveedor 08',         1),
    (9,  'Proveedor 09',                 1),
    (10, 'Proveedor 10',     1),
    (11, 'Proveedor 11',              1),
    (12, 'Proveedor 12',                1),
    (13, 'Proveedor 13',                 1);

-- Canales (5). El canal real de los tickets importados es Web (id=1).
INSERT IGNORE INTO canales (id, nombre, activo) VALUES
    (1, 'Web',        1),
    (2, 'Email',      1),
    (3, 'WhatsApp',   1),
    (4, 'Teléfono',   1),
    (5, 'Presencial', 1);

-- Prioridades (3) con sus colores (paleta v3, brief § 2.3).
INSERT IGNORE INTO prioridades (id, nombre, color_hex) VALUES
    (1, 'Normal', '#1F6F5F'),
    (2, 'Media',  '#E4A13A'),
    (3, 'Alta',   '#C95549');

-- Estados (7) con orden, es_final, bloquea_edicion y colores (contrato § 12.2,
-- paleta v3 del brief § 2.3).
-- INSERT IGNORE: al re-ejecutar el seed no se alteran las filas ya existentes;
-- la actualización de colores de una base existente la hace
-- sql/migrations/2026_11_28_ui_colors.sql.
INSERT IGNORE INTO estados (id, nombre, orden, es_final, bloquea_edicion, color_hex) VALUES
    (1, 'Pendiente',  10, 0, 0, '#8064A8'),
    (2, 'Planificado', 20, 0, 0, '#3E7EA6'),
    (3, 'En curso',    30, 0, 0, '#E4A13A'),
    (4, 'En espera',   40, 0, 0, '#7A8C80'),
    (5, 'Resuelto',    50, 1, 0, '#2F8B69'),
    (6, 'Cerrado',     60, 1, 1, '#45564D'),
    (7, 'Cancelado',   70, 1, 1, '#C95549');

-- Configuración de IA (fila única id=1). Key vacía: se carga en Configuración.
INSERT IGNORE INTO config_ia (id, api_key, modelo, prompt_sistema, temperatura) VALUES (
    1,
    NULL,
    'openai/gpt-oss-20b',
    'Sos un asistente que clasifica tickets de soporte de una empresa de servicios de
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

Devolvé únicamente el JSON, sin markdown ni explicación.',
    0.20
);

-- Apariencia global (contrato § 14.2): fila única, verde por defecto.
INSERT IGNORE INTO config_apariencia (id, paleta) VALUES (1, 'verde');

-- Contador de IDs de tickets. El importador lo deja en 752.
INSERT IGNORE INTO contador_tickets (id, ultimo) VALUES (1, 0);
