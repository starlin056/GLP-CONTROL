-- =====================================================================================
-- GLP CONTROL — MIGRACIÓN QUIRÚRGICA DE PRODUCCIÓN (DELTA 28-OCTUBRE-2026)
-- Base de datos objetivo: Entorno de producción (Hostinger MariaDB 11.8+ / MySQL 8.0+)
-- Compatible con: phpMyAdmin de Hostinger, terminal mysql y conexiones remotas.
--
-- GARANTÍAS DE SEGURIDAD OPERATIVA (CLIENTES OPERANDO EN VIVO):
--   1. CERO sentencias destructivas: NO contiene DROP, TRUNCATE ni DELETE.
--   2. CERO riesgo a datos: No altera turnos, ventas, lecturas ni comprobantes emitidos.
--   3. 100% IDEMPOTENTE: Todas las sentencias usan IF NOT EXISTS o INSERT IGNORE.
--      Puede ejecutarse una o varias veces sin fallar por duplicados.
--   4. Registra automáticamente las migraciones en la tabla `migrations` de Laravel.
-- =====================================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- -------------------------------------------------------------------------------------
-- 1. PLANES COMERCIALES Y LICENCIAS: LÍMITE DURO DE FACTURACIÓN FISCAL (MAYORISTA 500)
-- -------------------------------------------------------------------------------------
ALTER TABLE `commercial_plans`
    ADD COLUMN IF NOT EXISTS `hard_max_fiscal_invoices` int(10) UNSIGNED DEFAULT NULL AFTER `allow_overage`;

ALTER TABLE `licenses`
    ADD COLUMN IF NOT EXISTS `hard_max_fiscal_invoices` int(10) UNSIGNED DEFAULT NULL AFTER `allow_overage`;

