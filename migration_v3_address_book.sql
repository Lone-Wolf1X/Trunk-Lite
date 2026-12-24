-- TRUNK V3 Migration: Customer Address Book, Tracking URL & eSewa/Khalti Settings
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS customer_addresses (
    address_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    label VARCHAR(40) NOT NULL DEFAULT 'Home',
    recipient_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    province VARCHAR(100) NOT NULL,
    district VARCHAR(100) NOT NULL,
    municipality VARCHAR(150) NOT NULL,
    ward_no SMALLINT UNSIGNED NOT NULL,
    location_brief VARCHAR(255) NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE CASCADE,
    INDEX (customer_id)
) ENGINE = InnoDB;

ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS tracking_url VARCHAR(255) NULL AFTER tracking_code;

INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES
('esewa_number', '9800000001'),
('khalti_number', '9800000002');
