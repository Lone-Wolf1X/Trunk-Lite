-- TRUNK V10 Migration: Bulk Upload Logs & Product Traceability
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS bulk_upload_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seller_id INT UNSIGNED NOT NULL,
    filename VARCHAR(255) NOT NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    imported INT UNSIGNED NOT NULL DEFAULT 0,
    skipped INT UNSIGNED NOT NULL DEFAULT 0,
    errors_json MEDIUMTEXT NULL,
    status ENUM('processing', 'completed', 'failed') NOT NULL DEFAULT 'processing',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (seller_id) REFERENCES vendors(vendor_id) ON DELETE CASCADE,
    INDEX (seller_id, created_at)
) ENGINE = InnoDB;

ALTER TABLE products
    ADD COLUMN IF NOT EXISTS bulk_upload_id INT UNSIGNED NULL AFTER approval_status;
