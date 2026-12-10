-- =====================================================================================
-- GLP CONTROL — ACTUALIZACIÓN SEGURA: RESPALDO FISCAL MENSUAL Y ENVÍO DE FACTURAS
-- Motor objetivo: MariaDB 10.5+ / 11.8.x (Hostinger: 11.8.9-MariaDB-log)
-- Base de datos de referencia: u792059717_glp_control (utf8mb4_unicode_ci)
--
-- GARANTÍAS DE SEGURIDAD:
--   1. CERO DROP, TRUNCATE o DELETE; no toca ventas, ecf_documents ni turnos existentes.
--   2. 100% IDEMPOTENTE: utiliza ADD COLUMN IF NOT EXISTS y puede ejecutarse más de una vez.
-- =====================================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

ALTER TABLE `companies`
    ADD COLUMN IF NOT EXISTS `backup_email` varchar(255) DEFAULT NULL AFTER `email`,
    ADD COLUMN IF NOT EXISTS `auto_email_invoices` tinyint(1) NOT NULL DEFAULT 1 AFTER `backup_email`,
    ADD COLUMN IF NOT EXISTS `auto_email_attach_xml` tinyint(1) NOT NULL DEFAULT 0 AFTER `auto_email_invoices`;

ALTER TABLE `invoices`
    ADD COLUMN IF NOT EXISTS `customer_email` varchar(255) DEFAULT NULL AFTER `customer_address`,
    ADD COLUMN IF NOT EXISTS `emailed_at` timestamp NULL DEFAULT NULL AFTER `void_reason`,
    ADD COLUMN IF NOT EXISTS `emailed_to` varchar(255) DEFAULT NULL AFTER `emailed_at`;
