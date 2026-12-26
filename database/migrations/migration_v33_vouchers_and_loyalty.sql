-- Migration v33: Vouchers & Seller Requests + Daily Login Streak & Loyalty Points

CREATE TABLE IF NOT EXISTS vouchers (
    voucher_id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE,
    title VARCHAR(150) NOT NULL,
    description TEXT NULL,
    discount_type ENUM('percent', 'fixed') NOT NULL DEFAULT 'fixed',
    discount_value DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    min_order_npr DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    max_discount_npr DECIMAL(10,2) NULL,
    usage_limit INT NULL,
    used_count INT NOT NULL DEFAULT 0,
    starts_at DATETIME NULL,
    ends_at DATETIME NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS voucher_seller_invites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    voucher_id INT NOT NULL,
    vendor_id INT NOT NULL,
    status ENUM('invited', 'accepted', 'declined') NOT NULL DEFAULT 'invited',
    responded_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_voucher_vendor (voucher_id, vendor_id),
    INDEX idx_vsi_vendor (vendor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS voucher_products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    voucher_id INT NOT NULL,
    product_id INT NOT NULL,
    vendor_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_voucher_product (voucher_id, product_id),
    INDEX idx_vp_product (product_id),
    INDEX idx_vp_vendor (vendor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_vouchers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    voucher_id INT NOT NULL,
    customer_id INT NOT NULL,
    collected_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    used_order_id INT NULL,
    used_at DATETIME NULL,
    UNIQUE KEY uq_customer_voucher (voucher_id, customer_id),
    INDEX idx_cv_cust (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS loyalty_point_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    points_change INT NOT NULL,
    balance_after INT NOT NULL,
    reason VARCHAR(255) NOT NULL,
    order_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_loyalty_cust (customer_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS points_balance INT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS login_streak INT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS last_checkin_date DATE NULL,
    ADD COLUMN IF NOT EXISTS signup_bonus_claimed TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE products
    ADD COLUMN IF NOT EXISTS allow_points_redemption TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS voucher_id INT NULL,
    ADD COLUMN IF NOT EXISTS voucher_code VARCHAR(40) NULL,
    ADD COLUMN IF NOT EXISTS voucher_discount_npr DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS points_redeemed INT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS points_discount_npr DECIMAL(10,2) NOT NULL DEFAULT 0.00;
