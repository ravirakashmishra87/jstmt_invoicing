-- Commission invoices schema for billing.jstmachinetools.com
-- Equivalent to: database/migrations/2026_12_01_124404_create_commission_invoices_table.php
-- Safe to re-run: uses IF NOT EXISTS / ON DUPLICATE KEY UPDATE / INSERT IGNORE

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- Tables
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `commission_invoices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `commission_invoice_number` varchar(255) NOT NULL,
  `invoice_date` date NOT NULL,
  `financial_year_id` bigint unsigned DEFAULT NULL,
  `supplier_id` bigint unsigned NOT NULL,
  `source_invoice_id` bigint unsigned DEFAULT NULL,
  `vendor_name` varchar(255) NOT NULL,
  `vendor_address` text,
  `vendor_gstin` varchar(15) DEFAULT NULL,
  `vendor_state` varchar(255) DEFAULT NULL,
  `vendor_state_code` varchar(2) DEFAULT NULL,
  `vendor_contact` varchar(255) DEFAULT NULL,
  `place_of_supply` varchar(255) DEFAULT NULL,
  `place_of_supply_code` varchar(2) DEFAULT NULL,
  `tax_type` varchar(20) NOT NULL DEFAULT 'cgst_sgst',
  `sale_reference` varchar(255) DEFAULT NULL,
  `customer_name_on_sale` varchar(255) DEFAULT NULL,
  `sale_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `commission_percent` decimal(8,4) NOT NULL DEFAULT 0.0000,
  `commission_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `discount_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `taxable_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `cgst_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `sgst_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `igst_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `round_off` decimal(15,2) NOT NULL DEFAULT 0.00,
  `grand_total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `amount_in_words` varchar(255) DEFAULT NULL,
  `tax_amount_in_words` varchar(255) DEFAULT NULL,
  `currency_code` varchar(3) NOT NULL DEFAULT 'INR',
  `reverse_charge` tinyint(1) NOT NULL DEFAULT 0,
  `supply_type` varchar(10) NOT NULL DEFAULT 'B2B',
  `status` varchar(30) NOT NULL DEFAULT 'draft',
  `issued_at` timestamp NULL DEFAULT NULL,
  `notes` text,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `commission_invoices_commission_invoice_number_unique` (`commission_invoice_number`),
  KEY `commission_invoices_financial_year_id_foreign` (`financial_year_id`),
  KEY `commission_invoices_supplier_id_foreign` (`supplier_id`),
  KEY `commission_invoices_source_invoice_id_foreign` (`source_invoice_id`),
  KEY `commission_invoices_created_by_foreign` (`created_by`),
  KEY `commission_invoices_updated_by_foreign` (`updated_by`),
  CONSTRAINT `commission_invoices_financial_year_id_foreign` FOREIGN KEY (`financial_year_id`) REFERENCES `financial_years` (`id`) ON DELETE SET NULL,
  CONSTRAINT `commission_invoices_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `commission_invoices_source_invoice_id_foreign` FOREIGN KEY (`source_invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `commission_invoices_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `commission_invoices_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `commission_invoice_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `commission_invoice_id` bigint unsigned NOT NULL,
  `sr_no` int unsigned NOT NULL DEFAULT 1,
  `product_id` bigint unsigned DEFAULT NULL,
  `item_code` varchar(255) DEFAULT NULL,
  `product_name` varchar(255) DEFAULT NULL,
  `description` longtext,
  `hsn_sac` varchar(255) DEFAULT NULL,
  `quantity` decimal(15,4) NOT NULL DEFAULT 1.0000,
  `uom` varchar(255) DEFAULT NULL,
  `rate` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `discount_percent` decimal(8,4) NOT NULL DEFAULT 0.0000,
  `discount_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `cgst_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `sgst_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `igst_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `cgst_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `sgst_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `igst_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `is_service` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `commission_invoice_items_commission_invoice_id_foreign` (`commission_invoice_id`),
  KEY `commission_invoice_items_product_id_foreign` (`product_id`),
  CONSTRAINT `commission_invoice_items_commission_invoice_id_foreign` FOREIGN KEY (`commission_invoice_id`) REFERENCES `commission_invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `commission_invoice_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `commission_invoice_tax_summary` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `commission_invoice_id` bigint unsigned NOT NULL,
  `hsn_sac` varchar(255) NOT NULL,
  `taxable_value` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `cgst_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `sgst_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `igst_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `commission_invoice_tax_summary_commission_invoice_id_foreign` (`commission_invoice_id`),
  CONSTRAINT `commission_invoice_tax_summary_commission_invoice_id_foreign` FOREIGN KEY (`commission_invoice_id`) REFERENCES `commission_invoices` (`id`) ON DELETE CASCADE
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
  'commission_invoice', '', '', 'CI/{FY}/{SEQ}', '/',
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
  ('commission_invoices', 'view', 'Commission invoices view', 'commission_invoices.view', NOW(), NOW()),
  ('commission_invoices', 'create', 'Commission invoices create', 'commission_invoices.create', NOW(), NOW()),
  ('commission_invoices', 'edit', 'Commission invoices edit', 'commission_invoices.edit', NOW(), NOW()),
  ('commission_invoices', 'delete', 'Commission invoices delete', 'commission_invoices.delete', NOW(), NOW()),
  ('commission_invoices', 'approve', 'Commission invoices approve', 'commission_invoices.approve', NOW(), NOW()),
  ('commission_invoices', 'export', 'Commission invoices export', 'commission_invoices.export', NOW(), NOW()),
  ('commission_invoices', 'print', 'Commission invoices print', 'commission_invoices.print', NOW(), NOW())
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `updated_at` = NOW();

-- ---------------------------------------------------------------------------
-- Role permissions: super-admin (all), accounts (subset)
-- ---------------------------------------------------------------------------

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.slug = 'super-admin'
  AND p.module = 'commission_invoices';

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.slug = 'accounts'
  AND p.slug IN (
    'commission_invoices.view',
    'commission_invoices.create',
    'commission_invoices.edit',
    'commission_invoices.print',
    'commission_invoices.approve'
  );

-- ---------------------------------------------------------------------------
-- Mark migration as applied
-- ---------------------------------------------------------------------------

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_01_124404_create_commission_invoices_table', COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_01_124404_create_commission_invoices_table'
);