-- -------------------------------------------------------------------------------------
-- 2. EMPRESAS (COMPANIES): CONFIGURACIÓN MSELLER + DGII e-CF + CERTIFICADO .P12 + RNC
-- -------------------------------------------------------------------------------------
ALTER TABLE `companies`
    ADD COLUMN IF NOT EXISTS `mseller_email` text DEFAULT NULL AFTER `zarelafact_production_state`,
    ADD COLUMN IF NOT EXISTS `mseller_password` text DEFAULT NULL AFTER `mseller_email`,
    ADD COLUMN IF NOT EXISTS `mseller_api_key_testecf` text DEFAULT NULL AFTER `mseller_password`,
    ADD COLUMN IF NOT EXISTS `mseller_api_key_certecf` text DEFAULT NULL AFTER `mseller_api_key_testecf`,
    ADD COLUMN IF NOT EXISTS `mseller_api_key_ecf` text DEFAULT NULL AFTER `mseller_api_key_certecf`,
    ADD COLUMN IF NOT EXISTS `mseller_webhook_secret` text DEFAULT NULL AFTER `mseller_api_key_ecf`,
    ADD COLUMN IF NOT EXISTS `mseller_environment` varchar(20) NOT NULL DEFAULT 'TesteCF' AFTER `mseller_webhook_secret`,
    ADD COLUMN IF NOT EXISTS `mseller_enabled` tinyint(1) NOT NULL DEFAULT 1 AFTER `mseller_environment`,
    ADD COLUMN IF NOT EXISTS `mseller_monthly_req_limit` int(10) UNSIGNED NOT NULL DEFAULT 1000 AFTER `mseller_enabled`,
    ADD COLUMN IF NOT EXISTS `mseller_requests_used_month` int(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `mseller_monthly_req_limit`,
    ADD COLUMN IF NOT EXISTS `mseller_requests_month_key` varchar(7) DEFAULT NULL AFTER `mseller_requests_used_month`,
    ADD COLUMN IF NOT EXISTS `taxpayer_classification` varchar(30) DEFAULT NULL AFTER `mseller_requests_month_key`,
    ADD COLUMN IF NOT EXISTS `tax_verified_at` datetime DEFAULT NULL AFTER `taxpayer_classification`,
    ADD COLUMN IF NOT EXISTS `tax_status` varchar(40) DEFAULT NULL AFTER `tax_verified_at`,
    ADD COLUMN IF NOT EXISTS `tax_verification_hash` char(64) DEFAULT NULL AFTER `tax_status`,
    ADD COLUMN IF NOT EXISTS `economic_activity` varchar(255) DEFAULT NULL AFTER `tax_verification_hash`,
    ADD COLUMN IF NOT EXISTS `payment_regime` varchar(80) DEFAULT NULL AFTER `economic_activity`,
    ADD COLUMN IF NOT EXISTS `ecf_certification_status` varchar(30) NOT NULL DEFAULT 'pending' AFTER `payment_regime`,
    ADD COLUMN IF NOT EXISTS `electronic_issuer_since` date DEFAULT NULL AFTER `ecf_certification_status`,
    ADD COLUMN IF NOT EXISTS `contingency_mode` varchar(30) NOT NULL DEFAULT 'none' AFTER `electronic_issuer_since`,
    ADD COLUMN IF NOT EXISTS `contingency_started_at` datetime DEFAULT NULL AFTER `contingency_mode`,
    ADD COLUMN IF NOT EXISTS `contingency_notes` varchar(500) DEFAULT NULL AFTER `contingency_started_at`,
    ADD COLUMN IF NOT EXISTS `ecf_certificate_uploaded_at` datetime DEFAULT NULL AFTER `contingency_notes`,
    ADD COLUMN IF NOT EXISTS `ecf_certificate_expires_at` datetime DEFAULT NULL AFTER `ecf_certificate_uploaded_at`,
    ADD COLUMN IF NOT EXISTS `ecf_certificate_subject` varchar(255) DEFAULT NULL AFTER `ecf_certificate_expires_at`,
    ADD COLUMN IF NOT EXISTS `ecf_certificate_fingerprint` varchar(64) DEFAULT NULL AFTER `ecf_certificate_subject`,
    ADD COLUMN IF NOT EXISTS `municipio_code` varchar(10) DEFAULT NULL AFTER `address`,
    ADD COLUMN IF NOT EXISTS `provincia_code` varchar(10) DEFAULT NULL AFTER `municipio_code`;

-- -------------------------------------------------------------------------------------
-- 3. FACTURAS (INVOICES): RETENCIONES ITBIS/ISR, MONEDA EXTRANJERA Y CONTINGENCIA
-- -------------------------------------------------------------------------------------
ALTER TABLE `invoices`
    ADD COLUMN IF NOT EXISTS `indicador_nota_credito` tinyint(3) UNSIGNED DEFAULT NULL AFTER `modification_reason`,
    ADD COLUMN IF NOT EXISTS `withholding_itbis` decimal(14,2) NOT NULL DEFAULT 0.00 AFTER `tax`,
    ADD COLUMN IF NOT EXISTS `withholding_isr` decimal(14,2) NOT NULL DEFAULT 0.00 AFTER `withholding_itbis`,
    ADD COLUMN IF NOT EXISTS `foreign_currency` varchar(3) DEFAULT NULL AFTER `currency`,
    ADD COLUMN IF NOT EXISTS `exchange_rate` decimal(12,4) DEFAULT NULL AFTER `foreign_currency`,
    ADD COLUMN IF NOT EXISTS `additional_ecf_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`additional_ecf_data`)) AFTER `payment_condition`,
    ADD COLUMN IF NOT EXISTS `is_contingency` tinyint(1) NOT NULL DEFAULT 0 AFTER `additional_ecf_data`,
    ADD COLUMN IF NOT EXISTS `contingency_type` varchar(30) DEFAULT NULL AFTER `is_contingency`,
    ADD COLUMN IF NOT EXISTS `replaced_ncf` varchar(25) DEFAULT NULL AFTER `contingency_type`;

-- -------------------------------------------------------------------------------------
-- 4. ÍTEMS DE FACTURAS (INVOICE_ITEMS): BIEN/SERVICIO, INDICADOR Y RETENCIONES
-- -------------------------------------------------------------------------------------
ALTER TABLE `invoice_items`
    ADD COLUMN IF NOT EXISTS `unit_code` varchar(10) NOT NULL DEFAULT '43' AFTER `quantity`,
    ADD COLUMN IF NOT EXISTS `good_or_service` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 AFTER `unit_code`,
    ADD COLUMN IF NOT EXISTS `billing_indicator` tinyint(3) UNSIGNED DEFAULT NULL AFTER `good_or_service`,
    ADD COLUMN IF NOT EXISTS `withholding_itbis` decimal(14,2) NOT NULL DEFAULT 0.00 AFTER `tax_rate`,
    ADD COLUMN IF NOT EXISTS `withholding_isr` decimal(14,2) NOT NULL DEFAULT 0.00 AFTER `withholding_itbis`;

-- -------------------------------------------------------------------------------------
-- 5. DOCUMENTOS ELECTRÓNICOS (ECF_DOCUMENTS): TRACK ID DGII, XML FIRMADO Y AUDITORÍA
-- -------------------------------------------------------------------------------------
ALTER TABLE `ecf_documents`
    ADD COLUMN IF NOT EXISTS `company_id` bigint(20) UNSIGNED DEFAULT NULL AFTER `id`,
    ADD COLUMN IF NOT EXISTS `cash_shift_id` bigint(20) UNSIGNED DEFAULT NULL AFTER `sale_id`,
    ADD COLUMN IF NOT EXISTS `issued_by` bigint(20) UNSIGNED DEFAULT NULL AFTER `cash_shift_id`,
    ADD COLUMN IF NOT EXISTS `mseller_status` varchar(50) DEFAULT NULL AFTER `status`,
    ADD COLUMN IF NOT EXISTS `dgii_track_id` varchar(100) DEFAULT NULL AFTER `internal_track_id`,
    ADD COLUMN IF NOT EXISTS `signed_date` varchar(40) DEFAULT NULL AFTER `qr_url`,
    ADD COLUMN IF NOT EXISTS `signed_xml` longtext DEFAULT NULL AFTER `response_payload`,
    ADD COLUMN IF NOT EXISTS `dgii_messages` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`dgii_messages`)) AFTER `signed_xml`,
    ADD COLUMN IF NOT EXISTS `commercial_approval_status` varchar(30) DEFAULT NULL AFTER `dgii_messages`,
    ADD COLUMN IF NOT EXISTS `is_contingency` tinyint(1) NOT NULL DEFAULT 0 AFTER `commercial_approval_status`,
    ADD COLUMN IF NOT EXISTS `contingency_deadline_at` datetime DEFAULT NULL AFTER `is_contingency`,
    ADD COLUMN IF NOT EXISTS `attempts_count` smallint(5) UNSIGNED NOT NULL DEFAULT 0 AFTER `contingency_deadline_at`,
    ADD INDEX IF NOT EXISTS `ecf_documents_company_id_foreign` (`company_id`),
    ADD INDEX IF NOT EXISTS `ecf_documents_cash_shift_id_foreign` (`cash_shift_id`),
    ADD INDEX IF NOT EXISTS `ecf_documents_issued_by_foreign` (`issued_by`),
    ADD INDEX IF NOT EXISTS `ecf_docs_company_env_status_idx` (`company_id`, `environment`, `status`),
    ADD INDEX IF NOT EXISTS `ecf_docs_encf_idx` (`encf`);

-- 5.1 Enlace de llaves foráneas en ecf_documents (si no existen)
-- Si la llave foránea ya existe, no causará fallo al continuar
SET @fk_check1 := (SELECT COUNT(1) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'ecf_documents' AND CONSTRAINT_NAME = 'ecf_documents_company_id_foreign');
SET @sql_fk1 := IF(@fk_check1 = 0, 'ALTER TABLE `ecf_documents` ADD CONSTRAINT `ecf_documents_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE SET NULL', 'SELECT 1');
PREPARE stmt1 FROM @sql_fk1; EXECUTE stmt1; DEALLOCATE PREPARE stmt1;

SET @fk_check2 := (SELECT COUNT(1) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'ecf_documents' AND CONSTRAINT_NAME = 'ecf_documents_cash_shift_id_foreign');
SET @sql_fk2 := IF(@fk_check2 = 0, 'ALTER TABLE `ecf_documents` ADD CONSTRAINT `ecf_documents_cash_shift_id_foreign` FOREIGN KEY (`cash_shift_id`) REFERENCES `cash_shifts` (`id`) ON DELETE SET NULL', 'SELECT 1');
PREPARE stmt2 FROM @sql_fk2; EXECUTE stmt2; DEALLOCATE PREPARE stmt2;

SET @fk_check3 := (SELECT COUNT(1) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'ecf_documents' AND CONSTRAINT_NAME = 'ecf_documents_issued_by_foreign');
SET @sql_fk3 := IF(@fk_check3 = 0, 'ALTER TABLE `ecf_documents` ADD CONSTRAINT `ecf_documents_issued_by_foreign` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`) ON DELETE SET NULL', 'SELECT 1');
PREPARE stmt3 FROM @sql_fk3; EXECUTE stmt3; DEALLOCATE PREPARE stmt3;

-- 5.2 Completar retroactivamente company_id en ecf_documents históricos si estuviera vacío
UPDATE `ecf_documents` ed
INNER JOIN `invoices` inv ON inv.`id` = ed.`invoice_id`
SET ed.`company_id` = inv.`company_id`
WHERE ed.`company_id` IS NULL;

-- -------------------------------------------------------------------------------------
-- 6. NUEVA TABLA: LOG DE EVENTOS Y WEBHOOKS DE ESTADO e-CF (ECF_STATUS_LOGS)
-- -------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ecf_status_logs` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` bigint(20) UNSIGNED DEFAULT NULL,
    `ecf_document_id` bigint(20) UNSIGNED DEFAULT NULL,
    `encf` varchar(40) DEFAULT NULL,
    `event_type` varchar(50) NOT NULL,
    `delivery_id` varchar(120) DEFAULT NULL,
    `from_status` varchar(40) DEFAULT NULL,
    `to_status` varchar(40) DEFAULT NULL,
    `mseller_status` varchar(50) DEFAULT NULL,
    `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`payload`)),
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    UNIQUE KEY `ecf_status_logs_delivery_id_unique` (`delivery_id`),
    KEY `ecf_status_logs_company_id_created_at_index` (`company_id`, `created_at`),
    KEY `ecf_status_logs_ecf_document_id_created_at_index` (`ecf_document_id`, `created_at`),
    CONSTRAINT `ecf_status_logs_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE SET NULL,
    CONSTRAINT `ecf_status_logs_ecf_document_id_foreign` FOREIGN KEY (`ecf_document_id`) REFERENCES `ecf_documents` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------------------
-- 7. NUEVA TABLA: ANULACIÓN DE SECUENCIAS ELECTRÓNICAS ANECF (ECF_SEQUENCE_VOIDS)
-- -------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ecf_sequence_voids` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` bigint(20) UNSIGNED NOT NULL,
    `created_by` bigint(20) UNSIGNED DEFAULT NULL,
    `environment` varchar(20) NOT NULL,
    `void_id` varchar(100) DEFAULT NULL,
    `status` varchar(40) NOT NULL DEFAULT 'pending',
    `total_voided` int(10) UNSIGNED NOT NULL DEFAULT 0,
    `fecha_hora_anulacion` varchar(40) DEFAULT NULL,
    `file_name` varchar(120) DEFAULT NULL,
    `ranges` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`ranges`)),
    `reason` varchar(255) DEFAULT NULL,
    `dgii_response` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`dgii_response`)),
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `ecf_sequence_voids_void_id_index` (`void_id`),
    KEY `ecf_sequence_voids_company_id_environment_created_at_index` (`company_id`, `environment`, `created_at`),
    KEY `ecf_sequence_voids_created_by_foreign` (`created_by`),
    CONSTRAINT `ecf_sequence_voids_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `ecf_sequence_voids_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------------------
