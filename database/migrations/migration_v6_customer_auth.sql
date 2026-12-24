-- TRUNK V6 Migration: Customer Email OTP Verification, Password Auth & Unique Mobile
SET NAMES utf8mb4;

ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS password_hash VARCHAR(255) NULL AFTER email,
    ADD COLUMN IF NOT EXISTS email_verified_at DATETIME NULL AFTER phone,
    ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER email_verified_at;

-- Enforce unique mobile/phone at database level (NULLs allowed for legacy rows without phone)
ALTER TABLE customers
    ADD UNIQUE KEY uniq_customers_phone (phone);

CREATE TABLE IF NOT EXISTS customer_otps (
    otp_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NULL,
    otp_hash VARCHAR(255) NOT NULL,
    purpose ENUM('email_verify', 'password_reset') NOT NULL DEFAULT 'email_verify',
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_otp_email (email, purpose),
    INDEX idx_otp_expires (expires_at)
) ENGINE = InnoDB;
