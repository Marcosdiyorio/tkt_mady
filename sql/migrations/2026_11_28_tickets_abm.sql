-- tkt Mady — migración de esquema v2 (tickets ABM y cierre automático)
-- Fecha: 2026-11-28. Contrato: docs/contratos.md § 12.2 / plan § 9.2.
--
-- Aplicar sobre una base v1 existente (tkt_mady), después del backup:
--   docker compose exec -T db mariadb -utkt -ptktpass tkt_mady \
--     < sql/migrations/2026_11_28_tickets_abm.sql
--
-- MariaDB 11: los IF NOT EXISTS hacen inofensiva una re-ejecución accidental.
-- No crea la base, no hace USE, no toca datos de tickets.

ALTER TABLE estados
  ADD COLUMN IF NOT EXISTS orden TINYINT NOT NULL DEFAULT 50 AFTER nombre,
  ADD COLUMN IF NOT EXISTS bloquea_edicion TINYINT(1) NOT NULL DEFAULT 0 AFTER es_final;

ALTER TABLE tickets
  ADD COLUMN IF NOT EXISTS fecha_cierre_programado DATE NULL AFTER fecha_resolucion,
  ADD COLUMN IF NOT EXISTS fecha_cierre DATE NULL AFTER fecha_cierre_programado,
  ADD KEY IF NOT EXISTS idx_tickets_cierre (estado_id, fecha_cierre_programado);

CREATE TABLE IF NOT EXISTS ticket_comentarios (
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

-- Catálogo de estados: orden de presentación y bloqueo de edición.
-- es_final no se modifica (ya era correcto en v1).
UPDATE estados SET orden = 10, bloquea_edicion = 0 WHERE nombre = 'Pendiente';
UPDATE estados SET orden = 20, bloquea_edicion = 0 WHERE nombre = 'Planificado';
UPDATE estados SET orden = 30, bloquea_edicion = 0 WHERE nombre = 'En curso';
UPDATE estados SET orden = 40, bloquea_edicion = 0 WHERE nombre = 'En espera';
UPDATE estados SET orden = 50, bloquea_edicion = 0 WHERE nombre = 'Resuelto';
UPDATE estados SET orden = 60, bloquea_edicion = 1 WHERE nombre = 'Cerrado';
UPDATE estados SET orden = 70, bloquea_edicion = 1 WHERE nombre = 'Cancelado';
