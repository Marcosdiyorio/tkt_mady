-- tkt Mady — migración de colores de catálogos v3
-- Fecha: 2026-11-28. Contrato: docs/contratos.md § 13.2 / plan § 10.
-- Brief visual: docs/design-brief.md § 2.3.
--
-- Aplicar sobre una base existente (tkt_mady), después del backup:
--   docker compose exec -T db mariadb -utkt -ptktpass tkt_mady \
--     < sql/migrations/2026_11_28_ui_colors.sql
--
-- Compatible MariaDB/MySQL. Solo actualiza color_hex de estados y prioridades
-- por nombre; no toca tickets, clientes ni otros catálogos. Idempotente:
-- re-ejecutarlo no cambia el resultado.

SET NAMES utf8mb4;

UPDATE estados SET color_hex = '#8064A8' WHERE nombre = 'Pendiente';
UPDATE estados SET color_hex = '#3E7EA6' WHERE nombre = 'Planificado';
UPDATE estados SET color_hex = '#E4A13A' WHERE nombre = 'En curso';
UPDATE estados SET color_hex = '#7A8C80' WHERE nombre = 'En espera';
UPDATE estados SET color_hex = '#2F8B69' WHERE nombre = 'Resuelto';
UPDATE estados SET color_hex = '#45564D' WHERE nombre = 'Cerrado';
UPDATE estados SET color_hex = '#C95549' WHERE nombre = 'Cancelado';

UPDATE prioridades SET color_hex = '#1F6F5F' WHERE nombre = 'Normal';
UPDATE prioridades SET color_hex = '#E4A13A' WHERE nombre = 'Media';
UPDATE prioridades SET color_hex = '#C95549' WHERE nombre = 'Alta';
