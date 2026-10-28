<?php

$pdo = new PDO('mysql:host=127.0.0.1;dbname=glp_control_prod_test;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$sql = [];

$sql[] = "-- ==========================================================================";
$sql[] = "-- GLP CONTROL v1.2.0 - SCRIPT DE ACTUALIZACION DE BASE DE DATOS PARA HOSTINGER";
$sql[] = "-- Ejecutar directamente en phpMyAdmin seleccionando la base de datos de produccion";
$sql[] = "-- u792059717_glp_control";
$sql[] = "-- ==========================================================================";
$sql[] = "";
$sql[] = "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";";
$sql[] = "SET time_zone = \"+00:00\";";
$sql[] = "SET FOREIGN_KEY_CHECKS = 0;";
$sql[] = "";

$sql[] = "-- --------------------------------------------------------------------------";
$sql[] = "-- 1. COLUMNAS NUEVAS EN TABLAS EXISTENTES";
$sql[] = "-- --------------------------------------------------------------------------";

// payment_settings
$sql[] = "ALTER TABLE `payment_settings`";
$sql[] = "  ADD COLUMN IF NOT EXISTS `phone` VARCHAR(40) NULL AFTER `identity`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `email` VARCHAR(120) NULL AFTER `phone`;";
$sql[] = "";

// checkout_orders
$sql[] = "ALTER TABLE `checkout_orders`";
$sql[] = "  ADD COLUMN IF NOT EXISTS `order_type` VARCHAR(40) NOT NULL DEFAULT 'new_subscription' AFTER `payment_method`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `renewal_period` VARCHAR(30) NULL AFTER `order_type`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `discount_amount` DECIMAL(12, 2) NOT NULL DEFAULT 0.00 AFTER `tax`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `discount_percent` DECIMAL(5, 2) NOT NULL DEFAULT 0.00 AFTER `discount_amount`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `days_to_add` INT UNSIGNED NULL AFTER `discount_percent`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `fiscal_invoices_included` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `total`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `fiscal_invoices_used` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `fiscal_invoices_included`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `fiscal_invoices_extra` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `fiscal_invoices_used`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `fiscal_extra_amount` DECIMAL(12, 2) NOT NULL DEFAULT 0.00 AFTER `fiscal_invoices_extra`;";
$sql[] = "";

// companies
$sql[] = "ALTER TABLE `companies`";
$sql[] = "  ADD COLUMN IF NOT EXISTS `external_tenant_id` VARCHAR(200) NULL AFTER `id`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `zarelafact_fiscal_account_id` VARCHAR(100) NULL AFTER `external_tenant_id`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `zarelafact_production_state` VARCHAR(30) NOT NULL DEFAULT 'inactive' AFTER `zarelafact_fiscal_account_id`;";
$sql[] = "";

// Ensure unique index on companies.external_tenant_id if not exists
$sql[] = "ALTER TABLE `companies` ADD UNIQUE INDEX IF NOT EXISTS `companies_external_tenant_id_unique` (`external_tenant_id`);";
$sql[] = "";

// commercial_plans
$sql[] = "ALTER TABLE `commercial_plans`";
$sql[] = "  ADD COLUMN IF NOT EXISTS `max_fiscal_invoices` INT UNSIGNED NOT NULL DEFAULT 50 AFTER `max_stations`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `extra_fiscal_invoice_price` DECIMAL(10, 2) NOT NULL DEFAULT 1.00 AFTER `max_fiscal_invoices`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `allow_overage` TINYINT(1) NOT NULL DEFAULT 1 AFTER `extra_fiscal_invoice_price`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `annual_price` DECIMAL(12, 2) NULL AFTER `price`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `modules_configured` TINYINT(1) NOT NULL DEFAULT 0 AFTER `features`;";
$sql[] = "";

// licenses
$sql[] = "ALTER TABLE `licenses`";
$sql[] = "  ADD COLUMN IF NOT EXISTS `max_fiscal_invoices` INT UNSIGNED NULL DEFAULT 50 AFTER `max_stations`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `extra_fiscal_invoice_price` DECIMAL(10, 2) NOT NULL DEFAULT 1.00 AFTER `max_fiscal_invoices`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `allow_overage` TINYINT(1) NOT NULL DEFAULT 1 AFTER `extra_fiscal_invoice_price`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `fiscal_cycle_starts_at` DATETIME NULL AFTER `allow_overage`;";
$sql[] = "";

// system_modules
$sql[] = "ALTER TABLE `system_modules`";
$sql[] = "  ADD COLUMN IF NOT EXISTS `kind` VARCHAR(20) NOT NULL DEFAULT 'commercial' AFTER `icon`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `is_required` TINYINT(1) NOT NULL DEFAULT 0 AFTER `kind`;";
$sql[] = "";

// audit_logs
$sql[] = "ALTER TABLE `audit_logs`";
$sql[] = "  ADD COLUMN IF NOT EXISTS `target_company_id` BIGINT UNSIGNED NULL AFTER `company_id`;";
$sql[] = "";

// 2. NEW TABLES
$sql[] = "-- --------------------------------------------------------------------------";
$sql[] = "-- 2. CREACION DE TABLAS NUEVAS";
$sql[] = "-- --------------------------------------------------------------------------";

$tablesOrder = [
    'commercial_inquiries',
    'system_module_dependencies',
    'commercial_plan_module',
    'commercial_plan_permission',
    'company_subscriptions',
    'license_station',
    'company_module_overrides',
    'entitlement_events',
    'customers',
    'customer_station',
    'customer_credit_terms',
    'catalog_items',
    'quote_sequences',
    'quotes',
    'quote_items',
    'quote_status_histories',
    'receivables',
    'customer_receipts',
    'receipt_allocations',
    'receipt_reversals',
    'receivable_movements',
    'sale_items',
    'invoice_items',
];

foreach ($tablesOrder as $table) {
    $stmt = $pdo->query("SHOW CREATE TABLE `$table`");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $create = $row['Create Table'];
    $create = preg_replace('/^CREATE TABLE /i', 'CREATE TABLE IF NOT EXISTS ', $create);
    $sql[] = "-- Tabla `$table`";
    $sql[] = $create . ";";
    $sql[] = "";
}

// 3. ALTER INVOICES & SALES (references customers & invoices)
$sql[] = "-- --------------------------------------------------------------------------";
$sql[] = "-- 3. COLUMNAS Y RELACIONES EN INVOICES Y SALES";
$sql[] = "-- --------------------------------------------------------------------------";

$sql[] = "ALTER TABLE `invoices`";
$sql[] = "  ADD COLUMN IF NOT EXISTS `reference_invoice_id` BIGINT UNSIGNED NULL AFTER `fiscal_authorization_id`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `modification_code` VARCHAR(10) NULL AFTER `reference_invoice_id`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `modification_reason` VARCHAR(255) NULL AFTER `modification_code`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `customer_id` BIGINT UNSIGNED NULL AFTER `company_id`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `payment_condition` VARCHAR(20) NOT NULL DEFAULT 'cash' AFTER `currency`;";
$sql[] = "";

$sql[] = "ALTER TABLE `sales`";
$sql[] = "  ADD COLUMN IF NOT EXISTS `customer_id` BIGINT UNSIGNED NULL AFTER `cashier_id`,";
$sql[] = "  ADD COLUMN IF NOT EXISTS `idempotency_key` VARCHAR(120) NULL AFTER `sale_number`;";
$sql[] = "";

$sql[] = "ALTER TABLE `sales` ADD UNIQUE INDEX IF NOT EXISTS `sales_idempotency_key_unique` (`idempotency_key`);";
$sql[] = "";

// 4. MIGRAR HISTORICO DE VENTAS A SALE_ITEMS
$sql[] = "-- --------------------------------------------------------------------------";
$sql[] = "-- 4. MIGRACION DE HISTORICO DE VENTAS HACIA SALE_ITEMS";
$sql[] = "-- --------------------------------------------------------------------------";
$sql[] = "INSERT INTO `sale_items` (`sale_id`, `item_type`, `description`, `quantity`, `unit`, `unit_price`, `discount_amount`, `tax_rate`, `tax_amount`, `line_total`, `created_at`, `updated_at`)";
$sql[] = "SELECT s.`id`, 'fuel', 'GLP', s.`gallons`, 'gal', s.`unit_price`, 0.00, s.`tax_rate`, s.`tax`, s.`total`, COALESCE(s.`created_at`, NOW()), COALESCE(s.`updated_at`, NOW())";
$sql[] = "FROM `sales` s";
$sql[] = "WHERE NOT EXISTS (SELECT 1 FROM `sale_items` si WHERE si.`sale_id` = s.`id`);";
$sql[] = "";

// 5. ACTUALIZAR Y AGREGAR MODULOS DEL SISTEMA Y PERMISOS
$sql[] = "-- --------------------------------------------------------------------------";
$sql[] = "-- 5. CATÁLOGOS DE MODULOS DEL SISTEMA, PERMISOS Y ROLES";
$sql[] = "-- --------------------------------------------------------------------------";

// Update existing system_modules kind & is_required
$sql[] = "UPDATE `system_modules` SET `kind` = 'technical', `is_required` = 1 WHERE `key` IN ('dashboard', 'profile', 'license');";
$sql[] = "UPDATE `system_modules` SET `kind` = 'commercial', `is_required` = 0 WHERE `key` NOT IN ('dashboard', 'profile', 'license');";
$sql[] = "";

// Insert new modules
$modules = $pdo->query("SELECT * FROM `system_modules` WHERE `key` IN ('customers', 'quotes', 'receivables', 'license')")->fetchAll(PDO::FETCH_ASSOC);
foreach ($modules as $m) {
    $key = addslashes($m['key']);
    $name = addslashes($m['name']);
    $group = addslashes($m['group_name']);
    $route = addslashes($m['route_name']);
    $icon = addslashes($m['icon']);
    $sort = (int)$m['sort_order'];
    $active = (int)$m['active'];
    $kind = addslashes($m['kind']);
    $req = (int)$m['is_required'];

    $sql[] = "INSERT INTO `system_modules` (`key`, `name`, `group_name`, `route_name`, `icon`, `sort_order`, `active`, `kind`, `is_required`, `created_at`, `updated_at`)";
    $sql[] = "SELECT '$key', '$name', '$group', '$route', '$icon', $sort, $active, '$kind', $req, NOW(), NOW()";
    $sql[] = "WHERE NOT EXISTS (SELECT 1 FROM `system_modules` WHERE `key` = '$key');";
}
$sql[] = "";

// Dump new permissions
$permissions = $pdo->query("SELECT p.*, sm.key as module_key FROM `permissions` p JOIN `system_modules` sm ON sm.id = p.system_module_id WHERE p.key LIKE 'customers.%' OR p.key LIKE 'quotes.%' OR p.key LIKE 'receivables.%' OR p.key LIKE 'license.%'")->fetchAll(PDO::FETCH_ASSOC);
foreach ($permissions as $p) {
    $pkey = addslashes($p['key']);
    $pname = addslashes($p['name']);
    $mkey = addslashes($p['module_key']);

    $sql[] = "INSERT INTO `permissions` (`system_module_id`, `key`, `name`, `created_at`, `updated_at`)";
    $sql[] = "SELECT sm.`id`, '$pkey', '$pname', NOW(), NOW()";
    $sql[] = "FROM `system_modules` sm WHERE sm.`key` = '$mkey'";
    $sql[] = "AND NOT EXISTS (SELECT 1 FROM `permissions` WHERE `key` = '$pkey');";
}
$sql[] = "";

// Asignar permisos nuevos a roles de sistema (admin, manager, etc.)
$sql[] = "-- Asignar todos los permisos al rol de Administrador de la Estación";
$sql[] = "INSERT IGNORE INTO `permission_role` (`permission_id`, `role_id`)";
$sql[] = "SELECT p.`id`, r.`id` FROM `permissions` p, `roles` r WHERE r.`slug` = 'admin';";
$sql[] = "";

// 6. REGISTRAR LAS MIGRACIONES PENDIENTES EN LA TABLA MIGRATIONS
$sql[] = "-- --------------------------------------------------------------------------";
$sql[] = "-- 6. REGISTRO DE MIGRACIONES EJECUTADAS";
$sql[] = "-- --------------------------------------------------------------------------";

$pendingMigrations = [
    '2026_10_03_000001_add_renewal_fields_and_payment_contact_settings',
    '2026_10_26_000001_add_zarelafact_fields_to_companies_table',
    '2026_10_26_000002_add_reference_to_invoices_table',
    '2026_10_26_000003_add_fiscal_limits_and_overage_tables',
    '2026_10_26_210000_create_commercial_inquiries_table',
    '2026_10_27_000010_create_entitlements_and_commercial_documents',
];

$maxBatch = (int) $pdo->query("SELECT MAX(batch) FROM migrations")->fetchColumn();
$nextBatch = $maxBatch > 0 ? $maxBatch : 4;

foreach ($pendingMigrations as $mig) {
    $sql[] = "INSERT INTO `migrations` (`migration`, `batch`)";
    $sql[] = "SELECT '$mig', $nextBatch";
    $sql[] = "WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '$mig');";
}
$sql[] = "";

$sql[] = "SET FOREIGN_KEY_CHECKS = 1;";
$sql[] = "";
$sql[] = "-- Fin de actualización a GLP Control v1.2.0";

$outPath = 'c:/xampp/htdocs/dispensadora de GLP/release/MIGRACIONES_PENDIENTES_PRODUCCION_HOSTINGER.sql';
file_put_contents($outPath, implode("\n", $sql));
echo "Generated SQL file: $outPath (" . strlen(implode("\n", $sql)) . " bytes)\n";

