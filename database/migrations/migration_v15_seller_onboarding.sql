-- Trunk Lite v15: Seller Onboarding Wizard + Mandatory Logo + Documents

ALTER TABLE vendors
  ADD COLUMN IF NOT EXISTS logo_url VARCHAR(255) NOT NULL DEFAULT '' AFTER kyc_doc,
  ADD COLUMN IF NOT EXISTS logo_webp VARCHAR(255) NULL AFTER logo_url,
  ADD COLUMN IF NOT EXISTS banner_url VARCHAR(255) NULL AFTER logo_webp,
  ADD COLUMN IF NOT EXISTS short_description VARCHAR(255) NULL AFTER business_name,
  ADD COLUMN IF NOT EXISTS business_type ENUM('individual','business','company') NOT NULL DEFAULT 'individual' AFTER short_description,
  ADD COLUMN IF NOT EXISTS registration_no VARCHAR(100) NULL AFTER pan_no,
  ADD COLUMN IF NOT EXISTS vat_no VARCHAR(50) NULL AFTER registration_no,
  ADD COLUMN IF NOT EXISTS established_year INT NULL AFTER vat_no,
  ADD COLUMN IF NOT EXISTS address_line1 VARCHAR(255) NULL AFTER established_year,
  ADD COLUMN IF NOT EXISTS address_city VARCHAR(100) NULL AFTER address_line1,
  ADD COLUMN IF NOT EXISTS address_province VARCHAR(100) NULL AFTER address_city,
  ADD COLUMN IF NOT EXISTS contact_person VARCHAR(150) NULL AFTER address_province,
  ADD COLUMN IF NOT EXISTS contact_person_phone VARCHAR(20) NULL AFTER contact_person,
  ADD COLUMN IF NOT EXISTS contact_person_role VARCHAR(100) NULL AFTER contact_person_phone,
  ADD COLUMN IF NOT EXISTS website_url VARCHAR(255) NULL AFTER contact_person_role,
  ADD COLUMN IF NOT EXISTS social_facebook VARCHAR(255) NULL AFTER website_url,
  ADD COLUMN IF NOT EXISTS social_instagram VARCHAR(255) NULL AFTER social_facebook,
  ADD COLUMN IF NOT EXISTS social_tiktok VARCHAR(255) NULL AFTER social_instagram,
  ADD COLUMN IF NOT EXISTS status_reason TEXT NULL AFTER status;

CREATE TABLE IF NOT EXISTS seller_documents (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vendor_id   INT UNSIGNED NOT NULL,
  doc_type    VARCHAR(40)  NOT NULL, -- citizenship_front, citizenship_back, pan, business_reg, vat, logo, banner, bank_statement, other
  doc_url     VARCHAR(255) NOT NULL,
  uploaded_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_vendor_doc (vendor_id, doc_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS seller_onboarding_steps (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vendor_id    INT UNSIGNED NOT NULL,
  step         TINYINT UNSIGNED NOT NULL,
  completed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_vendor_step (vendor_id, step)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
