-- UPI fields on bank_accounts for billing.jstmachinetools.com
-- Equivalent to: database/migrations/2026_12_01_153751_add_upi_fields_to_bank_accounts_table.php
-- Safe to re-run: adds columns only if missing

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Columns
-- ---------------------------------------------------------------------------

SET @db := DATABASE();

SET @has_upi_id := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db
    AND TABLE_NAME = 'bank_accounts'
    AND COLUMN_NAME = 'upi_id'
);

SET @sql_upi_id := IF(
  @has_upi_id = 0,
  'ALTER TABLE `bank_accounts` ADD COLUMN `upi_id` varchar(100) NULL DEFAULT NULL AFTER `ifsc`',
  'SELECT ''upi_id already exists'' AS info'
);
PREPARE stmt_upi_id FROM @sql_upi_id;
EXECUTE stmt_upi_id;
DEALLOCATE PREPARE stmt_upi_id;

SET @has_upi_name := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db
    AND TABLE_NAME = 'bank_accounts'
    AND COLUMN_NAME = 'upi_name'
);

SET @sql_upi_name := IF(
  @has_upi_name = 0,
  'ALTER TABLE `bank_accounts` ADD COLUMN `upi_name` varchar(255) NULL DEFAULT NULL AFTER `upi_id`',
  'SELECT ''upi_name already exists'' AS info'
);
PREPARE stmt_upi_name FROM @sql_upi_name;
EXECUTE stmt_upi_name;
DEALLOCATE PREPARE stmt_upi_name;

-- ---------------------------------------------------------------------------
-- Mark migration as applied
-- ---------------------------------------------------------------------------

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_01_153751_add_upi_fields_to_bank_accounts_table', COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_01_153751_add_upi_fields_to_bank_accounts_table'
);
