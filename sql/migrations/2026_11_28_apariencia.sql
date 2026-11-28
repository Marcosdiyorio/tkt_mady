-- tkt Mady — migración de apariencia global v4
-- Fecha: 2026-11-28. Contrato: docs/contratos.md § 14.2.1 / plan § 11.
-- Fuentes: docs/paletas.md y docs/design-brief.md § 2.4.
--
-- Aplicar sobre una base existente (tkt_mady), después del backup:
--   docker compose exec -T db mariadb -utkt -ptktpass tkt_mady \
--     < sql/migrations/2026_11_28_apariencia.sql
--
-- Compatible MariaDB/MySQL. Idempotente: CREATE TABLE IF NOT EXISTS + INSERT
-- ... ON DUPLICATE KEY UPDATE id=id. No toca tickets, catálogos, usuarios ni
-- config_ia; la whitelist de paletas se valida en PHP (inc/apariencia.php).

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS config_apariencia (
    id TINYINT NOT NULL PRIMARY KEY DEFAULT 1,
    paleta VARCHAR(20) NOT NULL DEFAULT 'verde',
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO config_apariencia (id, paleta) VALUES (1, 'verde')
    ON DUPLICATE KEY UPDATE id = id;
