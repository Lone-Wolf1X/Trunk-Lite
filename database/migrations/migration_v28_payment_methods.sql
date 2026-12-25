-- Migration v28: Dynamic Admin Payment Methods (Wallets & Bank Accounts) + Proof Linkage
CREATE TABLE IF NOT EXISTS payment_methods (
  method_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  type ENUM('wallet', 'bank') NOT NULL DEFAULT 'wallet',
  code VARCHAR(40) NOT NULL DEFAULT 'bank_qr',
  title VARCHAR(120) NOT NULL,
  account_name VARCHAR(150) NOT NULL,
  account_number VARCHAR(120) NOT NULL,
  branch_name VARCHAR(150) NULL DEFAULT NULL,
  qr_image_path VARCHAR(255) NULL DEFAULT NULL,
  instructions TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (method_id),
  KEY idx_pm_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE payments
  ADD COLUMN method_id INT UNSIGNED NULL AFTER order_id,
  ADD COLUMN method_label VARCHAR(120) NULL AFTER method;

CREATE INDEX idx_pay_method ON payments (method_id);

-- Seed initial wallets from existing settings when table is empty
INSERT INTO payment_methods (type, code, title, account_name, account_number, instructions, is_active, sort_order)
SELECT 'wallet', 'esewa', 'eSewa Wallet', 'TRUNK Store',
       COALESCE((SELECT setting_value FROM site_settings WHERE setting_key = 'esewa_number' LIMIT 1), '9800000001'),
       'Send exact order total via eSewa, then upload screenshot and transaction ID.',
       1, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM payment_methods);

INSERT INTO payment_methods (type, code, title, account_name, account_number, instructions, is_active, sort_order)
SELECT 'wallet', 'khalti', 'Khalti Wallet', 'TRUNK Store',
       COALESCE((SELECT setting_value FROM site_settings WHERE setting_key = 'khalti_number' LIMIT 1), '9800000002'),
       'Send exact order total via Khalti, then upload screenshot and transaction ID.',
       1, 2
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM payment_methods WHERE code = 'khalti');
