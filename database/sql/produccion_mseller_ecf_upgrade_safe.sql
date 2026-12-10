-- =====================================================================================
-- GLP CONTROL — ACTUALIZACIÓN SEGURA DE BASE DE DATOS EN PRODUCCIÓN (FASE 6)
-- Motor objetivo: MariaDB 10.5+ / 11.8.x (Hostinger: 11.8.9-MariaDB-log)
-- Base de datos de referencia: u792059717_glp_control (utf8mb4_unicode_ci)
--
-- GARANTÍAS DE SEGURIDAD OPERATIVA (CLIENTES OPERANDO EN VIVO):
--   1. CERO sentencias destructivas: NO contiene DROP, TRUNCATE ni DELETE.
--   2. CERO sobreescritura de ventas, turnos de caja, facturas, tanques, lecturas,
--      clientes, usuarios, roles personalizados, auditoría ni pagos existentes.
--   3. 100% IDEMPOTENTE: utiliza CREATE TABLE IF NOT EXISTS, ADD COLUMN IF NOT EXISTS,
--      ADD INDEX IF NOT EXISTS e INSERT ... WHERE NOT EXISTS / INSERT IGNORE.
--      Puede ejecutarse más de una vez sin arrojar errores de columna/tabla duplicada.
--   4. Compatible con phpMyAdmin de Hostinger o consola mysql sin requerir permisos
--      especiales de rutinas (sin DELIMITER ni CREATE PROCEDURE).
-- =====================================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- -------------------------------------------------------------------------------------
-- 1. AJUSTES DE PAGOS Y CONSULTAS COMERCIALES (2026_10_03_000001 / 2026_10_26_210000)
-- -------------------------------------------------------------------------------------
ALTER TABLE `payment_settings`
    ADD COLUMN IF NOT EXISTS `phone` varchar(40) DEFAULT NULL AFTER `identity`,
    ADD COLUMN IF NOT EXISTS `email` varchar(120) DEFAULT NULL AFTER `phone`;

CREATE TABLE IF NOT EXISTS `commercial_inquiries` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `contact_name` varchar(120) NOT NULL,
    `company_name` varchar(160) NOT NULL,
    `phone` varchar(40) NOT NULL,
    `email` varchar(160) NOT NULL,
    `message` text DEFAULT NULL,
    `ip_hash` varchar(64) DEFAULT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `commercial_inquiries_email_index` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------------------
-- 2. EMPRESAS: ZARELAFACT (INACTIVO/COMPATIBILIDAD) + MSELLER MULTI-TENANT + DGII e-CF
--    + VERIFICACIÓN FISCAL DGII Y METADATOS DE CERTIFICADO DIGITAL .P12
--    (2026_10_26_000001 + 2026_10_28_000001 + 2026_10_28_000002)
-- -------------------------------------------------------------------------------------
ALTER TABLE `companies`
    ADD COLUMN IF NOT EXISTS `tax_verified_at` timestamp NULL DEFAULT NULL AFTER `tax_id`,
    ADD COLUMN IF NOT EXISTS `tax_status` varchar(30) DEFAULT NULL AFTER `tax_verified_at`,
    ADD COLUMN IF NOT EXISTS `tax_verification_hash` varchar(64) DEFAULT NULL AFTER `tax_status`,
    ADD COLUMN IF NOT EXISTS `economic_activity` varchar(255) DEFAULT NULL AFTER `tax_verification_hash`,
    ADD COLUMN IF NOT EXISTS `payment_regime` varchar(100) DEFAULT NULL AFTER `economic_activity`,
    ADD COLUMN IF NOT EXISTS `external_tenant_id` varchar(200) DEFAULT NULL AFTER `id`,
    ADD COLUMN IF NOT EXISTS `zarelafact_fiscal_account_id` varchar(100) DEFAULT NULL AFTER `external_tenant_id`,
    ADD COLUMN IF NOT EXISTS `zarelafact_production_state` varchar(30) NOT NULL DEFAULT 'inactive' AFTER `zarelafact_fiscal_account_id`,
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
    ADD COLUMN IF NOT EXISTS `ecf_certification_status` varchar(30) NOT NULL DEFAULT 'pending' AFTER `taxpayer_classification`,
    ADD COLUMN IF NOT EXISTS `electronic_issuer_since` date DEFAULT NULL AFTER `ecf_certification_status`,
    ADD COLUMN IF NOT EXISTS `ecf_certificate_uploaded_at` timestamp NULL DEFAULT NULL AFTER `electronic_issuer_since`,
    ADD COLUMN IF NOT EXISTS `ecf_certificate_expires_at` timestamp NULL DEFAULT NULL AFTER `ecf_certificate_uploaded_at`,
    ADD COLUMN IF NOT EXISTS `ecf_certificate_subject` varchar(255) DEFAULT NULL AFTER `ecf_certificate_expires_at`,
    ADD COLUMN IF NOT EXISTS `ecf_certificate_fingerprint` varchar(64) DEFAULT NULL AFTER `ecf_certificate_subject`,
    ADD COLUMN IF NOT EXISTS `contingency_mode` varchar(30) NOT NULL DEFAULT 'none' AFTER `ecf_certificate_fingerprint`,
    ADD COLUMN IF NOT EXISTS `contingency_started_at` datetime DEFAULT NULL AFTER `contingency_mode`,
    ADD COLUMN IF NOT EXISTS `contingency_notes` varchar(500) DEFAULT NULL AFTER `contingency_started_at`,
    ADD COLUMN IF NOT EXISTS `municipio_code` varchar(10) DEFAULT NULL AFTER `address`,
    ADD COLUMN IF NOT EXISTS `provincia_code` varchar(10) DEFAULT NULL AFTER `municipio_code`,
    ADD COLUMN IF NOT EXISTS `ecf_engine_mode` varchar(30) NOT NULL DEFAULT 'sellernet' AFTER `mseller_environment`,
    ADD COLUMN IF NOT EXISTS `ecf_custom_base_url` varchar(255) DEFAULT NULL AFTER `ecf_engine_mode`,
    ADD UNIQUE INDEX IF NOT EXISTS `companies_external_tenant_id_unique` (`external_tenant_id`);

