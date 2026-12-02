-- GRN / Stock Inward schema for billing.jstmachinetools.com
-- Equivalent to: database/migrations/2026_12_01_175639_create_grns_tables.php
-- Safe to re-run: uses IF NOT EXISTS / INSERT IGNORE / ON DUPLICATE KEY UPDATE

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- Tables
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `grns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `grn_number` varchar(255) NOT NULL,
  `grn_date` date NOT NULL,
  `financial_year_id` bigint unsigned DEFAULT NULL,
  `supplier_id` bigint unsigned NOT NULL,
  `warehouse_id` bigint unsigned NOT NULL,
  `supplier_invoice_number` varchar(255) DEFAULT NULL,
  `supplier_invoice_date` date DEFAULT NULL,
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `status` varchar(30) NOT NULL DEFAULT 'draft',
  `issued_at` timestamp NULL DEFAULT NULL,
  `notes` text,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `grns_grn_number_unique` (`grn_number`),
  KEY `grns_financial_year_id_foreign` (`financial_year_id`),
  KEY `grns_supplier_id_foreign` (`supplier_id`),
  KEY `grns_warehouse_id_foreign` (`warehouse_id`),
  KEY `grns_created_by_foreign` (`created_by`),
  KEY `grns_updated_by_foreign` (`updated_by`),
  CONSTRAINT `grns_financial_year_id_foreign` FOREIGN KEY (`financial_year_id`) REFERENCES `financial_years` (`id`) ON DELETE SET NULL,
  CONSTRAINT `grns_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `grns_warehouse_id_foreign` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `grns_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `grns_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `grn_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `grn_id` bigint unsigned NOT NULL,
  `sr_no` int unsigned NOT NULL DEFAULT 1,
  `product_id` bigint unsigned NOT NULL,
  `product_name` varchar(255) DEFAULT NULL,
  `sku` varchar(255) DEFAULT NULL,
  `uom` varchar(255) DEFAULT NULL,
  `quantity` decimal(15,4) NOT NULL DEFAULT 1.0000,
  `unit_cost` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `grn_items_grn_id_foreign` (`grn_id`),
  KEY `grn_items_product_id_foreign` (`product_id`),
  CONSTRAINT `grn_items_grn_id_foreign` FOREIGN KEY (`grn_id`) REFERENCES `grns` (`id`) ON DELETE CASCADE,
  CONSTRAINT `grn_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `grn_item_serials` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `grn_item_id` bigint unsigned NOT NULL,
  `serial_number` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `grn_item_serials_grn_item_id_serial_number_unique` (`grn_item_id`, `serial_number`),
  KEY `grn_item_serials_grn_item_id_foreign` (`grn_item_id`),
  CONSTRAINT `grn_item_serials_grn_item_id_foreign` FOREIGN KEY (`grn_item_id`) REFERENCES `grn_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------------
-- Number series
-- ---------------------------------------------------------------------------

INSERT INTO `number_series` (
  `document_type`, `prefix`, `suffix`, `format_pattern`, `separator`,
  `starting_number`, `current_number`, `zero_padding`, `reset_rule`,
  `created_at`, `updated_at`
) VALUES (
  'grn', 'GRN', '', 'GRN/{FY}/{SEQ}', '/',
  1, 0, 3, 'financial_year',
  NOW(), NOW()
)
ON DUPLICATE KEY UPDATE
  `prefix` = VALUES(`prefix`),
  `suffix` = VALUES(`suffix`),
  `format_pattern` = VALUES(`format_pattern`),
  `separator` = VALUES(`separator`),
  `starting_number` = VALUES(`starting_number`),
  `zero_padding` = VALUES(`zero_padding`),
  `reset_rule` = VALUES(`reset_rule`),
  `updated_at` = NOW();

-- ---------------------------------------------------------------------------
-- Permissions
-- ---------------------------------------------------------------------------

INSERT INTO `permissions` (`module`, `action`, `name`, `slug`, `created_at`, `updated_at`)
VALUES
  ('grns', 'view', 'GRNs view', 'grns.view', NOW(), NOW()),
  ('grns', 'create', 'GRNs create', 'grns.create', NOW(), NOW()),
  ('grns', 'edit', 'GRNs edit', 'grns.edit', NOW(), NOW()),
  ('grns', 'delete', 'GRNs delete', 'grns.delete', NOW(), NOW()),
  ('grns', 'approve', 'GRNs approve', 'grns.approve', NOW(), NOW()),
  ('grns', 'export', 'GRNs export', 'grns.export', NOW(), NOW()),
  ('grns', 'print', 'GRNs print', 'grns.print', NOW(), NOW())
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `updated_at` = NOW();

-- ---------------------------------------------------------------------------
-- Role permissions: super-admin (all), purchase + store-dispatch (subset)
-- ---------------------------------------------------------------------------

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.slug = 'super-admin'
  AND p.module = 'grns';

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.slug IN ('purchase', 'store-dispatch')
  AND p.slug IN (
    'grns.view',
    'grns.create',
    'grns.edit',
    'grns.approve',
    'grns.print'
  );

-- ---------------------------------------------------------------------------
-- Mark migration as applied (so `php artisan migrate` will not re-run it)
-- ---------------------------------------------------------------------------

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_01_175639_create_grns_tables', COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_01_175639_create_grns_tables'
);
