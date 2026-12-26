-- Migration v36: Emoji product display, bulk unassigned/stock review, and seller category requests
ALTER TABLE products
  ADD COLUMN IF NOT EXISTS use_emoji_image TINYINT(1) NOT NULL DEFAULT 0 AFTER approval_status,
  ADD COLUMN IF NOT EXISTS display_emoji VARCHAR(32) NULL AFTER use_emoji_image,
  ADD COLUMN IF NOT EXISTS bulk_review_flag ENUM('none','unassigned_category','extreme_stock','both') NOT NULL DEFAULT 'none' AFTER display_emoji,
  ADD COLUMN IF NOT EXISTS bulk_review_note VARCHAR(255) NULL AFTER bulk_review_flag,
  ADD COLUMN IF NOT EXISTS suggested_category_id INT UNSIGNED NULL AFTER bulk_review_note;

CREATE TABLE IF NOT EXISTS vendor_category_requests (
  request_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vendor_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  detected_reason VARCHAR(255) NULL,
  status ENUM('pending','needs_info','approved','rejected') NOT NULL DEFAULT 'pending',
  seller_note TEXT NULL,
  admin_comment TEXT NULL,
  document_path VARCHAR(255) NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_vcr_vendor (vendor_id, status),
  INDEX idx_vcr_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