-- -------------------------------------------------------------------------------------
-- 3. PLANES COMERCIALES, LICENCIAS Y ÓRDENES DE RENOVACIÓN:
--    ESQUEMA DE CUOTA INCLUIDA + EXCEDENTE FACTURABLE + TOPE DURO MAYORISTA (500 e-CF)
--    (2026_10_26_000003 + 2026_10_27_000010 + 2026_10_28_000001)
-- -------------------------------------------------------------------------------------
ALTER TABLE `commercial_plans`
    ADD COLUMN IF NOT EXISTS `annual_price` decimal(12,2) DEFAULT NULL AFTER `price`,
    ADD COLUMN IF NOT EXISTS `max_fiscal_invoices` int(10) UNSIGNED NOT NULL DEFAULT 50 AFTER `max_stations`,
    ADD COLUMN IF NOT EXISTS `extra_fiscal_invoice_price` decimal(10,2) NOT NULL DEFAULT 1.00 AFTER `max_fiscal_invoices`,
    ADD COLUMN IF NOT EXISTS `allow_overage` tinyint(1) NOT NULL DEFAULT 1 AFTER `extra_fiscal_invoice_price`,
    ADD COLUMN IF NOT EXISTS `hard_max_fiscal_invoices` int(10) UNSIGNED DEFAULT NULL AFTER `allow_overage`,
    ADD COLUMN IF NOT EXISTS `modules_configured` tinyint(1) NOT NULL DEFAULT 0 AFTER `features`;

ALTER TABLE `licenses`
    ADD COLUMN IF NOT EXISTS `max_fiscal_invoices` int(10) UNSIGNED DEFAULT 50 AFTER `max_stations`,
    ADD COLUMN IF NOT EXISTS `extra_fiscal_invoice_price` decimal(10,2) NOT NULL DEFAULT 1.00 AFTER `max_fiscal_invoices`,
    ADD COLUMN IF NOT EXISTS `allow_overage` tinyint(1) NOT NULL DEFAULT 1 AFTER `extra_fiscal_invoice_price`,
    ADD COLUMN IF NOT EXISTS `hard_max_fiscal_invoices` int(10) UNSIGNED DEFAULT NULL AFTER `allow_overage`,
    ADD COLUMN IF NOT EXISTS `fiscal_cycle_starts_at` datetime DEFAULT NULL AFTER `hard_max_fiscal_invoices`;

