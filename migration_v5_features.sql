-- TRUNK V5 Migration: Offers, Multi-Image WebP, Inventory Logs, Product Reviews, Campaigns & Notifications
SET NAMES utf8mb4;

ALTER TABLE product_images
    ADD COLUMN IF NOT EXISTS image_webp VARCHAR(255) NULL AFTER image_path,
    ADD COLUMN IF NOT EXISTS thumb_url VARCHAR(255) NULL AFTER image_webp,
    ADD COLUMN IF NOT EXISTS is_primary TINYINT(1) NOT NULL DEFAULT 0 AFTER thumb_url;

ALTER TABLE products
    ADD COLUMN IF NOT EXISTS rejection_reason TEXT NULL AFTER approval_status,
    ADD COLUMN IF NOT EXISTS approved_by INT UNSIGNED NULL AFTER rejection_reason,
    ADD COLUMN IF NOT EXISTS approved_at DATETIME NULL AFTER approved_by,
    ADD COLUMN IF NOT EXISTS mrp_npr DECIMAL(10, 2) NULL AFTER price_npr,
    ADD COLUMN IF NOT EXISTS offer_price_npr DECIMAL(10, 2) NULL AFTER mrp_npr,
    ADD COLUMN IF NOT EXISTS offer_start DATE NULL AFTER offer_price_npr,
    ADD COLUMN IF NOT EXISTS offer_end DATE NULL AFTER offer_start;

CREATE TABLE IF NOT EXISTS inventory_logs (
    log_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    vendor_id INT UNSIGNED NULL,
    change_type ENUM('restock', 'order', 'manual_adjust', 'return') NOT NULL,
    quantity_before INT NOT NULL,
    quantity_change INT NOT NULL,
    quantity_after INT NOT NULL,
    reason VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
    INDEX (product_id, created_at)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS product_reviews (
    review_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NULL,
    customer_name VARCHAR(120) NOT NULL,
    customer_email VARCHAR(150) NULL,
    rating TINYINT UNSIGNED NOT NULL,
    title VARCHAR(200) NULL,
    review TEXT NULL,
    status ENUM('pending', 'approved', 'rejected', 'flagged') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
    INDEX (product_id, status)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS campaigns (
    campaign_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    slug VARCHAR(200) NOT NULL UNIQUE,
    description TEXT NULL,
    banner_path VARCHAR(255) NULL,
    video_path VARCHAR(255) NULL,
    video_poster VARCHAR(255) NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (is_active, sort_order)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS campaign_items (
    item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL,
    caption VARCHAR(255) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    FOREIGN KEY (campaign_id) REFERENCES campaigns(campaign_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
    notification_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    role ENUM('admin', 'seller', 'customer') NOT NULL DEFAULT 'admin',
    type VARCHAR(60) NOT NULL,
    title VARCHAR(200) NOT NULL,
    body TEXT NULL,
    link VARCHAR(255) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (role, is_read, created_at)
) ENGINE = InnoDB;
