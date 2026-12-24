-- TRUNK V8 Migration: Nepal Law Seller KYC & Digital Seller Agreement Acceptance
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS seller_kyc (
    kyc_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vendor_id INT UNSIGNED NOT NULL UNIQUE,
    seller_type ENUM('individual', 'business') NOT NULL DEFAULT 'individual',
    citizenship_no VARCHAR(50) NULL,
    citizenship_front VARCHAR(255) NULL,
    citizenship_back VARCHAR(255) NULL,
    company_reg_no VARCHAR(50) NULL,
    company_reg_doc VARCHAR(255) NULL,
    vat_no VARCHAR(50) NULL,
    vat_cert_doc VARCHAR(255) NULL,
    pan_no VARCHAR(50) NOT NULL,
    pan_doc VARCHAR(255) NOT NULL,
    photo_url VARCHAR(255) NULL,
    address_proof_url VARCHAR(255) NULL,
    address_text TEXT NULL,
    bank_name VARCHAR(100) NULL,
    bank_account_name VARCHAR(100) NULL,
    bank_account_no VARCHAR(50) NULL,
    bank_branch VARCHAR(100) NULL,
    status ENUM('pending', 'submitted', 'verified', 'rejected') NOT NULL DEFAULT 'submitted',
    verified_by INT UNSIGNED NULL,
    verified_at DATETIME NULL,
    rejection_reason TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (vendor_id) REFERENCES vendors(vendor_id) ON DELETE CASCADE,
    FOREIGN KEY (verified_by) REFERENCES admins(admin_id)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS seller_agreement_acceptance (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vendor_id INT UNSIGNED NOT NULL,
    agreement_version VARCHAR(20) NOT NULL DEFAULT '1.0',
    accepted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    FOREIGN KEY (vendor_id) REFERENCES vendors(vendor_id) ON DELETE CASCADE
) ENGINE = InnoDB;