ALTER TABLE `checkout_orders`
    ADD COLUMN IF NOT EXISTS `order_type` varchar(40) NOT NULL DEFAULT 'new_subscription' AFTER `payment_method`,
    ADD COLUMN IF NOT EXISTS `renewal_period` varchar(30) DEFAULT NULL AFTER `order_type`,
    ADD COLUMN IF NOT EXISTS `discount_amount` decimal(12,2) NOT NULL DEFAULT 0.00 AFTER `tax`,
    ADD COLUMN IF NOT EXISTS `discount_percent` decimal(5,2) NOT NULL DEFAULT 0.00 AFTER `discount_amount`,
    ADD COLUMN IF NOT EXISTS `days_to_add` int(10) UNSIGNED DEFAULT NULL AFTER `discount_percent`,
    ADD COLUMN IF NOT EXISTS `fiscal_invoices_included` int(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `total`,
    ADD COLUMN IF NOT EXISTS `fiscal_invoices_used` int(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `fiscal_invoices_included`,
    ADD COLUMN IF NOT EXISTS `fiscal_invoices_extra` int(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `fiscal_invoices_used`,
    ADD COLUMN IF NOT EXISTS `fiscal_extra_amount` decimal(12,2) NOT NULL DEFAULT 0.00 AFTER `fiscal_invoices_extra`;

-- -------------------------------------------------------------------------------------
-- 4. ENTITLEMENTS, MÓDULOS Y AUDITORÍA MULTITENANT (2026_10_27_000010)
-- -------------------------------------------------------------------------------------
ALTER TABLE `system_modules`
    ADD COLUMN IF NOT EXISTS `kind` varchar(20) NOT NULL DEFAULT 'commercial' AFTER `icon`,
    ADD COLUMN IF NOT EXISTS `is_required` tinyint(1) NOT NULL DEFAULT 0 AFTER `kind`;

ALTER TABLE `audit_logs`
    ADD COLUMN IF NOT EXISTS `target_company_id` bigint(20) UNSIGNED DEFAULT NULL AFTER `company_id`,
    ADD INDEX IF NOT EXISTS `audit_logs_target_company_id_foreign` (`target_company_id`);

CREATE TABLE IF NOT EXISTS `system_module_dependencies` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `system_module_id` bigint(20) UNSIGNED NOT NULL,
    `depends_on_system_module_id` bigint(20) UNSIGNED NOT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `module_dependency_unique` (`system_module_id`, `depends_on_system_module_id`),
    KEY `system_module_dependencies_depends_on_system_module_id_foreign` (`depends_on_system_module_id`),
    CONSTRAINT `system_module_dependencies_system_module_id_foreign` FOREIGN KEY (`system_module_id`) REFERENCES `system_modules` (`id`) ON DELETE CASCADE,
    CONSTRAINT `system_module_dependencies_depends_on_system_module_id_foreign` FOREIGN KEY (`depends_on_system_module_id`) REFERENCES `system_modules` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `commercial_plan_module` (
    `commercial_plan_id` bigint(20) UNSIGNED NOT NULL,
    `system_module_id` bigint(20) UNSIGNED NOT NULL,
    PRIMARY KEY (`commercial_plan_id`, `system_module_id`),
    KEY `commercial_plan_module_system_module_id_foreign` (`system_module_id`),
    CONSTRAINT `commercial_plan_module_commercial_plan_id_foreign` FOREIGN KEY (`commercial_plan_id`) REFERENCES `commercial_plans` (`id`) ON DELETE CASCADE,
    CONSTRAINT `commercial_plan_module_system_module_id_foreign` FOREIGN KEY (`system_module_id`) REFERENCES `system_modules` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `commercial_plan_permission` (
    `commercial_plan_id` bigint(20) UNSIGNED NOT NULL,
    `permission_id` bigint(20) UNSIGNED NOT NULL,
    PRIMARY KEY (`commercial_plan_id`, `permission_id`),
    KEY `commercial_plan_permission_permission_id_foreign` (`permission_id`),
    CONSTRAINT `commercial_plan_permission_commercial_plan_id_foreign` FOREIGN KEY (`commercial_plan_id`) REFERENCES `commercial_plans` (`id`) ON DELETE CASCADE,
    CONSTRAINT `commercial_plan_permission_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `company_subscriptions` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` bigint(20) UNSIGNED NOT NULL,
    `commercial_plan_id` bigint(20) UNSIGNED DEFAULT NULL,
    `license_id` bigint(20) UNSIGNED DEFAULT NULL,
    `status` varchar(30) NOT NULL DEFAULT 'active',
    `source` varchar(40) NOT NULL DEFAULT 'migration',
    `billing_policy` varchar(40) NOT NULL DEFAULT 'manual_no_charge',
    `starts_at` datetime DEFAULT NULL,
    `ends_at` datetime DEFAULT NULL,
    `external_reference` varchar(120) DEFAULT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `company_subscriptions_company_id_unique` (`company_id`),
    KEY `company_subscriptions_commercial_plan_id_foreign` (`commercial_plan_id`),
    KEY `company_subscriptions_license_id_foreign` (`license_id`),
    CONSTRAINT `company_subscriptions_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `company_subscriptions_commercial_plan_id_foreign` FOREIGN KEY (`commercial_plan_id`) REFERENCES `commercial_plans` (`id`) ON DELETE SET NULL,
    CONSTRAINT `company_subscriptions_license_id_foreign` FOREIGN KEY (`license_id`) REFERENCES `licenses` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `license_station` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `license_id` bigint(20) UNSIGNED NOT NULL,
    `station_id` bigint(20) UNSIGNED NOT NULL,
    `status` varchar(20) NOT NULL DEFAULT 'active',
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `license_station_license_id_station_id_unique` (`license_id`, `station_id`),
    KEY `license_station_station_id_foreign` (`station_id`),
    CONSTRAINT `license_station_license_id_foreign` FOREIGN KEY (`license_id`) REFERENCES `licenses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `license_station_station_id_foreign` FOREIGN KEY (`station_id`) REFERENCES `stations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `company_module_overrides` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` bigint(20) UNSIGNED NOT NULL,
    `system_module_id` bigint(20) UNSIGNED NOT NULL,
    `effect` varchar(10) NOT NULL,
    `expires_at` datetime DEFAULT NULL,
    `reason` varchar(500) NOT NULL,
    `created_by` bigint(20) UNSIGNED DEFAULT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `company_module_override_unique` (`company_id`, `system_module_id`),
    KEY `company_module_overrides_system_module_id_foreign` (`system_module_id`),
    KEY `company_module_overrides_created_by_foreign` (`created_by`),
    CONSTRAINT `company_module_overrides_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `company_module_overrides_system_module_id_foreign` FOREIGN KEY (`system_module_id`) REFERENCES `system_modules` (`id`) ON DELETE CASCADE,
    CONSTRAINT `company_module_overrides_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `entitlement_events` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` bigint(20) UNSIGNED NOT NULL,
    `actor_id` bigint(20) UNSIGNED DEFAULT NULL,
    `event_type` varchar(60) NOT NULL,
    `from_plan_id` bigint(20) UNSIGNED DEFAULT NULL,
    `to_plan_id` bigint(20) UNSIGNED DEFAULT NULL,
    `reason` varchar(500) DEFAULT NULL,
    `before` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`before`)),
    `after` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`after`)),
    `idempotency_key` varchar(120) DEFAULT NULL,
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    UNIQUE KEY `entitlement_events_idempotency_key_unique` (`idempotency_key`),
    KEY `entitlement_events_company_id_created_at_index` (`company_id`, `created_at`),
    KEY `entitlement_events_actor_id_foreign` (`actor_id`),
    KEY `entitlement_events_from_plan_id_foreign` (`from_plan_id`),
    KEY `entitlement_events_to_plan_id_foreign` (`to_plan_id`),
    CONSTRAINT `entitlement_events_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `entitlement_events_actor_id_foreign` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `entitlement_events_from_plan_id_foreign` FOREIGN KEY (`from_plan_id`) REFERENCES `commercial_plans` (`id`) ON DELETE SET NULL,
    CONSTRAINT `entitlement_events_to_plan_id_foreign` FOREIGN KEY (`to_plan_id`) REFERENCES `commercial_plans` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------------------
-- 5. CLIENTES, COTIZACIONES, CUENTAS POR COBRAR E ÍTEMS DE VENTAS/FACTURAS
--    (2026_10_27_000010 + 2026_10_28_000001)
-- -------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customers` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` bigint(20) UNSIGNED NOT NULL,
    `primary_station_id` bigint(20) UNSIGNED DEFAULT NULL,
    `customer_tax_profile_id` bigint(20) UNSIGNED DEFAULT NULL,
    `type` varchar(20) NOT NULL DEFAULT 'business',
    `legal_name` varchar(180) NOT NULL,
    `trade_name` varchar(180) DEFAULT NULL,
    `tax_id` varchar(20) DEFAULT NULL,
    `email` varchar(255) DEFAULT NULL,
    `phone` varchar(40) DEFAULT NULL,
    `address` varchar(255) DEFAULT NULL,
    `province` varchar(80) DEFAULT NULL,
    `municipality` varchar(80) DEFAULT NULL,
    `segment` varchar(60) DEFAULT NULL,
    `notes` text DEFAULT NULL,
    `active` tinyint(1) NOT NULL DEFAULT 1,
    `blocked` tinyint(1) NOT NULL DEFAULT 0,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `customers_company_id_tax_id_unique` (`company_id`, `tax_id`),
    KEY `customers_company_id_legal_name_index` (`company_id`, `legal_name`),
    KEY `customers_primary_station_id_foreign` (`primary_station_id`),
    KEY `customers_customer_tax_profile_id_foreign` (`customer_tax_profile_id`),
    CONSTRAINT `customers_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `customers_primary_station_id_foreign` FOREIGN KEY (`primary_station_id`) REFERENCES `stations` (`id`) ON DELETE SET NULL,
    CONSTRAINT `customers_customer_tax_profile_id_foreign` FOREIGN KEY (`customer_tax_profile_id`) REFERENCES `customer_tax_profiles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_station` (
    `customer_id` bigint(20) UNSIGNED NOT NULL,
    `station_id` bigint(20) UNSIGNED NOT NULL,
    PRIMARY KEY (`customer_id`, `station_id`),
    KEY `customer_station_station_id_foreign` (`station_id`),
    CONSTRAINT `customer_station_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `customer_station_station_id_foreign` FOREIGN KEY (`station_id`) REFERENCES `stations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_credit_terms` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_id` bigint(20) UNSIGNED NOT NULL,
    `credit_limit` decimal(14,2) NOT NULL DEFAULT 0.00,
    `credit_days` smallint(5) UNSIGNED NOT NULL DEFAULT 0,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `customer_credit_terms_customer_id_unique` (`customer_id`),
    CONSTRAINT `customer_credit_terms_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `catalog_items` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` bigint(20) UNSIGNED NOT NULL,
    `sku` varchar(40) NOT NULL,
    `name` varchar(180) NOT NULL,
    `item_type` varchar(20) NOT NULL DEFAULT 'service',
    `unit` varchar(20) NOT NULL DEFAULT 'unidad',
    `price` decimal(14,4) NOT NULL DEFAULT 0.0000,
    `tax_rate` decimal(8,4) NOT NULL DEFAULT 0.0000,
    `active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `catalog_items_company_id_sku_unique` (`company_id`, `sku`),
    CONSTRAINT `catalog_items_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quote_sequences` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` bigint(20) UNSIGNED NOT NULL,
    `last_number` int(10) UNSIGNED NOT NULL DEFAULT 0,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `quote_sequences_company_id_unique` (`company_id`),
    CONSTRAINT `quote_sequences_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quotes` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` bigint(20) UNSIGNED NOT NULL,
    `station_id` bigint(20) UNSIGNED NOT NULL,
    `customer_id` bigint(20) UNSIGNED DEFAULT NULL,
    `created_by` bigint(20) UNSIGNED DEFAULT NULL,
    `number` varchar(40) NOT NULL,
    `status` varchar(30) NOT NULL DEFAULT 'draft',
    `issued_on` date DEFAULT NULL,
    `valid_until` date DEFAULT NULL,
    `currency` varchar(3) NOT NULL DEFAULT 'DOP',
    `payment_terms` varchar(20) NOT NULL DEFAULT 'cash',
    `credit_days` smallint(5) UNSIGNED NOT NULL DEFAULT 0,
    `notes` text DEFAULT NULL,
    `conditions` text DEFAULT NULL,
    `subtotal` decimal(14,2) NOT NULL DEFAULT 0.00,
    `discount_total` decimal(14,2) NOT NULL DEFAULT 0.00,
    `tax_total` decimal(14,2) NOT NULL DEFAULT 0.00,
    `total` decimal(14,2) NOT NULL DEFAULT 0.00,
    `invoice_id` bigint(20) UNSIGNED DEFAULT NULL,
    `sale_id` bigint(20) UNSIGNED DEFAULT NULL,
    `idempotency_key` varchar(120) DEFAULT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `quotes_company_id_number_unique` (`company_id`, `number`),
    UNIQUE KEY `quotes_invoice_id_unique` (`invoice_id`),
    UNIQUE KEY `quotes_sale_id_unique` (`sale_id`),
    UNIQUE KEY `quotes_idempotency_key_unique` (`idempotency_key`),
    KEY `quotes_company_id_status_valid_until_index` (`company_id`, `status`, `valid_until`),
    KEY `quotes_station_id_foreign` (`station_id`),
    KEY `quotes_customer_id_foreign` (`customer_id`),
    KEY `quotes_created_by_foreign` (`created_by`),
    CONSTRAINT `quotes_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `quotes_station_id_foreign` FOREIGN KEY (`station_id`) REFERENCES `stations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `quotes_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `quotes_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `quotes_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
    CONSTRAINT `quotes_sale_id_foreign` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quote_items` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `quote_id` bigint(20) UNSIGNED NOT NULL,
    `catalog_item_id` bigint(20) UNSIGNED DEFAULT NULL,
    `item_type` varchar(20) NOT NULL DEFAULT 'service',
    `description` varchar(255) NOT NULL,
    `quantity` decimal(14,4) NOT NULL,
    `unit` varchar(20) NOT NULL DEFAULT 'unidad',
    `unit_price` decimal(14,4) NOT NULL,
    `discount_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
    `tax_rate` decimal(8,4) NOT NULL DEFAULT 0.0000,
    `tax_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
    `line_total` decimal(14,2) NOT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `quote_items_quote_id_foreign` (`quote_id`),
    KEY `quote_items_catalog_item_id_foreign` (`catalog_item_id`),
    CONSTRAINT `quote_items_quote_id_foreign` FOREIGN KEY (`quote_id`) REFERENCES `quotes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `quote_items_catalog_item_id_foreign` FOREIGN KEY (`catalog_item_id`) REFERENCES `catalog_items` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quote_status_histories` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `quote_id` bigint(20) UNSIGNED NOT NULL,
    `user_id` bigint(20) UNSIGNED DEFAULT NULL,
    `from_status` varchar(30) DEFAULT NULL,
    `to_status` varchar(30) NOT NULL,
    `note` varchar(500) DEFAULT NULL,
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    KEY `quote_status_histories_quote_id_foreign` (`quote_id`),
    KEY `quote_status_histories_user_id_foreign` (`user_id`),
    CONSTRAINT `quote_status_histories_quote_id_foreign` FOREIGN KEY (`quote_id`) REFERENCES `quotes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `quote_status_histories_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `receivables` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` bigint(20) UNSIGNED NOT NULL,
    `station_id` bigint(20) UNSIGNED DEFAULT NULL,
    `customer_id` bigint(20) UNSIGNED NOT NULL,
    `invoice_id` bigint(20) UNSIGNED NOT NULL,
    `currency` varchar(3) NOT NULL DEFAULT 'DOP',
    `original_amount` decimal(14,2) NOT NULL,
    `issued_at` datetime NOT NULL,
    `due_at` datetime NOT NULL,
    `status` varchar(20) NOT NULL DEFAULT 'open',
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `receivables_invoice_id_unique` (`invoice_id`),
    KEY `receivables_company_id_customer_id_status_index` (`company_id`, `customer_id`, `status`),
    KEY `receivables_company_id_due_at_index` (`company_id`, `due_at`),
    KEY `receivables_station_id_foreign` (`station_id`),
    KEY `receivables_customer_id_foreign` (`customer_id`),
    CONSTRAINT `receivables_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `receivables_station_id_foreign` FOREIGN KEY (`station_id`) REFERENCES `stations` (`id`) ON DELETE SET NULL,
    CONSTRAINT `receivables_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `receivables_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_receipts` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` bigint(20) UNSIGNED NOT NULL,
    `station_id` bigint(20) UNSIGNED DEFAULT NULL,
    `customer_id` bigint(20) UNSIGNED NOT NULL,
    `received_by` bigint(20) UNSIGNED DEFAULT NULL,
    `number` varchar(40) NOT NULL,
    `amount` decimal(14,2) NOT NULL,
    `unapplied_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
    `currency` varchar(3) NOT NULL DEFAULT 'DOP',
    `payment_method` varchar(30) NOT NULL,
    `reference` varchar(120) DEFAULT NULL,
    `status` varchar(20) NOT NULL DEFAULT 'posted',
    `received_at` datetime NOT NULL,
    `idempotency_key` varchar(120) NOT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `customer_receipts_idempotency_key_unique` (`idempotency_key`),
    UNIQUE KEY `customer_receipts_company_id_number_unique` (`company_id`, `number`),
    KEY `customer_receipts_station_id_foreign` (`station_id`),
    KEY `customer_receipts_customer_id_foreign` (`customer_id`),
    KEY `customer_receipts_received_by_foreign` (`received_by`),
    CONSTRAINT `customer_receipts_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `customer_receipts_station_id_foreign` FOREIGN KEY (`station_id`) REFERENCES `stations` (`id`) ON DELETE SET NULL,
    CONSTRAINT `customer_receipts_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `customer_receipts_received_by_foreign` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `receipt_allocations` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_receipt_id` bigint(20) UNSIGNED NOT NULL,
    `receivable_id` bigint(20) UNSIGNED NOT NULL,
    `amount` decimal(14,2) NOT NULL,
    `idempotency_key` varchar(120) NOT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `receipt_allocations_idempotency_key_unique` (`idempotency_key`),
    UNIQUE KEY `receipt_receivable_unique` (`customer_receipt_id`, `receivable_id`),
    KEY `receipt_allocations_receivable_id_foreign` (`receivable_id`),
    CONSTRAINT `receipt_allocations_customer_receipt_id_foreign` FOREIGN KEY (`customer_receipt_id`) REFERENCES `customer_receipts` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `receipt_allocations_receivable_id_foreign` FOREIGN KEY (`receivable_id`) REFERENCES `receivables` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `receipt_reversals` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_receipt_id` bigint(20) UNSIGNED NOT NULL,
    `reversed_by` bigint(20) UNSIGNED DEFAULT NULL,
    `reason` varchar(500) NOT NULL,
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    UNIQUE KEY `receipt_reversals_customer_receipt_id_unique` (`customer_receipt_id`),
    KEY `receipt_reversals_reversed_by_foreign` (`reversed_by`),
    CONSTRAINT `receipt_reversals_customer_receipt_id_foreign` FOREIGN KEY (`customer_receipt_id`) REFERENCES `customer_receipts` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `receipt_reversals_reversed_by_foreign` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `receivable_movements` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `receivable_id` bigint(20) UNSIGNED NOT NULL,
    `type` varchar(30) NOT NULL,
    `amount` decimal(14,2) NOT NULL,
    `idempotency_key` varchar(120) NOT NULL,
    `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`metadata`)),
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    UNIQUE KEY `receivable_movements_idempotency_key_unique` (`idempotency_key`),
    KEY `receivable_movements_receivable_id_foreign` (`receivable_id`),
    CONSTRAINT `receivable_movements_receivable_id_foreign` FOREIGN KEY (`receivable_id`) REFERENCES `receivables` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sale_items` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `sale_id` bigint(20) UNSIGNED NOT NULL,
    `item_type` varchar(20) NOT NULL DEFAULT 'fuel',
    `description` varchar(255) NOT NULL,
    `quantity` decimal(14,4) NOT NULL,
    `unit` varchar(20) NOT NULL DEFAULT 'gal',
    `unit_price` decimal(14,4) NOT NULL,
    `discount_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
    `tax_rate` decimal(8,4) NOT NULL DEFAULT 0.0000,
    `tax_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
    `line_total` decimal(14,2) NOT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `sale_items_sale_id_foreign` (`sale_id`),
    CONSTRAINT `sale_items_sale_id_foreign` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invoice_items` (
    `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_id` bigint(20) UNSIGNED NOT NULL,
    `description` varchar(255) NOT NULL,
    `quantity` decimal(14,4) NOT NULL DEFAULT 1.0000,
    `unit_code` varchar(10) NOT NULL DEFAULT '43',
    `good_or_service` tinyint(3) UNSIGNED NOT NULL DEFAULT 1,
    `billing_indicator` tinyint(3) UNSIGNED DEFAULT NULL,
    `unit_price` decimal(14,4) NOT NULL DEFAULT 0.0000,
    `tax_rate` decimal(8,4) NOT NULL DEFAULT 0.0000,
    `withholding_itbis` decimal(14,2) NOT NULL DEFAULT 0.00,
    `withholding_isr` decimal(14,2) NOT NULL DEFAULT 0.00,
    `line_total` decimal(14,2) NOT NULL DEFAULT 0.00,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `invoice_items_invoice_id_foreign` (`invoice_id`),
    CONSTRAINT `invoice_items_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `invoice_items`
    ADD COLUMN IF NOT EXISTS `unit_code` varchar(10) NOT NULL DEFAULT '43' AFTER `quantity`,
    ADD COLUMN IF NOT EXISTS `good_or_service` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 AFTER `unit_code`,
    ADD COLUMN IF NOT EXISTS `billing_indicator` tinyint(3) UNSIGNED DEFAULT NULL AFTER `good_or_service`,
    ADD COLUMN IF NOT EXISTS `withholding_itbis` decimal(14,2) NOT NULL DEFAULT 0.00 AFTER `tax_rate`,
    ADD COLUMN IF NOT EXISTS `withholding_isr` decimal(14,2) NOT NULL DEFAULT 0.00 AFTER `withholding_itbis`;

ALTER TABLE `sales`
    ADD COLUMN IF NOT EXISTS `customer_id` bigint(20) UNSIGNED DEFAULT NULL AFTER `cashier_id`,
    ADD COLUMN IF NOT EXISTS `idempotency_key` varchar(120) DEFAULT NULL AFTER `sale_number`,
    ADD INDEX IF NOT EXISTS `sales_customer_id_foreign` (`customer_id`),
    ADD UNIQUE INDEX IF NOT EXISTS `sales_idempotency_key_unique` (`idempotency_key`);

-- -------------------------------------------------------------------------------------
-- 6. FACTURAS Y DOCUMENTOS ELECTRÓNICOS e-CF (E31..E47, ANECF, CONTINGENCIA, WEBHOOKS)
--    (2026_10_26_000002 + 2026_10_27_000010 + 2026_10_28_000001)
-- -------------------------------------------------------------------------------------
ALTER TABLE `invoices`
    ADD COLUMN IF NOT EXISTS `customer_id` bigint(20) UNSIGNED DEFAULT NULL AFTER `company_id`,
    ADD COLUMN IF NOT EXISTS `reference_invoice_id` bigint(20) UNSIGNED DEFAULT NULL AFTER `fiscal_authorization_id`,
    ADD COLUMN IF NOT EXISTS `modification_code` varchar(10) DEFAULT NULL AFTER `reference_invoice_id`,
    ADD COLUMN IF NOT EXISTS `modification_reason` varchar(255) DEFAULT NULL AFTER `modification_code`,
    ADD COLUMN IF NOT EXISTS `indicador_nota_credito` tinyint(3) UNSIGNED DEFAULT NULL AFTER `modification_reason`,
    ADD COLUMN IF NOT EXISTS `withholding_itbis` decimal(14,2) NOT NULL DEFAULT 0.00 AFTER `tax`,
    ADD COLUMN IF NOT EXISTS `withholding_isr` decimal(14,2) NOT NULL DEFAULT 0.00 AFTER `withholding_itbis`,
    ADD COLUMN IF NOT EXISTS `foreign_currency` varchar(3) DEFAULT NULL AFTER `currency`,
    ADD COLUMN IF NOT EXISTS `exchange_rate` decimal(12,4) DEFAULT NULL AFTER `foreign_currency`,
    ADD COLUMN IF NOT EXISTS `payment_condition` varchar(20) NOT NULL DEFAULT 'cash' AFTER `exchange_rate`,
    ADD COLUMN IF NOT EXISTS `additional_ecf_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`additional_ecf_data`)) AFTER `payment_condition`,
    ADD COLUMN IF NOT EXISTS `is_contingency` tinyint(1) NOT NULL DEFAULT 0 AFTER `additional_ecf_data`,
    ADD COLUMN IF NOT EXISTS `contingency_type` varchar(30) DEFAULT NULL AFTER `is_contingency`,
    ADD COLUMN IF NOT EXISTS `replaced_ncf` varchar(25) DEFAULT NULL AFTER `contingency_type`,
    ADD INDEX IF NOT EXISTS `invoices_customer_id_foreign` (`customer_id`),
    ADD INDEX IF NOT EXISTS `invoices_reference_invoice_id_foreign` (`reference_invoice_id`);

ALTER TABLE `ecf_documents`
    MODIFY COLUMN `invoice_id` bigint(20) UNSIGNED DEFAULT NULL,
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
-- 7. POBLADO NO DESTRUCTIVO DE DATOS DERIVADOS Y CATÁLOGOS DE SISTEMA
--    (Respeta 100% ventas en vivo, roles personalizados y datos existentes)
-- -------------------------------------------------------------------------------------

-- 7.1 Generar líneas sale_items únicamente para ventas históricas que aún no tengan detalle
INSERT INTO `sale_items` (
    `sale_id`, `item_type`, `description`, `quantity`, `unit`,
    `unit_price`, `discount_amount`, `tax_rate`, `tax_amount`, `line_total`,
    `created_at`, `updated_at`
)
SELECT
    s.`id`, 'fuel', 'GLP', s.`gallons`, 'gal',
    s.`unit_price`, 0.00, s.`tax_rate`, s.`tax`, s.`total`,
    COALESCE(s.`created_at`, UTC_TIMESTAMP()), COALESCE(s.`updated_at`, UTC_TIMESTAMP())
FROM `sales` s
WHERE NOT EXISTS (
    SELECT 1 FROM `sale_items` si WHERE si.`sale_id` = s.`id`
);

-- 7.2 Completar company_id en ecf_documents históricos donde aún sea NULL
UPDATE `ecf_documents` ed
INNER JOIN `invoices` inv ON inv.`id` = ed.`invoice_id`
SET ed.`company_id` = inv.`company_id`
WHERE ed.`company_id` IS NULL;

-- 7.3 Sincronizar módulos técnicos/comerciales nuevos sin alterar módulos existentes
INSERT INTO `system_modules` (`key`, `name`, `group_name`, `route_name`, `icon`, `kind`, `is_required`, `sort_order`, `active`, `created_at`, `updated_at`)
SELECT 'customers', 'Clientes', 'Operación', 'customers.index', 'profile', 'commercial', 0, 25, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `system_modules` WHERE `key` = 'customers');

INSERT INTO `system_modules` (`key`, `name`, `group_name`, `route_name`, `icon`, `kind`, `is_required`, `sort_order`, `active`, `created_at`, `updated_at`)
SELECT 'quotes', 'Cotizaciones', 'Operación', 'quotes.index', 'invoice-control', 'commercial', 0, 26, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `system_modules` WHERE `key` = 'quotes');

