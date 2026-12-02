-- Seed commission invoice email template for billing.jstmachinetools.com
-- Equivalent to: database/migrations/2026_12_02_110030_seed_commission_invoice_email_template.php

SET NAMES utf8mb4;

INSERT INTO `email_templates` (
  `code`, `name`, `document_type`, `subject`, `body`, `is_active`, `created_at`, `updated_at`
) VALUES (
  'commission_invoice',
  'Commission invoice delivery',
  'commission_invoice',
  'Commission invoice {{document_number}} — {{company_name}}',
  'Dear {{customer_name}},\n\nPlease find attached commission invoice {{document_number}} dated {{document_date}} for {{amount}}.\n\nThis invoice is for our sales commission on the referred transaction. Kindly arrange settlement as per the agreed commercial terms. For any clarification, reply to this email.\n\nWith regards,\n{{company_name}}',
  1,
  NOW(),
  NOW()
)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `document_type` = VALUES(`document_type`),
  `subject` = VALUES(`subject`),
  `body` = VALUES(`body`),
  `is_active` = 1,
  `updated_at` = NOW();

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_02_110030_seed_commission_invoice_email_template', COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_02_110030_seed_commission_invoice_email_template'
);