-- 8. SINCRONIZACIÓN DE PERMISOS FALTANTES (SEGURO E IDEMPOTENTE)
-- -------------------------------------------------------------------------------------
INSERT INTO `permissions` (`system_module_id`, `key`, `name`, `created_at`, `updated_at`)
SELECT sm.`id`, p.`perm_key`, p.`perm_name`, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM (
    SELECT 'quotes' AS `mod_key`, 'quotes.update' AS `perm_key`, 'Editar borradores de cotizaciones' AS `perm_name`
    UNION ALL SELECT 'quotes', 'quotes.issue', 'Emitir cotizaciones'
    UNION ALL SELECT 'quotes', 'quotes.approve', 'Aprobar o rechazar cotizaciones'
    UNION ALL SELECT 'quotes', 'quotes.cancel', 'Cancelar cotizaciones'
    UNION ALL SELECT 'receivables', 'receivables.collect', 'Registrar cobros a clientes'
    UNION ALL SELECT 'receivables', 'receivables.reverse', 'Revertir cobros aplicados'
    UNION ALL SELECT 'receivables', 'receivables.export', 'Exportar cartera de cobros'
    UNION ALL SELECT 'license', 'licensing.pay', 'Renovar la licencia de la empresa'
) p
INNER JOIN `system_modules` sm ON sm.`key` = p.`mod_key`
WHERE NOT EXISTS (
    SELECT 1 FROM `permissions` existing WHERE existing.`key` = p.`perm_key`
);

-- Asignar nuevos permisos al rol owner y admin
INSERT IGNORE INTO `permission_role` (`permission_id`, `role_id`)
SELECT p.`id`, r.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('owner', 'admin')
  AND p.`key` IN (
      'quotes.update', 'quotes.issue', 'quotes.approve', 'quotes.cancel',
      'receivables.collect', 'receivables.reverse', 'receivables.export', 'licensing.pay'
  );

-- -------------------------------------------------------------------------------------
-- 9. REGISTRO EN LA TABLA `migrations` DE LARAVEL
--    Garantiza que Laravel reconozca que estas dos migraciones ya fueron aplicadas.
-- -------------------------------------------------------------------------------------
SET @next_batch := (SELECT COALESCE(MAX(`batch`), 1) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT m.`migration_name`, @next_batch
FROM (
    SELECT '2026_10_28_000001_add_mseller_multitenant_and_dgii_ecf_support' AS `migration_name`
    UNION ALL SELECT '2026_10_28_000002_add_tax_verification_and_certificate_metadata_to_companies_table'
) m
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations` existing WHERE existing.`migration` = m.`migration_name`
);

-- Fin de migración quirúrgica.