INSERT INTO `system_modules` (`key`, `name`, `group_name`, `route_name`, `icon`, `kind`, `is_required`, `sort_order`, `active`, `created_at`, `updated_at`)
SELECT 'receivables', 'Cuentas por cobrar', 'Administración', 'receivables.index', 'cash', 'commercial', 0, 85, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `system_modules` WHERE `key` = 'receivables');

INSERT INTO `system_modules` (`key`, `name`, `group_name`, `route_name`, `icon`, `kind`, `is_required`, `sort_order`, `active`, `created_at`, `updated_at`)
SELECT 'licensing', 'Licencia de la empresa', 'Sistema', 'license.pay', 'license', 'technical', 1, 105, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `system_modules` WHERE `key` = 'licensing');

UPDATE `system_modules`
SET `kind` = 'technical', `is_required` = 1
WHERE `key` IN ('dashboard', 'licensing', 'profile');

-- 7.4 Dependencias entre módulos (idempotente vía INSERT IGNORE sobre índice único)
INSERT IGNORE INTO `system_module_dependencies` (`system_module_id`, `depends_on_system_module_id`, `created_at`, `updated_at`)
SELECT m.`id`, d.`id`, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM `system_modules` m
INNER JOIN `system_modules` d ON (
    (m.`key` = 'quotes' AND d.`key` = 'customers') OR
    (m.`key` = 'purchases' AND d.`key` = 'suppliers') OR
    (m.`key` = 'invoice_control' AND d.`key` = 'sales') OR
    (m.`key` = 'receivables' AND d.`key` = 'customers')
);

