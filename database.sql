-- TRUNK MVP schema (website + Flutter app). MySQL 8 / MariaDB 10.4+
-- Hosting panel (phpMyAdmin) mein pehle database banao/select karo, phir ye file import karo.
SET NAMES utf8mb4;
CREATE TABLE admins (
    admin_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    -- PHP password_hash()
    role ENUM('owner', 'staff') NOT NULL DEFAULT 'staff',
    last_login DATETIME NULL
) ENGINE = InnoDB;
CREATE TABLE customers (
    customer_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    google_id VARCHAR(64) NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NULL UNIQUE,
    phone VARCHAR(20) NULL,
    rto_flag TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    -- delete = data anonymize karo
    INDEX (phone)
) ENGINE = InnoDB;
CREATE TABLE api_tokens (
    -- Flutter app login
    token_hash CHAR(64) PRIMARY KEY,
    -- hash('sha256', token)
    customer_id INT UNSIGNED NOT NULL,
    expires_at DATETIME NOT NULL,
    FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE CASCADE
) ENGINE = InnoDB;
CREATE TABLE categories (
    category_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL,
    slug VARCHAR(70) NOT NULL UNIQUE,
    icon_path VARCHAR(255) NULL,
    sort_order INT NOT NULL DEFAULT 0
) ENGINE = InnoDB;
CREATE TABLE products (
    product_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    sku VARCHAR(40) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(170) NOT NULL UNIQUE,
    description TEXT NULL,
    product_type ENUM('item', 'hamper') NOT NULL DEFAULT 'item',
    gender ENUM('men', 'women', 'unisex') NOT NULL DEFAULT 'unisex',
    price_npr DECIMAL(10, 2) NOT NULL,
    stock_qty INT UNSIGNED NOT NULL DEFAULT 0,
    -- hamper ka stock items se nikalo
    payment_mode ENUM('cod', 'pay_first', 'both') NOT NULL DEFAULT 'pay_first',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(category_id)
) ENGINE = InnoDB;
CREATE TABLE product_images (
    image_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    -- square image, e.g. 800x800 webp
    sort_order INT NOT NULL DEFAULT 0,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
) ENGINE = InnoDB;
CREATE TABLE hamper_items (
    hamper_id INT UNSIGNED NOT NULL,
    item_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (hamper_id, item_id),
    FOREIGN KEY (hamper_id) REFERENCES products(product_id) ON DELETE CASCADE,
    FOREIGN KEY (item_id) REFERENCES products(product_id)
) ENGINE = InnoDB;
CREATE TABLE orders (
    order_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_number VARCHAR(30) NOT NULL UNIQUE,
    customer_id INT UNSIGNED NULL,
    -- NULL = guest
    order_source ENUM(
        'web',
        'app',
        'whatsapp',
        'instagram',
        'tiktok',
        'phone'
    ) NOT NULL,
    created_by_admin_id INT UNSIGNED NULL,
    ship_name VARCHAR(100) NOT NULL,
    ship_phone VARCHAR(20) NOT NULL,
    ship_city VARCHAR(60) NOT NULL,
    ship_address VARCHAR(255) NOT NULL,
    landmark VARCHAR(150) NULL,
    gift_message VARCHAR(255) NULL,
    subtotal_npr DECIMAL(10, 2) NOT NULL,
    discount_npr DECIMAL(10, 2) NOT NULL DEFAULT 0,
    delivery_fee_npr DECIMAL(10, 2) NOT NULL DEFAULT 0,
    total_npr DECIMAL(10, 2) NOT NULL,
    payment_type ENUM('pay_first', 'cod') NOT NULL DEFAULT 'pay_first',
    payment_status ENUM(
        'awaiting_proof',
        'under_verification',
        'verified',
        'rejected',
        'cod_pending',
        'refunded'
    ) NOT NULL DEFAULT 'awaiting_proof',
    order_status ENUM(
        'pending',
        'confirmed',
        'packed',
        'dispatched',
        'delivered',
        'cancelled',
        'rto'
    ) NOT NULL DEFAULT 'pending',
    courier_name VARCHAR(50) NULL,
    tracking_code VARCHAR(80) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (order_status),
    INDEX (ship_phone),
    FOREIGN KEY (customer_id) REFERENCES customers(customer_id),
    FOREIGN KEY (created_by_admin_id) REFERENCES admins(admin_id)
) ENGINE = InnoDB;
CREATE TABLE order_items (
    order_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    product_name VARCHAR(150) NOT NULL,
    -- order time ka naam/price
    quantity INT UNSIGNED NOT NULL,
    unit_price_npr DECIMAL(10, 2) NOT NULL,
    line_total_npr DECIMAL(10, 2) NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id)
) ENGINE = InnoDB;
CREATE TABLE payments (
    payment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    method ENUM(
        'bank_qr',
        'esewa',
        'khalti',
        'bank_transfer',
        'cash'
    ) NOT NULL,
    txn_ref VARCHAR(80) NULL UNIQUE,
    -- same transaction do baar nahi
    amount_npr DECIMAL(10, 2) NOT NULL,
    proof_path VARCHAR(255) NULL,
    verified_by INT UNSIGNED NULL,
    verified_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(order_id),
    FOREIGN KEY (verified_by) REFERENCES admins(admin_id)
) ENGINE = InnoDB;
CREATE TABLE order_logs (
    log_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    admin_id INT UNSIGNED NULL,
    note VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES admins(admin_id)
) ENGINE = InnoDB;
CREATE TABLE grievances (
    grievance_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    order_number VARCHAR(30) NULL,
    description TEXT NOT NULL,
    status ENUM('open', 'in_progress', 'resolved') NOT NULL DEFAULT 'open',
    resolution_notes TEXT NULL,
    deadline_date DATE NOT NULL,
    -- created + 15 din
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB;
CREATE TABLE pages (
    -- policy pages: web aur app dono
    slug VARCHAR(60) PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    body MEDIUMTEXT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB;
CREATE TABLE site_settings (
    setting_key VARCHAR(50) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL
) ENGINE = InnoDB;
-- Rule: pay_first order bina 'verified' ke pack/dispatch/deliver nahi hoga
DELIMITER $$
CREATE TRIGGER orders_pay_check_ins BEFORE INSERT ON orders
FOR EACH ROW
BEGIN
    IF NEW.payment_type = 'pay_first'
       AND NEW.payment_status <> 'verified'
       AND NEW.order_status IN ('packed', 'dispatched', 'delivered') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment not verified';
    END IF;
END $$

CREATE TRIGGER orders_pay_check_upd BEFORE UPDATE ON orders
FOR EACH ROW
BEGIN
    IF NEW.payment_type = 'pay_first'
       AND NEW.payment_status NOT IN ('verified', 'refunded')
       AND NEW.order_status IN ('packed', 'dispatched', 'delivered') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment not verified';
    END IF;
END $$
DELIMITER ;
INSERT INTO categories (name, slug, sort_order)
VALUES ('Gift Hampers', 'hampers', 1),
('Beauty', 'beauty', 2),
('Grooming', 'grooming', 3),
('Perfumes', 'perfumes', 4),
    ('Chocolates', 'chocolates', 5),
('Watches', 'watches', 6),
('Belts & Wallets', 'belts-wallets', 7),
    ('Purses', 'purses', 8),
('Bouquets', 'bouquets', 9);
INSERT INTO pages (slug, title, body)
VALUES ('about', 'About Us', ''),
('terms', 'Terms & Conditions', ''),
('privacy', 'Privacy Policy', ''),
    ('refund', 'Return & Refund Policy', ''),
('delivery', 'Delivery Policy', ''),
('cancellation', 'Cancellation Policy', '');
INSERT INTO site_settings
VALUES ('cod_enabled', '0'),
('whatsapp_number', ''),
('delivery_fee_valley', '120'),
    ('unpaid_expiry_hours', '24'),
('seasonal_mode', 'none');