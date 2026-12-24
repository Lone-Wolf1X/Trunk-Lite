-- TRUNK V2 Migration: Vendors, Category Config, Banners & Scrolling Announcements
-- Do NOT rewrite database.sql; run this migration on top of trunk_lite.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS vendors (
    vendor_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    business_name VARCHAR(150) NOT NULL,
    owner_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    pan_no VARCHAR(30) NULL,
    status ENUM('pending', 'approved', 'suspended') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (status),
    INDEX (phone)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS vendor_users (
    vendor_user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vendor_id INT UNSIGNED NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    last_login DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vendor_id) REFERENCES vendors(vendor_id) ON DELETE CASCADE
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS vendor_categories (
    vendor_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    max_products INT UNSIGNED NOT NULL DEFAULT 20,
    PRIMARY KEY (vendor_id, category_id),
    FOREIGN KEY (vendor_id) REFERENCES vendors(vendor_id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- Enable/disable support for categories
ALTER TABLE categories
    ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1;

-- Link products to vendors (NULL = TRUNK's own product) + approval workflow
ALTER TABLE products
    ADD COLUMN IF NOT EXISTS vendor_id INT UNSIGNED NULL AFTER category_id,
    ADD COLUMN IF NOT EXISTS approval_status ENUM('approved', 'pending', 'rejected') NOT NULL DEFAULT 'approved' AFTER is_active;

ALTER TABLE products
    ADD CONSTRAINT fk_products_vendor
    FOREIGN KEY (vendor_id) REFERENCES vendors(vendor_id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS banners (
    banner_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    image_path VARCHAR(255) NOT NULL,
    title VARCHAR(150) NOT NULL,
    subtitle VARCHAR(255) NULL,
    button_text VARCHAR(60) NULL,
    link_url VARCHAR(255) NULL,
    position ENUM('hero', 'campaign') NOT NULL DEFAULT 'hero',
    start_date DATE NULL,
    end_date DATE NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (position, is_active, sort_order)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS announcements (
    announcement_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    text VARCHAR(255) NOT NULL,
    link_url VARCHAR(255) NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (is_active)
) ENGINE = InnoDB;

-- Seed initial announcement & hero banner (admin-editable)
INSERT INTO announcements (text, link_url, is_active) VALUES
('TRUNK New Year & Valentine''s Curated Gift Hampers — Order now with fast Pathao delivery in Kathmandu Valley!', 'shop.php', 1),
('Nationwide delivery across Nepal via NCM Courier · Track all your orders anytime with your Unique Guest ID!', 'track.php', 1);

INSERT INTO banners (image_path, title, subtitle, button_text, link_url, position, sort_order, is_active) VALUES
('assets/images/banner.png', 'Give the Gift They Will Keep', 'Curated gift hampers, beauty & accessories packed with care in Lalitpur, Nepal.', 'Shop Collection', 'shop.php', 'hero', 1, 1);