-- 7.5 Permisos nuevos del catálogo de acceso (sin tocar permisos existentes)
INSERT INTO `permissions` (`system_module_id`, `key`, `name`, `created_at`, `updated_at`)
SELECT sm.`id`, p.`perm_key`, p.`perm_name`, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM (
    SELECT 'customers' AS `mod_key`, 'customers.view' AS `perm_key`, 'Ver clientes' AS `perm_name`
    UNION ALL SELECT 'customers', 'customers.create', 'Registrar clientes'
    UNION ALL SELECT 'customers', 'customers.update', 'Editar clientes'
    UNION ALL SELECT 'customers', 'customers.manage_credit', 'Administrar crédito'
    UNION ALL SELECT 'quotes', 'quotes.view', 'Ver cotizaciones'
    UNION ALL SELECT 'quotes', 'quotes.create', 'Crear cotizaciones'
    UNION ALL SELECT 'quotes', 'quotes.update', 'Editar borradores'
    UNION ALL SELECT 'quotes', 'quotes.issue', 'Emitir cotizaciones'
    UNION ALL SELECT 'quotes', 'quotes.approve', 'Aprobar o rechazar cotizaciones'
    UNION ALL SELECT 'quotes', 'quotes.convert', 'Convertir cotizaciones'
    UNION ALL SELECT 'quotes', 'quotes.cancel', 'Cancelar cotizaciones'
    UNION ALL SELECT 'receivables', 'receivables.view', 'Ver cuentas por cobrar'
    UNION ALL SELECT 'receivables', 'receivables.collect', 'Registrar cobros'
    UNION ALL SELECT 'receivables', 'receivables.reverse', 'Revertir cobros'
    UNION ALL SELECT 'receivables', 'receivables.export', 'Exportar cartera'
    UNION ALL SELECT 'licensing', 'licensing.pay', 'Renovar la licencia de la empresa'
) p
INNER JOIN `system_modules` sm ON sm.`key` = p.`mod_key`
WHERE NOT EXISTS (
    SELECT 1 FROM `permissions` existing WHERE existing.`key` = p.`perm_key`
);

