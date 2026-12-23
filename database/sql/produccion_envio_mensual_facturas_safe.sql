-- =====================================================================================
-- GLP CONTROL — ACTUALIZACIÓN SEGURA: ENVÍO AUTOMÁTICO MENSUAL DE FACTURAS Y CORREOS GUARDADOS
-- Motor objetivo: MariaDB 10.5+ / 11.8.x (Hostinger: 11.8.9-MariaDB-log)
-- Base de datos de referencia: u792059717_glp_control (utf8mb4_unicode_ci)
--
-- GARANTÍAS DE SEGURIDAD:
--   1. CERO DROP, TRUNCATE o DELETE; no toca ventas, facturas, ecf_documents ni turnos existentes.
--   2. 100% IDEMPOTENTE: utiliza ADD COLUMN IF NOT EXISTS, CREATE TABLE IF NOT EXISTS e INSERT IGNORE.
-- =====================================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

ALTER TABLE `companies`
    ADD COLUMN IF NOT EXISTS `monthly_auto_send_enabled` tinyint(1) NOT NULL DEFAULT 1 AFTER `auto_email_attach_xml`,
    ADD COLUMN IF NOT EXISTS `monthly_auto_send_package` varchar(30) NOT NULL DEFAULT 'zip_excel' AFTER `monthly_auto_send_enabled`,
    ADD COLUMN IF NOT EXISTS `monthly_auto_send_window_start` varchar(5) NOT NULL DEFAULT '01:00' AFTER `monthly_auto_send_package`,
    ADD COLUMN IF NOT EXISTS `monthly_auto_send_window_end` varchar(5) NOT NULL DEFAULT '05:00' AFTER `monthly_auto_send_window_start`,
    ADD COLUMN IF NOT EXISTS `monthly_auto_send_note` varchar(400) DEFAULT NULL AFTER `monthly_auto_send_window_end`;

CREATE TABLE IF NOT EXISTS `company_monthly_invoice_recipients` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `company_id` bigint unsigned NOT NULL,
    `email` varchar(255) NOT NULL,
    `label` varchar(100) DEFAULT NULL,
    `active` tinyint(1) NOT NULL DEFAULT 1,
    `source` varchar(30) NOT NULL DEFAULT 'manual_send',
    `added_by` bigint unsigned DEFAULT NULL,
    `last_sent_at` timestamp NULL DEFAULT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `cmir_company_email_unique` (`company_id`, `email`),
    KEY `cmir_company_active_idx` (`company_id`, `active`),
    KEY `cmir_added_by_idx` (`added_by`),
    CONSTRAINT `cmir_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `cmir_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `monthly_invoice_dispatch_logs` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `company_id` bigint unsigned NOT NULL,
    `period_month` varchar(7) NOT NULL,
    `status` varchar(30) NOT NULL DEFAULT 'processing',
    `package` varchar(30) NOT NULL DEFAULT 'zip_excel',
    `delivery_mode` varchar(30) DEFAULT NULL,
    `total_invoices` int unsigned NOT NULL DEFAULT 0,
    `valid_invoices` int unsigned NOT NULL DEFAULT 0,
    `voided_invoices` int unsigned NOT NULL DEFAULT 0,
    `total_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
    `recipients_json` json DEFAULT NULL,
    `delivered_recipients_json` json DEFAULT NULL,
    `failed_recipients_json` json DEFAULT NULL,
    `files_json` json DEFAULT NULL,
    `attempts` tinyint unsigned NOT NULL DEFAULT 0,
    `error_message` text DEFAULT NULL,
    `started_at` timestamp NULL DEFAULT NULL,
    `sent_at` timestamp NULL DEFAULT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `midl_company_period_unique` (`company_id`, `period_month`),
    KEY `midl_period_status_idx` (`period_month`, `status`),
    CONSTRAINT `midl_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migrar correos backup_email previos de forma segura e idempotente
INSERT IGNORE INTO `company_monthly_invoice_recipients` (
    `company_id`, `email`, `label`, `active`, `source`, `added_by`, `last_sent_at`, `created_at`, `updated_at`
)
SELECT
    `id`,
    LOWER(TRIM(`backup_email`)),
    'Correo de respaldo principal',
    1,
    'backup_migration',
    NULL,
    NULL,
    NOW(),
    NOW()
FROM `companies`
WHERE `backup_email` IS NOT NULL
  AND TRIM(`backup_email`) <> ''
  AND TRIM(`backup_email`) LIKE '%@%.%';
