-- TRUNK V4 Migration: Nepal Commissions, Seller KYC/Bank/Balances, Manual Settlements & Audit Logs
SET NAMES utf8mb4;

ALTER TABLE vendors
    ADD COLUMN IF NOT EXISTS kyc_status ENUM('pending', 'verified', 'rejected') NOT NULL DEFAULT 'pending' AFTER status,
    ADD COLUMN IF NOT EXISTS citizenship_no VARCHAR(50) NULL AFTER pan_no,
    ADD COLUMN IF NOT EXISTS kyc_doc VARCHAR(255) NULL AFTER citizenship_no,
    ADD COLUMN IF NOT EXISTS bank_name VARCHAR(100) NULL AFTER kyc_doc,
    ADD COLUMN IF NOT EXISTS bank_account_name VARCHAR(100) NULL AFTER bank_name,
    ADD COLUMN IF NOT EXISTS bank_account_no VARCHAR(50) NULL AFTER bank_account_name,
    ADD COLUMN IF NOT EXISTS bank_branch VARCHAR(100) NULL AFTER bank_account_no,
    ADD COLUMN IF NOT EXISTS connectips_id VARCHAR(100) NULL AFTER bank_branch,
    ADD COLUMN IF NOT EXISTS esewa_id VARCHAR(100) NULL AFTER connectips_id,
    ADD COLUMN IF NOT EXISTS total_earnings DECIMAL(12, 2) NOT NULL DEFAULT 0.00 AFTER esewa_id,
    ADD COLUMN IF NOT EXISTS total_settled DECIMAL(12, 2) NOT NULL DEFAULT 0.00 AFTER total_earnings,
    ADD COLUMN IF NOT EXISTS pending_balance DECIMAL(12, 2) NOT NULL DEFAULT 0.00 AFTER total_settled;

ALTER TABLE categories
    ADD COLUMN IF NOT EXISTS commission_pct DECIMAL(5, 2) NOT NULL DEFAULT 10.00 AFTER sort_order;

UPDATE categories SET commission_pct = 12.00 WHERE slug = 'beauty';
UPDATE categories SET commission_pct = 8.00 WHERE slug = 'watches';
UPDATE categories SET commission_pct = 10.00 WHERE slug NOT IN ('beauty', 'watches');

ALTER TABLE order_items
    ADD COLUMN IF NOT EXISTS vendor_id INT UNSIGNED NULL AFTER product_id,
    ADD COLUMN IF NOT EXISTS commission_npr DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER line_total_npr,
    ADD COLUMN IF NOT EXISTS seller_earning_npr DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER commission_npr,
    ADD COLUMN IF NOT EXISTS earnings_credited TINYINT(1) NOT NULL DEFAULT 0 AFTER seller_earning_npr,
    ADD COLUMN IF NOT EXISTS is_settled TINYINT(1) NOT NULL DEFAULT 0 AFTER earnings_credited,
    ADD COLUMN IF NOT EXISTS settlement_id INT UNSIGNED NULL AFTER is_settled;

CREATE TABLE IF NOT EXISTS settlements (
    settlement_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    settlement_no VARCHAR(30) NOT NULL UNIQUE,
    vendor_id INT UNSIGNED NOT NULL,
    amount_npr DECIMAL(12, 2) NOT NULL,
    medium ENUM('cheque', 'online_transfer', 'connect_ips', 'esewa', 'khalti', 'bank_deposit', 'cash') NOT NULL,
    status ENUM('pending', 'processing', 'completed', 'failed', 'rejected', 'disputed') NOT NULL DEFAULT 'processing',
    reference_no VARCHAR(100) NULL,
    bank_name VARCHAR(100) NULL,
    cheque_date DATE NULL,
    transaction_date DATE NULL,
    proof_path VARCHAR(255) NOT NULL,
    proof_type VARCHAR(50) NULL,
    notes TEXT NULL,
    dispute_reason TEXT NULL,
    period_from DATE NULL,
    period_to DATE NULL,
    created_by INT UNSIGNED NOT NULL,
    seller_confirmed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (vendor_id) REFERENCES vendors(vendor_id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES admins(admin_id),
    INDEX (vendor_id, status),
    INDEX (created_at)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
    log_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_type ENUM('admin', 'seller', 'system') NOT NULL DEFAULT 'admin',
    actor_id INT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (actor_type, created_at)
) ENGINE = InnoDB;