-- 7.6 Asignar los permisos nuevos a roles owner/admin (y licensing.pay a accountant) sin borrar permisos existentes
INSERT IGNORE INTO `permission_role` (`permission_id`, `role_id`)
SELECT p.`id`, r.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('owner', 'admin');

INSERT IGNORE INTO `permission_role` (`permission_id`, `role_id`)
SELECT p.`id`, r.`id`
FROM `roles` r
INNER JOIN `permissions` p ON p.`key` = 'licensing.pay'
WHERE r.`slug` = 'accountant';

-- -------------------------------------------------------------------------------------
-- 8. REGISTRO IDEMPOTENTE EN LA TABLA `migrations` DE LARAVEL
--    Evita que `php artisan migrate` intente recrear tablas/columnas ya aplicadas.
-- -------------------------------------------------------------------------------------
SET @next_batch := (SELECT COALESCE(MAX(`batch`), 3) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT m.`migration_name`, @next_batch
FROM (
    SELECT '2026_10_03_000001_add_renewal_fields_and_payment_contact_settings' AS `migration_name`
    UNION ALL SELECT '2026_10_26_000001_add_zarelafact_fields_to_companies_table'
    UNION ALL SELECT '2026_10_26_000002_add_reference_to_invoices_table'
    UNION ALL SELECT '2026_10_26_000003_add_fiscal_limits_and_overage_tables'
    UNION ALL SELECT '2026_10_26_210000_create_commercial_inquiries_table'
    UNION ALL SELECT '2026_10_27_000010_create_entitlements_and_commercial_documents'
    UNION ALL SELECT '2026_10_28_000001_add_mseller_multitenant_and_dgii_ecf_support'
    UNION ALL SELECT '2026_10_28_000002_add_tax_verification_and_certificate_metadata_to_companies_table'
    UNION ALL SELECT '2026_11_08_000001_add_ecf_engine_fields_to_companies_table'
    UNION ALL SELECT '2026_11_08_000002_make_invoice_id_nullable_on_ecf_documents_table'
) m
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations` existing WHERE existing.`migration` = m.`migration_name`
);

-- =====================================================================================
-- 9. (OPCIONAL) EJEMPLO COMERCIAL PARA CONFIGURAR SU ESQUEMA DE 150 INCLUIDOS / TOPE 500
--    Nota: También puede configurarlo visualmente desde /master/plans y /master/companies/{id}
--    Descomente y ajuste tarifas según su política comercial si desea aplicarlo vía SQL:
-- =====================================================================================
-- UPDATE `commercial_plans`
-- SET
--     `max_fiscal_invoices` = 150,           -- Comprobantes incluidos en tu plan GLP Control
--     `extra_fiscal_invoice_price` = 3.50,   -- Tu tarifa RD$ por cada e-CF extra sobre los 150
--     `allow_overage` = 1,                   -- Permitir excedentes facturables en la renovación
--     `hard_max_fiscal_invoices` = 500       -- Tope duro del plan mayorista de 500 que pagas en MSeller
-- WHERE `code` = 'profesional';
